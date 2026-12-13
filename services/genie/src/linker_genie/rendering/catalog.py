"""Clarify named models and answer catalog extremes without guessing missing results."""

from __future__ import annotations

from itertools import zip_longest

from linker_genie.facts import TurnFacts
from linker_genie.fixed_answers import NOT_IN_RANGE_DE, NOT_IN_RANGE_EN
from linker_genie.rendering.cards import (
    ask_answer,
    eligible_card_ids,
    product_answer,
    search_succeeded,
)
from linker_genie.rendering.service import outage_line
from linker_genie.routing.contract import SEARCH_LIMIT, NamedModel, Route
from linker_genie.routing.lookups import ModelLookup, lookup_models, several
from linker_genie.schema import (
    Block,
    CardsBlock,
    CompareBlock,
    Locale,
    TextBlock,
    TurnOutput,
)

NO_MATCH_EN = "No product matched."
NO_MATCH_DE = "Dazu haben wir kein passendes Produkt."


def extreme_fallback(
    facts: TurnFacts, language: Locale, route: Route | None = None
) -> TurnOutput | None:
    """The aggregate, plus every code the same question named (#384).

    An applied extreme still shows that one card. A hidden price names no
    cheapest product. Either way the codes are in the text. Dossier §1.1 and
    §1.11 have no wording for this mix, so the sentences are the existing
    extreme line, the existing range line, and one line that names the codes.
    """
    hidden = facts.facts.get("search.extreme_price_hidden")
    winner = facts.facts.get("search.extreme_product_id")
    model = facts.facts.get("search.extreme_model")
    if hidden is not None and winner is None:
        if route is None or not route.named_models:
            return None
        return _hidden_codes_answer(facts, language, route)
    if winner is None or model is None:
        return None
    try:
        product_id = int(winner.value)
    except ValueError:
        return None
    lead = (
        f"Das Modell {model.value} erfüllt die genannte Grenze."
        if language == "de"
        else f"The {model.value} meets the limit you named."
    )
    lines = [lead]
    if route is not None and route.named_models:
        lines.extend(_extreme_code_lines(facts, language, route, skip=model.value))
    return TurnOutput(
        language=language,
        blocks=[
            TextBlock(text=" ".join(lines), refs=[str(product_id)]),
            CardsBlock(product_ids=[product_id]),
        ],
    )


def _hidden_codes_answer(
    facts: TurnFacts, language: Locale, route: Route
) -> TurnOutput:
    """Name the codes. Do not call one of them the cheapest, and write no price.

    The price sentence and "You named" are customer-visible. The record is
    docs/acceptance/2026-10-20/384/copy-review.md, signed off on 2026-10-20.
    """
    price = (
        "Freigegebene Partnerkonten sehen die Nettopreise."
        if language == "de"
        else "Approved partner accounts see net prices."
    )
    looked = lookup_models(route.named_models, facts.tool_calls, facts.qualified_ids)
    codes = _extreme_code_lines(facts, language, route, skip=None, looked=looked)
    ids: list[int] = []
    for item in looked:
        if not item.note.searched_known:
            continue
        for product_id in item.note.product_ids:
            if product_id in facts.qualified_ids and product_id not in ids:
                ids.append(product_id)
    if not ids and facts.qualified_ids:
        ids = sorted(facts.qualified_ids)
    shown = ids[:SEARCH_LIMIT]
    blocks: list[Block] = [TextBlock(text=price)]
    blocks.append(
        TextBlock(text=" ".join(codes), refs=[str(product_id) for product_id in shown])
    )
    if shown:
        blocks.append(CardsBlock(product_ids=shown))
    return TurnOutput(language=language, blocks=blocks)


