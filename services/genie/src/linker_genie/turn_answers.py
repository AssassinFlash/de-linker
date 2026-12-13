"""Select a service answer or run a grounded model cycle for one prepared turn."""

from __future__ import annotations

from linker_genie import contact, parts, planning, timing
from linker_genie.conversation import last_customer_message
from linker_genie.cycle import Generate, TurnResult, fatal_class, run
from linker_genie.facts import TurnFacts
from linker_genie.failure import from_log, is_row
from linker_genie.language import turn_language
from linker_genie.prices import Lookup, fill
from linker_genie.rendering.follow_up import finish
from linker_genie.rendering.prepared import prepared_answer, stock_answer
from linker_genie.rendering.service import roof_answer, team_sentence
from linker_genie.schema import (
    Block,
    CardsBlock,
    HandoffBlock,
    Locale,
    TextBlock,
    TurnOutput,
    TurnRequest,
)
from linker_genie.stock import simple_stock
from linker_genie.template import fallback
from linker_genie.understand import Prepared


def _service(
    output: TurnOutput,
    facts: TurnFacts,
    *,
    failures: tuple[str, ...] = (),
    degraded: bool = False,
    price_failures: tuple[str, ...] = (),
) -> TurnResult:
    return TurnResult(
        output=output,
        facts=facts,
        grounded=not failures and not degraded,
        failures=failures,
        fallback=degraded,
        attempts=0,
        price_failures=price_failures,
    )


def _saved_report(
    body: TurnRequest, prepared: Prepared, language: Locale
) -> TurnResult | None:
    """Use the selected report. A rating request takes precedence over panel count."""
    reading, route = prepared.reading, prepared.route
    context, page = body.planning_context, body.page_context
    text = None
    if reading is not None and route.name in {
        "model",
        "planning_project",
        "sizing",
        "documents",
        "products",
    }:
        if (reading.saved_panel_rating_question or 0) >= 0.5:
            text = planning.saved_panel_rating_answer(context, page, language)
        if text is None and (reading.saved_panel_count_question or 0) >= 0.5:
            count = planning.saved_panel_count(context, page)
            if count is not None:
                text = planning.panel_count_answer(count, language)
    if text is None:
        if "verified saved protection explanation" in route.reasons:
            text = planning.protection_answer(context, page, language)
            prepared.log["saved_protection_answer"] = True
        elif "verified saved material explanation" in route.reasons:
            text = planning.material_answer(context, page, language)
            prepared.log["saved_material_answer"] = True
        else:
            return None
    _, facts = planning.record(context, page)
    return _service(TurnOutput(language=language, blocks=[TextBlock(text=text)]), facts)


def _selection(prepared: Prepared, language: Locale, commerce: Lookup) -> TurnResult:
    ids = list(prepared.card_quantities)
    text = (
        "Fügen Sie das Modell über die Produktkarte hinzu. Die Menge können Sie im Lösungsentwurf ändern."
        if language == "de"
        else "Add the model using the product card. You can change the quantity in your solution draft."
    )
    if not any(prepared.card_quantities.values()):
        if len(ids) > 1:
            text = (
                "Welches Modell meinen Sie und wie viele Stück möchten Sie?"
                if language == "de"
                else "Which model do you mean, and how many units would you like?"
            )
        else:
            text = (
                "Wie viele Stück möchten Sie?"
                if language == "de"
                else "How many units would you like?"
            )
    output = TurnOutput(
        language=language,
        blocks=[TextBlock(text=text), CardsBlock(product_ids=ids)],
    )
    output, facts, failures = fill(output, TurnFacts(), commerce)
    return _service(output, facts, price_failures=tuple(failures))


