"""Previously checked evidence must remain subject to the current Woo publication."""

import sqlite3
from concurrent.futures import ThreadPoolExecutor
from contextlib import closing
from pathlib import Path

import pytest
from test_publication import authority
from test_scoped_knowledge import catalogue
from test_table_compiler_axis import etr_source, selected, write_index

from linker_genie.knowledge import KnowledgeSearch
from linker_genie.publication import PublicationChanged, Snapshot
from linker_genie.retrieval import DocumentIndex


def test_concurrent_readers_recheck_owners_aliases_and_translated_titles(
    tmp_path: Path,
) -> None:
    raw = catalogue(tmp_path)
    with closing(DocumentIndex(tmp_path / "index.sqlite", encoder=None)) as index:
        full = index.permissions(Snapshot.read(raw), None)

        def read(i: int) -> None:
            snapshot = Snapshot.read(raw)
            document = snapshot.documents["sheet-1"]
            lang = "de" if i % 2 else "en"
            if i % 3 == 0:
                document["product_ids"] = []
            elif i % 3 == 1:
                document["title_de"] = f"Fiche {i}"
            result = index.permissions(snapshot, [101], lang)
            if i % 3 == 0:
                assert result == {}
                return
            (permit,) = result.values()
            assert permit["product_ids"] == [1]
            assert permit["title"] == document["title_de" if lang == "de" else "title"]
            permit["product_ids"].clear()
            permit["title"] = "Edited"

        with ThreadPoolExecutor(max_workers=6) as pool:
            list(pool.map(read, range(48)))
        assert index.permissions(Snapshot.read(raw), None) == full


def test_the_same_locale_id_can_lose_or_change_its_owner_without_a_new_revision(
    tmp_path: Path,
) -> None:
    snapshot = Snapshot.read(catalogue(tmp_path))
    with closing(DocumentIndex(tmp_path / "index.sqlite", encoder=None)) as index:
        assert len(index.permissions(snapshot, None, "de")) == 2
        (first,) = index.permissions(snapshot, [101], "de").values()
        assert first["product_ids"] == [1]
        snapshot.products[1]["published_locale_ids"] = []
        assert not index.permissions(snapshot, [101], "de")
        snapshot.products[2]["published_locale_ids"] = [101]
        (second,) = index.permissions(snapshot, [101], "de").values()
        assert second["product_ids"] == [2]
        snapshot.products[2]["product_revision"] = "changed"
        assert not index.permissions(snapshot, [101], "de")
        assert len(index.permissions(snapshot, None, "de")) == 1


def test_warm_results_still_require_live_confirmation(tmp_path: Path) -> None:
    raw = catalogue(tmp_path)
    snapshot = Snapshot.read(raw)
    with (
        closing(DocumentIndex(tmp_path / "index.sqlite", encoder=None)) as index,
        closing(authority(raw, valid=False)) as revoked,
    ):
        assert index.permissions(snapshot, None)
        search = KnowledgeSearch(lambda: index, revoked)
        with pytest.raises(PublicationChanged):
            search.search(
                {"query": "input power", "lang": "en", "product_ids": [1]}, snapshot
            )


def test_a_caller_cannot_rewrite_the_next_readers_footnote(tmp_path: Path) -> None:
    raw, original = etr_source()
    compiled, proofs = selected(raw, original)
    with closing(
        DocumentIndex(write_index(tmp_path, raw, compiled, proofs), encoder=None)
    ) as index:

        def query_page() -> int:
            hits = index.search(
                "Max Continuous Charging Discharging Current",
                "en",
                [6507],
                publication=Snapshot.read(raw),
            )
            hit = next(
                h
                for h in hits
                if "| Max. Continuous Charging / Discharging Current (A) | 125.7 |"
                in h.text
            )
            condition = hit.qualifications[0]
            page = condition["page"]
            condition["page"] = 999
            return page

        assert query_page() == query_page() == 3


def test_another_full_lookup_does_not_rescan_every_unchanged_proof(
    tmp_path: Path,
) -> None:
    def work(other_rows: int) -> int:
        root = tmp_path / str(other_rows)
        raw = catalogue(root, other_rows=other_rows)
        steps = 0

        def progress() -> int:
            nonlocal steps
            steps += 1
            return 0

        with closing(DocumentIndex(root / "index.sqlite", encoder=None)) as index:
            first = index.permissions(Snapshot.read(raw), None)
            assert len(first) == other_rows + 2
            index._db.set_progress_handler(progress, 100)
            assert index.permissions(Snapshot.read(raw), None) == first
            return steps

    assert work(256) <= work(0) + 1


def test_a_snapshot_edit_during_an_sql_read_cannot_poison_the_next_request(
    tmp_path: Path,
) -> None:
    raw = catalogue(tmp_path)
    snapshot = Snapshot.read(raw)
    document = snapshot.documents["sheet-1"]
    document["title"] = "Original"

    def edit(sql: str) -> None:
        if "chunk_scopes" in sql:
            document["title"] = "Later edit"

    with closing(DocumentIndex(tmp_path / "index.sqlite", encoder=None)) as index:
        index._db.set_trace_callback(edit)
        first = index.permissions(snapshot, [1])
        index._db.set_trace_callback(None)
        assert document["title"] == "Later edit"
        document["title"] = "Original"
        assert [p["title"] for p in index.permissions(snapshot, [1]).values()] == [
            "Original"
        ]
        assert [p["title"] for p in first.values()] == ["Original"]


def test_changing_only_the_model_identity_on_disk_revokes_warm_rows(
    tmp_path: Path,
) -> None:
    snapshot = Snapshot.read(catalogue(tmp_path))
    path = tmp_path / "index.sqlite"
    with closing(DocumentIndex(path, encoder=None)) as index:
        assert len(index.permissions(snapshot, None)) == 2
        with closing(sqlite3.connect(path)) as writer, writer:
            writer.execute(
                "UPDATE meta SET value='changed' WHERE key='model_identity_revision'"
            )
        assert not index.permissions(snapshot, None)
        assert not index.search("input power", "en", [1], publication=snapshot)
        with closing(sqlite3.connect(path)) as writer, writer:
            writer.execute(
                "UPDATE meta SET value=? WHERE key='model_identity_revision'",
                (snapshot.model_identity_revision,),
            )
        assert len(index.permissions(snapshot, None)) == 2
