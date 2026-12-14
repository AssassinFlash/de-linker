"""A follow-up must read the current rated output, not the previous card's numbers."""

from __future__ import annotations

from collections.abc import AsyncIterator
from copy import deepcopy
from pathlib import Path
from typing import Any

import pytest
from fastapi.testclient import TestClient
from pydantic_ai.models.function import FunctionModel
from test_chat import ORIGIN, URL, WP, ask, events, headers
from test_chat import wp as wp

import linker_genie.app as service
from linker_genie.chat_events import _LINKS
from linker_genie.quality import citations, documents
from linker_genie.quality.turns import TurnSource

EN = "What is the rated AC output of this model?"
DE = "Wie hoch ist die AC-Nennleistung dieses Geräts?"


def detail(wp: WP, model: str = "GW120K-HT") -> None:
    wp.manifest["products"][0]["model"] = model
    wp.rows[0].update(model=model, title=model, facts={"ac_power_kw": 9.9})
    result = TestClient(service.app).post(URL, json=ask(model), headers=headers())
    assert events(result)[-1]["type"] == "finish"
    assert "9.9 kW" in result.text
    wp.calls.clear()
    wp.rows[0].update(
        facts={"ac_power_kw": 120, "pv_input_kw": 180, "ac_apparent_kva": 132},
        figures={
            "ac_output_kw_nominal": {
                "value": "120000",
                "unit": "W",
                "citation": {"url": ORIGIN + "/saj.pdf", "page": 2},
            },
            "ac_output_kw_max": {"value": "132", "unit": "kW"},
        },
        documents=wp.manifest["documents"],
    )


def follow(wp: WP, question: str = EN, locale: str = "en") -> str:
    result = TestClient(service.app).post(
        URL, json=ask(question, "next"), headers=headers(locale=locale)
    )
    frames = events(result)
    assert frames[-1]["type"] == "finish" and len(wp.commits) == 2
    answer = "".join(f["delta"] for f in frames if f["type"] == "text-delta")
    assert answer == "".join(
        p["text"] for p in wp.history[-1]["parts"] if p["type"] == "text"
    )
    assert "1234.56" not in result.text
    return answer


@pytest.mark.parametrize(
    "question,locale,metric",
    [(EN, "de", "rated AC output"), (DE, "en", "AC-Nennleistung")],
)
def test_one_model_follow_up_reads_woo_and_cites_the_current_rating(
    wp: WP, question: str, locale: str, metric: str
) -> None:
    detail(wp)
    text = follow(wp, question, locale)
    assert metric in text and "120 kW" in text
    assert f"[GW120K-HT]({ORIGIN}/product/1/)" in text
    assert f"({ORIGIN}/saj.pdf#page=2)" in text
    assert not any(term in text for term in ("9.9", "132", "180", "°", "400 V", "max"))
    assert sum(call.endswith("/get-product/run") for call in wp.calls) == 1


def test_rated_answer_keeps_the_current_figure_reference_for_review(
    wp: WP, tmp_path: Path
) -> None:
    detail(wp)
    text = follow(wp)
    turn = TurnSource(tmp_path / "turns.sqlite").after(0, 2)[-1]
    assert citations.verify(turn) == []
    assert "p1.ac_output_kw_nominal.source" in turn.output["blocks"][0]["refs"]
    assert "p. 2" in text


@pytest.mark.parametrize(
    "question,lang,expected",
    [
        ("What is its rated AC output?", "en", "29.999 kW"),
        ("And its rated AC power?", "en", "29.999 kW"),
        ("What’s its AC rated output power?", "en", "29.999 kW"),
        ("Wie hoch ist die AC-Nennleistung?", "de", "29,999 kW"),
        ("Und die AC-Nennleistung?", "de", "29,999 kW"),
        ("Welche AC-Nennleistung hat dieses Modell?", "de", "29,999 kW"),
    ],
)
def test_short_follow_ups_are_not_specific_to_one_model(
    wp: WP, question: str, lang: str, expected: str
) -> None:
    detail(wp, "CHS2-29.9K-T4-X")
    wp.rows[0]["facts"]["ac_power_kw"] = 29.999
    wp.rows[0]["figures"]["ac_output_kw_nominal"]["value"] = "29999"
    answer = follow(wp, question, lang)
    assert "CHS2-29.9K-T4-X" in answer and expected in answer
    assert "/saj.pdf#page=2" in answer


