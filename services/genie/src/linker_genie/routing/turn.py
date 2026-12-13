"""Order the independent decisions for one turn. Only the selected route schedules tools."""

from __future__ import annotations

from collections.abc import Sequence
from dataclasses import replace

from linker_genie.jev import Reading
from linker_genie.lexicon import Match
from linker_genie.routing.availability import stock_request
from linker_genie.routing.backup import backup_requirements
from linker_genie.routing.catalog_criteria import ENGINEERING_DETAIL, catalog_request
from linker_genie.routing.comparisons import compare_brands, compare_products
from linker_genie.routing.contract import CONFIDENT, SEVERAL_MODELS, Route, Subject
from linker_genie.routing.customer_service import (
    SCOPE_WORDS,
    account_or_greeting,
    person,
    scripted_reply,
)
from linker_genie.routing.extremes import aggregate_route, extreme_input
from linker_genie.routing.identification import clarify_product
from linker_genie.routing.model_guidance import note_reasons
from linker_genie.routing.pairing import (
    asks_pairing,
    attach_esa_battery,
    missing_partner,
    technical_route,
)
from linker_genie.routing.product_request import product_request
from linker_genie.routing.question import Question
from linker_genie.routing.search import (
    conflicts_with_written_brand,
    search_plan,
    unknown_model_codes,
    written_models,
)
from linker_genie.routing.sizing import roof_step, sizing_route


def plan(
    message: str,
    matches: list[Match],
    reading: Reading | None,
    subject: Subject,
    lang: str,
    bare: bool = False,
    earlier: Sequence[str] = (),
) -> Route:
    """Decide which calls run before generation and which evidence the answer requires.

    An ESA battery-fit question also carries the signed battery sentence.
    The model still writes from the tool results; `finish()` replaces that
    prose so a kilowatt list cannot fail the number allowlist. Stamping here
    means a unit test that calls `plan()` sees the same route as a live turn.
    """
    return attach_esa_battery(
        _plan_turn(message, matches, reading, subject, lang, bare, earlier),
        message,
        lang,
    )


def _plan_turn(
    message: str,
    matches: list[Match],
    reading: Reading | None,
    subject: Subject,
    lang: str,
    bare: bool = False,
    earlier: Sequence[str] = (),
) -> Route:
    """The route of one turn before the ESA battery stamp.

    `bare` is true when the message is nothing but product words: then a category
    word ("EMS", "Zubehör") searches its products as a brand or model word does.
    `earlier` is the conversation's previous user messages: a sizing prefill may
    carry figures the customer already stated, and this message wins on a field
    both name (#365, dossier §1.12).
    """
    intent = reading.intent if reading and reading.confidence >= CONFIDENT else None
    named = [m for m in matches if m.kind in ("brand", "series", "model")]
    reasons: list[str] = []
    if reading is None:
        reasons.append("jev unavailable")
    elif intent is None:
        reasons.append(f"jev unsure: {reading.intent} {reading.confidence:.2f}")
    if named or bare:
        shown = named or matches
        reasons.append("product words: " + ", ".join(m.words for m in shown))

    if intent == "talk_to_person":
        # Frustration on another intent is answered as routed, with the contact
        # offer beside it (contact.decide).
        return person(reasons)
    # An inquiry a guest may send, the whole-project remit, and the weather are
    # fixed sentences (#440). They beat a confident inquiry, sizing or company
    # reading: those readings called inquiry-status, size-hint or handoff-team,
    # and the model then stated facts the reference does not contain.
    written = written_models(matches, message)
    unknown_codes = unknown_model_codes(message, subject)
    scripted = scripted_reply(message, lang, reasons)
    if scripted is not None:
        kind, fixed_answer = scripted
        only_scope = kind == "weather" or catalog_request(message, [], SCOPE_WORDS)
        equipment = bool(written or unknown_codes or ENGINEERING_DETAIL.search(message))
        if (
            only_scope
            and not equipment
            and intent not in ("documents_specs", "pairing_compatibility")
        ):
            return fixed_answer
        # A remit or guest-inquiry clause can dominate the classifier while the
        # rest of the question still needs a manufacturer's evidence.
        if (equipment or subject.ids) and intent not in (
            "compare",
            "pairing_compatibility",
            "find_products",
        ):
            intent = "documents_specs"
    roof = roof_step(message, matches, intent, lang, reasons)
    if roof is not None:
        return roof
    brand_conflict = conflicts_with_written_brand(written, matches, subject)
    aggregate = None if brand_conflict else extreme_input(message, matches, lang)
    if (
        aggregate
        and len(written) >= SEVERAL_MODELS
        and not unknown_codes
        and aggregate.get("extreme") != "cheapest"
    ):
        # A class aggregate would hide the explicitly requested models.
        aggregate = None
    if aggregate is None:
        stock = stock_request(message, matches, subject, lang, intent, reasons)
        if stock is not None:
            return stock
    if reply := account_or_greeting(
        message, intent, reasons, named=bool(named), bare=bare
    ):
        return reply
    if aggregate is not None:
        return aggregate_route(
            aggregate, reasons, matches, subject, lang, message, written, unknown_codes
        )

    q = Question(message, matches, subject, lang, intent, earlier, tuple(reasons))
    backup = backup_requirements(q, written, unknown_codes, brand_conflict)
    if isinstance(backup, Route):
        return backup
    if sizing := sizing_route(q, backup):
        return sizing
    if clarification := clarify_product(message, matches, subject, lang, reasons):
        return clarification

    calls, notes = search_plan(matches, lang, subject, message)
    q = replace(q, reasons=(*q.reasons, *note_reasons(notes)))
    pairing = asks_pairing(q, backup)
    if pairing and (missing := missing_partner(q, calls, notes)):
        return missing
    if comparison := compare_products(q, backup):
        return comparison
    if technical := technical_route(q, backup, pairing, calls, notes):
        return technical
    if brands := compare_brands(q, notes):
        return brands
    return product_request(
        q,
        calls,
        notes,
        reading=reading,
        named=bool(named),
        bare=bare,
        brand_conflict=brand_conflict,
    )
