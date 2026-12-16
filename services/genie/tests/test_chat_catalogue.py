"""Original customer questions on the signed stream, including the saved reply."""

from __future__ import annotations

import json
from collections.abc import AsyncIterator
from typing import Any

import httpx
import pytest
from fastapi.testclient import TestClient
from pydantic_ai.models.function import FunctionModel
from test_campaign_330_rows import _rows
from test_chat import ORIGIN, URL, WP, ask, events, headers
from test_chat import wp as wp

import linker_genie.app as service
from linker_genie.lexicon import Vocabulary

CASES = {row["id"]: row for row in _rows()}


def exchange(
    wp: WP, case: str, question: str | None = None
) -> tuple[str, list[dict[str, Any]]]:
    row = CASES[case]
    reply = TestClient(service.app).post(
        URL, json=ask(question or row["message"]), headers=headers(locale=row["lang"])
    )
    wire = events(reply)
    assert len(wp.commits) == 1 and all(e["type"] != "error" for e in wire)
    text = "".join(e["delta"] for e in wire if e["type"] == "text-delta")
    saved = wp.commits[0]["assistant"]["parts"]
    assert text and text == "".join(p["text"] for p in saved if p["type"] == "text")
    outputs = [e["output"] for e in wire if e["type"] == "tool-output-available"]
    assert outputs == [p["output"] for p in saved if "output" in p]
    return text, outputs


@pytest.fixture
def catalogue(
    wp: WP, monkeypatch: pytest.MonkeyPatch, vocabulary: Vocabulary
) -> list[dict[str, str]]:
    class Catalogue:
        def get(self, permission: Any) -> Vocabulary:
            return vocabulary

    monkeypatch.setattr(service.app.state.runtime, "_vocabulary", Catalogue())
    rows = {
        pid: {
            **wp.rows[0],
            "product_id": pid,
            "model": name,
            "title": name,
            "url": f"{ORIGIN}/product/{pid}/",
        }
        for pid, name in vocabulary.labels.items()
    }
    wp.manifest["products"] = [
        {
            **wp.manifest["products"][0],
            "product_id": pid,
            "product_revision": f"p{pid}",
            "model": r["model"],
            "published_locale_ids": [pid],
            "locale_product_ids": {"en": pid, "de": pid},
        }
        for pid, r in rows.items()
    ]
    wp.manifest["documents"][0]["product_ids"] = list(rows)
    searches = []
    original = WP.__call__

    def current(server: WP, request: httpx.Request) -> httpx.Response:
        query = dict(request.url.params)
        if request.url.path.endswith("/get-product/run"):
            return httpx.Response(200, json=rows[int(query["input[product_id]"])])
        if request.url.path.endswith("/search-products/run"):
            searches.append(query)
            ids = (
                [1959, 1960, 1961]
                if query.get("input[text]", "").upper() == "CHS2"
                else [6528]
            )
            return httpx.Response(200, json={"qualified": [rows[pid] for pid in ids]})
        return original(server, request)

    monkeypatch.setattr(WP, "__call__", current)
    return searches


@pytest.mark.parametrize("case", ["C1-EN", "C1-DE"])
def test_pasted_list_preserves_the_phase_question_and_truncation(
    wp: WP, catalogue: list[dict[str, str]], case: str
) -> None:
    text, outputs = exchange(wp, case)
    assert any(x.lower() in text.lower() for x in CASES[case]["expect"]["phase_words"])
    assert "200" in text and "GW3K-EHA-G20" in text and "GW5K-ETA-G20" in text
    assert len(outputs) == 1 and not outputs[0]["summary"]
    assert outputs[0]["truncated"] is True
    assert "solution draft" not in text and "Lösungsentwurf" not in text
    assert "200" in text and not any(
        "draft_action_payload" in row for row in outputs[0]["items"]
    )
    assert sum(row["quantity"] for row in outputs[0]["items"]) == 400
    assert not catalogue


