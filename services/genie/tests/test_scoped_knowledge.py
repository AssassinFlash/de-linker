"""The same published models must yield the same evidence from both storefronts."""

from contextlib import closing
from pathlib import Path
from typing import Any

import pytest
from test_publication import authority, manifest
from test_retrieval import AxisEncoder, chunk

from index import corpus, store
from index.corpus import DocumentRow
from index.publication import scope_proofs
from linker_genie.chat_documents import FileRequest
from linker_genie.embedding import pack
from linker_genie.knowledge import KnowledgeSearch, record
from linker_genie.publication import Snapshot
from linker_genie.retrieval import DocumentIndex


def catalogue(
    root: Path, *, other_rows: int = 0, manual: bool = False, translated: bool = False
) -> dict[str, Any]:
    raw = manifest()
    raw["documents"] = []
    docs = []
    passages = []
    for pid, power in [(1, 20), (2, 30)]:
        sha = str(pid) * 64
        ref = f"sheet-{pid}"
        model = f"H2-{power}K-T3"
        raw["products"][pid - 1]["model"] = model
        url = f"https://site.test/{ref}.pdf"
        raw["products"][pid - 1]["documents"] = [ref]
        raw["documents"].append(
            {
                "document_id": ref,
                "document_revision": ref + "-1",
                "blob_sha256": sha,
                "url": url,
                "product_ids": [pid],
                "title": model,
                "title_de": f"{model} Datenblatt",
                "type": "datasheet",
                "lang": "en",
            }
        )
        docs.append(
            DocumentRow(
                sha, (url,), model, "", (), (model,), "datasheet", "en", 2, "indexed"
            )
        )
        passages.append(chunk(ref, sha, 2, f"{model} PV input power {power} kW"))
    if manual:
        sha = "a" * 64
        model = "H2-20K-T3"
        url = "https://site.test/manual.pdf"
        raw["products"][0]["documents"].append("guide")
        raw["documents"].append(
            {
                **raw["documents"][0],
                "document_id": "guide",
                "document_revision": "guide-1",
                "url": url,
                "blob_sha256": sha,
                "type": "manual",
            }
        )
        docs.append(
            DocumentRow(
                sha, (url,), model, "", (), (model,), "manual", "en", 48, "indexed"
            )
        )
        passages.extend(
            chunk(
                f"guide-{i}",
                sha,
                i,
                f"{model} manual Handbuch installation instructions step {i}",
            )
            for i in range(1, 49)
        )
    if translated:
        for kind, token, title in (
            ("datasheet", "b", "Datenblatt"),
            ("manual", "c", "Benutzerhandbuch"),
        ):
            ref, sha = f"{kind}-de", token * 64
            model = "H2-20K-T3"
            url = f"https://site.test/{ref}.pdf"
            raw["products"][0]["documents"].append(ref)
            raw["documents"].append(
                {
                    **raw["documents"][0],
                    "document_id": ref,
                    "document_revision": ref + "-1",
                    "url": url,
                    "blob_sha256": sha,
                    "type": kind,
                    "lang": "DE",
                    "title": f"{model} {title}",
                }
            )
            docs.append(
                DocumentRow(
                    sha, (url,), model, "", (), (model,), kind, "de", 2, "indexed"
                )
            )
            passages.append(
                chunk(
                    ref,
                    sha,
                    2,
                    f"{model} Nennleistung und Anschluss der Anlage beachten.",
                )
            )
    passages.extend(
        chunk(f"extra-{i}", "2" * 64, 1, f"H2-30K-T3 installation step {i}")
        for i in range(other_rows)
    )
    with closing(authority(raw)) as woo:
        scopes = scope_proofs(passages, raw, woo)
    proof = {
        "manifest": raw,
        "chunk_products": {cid: s["product_ids"] for cid, s in scopes.items()},
        "chunk_scopes": scopes,
    }
    corpus.write(
        root / "corpus",
        corpus.Meta(
            "test",
            "toy",
            3,
            "test",
            512,
            embedding=AxisEncoder.fingerprint,
            publication=proof,
        ),
        docs,
        [(p["product_id"], p["model"]) for p in raw["products"]],
        passages,
        [pack([1, 0, 0])] + [pack([0, 1, 0])] * (len(passages) - 1),
    )
    store.export(root / "corpus", root / "index.sqlite")
    return raw


