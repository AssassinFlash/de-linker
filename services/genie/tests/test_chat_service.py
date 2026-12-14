"""A support address, a callback and a draft inquiry have different visible outcomes."""

from __future__ import annotations

import pytest
from fastapi.testclient import TestClient
from test_chat import URL, WP, Json, ask, events, headers
from test_chat import wp as wp

import linker_genie.app as service
from linker_genie.contact import asks_service_address


def reply(wp: WP, lang: str, question: str) -> list[Json]:
    response = TestClient(service.app).post(
        URL, json=ask(question), headers=headers(locale=lang)
    )
    frames = events(response)
    assert frames[-1]["type"] == "finish"
    assert len(wp.commits) == 1
    assert all(call.endswith(("/context", "/commit")) for call in wp.calls)
    return [p for p in wp.history[-1]["parts"] if p["type"] != "step-start"]


@pytest.mark.parametrize(
    "lang,question",
    [
        ("en", "How can I contact the service team?"),
        ("de", "Wie erreiche ich den Kundendienst?"),
        ("en", "What is the customer service email address?"),
        ("de", "Wie lautet die E-Mail-Adresse des Kundenservice?"),
        ("de", "Wie kann ich Ihren Support kontaktieren?"),
        ("en", "How do we reach technical support?"),
        ("en", "How can I contact the service team, please?"),
        ("en", "Please, how can I get in touch with customer support?"),
        ("de", "Wie lautet die E-Mail-Adresse des Kundendienstes?"),
        ("de", "Wie erreiche ich den technischen Support?"),
        ("de", "Wie kann ich bitte den technischen Kundendienst erreichen?"),
        ("de", "Wie erreiche ich Ihren Kundensupport bitte?"),
        ("en", "How can I reach your support team?"),
        ("de", "Wie lautet die E-Mail-Adresse Ihres technischen Supports?"),
    ],
)
def test_contact_details_are_answered_without_an_engineering_form(
    wp: WP, lang: str, question: str
) -> None:
    wp.context["page_context"] = {"type": "product", "product_id": 1}
    parts = reply(wp, lang, question)
    assert [part["type"] for part in parts] == ["text"]
    assert parts[0]["text"] == (
        "Bitte wenden Sie sich an unser Team unter sales@de-linker.com."
        if lang == "de"
        else "Please contact our team at sales@de-linker.com."
    )


@pytest.mark.parametrize(
    "lang,question",
    [
        ("en", "Ask an engineer"),
        ("de", "Technikteam fragen"),
        ("de", "Bitte rufen Sie mich zurück."),
        ("en", "Please have your support team contact me."),
    ],
)
def test_a_requested_handoff_offers_one_review_without_repeating_it(
    wp: WP, lang: str, question: str
) -> None:
    parts = reply(wp, lang, question)
    assert [p["type"] for p in parts] == ["tool-open_b2b_handoff_or_draft_inquiry"]
    offer = parts[0]["output"]
    assert offer["kind"] == "handoff" and offer["summary"].endswith("?")


def test_the_draft_inquiry_still_needs_its_separate_review_instruction(wp: WP) -> None:
    wp.context["draft"] = [{"product_id": 1, "quantity": 2}]
    parts = reply(wp, "en", "Submit my inquiry")
    assert parts[0]["type"] == "text" and "quantities" in parts[0]["text"]
    assert parts[1]["output"]["kind"] == "inquiry"


@pytest.mark.parametrize(
    "question",
    [
        "Does GW120K-HT support backup?",
        "Where is the service contact relay?",
        "How can I contact the service team and check my inquiry status?",
        "Wie kann ich den Support kontaktieren, um einen Rückruf zu bitten?",
        "I don't need to contact customer service.",
        "Kundendienst bitte kontaktieren Sie mich.",
    ],
)
def test_support_wording_does_not_swallow_other_requests(question: str) -> None:
    assert not asks_service_address(question)
