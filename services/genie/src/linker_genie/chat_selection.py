"""Resolve short catalogue choices from the current publication, never from rank."""

from __future__ import annotations

import re
import unicodedata
from collections.abc import Callable

from linker_genie.chat_documents import FileRequest, named
from linker_genie.chat_rating import rated_follow_up
from linker_genie.chat_tools import BRANDS, COMPARE, Desk, Json
from linker_genie.lexicon import normalize
from linker_genie.routing.contract import Call, Route
from linker_genie.source_models import ENGINEERING, codes
from linker_genie.storeapi import VocabularyError

type Actions = list[tuple[Callable[..., Json], Json]]

_DASHES = re.compile(r"[‐‑‒–—−]")
_COMPARING = re.compile(r"^(?:compare|vergleiche(?:n sie)?)\s+")
_VERSUS = re.compile(r"\s+(?:vs\.?|versus)\s+")
_ORDINALS = (
    ("1", "first", "erste"),
    ("2", "second", "zweite"),
    ("3", "third", "dritte"),
    ("4", "fourth", "vierte"),
)
_BRAND_QUESTION = re.compile(
    r"(?:(?:which|what) )?inverter brands?(?: can i compare| do you (?:offer|carry|have)| are available)?"
    r"|(?:welche )?(?:wechselrichter[ -]?marken|marken für wechselrichter)"
    r"(?: kann ich vergleichen| haben sie| gibt es| bieten sie an)?"
)


def _fold(text: str) -> str:
    text = _DASHES.sub("-", unicodedata.normalize("NFKC", text).casefold())
    return re.sub(r"(?<=\d),(?=\d)", ".", text)


def _key(text: str) -> str:
    # Retain significant decimal points, plus signs and slashes in model numbers.
    return re.sub(r"[-\s]+", "", _fold(text))


def _matches(products: dict[int, Json], text: str) -> set[int]:
    key = _key(text)
    return {
        pid
        for pid, row in products.items()
        for name in (row.get("model"), row.get("sku"))
        if name and key in {_key(name), _key((row.get("brand") or "") + name)}
    }


def _uncertain(desk: Desk) -> Actions:
    desk.correction = Route(
        "clarify",
        answer=desk.wording(
            "I can’t confirm that exact model number. Please check the number on the nameplate.",
            "Ich kann die angegebene Modellnummer nicht bestätigen. Bitte prüfen Sie die Nummer auf dem Typenschild.",
        ),
    )
    return []


def mentioned_product(desk: Desk) -> int | None:
    """Resolve explicit product references before borrowing the current page."""
    text = _fold(desk.question)
    products = desk.permission.catalogue_for(desk.lang)
    owners = {
        pid
        for pid, row in products.items()
        for field in ("model", "sku")
        if row.get(field) and named(_fold(row[field]), text)
    }
    # An unrecognized variant must not collapse into a shorter name or a
    # second, known product in the same sentence. Ignore electrical units.
    for code in codes(text):
        if ENGINEERING.fullmatch(code):
            continue
        matches = _matches(products, code) if named(code, text) else set()
        if not matches:
            if "-" in code or re.match(r"[a-z]+\d", code):
                _uncertain(desk)
                return None
            continue
        owners.update(matches)
    if len(owners) > 1:
        _uncertain(desk)
        return None
    selected = next(iter(owners), None)
    page_id = (
        desk.permission.canonical(desk.page.product_id)
        if desk.page.product_id
        else None
    )
    target = selected or page_id
    if not target or target not in products:
        _uncertain(desk)
        return None
    # The visitor may name a different brand without a model. In that case
    # neither the current page nor a top-selling product is an exact match.
    brand = str(products[target].get("brand") or "").casefold()
    brands = BRANDS | {
        str(row["brand"]).casefold() for row in products.values() if row.get("brand")
    }
    # German compounds may join the manufacturer to the device name.
    # Keep this less restrictive boundary separate from exact model matching.
    if any(
        other != brand
        and re.search(
            rf"(?<!\w){re.escape(other)}(?:wechselrichter|speicher|inverters?)?(?!\w)",
            text,
        )
        for other in brands
    ):
        _uncertain(desk)
        return None
    return selected


