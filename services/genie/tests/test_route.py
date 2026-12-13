"""The routing table: Jev's intent and the product words decide the tools."""

import pytest

from linker_genie.fixed_answers import ROOF
from linker_genie.jev import Reading
from linker_genie.lexicon import Match, normalize
from linker_genie.prefill import sizing_input
from linker_genie.routing.contract import CONFIDENT, SEARCH_LIMIT, Call, Subject
from linker_genie.routing.sizing import (
    _ROOF_COMPONENTS,
    _ROOF_STEP_NAMES,
    _ROOF_STEP_SKIPS,
)
from linker_genie.routing.turn import plan

NONE = Subject((), {}, {})
H2 = Subject((4107,), {4107: "inverters", 1832: "home-storage"}, {4107: "H2-10K-T3"})


def _reading(intent: str, confidence: float = 0.95, person: float = 0.05) -> Reading:
    return Reading(intent, confidence, 0.1, person, 0.2, 2.6, 0.0)  # type: ignore[arg-type]


def _model(value: str, *ids: int) -> Match:
    return Match("model", value, value, frozenset(ids), value)


@pytest.mark.parametrize("confidence", [0.52, 0.95])
@pytest.mark.parametrize(
    ("message", "lang", "show"),
    [
        ("Show me the SAJ B2-10.0-HV1 product and its datasheet.", "en", True),
        ("Zeigen Sie mir das Produkt SAJ B2-10.0-HV1 und sein Datenblatt.", "de", True),
        ("Show me the datasheet and the SAJ B2-10.0-HV1 product.", "en", True),
        ("Show me only the B2-10.0-HV1 product and its datasheet.", "en", True),
        ("Zeigen Sie mir die Produkte B2-10.0-HV1 und ihre Datenblätter.", "de", True),
        ("Zeigen Sie mir das Datenblatt und das Produkt SAJ B2-10.0-HV1.", "de", True),
        ("Show me the datasheet for this product B2-10.0-HV1.", "en", False),
        ("Show me the B2-10.0-HV1 product datasheet and manual.", "en", False),
        ("Bitte nur das Datenblatt für das Produkt B2-10.0-HV1.", "de", False),
        ("Do not show the B2-10.0-HV1 product, only its datasheet.", "en", False),
        (
            "Zeigen Sie mir nicht das Produkt B2-10.0-HV1 und sein Datenblatt.",
            "de",
            False,
        ),
        (
            'Explain "show me the product and its datasheet" for B2-10.0-HV1.',
            "en",
            False,
        ),
        (
            "Erklären Sie »Zeigen Sie mir das Produkt und sein Datenblatt« für B2-10.0-HV1.",
            "de",
            False,
        ),
        (
            "Explain 'show me the product and its datasheet' for B2-10.0-HV1.",
            "en",
            False,
        ),
        ("How do I set the export limit on B2-10.0-HV1?", "en", False),
        ("Show me datasheets for B2-10.0-HV1 and B2-15.0-HV1 products.", "en", False),
        (
            "Zeigen Sie mir Datenblätter für B2-10.0-HV1 und B2-15.0-HV1 Produkte.",
            "de",
            False,
        ),
    ],
)
def test_documents_keep_an_explicit_product_request(
    confidence: float, message: str, lang: str, show: bool
) -> None:
    subject = Subject((2067,), {2067: "home-storage"}, {2067: "B2-10.0-HV1"})
    route = plan(
        message,
        [_model("B2-10.0-HV1", 2067)],
        _reading("documents_specs", confidence),
        subject,
        lang,
    )
    assert route.name == "documents"
    assert route.show_products is show


def test_sizing_opens_the_configurator_with_the_stated_figures() -> None:
    message = "What size battery for 8 kWp PV and 6000 kWh per year?"
    route = plan(message, [], _reading("sizing", 1.0), NONE, "en")
    assert route.name == "sizing"
    (call,) = route.calls
    assert call.ability == "linker/size-hint"
    assert call.arguments == {"pv_kwp": 8.0, "annual_load_kwh": 6000.0}
    assert route.action == "open_configurator"
    assert route.no_cards and route.no_handoff


@pytest.mark.parametrize(
    ("message", "expected"),
    [
        ("Wie groß sollte der Speicher bei 10 kWp sein?", {"pv_kwp": 10.0}),
        (
            "12,5 kWp, 4.500 kWh pro Jahr, dreiphasig mit Notstrom",
            {"pv_kwp": 12.5, "annual_load_kwh": 4500.0, "phase": 3, "backup": "needed"},
        ),
        ("single-phase, 5 kWp", {"pv_kwp": 5.0, "phase": 1}),
        ("help me design a system for a farm", {}),
    ],
)
def test_sizing_figures_are_read_in_code(
    message: str, expected: dict[str, object]
) -> None:
    # Round-2 regressions (negation, questions, postcode, cross-turn) are
    # registered for #339 in test_prefill.py.
    assert sizing_input(message) == expected


