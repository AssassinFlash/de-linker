"""Plan smallest, largest or cheapest catalog requests without losing individual models."""

from __future__ import annotations

import re
from typing import Any

from linker_genie.lexicon import Match
from linker_genie.routing.catalog_criteria import BATTERY_WORD, INVERTER_WORD
from linker_genie.routing.contract import (
    SEARCH_LIMIT,
    SEVERAL_MODELS,
    Call,
    Route,
    Subject,
)
from linker_genie.routing.documents import limit_route_calls
from linker_genie.routing.model_guidance import model_hint, note_reasons
from linker_genie.routing.search import search_plan, unknown_calls

# Smallest, largest and cheapest questions aggregate the qualified catalogue
# in search-products (#368). Dossier §1.1 has only a directional note on
# parameter correction, and §1.11 has no precedent for near-value
# disambiguation, so the floor and the extreme are decided here and in the
# ability, then the model names that one product.
EXTREME_HINT = (
    "The customer asks for an extreme of the product range (smallest, largest "
    "or cheapest) under the floor the message states. search-products already "
    "aggregated the published products. When extreme.applied is true, "
    "qualified holds that one product: name the model code extreme.model "
    "gives, exactly as written, cite that product id in refs, show only that "
    "card, and state the figure extreme.field names as a placeholder. When "
    "extreme.applied is false and extreme.reason is price_hidden, this "
    "account does not see prices: do not rank by price and do not name a "
    "cheapest product; say that approved partner accounts see net prices. "
    "When this note also names model codes, name each of those codes in the "
    "same answer. Naming them does not add a card while extreme.applied is "
    "true, and it does not name a cheapest product while prices are hidden. "
    "English and German use this same shape."
)


# A kWp or a yearly kWh keeps the turn on sizing. The extreme search uses
# these two shapes only as that gate. The configurator fields are read in
# prefill.py.
_KWP = re.compile(r"(\d+(?:[.,]\d+)?)\s*kwp\b", re.IGNORECASE)
_ANNUAL = re.compile(
    r"(\d{1,3}(?:[.,]\d{3})+|\d{3,6})\s*kwh\s*(?:/\s*(?:a|yr|year|jahr)\b|per\s+year|a\s+year|"
    r"pro\s+jahr|im\s+jahr|jährlich|yearly|annual)",
    re.IGNORECASE,
)


# Extreme words, EN and DE. Comparatives (kleiner, größer, günstiger) are not
# extremes. ß and ss both occur.
_SMALLEST = re.compile(
    r"\b(?:smallest|lowest(?:[-\s]+power)?|"
    r"kleinst(?:e(?:r|n|m|s)?|er|es|em)?|"
    r"geringst(?:e(?:r|n|m|s)?|er|es|em)?|"
    r"niedrigst(?:e(?:r|n|m|s)?|er|es|em)?)\b",
    re.IGNORECASE,
)
_LARGEST = re.compile(
    r"\b(?:largest|biggest|"
    r"gr(?:ö|oe|o)(?:ß|ss)t(?:e(?:r|n|m|s)?|er|es|em)?|"
    r"h(?:ö|oe)chst(?:e(?:r|n|m|s)?|er|es|em)?|"
    r"st(?:ä|ae)rkst(?:e(?:r|n|m|s)?|er|es|em)?)\b",
    re.IGNORECASE,
)
_CHEAPEST = re.compile(
    r"\b(?:cheapest|lowest[-\s]+pric(?:e|ed)|"
    r"g(?:ü|ue)nstigst(?:e(?:r|n|m|s)?|er|es|em)?|"
    r"preiswertest(?:e(?:r|n|m|s)?|er|es|em)?|"
    r"billigst(?:e(?:r|n|m|s)?|er|es|em)?)\b",
    re.IGNORECASE,
)
_EXTREME_KINDS: tuple[tuple[re.Pattern[str], str], ...] = (
    (_CHEAPEST, "cheapest"),
    (_LARGEST, "largest"),
    (_SMALLEST, "smallest"),
)


_NUMBER = r"(\d+(?:[.,]\d+)?)"
_FLOOR_MARK = (
    r"(?:at\s+least|minimum|min\.?|>=|≥|over|above|more\s+than|"
    r"mindestens|wenigstens|ab|über|ueber|mehr\s+als)"
)
_MARKED_KW = re.compile(rf"{_FLOOR_MARK}\s*{_NUMBER}\s*k\s*w(?!h)\b", re.IGNORECASE)
_MARKED_KWH = re.compile(rf"{_FLOOR_MARK}\s*{_NUMBER}\s*k\s*wh\b", re.IGNORECASE)
_ANY_KW = re.compile(rf"{_NUMBER}\s*k\s*w(?!h)\b", re.IGNORECASE)
_ANY_KWH = re.compile(rf"{_NUMBER}\s*k\s*wh\b", re.IGNORECASE)


def _extreme_kind(message: str) -> str | None:
    """The extreme word that occurs first, or None."""
    found: list[tuple[int, str]] = []
    for pattern, kind in _EXTREME_KINDS:
        match = pattern.search(message)
        if match:
            found.append((match.start(), kind))
    if not found:
        return None
    found.sort()
    return found[0][1]


