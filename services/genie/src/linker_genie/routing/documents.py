"""Choose catalog records and manufacturer evidence within the turn call limit."""

from __future__ import annotations

import re
from dataclasses import replace
from typing import Any

from linker_genie.lexicon import Match
from linker_genie.routing.contract import DOCUMENTS_SPARE, Call, NamedModel, Subject
from linker_genie.tools import MAX_TOOL_CALLS

# Products a document search is narrowed to: search-knowledge takes product_ids, and
# a question names one or two models in practice; four keeps a family question
# (OCEAN 2) inside the documents of the cards it shows.
KNOWLEDGE_PRODUCTS = 4


DOCUMENTS_HINT = (
    "This is a question about documents or technical values. Answer from the "
    "search-knowledge chunks (cite them) and the product facts; show the "
    "documents as document blocks. It is not a question for the team."
)


SERIES_PAIRING_HINT = (
    " If the product entry or manufacturer manual identifies a partner series, "
    "name that documented series and cite the source. If the catalogue lists no "
    "released pairing for a specific model, say that once, after the series. "
    "A series reference does not release individual models."
)


def show_product_with_documents(message: str) -> bool:
    """An explicit request to show a product beside its documents (#563).

    The route already knows this is a document question. A product mentioned
    as the owner of a datasheet is not a second requested object. Keep this
    conservative: unquoted, affirmative display wording and two coordinated
    objects, one product and one document. No inference from a model hit.
    """
    message = re.sub(
        r"""„[^“”]*[“”]|“[^”]*”|"[^"\n]*"|‘[^’]*’|»[^«]*«|«[^»]*»|'[^'\n]*'|`[^`\n]*`""",
        " ",
        message,
    )
    if re.search(
        r"\b(?:not|no|don't|do\s+not|nicht|kein\w*|ohne)\b",
        message,
        re.IGNORECASE,
    ):
        return False
    display = re.compile(r"\b(?:show|display|zeige[n]?|anzeigen)\b", re.IGNORECASE)
    if not display.search(message):
        return False
    parts = re.split(r"\b(?:and|und|sowie|plus)\b", message, flags=re.IGNORECASE)
    document = re.compile(
        r"\b(?:data\s?sheets?|manuals?|handbooks?|datenblatt|datenblätter|datenblaetter|"
        r"handbuch|handbücher|handbuecher|anleitungen?)\b",
        re.IGNORECASE,
    )
    product = re.compile(r"\b(?:products?|models?|produkte?|modelle?)\b", re.IGNORECASE)
    if not any(document.search(part) for part in parts):
        return False
    for index, part in enumerate(parts):
        if not product.search(part) or document.search(part):
            continue
        # "datasheets for A and B products" coordinates document owners,
        # not a separately requested product. A fresh display verb can
        # explicitly start a second request after that ownership phrase.
        owners = any(
            document.search(earlier)
            and re.search(r"\b(?:for|of|für|fuer|von)\b", earlier, re.IGNORECASE)
            for earlier in parts[:index]
        )
        if display.search(part) or not owners:
            return True
    return False


def documents_calls(
    calls: tuple[Call, ...],
    notes: tuple[NamedModel, ...],
    message: str,
    matches: list[Match],
    subject: Subject,
    lang: str,
    *,
    prefetch_knowledge: bool = True,
) -> tuple[tuple[Call, ...], tuple[NamedModel, ...]]:
    """Knowledge, then get-product for known ids, then searches that are still needed.

    A model is searched when get-product fetches one of its products or
    search-products runs on its code. Search calls for a code get-product
    already covers are left out, so a single known model stays
    search-knowledge plus get-product. The list is then cut to
    `MAX_TOOL_CALLS - DOCUMENTS_SPARE` (spec 13 §B is four ability calls a
    turn; one stays for the model's follow-up, trial question 10). A model
    that does not fit is searched=False.
    """
    body: list[Call] = []
    if prefetch_knowledge:
        body.append(
            Call(
                "linker/search-knowledge",
                knowledge_input(message, matches, subject, lang),
            )
        )
    fetched: set[int] = set()
    for product_id in subject.ids:
        body.append(
            Call("linker/get-product", {"product_id": product_id, "lang": lang})
        )
        fetched.add(product_id)
    covered = {
        note.code
        for note in notes
        if note.product_ids and set(note.product_ids) <= fetched
    }
    for call in calls:
        text = call.arguments.get("text")
        if call.ability == "linker/search-products" and text in covered:
            continue
        body.append(call)
    return limit_route_calls(tuple(body), notes, limit=MAX_TOOL_CALLS - DOCUMENTS_SPARE)


def limit_route_calls(
    calls: tuple[Call, ...],
    notes: tuple[NamedModel, ...],
    limit: int = MAX_TOOL_CALLS,
) -> tuple[tuple[Call, ...], tuple[NamedModel, ...]]:
    """Keep at most `limit` calls. A knowledge call is never the one dropped.

    Spec 13 §B: at most four ability calls a turn. Dropping a later search
    marks that model not searched (`notes_after_calls`).
    """
    knowledge = sum(1 for call in calls if call.ability == "linker/search-knowledge")
    room = limit - knowledge
    kept: list[Call] = []
    others = 0
    for call in calls:
        if call.ability == "linker/search-knowledge":
            kept.append(call)
            continue
        if others >= room:
            continue
        kept.append(call)
        others += 1
    kept_calls = tuple(kept)
    return kept_calls, notes_after_calls(notes, kept_calls)


def notes_after_calls(
    notes: tuple[NamedModel, ...], calls: tuple[Call, ...]
) -> tuple[NamedModel, ...]:
    """A searched note stays searched only when a kept call looked the code up.

    search-products whose text is the code, or get-product for one of its
    product ids. A family-suffix search is not the code.
    """
    texts = {
        call.arguments.get("text")
        for call in calls
        if call.ability == "linker/search-products"
    }
    fetched = {
        call.arguments.get("product_id")
        for call in calls
        if call.ability == "linker/get-product"
    }
    updated: list[NamedModel] = []
    for note in notes:
        found = note.code in texts or any(pid in fetched for pid in note.product_ids)
        if note.searched and not found:
            updated.append(replace(note, searched=False))
        else:
            updated.append(note)
    return tuple(updated)


def knowledge_input(
    message: str, matches: list[Match], subject: Subject, lang: str
) -> dict[str, Any]:
    """search-knowledge for the message, narrowed to the products it names.

    The matched models (or the page's product) first; a series named without a
    model ("SAJ H2") narrows to the series' products instead — the family shares
    its datasheet and manual, so a few of its members carry its documents.
    """
    found: dict[str, Any] = {"query": message, "lang": lang}
    ids = list(subject.ids)
    if not ids:
        for match in matches:
            if match.kind == "series":
                for pid in sorted(subject.series_members.get(match.value, set())):
                    if pid not in ids:
                        ids.append(pid)
    if ids:
        found["product_ids"] = ids[:KNOWLEDGE_PRODUCTS]
    return found