@pytest.mark.parametrize("lang", ["en", "de"])
@pytest.mark.parametrize("vectors", [False, True])
def test_document_links_cover_each_available_kind_in_one_published_lookup(
    tmp_path: Path, lang: str, vectors: bool
) -> None:
    raw = catalogue(tmp_path, manual=True)
    snapshot = Snapshot.read(raw)
    calls: list[str] = []

    class CountingEncoder(AxisEncoder):
        def embed_query(self, text: str) -> bytes:
            calls.append(text)
            return pack([0, 1, 0])

    with (
        closing(
            DocumentIndex(
                tmp_path / "index.sqlite", CountingEncoder() if vectors else None
            )
        ) as index,
        closing(authority(raw)) as woo,
    ):
        search = KnowledgeSearch(lambda: index, woo)
        for pid in (1, 2):
            model = snapshot.products[pid]["model"]
            request = FileRequest(pid, model, ("datasheet", "manual"))
            query = request.query(lang)
            args = {
                "query": query,
                "lang": lang,
                "product_ids": [pid if lang == "en" else pid + 100],
            }
            calls.clear()
            result = search.search(
                args, snapshot, doc_types=request.kinds, separate_files=True
            )
            pages = request.pages(result["hits"], snapshot, lang)
            expected = [f"sheet-{pid}", "guide"] if pid == 1 else ["sheet-2"]
            assert [h["document_id"] for h in pages] == expected
            assert pages[0]["page"] == 2
            assert calls == ([query] if vectors else [])


@pytest.mark.parametrize(
    "kinds", [("manual",), ("datasheet",), ("datasheet", "manual")]
)
def test_local_editions_survive_when_the_other_manual_dominates(
    tmp_path: Path, kinds: tuple[str, ...]
) -> None:
    raw = catalogue(tmp_path, manual=True, translated=True)
    snapshot = Snapshot.read(raw)
    request = FileRequest(1, "H2-20K-T3", kinds)
    with (
        closing(DocumentIndex(tmp_path / "index.sqlite", encoder=None)) as index,
        closing(authority(raw)) as woo,
    ):
        args = {"query": request.query("de"), "lang": "de", "product_ids": [101]}
        result = KnowledgeSearch(lambda: index, woo).search(
            args, snapshot, doc_types=kinds, separate_files=True
        )
        pages = request.pages(result["hits"], snapshot, "de")
        assert [h["document_id"] for h in pages] == [f"{k}-de" for k in kinds]


def test_local_configuration_guide_keeps_bilingual_manual_available(
    tmp_path: Path,
) -> None:
    raw = catalogue(tmp_path, manual=True, translated=True)
    for doc in raw["documents"]:
        if doc["document_id"] == "manual-de":
            doc["title"] = "H2-20K-T3 Konfigurationsanleitung"
        if doc["document_id"] == "guide":
            doc["title"] = "H2-20K-T3 User Manual (DE/EN)"
    snapshot = Snapshot.read(raw)
    request = FileRequest(1, "H2-20K-T3", ("manual",))
    with (
        closing(DocumentIndex(tmp_path / "index.sqlite", encoder=None)) as index,
        closing(authority(raw)) as woo,
    ):
        args = {"query": request.query("de"), "lang": "de", "product_ids": [101]}
        result = KnowledgeSearch(lambda: index, woo).search(
            args, snapshot, doc_types=request.kinds, separate_files=True
        )
        assert "guide" in {h["document_id"] for h in result["hits"]}


def test_mixed_storefront_ids_keep_both_models_and_their_own_sources(
    tmp_path: Path,
) -> None:
    raw = catalogue(tmp_path)
    for encoder in (None, AxisEncoder()):
        with (
            closing(DocumentIndex(tmp_path / "index.sqlite", encoder)) as index,
            closing(authority(raw)) as woo,
        ):
            search = KnowledgeSearch(lambda: index, woo)
            args = {"query": "PV input power", "lang": "de"}
            expected, _ = record(search, {**args, "product_ids": [1, 2]}, "de")
            actual, facts = record(search, {**args, "product_ids": [101, 2]}, "de")
            assert {h["chunk_id"] for h in expected["hits"]} == {"sheet-1", "sheet-2"}
            assert actual == expected
            for pid, power in [(1, "20 kW"), (2, "30 kW")]:
                ref = f"sheet-{pid}"
                assert facts.facts[ref + ".n1"].value == power
                doc = facts.documents[ref]
                assert doc.title == f"H2-{pid * 10 + 10}K-T3 Datenblatt"
                assert doc.page == 2
                assert doc.citation_owner == pid
                assert doc.url == f"https://site.test/{ref}.pdf"


def test_parsing_fragments_do_not_crowd_a_complete_page_out_of_both_rankings(
    tmp_path: Path,
) -> None:
    # Each extra row repeats the exact model number but has only two words.
    # Both top-30 candidate lists used to fill before fragments were dropped.
    raw = catalogue(tmp_path, other_rows=192)
    permission = Snapshot.read(raw)
    for encoder in (None, AxisEncoder()):
        with (
            closing(DocumentIndex(tmp_path / "index.sqlite", encoder)) as index,
            closing(authority(raw)) as woo,
        ):
            result = KnowledgeSearch(lambda: index, woo).search(
                {"query": "H2-30K-T3", "lang": "de", "product_ids": [102]},
                doc_types=("datasheet",),
            )
            assert [h["chunk_id"] for h in result["hits"]] == ["sheet-2"]
            assert result["hits"][0]["evidence_product_id"] == 2
            # The permission audit still describes the entire published scope.
            assert len(index.permissions(permission, [2], "de")) == 193


