"""Verify a local paired publication before switching either selector."""

from __future__ import annotations

import json
import sqlite3
from contextlib import closing
from pathlib import Path
from typing import Any


def _check_coverage(db: sqlite3.Connection, meta: dict[str, str]) -> None:
    from linker_genie.publication_scope import (
        projection_group_matches,
        projection_page_matches,
    )

    if (
        json.loads(meta.get("materialization_complete", "null")) is not True
        or json.loads(meta.get("preparation_complete", "null")) is not True
        or json.loads(meta.get("unprepared_documents", "null")) != []
    ):
        raise RuntimeError("paired candidate coverage is incomplete")
    sources: dict[tuple[str, int], set[str]] = {}
    for sha, pid, did in db.execute(
        "SELECT blob_sha256,product_id,document_id FROM publication_documents"
    ):
        sources.setdefault((sha, pid), set()).add(did)
    for page, proof in db.execute(
        "SELECT c.page, s.proof FROM chunk_scopes s LEFT JOIN chunks c ON c.id=s.chunk_id"
    ):
        scope = json.loads(proof)
        if not projection_page_matches(scope, page):
            raise RuntimeError("paired candidate projection page differs from source")
        if not projection_group_matches(scope, sources):
            raise RuntimeError(
                "paired candidate source group differs from original links"
            )


def require_coverage(directory: Path, before: dict[str, Any], epoch: int) -> None:
    """Verify an ordinary runtime switch even when it has no vector reuse guard."""
    path = directory / "index.sqlite"
    with closing(
        sqlite3.connect(path.resolve(strict=True).as_uri() + "?mode=ro", uri=True)
    ) as db:
        meta = dict(db.execute("SELECT key,value FROM meta"))
        if (
            meta["version"] != directory.name
            or int(meta["activation_epoch"]) != epoch
            or epoch <= before["activation_epoch"]
        ):
            raise RuntimeError("unexpected paired generation")
        _check_coverage(db, meta)


def reuse_digest(
    path: Path, version: str, epoch: int, *, candidate: bool = False
) -> tuple[int, str]:
    """Compare existing chunk and vector bytes independently of lease metadata."""
    import hashlib

    import sqlite_vec

    from linker_genie.embedding import GeminiEmbedder

    with closing(
        sqlite3.connect(f"{path.resolve(strict=True).as_uri()}?mode=ro", uri=True)
    ) as db:
        db.enable_load_extension(True)
        sqlite_vec.load(db)
        db.enable_load_extension(False)
        meta = dict(db.execute("SELECT key,value FROM meta"))
        if (
            meta["version"] != version
            or int(meta["activation_epoch"]) != epoch
            or json.loads(meta["embedding_fingerprint"]) != GeminiEmbedder.fingerprint
        ):
            raise RuntimeError("reuse requires the exact Gemini generation")
        # A ready native job may legitimately report incomplete preparation.
        # For a reviewed rebuild of the same Woo source require full coverage
        # before activation. Keep incomplete prior builds readable for repair.
        if candidate:
            _check_coverage(db, meta)
        chunks = dict(
            db.execute("SELECT rowid, json_array(id,header,text) FROM chunks")
        )
        rows = []
        for row, vector in db.execute("SELECT rowid,embedding FROM chunks_vec"):
            if row not in chunks or len(vector) != 4 * GeminiEmbedder.dimensions:
                raise RuntimeError("invalid vector in Gemini generation")
            rows.append(hashlib.sha256(chunks.pop(row).encode() + vector).digest())
        if chunks or not rows:
            raise RuntimeError("incomplete Gemini generation")
        return len(rows), hashlib.sha256(b"".join(sorted(rows))).hexdigest()


def verify_projections(
    expected: str, directory: Path, before: dict[str, Any], epoch: int
) -> None:
    """Verify every candidate chunk and vector against the offline review."""
    count, digest = reuse_digest(
        directory / "index.sqlite", directory.name, epoch, candidate=True
    )
    if digest != expected or epoch <= before["activation_epoch"]:
        raise RuntimeError("paired projection digest or epoch differs from review")
    print(
        json.dumps({"reviewed_vectors": count, "chunk_vector_sha256": digest}),
        flush=True,
    )


def verify_reuse(
    original: Path, directory: Path, before: dict[str, Any], epoch: int
) -> None:
    old = reuse_digest(original, before["index_version"], before["activation_epoch"])
    new = reuse_digest(
        directory / "index.sqlite", directory.name, epoch, candidate=True
    )
    if old != new or epoch <= before["activation_epoch"]:
        raise RuntimeError("paired generation did not retain existing vectors")
    print(
        json.dumps({"reused_vectors": new[0], "chunk_vector_sha256": new[1]}),
        flush=True,
    )
