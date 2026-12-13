"""Resolve price, catalog, low-confidence document and open product requests."""

from __future__ import annotations

import re

from linker_genie.jev import Reading
from linker_genie.lexicon import MIN_CODE, normalize
from linker_genie.routing.catalog_criteria import (
    BATTERY_WORD,
    STORAGE_WORD,
    catalog_request,
)
from linker_genie.routing.contract import (
    DOCUMENTS_SPARE,
    SEARCH_LIMIT,
    Call,
    NamedModel,
    Route,
)
from linker_genie.routing.documents import (
    DOCUMENTS_HINT,
    knowledge_input,
    limit_route_calls,
    show_product_with_documents,
)
from linker_genie.routing.model_guidance import family_hint, model_hint, must_show
from linker_genie.routing.question import Question
from linker_genie.routing.search import ASKED_CODE
from linker_genie.tools import MAX_TOOL_CALLS

_DIRECT_PRICE = re.compile(
    r"\b(?:prices?|costs?|how much|preis(?:e)?|kostet|kosten|wie viel)\b", re.I
)
_PRICE_WORDS = frozenset(
    "what is are the a this model product price prices for of how much do does it cost costs "
    "was ist der die das den dem dieses modell produkt für fuer von preis preise wie viel kostet kosten".split()
)


_INVERTER_ENERGY = re.compile(
    r"(?<![\w.,/-])(\d+(?:[.,]\d+)?)[ -]*kwh[ -]+(?:wechselrichter|inverters?)\b",
    re.I,
)


def _power_question(q: Question) -> Route | None:
    """An energy unit attached directly to an inverter calls for a check, not a battery search."""
    stated = _INVERTER_ENERGY.search(q.message)
    if (
        not stated
        or BATTERY_WORD.search(q.message)
        or STORAGE_WORD.search(q.message)
        or len(re.findall(r"\d[ -]*kw[ph]?\b", q.message, re.I)) != 1
        or any(m.kind != "category" or m.value != "inverters" for m in q.matches)
    ):
        return None
    power = float(stated[1].replace(",", "."))
    if not 0 < power < float("inf"):
        return None
    prompt = (
        "kWh bezeichnet eine Energiemenge. Meinen Sie die Wechselrichterleistung in kW?"
        if q.lang.startswith("de")
        else "kWh measures energy. Do you mean the inverter’s power rating in kW?"
    )
    search = Call(
        "linker/search-products",
        {
            "lang": q.lang,
            "limit": SEARCH_LIMIT,
            "device_class": "inverters",
            "ac_power_min": power,
            "ac_power_max": power,
        },
    )
    return Route(
        "products",
        (search,),
        show_products=True,
        no_handoff=True,
        catalog_only=True,
        answer=prompt,
        hint=prompt,
        reasons=q.reasons,
    )


def _prefixed_family(q: Question) -> Route | None:
    """Recover a catalogue family inside an unlisted customer code, without offering that code."""
    codes = ASKED_CODE.findall(q.message)
    if len(codes) != 1 or any(m.kind != "brand" for m in q.matches):
        return None
    brands = {m.value for m in q.matches}
    if len(brands) > 1:
        return None
    parts = codes[0].upper().split("-")
    # Require a prefix and at least two model-specific segments after the family.
    possible = {
        field
        for field in parts[1:-2]
        if len(field) >= MIN_CODE
        and any(c.isdigit() for c in field)
        and field[0].isalpha()
    }
    if not possible:
        return None
    # The tail must have a published product's structure as well.  An
    # invoice or order identifier can contain the same short family stem.
    shape = re.sub(r"\d+(?:\.\d+)?", "#", codes[0].upper())
    families = set()
    for pid, model in q.subject.labels.items():
        family = model.upper().partition("-")[0]
        if family not in possible:
            continue
        if normalize(codes[0]).endswith(normalize(model)):
            return None
        if not shape.endswith("-" + re.sub(r"\d+(?:\.\d+)?", "#", model.upper())):
            continue
        if not brands or brands.intersection(q.subject.brand_of.get(pid, set())):
            families.add(family)
    if len(families) != 1:
        return None
    family = families.pop()
    prompt = (
        f"Die angegebene Modellnummer kann ich nicht bestätigen. Die Suche zeigt Modelle der Serie {family}."
        if q.lang.startswith("de")
        else f"I can’t confirm that exact model number. The search shows models in the {family} series."
    )
    search = Call(
        "linker/search-products",
        {
            "lang": q.lang,
            "limit": SEARCH_LIMIT,
            "text": family,
            **({"brand": next(iter(brands))} if brands else {}),
        },
    )
    return Route(
        "products",
        (search,),
        show_products=True,
        no_handoff=True,
        catalog_only=True,
        answer=prompt,
        hint=prompt,
        reasons=q.reasons,
    )


def catalogue_correction(q: Question) -> Route | None:
    """A unit in the wrong category or an unconfirmed code with a known family."""
    return _power_question(q) or _prefixed_family(q)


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
    if q.intent in (None, "find_products") and not notes:
        if correction := catalogue_correction(q):
            return correction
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