@pytest.mark.parametrize("case", ["A8-DE", "G4-DE", "I1-DE"])
def test_signed_catalogue_corrections_preserve_the_original_conditions(
    wp: WP, catalogue: list[dict[str, str]], case: str
) -> None:
    text, outputs = exchange(wp, case)
    if case == "A8-DE":
        assert "ESA" in text and text.endswith("?") and not outputs and not catalogue
        return
    assert len(catalogue) == len(outputs) == 1
    args = catalogue[0]
    if case == "I1-DE":
        assert "kWh" in text and "kW" in text and text.endswith("?")
        assert (
            float(args["input[ac_power_min]"])
            == float(args["input[ac_power_max]"])
            == 10
        )
        assert args["input[device_class]"] == "inverters"
    else:
        assert (
            args["input[text]"].upper() == "CHS2"
            and "CHS2" in text
            and "75K" not in text
        )
        assert {item["product_id"] for item in outputs[0]["items"]} == {
            1959,
            1960,
            1961,
        }


def test_unbound_voltage_never_streams_or_reaches_a_saved_message(
    wp: WP, monkeypatch: pytest.MonkeyPatch
) -> None:
    sample = CASES["A4-EN"]["expect"]

    async def respond(*args: Any) -> AsyncIterator[str]:
        for start in range(0, len(sample["answer"]), 7):
            yield sample["answer"][start : start + 7]

    monkeypatch.setattr(
        service.app.state,
        "chat_model",
        FunctionModel(stream_function=respond),
        raising=False,
    )
    text, _ = exchange(wp, "A4-EN")
    assert "Maximum PV input power" in text and "verify" in text
    assert all(
        word not in text for word in [*sample["blocked"], *sample["certificate"]]
    )


@pytest.mark.parametrize(
    "problem",
    [
        "",
        "two_models",
        "missing_tag",
        "other_document",
        "wrong_owner",
        "wrong_selection",
        "unresolved",
        "conflicting_models",
        "spaces",
        "compact",
        "input_and_output",
    ],
)
def test_stream_uses_only_the_authorized_rating_on_the_linked_page(
    problem: str,
    wp: WP,
    monkeypatch: pytest.MonkeyPatch,
    catalogue: list[dict[str, str]],
) -> None:
    from pydantic_ai.messages import ModelMessage, ToolReturnPart
    from pydantic_ai.models.function import AgentInfo, DeltaToolCall

    sample = CASES["A4-EN"]["expect"]
    chunk = sample["chunk"]
    url = ORIGIN + "/goodwe-esa.pdf"
    wp.manifest["documents"][0]["url"] = url
    pid = 6528 if problem == "wrong_selection" else 6512
    question = "What is the output of the GoodWe GW5K-ETA-G20?"
    if problem == "conflicting_models":
        question += " How about the GW10K-EHA-G20?"
    if problem == "unresolved":
        question = CASES["A4-EN"]["message"]
    if problem in ("spaces", "compact"):
        question = question.replace(
            "GW5K-ETA-G20", "GW5K ETA G20" if problem == "spaces" else "GW5KETAG20"
        )
    digits = {
        f"{chunk}.n{number}": value
        for number, value in enumerate(("220", "380", "230", "400"), 38)
    }
    digits.update(
        {f"{chunk}.n{n}": v for n, v in enumerate(("10", "29.999", "11", "30"), 21)}
    )
    if problem == "missing_tag":
        digits.pop(f"{chunk}.n38")
    passage = sample["p2"]
    if problem == "input_and_output":
        question = "What are the input and output voltages of the GW5K-ETA-G20?"
        passage += "\nRated Input Voltage [V]: [n42=120]/[n43=208]"
        digits.update({f"{chunk}.n42": "120", f"{chunk}.n43": "208"})

    class Search:
        def search(self, arguments: dict[str, Any], **kwargs: Any) -> dict[str, Any]:
            assert arguments["product_ids"] == [pid]
            return {
                "hits": [
                    {
                        "chunk_id": chunk,
                        "title": "Product certificate",
                        "page": 2,
                        "doc_type": "datasheet",
                        "doc_url": url,
                        "document_id": "doc",
                        "document_revision": "stale"
                        if problem == "other_document"
                        else "doc-1",
                        "evidence_product_id": 6528
                        if problem == "wrong_owner"
                        else pid,
                        "product_ids": [6512, 6528]
                        if problem == "two_models"
                        else [pid],
                        "text": passage,
                        "figures": digits,
                    }
                ]
            }

    async def respond(
        messages: list[ModelMessage], info: AgentInfo
    ) -> AsyncIterator[Any]:
        if not any(isinstance(p, ToolReturnPart) for m in messages for p in m.parts):
            yield {
                0: DeltaToolCall(
                    name="check_compatibility_and_docs",
                    json_args=json.dumps(
                        {"query": "rated voltage", "product_ids": [pid]}
                    ),
                    tool_call_id="source",
                )
            }
            return
        yield "Rated output voltage: 10 / "
        yield f"30 V [p. 2]({url}#page=2)"
        if problem == "input_and_output":
            yield f"\nInput voltage: 120/208 V [p. 2]({url}#page=2)"

    monkeypatch.setattr(service.app.state, "chat_search", Search(), raising=False)
    monkeypatch.setattr(
        service.app.state,
        "chat_model",
        FunctionModel(stream_function=respond),
        raising=False,
    )
    text, _ = exchange(wp, "A4-EN", question)
    assert "10 / 30" not in text
    if problem not in ("", "spaces", "compact", "input_and_output"):
        assert "verify" in text and "220/380" not in text
    else:
        assert "Backup" in text and all(x in text for x in sample["certificate"])
        assert url + "#page=2" in text
        if problem == "input_and_output":
            assert "Input voltage: 120/208 V" in text and text.count("#page=2") == 2


