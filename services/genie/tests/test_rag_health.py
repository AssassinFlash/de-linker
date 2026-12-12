"""Health proves a permitted SAJ page without delaying other index readers."""

from __future__ import annotations

from collections.abc import Iterator
from pathlib import Path
from threading import Event
from typing import Any

import httpx
import pytest
from test_publication import SHA, authority, manifest

from index import corpus, store
from index.chunking import Chunk
from index.publication import scope_proofs
from linker_genie import knowledge
from linker_genie.knowledge import KnowledgeSearch, KnowledgeUnavailable
from linker_genie.publication import PublicationChanged, PublicationClient, Snapshot
from linker_genie.retrieval import DocumentIndex


@pytest.fixture
def probe_index(tmp_path: Path) -> Iterator[tuple[DocumentIndex, dict[str, Any]]]:
    raw = manifest()
    product = raw["products"][0]
    product.update(brand="SAJ", model="CHS2-50K-T6-X")
    raw["products"] = [product]
    raw["documents"][0].update(
        product_ids=[1], title="SAJ CHS2 datasheet", url="https://de-linker.com/saj.pdf"
    )
    chunk = Chunk(
        "saj",
        SHA,
        1,
        "",
        "text",
        "",
        "SAJ CHS2-50K-T6-X backup power is documented.",
        "en",
        10,
    )
    document = corpus.DocumentRow(
        SHA,
        ("https://de-linker.com/saj.pdf",),
        "SAJ CHS2 datasheet",
        "",
        ("SAJ",),
        (product["model"],),
        "datasheet",
        "en",
        1,
        "indexed",
    )
    client = authority(raw)
    proofs = scope_proofs([chunk], raw, client)
    client.close()
    source = tmp_path / "corpus"
    corpus.write(
        source,
        corpus.Meta(
            "health",
            None,
            None,
            "fixture",
            512,
            publication={
                "manifest": raw,
                "chunk_products": {"saj": [1]},
                "chunk_scopes": proofs,
            },
        ),
        [document],
        [(1, product["model"])],
        [chunk],
    )
    path = tmp_path / "index.sqlite"
    store.export(source, path)
    index = DocumentIndex(path, encoder=None)
    yield index, raw
    index.close()


def test_probe_requires_a_live_chs2_pdf_page(
    probe_index: tuple[DocumentIndex, dict[str, Any]],
) -> None:
    idx, raw = probe_index
    report = idx.rag_health(publication=Snapshot.read(raw))
    assert report["hits"] == 1 and report["fts5_chunks"] == 1
    assert report["status"] == "error"  # tiny fixture stays below the production floor
    raw["products"][0]["brand"] = "other"
    assert idx.rag_health(publication=Snapshot.read(raw))["hits"] == 0
    raw["products"][0]["brand"] = "SAJ"
    raw["documents"][0]["document_revision"] = "withdrawn"
    assert idx.rag_health(publication=Snapshot.read(raw))["hits"] == 0


def test_recheck_after_retrieval_refuses_withdrawal_without_holding_index_lock(
    probe_index: tuple[DocumentIndex, dict[str, Any]],
) -> None:
    idx, raw = probe_index
    observed: list[str] = []

    def reply(req: httpx.Request) -> httpx.Response:
        assert not search._lock.locked()
        observed.append(req.url.path.rsplit("/", 1)[1])
        return httpx.Response(
            200, json=raw if req.method == "GET" else {"valid": False}
        )

    auth = PublicationClient("https://site.test", httpx.MockTransport(reply))
    search = KnowledgeSearch(lambda: idx, auth)
    try:
        with pytest.raises(PublicationChanged):
            search.rag_health()
        assert observed == ["manifest", "validate"]
    finally:
        auth.close()


def test_probe_authority_has_a_bounded_wait(monkeypatch: pytest.MonkeyPatch) -> None:
    unblock = Event()

    def slow(req: httpx.Request) -> httpx.Response:
        if not unblock.wait(1):
            raise AssertionError("probe was not bounded")
        return httpx.Response(503)

    auth = PublicationClient("https://site.test", httpx.MockTransport(slow))
    monkeypatch.setattr(knowledge, "PROBE_WOO_SECONDS", 0.03)
    try:
        with pytest.raises(KnowledgeUnavailable, match="deadline"):
            KnowledgeSearch(publication=auth).rag_health()
    finally:
        unblock.set()
        auth.close()