@pytest.mark.parametrize(
    ("message", "lang", "marker"),
    [
        ("What does the Roof detail step do?", "en", "roofdetail"),
        ("What happens if I skip the roof?", "en", "skiptheroof"),
        ("Is the roof step optional?", "en", "roofstep"),
        ("What happens without a roof plane?", "en", "withoutaroof"),
        ("What if I don't draw the roof?", "en", "dontdrawtheroof"),
        ("Was macht der Schritt Dachdetails?", "de", "dachdetail"),
        ("Was passiert, wenn ich das Dach weglasse?", "de", "dachweglass"),
        ("Kann ich den Dachschritt überspringen?", "de", "dachschritt"),
        ("Was passiert ohne Dach?", "de", "ohnedach"),
        ("Was passiert, wenn ich keine Dachfläche angebe?", "de", "keinedach"),
        ("Was passiert, wenn ich kein Dach angebe?", "de", "keindach"),
        ("Muss ich das Dach einzeichnen?", "de", "dacheinzeich"),
        ("Was passiert, wenn die Dachfläche fehlt?", "de", "dachflächefehlt"),
    ],
)
def test_a_roof_step_question_is_the_signed_sentence_and_the_configurator(
    message: str, lang: str, marker: str
) -> None:
    """#497: a fixed sentence and size-hint's URL; no cards and no handoff."""
    route = plan(message, [], _reading("sizing", 1.0), NONE, lang)
    assert route.name == "roof"
    assert route.calls == (Call("linker/size-hint", {}),)
    assert route.action == "open_configurator"
    assert route.no_cards and route.no_handoff
    assert route.answer == ROOF[lang]
    assert f"roof step: {marker}" in route.reasons


@pytest.mark.parametrize(
    ("message", "lang", "intent", "expected", "named"),
    [
        (
            "What size battery for 8 kWp PV and 6000 kWh per year?",
            "en",
            "sizing",
            "sizing",
            False,
        ),
        (
            "I need a hybrid inverter for a three-phase house, 12 kWp on the roof, backup is a must",
            "en",
            "sizing",
            "sizing",
            False,
        ),
        ("Which inverter fits a south roof?", "en", "sizing", "sizing", False),
        (
            "Do you have the GW50K-ETA-G20 in stock?",
            "en",
            "documents_specs",
            "documents",
            True,
        ),
        ("Wie viel kWp passen auf mein Dach?", "de", "sizing", "sizing", False),
        (
            "Wie viel kWp kann ich auf meiner Dachfläche aufnehmen?",
            "de",
            "sizing",
            "sizing",
            False,
        ),
        (
            "Wie viele Module kann ich auf dem Dach aufnehmen?",
            "de",
            "sizing",
            "sizing",
            False,
        ),
        (
            "Wie viele Module kann meine Dachfläche aufnehmen?",
            "de",
            "sizing",
            "sizing",
            False,
        ),
        (
            "Wie viele Module kann ich auf meiner Dachfläche aufnehmen?",
            "de",
            "sizing",
            "sizing",
            False,
        ),
        (
            "Wie viele Module kann die Dachfläche aufnehmen?",
            "de",
            "sizing",
            "sizing",
            False,
        ),
        (
            "Wie viele Module kann ich auf der Dachfläche aufnehmen?",
            "de",
            "sizing",
            "sizing",
            False,
        ),
        (
            "Ich möchte 12kWp, was passiert, wenn ich das Dach weglasse?",
            "de",
            "sizing",
            "sizing",
            False,
        ),
        (
            "Ich möchte 12 kWp, aber ohne Dachdurchdringung planen.",
            "de",
            "sizing",
            "sizing",
            False,
        ),
        (
            "Bieten Sie Anlagen ohne Dachmontage an?",
            "de",
            "company_logistics_service",
            "service",
            False,
        ),
        (
            "Gibt es den SAJ H2-10K-T3 auch ohne Dachmontage?",
            "de",
            "find_products",
            "products",
            True,
        ),
        ("Was passiert bei keiner Dachneigung?", "de", "sizing", "sizing", False),
    ],
)
def test_a_roof_measurement_product_or_company_question_keeps_its_route(
    message: str, lang: str, intent: str, expected: str, named: bool
) -> None:
    """A stated figure, a product word or a company reading wins over the roof sentence."""
    matches = [_model("GW50K-ETA-G20")] if named else []
    route = plan(message, matches, _reading(intent, 1.0), NONE, lang)
    assert route.name != "roof", message
    assert route.name == expected, message


def test_every_roof_marker_is_its_sources_normalized_form() -> None:
    """The marker table is generated from phrases, not free-hand substrings."""
    groups = (_ROOF_STEP_NAMES, _ROOF_STEP_SKIPS, _ROOF_COMPONENTS)
    for group in groups:
        for marker, source in group:
            assert normalize(source) == marker, source


@pytest.mark.parametrize(
    ("message", "lang"),
    [
        ("Do you offer roof planning?", "en"),
        ("Bieten Sie Dachplanung an?", "de"),
    ],
)
def test_a_company_roof_planning_offer_is_still_a_company_question(
    message: str, lang: str
) -> None:
    """#497 explains the step; a company offer is the team's sentence (2026-10-05)."""
    route = plan(message, [], _reading("company_logistics_service"), NONE, lang)
    assert route.name == "service"


