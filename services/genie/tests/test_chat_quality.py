"""Compare the current streamed tools with the answer read by the quality worker."""

from __future__ import annotations

from pathlib import Path
from typing import Any

import pytest
from fastapi.testclient import TestClient
from linker_judges.registry import JUDGES
from test_chat import ORIGIN, URL, WP, ask, events, headers
from test_chat import wp as wp
from test_quality import Judges
from test_quality import judges as judges

import linker_genie.app as service
from linker_genie.quality import citations
from linker_genie.quality.item import build
from linker_genie.quality.turns import TurnSource
from linker_genie.quality.worker import judge_turn

PAGE = ORIGIN + "/saj.pdf#page=4"
HIT = {
    "document_id": "doc",
    "document_revision": "doc-1",
    "chunk_id": "aaaaaaaaaaaa-p4-1234",
    "product_ids": [1],
    "evidence_product_id": 1,
    "page": 4,
    "text": "MODEL-1 installation instructions.",
    "doc_url": ORIGIN + "/saj.pdf",
    "doc_type": "datasheet",
    "title": "SAJ specification",
}


class Search:
    def search(self, arguments: dict[str, Any], **kwargs: Any) -> dict[str, Any]:
        return {"hits": [HIT.copy()]}


def test_judge_sees_the_current_cards_summary_and_source_in_buyer_order(
    wp: WP, monkeypatch: pytest.MonkeyPatch, tmp_path: Path, judges: Judges
) -> None:
    monkeypatch.setattr(service.app.state, "chat_search", Search(), raising=False)
    client = TestClient(service.app)
    client.post(URL, headers=headers(), json=ask("saj", "brand"))
    wire = events(client.post(URL, headers=headers(), json=ask("Built-in backup", "b")))
    assert wire[-1]["type"] == "finish"
    docs = [e["output"] for e in wire if e["type"] == "tool-output-available"][-1]
    assert docs["citations"][0]["page_url"] == PAGE
    assert docs["summary"]
    turn = TurnSource(tmp_path / "turns.sqlite").after(0, 2)[-1]
    item = build(turn)
    assert docs["summary"] in item.state["answer"]
    assert "SAJ specification" in item.state["answer"]
    assert PAGE in item.state["answer"]
    assert item.answer.index(docs["summary"]) < item.answer.index(PAGE)
    assert citations.verify(turn) == []
    status, receipt = judge_turn(turn, JUDGES["jev"], JUDGES["deepseek"])
    assert status == "judged" and receipt["answer"] == item.answer
    assert docs["summary"] in judges.states[0]["answer"]
    assert PAGE in judges.states[0]["answer"]
    assert not receipt["flagged"]
    client.post(URL, headers=headers(), json=ask("saj", "again"))
    last = TurnSource(tmp_path / "turns.sqlite").after(2, 1)[0]
    assert PAGE not in build(last).answer
    assert not any(b["type"] == "document" for b in last.output["blocks"])


