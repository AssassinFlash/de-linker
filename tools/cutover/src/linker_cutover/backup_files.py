"""Backup filenames and byte integrity checks, independent of retention and deployment."""

import gzip
import hashlib
from pathlib import Path

MANIFEST = "manifest.json"

DUMP = "db.sql.gz"

OPTIONS = "options.json"


def sha256(path: Path) -> str:
    """The SHA-256 of a file, read in chunks so a database dump fits in memory."""
    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for block in iter(lambda: handle.read(1024 * 1024), b""):
            digest.update(block)
    return digest.hexdigest()


def readable_gzip(path: Path) -> bool:
    """Whether the file is a gzip stream that decompresses to its end.

    Read to the end, not just the header: gzip's CRC and length live in the
    last eight bytes, so a dump truncated by a dropped connection decompresses
    happily for as far as it goes and only fails here. A backup that cannot be
    imported is not a backup, and this is the cheapest place to find out.
    """
    try:
        with gzip.open(path, "rb") as handle:
            for _ in iter(lambda: handle.read(1024 * 1024), b""):
                pass
    except (OSError, EOFError):
        return False
    return True