@pytest.mark.parametrize(
    "reply",
    [
        "Rated output voltage:\n10 / 30 V.",
        "Nennausgangsspannung im Ersatzstrombetrieb:\n10 / 30 V.",
        "Rated output voltages: 10 / 30 V and 11 / 30 V.",
        "Rated output voltage: 10 / 30 V.",
        "Rated output voltage:\n\n10 / 30 V.",
        "Rated output voltages:\n- 10 / 30 V\n- 11 / 30 V.",
        "Nennausgangsspannungen im Ersatzstrombetrieb:\n- 10 / 30 V\n- 11 / 30 V.",
        "Rated output voltages: 10 / 30 V. 11 / 30 V.",
        "Rated output voltages:\n- 10 / 30 V\n- 11 / 30 V\n- 11 / 30 V.",
    ],
)
def test_no_split_field_can_bypass_the_authority_check(
    wp: WP, monkeypatch: pytest.MonkeyPatch, reply: str
) -> None:
    async def respond(*args: Any) -> AsyncIterator[str]:
        for char in reply + " Rated AC output power: 5 kW.":
            yield char

    monkeypatch.setattr(
        service.app.state,
        "chat_model",
        FunctionModel(stream_function=respond),
        raising=False,
    )
    text, _ = exchange(wp, "A4-EN")
    assert "10 / 30" not in text and "11 / 30" not in text
    assert "Rated AC output power: 5 kW." in text


@pytest.mark.parametrize("lang", ["de", "en"])
@pytest.mark.parametrize("none_available", [False, True])
def test_localised_parts_only_offer_review_for_unpublished_rows(
    wp: WP,
    catalogue: list[dict[str, str]],
    lang: str,
    none_available: bool,
) -> None:
    for product in wp.manifest["products"]:
        if none_available or product["model"] == "GW5K-ETA-G20":
            product["locale_product_ids"].pop(lang)
    heading = "Meine Stückliste:" if lang == "de" else "My list:"
    question = heading + "\nGW3K-EHA-G20 x 2\nGW5K-ETA-G20 x 4\nGW5K-ETA-G20 x 6"
    text, outputs = exchange(wp, "C1-" + lang.upper(), question)
    result = outputs[0]
    assert [item["quantity"] for item in result["items"]] == (
        [] if none_available else [2]
    )
    assert not any("draft_action_payload" in item for item in result["items"])
    assert [item.replace("\u00a0", " ") for item in result["unmatched"]] == (
        (["GW3K-EHA-G20 × 2"] if none_available else [])
        + ["GW5K-ETA-G20 × 4", "GW5K-ETA-G20 × 6"]
    )
    assert ("erneut" if lang == "de" else "again") in text
    assert result["follow_ups"] == [
        "Technikteam fragen" if lang == "de" else "Ask an engineer"
    ]