def test_the_roof_step_answer_repeats_the_engine_orientation_sentence() -> None:
    """#497, #479 C57: the same numbers and wording as limit.default_orientation.

    services/engine/src/linker_engine/texts.py holds the signed sentence; the
    engine's report prints it when a request has no roof plane. This is the
    cross-service pin, the way size-hint-urls.json pins the configurator URL.
    """
    assert (
        "Without a roof plane, the yield assumes 35° tilt facing south "
        "(HTW Berlin calculator default)." in ROOF["en"]
    )
    assert (
        "Ohne Dachfläche nimmt der Ertrag 35° Neigung nach Süden an "
        "(Vorgabe des HTW-Rechners)." in ROOF["de"]
    )


def test_a_document_question_searches_the_documents_of_its_product() -> None:
    message = "Wie wird der SAJ CB2-100.3-HV5 installiert? Welcher Mindestabstand?"
    subject = Subject((2101,), {2101: "battery-systems"}, {2101: "CB2-100.3-HV5"})
    route = plan(
        message,
        [_model("CB2-100.3-HV5", 2101)],
        _reading("documents_specs", 0.93),
        subject,
        "de",
    )
    assert route.name == "documents"
    assert [c.ability for c in route.calls] == [
        "linker/search-knowledge",
        "linker/get-product",
    ]
    assert route.calls[0].arguments == {
        "query": message,
        "lang": "de",
        "product_ids": [2101],
    }
    assert route.no_handoff


@pytest.mark.parametrize("intent", ["documents_specs", "pairing_compatibility"])
@pytest.mark.parametrize(
    ("lang", "question"),
    [
        (
            "de",
            "Welche Mindestabstände gelten bei der Installation des SAJ CB2-100.3-HV5 und mit welchen Wechselrichtern ist er kompatibel?",
        ),
        (
            "en",
            "What installation clearances does the CB2-100.3-HV5 require, and which inverter works with it?",
        ),
    ],
)
def test_installation_and_pairing_fetch_both_sources(
    lang: str, question: str, intent: str
) -> None:
    model = "CB2-100.3-HV5"
    subject = Subject((4106,), {4106: "battery-systems"}, {4106: model})
    route = plan(question, [_model(model, 4106)], _reading(intent), subject, lang)
    assert route.name == "documents"
    assert "documented series" in route.hint
    assert "specific model" in route.hint
    assert any(
        c.ability == "linker/search-knowledge" and c.arguments["product_ids"] == [4106]
        for c in route.calls
    )
    assert any(
        c.arguments.get("with_pairings") and c.arguments.get("text") == model
        for c in route.calls
    )


def test_a_family_document_question_brings_the_family_facts() -> None:
    message = "Is the EcoFlow OCEAN 2 single-phase or three-phase?"
    matches = [
        Match("series", "a", "ecoflow-ocean2-hd-p3-s2", frozenset(), "OCEAN 2"),
        Match("series", "b", "ecoflow-ocean-2-battery", frozenset(), "OCEAN 2"),
        Match("brand", "EcoFlow", "ecoflow", frozenset(), "EcoFlow"),
    ]
    route = plan(message, matches, _reading("documents_specs"), NONE, "en")
    assert [c.ability for c in route.calls] == [
        "linker/search-knowledge",
        "linker/search-products",
    ]
    assert route.calls[1].arguments == {
        "text": "OCEAN 2",
        "brand": "ecoflow",
        "lang": "en",
        "limit": 6,
    }


def test_pairing_of_one_inverter_reads_its_documented_batteries() -> None:
    route = plan(
        "Which battery works with the SAJ H2-10K-T3?",
        [_model("H2-10K-T3", 4107)],
        _reading("pairing_compatibility"),
        H2,
        "en",
    )
    assert route.name == "pairing"
    (call,) = route.calls
    assert call.ability == "linker/search-products"
    assert call.arguments["with_pairings"] is True
    assert call.arguments["text"] == "H2-10K-T3"


@pytest.mark.parametrize(
    ("lang", "question"),
    [
        (
            "en",
            "Can you help plan my whole solar project? Which battery fits the H2-10K-T3 and what installation clearance does it need?",
        ),
        (
            "de",
            "Können Sie mein gesamtes PV-Projekt planen? Welcher Speicher passt zum H2-10K-T3 und welchen Montageabstand benötigt er?",
        ),
    ],
)
def test_mixed_project_question_reads_the_named_model_pairing_and_manual(
    lang: str, question: str
) -> None:
    route = plan(
        question,
        [_model("H2-10K-T3", 4107)],
        _reading("pairing_compatibility"),
        H2,
        lang,
    )
    assert route.name == "documents"
    assert any(call.ability == "linker/search-knowledge" for call in route.calls)
    assert any(call.arguments.get("with_pairings") for call in route.calls)
    assert not route.answer


@pytest.mark.parametrize(
    ("lang", "question"),
    [
        (
            "en",
            "Can I request a quote without an account, and what input voltage is supported?",
        ),
        (
            "de",
            "Kann ich ohne Kundenkonto ein Angebot anfragen und welche Eingangsspannung wird unterstützt?",
        ),
    ],
)
def test_guest_inquiry_clause_leaves_a_specification_question_intact(
    lang: str, question: str
) -> None:
    route = plan(question, [], _reading("documents_specs"), NONE, lang)
    assert route.name == "documents"
    assert not route.answer