def _extreme_code_lines(
    facts: TurnFacts,
    language: Locale,
    route: Route,
    *,
    skip: str | None,
    looked: tuple[ModelLookup, ...] | None = None,
) -> list[str]:
    """One line per code that still has to be said, without a cheapest claim.

    `skip` is a code already named by the winner sentence. None names every
    searched code. `looked` is the join this caller already made.
    """
    if looked is None:
        looked = lookup_models(
            route.named_models, facts.tool_calls, facts.qualified_ids
        )
    lines: list[str] = []
    named: list[str] = []
    missed: list[NamedModel] = []
    unknown_empty: list[str] = []
    for item in looked:
        code = item.note.code
        if item.outcome == "unsearched":
            missed.append(item.note)
            continue
        if item.note.unknown and item.outcome == "empty":
            unknown_empty.append(code)
            continue
        if item.note.searched and code != skip:
            named.append(code)
    if unknown_empty:
        lines.append(range_sentence(unknown_empty, language))
    if named:
        lines.append(_named_codes_sentence(named, language))
    lines.extend(_missed_sentences(missed, language))
    return lines


def _named_codes_sentence(codes: list[str], language: Locale) -> str:
    shown = ", ".join(codes)
    if language == "de":
        return f"Sie haben {shown} genannt."
    return f"You named {shown}."


# Clarification sentences (#363, #367, #364). Functional UI text, owned here next
# to the only writer. EN and DE use the same blocks. Dossier 2026-10-19 §1.1,
# §1.11 and §2 item 10: this wording has no competitor precedent.
def clarify_models(
    facts: TurnFacts, language: Locale, route: Route | None
) -> TurnOutput | None:
    """A product answer that names the catalog, or None to keep the older shapes."""
    if route is None:
        return None
    looked = lookup_models(route.named_models, facts.tool_calls, facts.qualified_ids)
    notes = tuple(item.note for item in looked)
    outcome = {item.note.code: item.outcome for item in looked}
    # A failed search is not an empty catalog and not "did not return".
    # When every attempted model failed, the caller uses the mailbox sentence
    # or DEGRADED. A code the budget did not search is named as not searched.
    missed = [note for note in notes if outcome[note.code] == "unsearched"]
    failed = [note for note in notes if outcome[note.code] == "failed"]
    reported = any(outcome[note.code] in ("products", "empty") for note in notes)
    if failed and not missed and not reported:
        return None
    # Clarification must share the document card policy too, while retaining
    # existing unsearched/unknown-model explanations. Other routes are unchanged.
    qualified = (
        set(eligible_card_ids(facts, route))
        if route.name == "documents"
        else facts.qualified_ids
    )
    outage = outage_line(failed, facts, language)
    missed_lines = _missed_sentences(missed, language)

    def tail(lines: list[str]) -> list[str]:
        extra = missed_lines + ([outage] if outage else [])
        return lines + extra

    conflict_lines: list[str] = []
    conflict_ids: list[int] = []
    for note in notes:
        if not (note.is_conflict and outcome[note.code] == "products"):
            continue
        own_ids = [pid for pid in note.product_ids if pid in qualified]
        if not own_ids:
            continue
        conflict_lines.append(_conflict_sentence(note, language))
        for pid in own_ids:
            if pid not in conflict_ids:
                conflict_ids.append(pid)
    if conflict_lines and conflict_ids:
        return product_answer(language, tail(conflict_lines), conflict_ids)
    unknowns = [
        note for note in notes if note.unknown and outcome[note.code] == "empty"
    ]
    if unknowns:
        lines = [range_sentence([note.code for note in unknowns], language)]
        if qualified:
            lines.append(_closest_sentence(language))
            return product_answer(language, tail(lines), sorted(qualified))
        return ask_answer(language, tail(lines))
    if several(notes, searched=True):
        known = [note for note in notes if note.searched_known]
        pending: list[str] = []
        found_ids: list[int] = []
        for note in known:
            if outcome[note.code] == "failed":
                continue
            own = [pid for pid in note.product_ids if pid in qualified]
            if own:
                for pid in own:
                    if pid not in found_ids:
                        found_ids.append(pid)
            elif note.product_ids and outcome[note.code] == "empty":
                pending.append(_not_returned(note.code, language))
        if found_ids:
            lead = (
                "Die Karten gehören zu den Modellen, die Sie genannt haben."
                if language == "de"
                else "These are the products for the models in your message."
            )
            return product_answer(language, tail([lead, *pending]), found_ids)
        if pending or missed or outage:
            return ask_answer(language, tail(pending))
    if missed or outage:
        return ask_answer(language, tail([]))
    # A stock turn's empty search is not "No product matched.": the stock
    # branch below turns a missing status into the degraded sentence (#415
    # review round 3, blocker 3).
    if (
        route.name in ("products", "model")
        and route.no_handoff
        and not route.stock
        and not qualified
        and not facts.product_ids
        and search_succeeded(facts)
    ):
        line = NO_MATCH_DE if language == "de" else NO_MATCH_EN
        return ask_answer(language, [line])
    return None


