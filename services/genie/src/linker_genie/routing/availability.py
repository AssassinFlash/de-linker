"""Distinguish stock status from delivery and preserve compound customer questions."""

from __future__ import annotations

import re

from linker_genie.lexicon import Match
from linker_genie.routing.contract import Call, Route, Subject
from linker_genie.routing.documents import notes_after_calls
from linker_genie.routing.model_guidance import model_hint, note_reasons
from linker_genie.routing.search import search_plan, unknown_model_codes
from linker_genie.stock import asks, asks_delivery, explicit, phrase
from linker_genie.tools import MAX_TOOL_CALLS

# A stock-status question is the product's status, not the team mailbox
# (#415, spec 69). The sentences are the product page's (stock.phrase).
# Quantities stay out.
STOCK_HINT = (
    "This is a stock-status question, not a company, delivery or logistics "
    "question, and not a question for the team. Read commerce.in_stock. "
    f'When it is true, say exactly "{phrase("en", True)}". When it is false, '
    f'say exactly "{phrase("en", False)}". A German answer says '
    f'"{phrase("de", True)}" or "{phrase("de", False)}". Never state a '
    "quantity. Show the product as a card. The price stays on the card. "
    "When the products differ, do not state one status for all of them."
)
# A stock question that also asks about delivery. Delivery stays out of scope
# (owner 2026-10-05): the stock half is answered, and this part is the team
# sentence from handoff-team.
DELIVERY_WITH_STOCK = (
    " The message also asks about delivery. Delivery is out of scope: add the "
    "handoff block from the handoff-team result for that part, and still "
    "answer the stock status. Do not drop either part."
)
# The message asks something besides the stock status (#415 review round 3).
# The deterministic status answer would drop that half, so the model writes
# the turn: the stock status is one part of it, from commerce.in_stock, beside
# the normal answer. Delivery keeps its own shape (DELIVERY_WITH_STOCK).
STOCK_BESIDE_ANSWER = (
    " The message asks something else beside the stock status. Answer the whole "
    "message: the other question from the product data and the documents, and "
    "the stock status as one part of the answer, saying exactly "
    f'"{phrase("en", True)}" or "{phrase("en", False)}" '
    f'(German: "{phrase("de", True)}" or "{phrase("de", False)}"). State no '
    "quantity, and do not hand this question to the team. Show the product as "
    "a card; the price stays on the card."
)
# No product was named. search-products has no stock filter, so the turn asks
# which product to check instead of stating one status for the catalogue.
WHICH_PRODUCT = {
    "en": "Which product should I check the stock for?",
    "de": "Für welches Produkt soll ich den Lagerstatus prüfen?",
}
# Confident readings that already own the turn. A stock word inside a
# document, pairing, comparison, sizing or inquiry question stays there.
_STOCK_YIELDS = frozenset(
    {
        "documents_specs",
        "pairing_compatibility",
        "compare",
        "sizing",
        "inquiry_status",
    }
)


def _takes_stock(message: str, matches: list[Match], subject: Subject) -> bool:
    """Whether this message is a stock question the product path should answer.

    "available", "unavailable", "verfügbar" and "ausverkauft" are stock
    asks when a product is named. "Is 3-phase available?" names no product
    and stays where Jev put it. An explicit status word ("in stock",
    "auf Lager", "stock status", "Lagerstatus") is stock either way,
    including "What do you have in stock?" with no product.
    """
    if not asks(message):
        return False
    if explicit(message):
        return True
    return _about_a_product(message, matches, subject)


def _about_a_product(message: str, matches: list[Match], subject: Subject) -> bool:
    """Whether the message names a product the catalogue can be asked about.

    A product word in the message, or an unknown model code, names one. The
    page's product id alone does not: "Is 3-phase available?" on a product
    page asks about a specification, and stays where Jev put it (the test
    test_available_without_a_product_stays_off_the_stock_route). A pointer at
    the page's product ("Is it available?") does name it.
    """
    if any(match.kind in ("brand", "series", "model", "category") for match in matches):
        return True
    if unknown_model_codes(message, subject):
        return True
    return bool(subject.ids) and _PAGE_POINTER.search(message) is not None