@pytest.mark.parametrize(
    "question",
    [
        "What is its maximum AC output?",
        "What is the rated AC output of this model at 400 V?",
        "And its rated AC power at 50 °C?",
        "What is the rated AC output of this model and the maximum apparent power?",
        "Wie hoch ist die AC-Nennleistung im Ersatzstrombetrieb?",
        "Wie hoch ist die AC-Nennleistung von MODEL-2?",
        "Is the rated AC output of this model 999 kW?",
    ],
)
def test_another_topic_or_condition_does_not_take_the_shortcut(
    wp: WP, monkeypatch: pytest.MonkeyPatch, question: str
) -> None:
    detail(wp)
    ordinary_reply(monkeypatch)
    assert follow(wp, question) == "Which specification should I check?"
    assert not any(p.endswith("/get-product/run") for p in wp.calls)


def ordinary_reply(monkeypatch: pytest.MonkeyPatch) -> None:
    async def respond(*_: Any) -> AsyncIterator[str]:
        yield "Which specification should I check?"

    monkeypatch.setattr(
        service.app.state,
        "chat_model",
        FunctionModel(stream_function=respond),
        raising=False,
    )


@pytest.mark.parametrize(
    "case", ["recommendation", "unrelated", "several", "comparison"]
)
def test_do_not_inherit_an_ordinary_catalogue_reply(
    wp: WP, monkeypatch: pytest.MonkeyPatch, case: str
) -> None:
    detail(wp)
    message = wp.history[-1]
    tool = message["parts"][-1]
    if case == "recommendation":
        tool["input"] = {"query": "saj"}
    elif case == "unrelated":
        message["parts"] = [{"type": "text", "text": "Ask us about a project."}]
    elif case == "comparison":
        tool.update(
            type="tool-compare_ci_products",
            input={"product_ids": [1, 2]},
            output={"models": [{"product_id": 1}, {"product_id": 2}]},
        )
    else:
        tool["output"]["items"].append({"model": "MODEL-2", "product_id": 2})
    ordinary_reply(monkeypatch)
    assert follow(wp) == "Which specification should I check?"
    assert not any(p.endswith("/get-product/run") for p in wp.calls)


def test_signed_product_page_keeps_its_existing_product_and_document_actions(
    wp: WP,
) -> None:
    detail(wp)
    wp.context["page_context"] = {"type": "product", "product_id": 2}
    text = follow(wp)
    assert "MODEL-2" in text and "GW120K-HT" not in text
    tools = [p for p in wp.history[-1]["parts"] if p["type"].startswith("tool-")]
    assert tools[0]["input"]["product_id"] == 2
    assert tools[1]["input"]["product_ids"] == [2]


def test_review_detects_a_replaced_citation_page(wp: WP, tmp_path: Path) -> None:
    detail(wp)
    follow(wp)
    turn = TurnSource(tmp_path / "turns.sqlite").after(0, 2)[-1]
    changed = deepcopy(turn)
    block = changed.output["blocks"][0]
    block["text"] = block["text"].replace("#page=2", "#page=5")
    assert citations.verify(changed)
    assert citations.verify(turn) == []


@pytest.mark.parametrize("fault", ["withdrawn", "replaced", "language"])
def test_a_prior_product_cannot_grant_current_permission(wp: WP, fault: str) -> None:
    detail(wp)
    product = wp.manifest["products"][0]
    if fault == "withdrawn":
        wp.manifest["products"].pop(0)
    elif fault == "replaced":
        product["model"] = "REPLACEMENT-1"
    else:
        product["published_locale_ids"] = [1]
    text = follow(wp, DE, "de")
    assert "Modellnummer" in text
    assert "kW" not in text and "pdf" not in text
    assert not any(call.endswith("/get-product/run") for call in wp.calls)