@pytest.mark.parametrize(
    ("lang", "question"),
    [
        (
            "en",
            "Can you help plan my whole solar project, and what is the usable capacity of this battery?",
        ),
        (
            "de",
            "Können Sie mein gesamtes PV-Projekt planen und wie hoch ist die nutzbare Kapazität dieses Speichers?",
        ),
    ],
)
@pytest.mark.parametrize("intent", ["sizing", None])
def test_product_page_followup_reads_the_battery_named_by_the_page(
    lang: str, question: str, intent: str | None
) -> None:
    battery = Subject((1832,), {1832: "home-storage"}, {1832: "B2-10.0-HV1"})
    reading = _reading(intent) if intent else None
    route = plan(question, [], reading, battery, lang)
    assert route.name == "documents"
    assert Call("linker/get-product", {"product_id": 1832, "lang": lang}) in route.calls
    assert any(call.ability == "linker/search-knowledge" for call in route.calls)


def test_esa_pairing_sentence_does_not_replace_an_extra_specification() -> None:
    route = plan(
        "Which battery fits the GoodWe ESA 10 kW, and what AC current is allowed?",
        [],
        _reading("pairing_compatibility"),
        NONE,
        "en",
    )
    assert not route.answer


def test_pairing_of_two_products_checks_the_pair() -> None:
    subject = Subject((4107, 1832), H2.device_class, H2.labels)
    route = plan("does it fit?", [], _reading("pairing_compatibility"), subject, "en")
    assert route.calls[0].ability == "linker/check-compatibility"
    assert route.calls[0].arguments == {"product_ids": [4107, 1832]}


def test_compare_of_two_models_compares_them() -> None:
    subject = Subject((4107, 3555), {}, {})
    route = plan("compare", [], _reading("compare"), subject, "de")
    assert route.calls[0].ability == "linker/compare-products"
    assert route.calls[0].arguments == {"product_ids": [4107, 3555], "lang": "de"}


def test_inquiry_status_is_fetched_by_code() -> None:
    route = plan("where is my proforma?", [], _reading("inquiry_status"), NONE, "en")
    assert [c.ability for c in route.calls] == ["linker/inquiry-status"]


@pytest.mark.parametrize(
    "message", ["can I talk to someone?", "kann mich jemand anrufen"]
)
def test_a_person_is_the_person_route_with_no_call(message: str) -> None:
    # The turn is the service's sentence and the contact card (#243): no ability,
    # no model.
    route = plan(message, [], _reading("talk_to_person"), NONE, "en")
    assert route.name == "person"
    assert route.calls == ()


def test_frustration_on_an_unsure_intent_is_answered_as_routed() -> None:
    # The contact offer goes beside the answer (contact.decide), the answer stays.
    route = plan("das hilft nicht", [], _reading("other", 0.5, person=0.9), NONE, "de")
    assert route.name == "model"


def test_company_questions_hand_off_to_the_team() -> None:
    route = plan(
        "Liefern Sie nach Österreich?",
        [],
        _reading("company_logistics_service"),
        NONE,
        "de",
    )
    assert route.name == "service"
    assert route.calls[0].arguments == {"summary": "Liefern Sie nach Österreich?"}


def test_an_unsure_reading_lets_the_model_decide() -> None:
    reading = _reading("inquiry_status", CONFIDENT - 0.22)
    route = plan("what happens after I send the inquiry?", [], reading, NONE, "en")
    assert route.name == "model"
    assert route.calls == ()
    assert "jev unsure: inquiry_status 0.58" in route.reasons


def test_without_jev_the_model_decides_and_the_reason_is_recorded() -> None:
    route = plan("Danke schön", [], None, NONE, "de")
    assert (route.name, route.calls, route.reasons) == (
        "model",
        (),
        ("jev unavailable",),
    )


def test_small_talk_without_product_words_runs_no_tool() -> None:
    route = plan("hi", [], _reading("small_talk"), NONE, "en")
    assert (route.name, route.calls) == ("model", ())


def test_a_how_to_question_with_product_words_searches_the_documents_in_code() -> None:
    # Trial question 9: Jev reads documents_specs at 0.67, below CONFIDENT.
    h2 = Subject((), {}, {}, {}, {"saj-h2": {3557, 3556, 4107, 4108, 3558}})
    matches = [Match("series", "saj-h2", "saj-h2", frozenset(), "SAJ H2")]
    message = "How do I set the export limit on an SAJ H2 inverter?"
    route = plan(message, matches, _reading("documents_specs", 0.67), h2, "en")
    assert route.name == "documents"
    assert [c.ability for c in route.calls] == [
        "linker/search-products",
        "linker/search-knowledge",
    ]
    assert route.calls[0].arguments["series"] == "saj-h2"
    assert route.calls[1].arguments == {
        "query": message,
        "lang": "en",
        "product_ids": [3556, 3557, 3558, 4107],
    }
    assert route.no_handoff and not route.show_products


def test_a_document_reading_uses_the_matched_models_for_the_documents() -> None:
    matches = [_model("H2-10K-T3", 4107)]
    route = plan(
        "export limit H2-10K-T3?", matches, _reading("documents_specs", 0.5), H2, "en"
    )
    assert route.calls[-1].arguments["product_ids"] == [4107]


