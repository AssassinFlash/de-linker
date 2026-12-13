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

    def rows_by_product(self) -> dict[int, list[int]]:
        """Check only on open and after external commits, never per lookup.

        Simple single-model grants can survive a text replacement under the
        same chunk ID. Bind the original content and product assignment to
        the row used by both rankings. An edit invalidates just that source.
        """
        rows: dict[int, list[int]] = {}
        sources: dict[int, bytes] = {}
        for row, encoded, source in self._db.execute(
            "SELECT c.rowid, cp.product_ids, "
            "json_array(c.id,c.doc_sha256,c.page,c.kind,c.section,c.header,c.text,c.lang,cp.product_ids) "
            "FROM chunk_products cp JOIN chunks c ON c.id=cp.chunk_id"
        ):
            digest = hashlib.sha256(source.encode()).digest()
            if self._sources is None:
                sources[row] = digest
            elif self._sources.get(row) != digest:
                continue
            for pid in json.loads(encoded):
                rows.setdefault(pid, []).append(row)
        if self._sources is None:
            self._sources = sources
        return rows