def _stock(prepared: Prepared, language: Locale, commerce: Lookup) -> TurnResult:
    """An availability answer can also carry the team's delivery sentence."""
    route, facts = prepared.route, prepared.facts
    sentence = team_sentence(facts) if route.delivery else None
    failures = (
        ("delivery not handed to the team",)
        if route.delivery and sentence is None
        else ()
    )
    if route.answer and all(
        call.ability.endswith("handoff-team") for call in route.calls
    ):
        blocks: list[Block] = [TextBlock(text=route.answer)]
        if sentence is not None:
            blocks.append(HandoffBlock(summary=sentence))
        return _service(
            TurnOutput(language=language, blocks=blocks), facts, failures=failures
        )
    answered = stock_answer(facts, language, handoff=sentence)
    if answered is None:
        return _service(
            fallback(facts, language, route),
            facts,
            failures=("stock status unavailable",),
            degraded=True,
        )
    output, filled, prices = fill(answered, facts, commerce)
    return _service(output, filled, failures=failures, price_failures=tuple(prices))


def answer(
    body: TurnRequest,
    prepared: Prepared,
    generate: Generate,
    commerce: Lookup,
    clock: timing.Timing | None = None,
) -> tuple[TurnResult, dict[str, object] | None]:
    """Service replies bypass generation. Only a parts list adds its own block."""
    language = turn_language(body)
    route = prepared.route
    if route.name == "card_selection":
        return _selection(prepared, language, commerce), None
    if (saved := _saved_report(body, prepared, language)) is not None:
        return saved, None
    if route.name == "person":
        output = TurnOutput(language=language, blocks=[contact.answer(language)])
        return _service(output, TurnFacts()), None
    if route.name in {"clarify", "scripted"} and route.answer:
        output = finish(
            TurnOutput(language=language, blocks=[TextBlock(text=route.answer)]),
            TurnFacts(),
            route,
        )
        return _service(output, TurnFacts()), None
    if route.name == "roof" and route.answer:
        # A missing size-hint cannot silently turn into a configurator action.
        failures = [from_log(row) for row in prepared.log.get("call_failures", ())]
        if failures:
            output = fallback(
                prepared.facts,
                language,
                route,
                failure_class=fatal_class(failures) or "ability",
            )
            return _service(
                output,
                prepared.facts,
                failures=tuple(item.text for item in failures),
                degraded=True,
            ), None
        return _service(
            roof_answer(route.answer, prepared.facts, language), prepared.facts
        ), None
    if prepared.parts_list is not None:
        output, block = parts.answer(prepared.parts_list, language)
        return _service(output, TurnFacts()), block.model_dump()
    if simple_stock(route):
        return _stock(prepared, language, commerce), None
    catalog = prepared.page_parameter or (
        prepared_answer(
            prepared.facts,
            prepared.route,
            language,
            question=last_customer_message(body),
            page_product_id=body.page_context.product_id,
        )
        if not prepared.attachments
        and (
            len(body.messages) == 1
            or (prepared.route.name == "pairing" and prepared.route.catalog_only)
        )
        else None
    )

    def write_turn(
        message: TurnRequest, retry: str | None
    ) -> tuple[TurnOutput, TurnFacts]:
        if catalog is not None and retry is None:
            prepared.log["prepared_answer"] = True
            return catalog, TurnFacts()
        prepared.log.pop("prepared_answer", None)
        return generate(message, retry)

    # The same list the model tools append to during `generate` (inside
    # `run`). A tuple taken here would miss a search-products 500 the model
    # hit, and the later handoff would ship (#410).
    recorded = _recorded_call_failures(prepared)
    try:
        result = run(
            body,
            write_turn,
            prepared.route,
            prepared.facts,
            commerce,
            clock,
            call_failures=recorded,
        )
    finally:
        # A turn with no tool failure does not grow an empty key, including
        # when `run` raises before it returns.
        if not recorded:
            prepared.log.pop("call_failures", None)
    return result, None


def _recorded_call_failures(prepared: Prepared) -> list[object]:
    """The live `call_failures` list, created when the route recorded none.

    A note is `{text, kind?}` (`failure.note`). An older row is a string.
    Model tools append to this same list during `generate` (#410).
    """
    logged = prepared.log.get("call_failures")
    recorded: list[object] = []
    if isinstance(logged, list):
        recorded = [item for item in logged if is_row(item)]
    prepared.log["call_failures"] = recorded
    return recorded
