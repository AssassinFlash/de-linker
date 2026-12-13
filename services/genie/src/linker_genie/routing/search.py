"""Plan catalog queries for models and families, including unknown codes and conflicting brands."""

from __future__ import annotations

import re
from typing import Any

from linker_genie.lexicon import MIN_CODE, Match, normalize
from linker_genie.routing.contract import SEARCH_LIMIT, Call, NamedModel, Subject
from linker_genie.tools import MAX_TOOL_CALLS


def searches(
    search: dict[str, Any], matches: list[Match], subject: Subject
) -> tuple[Call, ...]:
    """One search, or one per phase for a family named without a model that has both.

    Six cards of one search showed only the single-phase half of EcoFlow OCEAN 2
    (trial question 8, 2026-10-17): the family has single- and three-phase models,
    and the cheapest six were all single-phase. The phases come from pa_phase.
    """
    if any(m.kind == "model" for m in matches) or "phase" in search:
        return (Call("linker/search-products", search),)
    members: set[int] = set()
    for match in matches:
        if match.kind == "series":
            members |= subject.series_members.get(match.value, set())
    phases = sorted({subject.phase[pid] for pid in members if pid in subject.phase})
    if len(phases) < 2:
        return (Call("linker/search-products", search),)
    per_phase = max(1, SEARCH_LIMIT // len(phases))
    return tuple(
        Call("linker/search-products", {**search, "phase": phase, "limit": per_phase})
        for phase in phases
    )


def search_input(matches: list[Match], lang: str) -> dict[str, Any] | None:
    """search-products filters for the product words, most specific first."""
    models = [m for m in matches if m.kind == "model"]
    series = [m for m in matches if m.kind == "series"]
    brands = [m for m in matches if m.kind == "brand"]
    categories = [m for m in matches if m.kind == "category"]
    found: dict[str, Any] = {}
    if models:
        found["text"] = models[0].value
    elif series:
        slugs = {m.value for m in series}
        if len(slugs) == 1:
            found["series"] = series[0].value
        else:
            # One alias names several series ("ESA", "OCEAN 2"): the titles carry
            # the alias as written, so the text filter finds the whole family.
            found["text"] = series[0].words
    if brands and len({m.value for m in brands}) == 1:
        found["brand"] = brands[0].value
    if categories and len({m.value for m in categories}) == 1:
        found["device_class"] = categories[0].value
    if not found:
        return None
    found["lang"] = lang
    found["limit"] = SEARCH_LIMIT
    return found


# A code-shaped token in the raw message: a letter, a digit, and at least two
# "-" or "/" joins. One join is a phase or a rating ("3-phase", "10-20"); the
# unknown-model case in #363 is GW50K-ETA-G20. MIN_CODE (lexicon.py) is the
# shortest real code, four characters ("L260", snapshot 2026-10-15). The token
# is a model only when it also has a catalog prefix or suffix (`catalog_shaped`):
# an order number ("ABC-123-456") has the joins and is not a model.
ASKED_CODE = re.compile(
    r"(?<![\w.])(?=[A-Za-z0-9]*[A-Za-z])[A-Za-z0-9]+(?:[./][A-Za-z0-9]+)*"
    r"(?:[-/][A-Za-z0-9]+(?:[./][A-Za-z0-9]+)*){2,}(?![\w])"
)
_CODE_SPLIT = re.compile(r"[-/]")
_LEADING_LETTERS = re.compile(r"[A-Za-z]+")


def search_plan(
    matches: list[Match], lang: str, subject: Subject, message: str = ""
) -> tuple[tuple[Call, ...], tuple[NamedModel, ...]]:
    """The product searches for this message, and a note for every model code.

    A sentence that names several models searches each one (search-products takes
    one `text`). A model the catalog lists under another brand is searched without
    the written brand: ANDing them returns no product (campaign #330, F1/F4). The
    wording of that clarification is fixed in template.py; dossier 2026-10-19 §1.1,
    §1.11 and §2 item 10 mark the resolution as having no competitor precedent.
    Nameplate keeps `search_input` (nameplate.py).
    """
    models = [match for match in matches if match.kind == "model"]
    if models:
        return _model_calls(models, matches, lang, subject, message)
    found = search_input(matches, lang)
    if found is not None:
        return searches(found, matches, subject), ()
    return unknown_calls(unknown_model_codes(message, subject), lang, subject)


def _model_calls(
    models: list[Match],
    matches: list[Match],
    lang: str,
    subject: Subject,
    message: str,
) -> tuple[tuple[Call, ...], tuple[NamedModel, ...]]:
    brands = [match for match in matches if match.kind == "brand"]
    brand = brands[0] if len({match.value for match in brands}) == 1 else None
    categories = [match for match in matches if match.kind == "category"]
    category = (
        categories[0].value if len({match.value for match in categories}) == 1 else None
    )
    calls: list[Call] = []
    notes: list[NamedModel] = []
    for model in _ordered_models(models, message):
        arguments: dict[str, Any] = {
            "text": model.value,
            "lang": lang,
            "limit": SEARCH_LIMIT,
        }
        written = ""
        catalog = ""
        if brand is not None and _conflicts(model, brand.value, subject):
            # The catalog brand wins the filter. The answer names both (template.py).
            written = brand.label
            catalog = _catalog_label(model.product_ids, subject)
        elif brand is not None:
            arguments["brand"] = brand.value
        if category is not None and _category_fits(
            model.product_ids, category, subject
        ):
            arguments["device_class"] = category
        # The turn's tool budget (tools.MAX_TOOL_CALLS, spec 13: at most four
        # ability calls). A model past it is named as not searched.
        searched = len(calls) < MAX_TOOL_CALLS
        if searched:
            calls.append(Call("linker/search-products", arguments))
        notes.append(
            NamedModel(
                code=model.value,
                product_ids=tuple(sorted(model.product_ids)),
                searched=searched,
                written_brand=written,
                catalog_brand=catalog,
            )
        )
    return tuple(calls), tuple(notes)


def _ordered_models(models: list[Match], message: str) -> list[Match]:
    """One match per model code, product ids joined, in message order."""
    grouped: dict[str, Match] = {}
    order: list[str] = []
    for model in models:
        previous = grouped.get(model.value)
        if previous is None:
            grouped[model.value] = model
            order.append(model.value)
        else:
            grouped[model.value] = Match(
                previous.kind,
                previous.label,
                previous.value,
                previous.product_ids | model.product_ids,
                previous.words,
            )
    folded = message.casefold()

    def position(value: str) -> tuple[int, int]:
        model = grouped[value]
        at = folded.find(model.value.casefold())
        if at < 0:
            at = folded.find(model.words.casefold())
        if at < 0:
            at = len(message)
        return (at, order.index(value))

    return [grouped[value] for value in sorted(order, key=position)]


def written_models(matches: list[Match], message: str) -> list[Match]:
    """Model codes that stand in the message, one per code, in message order.

    A match attached without its code in the text is not written. The catalogue
    extreme ignores that match as a filter (#368) and does not treat it as one
    of several models (#364).
    """
    models = [match for match in matches if match.kind == "model"]
    if not models:
        return []
    folded = message.casefold()
    return [
        model
        for model in _ordered_models(models, message)
        if model.value.casefold() in folded or model.words.casefold() in folded
    ]


def conflicts_with_written_brand(
    written: list[Match], matches: list[Match], subject: Subject
) -> bool:
    """Whether any written model belongs to a brand other than the one named.

    One conflicting code used to be the only case (#368). Several written
    models can carry the same conflict (#384): the aggregate is filtered to
    the written brand, so it can never be that product.
    """
    if not written:
        return False
    brands = [match for match in matches if match.kind == "brand"]
    if len({match.value for match in brands}) != 1:
        return False
    brand = brands[0].value
    return any(_conflicts(model, brand, subject) for model in written)


def _conflicts(model: Match, brand_slug: str, subject: Subject) -> bool:
    """Whether every known product of `model` belongs to some other brand.

    An empty brand map keeps the brand filter: the unit fixtures build a subject
    without a catalog. A product whose brand cannot be read is not treated as a
    conflict.
    """
    if not model.product_ids:
        return False
    if not subject.brand_of and not subject.brand_names:
        return False
    found = [_brands_of(pid, subject) for pid in model.product_ids]
    if any(not brands for brands in found):
        return False
    return all(brand_slug not in brands for brands in found)


def _brands_of(product_id: int, subject: Subject) -> set[str]:
    """Brand slugs recorded for the product, else a brand name standing in its title.

    The store snapshot of 2026-10-15 has GW5K-ETA-G20 (product 6512) with no
    pa_brand; its title begins with GoodWe, and other GoodWe products publish
    that brand name. The lexicon's own brand map is left unchanged.
    """
    recorded = subject.brand_of.get(product_id)
    if recorded:
        return set(recorded)
    words = {
        normalize(word)
        for word in re.split(r"[^\w]+", subject.names.get(product_id, ""))
        if word
    }
    found: set[str] = set()
    for slug, label in subject.brand_names.items():
        if normalize(label) in words or normalize(slug) in words:
            found.add(slug)
    return found


def _catalog_label(product_ids: frozenset[int], subject: Subject) -> str:
    slugs: set[str] = set()
    for product_id in product_ids:
        slugs |= _brands_of(product_id, subject)
    if not slugs:
        return ""
    slug = next(iter(slugs)) if len(slugs) == 1 else sorted(slugs)[0]
    return subject.brand_names.get(slug) or slug


def _category_fits(
    product_ids: frozenset[int], device_class: str, subject: Subject
) -> bool:
    """Keep a category filter unless every known product is a different class.

    An empty device-class map, or a product with no class, keeps the filter.
    """
    if not product_ids or not subject.device_class:
        return True
    classes: list[str] = []
    for product_id in product_ids:
        device = subject.device_class.get(product_id)
        if not device:
            return True
        classes.append(device)
    return any(device == device_class for device in classes)


def unknown_model_codes(message: str, subject: Subject) -> tuple[str, ...]:
    """Model-like codes in `message` that the catalog does not list.

    Without a catalog (the unit fixtures) nothing here is searched. A code the
    catalog already lists is a lexicon match and is handled with the other models.
    """
    if not subject.catalog_models:
        return ()
    known = {normalize(code) for code in subject.catalog_models}
    prefixes = catalog_shapes(subject)
    found: list[str] = []
    seen: set[str] = set()
    for match in ASKED_CODE.finditer(message):
        code = match.group(0)
        key = normalize(code)
        if key in seen or key in known or len(key) < MIN_CODE:
            continue
        if not any(ch.isalpha() for ch in key) or not any(ch.isdigit() for ch in key):
            continue
        if not catalog_shaped(code, prefixes):
            continue
        seen.add(key)
        found.append(code)
    return tuple(found)


def catalog_shapes(subject: Subject) -> set[str]:
    """Leading tokens of the catalog's brands and model codes.

    A prefix is at least two characters. The shortest brand letter-run in the
    published catalog is two (GW, HS, EF; snapshot 2026-10-15, the store
    snapshot lexicon.MIN_CODE cites for the four-character code "L260"). A
    one-letter run is not a brand or a series. MIN_CODE is the full code, not
    this prefix. The shapes come from the catalog, not from a hand-written list.
    """
    prefixes: set[str] = set()
    for slug, label in subject.brand_names.items():
        for word in (slug, label):
            letters = _LEADING_LETTERS.match(word)
            # Two: shortest brand letter-run in that snapshot. Not a new cut.
            if letters and len(letters.group(0)) >= 2:
                prefixes.add(letters.group(0).casefold())
    for code in subject.catalog_models:
        parts = [part for part in _CODE_SPLIT.split(code) if part]
        if not parts:
            continue
        letters = _LEADING_LETTERS.match(parts[0])
        if letters and len(letters.group(0)) >= 2:
            prefixes.add(letters.group(0).casefold())
        if len(parts[0]) >= 2 and any(ch.isalpha() for ch in parts[0]):
            prefixes.add(parts[0].casefold())
    return prefixes


def catalog_shaped(code: str, prefixes: set[str]) -> bool:
    """Whether `code` starts with a known brand, series, or model token.

    "GW" from GW10K-ETA-G20 makes GW50K-ETA-G20 catalog-shaped. A catalog
    suffix alone does not: ORDER-2026-G20 ends in G20 and DLK-2026-001 has
    the shop prefix, and neither is a model. "ABC-123-456" matches no prefix.
    """
    parts = [part for part in _CODE_SPLIT.split(code) if part]
    if not parts:
        return False
    letters = _LEADING_LETTERS.match(parts[0])
    lead = letters.group(0).casefold() if letters else ""
    if len(lead) >= 2 and lead in prefixes:
        return True
    return len(parts[0]) >= 2 and parts[0].casefold() in prefixes


def unknown_calls(
    codes: tuple[str, ...], lang: str, subject: Subject
) -> tuple[tuple[Call, ...], tuple[NamedModel, ...]]:
    """Search each unknown code, then the closest family suffix that the budget allows.

    The suffix is a tail of the code that already occurs inside a catalog model
    (`ETA-G20` inside `GW10K-ETA-G20`). It is not an edit-distance guess: dossier
    2026-10-19 §1.1 leaves typos out of scope.
    """
    if not codes:
        return (), ()
    calls: list[Call] = []
    searched: list[str] = []
    for code in codes:
        if len(calls) >= MAX_TOOL_CALLS:
            break
        calls.append(
            Call(
                "linker/search-products",
                {"text": code, "lang": lang, "limit": SEARCH_LIMIT},
            )
        )
        searched.append(code)
    for code in searched:
        stem = _family_stem(code, subject.catalog_models)
        if stem is None or len(calls) >= MAX_TOOL_CALLS:
            continue
        calls.append(
            Call(
                "linker/search-products",
                {"text": stem, "lang": lang, "limit": SEARCH_LIMIT},
            )
        )
    notes = tuple(
        NamedModel(code=code, searched=code in searched, unknown=True) for code in codes
    )
    return tuple(calls), notes


def _family_stem(code: str, catalog: tuple[str, ...]) -> str | None:
    """The longest '-'/'/' tail of `code` that a catalog model already contains."""
    cuts = [index for index, ch in enumerate(code) if ch in "-/"]
    folded = [model.casefold() for model in catalog]
    for index in cuts:
        tail = code[index + 1 :]
        key = normalize(tail)
        if len(key) < MIN_CODE or tail.casefold() == code.casefold():
            continue
        if any(tail.casefold() in model for model in folded):
            return tail
    return None