@pytest.mark.parametrize(
    "fault",
    [
        "maximum",
        "missing",
        "wrong-unit",
        "different-amount",
        "condition",
        "wrong-owner",
        "wrong-document",
        "wrong-revision",
        "wrong-bytes",
        "no-page",
        "wrong-model",
    ],
)
def test_only_a_verified_unqualified_nominal_figure_can_supply_the_answer(
    wp: WP, fault: str
) -> None:
    detail(wp)
    row = wp.rows[0]
    doc = deepcopy(wp.manifest["documents"][0])
    row["documents"] = [doc]
    figure = row["figures"]["ac_output_kw_nominal"]
    if fault == "maximum":
        del row["figures"]["ac_output_kw_nominal"]
        row["facts"]["ac_power_kw"] = 132
    elif fault == "missing":
        row["facts"]["ac_power_kw"] = "unknown"
    elif fault == "wrong-unit":
        figure["unit"] = "VA"
    elif fault == "different-amount":
        figure["value"] = "132000"
    elif fault == "condition":
        figure["qualifier"] = {"condition": "Only at 400 V"}
    elif fault == "wrong-owner":
        doc["product_ids"] = [2]
        wp.manifest["documents"][0]["product_ids"] = [2]
    elif fault == "wrong-document":
        doc["document_id"] = "other"
    elif fault == "wrong-revision":
        doc["document_revision"] = "stale"
    elif fault == "wrong-bytes":
        doc["blob_sha256"] = "f" * 64
    elif fault == "no-page":
        figure["citation"]["page"] = 0
    else:
        row["model"] = "MODEL-2"
    text = follow(wp)
    assert "verify" in text and "kW" not in text
    assert "pdf" not in text and "132" not in text and "MODEL-2" not in text


def test_reauthorization_blocks_an_inflight_withdrawal(
    wp: WP, monkeypatch: pytest.MonkeyPatch
) -> None:
    from linker_genie.publication import PublicationChanged

    detail(wp)

    def withdrawn(*_: Any) -> None:
        raise PublicationChanged("withdrawn")

    monkeypatch.setattr(service.app.state.publication, "validate", withdrawn)
    result = TestClient(service.app).post(URL, json=ask(EN, "next"), headers=headers())
    frames = events(result)
    assert frames[-1]["type"] == "error"
    assert len(wp.commits) == 1
    assert "120 kW" not in result.text and "saj.pdf" not in result.text
    assert any(call.endswith("/get-product/run") for call in wp.calls)


@pytest.mark.parametrize("substitution", ["180 kW", "132 kW", "120 kVA", "120 W"])
def test_review_distinguishes_nominal_output_from_other_figures(
    wp: WP, tmp_path: Path, substitution: str
) -> None:
    detail(wp)
    follow(wp)
    turn = TurnSource(tmp_path / "turns.sqlite").after(0, 2)[-1]
    assert citations.verify(turn) == []
    changed = deepcopy(turn)
    block = changed.output["blocks"][0]
    assert "120 kW" in block["text"]
    block["text"] = block["text"].replace("120 kW", substitution)
    assert citations.verify(changed)
    assert citations.verify(turn) == []


def test_review_distinguishes_the_german_decimal_rating(wp: WP, tmp_path: Path) -> None:
    detail(wp, "CHS2-29.9K-T4-X")
    wp.rows[0]["facts"]["ac_power_kw"] = 29.999
    wp.rows[0]["figures"]["ac_output_kw_nominal"]["value"] = "29999"
    answer = follow(wp, DE, "en")
    assert "29,999 kW" in answer
    turn = TurnSource(tmp_path / "turns.sqlite").after(0, 2)[-1]
    assert citations.verify(turn) == []
    changed = deepcopy(turn)
    changed.output["blocks"][0]["text"] = answer.replace("29,999 kW", "180 kW")
    assert citations.verify(changed)


def test_other_claims_keep_their_existing_product_check(wp: WP, tmp_path: Path) -> None:
    detail(wp)
    follow(wp)
    turn = TurnSource(tmp_path / "turns.sqlite").after(0, 2)[-1]
    turn.output["blocks"][0].update(text="PV input is 180 kW.", refs=["1"])
    assert citations.verify(turn) == []


def test_other_measurements_citing_same_page_do_not_acquire_the_rating_ref(
    wp: WP, tmp_path: Path
) -> None:
    detail(wp)
    follow(wp)
    turn = TurnSource(tmp_path / "turns.sqlite").after(0, 2)[-1]
    block = turn.output["blocks"][0]
    source = documents.rated_page(turn.tool_calls)
    assert source is not None and source.ref in block["refs"]
    block.update(text=f"PV input is 180 kW. [Datasheet]({source.url})", refs=[])
    documents.bind_references([block], turn.tool_calls, _LINKS)
    assert source.ref not in block["refs"]
