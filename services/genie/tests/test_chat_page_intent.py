"""A signed page gives context only to questions about that page."""

from __future__ import annotations

from collections.abc import AsyncIterator
from types import SimpleNamespace
from typing import Any

import pytest
from fastapi.testclient import TestClient
from pydantic_ai.models.function import FunctionModel
from test_chat import URL, WP, ask, events, headers
from test_chat import wp as wp
from test_chat_service import reply

import linker_genie.app as service
from linker_genie.jev import Reading


@pytest.mark.parametrize(
    "lang,question,expected",
    [
        ("en", "Please call us back.", "handoff"),
        ("de", "Bitte rufen Sie uns zurück.", "handoff"),
        ("en", "Can you call me about the delivery?", "handoff"),
        ("de", "Bitte rufen Sie mich wegen der Lieferung zurück.", "handoff"),
        ("en", "Please do not call me. How do I contact support by email?", "sales@"),
        (
            "de",
            "Ich möchte keinen Rückruf. Wie erreiche ich Ihren Support per E-Mail?",
            "sales@",
        ),
        ("en", "What are your business hours?", "sales@"),
        ("de", "Wie sind Ihre Öffnungszeiten?", "sales@"),
        ("en", "Where can I find the FAQ?", "/faq-download/"),
        ("de", "Wo finde ich die FAQ?", "/de/faq-dokumente/"),
        ("en", "How do I register for a business account?", "/my-account/register/"),
        (
            "de",
            "Wie kann ich ein Geschäftskonto eröffnen?",
            "/de/mein-konto/registrieren/",
        ),
    ],
)
def test_unrelated_questions_never_inherit_a_product(
    wp: WP, lang: str, question: str, expected: str
) -> None:
    wp.context["page_context"] = {"type": "product", "product_id": 1}
    parts = reply(wp, lang, question)
    assert len(parts) == 1
    if expected == "handoff":
        assert parts[0]["output"]["kind"] == "handoff"
    else:
        assert expected in parts[0]["text"]


@pytest.mark.parametrize(
    "lang,question",
    [
        ("en", "What is the AC output of this model?"),
        ("de", "Wie hoch ist die AC-Nennleistung dieses Modells?"),
        ("en", "How many MPPTs does this device have?"),
        ("de", "Wie viele MPPT hat dieses Gerät?"),
        ("en", "What does MODEL-1 cost?"),
    ],
)
def test_current_device_questions_still_resolve_without_a_classifier(
    wp: WP, lang: str, question: str
) -> None:
    wp.context["page_context"] = {"type": "product", "product_id": 1}
    result = TestClient(service.app).post(
        URL, json=ask(question), headers=headers(locale=lang)
    )
    stream = events(result)
    assert stream[-1]["type"] == "finish"
    tool = next(f["output"] for f in stream if f["type"] == "tool-output-available")
    assert tool["items"][0]["product_id"] == 1


@pytest.mark.parametrize("confidence", [0.79, 0.99])
def test_classifier_cannot_borrow_page_identity_for_an_unrelated_question(
    wp: WP, monkeypatch: pytest.MonkeyPatch, confidence: float
) -> None:
    wp.context["page_context"] = {"type": "product", "product_id": 1}
    reading = Reading("documents_specs", confidence, 0.0, 0, 0, 0, 0)
    monkeypatch.setattr(
        service.app.state, "chat_jev", SimpleNamespace(read=lambda *_: reading)
    )
    parts = reply(wp, "en", "Where can I find the FAQ?")
    assert "/faq-download/" in parts[0]["text"]


@pytest.mark.parametrize("classified", [True, False])
def test_unrecognized_question_is_passed_on_without_assuming_a_model(
    wp: WP, monkeypatch: pytest.MonkeyPatch, classified: bool
) -> None:
    wp.context["page_context"] = {"type": "product", "product_id": 1}
    if classified:
        reading = Reading("other", 0.99, 0.0, 0, 0, 0, 0)
        monkeypatch.setattr(
            service.app.state, "chat_jev", SimpleNamespace(read=lambda *_: reading)
        )

    async def respond(*_: Any) -> AsyncIterator[str]:
        yield "Please explain which project you are referring to."

    monkeypatch.setattr(
        service.app.state,
        "chat_model",
        FunctionModel(stream_function=respond),
        raising=False,
    )
    parts = reply(wp, "en", "How should I describe a new project?")
    assert (
        len(parts) == 1
        and parts[0]["text"] == "Please explain which project you are referring to."
    )
