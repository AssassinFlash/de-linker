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
        ("en", "Where is your Contact Us page?", "/contact/"),
        ("en", "How can I open the Contact Us page?", "/contact/"),
        ("de", "Wo finde ich die Seite „Kontaktieren Sie uns“?", "/de/kontakt/"),
        ("de", "Bitte kontaktieren Sie uns nicht wegen der Lieferung.", "sales@"),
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
    assert "1234.56" not in result.text
    assert not tool["items"][0]["price_visible"]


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


@pytest.mark.parametrize(
    "lang,question,library",
    [
        (
            "en",
            "Which models have VDE-AR-N 4105 or VDE-AR-N 4110 grid certificates?",
            "/faq-download/",
        ),
        (
            "de",
            "Für welche Modelle liegen Netzanschlusszertifikate nach VDE-AR-N 4105 "
            "oder VDE-AR-N 4110 vor?",
            "/de/faq-dokumente/",
        ),
    ],
)
def test_faq_grid_certificates_open_the_two_filtered_lists(
    wp: WP, lang: str, question: str, library: str
) -> None:
    wp.context["page_context"] = {"type": "faq", "url": library}
    doc = wp.manifest["documents"][0]
    doc.update(type="certificate", title="VDE-AR-N 4105:2018-11", product_ids=[1])
    wp.manifest["documents"].append(
        dict(doc, document_id="mv", title="VDE-AR-N 4110 / 4120", product_ids=[2])
    )
    wp.manifest["products"][1]["documents"].append("mv")
    frames = events(
        TestClient(service.app).post(
            URL, json=ask(question), headers=headers(locale=lang)
        )
    )
    assert frames[-1]["type"] == "finish"
    assert not any(frame["type"].startswith("tool-") for frame in frames)
    text = "".join(f["delta"] for f in frames if f["type"] == "text-delta")
    for standard, model in [("4105", "MODEL-1"), ("4110", "MODEL-2")]:
        assert (
            f"[VDE-AR-N {standard}]({library}?tab=documents&type=certificate&q={standard})"
            in text
        )
        assert model in next(line for line in text.splitlines() if standard in line)
        assert text.count(model) == 1
    assert all(call.endswith(("/context", "/commit")) for call in wp.calls)


def test_certificate_links_remain_when_no_example_can_be_shown(wp: WP) -> None:
    doc = wp.manifest["documents"][0]
    doc.update(type="certificate", title="VDE-AR-N 4105")
    first, second = wp.manifest["products"]
    first["published_locale_ids"] = [101]
    second["documents"] = ["sheet", "other", "missing"]
    wp.manifest["documents"].extend(
        [
            dict(doc, document_id="sheet", type="datasheet"),
            dict(doc, document_id="other", title="Report 4105"),
            dict(doc, document_id="missing", title=None),
        ]
    )
    wp.manifest["products"].append(
        dict(
            first,
            product_id=3,
            model="[x](/contact/)",
            published_locale_ids=[3],
            locale_product_ids={"en": 3},
        )
    )
    doc["product_ids"].append(3)
    question = "Which models have VDE-AR-N 4105 or VDE-AR-N 4110 grid certificates?"
    text = reply(wp, "en", question)[0]["text"]
    assert "q=4105" in text and "q=4110" in text
    assert "MODEL-" not in text and "/contact/" not in text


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


@pytest.mark.parametrize("classified", [True, False])
@pytest.mark.parametrize(
    "lang,question",
    [
        ("en", "How many MPPTs does MODEL-2 have?"),
        ("en", "What is the rated power of MODEL-2?"),
        ("de", "Welche Nennleistung hat MODEL-2?"),
        ("en", "What is the AC output of MODEL-2?"),
        ("de", "Wie viele MPPT hat MODEL-2?"),
        ("en", "Does MODEL-2 have a VDE-AR-N 4105 grid certificate?"),
        ("de", "Liegt für MODEL-2 ein Netzanschlusszertifikat nach VDE-AR-N 4110 vor?"),
    ],
)
def test_model_named_in_a_question_beats_the_open_product(
    wp: WP, monkeypatch: pytest.MonkeyPatch, classified: bool, lang: str, question: str
) -> None:
    wp.context["page_context"] = {"type": "product", "product_id": 1}
    if classified:
        reading = Reading("documents_specs", 0.99, 0.0, 0, 0, 0, 0)
        monkeypatch.setattr(
            service.app.state, "chat_jev", SimpleNamespace(read=lambda *_: reading)
        )
    result = TestClient(service.app).post(
        URL, json=ask(question), headers=headers(locale=lang)
    )
    wire = events(result)
    assert wire[-1]["type"] == "finish" and len(wp.commits) == 1
    args = [part["input"] for part in wire if part["type"] == "tool-input-available"]
    assert args[0]["product_id"] == 2 and args[1]["product_ids"] == [2]
    assert "MODEL-2" in result.text and "MODEL-1" not in result.text
    assert "1234.56" not in result.text


