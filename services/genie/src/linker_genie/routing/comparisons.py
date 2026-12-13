"""Choose comparison scopes for explicit product IDs or one search per brand."""

from __future__ import annotations

import re
from typing import Any

from linker_genie.lexicon import Match, application_word, normalize
from linker_genie.routing.backup import BACKUP_HINT, Backup
from linker_genie.routing.catalog_criteria import (
    BATTERIES,
    BATTERY_WORD,
    INVERTER_WORD,
    INVERTERS,
    PAIRING_CUE,
    STORAGE_WORD,
    catalog_request,
)
from linker_genie.routing.contract import SEARCH_LIMIT, Call, NamedModel, Route
from linker_genie.routing.documents import knowledge_input
from linker_genie.routing.question import Question
from linker_genie.routing.search import search_input
from linker_genie.tools import MAX_TOOL_CALLS

_HYBRID_SYSTEM = re.compile(
    r"\bhybrid(?:[- ]?(?:systems?|inverters?|systeme[n]?|wechselrichter[n]?))?\b", re.I
)
_COMPARE_PHASE = re.compile(
    r"\b(?:(?P<three>(?:three|3)[- ]phase|(?:drei|3)[- ]?phasig\w*)|(?:single|1)[- ]phase|(?:ein|1)[- ]?phasig\w*)\b",
    re.I,
)
_AC_RANGE = re.compile(
    r"(?<![\w.-])(?:(?:between|zwischen)\s+)?(\d+(?:[.,]\d+)?)\s*(?:kW\s*)?"
    r"(?:[-–—]|to|bis|and|und)\s*(\d+(?:[.,]\d+)?)\s*kW\b",
    re.I,
)

# An ordinary side-by-side catalogue request. A remaining word, number or unit
# describes a criterion the model must investigate rather than omit.
_CATALOG_COMPARISON_WORDS = frozenset(
    "compare comparison versus vs please of and or for the a an site use options products models "
    "commercial industrial residential home household c i project projects storage battery batteries inverter inverters "
    "vergleich vergleichen vergleiche bitte sie von und oder für fuer einen ein eine einem den die das "
    "im am an standort einsatz optionen produkte modelle gewerbe gewerbespeicher heimspeicher "
    "gewerblich gewerbliche gewerblichen gewerblicher gewerbliches gewerbeprojekt gewerbeprojekte gewerbestandort gewerbebetrieb projekt projekte wohngebäude speicher wechselrichter batterie batterien".split()
)


def compare_products(q: Question, backup: Backup) -> Route | None:
    explicit_compare = re.match(
        r"\s*(?:compare|vergleiche|vergleichen Sie)\b", q.message, re.I
    )
    compare_inverter_storage = (
        explicit_compare
        and PAIRING_CUE.search(q.message)
        and (BATTERY_WORD.search(q.message) or STORAGE_WORD.search(q.message))
        and all(q.subject.device_class.get(pid) in INVERTERS for pid in q.subject.ids)
    )
    if len(q.subject.ids) >= 2 and (
        q.intent == "compare"
        or (q.intent is None and explicit_compare)
        or compare_inverter_storage
    ):
        ids = q.subject.ids[:4]
        compare = Call(
            "linker/compare-products", {"product_ids": list(ids), "lang": q.lang}
        )
        if len(ids) == 2 and re.search(
            r"\b(?:battery|charg(?:e|ing)|discharg(?:e|ing))\b[^.?!]*\bcurrents?\b"
            r"|\b(?:batterie(?:lade|entlade)?|lade|entlade)str(?:om|öme)\b",
            q.message,
            re.I,
        ):
            comparison_calls = [
                compare,
                *(
                    backup.calls[0]
                    if backup.calls and pid == backup.calls[0].arguments["product_id"]
                    else Call("linker/get-product", {"product_id": pid, "lang": q.lang})
                    for pid in ids
                ),
            ]
            if re.search(r"\bAC\b", q.message, re.I):
                comparison_calls.append(
                    Call(
                        "linker/search-knowledge",
                        knowledge_input(q.message, q.matches, q.subject, q.lang),
                    )
                )
            if len(comparison_calls) < MAX_TOOL_CALLS:
                comparison_calls.extend(backup.pair)
            return Route(
                "compare",
                tuple(comparison_calls),
                no_handoff=True,
                hint=(
                    "Answer with a compare block. Use the fetched Woo per-input current "
                    "facts for qualified charge or discharge limits, each fact alone on a line. "
                    "Use the hosted documents for both models to answer other current ratings, keeping battery and AC values separate."
                ),
                reasons=q.reasons,
            )
        return Route(
            "compare",
            (compare, *backup.pair, *backup.calls),
            no_handoff=True,
            hint="The comparison is fetched; answer with a compare block."
            + (" " + BACKUP_HINT if backup.calls else ""),
            reasons=q.reasons,
        )
    return None


