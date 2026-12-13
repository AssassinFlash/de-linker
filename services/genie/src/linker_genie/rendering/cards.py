"""Select qualified cards, supporting document links and the next product question."""

from __future__ import annotations

from linker_genie.facts import TurnFacts
from linker_genie.prefill import BACKUP_CHOICES
from linker_genie.routing.contract import SEARCH_LIMIT, Route
from linker_genie.schema import (
    ASK_FIELDS,
    AskBlock,
    AskField,
    Block,
    CardsBlock,
    Locale,
    TextBlock,
    TurnOutput,
)

# Document links the document shape shows: search-knowledge ranks its hits, and three
# keep the answer short (the trial's failures were answers that listed too much).
FALLBACK_DOCUMENTS = 3


def catalog_cards(
    facts: TurnFacts, language: Locale, ids: list[int], refs: list[str]
) -> TurnOutput:
    text = (
        "Hier sind passende Produkte aus unserem Sortiment."
        if language == "de"
        else "Here are matching products from our range."
    )
    blocks: list[Block] = [
        TextBlock(text=text, refs=refs),
        # The route's six (routing.contract.SEARCH_LIMIT): a fallback that dumped twelve
        # cards was trial question 11's failure (2026-10-17); one ask follows to
        # narrow the rest.
        CardsBlock(product_ids=ids[:SEARCH_LIMIT]),
    ]
    ask_field = _ask_field(facts)
    if ask_field is not None:
        blocks.append(
            AskBlock(field=ask_field, options=ask_options(ask_field, language))
        )
    return TurnOutput(language=language, blocks=blocks)


def document_refs(facts: TurnFacts) -> list[str]:
    """Document links the fallback shows, search order, capped at three."""
    refs = [ref for ref in facts.documents if ref in facts.chunk_ids] or [
        ref
        for ref, document in facts.documents.items()
        if document.figure_product_id is None
    ]
    return refs[:FALLBACK_DOCUMENTS]


def eligible_card_ids(facts: TurnFacts, route: Route | None) -> list[int]:
    """Ids a fallback may show. The card block caps them at the route's six.

    Documents show only separately requested, qualified products, whether
    documents were found or not. Other routes keep qualified ids first.
    A products search that qualified nothing does not
    borrow `facts.product_ids` (#366): those are a series hit, a page, or a
    get-product, not the model the customer asked for.
    """
    qualified = sorted(facts.qualified_ids)
    if route is not None and route.name == "documents":
        return qualified if route.show_products else []
    if qualified:
        return qualified
    if route is not None and route.name == "products":
        return []
    return sorted(facts.product_ids)


def product_answer(language: Locale, lines: list[str], ids: list[int]) -> TurnOutput:
    shown = ids[:SEARCH_LIMIT]
    return TurnOutput(
        language=language,
        blocks=[
            TextBlock(text=" ".join(lines), refs=[f"p{pid}" for pid in shown]),
            CardsBlock(product_ids=shown),
        ],
    )


def ask_answer(language: Locale, lines: list[str]) -> TurnOutput:
    return TurnOutput(
        language=language,
        blocks=[
            TextBlock(text=" ".join(lines)),
            AskBlock(field="brand", options=ask_options("brand", language)),
        ],
    )


def search_succeeded(facts: TurnFacts) -> bool:
    return any(
        str(call.get("name", "")).endswith("search-products") and call.get("ok") is True
        for call in facts.tool_calls
    )


def _ask_field(facts: TurnFacts) -> AskField | None:
    # Priority subsets of ASK_FIELDS (schema.py is the one source of the
    # field names; only the asking order is policy here).
    order: tuple[AskField, ...] = ("phase", "application", "pv_kwp", "backup")
    unknown = set(facts.unknown_fields)
    if "pv_input" in unknown:
        unknown.add("pv_kwp")
    for field in order:
        if field in unknown:
            return field
    remaining = tuple(field for field in ASK_FIELDS if field not in order)
    for field in remaining:
        if field in unknown:
            return field
    return "backup" if facts.qualified_ids else None


def ask_options(field: str, language: str) -> list[str]:
    en = {
        "phase": ["1", "3"],
        "application": ["home", "commercial"],
        "pv_kwp": [],
        "kwh": [],
        "backup": list(BACKUP_CHOICES["en"].values()),
        "brand": [],
        "voltage": ["48 V", "HV"],
    }
    de = {
        "phase": ["1", "3"],
        "application": ["Wohngebäude", "Gewerbe"],
        "pv_kwp": [],
        "kwh": [],
        "backup": list(BACKUP_CHOICES["de"].values()),
        "brand": [],
        "voltage": ["48 V", "HV"],
    }
    table = de if language == "de" else en
    return list(table.get(field, []))
