"""A cited condition can come from a different PDF than the compatibility table."""

from __future__ import annotations

from copy import deepcopy
from pathlib import Path
from typing import Any
from unittest.mock import Mock

import pytest

from linker_genie import knowledge, timing
from linker_genie.chat import Transcript
from linker_genie.chat_tools import Desk
from linker_genie.log import TurnLog
from linker_genie.publication import Snapshot
from linker_genie.quality import citations
from linker_genie.quality.item import build
from linker_genie.quality.turns import LoggedTurn, TurnSource
from linker_genie.schema import PageContext

Json = dict[str, Any]
OVERVIEW = "https://de-linker.com/table.pdf"
MANUAL = "https://de-linker.com/guide.pdf"
QUOTE = "*1: The battery requires the specified firmware."
REF = "aaaaaaaaaaaa-p6-matrix-ref-xyz"


def record(
    path: Path,
    *,
    page: int = 3,
    note_card: Json | None = None,
    document: Json | None = None,
    include_main: bool = True,
) -> LoggedTurn:
    note = {
        "chunk_id": f"bbbbbbbbbbbb-p{page}-excerpt",
        "document_id": "guide",
        "document_revision": "guide-1",
        "title": "Firmware manual",
        "page": page,
        "doc_url": MANUAL,
        "evidence_product_id": 1,
    }
    main = {
        "chunk_id": REF,
        "document_id": "table",
        "document_revision": "table-1",
        "title": "Compatibility",
        "doc_type": "compatibility",
        "page": 6,
        "product_ids": [1],
        "evidence_product_id": 1,
        "doc_url": OVERVIEW,
        "text": f"Battery · Inverter\n{QUOTE} (p. {page})",
        "qualification_required": True,
        "qualifications": [
            {"page": page, "chunk_id": note["chunk_id"], "quote": QUOTE, "lang": "en"}
        ],
        "supporting_documents": [note],
    }
    table = {
        "document_id": "table",
        "document_revision": "table-1",
        "type": "compatibility",
        "url": OVERVIEW,
        "product_ids": [1],
        "blob_sha256": "a" * 64,
    }
    guide = {
        **table,
        "document_id": "guide",
        "document_revision": "guide-1",
        "type": "manual",
        "url": MANUAL,
        "blob_sha256": "b" * 64,
        **(document or {}),
    }
    request = {"query": "Compatibility", "product_ids": [1]}
    desk = Mock(spec=Desk)
    desk.lang = "en"
    desk.clock = timing.Timing()
    desk.question = "Which firmware?"
    desk.intent = None
    desk.page = PageContext()
    desk.sees_prices = False
    desk.backup_followup.return_value = None
    desk.permission = Snapshot(
        "current", {1: {}, 2: {}}, {"table": table, "guide": guide}, "v1"
    )
    desk.calls = [
        {
            "name": knowledge.NAME,
            "arguments": request,
            "ok": True,
            "result": {"hits": [main]},
        }
    ]
    primary = {
        "page": 6,
        "chunk_id": REF,
        "title": main["title"],
        "doc_type": "compatibility",
        "page_url": OVERVIEW + "#page=6",
    }
    url = f"{MANUAL}#page={page}"
    extra = {
        "page": page,
        "chunk_id": note["chunk_id"],
        "title": note["title"],
        "page_url": url,
        "doc_type": "manual",
        "excerpt": QUOTE,
        **(note_card or {}),
    }
    rows = [primary, extra] if include_main else [extra]
    transcript = Transcript(
        "response",
        parts=[
            {
                "type": "tool-check_compatibility_and_docs",
                "input": request,
                "output": {"citations": rows, "summary": QUOTE},
            },
            {"type": "text", "text": f"[Manual page {page}]({url})"},
        ],
    )
    ledger = TurnLog(path)
    try:
        tid = transcript.record(ledger, Mock(conv_id=1), desk, False)
    finally:
        ledger.close()
    return TurnSource(path).by_ids([tid])[0]


@pytest.mark.parametrize("page", [3, 4])
def test_manual_footnote_keeps_its_own_revision_page_and_authorized_parent(
    tmp_path: Path, page: int
) -> None:
    turn = record(tmp_path / "turns.sqlite", page=page)
    assert citations.verify(turn) == []
    summary, table, manual, text = turn.output["blocks"]
    assert manual["source"]["document_revision"] == "guide-1"
    assert manual["source"]["blob_sha256"] == "b" * 64
    assert manual["source"]["parent_ref"] == table["ref"]
    assert summary["refs"] == [table["ref"], manual["ref"]]
    assert text["refs"] == [manual["ref"]]
    assert f"{MANUAL}#page={page}" in build(turn).answer

    for target, changes in [
        ("root", {"chunk_id": "aaaaaaaaaaaa-p6-other"}),
        ("root", {"document_revision": "table-0"}),
        ("root", {"product_ids": [2]}),
        ("root", {"text": "Not the same condition"}),
        ("note", {"quote": "*1: Always compatible."}),
        ("note", {"page": page + 1}),
        ("support", {"evidence_product_id": 2}),
        ("support", {"document_revision": "guide-2"}),
        ("support", {"chunk_id": "bbbbbbbbbbbb-p6-wrong"}),
        ("support", {"doc_url": OVERVIEW}),
    ]:
        altered = deepcopy(turn)
        root = altered.tool_calls[0]["result"]["hits"][0]
        {
            "root": root,
            "note": root["qualifications"][0],
            "support": root["supporting_documents"][0],
        }[target].update(changes)
        assert citations.verify(altered), (target, changes)


@pytest.mark.parametrize(
    "kwargs",
    [
        {"note_card": {"excerpt": "*1: Always compatible."}},
        {"note_card": {"doc_type": "datasheet"}},
        {"document": {"product_ids": [2]}},
        {"document": {"blob_sha256": "c" * 64}},
        {"document": {"document_revision": "guide-2"}},
        {"include_main": False},
    ],
)
def test_a_manually_appended_link_cannot_replace_an_authorized_source(
    tmp_path: Path, kwargs: Json
) -> None:
    assert citations.verify(record(tmp_path / "turns.sqlite", **kwargs))