def test_product_words_in_an_unplaced_question_search_without_forcing_cards() -> None:
    matches = [Match("series", "saj-h2", "saj-h2", frozenset(), "SAJ H2")]
    reading = _reading("compare", 0.6)
    route = plan("SAJ H2 or something else?", matches, reading, NONE, "en")
    assert route.name == "products"
    assert [c.ability for c in route.calls] == ["linker/search-products"]
    assert not route.show_products
    assert "Jev leans to compare (0.60)" in route.hint


INVERTERS = Match("category", "inverters", "inverters", frozenset(), "inverter")
EN_30 = "What is your smallest inverter with at least 30 kW?"
DE_30 = "Was ist Ihr kleinster Wechselrichter mit mindestens 30 kW?"
SMALLEST_30 = {
    "device_class": "inverters",
    "ac_power_min": 30.0,
    "extreme": "smallest",
    "limit": 1,
}
CHEAPEST_10 = {
    "device_classes": ["home-storage", "battery-systems"],
    "kwh_min": 10.0,
    "extreme": "cheapest",
    "limit": 6,
}


def _search_args(
    message: str,
    lang: str,
    reading: Reading | None,
    matches: list[Match] | None = None,
) -> dict[str, object]:
    route = plan(
        message,
        [INVERTERS] if matches is None else matches,
        reading,
        NONE,
        lang,
    )
    assert route.name == "products"
    assert route.show_products and route.no_handoff
    (call,) = route.calls
    assert call.ability == "linker/search-products"
    assert f"extreme: {call.arguments['extreme']}" in route.reasons
    return call.arguments


@pytest.mark.parametrize(
    "reading",
    [_reading("find_products"), _reading("find_products", 0.5), None],
)
def test_smallest_inverter_at_least_30_kw_aggregates(reading: Reading | None) -> None:
    # J5-EN: relevance order named GW75K. The route filters ac_power_kw >= 30
    # and asks for the minimum, including when Jev is sure, unsure, or down.
    assert _search_args(EN_30, "en", reading) == {**SMALLEST_30, "lang": "en"}


def test_the_german_smallest_inverter_uses_the_same_aggregate() -> None:
    english = _search_args(EN_30, "en", _reading("find_products"))
    german = _search_args(DE_30, "de", _reading("find_products"))
    assert german == {**english, "lang": "de"}


def test_a_matched_model_does_not_narrow_the_extreme() -> None:
    matches = [_model("GW75K-ET-G10", 6506), INVERTERS]
    args = _search_args(EN_30, "en", _reading("find_products"), matches)
    assert "text" not in args
    assert args["device_class"] == "inverters"
    assert args["ac_power_min"] == 30.0


def test_one_written_model_does_not_replace_the_extreme() -> None:
    # The code is in the question and still is not a text filter. Two codes
    # would be searched on their own; one is not.
    message = "What is your smallest inverter with at least 30 kW, the GW75K-ET-G10?"
    matches = [_model("GW75K-ET-G10", 6506), INVERTERS]
    args = _search_args(message, "en", _reading("find_products"), matches)
    assert "text" not in args
    assert args["ac_power_min"] == 30.0
    assert args["extreme"] == "smallest"


def test_an_extreme_over_a_brand_or_series_is_not_a_model_conflict() -> None:
    brand = Match("brand", "GoodWe", "goodwe", frozenset(), "GoodWe")
    smallest = plan(
        "What is your smallest GoodWe inverter?",
        [brand, INVERTERS],
        _reading("find_products"),
        NONE,
        "en",
    )
    assert smallest.named_models == ()
    assert "brand and model disagree" not in smallest.reasons
    (call,) = smallest.calls
    assert call.arguments["brand"] == "goodwe"
    assert call.arguments["extreme"] == "smallest"
    assert call.arguments["device_class"] == "inverters"
    assert "text" not in call.arguments

    series = Match("series", "SAJ H2", "saj-h2", frozenset({1}), "SAJ H2")
    saj = Match("brand", "SAJ", "saj", frozenset(), "SAJ")
    largest = plan(
        "What is your largest SAJ H2 inverter?",
        [series, saj, INVERTERS],
        _reading("find_products"),
        NONE,
        "en",
    )
    assert largest.named_models == ()
    assert "brand and model disagree" not in largest.reasons
    (call,) = largest.calls
    assert call.arguments["series"] == "saj-h2"
    assert call.arguments["brand"] == "saj"
    assert call.arguments["extreme"] == "largest"
    assert "text" not in call.arguments