def compare_brands(q: Question, notes: tuple[NamedModel, ...]) -> Route | None:
    brands = list(dict.fromkeys(m.value for m in q.matches if m.kind == "brand"))
    comparing = q.intent == "compare" or re.search(
        r"\b(?:compar(?:e|ison)|vs|versus|vergleich\w*)\b", q.message, re.I
    )
    if (
        comparing
        and len(brands) >= 2
        and not any(note.unknown or note.is_conflict for note in notes)
    ):
        filters, catalog_message, variants, several_scopes = _comparison_scope(
            q, len(brands)
        )
        members, scoped = _brand_members(q, brands)
        searches: list[Call] = []
        for brand in brands[:MAX_TOOL_CALLS]:
            own = members[brand]
            # A single Store query can express aliases of one family, but not
            # several independently named families with an implicit OR.
            if len({normalize(item.words) for item in own}) > 1:
                scoped = False
                own = []
            own_filters = search_input(own, q.lang) or {}
            searches.extend(
                Call(
                    "linker/search-products",
                    {**filters, **own_filters, **variant, "brand": brand},
                )
                for variant in variants
            )
        return Route(
            "compare",
            tuple(searches),
            no_handoff=True,
            catalog_only=scoped
            and not several_scopes
            and len(brands) <= MAX_TOOL_CALLS
            and not q.earlier
            and catalog_request(catalog_message, q.matches, _CATALOG_COMPARISON_WORDS),
            hint=(
                "Candidates from each requested brand were fetched separately. Compare matching "
                "models from each brand, with a compare block using only qualified product IDs. "
                "If one brand has no match for the requested use, say so."
            ),
            reasons=q.reasons,
        )
    return None


def _comparison_scope(
    q: Question, brand_count: int
) -> tuple[dict[str, Any], str, list[dict[str, Any]], bool]:
    """Apply phase and power filters without exceeding the call allowance."""
    categories = [m for m in q.matches if m.kind == "category"]
    filters = search_input(categories, q.lang) or {
        "lang": q.lang,
        "limit": SEARCH_LIMIT,
    }
    catalog_message = q.message
    hybrid = _HYBRID_SYSTEM.search(q.message)
    if hybrid:
        filters.pop("device_class", None)
        filters["device_classes"] = list(INVERTERS)
        catalog_message = _HYBRID_SYSTEM.sub(" ", catalog_message)
    phases = list(
        dict.fromkeys(
            3 if part.group("three") else 1
            for part in _COMPARE_PHASE.finditer(catalog_message)
        )
    )
    ranges = list(
        dict.fromkeys(
            (float(part[1].replace(",", ".")), float(part[2].replace(",", ".")))
            for part in _AC_RANGE.finditer(catalog_message)
            if hybrid
        )
    )
    if phases:
        catalog_message = _COMPARE_PHASE.sub(" ", catalog_message)
    if ranges:
        catalog_message = _AC_RANGE.sub(" ", catalog_message)
    # A native comparison table serves one scope. Distinct scopes require
    # evidence for each choice, then a model answer that distinguishes them.
    variants: list[dict[str, Any]] = [{}]
    if phases:
        variants = [{"phase": phase} for phase in phases]
    if ranges:
        variants = [
            {**variant, "ac_power_min": low, "ac_power_max": high}
            for variant in variants
            for low, high in ranges
        ]
    several_scopes = len(variants) > 1
    if len(variants) * brand_count > MAX_TOOL_CALLS:
        # Keep every brand in view. The broader calls leave the full
        # original criteria to the model, without claiming complete coverage.
        variants = [{}]
    application = application_word(q.message)
    if application:
        filters["application"] = application
    if "device_class" not in filters and "device_classes" not in filters:
        if STORAGE_WORD.search(q.message):
            filters["device_classes"] = [*BATTERIES, "all-in-one-systems"]
        elif BATTERY_WORD.search(q.message):
            filters["device_classes"] = list(BATTERIES)
        elif INVERTER_WORD.search(q.message):
            filters["device_classes"] = list(INVERTERS)
    return filters, catalog_message, variants, several_scopes


def _brand_members(
    q: Question, brands: list[str]
) -> tuple[dict[str, list[Match]], bool]:
    """A named family belongs to a brand only if the catalog has one unambiguous owner."""
    members: dict[str, list[Match]] = {brand: [] for brand in brands}
    scoped = True
    for match in q.matches:
        if match.kind not in ("model", "series"):
            continue
        product_ids = (
            match.product_ids
            if match.kind == "model"
            else q.subject.series_members.get(match.value, set())
        )
        owners = {
            owner for pid in product_ids for owner in q.subject.brand_of.get(pid, set())
        }
        if len(owners) == 1 and (owner := next(iter(owners))) in members:
            members[owner].append(match)
        else:
            scoped = False
    return members, scoped