def test_empty_woo_detail_keeps_the_whole_list_read_only(
    wp: WP, catalogue: list[dict[str, str]], monkeypatch: pytest.MonkeyPatch
) -> None:
    original = WP.__call__

    def empty_detail(server: WP, request: httpx.Request) -> httpx.Response:
        result = original(server, request)
        if request.url.path.endswith("/get-product/run"):
            row = result.json()
            if row["model"] == "GW5K-ETA-G20":
                return httpx.Response(
                    200, json={"product_id": row["product_id"], "title": "", "url": ""}
                )
        return result

    monkeypatch.setattr(WP, "__call__", empty_detail)
    _, outputs = exchange(wp, "C1-EN", "My list:\nGW3K-EHA-G20 x 2\nGW5K-ETA-G20 x 4")
    result = outputs[0]
    assert result["unmatched"] == ["GW5K-ETA-G20 ×\u00a04"]
    assert len(result["items"]) == 1
    assert "draft_action_payload" not in result["items"][0]


@pytest.mark.parametrize("unknown", [True, False])
def test_a_heading_is_not_a_missing_part_and_unknown_last_item_blocks_the_draft(
    wp: WP, catalogue: list[dict[str, str]], unknown: bool
) -> None:
    question = "My list:\nGW3K-EHA-G20 x 2\nGW5K-ETA-G20 x 4"
    if unknown:
        question += "\n3. XYZ-99-X x 3 — is this a three-phase inverter?"
    text, outputs = exchange(wp, "C1-EN", question)
    result = outputs[0]
    assert [item["quantity"] for item in result["items"]] == [2, 4]
    if unknown:
        assert "2 of 3" in text and result["unmatched"] == ["XYZ-99-X"]
        assert not any("draft_action_payload" in row for row in result["items"])
    else:
        assert not result["unmatched"] and not result["truncated"]
        assert all("draft_action_payload" in row for row in result["items"])


@pytest.mark.parametrize(
    "count",
    [
        "x 0",
        "x -1",
        "x 0.5",
        "0.5 pcs",
        "0,5 Stück",
        "-1 pcs",
        "-1 Stück",
        "0.5 pieces",
        "-2 units",
    ],
)
def test_invalid_quantities_cannot_be_replaced_by_a_single_unit(
    wp: WP, catalogue: list[dict[str, str]], count: str
) -> None:
    text, outputs = exchange(wp, "C1-EN", f"GW3K-EHA-G20 {count}\nGW5K-ETA-G20 x 3")
    assert not outputs[0]["items"]
    assert ("Stückzahl" if "Stück" in count else "quantity") in text


@pytest.mark.parametrize("suffix", ["2 pcs", "2 Stück"])
def test_complete_whole_number_count_can_be_added(
    wp: WP, catalogue: list[dict[str, str]], suffix: str
) -> None:
    _, outputs = exchange(wp, "C1-EN", f"GW3K-EHA-G20 {suffix}\nGW5K-ETA-G20 x 3")
    assert [row["draft_action_payload"]["quantity"] for row in outputs[0]["items"]] == [
        2,
        3,
    ]


@pytest.mark.parametrize("separator", [", ", " ", " — "])
def test_unknown_final_model_with_a_question_never_disappears(
    wp: WP, catalogue: list[dict[str, str]], separator: str
) -> None:
    _, outputs = exchange(
        wp,
        "C1-EN",
        "GW3K-EHA-G20 x 2\nGW5K-ETA-G20 x 4\n3. XYZ-99-X x 3"
        + separator
        + "is this a three-phase inverter?",
    )
    assert outputs[0]["unmatched"] and "XYZ-99-X" in outputs[0]["unmatched"][0]
    assert not any("draft_action_payload" in row for row in outputs[0]["items"])


def test_comparing_models_on_separate_lines_does_not_create_a_list(
    wp: WP, catalogue: list[dict[str, str]], monkeypatch: pytest.MonkeyPatch
) -> None:
    async def respond(*args: Any) -> AsyncIterator[str]:
        yield "Which performance figures do you want to compare?"

    monkeypatch.setattr(
        service.app.state,
        "chat_model",
        FunctionModel(stream_function=respond),
        raising=False,
    )
    text, outputs = exchange(
        wp, "C1-EN", "Compare these products:\nGW3K-EHA-G20\nGW5K-ETA-G20"
    )
    assert "compare" in text and not outputs
