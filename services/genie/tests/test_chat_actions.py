"""One useful project question after an authorized, single-model result."""

from __future__ import annotations

import pytest
from fastapi.testclient import TestClient
from test_chat import URL, WP, ask, events, headers
from test_chat import wp as wp

import linker_genie.app as service

TAILS = {
    "en": " Please check compatibility and identify any missing components. "
    "Ask one question at a time about the existing model, quantity, installation postcode or installation date.",
    "de": " Bitte prüfen Sie die Kompatibilität und nennen Sie fehlende Komponenten. "
    "Fragen Sie jeweils einzeln nach dem vorhandenen Modell, der Stückzahl, der Postleitzahl des Installationsorts oder dem Montagetermin.",
}


@pytest.fixture(autouse=True)
def product_page(wp: WP) -> None:
    wp.context["page_context"] = {"type": "product", "product_id": 1}
    for product, row in zip(wp.manifest["products"], wp.rows, strict=True):
        product["brand"] = row["brand"]
        product["model"] = row["model"]


@pytest.mark.parametrize(
    "lang,stage,prompt",
    [
        (
            "en",
            "I am planning a new system with",
            "How many units do you need for the new system?",
        ),
        (
            "en",
            "I am extending an existing system with",
            "Which model is already installed?",
        ),
        (
            "en",
            "I am replacing a unit in an existing system with",
            "Which model would you like to replace?",
        ),
        (
            "de",
            "Ich plane ein neues System mit",
            "Wie viele Geräte benötigen Sie für das neue System?",
        ),
        (
            "de",
            "Ich erweitere ein bestehendes System um",
            "Welches Modell ist bereits installiert?",
        ),
        (
            "de",
            "Ich ersetze ein Gerät in einem bestehenden System durch",
            "Welches Modell möchten Sie ersetzen?",
        ),
    ],
)
def test_project_choice_preserves_the_card_and_asks_for_one_detail(
    wp: WP, lang: str, stage: str, prompt: str
) -> None:
    question = f"{stage} SAJ MODEL-1.{TAILS[lang]}"
    result = TestClient(service.app).post(
        URL, json=ask(question), headers=headers(locale=lang)
    )
    frames = events(result)
    assert frames[-1]["type"] == "finish"
    text = "".join(f["delta"] for f in frames if f["type"] == "text-delta")
    assert text.count("?") == 1 and prompt in text and "MODEL-1" in text
    output = next(f["output"] for f in frames if f["type"] == "tool-output-available")
    assert [p["product_id"] for p in output["items"]] == [1]
    assert not output["items"][0]["price_visible"]
    assert len(wp.commits) == 1
    assert prompt in "".join(p.get("text", "") for p in wp.history[-1]["parts"])


@pytest.mark.parametrize(
    "question",
    [
        "SAJ MODEL-1",
        "I am planning a new system with SAJ MODEL-1. I need 3 units.",
        "I am planning a new system with SAJ MODEL-2." + TAILS["en"],
        "I am planning a new system with SAJ MODEL-1000." + TAILS["en"],
    ],
)
def test_product_lookup_and_other_models_do_not_start_a_project(
    wp: WP, question: str
) -> None:
    result = TestClient(service.app).post(
        URL, json=ask(question), headers=headers(locale="en")
    )
    frames = events(result)
    assert frames[-1]["type"] == "finish"
    text = "".join(f["delta"] for f in frames if f["type"] == "text-delta")
    assert "How many units" not in text
    if "MODEL-1000" in question:
        assert "nameplate" in text
        assert not any(f["type"] == "tool-output-available" for f in frames)


@pytest.mark.parametrize(
    "lang,stage,reply,expected",
    [
        ("de", "Ich plane ein neues System mit", "3 Stück", 3),
        ("en", "I am planning a new system with", "3 units", 3),
        ("en", "I am planning a new system with", "12", 12),
        ("de", "Ich plane ein neues System mit", "1 Gerät", 1),
    ],
)
def test_answering_the_guided_count_sets_the_visible_and_saved_card(
    wp: WP, lang: str, stage: str, reply: str, expected: int
) -> None:
    client = TestClient(service.app)
    first = f"{stage} SAJ MODEL-1.{TAILS[lang]}"
    events(client.post(URL, json=ask(first), headers=headers(locale=lang)))
    frames = events(
        client.post(URL, json=ask(reply, "count"), headers=headers(locale=lang))
    )
    text = "".join(f["delta"] for f in frames if f["type"] == "text-delta")
    assert "MODEL-1" in text and str(expected) in text
    assert ("postcode" if lang == "en" else "Postleitzahl") in text
    assert ("+ Solution draft" if lang == "en" else "+ Lösungsentwurf") in text
    result = next(f["output"] for f in frames if f["type"] == "tool-output-available")
    assert result["items"][0]["draft_action_payload"] == {
        "product_id": 1,
        "quantity": expected,
    }
    saved = [
        part["output"]["items"][0]["draft_action_payload"]["quantity"]
        for message in wp.history
        for part in message["parts"]
        if part["type"] == "tool-search_ci_products"
    ]
    assert saved == [1, expected]


@pytest.mark.parametrize(
    "reply", ["0", "10000", "3.5 units", "3 kW", "3 units and a battery", "10115"]
)
def test_only_an_unambiguous_whole_count_changes_the_offer(reply: str) -> None:
    from types import SimpleNamespace
    from typing import cast

    from linker_genie.chat_project import requested_units
    from linker_genie.chat_tools import Desk

    desk = SimpleNamespace(
        page=SimpleNamespace(product_id=1),
        question=reply,
        fresh=[],
        correction=None,
        history=[
            {
                "role": "assistant",
                "parts": [
                    {
                        "type": "text",
                        "text": "How many units do you need for the new system?",
                    }
                ],
            }
        ],
    )
    assert requested_units(cast(Desk, desk)) is None
