"""Original customer questions on the signed stream, including the saved reply."""

from __future__ import annotations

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


def exchange(wp: WP, case: str) -> tuple[str, list[dict[str, Any]]]:
    row = CASES[case]
    reply = TestClient(service.app).post(
        URL, json=ask(row["message"]), headers=headers(locale=row["lang"])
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

    monkeypatch.setattr(service, "_vocabulary", Catalogue())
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
    "problem", ["", "two_models", "missing_tag", "other_document", "wrong_owner"]
)
def test_stream_uses_only_the_authorized_rating_on_the_linked_page(
    problem: str, wp: WP, monkeypatch: pytest.MonkeyPatch
) -> None:
    from pydantic_ai.messages import ModelMessage, ToolReturnPart
    from pydantic_ai.models.function import AgentInfo, DeltaToolCall

    sample = CASES["A4-EN"]["expect"]
    chunk = sample["chunk"]
    url = ORIGIN + "/saj.pdf"
    digits = {
        f"{chunk}.n{number}": value
        for number, value in enumerate(("220", "380", "230", "400"), 38)
    }
    digits.update(
        {f"{chunk}.n{n}": v for n, v in enumerate(("10", "29.999", "11", "30"), 21)}
    )
    if problem == "missing_tag":
        digits.pop(f"{chunk}.n38")

    class Search:
        def search(self, arguments: dict[str, Any], **kwargs: Any) -> dict[str, Any]:
            assert arguments["product_ids"] == [1]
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
                        "evidence_product_id": 2 if problem == "wrong_owner" else 1,
                        "product_ids": [1, 2] if problem == "two_models" else [1],
                        "text": sample["p2"],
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
                    json_args='{"query":"rated voltage","product_ids":[1]}',
                    tool_call_id="source",
                )
            }
            return
        yield "Rated output voltage: 10 / "
        yield f"30 V [p. 2]({url}#page=2)"

    monkeypatch.setattr(service.app.state, "chat_search", Search(), raising=False)
    monkeypatch.setattr(
        service.app.state,
        "chat_model",
        FunctionModel(stream_function=respond),
        raising=False,
    )
    text, _ = exchange(wp, "A4-EN")
    assert "10 / 30" not in text
    if problem:
        assert "verify" in text and "220/380" not in text
    else:
        assert "Backup" in text and all(x in text for x in sample["certificate"])
        assert url + "#page=2" in text