# A question on a product page that points at the page's product ("Is it
# available?") is about that product. A specification ("Is 3-phase
# available?") is not (#415 review round 3).
_PAGE_POINTER = re.compile(
    r"\b(?:it|this|that|these|those|they|them|"
    r"der|die|das|den|dem|es|sie)\b",
    re.IGNORECASE,
)
# Clause separators of a message: a question mark, exclamation mark, semicolon
# or comma, a sentence-ending full stop (not the full stop inside a model code
# like GW99.99K-ET-G10), and the conjunctions that join two asks
# ("efficiency ... and is it in stock").
_ASK_CLAUSE = re.compile(r"[?？!;,，]|\.(?=\s|$)|\band\b|\bund\b", re.IGNORECASE)
# Words that carry no ask of their own, EN and DE. A clause that holds only
# these beside the product words is a mention of the product, not a second
# question.
_STOCK_FILLER = frozenset(
    {
        "a",
        "an",
        "the",
        "what",
        "which",
        "is",
        "are",
        "was",
        "were",
        "do",
        "does",
        "did",
        "have",
        "has",
        "had",
        "can",
        "could",
        "would",
        "will",
        "you",
        "your",
        "i",
        "we",
        "me",
        "my",
        "our",
        "it",
        "its",
        "this",
        "that",
        "these",
        "those",
        "of",
        "for",
        "to",
        "please",
        "tell",
        "say",
        "if",
        "whether",
        "currently",
        "right",
        "now",
        "still",
        "actually",
        "and",
        "or",
        "also",
        "about",
        "on",
        "at",
        "in",
        "der",
        "die",
        "das",
        "den",
        "dem",
        "des",
        "ein",
        "eine",
        "einen",
        "einem",
        "einer",
        "ist",
        "sind",
        "war",
        "waren",
        "wie",
        "welche",
        "welcher",
        "welches",
        "sie",
        "er",
        "es",
        "ich",
        "wir",
        "mir",
        "mich",
        "uns",
        "bitte",
        "gerade",
        "aktuell",
        "zurzeit",
        "noch",
        "ob",
        "und",
        "oder",
        "haben",
        "hat",
        "habt",
        "kann",
        "können",
        "koennen",
        "koennte",
        "würde",
        "wuerde",
        "gibt",
        "zu",
        "im",
        "am",
        "für",
        "fuer",
        "von",
        "vom",
        "mit",
        "bei",
        "auch",
    }
)


def _asks_only_stock(message: str, matches: list[Match]) -> bool:
    """Whether every clause of the message asks about stock status or delivery.

    "What is the efficiency of the SAJ H2-10K-T3 and is it in stock?" has an
    efficiency clause, so the deterministic status answer would drop that half
    (#415 review round 3). A delivery clause does not count against the whole
    question: delivery is already the team sentence beside the stock
    (DELIVERY_WITH_STOCK).
    """
    clauses = [clause.strip() for clause in _ASK_CLAUSE.split(message)]
    clauses = [clause for clause in clauses if clause]
    if not clauses:
        return False
    for clause in clauses:
        if asks(clause) or asks_delivery(clause):
            continue
        if _only_product_words(clause, matches):
            continue
        return False
    return True


def _only_product_words(clause: str, matches: list[Match]) -> bool:
    """Whether this clause is a product mention and nothing else.

    The matched product words are removed, then the clause is only filler
    ("the SAJ H2-10K-T3", "What about the H2-10K-T3?"). Any other word is a
    second ask.
    """
    rest = clause
    for match in matches:
        for written in (match.words, match.value):
            if written:
                rest = re.sub(re.escape(written), " ", rest, flags=re.IGNORECASE)
    tokens = [token.casefold() for token in re.split(r"[^\w]+", rest) if token]
    return all(token in _STOCK_FILLER for token in tokens)


def _stock_route(
    message: str,
    matches: list[Match],
    subject: Subject,
    lang: str,
    reasons: list[str],
    *,
    whole: bool,
) -> Route:
    """The product search for a stock-status question, then the status hint.

    `whole` is true when every clause asks stock or delivery: the service can
    state the status itself (simple_stock). Otherwise the message also asks
    something else, the model answers the whole message, and the status is
    one part of it (STOCK_BESIDE_ANSWER, #415 review round 3).

    A page product with no model word in the message is read with get-product.
    The calls are the same searches a product question would make, so a
    conflict or an unknown code still reaches the clarification. No named
    product asks which one to check: search-products cannot filter by stock.
    A delivery word in the same message keeps a handoff-team call. Delivery
    is the team sentence; the stock half is still answered.
    """
    calls, notes = search_plan(matches, lang, subject, message)
    if not calls and subject.ids:
        calls = tuple(
            Call("linker/get-product", {"product_id": product_id, "lang": lang})
            for product_id in subject.ids[:MAX_TOOL_CALLS]
        )
    delivery = asks_delivery(message)
    if delivery:
        # Keep the team call inside the turn's budget. A later product search
        # is the one that yields, and its note is marked not searched.
        calls = calls[: MAX_TOOL_CALLS - 1]
        notes = notes_after_calls(notes, calls)
        calls = (
            *calls,
            Call("linker/handoff-team", {"summary": message}),
        )
    product_calls = tuple(
        call for call in calls if not call.ability.endswith("handoff-team")
    )
    which = ""
    if whole and not product_calls and not notes:
        which = WHICH_PRODUCT["de" if lang.startswith("de") else "en"]
        reasons.append("no product named")
    hint = (STOCK_HINT if whole else STOCK_BESIDE_ANSWER) + model_hint(notes)
    if delivery:
        hint += DELIVERY_WITH_STOCK
    label = "stock status" if whole else "stock status beside another answer"
    return Route(
        "products",
        calls,
        show_products=not which,
        no_cards=bool(which),
        no_handoff=not delivery,
        stock=True,
        stock_beside=not whole,
        delivery=delivery,
        hint=hint,
        reasons=(*reasons, label, *note_reasons(notes)),
        named_models=notes,
        answer=which,
    )


def stock_request(
    message: str,
    matches: list[Match],
    subject: Subject,
    lang: str,
    intent: str | None,
    reasons: list[str],
) -> Route | None:
    if intent in _STOCK_YIELDS or not _takes_stock(message, matches, subject):
        return None
    return _stock_route(
        message,
        matches,
        subject,
        lang,
        reasons,
        whole=_asks_only_stock(message, matches),
    )
