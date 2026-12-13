"""Select an answer from this turn's document evidence after a failed attempt."""

from __future__ import annotations

from linker_genie.facts import TurnFacts
from linker_genie.hydrate import hydrate
from linker_genie.rendering.cards import document_refs, eligible_card_ids
from linker_genie.rendering.installation import (
    cabinet_clearance_answer,
    manual_torque_fallback,
)
from linker_genie.rendering.warranty import warranty_fallback
from linker_genie.routing.contract import SEARCH_LIMIT, Route
from linker_genie.schema import (
    Block,
    CardsBlock,
    DocumentBlock,
    Locale,
    TextBlock,
    TurnOutput,
)

# Approved introductory sentence from docs/acceptance/2026-10-17/233/copy-review.md.
DOCUMENTS = {
    "en": "Here is what I found for your question.",
    "de": "Zu Ihrer Frage habe ich Folgendes gefunden.",
}


def document_fallback(
    facts: TurnFacts,
    language: Locale,
    route: Route,
    question: str,
    page_product_id: int | None,
) -> TurnOutput:
    """Prefer original installation or policy evidence over generic links."""
    cabinet = cabinet_clearance_answer(
        facts,
        route,
        question,
        language,
        document_refs(facts),
        page_product_id,
        include_pairing=True,
    )
    if cabinet is not None:
        return hydrate(cabinet, facts, language)
    manual = manual_torque_fallback(facts, language, route, question, page_product_id)
    if manual is not None:
        return manual
    warranty = warranty_fallback(facts, language, route, question, page_product_id)
    if warranty is not None:
        return warranty
    refs = document_refs(facts)
    # A separately requested product keeps only this turn's qualified
    # cards. A document owner / page product alone is not qualification.
    ids = eligible_card_ids(facts, route)[:SEARCH_LIMIT]
    document_blocks: list[Block] = [
        TextBlock(text=DOCUMENTS[language], refs=[*refs, *(str(pid) for pid in ids)])
    ]
    document_blocks.extend(DocumentBlock(ref=ref) for ref in refs)
    if ids:
        document_blocks.append(CardsBlock(product_ids=ids))
    return hydrate(TurnOutput(language=language, blocks=document_blocks), facts)