def test_card_must_match_the_current_call_document_revision_page_and_model(
    wp: WP, monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    from copy import deepcopy

    monkeypatch.setattr(service.app.state, "chat_search", Search(), raising=False)
    client = TestClient(service.app)
    client.post(URL, headers=headers(), json=ask("saj", "brand"))
    client.post(URL, headers=headers(), json=ask("Built-in backup", "b"))
    turn = TurnSource(tmp_path / "turns.sqlite").after(0, 2)[-1]
    card_changes: list[dict[str, Any]] = [
        {"page": 7},
        {"url": ORIGIN + "/saj.pdf#page=3"},
        {"url": ORIGIN + "/wrong.pdf#page=4"},
        {"label": "An older title"},
        {"ref": "not-returned"},
    ]
    for change in card_changes:
        broken = deepcopy(turn)
        broken.output["blocks"][-1].update(change)
        assert citations.verify(broken), change
    hit_changes: list[dict[str, Any]] = [
        {"page": 3},
        {"document_id": "another"},
        {"document_revision": "old"},
        {"product_ids": [2], "evidence_product_id": 2},
        {"evidence_product_id": 42},
        {"doc_url": ORIGIN + "/other.pdf"},
    ]
    for change in hit_changes:
        broken = deepcopy(turn)
        broken.tool_calls[-1]["result"]["hits"][0].update(change)
        assert citations.verify(broken), change
    call_changes: list[dict[str, Any]] = [
        {"ok": False},
        {"arguments": {"product_ids": [2]}},
    ]
    for change in call_changes:
        broken = deepcopy(turn)
        broken.tool_calls[-1].update(change)
        assert citations.verify(broken), change


@pytest.mark.parametrize("title", [f"[Anleitung]({PAGE})", "Anleitung"])
def test_german_page_label_is_bound_without_licensing_a_measurement(
    wp: WP, monkeypatch: pytest.MonkeyPatch, tmp_path: Path, title: str
) -> None:
    from collections.abc import AsyncIterator

    from pydantic_ai.messages import ModelMessage, ToolReturnPart
    from pydantic_ai.models.function import AgentInfo, DeltaToolCall, FunctionModel

    async def respond(
        messages: list[ModelMessage], info: AgentInfo
    ) -> AsyncIterator[Any]:
        if not any(isinstance(p, ToolReturnPart) for m in messages for p in m.parts):
            yield {
                0: DeltaToolCall(
                    name="check_compatibility_and_docs",
                    json_args='{"query":"Anleitung","product_ids":[1]}',
                    tool_call_id="docs",
                )
            }
            return
        yield f"{title} (S. 4)."

    monkeypatch.setattr(service.app.state, "chat_search", Search(), raising=False)
    monkeypatch.setattr(
        service.app.state,
        "chat_model",
        FunctionModel(stream_function=respond),
        raising=False,
    )
    client = TestClient(service.app)
    wire = events(
        client.post(
            URL,
            headers=headers(locale="de"),
            json=ask("Bitte helfen Sie mir mit der Anleitung."),
        )
    )
    assert wire[-1]["type"] == "finish"
    turn = TurnSource(tmp_path / "turns.sqlite").after(0, 1)[0]
    answer = turn.output["blocks"][-1]
    assert "(S. 4)" in answer["text"]
    assert citations.verify(turn) == []
    assert answer["refs"] == [HIT["chunk_id"]]
    answer["text"] += " 4 kWh."
    assert citations.verify(turn) == ["states 4, which no tool result contains"]
    answer["text"] = f"[Anleitung]({ORIGIN}/saj.pdf#page=3)"
    assert citations.verify(turn)


def test_datasheet_on_product_card_is_visible_to_judge_without_partner_prices(
    wp: WP, monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    wp.context["user_context"] = "never-copy-private-user-context"
    client = TestClient(service.app)
    wire = events(
        client.post(URL, headers=headers(uid=7, sees_prices=True), json=ask("saj"))
    )
    assert "1234.56" in str(wire)
    turn = TurnSource(tmp_path / "turns.sqlite").after(0, 1)[0]
    item = build(turn)
    assert ORIGIN + "/saj.pdf" in item.answer
    assert "1234.56" not in str(item.state)
    assert wp.context["user_context"] not in str(item.state)
    assert citations.verify(turn) == []
    card = next(b for b in turn.output["blocks"] if b["type"] == "cards")
    assert card["datasheets"][0]["product_id"] == 1
    assert card["datasheets"][0]["source"]["document_revision"] == "doc-1"
    turn.tool_calls[0]["result"]["qualified"][0]["datasheet_url"] = (
        ORIGIN + "/updated.pdf"
    )
    assert citations.verify(turn)


def test_only_the_authorized_chs2_edition_supplies_reviewed_page_evidence(
    wp: WP, monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    selected = "CHS2-50K-T6-X"
    wp.rows[0]["model"] = wp.manifest["products"][0]["model"] = selected
    doc = wp.manifest["documents"][0]
    original = "2e4e566cf46d3ed094a59335386827348bec79ae10d71116fde8d1deb8b3c9d3"
    doc["blob_sha256"] = original
    anchor = {
        **HIT,
        "chunk_id": "2e4e566cf46d-p1-0a4c169b",
        "title": "SAJ CHS2 datasheet",
        "page": 1,
        "text": "CHS2-29.9K-T4-X | CHS2-30K-T4-X | CHS2-50K-T6-X",
    }

    class SearchPage:
        def search(self, arguments: dict[str, Any], **kwargs: Any) -> dict[str, Any]:
            return {"hits": [anchor]}

    monkeypatch.setattr(service.app.state, "chat_search", SearchPage(), raising=False)
    client = TestClient(service.app)
    client.post(URL, headers=headers(), json=ask("saj", "brand"))
    client.post(URL, headers=headers(), json=ask("Built-in backup", "b"))
    source = TurnSource(tmp_path / "turns.sqlite")
    turn = source.after(1, 1)[0]
    (page,) = build(turn).state["reference"]["reviewed_pages"]
    assert page["quote"] == "Built-in STS function"
    assert "reviewed_pages" not in str(wp.commits)
    assert "reviewed_pages" in turn.tool_calls[-1]
    assert page["blob_sha256"] == original
    assert page["page"] == 1 and page["document_revision"] == "doc-1"
    assert page["url"] == ORIGIN + "/saj.pdf#page=1"
    assert "STS" in build(turn).answer
    assert citations.verify(turn) == []
    doc["blob_sha256"] = "c" * 64
    client.post(URL, headers=headers(), json=ask("Built-in backup", "again"))
    changed = source.after(2, 1)[0]
    assert "reviewed_pages" not in build(changed).state["reference"]
    assert "Built-in STS function" not in build(changed).answer
    assert citations.verify(changed)
    doc["blob_sha256"] = original
    assert "reviewed_pages" in build(turn).state["reference"]
    doc["document_revision"] = "doc-2"
    client.post(URL, headers=headers(), json=ask("Built-in backup", "stale"))
    stale = source.after(3, 1)[0]
    assert citations.verify(stale)
    assert "reviewed_pages" not in build(stale).state["reference"]
    assert citations.verify(turn) == []


def test_identical_queries_cannot_borrow_the_other_products_document(
    wp: WP, monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    from collections.abc import AsyncIterator

    from pydantic_ai.messages import ModelMessage, ToolReturnPart
    from pydantic_ai.models.function import AgentInfo, DeltaToolCall, FunctionModel

    # A stale shared hit still names product 2. Woo no longer publishes it for 2.
    wp.manifest["documents"][0]["product_ids"] = [1]

    class Stale:
        def search(self, arguments: dict[str, Any], **kwargs: Any) -> dict[str, Any]:
            return {"hits": [{**HIT, "product_ids": [1, 2]}]}

    async def respond(
        messages: list[ModelMessage], info: AgentInfo
    ) -> AsyncIterator[Any]:
        previous = [
            p for m in messages for p in m.parts if isinstance(p, ToolReturnPart)
        ]
        if len(previous) < 2:
            pid = len(previous) + 1
            yield {
                0: DeltaToolCall(
                    name="check_compatibility_and_docs",
                    json_args='{"query":"manual","product_ids":[' + str(pid) + "]}",
                    tool_call_id=f"docs-{pid}",
                )
            }
            return
        yield "Here are the documents."

    monkeypatch.setattr(service.app.state, "chat_search", Stale(), raising=False)
    monkeypatch.setattr(
        service.app.state,
        "chat_model",
        FunctionModel(stream_function=respond),
        raising=False,
    )
    client = TestClient(service.app)
    wire = events(client.post(URL, headers=headers(), json=ask("Check both manuals.")))
    assert wire[-1]["type"] == "finish"
    turn = TurnSource(tmp_path / "turns.sqlite").after(0, 1)[0]
    first, second = [x for x in turn.output["blocks"] if x["type"] == "document"]
    assert first["source"]["call"] == 0
    assert second["source"] is None
    assert citations.verify(turn)
