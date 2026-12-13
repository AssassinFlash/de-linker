"""Prepare page counts for large Woo PDFs from the existing local inventory.

Run python3 tools/faq/previews.py after refreshing the Woo inventory and PDFs.
No credentials, uploads or changes to the original PDF/knowledge store.
"""

from __future__ import annotations

import argparse
import hashlib
import json
import re
import subprocess
from pathlib import Path
from typing import Any
from urllib.parse import urlsplit

OUTPUT = (
    Path(__file__).resolve().parents[2]
    / "plugins/linker-commerce/data/document-pages.json"
)


def path_hint(url: str) -> int:
    """Small JS lookup hint only. Full path and SHA are authorized independently."""
    value = 0
    for char in urlsplit(url).path:
        value = (31 * value + ord(char)) & 0xFFFFFFFF
    return value


def index_previews(
    documents: list[dict[str, Any]], pdf_dir: Path, minimum: int = 3_000_000
) -> dict[str, Any]:
    pages: dict[str, int] = {}
    paths: set[int] = set()
    for doc in documents:
        digest = doc["sha256"]
        if not re.fullmatch("[0-9a-f]{64}", digest):
            raise ValueError("Invalid SHA-256")
        source = pdf_dir / f"{digest}.pdf"
        if source.stat().st_size < minimum:
            continue
        if hashlib.sha256(source.read_bytes()).hexdigest() != digest:
            raise ValueError(f"{source}: SHA-256 mismatch")
        info = subprocess.check_output(
            ["pdfinfo", "-f", "1", "-l", "999", str(source)], timeout=30
        ).decode(errors="replace")
        count = int(re.findall(r"^Pages:\s+(\d+)", info, re.M)[0])
        sizes = re.findall(r"^Page\s+\d+ size:\s+([\d.]+) x ([\d.]+)", info, re.M)
        # Only known-size pages enter the on-demand 132 dpi rasterizer.
        if len(sizes) != count or any(max(map(float, size)) > 1440 for size in sizes):
            raise ValueError(f"{source}: check page count and dimensions")
        pages[digest] = count
        paths.update(path_hint(url) for url in doc["urls"])
    return {"pages": pages, "paths": sorted(paths)}


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--data", type=Path, default=Path.home() / "de-linker-data")
    args = parser.parse_args()
    inventory = json.loads((args.data / "index/inventory.json").read_text())
    result = index_previews(inventory["documents"], args.data / "pdf")
    OUTPUT.write_text(json.dumps(result, indent=2, sort_keys=True) + "\n")
