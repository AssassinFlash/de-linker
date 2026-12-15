"""Preview, publish or restore the bilingual architectural homepage."""

from __future__ import annotations

import argparse
import json
import shutil
from pathlib import Path
from urllib.parse import urlsplit

import reviewed_page_pair as wp
from reviewed_page_pair import changes, verify_published, write

ROOT = Path(__file__).resolve().parents[2]
TEMPLATES = ROOT / "plugins/linker-commerce/content/livecanvas"
MEDIA_SUFFIXES = {".webp", ".mp4"}


def planned(ids: tuple[int, int]) -> dict[str, str]:
    """Read the published EN and DE homepage templates as target content."""
    return {
        str(ids[0]): (TEMPLATES / "home/home-en.html").read_text().strip(),
        str(ids[1]): (TEMPLATES / "de/home.html").read_text().strip(),
    }


def sync_media(media_dir: Path, wp_root: Path) -> int:
    """Copy packaged WebP and MP4 files into the site's uploads directory."""
    target = wp_root / "wp-content/uploads/linker/home"
    target.mkdir(parents=True, exist_ok=True)
    copied = 0
    for source in sorted(media_dir.rglob("*")):
        if not source.is_file() or source.suffix.lower() not in MEDIA_SUFFIXES:
            continue
        destination = target / source.name
        if not destination.is_file() or destination.read_bytes() != source.read_bytes():
            shutil.copy2(source, destination)
            copied += 1
        if destination.stat().st_size != source.stat().st_size:
            raise RuntimeError(f"Media size mismatch after copy: {source.name}")
    return copied


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--wp", required=True, help="WP-CLI command prefix")
    parser.add_argument("--en", type=int, default=13)
    parser.add_argument("--de", type=int, default=6913)
    action = parser.add_mutually_exclusive_group()
    action.add_argument(
        "--apply", action="store_true", help="Publish the bilingual homepage pair"
    )
    action.add_argument("--restore", type=Path, metavar="BACKUP")
    parser.add_argument("--backup", type=Path, help="Local pre-release page pair")
    parser.add_argument(
        "--media-dir", type=Path, help="Packaged WebP and MP4 directory"
    )
    parser.add_argument("--wp-root", type=Path, help="WordPress root directory")
    args = parser.parse_args()

    ids = args.en, args.de
    current = wp.read(args.wp, *ids)
    site = current["home"]
    if args.restore:
        backup = json.loads(args.restore.read_text())
        original = backup["before"]
        if (
            original["home"] != site
            or original["pages"].keys() != current["pages"].keys()
        ):
            raise ValueError("The recovery point belongs to another homepage pair")
        if current == original:
            print(f"{site} {ids}: homepage pair already restored")
            return
        verify_published(backup, current)
        saved = write(args.wp, ids, current, original["pages"], original["metadata"])
        if saved != original:
            raise RuntimeError("The original homepage pair did not read back")
        print(f"{site} {ids}: original homepages and translation metadata restored")
        return

    after = planned(ids)
    path = args.backup or (
        Path.home()
        / "de-linker-data"
        / "acceptance"
        / "home-architectural-v1"
        / f"{site_host(site)}-{args.en}-{args.de}.json"
    )
    if after == current["pages"]:
        if args.apply and path.exists():
            verify_published(json.loads(path.read_text()), current)
        print(f"{site} {ids}: architectural homepages already in place")
        return
    if not args.apply:
        print(f"{site} {ids}: replace the bilingual homepages")
        for post, language in zip(ids, ("EN", "DE"), strict=True):
            before = current["pages"][str(post)]
            print(
                f"  {language} {post}: {len(before)} -> {len(after[str(post)])} chars"
            )
        return
    metadata = current["metadata"]
    if current["current"]:
        preview = wp.invoke(
            args.wp,
            {
                "mode": "preview_page_adoption",
                "changes": changes(ids, current["pages"], after),
            },
        )
        metadata = preview["expected_metadata"]
    snapshot = {"before": current, "published_pages": after}
    if metadata != current["metadata"]:
        snapshot["published_metadata"] = metadata
    path.parent.mkdir(parents=True, exist_ok=True)
    if path.exists():
        if json.loads(path.read_text()) != snapshot:
            raise ValueError("The recovery point contains a different homepage pair")
    else:
        with path.open("x") as backup_file:
            json.dump(snapshot, backup_file, ensure_ascii=False)
    if args.media_dir is not None and args.wp_root is not None:
        sync_media(args.media_dir, args.wp_root)
    write(args.wp, ids, current, after, metadata, adopt=current["current"])
    print(f"{site} {ids}: published and verified both homepages; recovery point {path}")


def site_host(site: str) -> str:
    """Host used in the default recovery point filename."""
    return urlsplit(site).netloc.replace(":", "-")


if __name__ == "__main__":
    main()