@pytest.mark.parametrize(
    ("message", "lang"),
    [
        ("Which is the cheapest inverter, HS3-5K-T2 or HS3-12K-T2?", "en"),
        (
            "Welcher ist der günstigste Wechselrichter, HS3-5K-T2 oder HS3-12K-T2?",
            "de",
        ),
    ],
)
def test_cheapest_over_two_written_models_still_sends_the_aggregate(
    message: str, lang: str
) -> None:
    # #339 registration (#384). Two written models used to drop extreme=cheapest,
    # so the hidden-price result never appeared. EN and DE use the same calls.
    matches = [_model("HS3-5K-T2", 2198), _model("HS3-12K-T2", 1185), INVERTERS]
    route = plan(message, matches, _reading("find_products"), NONE, lang)
    assert route.name == "products"
    assert route.show_products and route.no_handoff
    aggregate, *rest = route.calls
    assert aggregate.ability == "linker/search-products"
    assert aggregate.arguments == {
        "lang": lang,
        "device_class": "inverters",
        "extreme": "cheapest",
        "limit": SEARCH_LIMIT,
    }
    assert [call.arguments.get("text") for call in rest] == ["HS3-5K-T2", "HS3-12K-T2"]
    assert all("extreme" not in call.arguments for call in rest)
    assert all("price" not in call.arguments for call in route.calls)
    assert [note.code for note in route.named_models] == ["HS3-5K-T2", "HS3-12K-T2"]
    assert "extreme: cheapest" in route.reasons
    assert "several models" in route.reasons
    assert "price_hidden" in route.hint
    assert "HS3-5K-T2" in route.hint and "HS3-12K-T2" in route.hint
    # Visible prices apply the aggregate. The hint may name both codes and
    # still must not ask for a card per code.
    assert "show each found product" not in route.hint
    assert "show only the winner card" in route.hint


def test_several_written_models_keep_their_searches_beside_an_extreme() -> None:
    message = (
        "Which is the smallest inverter, HS3-5K-T2 or HS3-12K-T2, with at least 5 kW?"
    )
    matches = [_model("HS3-5K-T2", 2198), _model("HS3-12K-T2", 1185), INVERTERS]
    route = plan(message, matches, _reading("find_products"), NONE, "en")
    assert [call.arguments.get("text") for call in route.calls] == [
        "HS3-5K-T2",
        "HS3-12K-T2",
    ]
    assert all("extreme" not in call.arguments for call in route.calls)
    assert [note.code for note in route.named_models] == ["HS3-5K-T2", "HS3-12K-T2"]
    assert "several models" in route.reasons


def test_smallest_inverter_at_least_20_kw_uses_that_floor() -> None:
    args = _search_args(
        "What is your smallest inverter with at least 20 kW?",
        "en",
        None,
        [],
    )
    assert args == {
        "lang": "en",
        "device_class": "inverters",
        "ac_power_min": 20.0,
        "extreme": "smallest",
        "limit": 1,
    }


def test_largest_inverter_aggregates_the_class() -> None:
    args = _search_args(
        "What is your largest inverter?", "en", _reading("find_products")
    )
    assert args == {
        "lang": "en",
        "device_class": "inverters",
        "extreme": "largest",
        "limit": 1,
    }


def test_cheapest_battery_at_least_10_kwh_is_the_same_shape_in_both_languages() -> None:
    english = "What is your cheapest battery with at least 10 kWh?"
    german = "Was ist Ihre günstigste Batterie mit mindestens 10 kWh?"
    assert _search_args(english, "en", _reading("find_products"), []) == {
        **CHEAPEST_10,
        "lang": "en",
    }
    assert _search_args(german, "de", None, []) == {**CHEAPEST_10, "lang": "de"}


def test_a_kwp_sizing_question_is_not_an_extreme() -> None:
    message = "Wie groß sollte der Speicher bei 10 kWp sein?"
    route = plan(message, [], _reading("sizing"), NONE, "de")
    assert route.name == "sizing"
    assert route.calls[0].ability == "linker/size-hint"
    assert "extreme" not in route.calls[0].arguments


def test_a_how_to_about_an_inverter_is_not_an_extreme() -> None:
    h2 = Subject((), {}, {}, {}, {"saj-h2": {3557, 3556, 4107, 4108, 3558}})
    matches = [Match("series", "saj-h2", "saj-h2", frozenset(), "SAJ H2")]
    message = "How do I set the export limit on an SAJ H2 inverter?"
    route = plan(message, matches, _reading("documents_specs", 0.67), h2, "en")
    assert route.name == "documents"
    assert all("extreme" not in call.arguments for call in route.calls)


def test_a_person_or_inquiry_question_is_not_an_extreme_search() -> None:
    person = plan(EN_30, [INVERTERS], _reading("talk_to_person"), NONE, "en")
    inquiry = plan(EN_30, [INVERTERS], _reading("inquiry_status"), NONE, "en")
    assert person.name == "person" and person.calls == ()
    assert inquiry.name == "inquiry"
    assert inquiry.calls[0].ability == "linker/inquiry-status"


