"""Permission and the text it licenses must belong to one SQLite read snapshot."""

import sqlite3
from concurrent.futures import ThreadPoolExecutor
from contextlib import closing
from pathlib import Path
from threading import Event

import pytest
from test_publication import authority
from test_retrieval import AxisEncoder
from test_scoped_knowledge import catalogue

from linker_genie.knowledge import KnowledgeSearch
from linker_genie.publication import Snapshot
from linker_genie.retrieval import DocumentIndex


def replace_text(writer: sqlite3.Connection) -> None:
    writer.execute(
        "UPDATE chunks SET text=(SELECT text FROM chunks WHERE id='sheet-2') WHERE id='sheet-1'"
    )


def test_reloading_the_same_release_does_not_bless_replaced_source_text(
    tmp_path: Path,
) -> None:
    snapshot = Snapshot.read(catalogue(tmp_path))
    path = tmp_path / "index.sqlite"
    with (
        closing(DocumentIndex(path, encoder=None)) as index,
        closing(sqlite3.connect(path)) as writer,
    ):
        before = index.permissions(snapshot, None)
        with writer:
            original = writer.execute(
                "SELECT text FROM chunks WHERE id='sheet-1'"
            ).fetchone()[0]
            replace_text(writer)
        assert not index.search("input power", "en", [1], publication=snapshot)
        assert not index.permissions(snapshot, [101])
        assert [
            p["document_id"] for p in index.permissions(snapshot, None).values()
        ] == ["sheet-2"]
        with writer:
            writer.execute("UPDATE chunks SET text=? WHERE id='sheet-1'", (original,))
        assert index.permissions(snapshot, None) == before


@pytest.mark.parametrize(
    "key",
    [
        "version",
        "source_revision",
        "serving_revision",
        "recipe_revision",
        "activation_epoch",
    ],
)
def test_an_open_reader_cannot_claim_a_different_release(
    tmp_path: Path, key: str
) -> None:
    snapshot = Snapshot.read(catalogue(tmp_path))
    path = tmp_path / "index.sqlite"
    with closing(DocumentIndex(path, encoder=None)) as index:
        assert index.permissions(snapshot, [1])
        with closing(sqlite3.connect(path)) as writer, writer:
            writer.execute("INSERT OR REPLACE INTO meta VALUES (?,?)", (key, "2"))
        assert not index.permissions(snapshot, [1])


def test_a_waiting_encoder_releases_the_reader_for_an_independent_permission(
    tmp_path: Path,
) -> None:
    snapshot = Snapshot.read(catalogue(tmp_path))
    path = tmp_path / "index.sqlite"
    started, release = Event(), Event()

    class Slow(AxisEncoder):
        def embed_query(self, text: str) -> bytes:
            started.set()
            release.wait(timeout=4)
            return super().embed_query(text)

    with (
        closing(DocumentIndex(path, encoder=Slow())) as index,
        ThreadPoolExecutor(2) as pool,
    ):
        pending = pool.submit(
            index.search, "input power", "en", [101], publication=snapshot
        )
        try:
            assert started.wait(timeout=2)
            independent = pool.submit(index.permissions, snapshot, [102], "de")
            (permit,) = independent.result(timeout=1).values()
            assert permit["product_ids"] == [2]
            assert permit["title"] == "H2-30K-T3 Datenblatt"
            snapshot.documents["sheet-1"]["product_ids"] = []
        finally:
            release.set()
        assert not pending.result(timeout=2)


@pytest.mark.parametrize("fallback", [False, True])
@pytest.mark.parametrize("change_identity", [False, True])
def test_commit_during_encoding_cannot_attach_a_permit_to_replaced_text(
    tmp_path: Path, fallback: bool, change_identity: bool
) -> None:
    raw = catalogue(tmp_path)
    snapshot = Snapshot.read(raw)
    path = tmp_path / "index.sqlite"
    commits: list[bool] = []

    class Switching(AxisEncoder):
        def embed_query(self, text: str) -> bytes:
            with closing(sqlite3.connect(path, timeout=0.5)) as writer, writer:
                replace_text(writer)
                if change_identity:
                    writer.execute(
                        "UPDATE meta SET value='changed' WHERE key='model_identity_revision'"
                    )
            commits.append(True)
            if fallback:
                raise OSError("encoder unavailable")
            return super().embed_query(text)

    with (
        closing(DocumentIndex(path, encoder=Switching())) as index,
        closing(authority(raw)) as woo,
    ):
        assert index.permissions(snapshot, [101])
        payload = KnowledgeSearch(lambda: index, woo).search(
            {"query": "PV input power", "lang": "en", "product_ids": [101]}, snapshot
        )
        assert commits == [True]
        assert not payload["hits"]
        if change_identity:
            assert not index.permissions(snapshot, [101])


def test_keyword_ranking_and_neighbours_use_the_snapshot_that_authorized_them(
    tmp_path: Path,
) -> None:
    raw = catalogue(tmp_path)
    snapshot = Snapshot.read(raw)
    path = tmp_path / "index.sqlite"
    commits: list[bool] = []
    with closing(sqlite3.connect(path)) as writer:
        assert writer.execute("PRAGMA journal_mode=wal").fetchone() == ("wal",)

        def edit_during_ranking(sql: str) -> None:
            if "chunks_fts" in sql and not commits:
                with writer:
                    replace_text(writer)
                    writer.execute(
                        "UPDATE meta SET value='changed' WHERE key='model_identity_revision'"
                    )
                commits.append(True)

        with closing(DocumentIndex(path, encoder=None)) as index:
            assert index.permissions(snapshot, [101])
            index._db.set_trace_callback(edit_during_ranking)
            hits = index.search("PV input power", "en", [101], publication=snapshot)
            index._db.set_trace_callback(None)
            assert commits == [True]
            assert [hit.text for hit in hits] == ["H2-20K-T3 PV input power 20 kW"]
            assert not index.permissions(snapshot, [101])