def _floor_number(
    marked: re.Pattern[str], plain: re.Pattern[str], message: str
) -> float | None:
    """The marked floor when the message states one, else the smaller plain figure."""
    hit = marked.search(message)
    if hit:
        return float(hit.group(1).replace(",", "."))
    numbers = [
        float(item.group(1).replace(",", ".")) for item in plain.finditer(message)
    ]
    if not numbers:
        return None
    return min(numbers)


def _composite_extreme(
    extreme: dict[str, Any],
    reasons: list[str],
    matches: list[Match],
    subject: Subject,
    lang: str,
    message: str,
    *,
    search_matched_models: bool,
    unknown_codes: tuple[str, ...],
) -> Route:
    """The class aggregate, then one search per written code (#384).

    `search_matched_models` is true when the message writes catalog models.
    Those models are searched as well as `unknown_codes`, the codes this
    turn already read. Dossier §1.1 has no procedure for a sentence that is
    both an extreme and a list of codes, and §1.11 has none for separating
    those codes. Each part keeps the call it already had. The aggregate is
    first and is the only call that carries `extreme`, so a hidden price is
    recorded once and a per-code search cannot name a second winner. The
    hint names each unknown code, and it names known codes when at least
    two of them were searched. One known code beside one unknown code is
    not repeated in the known-code sentence. The hint still allows only the
    winner card when the aggregate is applied.
    """
    reasons.append(f"extreme: {extreme['extreme']}")
    if search_matched_models:
        calls, notes = search_plan(matches, lang, subject, message)
        extra_calls, extra_notes = unknown_calls(unknown_codes, lang, subject)
        calls = (*calls, *extra_calls)
        notes = (*notes, *extra_notes)
    else:
        calls, notes = unknown_calls(unknown_codes, lang, subject)
    calls, notes = limit_route_calls(
        (Call("linker/search-products", extreme), *calls),
        notes,
    )
    reasons.extend(note_reasons(notes))
    return Route(
        "products",
        calls,
        show_products=True,
        no_handoff=True,
        hint=EXTREME_HINT + model_hint(notes, winner_only=True),
        reasons=tuple(reasons),
        named_models=notes,
    )


def extreme_input(
    message: str, matches: list[Match], lang: str
) -> dict[str, Any] | None:
    """search-products arguments for a smallest, largest or cheapest question.

    A kWp or annual-consumption figure stays a sizing question. The floor is
    AC power for an inverter (or a kW figure) and energy for a battery (or a
    kWh figure). A named model is not a filter: the extreme is taken over the
    class, narrowed by a single brand or series when the message names one.
    `plan` uses this for the aggregate half of a composite question as well.
    """
    if _KWP.search(message) or _ANNUAL.search(message):
        return None
    kind = _extreme_kind(message)
    if kind is None:
        return None
    inverter = INVERTER_WORD.search(message) is not None
    battery = BATTERY_WORD.search(message) is not None
    kw = _floor_number(_MARKED_KW, _ANY_KW, message)
    kwh = _floor_number(_MARKED_KWH, _ANY_KWH, message)
    if not inverter and not battery and kw is None and kwh is None:
        return None
    if inverter and not battery:
        kwh = None
    elif battery and not inverter:
        kw = None
    elif kw is not None and kwh is not None:
        # Both figures and no single class word: the question is an AC floor.
        kwh = None
    found: dict[str, Any] = {
        "lang": lang,
        "extreme": kind,
        "limit": SEARCH_LIMIT if kind == "cheapest" else 1,
    }
    if kw is not None:
        found["ac_power_min"] = kw
    if kwh is not None:
        found["kwh_min"] = kwh
    if (battery and not inverter) or (kwh is not None and kw is None):
        found["device_classes"] = ["home-storage", "battery-systems"]
    elif inverter or kw is not None:
        found["device_class"] = "inverters"
    brands = [item for item in matches if item.kind == "brand"]
    if len({item.value for item in brands}) == 1:
        found["brand"] = brands[0].value
    series = [item for item in matches if item.kind == "series"]
    if len({item.value for item in series}) == 1 and not any(
        item.kind == "model" for item in matches
    ):
        found["series"] = series[0].value
    return found


def aggregate_route(
    aggregate: dict[str, Any],
    reasons: list[str],
    matches: list[Match],
    subject: Subject,
    lang: str,
    message: str,
    written: list[Match],
    unknown_codes: tuple[str, ...],
) -> Route:
    """A qualified extreme is either one aggregate or an aggregate with per-model evidence."""
    if unknown_codes or len(written) >= SEVERAL_MODELS:
        return _composite_extreme(
            aggregate,
            reasons,
            matches,
            subject,
            lang,
            message,
            search_matched_models=bool(written),
            unknown_codes=unknown_codes,
        )
    reasons.append(f"extreme: {aggregate['extreme']}")
    return Route(
        "products",
        (Call("linker/search-products", aggregate),),
        show_products=True,
        no_handoff=True,
        hint=EXTREME_HINT,
        reasons=tuple(reasons),
    )