@pytest.mark.parametrize(
    "query",
    [
        "What is the AC output of MODEL-3?",
        "What is the AC output of MODEL-2-LT?",
        "What is the AC output of MODEL-2 and MODEL-1?",
        "Welche Nennleistung hat MODEL-2 und MODEL-3?",
    ],
)
def test_uncertain_names_never_inherit_a_page_model(wp: WP, query: str) -> None:
    wp.context["page_context"] = {"type": "product", "product_id": 1}
    parts = reply(wp, "en", query)
    assert len(parts) == 1 and "model" in parts[0]["text"].casefold()
    assert "MODEL-1" not in parts[0]["text"]


@pytest.mark.parametrize("lang,chip", [("en", "Documents"), ("de", "Unterlagen")])
def test_product_document_chip_scopes_both_files_to_current_page(
    wp: WP, lang: str, chip: str
) -> None:
    wp.context["page_context"] = {"type": "product", "product_id": 1}
    frames = events(
        TestClient(service.app).post(URL, json=ask(chip), headers=headers(locale=lang))
    )
    assert frames[-1]["type"] == "finish"
    lookup = next(
        e
        for e in frames
        if e.get("toolName") == "check_compatibility_and_docs"
        and e["type"] == "tool-input-available"
    )
    assert lookup["input"]["product_ids"] == [1]
    assert "MODEL-1" in lookup["input"]["query"]


@pytest.mark.parametrize(
    "lang,chip", [("en", "Compare with…"), ("de", "Vergleichen mit …")]
)
def test_compare_chip_asks_then_compares_exactly_one_second_model(
    wp: WP, lang: str, chip: str
) -> None:
    wp.context["page_context"] = {"type": "product", "product_id": 1}
    client = TestClient(service.app)
    first = client.post(URL, json=ask(chip), headers=headers(locale=lang))
    assert events(first)[-1]["type"] == "finish"
    assert "MODEL-1" in first.text and "?" in first.text
    second = client.post(URL, json=ask("MODEL-2", "next"), headers=headers(locale=lang))
    frames = events(second)
    assert frames[-1]["type"] == "finish"
    assert any(
        e.get("toolName") == "compare_ci_products"
        and e.get("input") == {"product_ids": [1, 2]}
        for e in frames
    )
    assert "1234.56" not in second.text


@pytest.mark.parametrize(
    "lang,question",
    [
        ("en", "Please do not call us."),
        ("en", "Do not contact me."),
        ("en", "No callback, please."),
        ("en", "No call back please."),
        ("en", "No callback is required."),
        ("de", "Kein Rückruf, bitte."),
        ("de", "Bitte kontaktieren Sie uns nicht."),
        ("de", "Bitte rufen Sie uns nicht zurück."),
    ],
)
@pytest.mark.parametrize("classified", [False, True])
def test_declined_callbacks_cannot_be_reintroduced_by_a_classifier(
    wp: WP, monkeypatch: pytest.MonkeyPatch, lang: str, question: str, classified: bool
) -> None:
    wp.context["page_context"] = {"type": "product", "product_id": 1}
    if classified:
        reading = Reading("talk_to_person", 0.99, 1.0, 1.0, 0, 0, 0)
        monkeypatch.setattr(
            service.app.state, "chat_jev", SimpleNamespace(read=lambda *_: reading)
        )
    parts = reply(wp, lang, question)
    assert len(parts) == 1 and "chat" in parts[0]["text"].casefold()


@pytest.mark.parametrize(
    "question,model",
    [
        ("No callback, please. What is the rated power of MODEL-2?", True),
        ("Kein Rückruf, bitte. Welche Nennleistung hat MODEL-2?", True),
        ("Do not call me, just send an email.", False),
        ("No callback, please. How do I contact support by email?", False),
        (
            "Bitte rufen Sie uns nicht zurück. Wie erreiche ich den Support per E-Mail?",
            False,
        ),
    ],
)
@pytest.mark.parametrize("classified", [False, True])
def test_an_explicit_refusal_does_not_hide_the_remaining_question(
    wp: WP,
    monkeypatch: pytest.MonkeyPatch,
    question: str,
    model: bool,
    classified: bool,
) -> None:
    wp.context["page_context"] = {"type": "product", "product_id": 1}
    if classified:
        reading = Reading("talk_to_person", 0.99, 0, 1, 0, 0, 0)
        monkeypatch.setattr(
            service.app.state, "chat_jev", SimpleNamespace(read=lambda *_: reading)
        )
    result = TestClient(service.app).post(URL, json=ask(question), headers=headers())
    assert events(result)[-1]["type"] == "finish"
    assert "open_b2b_handoff" not in result.text
    assert ("MODEL-2" if model else "sales@de-linker.com") in result.text
    assert "MODEL-1" not in result.text