def test_scoped_permissions_do_not_walk_unrelated_products(tmp_path: Path) -> None:
    """Measure SQLite work after opening. Adding another manual must not add a scan."""

    def work(other_rows: int) -> int:
        root = tmp_path / str(other_rows)
        snapshot = Snapshot.read(catalogue(root, other_rows=other_rows))
        steps = 0

        def progress() -> int:
            nonlocal steps
            steps += 1
            return 0

        with closing(DocumentIndex(root / "index.sqlite", encoder=None)) as index:
            assert len(index.permissions(snapshot, None)) == other_rows + 2
            index._db.set_progress_handler(progress, 100)
            permitted = index.permissions(snapshot, [101])
            assert [p["document_id"] for p in permitted.values()] == ["sheet-1"]
            return steps

    assert work(256) <= work(0) + 1


@pytest.mark.parametrize("figures", [{"sheet-1.n1": "30 kW"}, {"sheet-2.n1": "300 kW"}])
def test_ordinary_hit_cannot_replace_a_different_products_figure(
    tmp_path: Path,
    figures: dict[str, str],
) -> None:
    """A stale figure map must not poison the other document or the model view."""
    from linker_genie.facts import collect
    from linker_genie.knowledge import NAME, model_view

    raw = catalogue(tmp_path)
    with (
        closing(DocumentIndex(tmp_path / "index.sqlite", encoder=None)) as index,
        closing(authority(raw)) as woo,
    ):
        args = {"query": "PV input power", "lang": "en", "product_ids": [1, 2]}
        payload = KnowledgeSearch(lambda: index, woo)(args)

    first, second = sorted(payload["hits"], key=lambda h: h["chunk_id"])
    incoming = {"hits": [first, {**second, "figures": figures}]}
    cleaned, current = record(lambda _: incoming, args)
    logged = collect(NAME, incoming)
    for facts in (current, logged):
        assert facts.facts["sheet-1.n1"].value == "20 kW"
        assert facts.documents["sheet-1"].citation_owner == 1
        assert "sheet-2.n1" not in facts.facts
        assert "sheet-2" not in facts.documents
    assert [h["chunk_id"] for h in model_view(cleaned)["hits"]] == ["sheet-1"]


@pytest.mark.parametrize(
    "text", ["Valid for one\nmonth", "produced on/after 1 st January\n2026"]
)
def test_original_multiline_figures_survive_without_allowing_invented_tags(
    text: str,
) -> None:
    from linker_genie.figures import tag
    from linker_genie.knowledge_facts import knowledge_qualifications

    original = tag("sheet", text)
    assert original.figures
    hit = {"chunk_id": "sheet", "text": original.text, "figures": original.figures}
    assert knowledge_qualifications(hit) == ()
    assert knowledge_qualifications({**hit, "qualification_required": True}) is None
    assert (
        knowledge_qualifications(
            {
                "chunk_id": "sheet",
                "text": "[n1=20 kW\n30 kW]",
                "figures": {"sheet.n1": "20 kW\n30 kW"},
            }
        )
        is None
    )


def test_conflicting_replays_discard_both_claims_and_keep_unrelated_evidence() -> None:
    from linker_genie.knowledge_facts import collect_knowledge

    def hit(key: str, pid: int, kw: int) -> dict[str, Any]:
        return dict(
            chunk_id=key,
            product_ids=[pid],
            text=f"[n1={kw} kW]",
            figures={key + ".n1": f"{kw} kW"},
            page=2,
            doc_url=f"https://site.test/{pid}.pdf",
        )

    a, b, c = hit("one", 1, 20), hit("one", 2, 30), hit("two", 3, 40)
    for rows in ([a, b, c], [b, c, a]):
        output, facts = collect_knowledge({"hits": rows}, "en")
        assert output["hits"] == [c]
        assert facts.chunk_ids == {"two"}
        assert "one" not in facts.documents and "one.n1" not in facts.facts
        assert facts.facts["two.n1"].value == "40 kW"


def test_model_view_and_turn_facts_reject_the_same_incomplete_certificate() -> None:
    from test_hs3_evidence import conditional_hit

    from linker_genie.knowledge import model_view

    hit, cid = conditional_hit()
    incomplete = {**hit, "supporting_documents": hit["supporting_documents"][:1]}
    payload, facts = record(
        lambda _: {"hits": [incomplete, hit]},
        {"query": "Welche Bedingungen nennt das Zertifikat?", "lang": "de"},
        "de",
    )
    assert model_view(payload) == model_view({"hits": [hit]})
    assert facts.tool_calls[0]["result"]["hits"] == [hit]
    assert facts.supporting_documents[cid] == tuple(
        source["chunk_id"] for source in hit["supporting_documents"]
    )
