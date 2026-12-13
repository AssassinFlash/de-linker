"""Cold loads prepare immutable source rows, never a live publication grant."""

from __future__ import annotations

import sqlite3
from contextlib import closing
from copy import deepcopy
from pathlib import Path
from typing import Any

import pytest
from test_publication_columns import ESA, chunks
from test_publication_compiler import compiled_index, manifest

from linker_genie import indexed_evidence
from linker_genie.publication import Snapshot
from linker_genie.table_projection import unqualified_table_columns


def test_load_prepares_table_context_once_without_freezing_permissions(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    calls = []
    original = unqualified_table_columns

    def traced(*args: Any, **kwargs: Any) -> dict[str, str]:
        calls.append(len(args[0]))
        return original(*args, **kwargs)

    monkeypatch.setattr(indexed_evidence, "unqualified_table_columns", traced)
    snapshot = Snapshot.read(manifest())
    index = compiled_index(tmp_path, ESA, chunks(ESA))
    try:
        assert len(calls) == 1 and calls[0] > 0
        first = index.permissions(snapshot, [6321])
        assert first
        assert first == index.permissions(snapshot, None)
        assert index.permissions(snapshot, [1949]) == {}
        changed = deepcopy(snapshot)
        changed.products[6321]["product_revision"] = "replaced"
        assert index.permissions(changed, [6321]) == {}
        unlinked = deepcopy(snapshot)
        for doc in unlinked.documents.values():
            if 6321 in doc["product_ids"]:
                doc["product_ids"].remove(6321)
        assert index.permissions(unlinked, [6321]) == {}
        assert first == index.permissions(snapshot, [6321])
        assert len(calls) == 1
    finally:
        index.close()


def test_interrupted_refresh_never_reuses_incomplete_table_evidence(
    tmp_path: Path,
) -> None:
    snapshot = Snapshot.read(manifest())
    with closing(compiled_index(tmp_path, ESA, chunks(ESA))) as index:
        before = index.permissions(snapshot, [6321])
        assert before
        with closing(sqlite3.connect(index.path)) as writer, writer:
            writer.execute("INSERT INTO meta VALUES ('test_refresh','1')")

        def interrupt(
            _action: int, table: str | None, column: str | None, *_: Any
        ) -> int:
            if table == "chunks" and column == "kind":
                return sqlite3.SQLITE_DENY
            return sqlite3.SQLITE_OK

        index._db.set_authorizer(interrupt)
        for _ in range(2):
            with pytest.raises(sqlite3.DatabaseError):
                index.permissions(snapshot, [6321])
        index._db.set_authorizer(None)
        assert not index._db.in_transaction
        assert index.permissions(snapshot, [6321]) == before


def test_shared_catalogue_scan_preserves_unicode_and_live_model_boundaries() -> None:
    from linker_genie.source_models import mentions_other_model, model_pattern

    samples = [
        "CHS2-10",
        "CHS2-100-A",
        "LX\nC101-10",
        "ſEC3000C",
        "İK-10",
        "GX-1.0 / GX-1",
        "SUN.10",
        "X-GX-1-S",
        "CHS2-11kW",
    ]
    for labels in (
        {"chs2-10", "chs2-100-a", "lx c101-10", "sec3000c", "ik-10", "gx-1", "sun.10"},
        {"chs2-11kw", "gx-1.0", "sun"},
    ):
        for text in samples:
            for model in labels:
                expected = any(
                    label != model and model_pattern(label).search(text)
                    for label in labels
                )
                assert mentions_other_model(text, model, labels) is expected


def test_source_ids_allow_only_original_duplicate_suffixes() -> None:
    import hashlib

    from linker_genie.table_projection import native_chunk_id_matches

    body = "| Limit | 150 |"
    digest = hashlib.sha256(("table\0" + body).encode()).hexdigest()[:8]
    cid = ESA[:12] + "-p3-" + digest
    for suffix in (
        "",
        "-2",
        "-9",
        "-10",
        "-126",
        "-1",
        "-01",
        "-3\n",
        " -3",
        "-12x",
        "--2",
    ):
        assert native_chunk_id_matches(ESA, 3, "table", body, cid + suffix) == (
            suffix in {"", "-2", "-9", "-10", "-126"}
        )


def test_model_set_caches_do_not_leak_changes_between_catalogues() -> None:
    from linker_genie.source_models import family_labels, model_shapes

    labels = {"chs2-30k-x", "sec3000c"}
    first = family_labels(labels)
    shapes = model_shapes(labels)
    first.clear()
    shapes.clear()
    assert family_labels(labels) == {"chs2"}
    assert "chs" in model_shapes(labels)
    assert not family_labels(labels | {"chs2"})
