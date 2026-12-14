"""A slow encoder must not own the published document reader."""

import json
from concurrent.futures import ThreadPoolExecutor
from contextlib import closing
from pathlib import Path
from threading import Event

import pytest
from test_publication import authority
from test_publication_columns import chunks, index, manifest
from test_retrieval import AxisEncoder
from test_scoped_knowledge import catalogue

from linker_genie.knowledge import KnowledgeSearch, KnowledgeUnavailable
from linker_genie.publication import Snapshot
from linker_genie.retrieval import DocumentIndex


def test_more_hits_on_the_same_page_do_not_repeat_citation_or_neighbour_reads(
    tmp_path: Path,
) -> None:
    permission = Snapshot.read(manifest())
    with closing(index(tmp_path, chunks())) as loaded:
        # Warm permissions and the first FTS5 configuration read. Whether one
        # or several rows rank, the same six passages exhaust the datasheet.
        loaded.search("Nominal Input Voltage", "en", [3586], publication=permission)
        reads: list[int] = []
        for k in (1, 8):
            statements: list[str] = []
            loaded._db.set_trace_callback(statements.append)
            hits = loaded.search(
                "Nominal Input Voltage",
                "en",
                [3586],
                doc_types=("datasheet",),
                k=k,
                publication=permission,
            )
            loaded._db.set_trace_callback(None)
            assert len({hit.chunk_id for hit in hits}) == 6
            assert all(hit.document_id and hit.document_revision for hit in hits)
            reads.append(sum(sql.startswith("SELECT ") for sql in statements))
        assert reads[0] == reads[1]


def test_absent_document_kind_does_not_spend_a_query_or_trip_the_circuit(
    tmp_path: Path,
) -> None:
    calls: list[str] = []

    class OfflineEncoder(AxisEncoder):
        def embed_query(self, text: str) -> bytes:
            calls.append(text)
            raise OSError("offline")

    with (
        closing(index(tmp_path, chunks())) as loaded,
        closing(authority(manifest())) as woo,
    ):
        loaded.encoder = OfflineEncoder()
        search = KnowledgeSearch(lambda: loaded, woo)
        missing = search.search(
            {"query": "Manual", "lang": "en", "product_ids": [3586]},
            doc_types=("manual",),
        )
        assert missing["hits"] == []
        assert calls == []
        assert loaded.ranking == "rrf"

        # The model has a datasheet. A real attempt must still run, and a
        # provider outage must still fall back to the authorized passages.
        result = search.search(
            {"query": "Standby Power", "lang": "en", "product_ids": [3586]},
            doc_types=("manual", "datasheet"),
        )
        assert calls == ["Standby Power"]
        assert result["ranking"] == "keywords"
        assert {hit["doc_type"] for hit in result["hits"]} == {"datasheet"}


def test_published_document_kind_must_match_as_a_whole_value(tmp_path: Path) -> None:
    with closing(index(tmp_path, chunks())) as loaded:
        # A stray scalar must not turn exact type matching into a substring test.
        assert not loaded.search(
            "Standby Power",
            "en",
            [3586],
            doc_types="not-a-datasheet",
            publication=Snapshot.read(manifest()),
        )


def test_encoder_wait_does_not_lock_the_index_or_expand_permission(
    tmp_path: Path,
) -> None:
    started, release = Event(), Event()

    class SlowEncoder(AxisEncoder):
        def embed_query(self, text: str) -> bytes:
            started.set()
            release.wait(timeout=3)
            raise OSError("offline")

    loaded = index(tmp_path, chunks())
    loaded.encoder = SlowEncoder()
    search = KnowledgeSearch(lambda: loaded, authority(manifest()))
    with ThreadPoolExecutor(2) as pool:
        try:
            waiting = pool.submit(
                search, {"query": "Standby Power", "lang": "en", "product_ids": [3586]}
            )
            assert started.wait(2)
            probe = pool.submit(search.loaded)
            assert probe.result(timeout=0.5)["index_version"] == loaded.version
            release.set()
            result = waiting.result(timeout=2)
            assert result["ranking"] == "keywords"
            assert result["hits"]
            assert "IP66" not in str(result["hits"])
        finally:
            release.set()
            pool.shutdown(wait=True)
            loaded.close()


def test_index_switch_during_encoder_wait_cannot_serve_an_old_hit(
    tmp_path: Path,
) -> None:
    started, release = Event(), Event()

    class SlowEncoder(AxisEncoder):
        def embed_query(self, text: str) -> bytes:
            started.set()
            release.wait(timeout=3)
            raise OSError("offline")

    newer = tmp_path / "new"
    newer.mkdir()
    first = index(tmp_path, chunks())
    second = index(newer, chunks())
    first.encoder = SlowEncoder()
    current = [first]
    search = KnowledgeSearch(lambda: current[0], authority(manifest()))
    try:
        with ThreadPoolExecutor(2) as pool:
            pending = pool.submit(
                search, {"query": "Standby Power", "lang": "en", "product_ids": [3586]}
            )
            assert started.wait(2)
            current[0] = second
            release.set()
            with pytest.raises(KnowledgeUnavailable, match="index changed"):
                pending.result(timeout=2)
    finally:
        release.set()
        first.close()
        second.close()


def test_busy_encoder_falls_back_without_reporting_vector_success(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    from threading import BoundedSemaphore

    from linker_genie import query_vectors

    loaded = index(tmp_path, chunks())
    loaded.encoder = AxisEncoder()
    search = KnowledgeSearch(lambda: loaded, authority(manifest()))
    monkeypatch.setattr(query_vectors, "_SLOTS", BoundedSemaphore(0))
    try:
        response = search(
            {"query": "Standby Power", "lang": "en", "product_ids": [3586]}
        )
        assert response["ranking"] == "keywords"
        assert response["hits"]
        assert loaded.ranking == "rrf"
    finally:
        loaded.close()


def test_a_short_result_does_not_fetch_the_whole_document_body(tmp_path: Path) -> None:
    catalogue(tmp_path, other_rows=192)
    with closing(DocumentIndex(tmp_path / "index.sqlite", AxisEncoder())) as loaded:
        rows = list(loaded._db.execute("SELECT rowid, id FROM chunks ORDER BY rowid"))
        order = [(key, 1.0) for key, _ in rows]
        statements: list[str] = []
        loaded._db.set_trace_callback(statements.append)
        # Read the first body, then stop consuming a much longer scored list.
        first = next(loaded._read_hits(order, "en"))
        loaded._db.set_trace_callback(None)
        assert (first[0], first[1].chunk_id) == tuple(rows[0])
        (query,) = [sql for sql in statements if "FROM chunks c JOIN documents" in sql]
        ids = json.loads(query.split("json_each('", 1)[1].split("')", 1)[0])
        assert len(ids) <= 32
        # Batches preserve order, including the last short page and repeated rows.
        order = list(reversed(order)) + order[:2]
        assert [row for row, _ in loaded._read_hits(order, "en")] == [
            r[0] for r in order
        ]
