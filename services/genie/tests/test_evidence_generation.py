"""Permission and the text it licenses must belong to one SQLite read snapshot."""

import json
import sqlite3
from concurrent.futures import ThreadPoolExecutor
from contextlib import closing
from pathlib import Path
from threading import Event

import pytest
from test_chunking import Words
from test_publication import authority, manifest
from test_retrieval import AxisEncoder
from test_scoped_knowledge import catalogue
from test_table_compiler_axis import write_index
from test_table_projection_boundaries import LEFT, RIGHT, cell, header, original

from index.table_compiler import compile_scopes
from linker_genie.knowledge import KnowledgeSearch
from linker_genie.publication import Snapshot
from linker_genie.retrieval import DocumentIndex


def test_shortening_a_proof_cannot_restore_a_revoked_table_column(
    tmp_path: Path,
) -> None:
    raw = manifest()
    for item, name in zip(raw["products"], (LEFT, RIGHT), strict=True):
        item["model"] = name
    raw["documents"].append(
        {
            **raw["documents"][0],
            "document_id": "second",
            "document_revision": "second-1",
            "product_ids": [1],
            "url": "https://site.test/second.pdf",
        }
    )
    raw["products"][0]["documents"].append("second")
    table = original(
        f"| Model | {LEFT} | {RIGHT} |\n| Current (A) | 12 | 19 |",
        [*header(), cell(1, 0, "Current (A)"), cell(1, 1, "12"), cell(1, 2, "19")],
    )
    with closing(authority(raw)) as woo:
        chunks, proofs = compile_scopes([table], raw, woo, Words(), 120)
    path = write_index(tmp_path, raw, chunks, proofs)
    cid = next(
        key
        for key, proof in proofs.items()
        if proof["basis"] == "table_projection" and proof["product_ids"] == [1]
    )
    snapshot = Snapshot.read(raw)
    with (
        closing(DocumentIndex(path, encoder=None)) as index,
        closing(sqlite3.connect(path)) as writer,
    ):
        assert index.permissions(snapshot, [1])
        del snapshot.documents["second"]
        assert not index.permissions(snapshot, [1])
        other = index.permissions(snapshot, [2])
        assert [permit["product_ids"] for permit in other.values()] == [[2]]
        proof_text = writer.execute(
            "SELECT proof FROM chunk_scopes WHERE chunk_id=?", (cid,)
        ).fetchone()[0]
        shortened = json.loads(proof_text)
        assert {a["document_id"] for a in shortened["associations"]} == {
            "doc",
            "second",
        }
        shortened["associations"] = [
            a for a in shortened["associations"] if a["document_id"] == "doc"
        ]
        with writer:
            writer.execute(
                "UPDATE chunk_scopes SET proof=? WHERE chunk_id=?",
                (json.dumps(shortened), cid),
            )
        assert not index.permissions(snapshot, [1])
        assert not index.search("Current", "en", [1], publication=snapshot)
        assert index.permissions(snapshot, [2]) == other
        with closing(DocumentIndex(path, encoder=None)) as reopened:
            assert not reopened.permissions(snapshot, [1])
            assert not reopened.search("Current", "en", [1], publication=snapshot)
            assert reopened.permissions(snapshot, [2]) == other
        # Editing both lists to agree cannot erase a source binding recorded
        # in publication_documents. A fresh reader has no prior object cache.
        shortened["document_ids"] = ["doc"]
        with writer:
            writer.execute(
                "UPDATE chunk_scopes SET proof=? WHERE chunk_id=?",
                (json.dumps(shortened), cid),
            )
        with closing(DocumentIndex(path, encoder=None)) as reopened:
            assert not reopened.permissions(snapshot, [1])
            assert reopened.permissions(snapshot, [2]) == other
        with writer:
            writer.execute(
                "UPDATE chunk_scopes SET proof=? WHERE chunk_id=?", (proof_text, cid)
            )
        assert not index.permissions(snapshot, [1])
        assert index.permissions(Snapshot.read(raw), [1])


@pytest.mark.parametrize("record", ["product", "document"])
def test_old_proof_cannot_acquire_a_new_woo_binding(
    tmp_path: Path, record: str
) -> None:
    snapshot = Snapshot.read(catalogue(tmp_path))
    path = tmp_path / "index.sqlite"
    with closing(sqlite3.connect(path)) as writer:
        with writer:
            writer.execute(
                "UPDATE chunk_scopes SET proof=json_remove(proof,'$.associations') WHERE chunk_id='sheet-1'"
            )
        with closing(DocumentIndex(path, encoder=None)) as index:
            assert index.permissions(snapshot, [1])
            other = index.permissions(snapshot, [2])
            if record == "product":
                snapshot.products[1]["product_revision"] = "updated"
                update = "UPDATE publication_products SET product_revision='updated' WHERE product_id=1"
            else:
                snapshot.documents["sheet-1"]["document_revision"] = "updated"
                update = "UPDATE publication_documents SET document_revision='updated' WHERE product_id=1"
            assert not index.permissions(snapshot, [1])
            with writer:
                writer.execute(update)
            assert not index.permissions(snapshot, [1])
            assert index.permissions(snapshot, [2]) == other


@pytest.mark.parametrize(
    "relation",
    ["publication_products", "publication_documents", "chunk_scopes", "documents"],
)
def test_an_incomplete_source_cannot_gain_its_missing_link_in_place(
    tmp_path: Path, relation: str
) -> None:
    snapshot = Snapshot.read(catalogue(tmp_path))
    path = tmp_path / "index.sqlite"
    where = {
        "publication_products": "product_id=1",
        "publication_documents": "product_id=1",
        "chunk_scopes": "chunk_id='sheet-1'",
        "documents": "sha256=(SELECT doc_sha256 FROM chunks WHERE id='sheet-1')",
    }[relation]
    with closing(sqlite3.connect(path)) as writer:
        with writer:
            writer.execute(
                f"CREATE TEMP TABLE original AS SELECT * FROM {relation} WHERE {where}"
            )
            writer.execute(f"DELETE FROM {relation} WHERE {where}")
        with closing(DocumentIndex(path, encoder=None)) as index:
            assert not index.permissions(snapshot, [1])
            other = index.permissions(snapshot, [2])
            assert other
            with writer:
                writer.execute(f"INSERT INTO {relation} SELECT * FROM original")
            assert not index.permissions(snapshot, [1])
            assert index.permissions(snapshot, [2]) == other
        with closing(DocumentIndex(path, encoder=None)) as reopened:
            assert reopened.permissions(snapshot, [1])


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
