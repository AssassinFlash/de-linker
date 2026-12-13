"""Pin published row identities to the generation opened by this reader."""

from __future__ import annotations

import hashlib
import json
import sqlite3
from collections.abc import Callable, Iterator, Mapping
from contextlib import contextmanager
from threading import Lock

_RELEASE_KEYS = (
    "schema_version",
    "version",
    "activation_epoch",
    "source_revision",
    "model_identity_revision",
    "recipe_revision",
    "serving_revision",
)


class EvidenceGeneration:
    """One read-only connection. An actual release creates a new reader."""

    def __init__(self, db: sqlite3.Connection, meta: Mapping[str, str]) -> None:
        self._db = db
        self._release = {k: meta[k] for k in _RELEASE_KEYS if k in meta}
        self._sources: dict[int, bytes] | None = None
        self._lock = Lock()
        self._version: int | None = None

    @contextmanager
    def read(self, reload: Callable[[], None]) -> Iterator[int]:
        # Never publish a version until all source constraints have loaded.
        with self._lock:
            self._db.execute("SAVEPOINT evidence")
            try:
                version = self._db.execute("PRAGMA data_version").fetchone()[0]
                if version != self._version:
                    self._version = None
                    reload()
                    if self._sources is None:
                        # An incomplete release cannot acquire new rows later.
                        self._sources = {}
                    self._version = version
                yield version
            finally:
                self._db.execute("RELEASE evidence")

    def matches_release(self) -> bool:
        return self._release == dict(
            self._db.execute(
                "SELECT key,value FROM meta WHERE key IN (SELECT value FROM json_each(?))",
                (json.dumps(_RELEASE_KEYS),),
            )
        )

    def _bindings(self) -> dict[tuple[str, int], bytes]:
        """Pin the complete publication links used even by pre-association proofs."""
        groups: dict[tuple[str, int], list[tuple[str, str, str]]] = {}
        for sha, pid, did, revision, product in self._db.execute(
            "SELECT d.blob_sha256,d.product_id,d.document_id,d.document_revision,p.product_revision "
            "FROM publication_documents d JOIN publication_products p USING(product_id) "
            "ORDER BY d.document_id"
        ):
            groups.setdefault((sha, pid), []).append((did, revision, product))
        return {
            key: hashlib.sha256(json.dumps(links).encode()).digest()
            for key, links in groups.items()
        }

    def rows_by_product(self) -> dict[int, list[int]]:
        """Check only on open and after external commits, never per lookup.

        Losing an association must not make a shorter proof valid. Include
        its exact bytes without decoding or retaining every proof. Limit each
        product's link check to its source so other columns stay available.
        """
        rows: dict[int, list[int]] = {}
        sources: dict[int, bytes] = {}
        bindings = self._bindings()
        for row, sha, encoded, source, proof in self._db.execute(
            "SELECT c.rowid, c.doc_sha256, cp.product_ids, "
            "json_array(c.id,c.doc_sha256,c.page,c.kind,c.section,c.header,c.text,c.lang,"
            "cp.product_ids,d.doc_type,d.title_en,d.title_de,d.status,d.pages), CAST(s.proof AS BLOB) "
            "FROM chunk_products cp JOIN chunks c ON c.id=cp.chunk_id "
            "JOIN chunk_scopes s ON s.chunk_id=c.id JOIN documents d ON d.sha256=c.doc_sha256"
        ):
            products = json.loads(encoded)
            if not all((sha, pid) in bindings for pid in products):
                continue
            seal = hashlib.sha256(source.encode())
            for pid in products:
                seal.update(bindings[sha, pid])
            seal.update(proof)
            digest = seal.digest()
            if self._sources is None:
                sources[row] = digest
            elif self._sources.get(row) != digest:
                continue
            for pid in products:
                rows.setdefault(pid, []).append(row)
        if self._sources is None:
            self._sources = sources
        return rows
