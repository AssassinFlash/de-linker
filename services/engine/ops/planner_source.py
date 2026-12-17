#!/usr/bin/env python3
"""Pack and verify the reviewed Git source closure for a Planner release."""

from __future__ import annotations

import argparse
import hashlib
import json
import re
import sys
from pathlib import Path
from typing import Any

MANIFEST = ".git-source-manifest.json"
REQUIRED = {
    ".python-version",
    "pyproject.toml",
    "uv.lock",
    # The postcode table the engine reads. It held Germany only until
    # 2026-11-15; the European one carries every country the site sells into.
    "data/plz_eu.csv.gz",
    "ops/planner_source.py",
    "ops/planner_release.py",
    "ops/release_source.py",
}
ROOTS = {"src", "schemas", "data", "ops"}


# Review changes to the shared helper before updating both entrypoints.
SOURCE_SHA256 = "f3cfb4e9d0a91535db728a231f946c8286ec0d0945bd36be07375c8b6f14f96b"


def source_tools(blobs: dict[str, str] | None = None) -> tuple[dict[str, Any], bytes]:
    """Check and load the same bytes, including when validating an older release."""
    path = Path(__file__).with_name("release_source.py")
    if path.is_symlink() or not path.is_file():
        raise ValueError("reviewed release source helper required")
    data = path.read_bytes()
    if hashlib.sha256(data).hexdigest() != SOURCE_SHA256:
        raise ValueError("unreviewed release source helper")
    if blobs is not None:
        oid = hashlib.sha1(
            b"blob " + str(len(data)).encode() + b"\0" + data
        ).hexdigest()
        if blobs.get("ops/release_source.py") != oid:
            raise ValueError("Planner source helper differs from reviewed Git blob")
    tools: dict[str, Any] = {}
    exec(compile(data, str(path), "exec"), tools)
    return tools, data


def check_manifest(path: Path) -> None:
    """Reject incomplete, changed, linked or extra inputs in a new release."""
    manifest_file = path / MANIFEST
    if manifest_file.is_symlink() or not manifest_file.is_file():
        raise ValueError("reviewed Planner source manifest required")
    manifest = json.loads(manifest_file.read_bytes())
    if not isinstance(manifest, dict) or set(manifest) != {
        "revision",
        "blobs",
        "baseline",
    }:
        raise ValueError("invalid Planner source manifest")
    revision, blobs, baseline = (manifest[k] for k in ("revision", "blobs", "baseline"))
    if (
        not isinstance(revision, str)
        or re.fullmatch(r"[0-9a-f]{40}", revision) is None
        or not isinstance(blobs, dict)
        or not REQUIRED.issubset(blobs)
        or not ROOTS.issubset(
            {Path(k).parts[0] for k in blobs if isinstance(k, str) and k}
        )
        or any(
            not isinstance(k, str)
            or not isinstance(v, str)
            or re.fullmatch(r"[0-9a-f]{40}", v) is None
            for k, v in blobs.items()
        )
        or baseline != {"revision": revision, "blobs": blobs}
    ):
        raise ValueError("incomplete Planner Git closure")
    allowed = {Path(name).parts[0] for name in blobs} | {MANIFEST, ".venv", ".deploy"}
    if any(entry.name not in allowed for entry in path.iterdir()):
        raise ValueError("untracked Planner root input")
    tools, _ = source_tools(blobs)
    tools["verify_source"](path, blobs)


def archive(repository: Path, revision: str) -> bytes:
    """Return one in-memory archive from the exact reviewed Git commit."""
    operator = Path(__file__)
    if operator.is_symlink():
        raise ValueError("linked Planner operator")
    tools, data = source_tools()
    payload: bytes = tools["archive"](
        repository,
        revision,
        revision,
        operators={
            "planner_source.py": operator.read_bytes(),
            "release_source.py": data,
        },
        required=REQUIRED,
        directories=ROOTS,
    )
    return payload


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--repository", type=Path, required=True)
    parser.add_argument("--revision", required=True)
    args = parser.parse_args()
    sys.stdout.buffer.write(archive(args.repository, args.revision))


if __name__ == "__main__":
    main()