@pytest.mark.parametrize(
    ("question", "lang", "application", "classes"),
    [
        (
            "Compare SAJ vs GoodWe for commercial storage",
            "en",
            "commercial",
            ["home-storage", "battery-systems", "all-in-one-systems"],
        ),
        ("SAJ vs GoodWe for a C&I site", "en", "commercial", []),
        (
            "Vergleichen Sie SAJ und GoodWe für einen Gewerbespeicher",
            "de",
            "commercial",
            ["home-storage", "battery-systems", "all-in-one-systems"],
        ),
        ("Compare SAJ and GoodWe for residential use", "en", "home", []),
        (
            "Compare SAJ and GoodWe commercial inverters",
            "en",
            "commercial",
            ["inverters", "all-in-one-systems"],
        ),
        ("SAJ oder GoodWe für ein Wohngebäude?", "de", "home", []),
    ],
)
def test_prefetches_each_compared_brand_for_the_requested_application(
    question: str, lang: str, application: str, classes: list[str]
) -> None:
    matches = [
        Match("brand", brand, brand.lower(), frozenset(), brand)
        for brand in ("SAJ", "GoodWe")
    ]
    route = plan(question, matches, _reading("compare"), NONE, lang)
    assert [call.arguments for call in route.calls] == [
        {
            "brand": brand,
            "application": application,
            **({"device_classes": classes} if classes else {}),
            "lang": lang,
            "limit": SEARCH_LIMIT,
        }
        for brand in ("saj", "goodwe")
    ]


@pytest.mark.parametrize(
    "message",
    [
        "Compare SAJ and GoodWe storage efficiency for a commercial site",
        "Compare warranty conditions for GoodWe and SAJ batteries",
        "Vergleichen Sie SAJ und GoodWe für 15 kWh",
    ],
)
def test_specialist_comparisons_still_get_a_model_answer(message: str) -> None:
    matches = [
        Match("brand", brand, brand.lower(), frozenset(), brand)
        for brand in ("SAJ", "GoodWe")
    ]
    assert not plan(message, matches, _reading("compare"), NONE, "en").catalog_only


@pytest.mark.parametrize(
    "message,lang",
    [
        ("Compare GoodWe and SAJ storage options for a commercial site.", "en"),
        ("Vergleichen Sie Speicher von GoodWe und SAJ für ein Gewerbeprojekt.", "de"),
    ],
)
def test_plain_brand_comparison_requests_only_the_native_table(
    message: str, lang: str
) -> None:
    matches = [
        Match("brand", brand, brand.lower(), frozenset(), brand)
        for brand in ("GoodWe", "SAJ")
    ]
    assert plan(message, matches, _reading("compare"), NONE, lang).catalog_only


def test_published_hyphenated_model_is_a_simple_battery_pairing() -> None:
    matches = [
        Match("brand", "SAJ", "saj", frozenset(), "SAJ"),
        Match("model", "H2-10K-T3", "H2-10K-T3", frozenset({1}), "H2 10K T3"),
    ]
    subject = Subject((1,), {1: "inverters"}, {1: "H2-10K-T3"}, brand_of={1: {"saj"}})
    assert plan(
        "Which battery works with the SAJ H2-10K-T3?",
        matches,
        _reading("pairing_compatibility"),
        subject,
        "en",
    ).catalog_only


@pytest.mark.parametrize("known", [True, False])
def test_families_in_brand_comparisons_keep_their_native_brand(known: bool) -> None:
    matches = [
        Match("brand", val, val.lower(), frozenset(), val) for val in ("GoodWe", "SAJ")
    ]
    matches += [
        Match("series", slug, slug, frozenset(), "ESA")
        for slug in ("goodwe-esa-low", "goodwe-esa-high")
    ]
    subject = Subject(
        (),
        {},
        series_members={"goodwe-esa-low": {1}, "goodwe-esa-high": {2}},
        brand_of={1: {"goodwe"}, 2: {"goodwe"}} if known else {},
    )
    result = plan(
        "Compare GoodWe ESA vs SAJ for residential use",
        matches,
        _reading("compare"),
        subject,
        "en",
    )
    first, second = result.calls
    assert first.arguments.get("text") == ("ESA" if known else None)
    assert "text" not in second.arguments and "series" not in second.arguments
    assert result.catalog_only == known


@pytest.mark.parametrize(
    "question, plain",
    [
        ("How much does the AX-10X cost?", True),
        ("Was kostet das Modell AX-10X?", True),
        ("What does the AX-10X cost including shipping and installation?", False),
        ("Was kostet das Modell AX-10X mit Lieferung?", False),
    ],
)
def test_only_a_plain_product_price_request_is_answered_by_the_current_woo_card(
    question: str, plain: bool
) -> None:
    matches = [Match("model", "AX-10X", "AX-10X", frozenset({1}), "AX 10X")]
    subject = Subject((1,), {1: "inverters"}, {1: "AX-10X"})
    assert (
        plan(question, matches, _reading("find_products"), subject, "en").catalog_only
        == plain
    )


@pytest.mark.parametrize(
    "message,lang",
    [
        (
            "Compare SAJ and GoodWe three-phase commercial hybrid systems 30-80 kW.",
            "en",
        ),
        (
            "Vergleichen Sie dreiphasige gewerbliche Hybridsysteme von SAJ und GoodWe zwischen 30 und 80 kW.",
            "de",
        ),
    ],
)
def test_commercial_hybrid_range_filters_both_brands(message: str, lang: str) -> None:
    matches = [
        Match("brand", name, name.lower(), frozenset(), name)
        for name in ("SAJ", "GoodWe")
    ]
    route = plan(message, matches, _reading("compare"), NONE, lang)
    assert route.catalog_only
    for call in route.calls:
        assert call.arguments["device_classes"] == ["inverters", "all-in-one-systems"]
        assert call.arguments["ac_power_min"] == 30
        assert call.arguments["ac_power_max"] == 80
        assert call.arguments["phase"] == 3
        assert call.arguments["application"] == "commercial"