def _directory(desk: Desk, products: dict[int, Json]) -> Actions:
    try:
        classes = desk.vocabulary.get(desk.permission).device_class
    except VocabularyError:
        classes = {}
    brands = sorted(
        {
            row["brand"]
            for pid, row in products.items()
            if row.get("brand") and classes.get(pid) == "inverters"
        },
        key=str.casefold,
    )
    if not brands:
        answer = desk.wording(
            "I couldn’t verify the inverter brands. Which model are you looking for?",
            "Ich konnte die Wechselrichtermarken nicht bestätigen. Welches Modell suchen Sie?",
        )
    else:
        names = ", ".join(brands)
        answer = desk.wording(
            f"Our inverter brands include {names}. Enter the brand followed by ‘inverters’ to see models, or enter two model numbers separated by ‘vs’.",
            f"Wir führen Wechselrichter von {names}. Geben Sie den Markennamen gefolgt von „Wechselrichter“ ein, um Modelle zu sehen. Für einen Vergleich trennen Sie zwei Modellnummern mit „vs“.",
        )
    desk.correction = Route("scripted", answer=answer)
    return []


def _search(desk: Desk, **filters: str) -> Actions:
    if "brand" in filters and desk.selection_ids is None:
        desk.selection_ids = frozenset(
            pid
            for pid, row in desk.permission.catalogue_for(desk.lang).items()
            if (row.get("brand") or "").casefold() == filters["brand"]
        )
    desk.correction = Route("products", (Call("linker/search-products", filters),))
    return [(desk.search_ci_products, {"query": desk.question})]


def _series(
    desk: Desk, products: dict[int, Json], term: str, brand: str
) -> Actions | None:
    name = re.sub(r"^series? |[ -]series?$", "", term)
    if not re.fullmatch(r"[a-z0-9]+(?:-[a-z0-9]+)*", name):
        return None
    candidates = {
        pid: p
        for pid, p in products.items()
        if not brand or (p.get("brand") or "").casefold() == brand
    }
    # A shared printed stem such as CHS2 can be narrower than the store's
    # commercial taxonomy. Search it by text and reject any non-member.
    members = {
        pid
        for pid, p in candidates.items()
        if "-" not in name
        and re.search(r"\d", name)
        and (p.get("model") or "").casefold().startswith(name + "-")
    }
    if not members:
        if name == term and not any(
            name in (p.get("model") or "").casefold().split("-")
            for p in candidates.values()
        ):
            return None
        try:
            words = desk.vocabulary.get(desk.permission)
        except VocabularyError:
            return _uncertain(desk)
        members = {
            pid
            for entry in words.lookup(normalize(name))
            if entry.kind == "series"
            for pid in words.series_members.get(entry.value, set())
            if pid in candidates
        }
    if not members:
        return None
    desk.selection_ids = frozenset(members)
    filters = {"brand": brand} if brand else {}
    return _search(desk, text=name, **filters)


_COMPARE_CHIPS = {option.casefold() for option in COMPARE.values()} | {
    "compare these systems",
    "diese systeme vergleichen",
}
# Match the whole request. A named model, document or technical qualifier
# belongs to its own resolver, even when the question starts with "compare".
_COMPARE_REQUEST = re.compile(
    r"(?:(?:(?:can|could) you )?(?:please )?compare|what(?:'s| is) the difference between|"
    r"(?:bitte )?vergleiche(?:n sie)?(?: bitte)?|was ist der unterschied zwischen) (.+)"
    r"|(?:bitte )?(.+?) (?:bitte )?vergleichen"
)
_COUNTS = {
    "two": 2,
    "both": 2,
    "beide": 2,
    "beiden": 2,
    "zwei": 2,
    "three": 3,
    "drei": 3,
    "four": 4,
    "vier": 4,
}
_ITEMS = r"(?:models|products|systems|devices|modellen?|produkten?|systemen?|geräten?)"
_COLUMNS = re.compile(
    r"these|those|them|diese|sie|"
    r"(?:(?:the|these|those|die|den|diese|diesen) )?"
    r"(?:selected |ausgewählten )?"
    rf"(?:({'|'.join(_COUNTS)}|[0-9])(?: {_ITEMS})?|{_ITEMS})"
)


def comparison_columns(desk: Desk, current: object) -> list[int] | None:
    """None leaves the question untouched. An empty list asks for a selection."""
    text = desk.question.strip().casefold()
    if current is None or desk.page.type != "other":
        return desk.previous_ids() if text in _COMPARE_CHIPS else None

    request = _COMPARE_REQUEST.fullmatch(" ".join(text.rstrip("?.! ").split()))
    if not request:
        return None
    match = _COLUMNS.fullmatch(request[1] or request[2])
    if not match:
        return None
    if not isinstance(current, list) or not 2 <= len(current) <= 4:
        return []
    count = match[1]
    if count and count != str(len(current)) and _COUNTS.get(count) != len(current):
        return []
    published = desk.permission.catalogue_for(desk.lang)
    if not all(type(pid) is int and pid in published for pid in current):
        return []
    return current if len(set(current)) == len(current) else []


