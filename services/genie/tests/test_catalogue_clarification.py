"""Resolve only the catalogue evidence the customer actually supplied."""

from __future__ import annotations

import pytest
from test_campaign_330_rows import _reading, _subject

from linker_genie.cycle import run
from linker_genie.facts import TurnFacts, collect
from linker_genie.lexicon import Vocabulary
from linker_genie.rendering.prepared import prepared_answer
from linker_genie.routing.contract import Route
from linker_genie.routing.turn import plan
from linker_genie.schema import CardsBlock, TextBlock, TurnMessage, TurnRequest


def product_lookup(
    vocabulary: Vocabulary, message: str, *, online: bool = True
) -> Route:
    return plan(
        message,
        vocabulary.match(message),
        _reading("find_products") if online else None,
        _subject(vocabulary),
        "en",
    )


@pytest.mark.parametrize("online", [True, False])
def test_ambiguous_spelling_asks_before_searching(
    vocabulary: Vocabulary, online: bool
) -> None:
    answer = product_lookup(
        vocabulary, "Do you carry the GoodWe series EXA?", online=online
    )
    assert answer.name == "clarify"
    assert (
        "GoodWe" in answer.answer
        and "ESA" in answer.answer
        and answer.answer.endswith("?")
    )
    assert not answer.calls and not answer.show_products


@pytest.mark.parametrize(
    "message",
    [
        "Does GoodWe carry ESA?",
        "Do you carry EZA?",
        "Does the GoodWe system meet EZA certification?",
        "Do you have a GoodWe GW5K-ETA-G20 in series EXA?",
        "Does SAJ have the EZA series?",
    ],
)
def test_a_code_standard_or_unrelated_brand_is_not_a_series_correction(
    vocabulary: Vocabulary, message: str
) -> None:
    assert product_lookup(vocabulary, message).name != "clarify"


@pytest.mark.parametrize("online", [True, False])
@pytest.mark.parametrize(
    ("message", "power"),
    [
        ("Ich brauche einen 7,5-kWh-Wechselrichter.", 7.5),
        ("I need an 8 kWh inverter", 8.0),
    ],
)
def test_a_unit_attached_to_an_inverter_asks_for_confirmation_and_filters_power(
    vocabulary: Vocabulary, message: str, power: float, online: bool
) -> None:
    route = product_lookup(vocabulary, message, online=online)
    assert route.name == "products" and len(route.calls) == 1
    args = route.calls[0].arguments
    assert args.get("device_class") == "inverters"
    assert args.get("ac_power_min") == args.get("ac_power_max") == power
    assert "kWh" in route.answer and "kW" in route.answer and route.answer.endswith("?")


@pytest.mark.parametrize(
    "message",
    [
        "I need a 10 kWh battery and an inverter",
        "A 10 kWh inverter and storage system",
        "We consume 12000 kWh per year and need an inverter",
        "Does the GW5K-ETA-G20 support a 10 kWh inverter battery?",
        "Ich brauche 10 kWh Speicher und einen 5-kW-Wechselrichter.",
    ],
)
def test_storage_or_annual_consumption_is_never_converted_to_ac_power(
    vocabulary: Vocabulary, message: str
) -> None:
    route = product_lookup(vocabulary, message)
    assert not any(
        {"ac_power_min", "ac_power_max"}.intersection(call.arguments)
        for call in route.calls
    )


@pytest.mark.parametrize("code", ["DLK-SAJ-CHS2-75K-T8-X", "NEX-CHS2-83K-T9-X"])
@pytest.mark.parametrize("online", [True, False])
def test_a_customer_prefixed_code_is_not_confirmed_as_a_real_model(
    vocabulary: Vocabulary,
    code: str,
    online: bool,
) -> None:
    message = f"Can you offer 12 pieces of {code}?"
    route = product_lookup(vocabulary, message, online=online)
    assert route.name == "products" and len(route.calls) == 1
    assert route.calls[0].arguments.get("text") == "CHS2"
    assert not route.named_models
    reply = prepared_answer(
        TurnFacts(qualified_ids={1959, 1961}, product_ids={1959, 1960, 1961}),
        route,
        "en",
    )
    assert reply is not None
    assert isinstance(reply.blocks[0], TextBlock) and "exact" in reply.blocks[0].text
    assert isinstance(reply.blocks[1], CardsBlock) and reply.blocks[1].product_ids == [
        1959,
        1961,
    ]
    assert prepared_answer(TurnFacts(product_ids={1959}), route, "en") is None


@pytest.mark.parametrize(
    "message",
    [
        "Order DLK-2026-001",
        "ORDER-2026-G20 status?",
        "Order ORDER-CHS2-2026-001 status?",
        "Can you look up INV-CHS2-2026-001?",
        "Can you offer 12 pieces of GoodWe NEX-CHS2-75K-T8-X?",
        "Can you offer GoodWe CHS2-75K-T8-X?",
        "Do you have the DLK-SAJ-CHS2-30K-T4-X?",
    ],
)
def test_a_conflicting_brand_order_number_or_exact_code_never_prompts_a_replacement(
    vocabulary: Vocabulary, message: str
) -> None:
    answer = product_lookup(vocabulary, message)
    assert not any(c.arguments.get("text") == "CHS2" for c in answer.calls)


@pytest.mark.parametrize(
    "message,pid,word",
    [
        ("Können Sie 20 Stück DLK-SAJ-CHS2-75K-T8-X anbieten?", 1959, "CHS2"),
        ("Ich brauche einen 10-kWh-Wechselrichter.", 6528, "kWh"),
    ],
)
def test_prepared_correction_survives_grounding_and_card_hydration(
    vocabulary: Vocabulary, message: str, pid: int, word: str
) -> None:
    route = plan(
        message,
        vocabulary.match(message),
        _reading("find_products"),
        _subject(vocabulary),
        "de",
    )
    facts = collect("linker/search-products", {"qualified": [{"product_id": pid}]})
    candidate = prepared_answer(facts, route, "de")
    assert candidate is not None
    request = TurnRequest(
        conversation_id="sample",
        messages=[TurnMessage(role="user", content=message)],
        locale="de",
    )
    result = run(
        request, lambda _request, _retry: (candidate, TurnFacts()), route, facts
    )
    assert result.grounded and not result.fallback, result.failures
    assert result.attempts == 1
    text, cards = result.output.blocks[:2]
    assert isinstance(text, TextBlock) and word in text.text
    assert isinstance(cards, CardsBlock) and cards.product_ids == [pid]