def test_battery_pairing_searches_the_documented_reverse_direction() -> None:
    model = "GW9.0-BAT-D-G20"
    match = Match("model", model, model, frozenset({7}), "GW9.0 BAT D G20")
    subject = Subject((7,), {7: "home-storage"}, {7: model})
    route = plan(
        f"Mit welchen Wechselrichtern funktioniert die Batterie {model}?",
        [match],
        _reading("pairing_compatibility"),
        subject,
        "de",
    )
    assert route.catalog_only
    assert route.calls[0].arguments["with_pairings"] is True
    assert route.calls[0].arguments["text"] == model


@pytest.mark.parametrize(
    "question,lang",
    [
        (
            "Can I combine the EcoFlow OCEAN 2 HD-P3-15K inverter with a GoodWe GW9.0-BAT-D-G20 battery?",
            "en",
        ),
        (
            "Kann ich den EcoFlow-Wechselrichter OCEAN 2 HD-P3-15K mit einer GoodWe-Batterie GW9.0-BAT-D-G20 kombinieren?",
            "de",
        ),
    ],
)
def test_a_named_inverter_outside_the_catalogue_is_searched_separately_from_its_battery(
    question: str, lang: str
) -> None:
    model = "GW9.0-BAT-D-G20"
    match = Match("model", model, model, frozenset({7}), "GW9.0 BAT D G20")
    subject = Subject((7,), {7: "home-storage"}, {7: model}, catalog_models=(model,))
    route = plan(
        question,
        [match],
        _reading("find_products"),
        subject,
        lang,
    )
    assert route.name == "pairing"
    assert {call.arguments["text"] for call in route.calls} == {model, "HD-P3-15K"}
    assert all("with_pairings" not in call.arguments for call in route.calls)
    assert route.catalog_only


@pytest.mark.parametrize(
    "intent",
    ["compare", "pairing_compatibility", "find_products", "documents_specs", None],
)
@pytest.mark.parametrize(
    "question,lang",
    [
        ("Compare H2-25K-T3 and H2-10K-T3 for compatible batteries.", "en"),
        (
            "Vergleichen Sie H2-25K-T3 und H2-10K-T3 hinsichtlich kompatibler Batterien.",
            "de",
        ),
    ],
)
def test_named_inverter_comparison_requests_the_comparison_table(
    intent: str | None, question: str, lang: str
) -> None:
    subject = Subject(
        (1, 2), {1: "inverters", 2: "inverters"}, {1: "H2-25K-T3", 2: "H2-10K-T3"}
    )
    route = plan(
        question,
        [_model("H2-25K-T3", 1), _model("H2-10K-T3", 2)],
        _reading(intent) if intent else None,
        subject,
        lang,
    )
    assert route.name == "compare"
    assert route.calls[0].ability == "linker/compare-products"
    assert route.calls[0].arguments["product_ids"] == [1, 2]


@pytest.mark.parametrize(
    "question,lang",
    [
        (
            "Can I combine the EcoFlow OCEAN 2 HD-P3-15K inverter with a GoodWe GW9.0-BAT-D-G20 battery, and what is its usable capacity?",
            "en",
        ),
        (
            "Kann ich den EcoFlow-Wechselrichter OCEAN 2 HD-P3-15K mit einer GoodWe-Batterie GW9.0-BAT-D-G20 kombinieren? Wie hoch ist ihre nutzbare Kapazität?",
            "de",
        ),
    ],
)
def test_unlisted_pair_with_a_second_question_fetches_model_facts_and_documents(
    question: str, lang: str
) -> None:
    model = "GW9.0-BAT-D-G20"
    subject = Subject((7,), {7: "home-storage"}, {7: model}, catalog_models=(model,))
    route = plan(question, [_model(model, 7)], _reading("find_products"), subject, lang)
    assert not route.catalog_only
    assert [c.ability for c in route.calls] == [
        "linker/get-product",
        "linker/search-products",
    ]
    assert (
        route.calls[-1].arguments["text"] == "HD-P3-15K"
        and route.calls[0].arguments["product_id"] == 7
    )


@pytest.mark.parametrize(
    "criteria,key,expected",
    [
        ("single-phase and three-phase", "phase", {1, 3}),
        ("einphasig und dreiphasig", "phase", {1, 3}),
        ("30–50 kW and 60–80 kW", "ac_power_min", {30, 60}),
        ("30 bis 50 kW und 60 bis 80 kW", "ac_power_min", {30, 60}),
    ],
)
def test_each_explicit_selection_has_its_own_published_candidates(
    criteria: str, key: str, expected: set[int]
) -> None:
    matches = [
        Match("brand", name, name.lower(), frozenset(), name)
        for name in ("SAJ", "GoodWe")
    ]
    route = plan(
        f"Compare SAJ and GoodWe commercial hybrid systems, {criteria}.",
        matches,
        _reading("compare"),
        NONE,
        "en",
    )
    assert not route.catalog_only
    for brand in ("saj", "goodwe"):
        assert {
            c.arguments[key] for c in route.calls if c.arguments["brand"] == brand
        } == expected
