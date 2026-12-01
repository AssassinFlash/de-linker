"""Reviewed PDP copy and upload ownership on a fresh, explicitly selected review copy."""

import hashlib
import json
import os
import stat
import subprocess
from pathlib import Path
from urllib.parse import urlsplit

import pytest

MIGRATIONS = Path(__file__).resolve().parents[1]
SCRIPT = MIGRATIONS / "batch-pdp-03-multimodal-28-siblings.php"
DATA = MIGRATIONS / "data/pdp-multimodal-28-siblings-dataset.json"
GALLERY = MIGRATIONS / "assets/pdp-batch-3-gallery"
ROWS = json.loads(DATA.read_bytes())["skus"]
ACF_KEYS = {
    "product_short_intro",
    "value_prop",
    "feature_cards",
    "application_scenarios",
}


def test_release_inputs() -> None:
    assert hashlib.sha256(DATA.read_bytes()).hexdigest() == (
        "598a596701f7d976c7c30b0c4c81c76129e1abd4d7e6eda7c9784ac63e76a05a"
    )
    assert (
        len({row["en_id"] for row in ROWS}) == len({row["de_id"] for row in ROWS}) == 28
    )
    assert sum(bool(row["faqs_override"]) for row in ROWS) == 18
    assert sum(len(row["faqs_override"]) for row in ROWS if row["faqs_override"]) == 57
    files = {name for row in ROWS for name in row.get("canonical_gallery_media", [])}
    assert len(files) == 8
    assert files == {p.name for p in GALLERY.glob("*.webp")}


@pytest.mark.skipif(
    not os.environ.get("PDP03_REVIEW_WP_PATH"), reason="Needs the owned review copy"
)
def test_reversible_publication(tmp_path: Path) -> None:
    root = Path(os.environ["PDP03_REVIEW_WP_PATH"]).resolve()
    assert root.is_relative_to(Path.home() / "de-linker-local")
    wp = ["wp", f"--path={root}"]
    site = subprocess.check_output([*wp, "option", "get", "home"], text=True).strip()
    assert urlsplit(site).hostname in {"127.0.0.1", "localhost"}
    out = Path(os.environ.get("PDP03_DRILL_DIR", str(tmp_path)))
    out.mkdir(exist_ok=True, parents=True)
    snap = out / "snapshot.json"
    fresh = out / "restored.json"

    def run(
        mode: str, path: Path, hook: Path | None = None, failure: bool = False
    ) -> str:
        extras = [f"--require={hook}"] if hook else []
        result = subprocess.run(
            [*wp, *extras, "eval-file", SCRIPT, mode, path],
            text=True,
            capture_output=True,
            check=False,
        )
        print(result.stdout.rstrip(), flush=True)
        assert (result.returncode != 0) == failure, result.stderr
        return result.stdout

    run("snapshot", snap)
    assert stat.S_IMODE(snap.stat().st_mode) == 0o600
    before = json.loads(snap.read_bytes())["before"]
    uploads = root / "wp-content/uploads/2026/12"
    # The untouched review clone has no pre-existing gallery originals.
    assert all(not existing for existing in before["media"].values())
    original_files = {
        p.name for n in before["media"] for p in uploads.glob(n[:-5] + "*.webp")
    }
    failure_hook = tmp_path / "fail-second-image.php"
    failure_hook.write_text("""<?php
WP_CLI::add_hook('after_wp_load', static function() {
    add_filter('wp_generate_attachment_metadata', static function($metadata) {
        static $images=0;
        if (++$images === 2) {
            WP_CLI::log('Injected second-image failure.');
            throw new RuntimeException('Second-image write rejected.');
        }
        return $metadata;
    });
});
""")
    assert "Injected second-image failure." in run("apply", snap, failure_hook, True)
    run("snapshot", snap)
    assert original_files == {
        p.name for n in before["media"] for p in uploads.glob(n[:-5] + "*.webp")
    }
    print(
        "Confirmed database and staged-file rollback after a partial import.",
        flush=True,
    )
    run("apply", snap)
    image = json.loads(snap.read_bytes())
    assert len(image["owned"]) == 8
    photos = [
        uploads / name for value in image["owned"].values() for name in value["files"]
    ]
    files = {p: (p.read_bytes(), p.stat().st_mtime_ns) for p in photos}
    assert all(stat.S_IMODE(p.stat().st_mode) == 0o644 for p in photos)
    for sku in ROWS:
        en, de = str(sku["en_id"]), str(sku["de_id"])
        for lang, post, key in (
            ("en", en, "_tv_legacy_acf_json"),
            ("de", de, "_linker_de_acf_json"),
        ):
            old = before["products"][en]["meta"][key]["value"]
            old = json.loads(old) if old else {}
            new = json.loads(image["after"]["products"][en]["meta"][key]["value"])
            assert {k: v for k, v in old.items() if k not in ACF_KEYS} == {
                k: v for k, v in new.items() if k not in ACF_KEYS
            }
            assert all(new[k] == sku[lang][k] for k in ACF_KEYS)
            assert (
                image["after"]["products"][post]["excerpt"] == sku[lang]["post_excerpt"]
            )
            left, right = (
                image[t]["products"][post]["meta"] for t in ("before", "after")
            )
            assert left["_thumbnail_id"] == right["_thumbnail_id"]
            if not sku["faqs_override"]:
                for k in (
                    "_linker_faqs",
                    "_linker_publication_faqs",
                    "_linker_faqs_managed",
                ):
                    assert left[k] == right[k], (post, k)
    guard = tmp_path / "zero-writes.php"
    guard.write_text("""<?php
WP_CLI::add_hook('after_wp_load', static function() {
    add_filter('query', static function($sql) {
        if (preg_match('/^\\s*(INSERT|UPDATE|REPLACE|DELETE|TRUNCATE|CREATE|ALTER|DROP)\\s/i',$sql)) {
            throw new RuntimeException('Unexpected write: ' . strtok($sql,' '));
        }
        return $sql;
    });
});
""")
    assert "0 writes" in run("apply", snap, guard)
    assert files == {p: (p.read_bytes(), p.stat().st_mtime_ns) for p in photos}
    run("restore", snap)
    run("snapshot", fresh)
    assert before == json.loads(fresh.read_bytes())["before"]
    assert all(not p.exists() for p in photos)
    print(
        f"Restored 56 exact product records and removed {len(photos)} owned photos and sizes.",
        flush=True,
    )
    run("apply", snap)
    assert json.loads(snap.read_bytes())["after"] == image["after"]