def _conflict_sentence(note: NamedModel, language: Locale) -> str:
    # One sentence names both brands and the product. The code may sit in it.
    # Grounding accepts a conflict when both brands share a sentence and the
    # card shows the product; the code is not required in that sentence.
    if language == "de":
        return (
            f"Sie haben {note.written_brand} angegeben; die Karte zeigt "
            f"{note.code} als {note.catalog_brand}-Produkt."
        )
    return (
        f"You wrote {note.written_brand}; {note.code} is a {note.catalog_brand} "
        "product, and the card shows it."
    )


def range_sentence(codes: list[str], language: Locale) -> str:
    shown = ", ".join(codes)
    if language == "de":
        # Singular and plural are written separately. One code keeps the
        # reviewed absence phrase; several codes take the plural.
        if len(codes) > 1:
            return f"Für {shown} haben wir keine Produkte."
        return f"Für {shown} {NOT_IN_RANGE_DE}."
    verb = "are" if len(codes) > 1 else "is"
    return f"{shown} {verb} {NOT_IN_RANGE_EN}."


def _closest_sentence(language: Locale) -> str:
    # The next products the search returned. Not a series claim.
    if language == "de":
        return "Die Karten zeigen die nächsten Produkte dieser Suche."
    return "The closest products are on the cards."


def _not_returned(code: str, language: Locale) -> str:
    if language == "de":
        return f"Die Suche hat zu {code} kein Produkt geliefert."
    return f"The search did not return {code}."


def _missed_sentences(notes: list[NamedModel], language: Locale) -> list[str]:
    if language == "de":
        return [f"{note.code} wurde in dieser Runde nicht gesucht." for note in notes]
    return [f"{note.code} was not searched in this turn." for note in notes]


def compare_brands(
    facts: TurnFacts, route: Route, language: Locale
) -> TurnOutput | None:
    """Fill comparison columns from qualified models of each requested brand."""
    brands = [
        call.arguments["brand"]
        for call in route.calls
        if call.ability == "linker/search-products"
    ]
    groups = {}
    for call in facts.tool_calls:
        if call["name"] == "linker/search-products":
            brand = call["arguments"].get("brand")
            qualified = [
                row["product_id"]
                for row in call["result"].get("qualified", [])
                if row["product_id"] in facts.qualified_ids
                and all(
                    row.get("facts", {}).get(key) == value
                    for key, value in call["arguments"].items()
                    if key in ("phase", "application")
                )
            ]
            if brand in brands and qualified:
                groups[brand] = qualified
    if len(groups) != len(brands) or len(groups) < 2:
        return None
    # The compare component has four columns. Give each brand a column before
    # filling the remaining columns with the next products in catalogue order.
    ids: list[int] = []
    for models in zip_longest(*(groups[brand] for brand in brands)):
        for product_id in models:
            if product_id is not None and product_id not in ids:
                ids.append(product_id)
        if len(ids) >= 4:
            break
    ids = ids[:4]
    if len(ids) < 2:
        return None
    sentence = (
        "Vergleichen Sie die technischen Daten dieser Modelle."
        if language == "de"
        else "Compare the specifications of these models side by side."
    )
    return TurnOutput(
        language=language,
        blocks=[
            TextBlock(text=sentence, refs=[str(pid) for pid in ids]),
            CompareBlock(product_ids=ids),
        ],
    )