def _compare(desk: Desk, products: dict[int, Json], text: str) -> Actions | None:
    plain = _COMPARING.sub("", text)
    parts = _VERSUS.split(plain)
    if len(parts) == 1 and plain != text:
        parts = re.split(r"\s+(?:and|und|mit|with)\s+|,\s*", plain)
    if len(parts) < 2:
        return None
    owners = [_matches(products, part) for part in parts]
    if not all(len(choices) == 1 for choices in owners):
        if all(
            ids or re.fullmatch(r"(?:\S+ )?[a-z]+\d[\w./+\-]*", part)
            for ids, part in zip(owners, parts, strict=True)
        ):
            return _uncertain(desk)
        return None
    ids = [choices.pop() for choices in owners]
    if not 2 <= len(set(ids)) == len(ids) <= 4:
        return _uncertain(desk)
    return [(desk.compare_ci_products, {"product_ids": ids})]


def _compare_prompt(text: str) -> bool:
    return _fold(text).strip().rstrip(".").strip() in {
        "compare with",
        "vergleichen mit",
    }


def _product_prompt(
    desk: Desk, products: dict[int, Json], query: str
) -> Actions | None:
    if not desk.page.product_id:
        return None
    compare = _compare_prompt(query)
    if not compare and query not in {"documents", "unterlagen"}:
        return None
    pid = desk.permission.canonical(desk.page.product_id)
    if not pid or pid not in products or not products[pid].get("model"):
        return _uncertain(desk)
    model = products[pid]["model"]
    if compare:
        desk.correction = Route(
            "clarify",
            answer=desk.wording(
                f"Which model would you like to compare with {model}?",
                f"Mit welchem Modell möchten Sie {model} vergleichen?",
            ),
        )
        return [(desk.search_ci_products, {"product_id": pid})]
    request = FileRequest(pid, model, ("datasheet", "manual"))
    desk.file_request = request
    return [
        (
            desk.check_compatibility_and_docs,
            {"product_ids": [pid], "query": request.query(desk.lang)},
        )
    ]


def _comparison_origin(desk: Desk) -> int | None:
    if len(desk.history) < 2 or desk.history[-2].get("role") != "user":
        return None
    parts = desk.history[-2].get("parts", [])
    if len(parts) != 1 or not _compare_prompt(parts[0].get("text", "")):
        return None
    previous = desk.previous_ids()
    return desk.permission.canonical(previous[0]) if len(previous) == 1 else None


def selection(desk: Desk) -> Actions | None:
    """None leaves full questions, lists, engineering and document requests untouched."""
    raw = desk.question.strip()
    if not raw or "\n" in raw or len(raw) > 480:
        return None
    query = _fold(raw).rstrip("?.! ")
    products = desk.permission.catalogue_for(desk.lang)
    if rating := rated_follow_up(desk, products):
        desk.correction = rating
        return []
    if (prompt := _product_prompt(desk, products, query)) is not None:
        return prompt
    if _BRAND_QUESTION.fullmatch(query):
        return _directory(desk, products)
    if (compare := _compare(desk, products, query)) is not None:
        return compare
    owners = _matches(products, query)
    if owners:
        if len(owners) != 1:
            return _uncertain(desk)
        selected = owners.pop()
        if first := _comparison_origin(desk):
            if first not in products or first == selected:
                return _uncertain(desk)
            return [(desk.compare_ci_products, {"product_ids": [first, selected]})]
        return [(desk.search_ci_products, {"product_id": selected})]
    option = re.fullmatch(
        r"(?:(?:the|das|die|der) )?(\w+)(?: one| model| modell)?", query
    )
    if option and desk.history:
        for i, words in enumerate(_ORDINALS):
            if option[1] in words:
                ids = desk.previous_ids()
                if i < len(ids):
                    return [(desk.search_ci_products, {"product_id": ids[i]})]
                return _uncertain(desk)
    brands = {(p.get("brand") or "").casefold() for p in products.values()} - {""}
    if query in brands:
        return _search(desk, brand=query)
    brand = next(
        (
            b
            for b in sorted(brands, key=len, reverse=True)
            if query.startswith((b + " ", b + "-"))
        ),
        "",
    )
    term = query[len(brand) :].lstrip(" -")
    if query.startswith("dlk-") or (brand and _matches(products, term)):
        return _uncertain(desk)
    if brand and term in {"inverters", "inverter", "wechselrichter"}:
        return _search(desk, brand=brand, device_class="inverters")
    if (series := _series(desk, products, term, brand)) is not None:
        return series
    # A complete but unrecognized product code must not select the current page.
    if re.fullmatch(r"[a-z]+\d[\w./+\-]*", term) and "-" in term:
        return _uncertain(desk)
    return None
