"""Resolve price, catalog, low-confidence document and open product requests."""

from __future__ import annotations

import re

from linker_genie.jev import Reading
from linker_genie.routing.catalog_criteria import catalog_request
from linker_genie.routing.contract import DOCUMENTS_SPARE, Call, NamedModel, Route
from linker_genie.routing.documents import (
    DOCUMENTS_HINT,
    knowledge_input,
    limit_route_calls,
    show_product_with_documents,
)
from linker_genie.routing.model_guidance import family_hint, model_hint, must_show
from linker_genie.routing.question import Question
from linker_genie.tools import MAX_TOOL_CALLS

_DIRECT_PRICE = re.compile(
    r"\b(?:prices?|costs?|how much|preis(?:e)?|kostet|kosten|wie viel)\b", re.I
)
_PRICE_WORDS = frozenset(
    "what is are the a this model product price prices for of how much do does it cost costs "
    "was ist der die das den dem dieses modell produkt für fuer von preis preise wie viel kostet kosten".split()
)


def product_request(
    q: Question,
    calls: tuple[Call, ...],
    notes: tuple[NamedModel, ...],
    *,
    reading: Reading | None,
    named: bool,
    bare: bool,
    brand_conflict: bool,
) -> Route:
    family = family_hint(q.matches)
    hint_extra = model_hint(notes)
    unknown = any(note.unknown for note in notes)
    plain_price = (
        len(notes) == 1
        and notes[0].searched_known
        and not notes[0].is_conflict
        and _DIRECT_PRICE.search(q.message) is not None
        and catalog_request(q.message, q.matches, _PRICE_WORDS)
    )
    if (calls or notes) and (
        bare or plain_price or q.intent == "find_products" or unknown
    ):
        return Route(
            "products",
            calls,
            show_products=True,
            no_handoff=True,
            catalog_only=(bare or plain_price)
            and not q.earlier
            and not unknown
            and not brand_conflict,
            hint=(
                "The customer named products; the search result is fetched. Show "
                "its products as cards, cited in the text refs. A product word is "
                "never a name or a greeting." + family + hint_extra
            ),
            reasons=q.reasons,
            named_models=notes,
        )
    if calls and named and reading is not None and reading.intent == "documents_specs":
        # Product words in a question Jev reads as a document question, however
        # sure it is: code runs both searches, the model does not decide whether
        # to look (trial question 9, "How do I set the export limit on an SAJ H2
        # inverter?", Jev documents_specs 0.67 — the model did not look and
        # answered that the documents had nothing; review of PR #279).
        # search-knowledge shares the four-call budget with those searches
        # (spec 13 §B). A model whose search does not fit is not searched.
        doc_calls, notes = limit_route_calls(
            (
                *calls,
                Call(
                    "linker/search-knowledge",
                    knowledge_input(q.message, q.matches, q.subject, q.lang),
                ),
            ),
            notes,
            limit=MAX_TOOL_CALLS - DOCUMENTS_SPARE,
        )
        return Route(
            "documents",
            doc_calls,
            show_products=show_product_with_documents(q.message),
            no_handoff=True,
            hint=DOCUMENTS_HINT + family + model_hint(notes),
            reasons=q.reasons,
            named_models=notes,
        )
    if (calls or notes) and named:
        # Product words inside a longer question that Jev could not place: code
        # still searches the named products (they are never small talk), and the
        # model decides the shape — cards are not forced on a how-to question
        # (trial question 9, Jev documents_specs 0.67, 2026-10-17). A brand/model
        # conflict, or two or more models, still shows cards.
        leaning = (
            f" Jev leans to {reading.intent} ({reading.confidence:.2f}): call "
            "search-knowledge if this is a document or technical question."
            if reading is not None
            else ""
        )
        return Route(
            "products",
            calls,
            show_products=must_show(notes),
            no_handoff=True,
            hint=(
                "The customer named products; the search result is fetched. A "
                "product word is never a name or a greeting."
                + leaning
                + family
                + hint_extra
            ),
            reasons=q.reasons,
            named_models=notes,
        )
    if q.intent == "find_products":
        return Route(
            "model",
            no_handoff=True,
            hint=(
                "The customer is looking for products: call search-products with "
                "the filters the message gives."
            ),
            reasons=q.reasons,
        )
    if q.intent in ("pairing_compatibility", "compare"):
        return Route(
            "model",
            no_handoff=True,
            hint=f"Jev reads this as {q.intent}; identify the products with the tools.",
            reasons=q.reasons,
        )
    return Route("model", reasons=q.reasons)
