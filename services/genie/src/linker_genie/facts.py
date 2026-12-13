"""Facts collected from this turn's tool results, keyed for hydration and checks.

A fact ID is a stable string the model may put in `{fact:ID}` and in `refs`.
Product IDs come from search-products / get-product / compare-products.
Chunk IDs come from search-knowledge, and so do the figures of each chunk
(`CHUNK_ID.nK`, `figures.tag`).
"""

from __future__ import annotations

import re
from dataclasses import replace
from typing import TYPE_CHECKING, Any

from linker_genie.figures import swap_decimals
from linker_genie.fixed_answers import LOGIN_REQUIRED
from linker_genie.knowledge_facts import collect_knowledge, knowledge_qualifications
from linker_genie.stock import phrase
from linker_genie.tools import READ_ATTACHMENT, READ_PAGE, READ_PLANNING, READ_SOLUTION
from linker_genie.turn_facts import (
    Document,
    DocumentEvidence,
    Fact,
    Qualification,
    TurnFacts,
    merge,
)
from linker_genie.warranty_scope import policy_document_is

if TYPE_CHECKING:
    from linker_genie.routing.contract import Route


__all__ = [
    "Document",
    "DocumentEvidence",
    "Fact",
    "Qualification",
    "TurnFacts",
    "merge",
    "knowledge_qualifications",
    "collect",
    "RELEASED_VERDICTS",
    "pairing_entries",
    "released_ids",
    "pairing_sets_in_search",
    "released_pair",
    "pairing_card_sets",
    "single_released_check",
    "checked_condition_refs",
    "checked_backup_refs",
    "StockRow",
    "stock_rows",
]


def collect(
    name: str, payload: Any, locale: str = "en", *, evidence_owner: int | None = None
) -> TurnFacts:
    """Facts and IDs from one ability JSON body, in the turn's language.

    The compatibility contract writes its conditions in pairs (`{en, de}`,
    data/compatibility.json), and a German turn must read the German side:
    a condition a placeholder hydrates into the answer is customer-visible
    text, and an English sentence in a German answer fails the row the way
    `german_is_clean` fails a fallback line (R6-de, measured 2026-10-11).
    `locale` is the answer language: the question's language when that
    question is clearly one language, otherwise the page. It is not always
    the request locale. The abilities return both sides and the choice
    belongs to the turn.
    """
    if isinstance(payload, dict) and name.endswith("search-knowledge"):
        return collect_knowledge(payload, locale)[1]
    gathered = TurnFacts()
    if not isinstance(payload, dict):
        return gathered
    if name.endswith("search-products"):
        _from_search(gathered, payload, locale)
    elif name.endswith("get-product"):
        _from_product(gathered, payload, locale, evidence_owner)
    elif name.endswith("compare-products"):
        _from_compare(gathered, payload)
    elif name.endswith("check-compatibility"):
        _from_compatibility(gathered, payload, locale)
    elif name.endswith("size-hint"):
        _from_size_hint(gathered, payload)
    elif name.endswith("inquiry-status"):
        _from_inquiry(gathered, payload, locale)
    elif name.endswith("handoff-team"):
        _from_handoff(gathered, payload, locale)
    elif name == READ_PAGE:
        _from_page(gathered, payload)
    elif name == READ_SOLUTION:
        _from_solution(gathered, payload)
    elif name == READ_PLANNING:
        if "error" not in payload:
            gathered.add(
                Fact(
                    id="planning",
                    value=str(payload.get("title") or ""),
                    source="read-planning-project",
                )
            )
            if isinstance(payload.get("text"), str):
                gathered.add(
                    Fact(
                        id="planning.text",
                        value=payload["text"],
                        source="read-planning-project",
                    )
                )
            for figure, value in payload.get("figures", {}).items():
                if isinstance(figure, str) and isinstance(value, str):
                    gathered.add(
                        Fact(id=figure, value=value, source="read-planning-project")
                    )
            if isinstance(payload.get("workspace_url"), str):
                gathered.add(
                    Fact(
                        id="planning.url",
                        value=payload["workspace_url"],
                        source="read-planning-project",
                    )
                )
    elif name == READ_ATTACHMENT:
        _from_attachment(gathered, payload, locale)
    return gathered


# Verdicts a pairing tool cleared for a card. `_from_search` qualifies those
# batteries, and the card fill (#376) lists the same ones: one vocabulary.
RELEASED_VERDICTS = frozenset({"released", "released_with_accessory"})


def _as_product_id(value: Any) -> int | None:
    if isinstance(value, int) and value >= 1:
        return value
    return None


def pairing_entries(item: dict[str, Any]) -> list[dict[str, Any]] | None:
    """The pairings on one qualified product, or None when the row has none.

    An empty list is not a pairing row. check-compatibility is a different
    tool and does not arrive as a `pairings` list.
    """
    pairings = item.get("pairings")
    if not isinstance(pairings, list) or not pairings:
        return None
    return [entry for entry in pairings if isinstance(entry, dict)]


def released_ids(item: dict[str, Any]) -> list[int] | None:
    """The searched product, then each battery `RELEASED_VERDICTS` cleared.

    Order is the tool's. None when `item` is not a pairing row. An id already
    listed is not repeated.
    """
    entries = pairing_entries(item)
    if entries is None:
        return None
    ids: list[int] = []
    product_id = _as_product_id(item.get("product_id"))
    if product_id is not None:
        ids.append(product_id)
    for entry in entries:
        if entry.get("verdict") not in RELEASED_VERDICTS:
            continue
        paired = _as_product_id(entry.get("product_id"))
        if paired is not None and paired not in ids:
            ids.append(paired)
    return ids or None


def pairing_sets_in_search(payload: dict[str, Any]) -> list[list[int]]:
    """One released-id list per qualified row that carries pairings."""
    sets: list[list[int]] = []
    for item in payload.get("qualified") or []:
        if not isinstance(item, dict):
            continue
        ids = released_ids(item)
        if ids:
            sets.append(ids)
    return sets


def released_pair(call: dict[str, Any]) -> list[int] | None:
    """The two products of one released check-compatibility call, argument order.

    None when the call is not that tool, or the verdict is not a released one.
    A pair that was not released is not a card set to fill.
    """
    name = str(call.get("name") or "")
    if not name.endswith("check-compatibility"):
        return None
    result = call.get("result")
    if not isinstance(result, dict) or result.get("verdict") not in RELEASED_VERDICTS:
        return None
    arguments = call.get("arguments")
    if not isinstance(arguments, dict):
        return None
    inverter = _as_product_id(arguments.get("inverter_id"))
    battery = _as_product_id(arguments.get("battery_id"))
    if inverter is not None and battery is not None and inverter != battery:
        return [inverter, battery]
    raw = arguments.get("product_ids")
    if not isinstance(raw, list) or len(raw) != 2:
        return None
    first = _as_product_id(raw[0])
    second = _as_product_id(raw[1])
    if first is None or second is None or first == second:
        return None
    return [first, second]


def pairing_card_sets(
    facts: TurnFacts, *, search_only: bool = False
) -> list[list[int]]:
    """Each independent pairing set in this turn's tool calls, in call order.

    One search-products row with a pairings list is one set. One released
    check-compatibility call is one set. Card fill uses this only when the
    list holds a single set: two sets are two answers and are not merged.
    """
    sets: list[list[int]] = []
    first_pairing_search = True
    battery: int | None = None
    for call in facts.tool_calls:
        if not isinstance(call, dict):
            continue
        name = str(call.get("name") or "")
        if name.endswith("search-products"):
            result = call.get("result")
            if isinstance(result, dict):
                arguments = call.get("arguments", {})
                if first_pairing_search and arguments.get("with_pairings"):
                    first_pairing_search = False
                    rows = result.get("qualified", [])
                    if (
                        arguments.get("device_class")
                        in ("home-storage", "battery-systems")
                        and arguments.get("limit") == 1
                        and len(rows) == 1
                        and rows[0].get("pairings") == []
                    ):
                        battery = _as_product_id(rows[0].get("product_id"))
                for ids in pairing_sets_in_search(result):
                    if battery is None:
                        sets.append(ids)
                    elif battery in ids[1:]:
                        # An inverter found through the datasheet family must release
                        # the original battery. Its other partners stay in the tool record.
                        sets.append([ids[0], battery])
            continue
        pair = released_pair(call)
        if (
            not search_only
            and pair is not None
            and (battery is None or battery in pair)
        ):
            sets.append(pair)
    return sets


def single_released_check(facts: TurnFacts) -> list[int] | None:
    """Unindexed condition refs belong to one exact check, never a mix of pairs."""
    checks = [
        call
        for call in facts.tool_calls
        if call["name"] == "linker/check-compatibility"
    ]
    if len(checks) != 1:
        return None
    ids = released_pair(checks[0])
    return ids if ids and pairing_card_sets(facts) == [ids] else None


def checked_condition_refs(facts: TurnFacts) -> list[str]:
    """Condition facts of the pair check, in the tool's order.

    `compat.condition.0` is that check. `compat.condition.3612.0` is a battery
    on a search-products pairing row and is a different answer.
    """
    found: list[tuple[int, str]] = []
    for fact_id in facts.facts:
        head, _, tail = fact_id.rpartition(".")
        if head == "compat.condition" and tail.isdigit():
            found.append((int(tail), fact_id))
    return [fact_id for _, fact_id in sorted(found)]


def checked_backup_refs(facts: TurnFacts, route: Route | None) -> list[str]:
    """The named inverter's sourced backup conditions requested alongside an exact pair."""
    if (
        route is None
        or route.name != "pairing"
        or not any(call.ability == "linker/check-compatibility" for call in route.calls)
    ):
        return []
    for call in route.calls:
        if (
            call.ability == "linker/get-product"
            and call.arguments.get("requirement_kind") == "backup"
        ):
            prefix = f"p{call.arguments['product_id']}.requirement.backup."
            return [ref for ref in facts.supporting_documents if ref.startswith(prefix)]
    return []


def _from_search(gathered: TurnFacts, payload: dict[str, Any], locale: str) -> None:
    for item in payload.get("qualified") or []:
        if not isinstance(item, dict):
            continue
        product_id = item.get("product_id")
        if not isinstance(product_id, int):
            continue
        gathered.product_ids.add(product_id)
        gathered.qualified_ids.add(product_id)
        raw_facts = item.get("facts")
        facts = raw_facts if isinstance(raw_facts, dict) else {}
        _add_selection_facts(gathered, product_id, facts)
        _add_commerce(
            gathered,
            product_id,
            item.get("commerce"),
            "search-products",
            locale,
            item,
        )
        # The pairings the tool itself annotated on this inverter: the battery
        # ids become citable, a released verdict qualifies the battery for
        # cards (the tool cleared it — same rank as search qualification),
        # and verdict plus conditions become placeholder-able facts. The row
        # and the verdict set are `pairing_entries` / `RELEASED_VERDICTS`, the
        # same ones the card fill reads.
        for pairing in pairing_entries(item) or []:
            paired_id = _as_product_id(pairing.get("product_id"))
            if paired_id is None:
                continue
            gathered.product_ids.add(paired_id)
            verdict = pairing.get("verdict")
            if verdict in RELEASED_VERDICTS:
                gathered.qualified_ids.add(paired_id)
            if isinstance(verdict, str) and verdict:
                gathered.add(
                    Fact(
                        id=f"compat.verdict.{paired_id}",
                        value=verdict,
                        source="search-products",
                    )
                )
            for condition_index, condition in enumerate(
                pairing.get("conditions") or []
            ):
                text = _condition_text(condition, locale)
                if text:
                    gathered.add(
                        Fact(
                            id=f"compat.condition.{paired_id}.{condition_index}",
                            value=text,
                            source="search-products",
                        )
                    )
            for document_index, document in enumerate(pairing.get("documents") or []):
                if not isinstance(document, dict):
                    continue
                url = document.get("url")
                if not isinstance(url, str) or not url:
                    continue
                page = document.get("page")
                value = f"{url} · p.{page}" if isinstance(page, int) else url
                fact_id = f"compat.document.{paired_id}.{document_index}"
                gathered.add(Fact(id=fact_id, value=value, source="search-products"))
                gathered.documents[fact_id] = _compat_document(document, url, page)
    extreme = payload.get("extreme")
    if isinstance(extreme, dict):
        # The ability's aggregate (#368). The model names this product; grounding
        # refuses a different card. A hidden price records no winner.
        product_id = extreme.get("product_id")
        if extreme.get("applied") is True and isinstance(product_id, int):
            gathered.add(
                Fact(
                    id="search.extreme_product_id",
                    value=str(product_id),
                    source="search-products",
                )
            )
            model = extreme.get("model")
            if isinstance(model, str) and model:
                gathered.add(
                    Fact(
                        id="search.extreme_model",
                        value=model,
                        source="search-products",
                    )
                )
        elif extreme.get("reason") == "price_hidden":
            gathered.add(
                Fact(
                    id="search.extreme_price_hidden",
                    value="1",
                    source="search-products",
                )
            )
    unknown = payload.get("unknown_fields")
    if isinstance(unknown, list):
        gathered.unknown_fields = [str(item) for item in unknown]


def _from_product(
    gathered: TurnFacts,
    payload: dict[str, Any],
    locale: str,
    evidence_owner: int | None,
) -> None:
    product_id = payload.get("product_id")
    if isinstance(product_id, int) and product_id > 0:
        gathered.product_ids.add(product_id)
        raw_facts = payload.get("facts")
        facts = raw_facts if isinstance(raw_facts, dict) else {}
        _add_selection_facts(gathered, product_id, facts)
        for index, requirement in enumerate(payload.get("requirements", [])):
            if requirement["inverter_product_id"] == (evidence_owner or product_id):
                _add_requirement(gathered, product_id, index, requirement, locale)
        raw_figures = payload.get("figures")
        documents = payload.get("documents") or []
        if isinstance(raw_figures, dict):
            _add_figures(
                gathered,
                product_id,
                raw_figures,
                documents,
                locale,
                evidence_owner or product_id,
                payload.get("model") or payload.get("title"),
            )
        _add_commerce(
            gathered,
            product_id,
            payload.get("commerce"),
            "get-product",
            locale,
            payload,
        )
        # The product's hosted documents (datasheet, manual): linkable as
        # document blocks `pID.document.N`, never as a URL in the text (#233).
        for index, document in enumerate(documents):
            if not isinstance(document, dict):
                continue
            url = document.get("url")
            if isinstance(url, str) and url:
                warranty = policy_document_is(document, "warranty")
                gathered.documents[f"p{product_id}.document.{index}"] = _document(
                    document,
                    url,
                    document.get("page"),
                    evidence=(
                        DocumentEvidence.read(document, evidence_owner or product_id)
                        if (document.get("type") == "certificate" or warranty)
                        and (evidence_owner or product_id)
                        in document.get("product_ids", [])
                        else None
                    ),
                    warranty_language=document.get("lang", "") if warranty else "",
                )


def _add_requirement(
    gathered: TurnFacts, product_id: int, index: int, row: dict[str, Any], locale: str
) -> None:
    """Keep a Woo requirement's conditions, operating scope and bound pages together."""
    kind = row["kind"]
    fact_id = f"p{product_id}.requirement.{kind}.{index}"
    german = locale.startswith("de")
    conditions = [item.get("de" if german else "en") for item in row["conditions"]]
    if not conditions or not all(isinstance(text, str) and text for text in conditions):
        return
    value = " ".join(conditions)
    scope = row.get("applicability")
    if scope:
        modes = {
            "backup": ("Backup operation", "Ersatzstrombetrieb"),
            "grid_connected": ("Grid operation", "Netzbetrieb"),
        }
        topologies = {
            "single_converter": ("single inverter", "ein Wechselrichter"),
            "parallel_group": (
                "parallel inverters",
                "parallel geschaltete Wechselrichter",
            ),
        }
        mode = modes.get(scope["operating_mode"])
        topology = topologies.get(scope["topology"])
        if not mode or not topology:
            return
        terms = [topology[german]]
        if network := scope.get("control_network"):
            terms.append(network.upper())
        if controller := scope.get("controller_product_id"):
            model = next(
                (
                    part["model"]
                    for part in row["accessories"]
                    if part["product_id"] == controller
                ),
                None,
            )
            if not model:
                return
            terms.append(model)
        value = f"{mode[german]} ({', '.join(terms)})\n\n{value}"
    sources = {}
    for number, document in enumerate(row["documents"]):
        evidence = DocumentEvidence.read(document, document.get("product_id"))
        page = document.get("page")
        url = document.get("url")
        if (
            evidence is None
            or not isinstance(url, str)
            or not url
            or type(page) is not int
            or page < 1
        ):
            return
        sources[f"{fact_id}.source.{number}"] = _document(
            document, url, page, evidence=evidence
        )
    if sources:
        gathered.documents.update(sources)
        gathered.add(Fact(id=fact_id, value=value, source="product-requirement"))
        gathered.supporting_documents[fact_id] = tuple(sources)


# One product this turn can state stock for: its id, then the flag.
StockRow = tuple[int, bool]


def stock_rows(facts: TurnFacts) -> list[StockRow] | None:
    """Product ids and stock flags this turn can state, or None.

    Qualified ids win. Otherwise the products that carry a real flag.
    A missing flag is not false. `ProductCommerce::hidden` is not an
    out-of-stock product: the row has no title, URL or SKU.
    """
    chosen = sorted(facts.qualified_ids)
    if not chosen:
        chosen = sorted(facts.stock_flags)
    if not chosen:
        return None
    rows: list[StockRow] = []
    for product_id in chosen:
        flag = facts.stock_flags.get(product_id)
        if not isinstance(flag, bool):
            return None
        rows.append((product_id, flag))
    return rows


def _real_product(record: dict[str, Any]) -> bool:
    """Whether this tool row is a product that exists.

    A published product has a title, a URL or a SKU (search-products' card,
    get-product's record). get-product's empty record, the one that carries
    `ProductCommerce::hidden`, has none of them. `price_line` is the page's
    price sentence, not this marker.
    """
    for key in ("title", "url", "sku"):
        value = record.get(key)
        if isinstance(value, str) and value.strip():
            return True
    return False


def _stock_flag(commerce: Any, real: bool) -> bool | None:
    """The stock flag of a real product, or None."""
    if not real or not isinstance(commerce, dict):
        return None
    flag = commerce.get("in_stock")
    if isinstance(flag, bool):
        return flag
    return None


def _add_commerce(
    gathered: TurnFacts,
    product_id: int,
    raw: Any,
    source: str,
    locale: str,
    record: dict[str, Any],
) -> None:
    """The product's commerce object for this customer (#242).

    The price stays a fact (`pID.price`) only so the quality check can tell a
    price the site let this turn see (`quality/citations.py`): the model never
    writes it (ground.py), the product card shows it (prices.fill). The stock
    flag becomes `pID.stock` as the page's status sentence (#415), and only
    for a real product (`_real_product`).
    """
    if not isinstance(raw, dict):
        return
    gathered.commerce[product_id] = raw
    if raw.get("price_visible") and raw.get("price") not in (None, ""):
        gathered.add(
            Fact(id=f"p{product_id}.price", value=str(raw["price"]), source=source)
        )
    flag = _stock_flag(raw, _real_product(record))
    if flag is None:
        return
    gathered.stock_flags[product_id] = flag
    gathered.add(
        Fact(
            id=f"p{product_id}.stock",
            value=phrase(locale, flag),
            source=source,
        )
    )


def _from_compare(gathered: TurnFacts, payload: dict[str, Any]) -> None:
    for item in payload.get("products") or []:
        if isinstance(item, dict) and isinstance(item.get("product_id"), int):
            gathered.product_ids.add(item["product_id"])
            raw_facts = item.get("facts")
            facts = raw_facts if isinstance(raw_facts, dict) else {}
            _add_selection_facts(gathered, item["product_id"], facts)


def _from_compatibility(
    gathered: TurnFacts, payload: dict[str, Any], locale: str = "en"
) -> None:
    verdict = payload.get("verdict")
    if isinstance(verdict, str) and verdict:
        gathered.add(
            Fact(id="compat.verdict", value=verdict, source="check-compatibility")
        )
    # Conditions carry numbers (module counts, voltage windows); they become
    # placeholder-able facts, otherwise the model quotes digits raw.
    for index, condition in enumerate(payload.get("conditions") or []):
        text = _condition_text(condition, locale)
        if text:
            gathered.add(
                Fact(
                    id=f"compat.condition.{index}",
                    value=text,
                    source="check-compatibility",
                )
            )
    # Documents become placeholder-able facts: a hosted URL in plain text
    # would leak its digits past the no-numbers check.
    for index, document in enumerate(payload.get("documents") or []):
        if not isinstance(document, dict):
            continue
        url = document.get("url")
        if not isinstance(url, str) or not url:
            continue
        page = document.get("page")
        value = f"{url} · p.{page}" if isinstance(page, int) else url
        fact_id = f"compat.document.{index}"
        gathered.add(Fact(id=fact_id, value=value, source="check-compatibility"))
        gathered.documents[fact_id] = _compat_document(document, url, page)


def _from_size_hint(gathered: TurnFacts, payload: dict[str, Any]) -> None:
    url = payload.get("configurator_url")
    if isinstance(url, str) and url:
        gathered.add(Fact(id="size.configurator_url", value=url, source="size-hint"))


def _from_page(gathered: TurnFacts, payload: dict[str, Any]) -> None:
    """The page the customer is on (`page.py`, #234): the ref `page`, its text and
    figures (`page.nK`), and a solution draft's products.

    The products of a draft are this turn's products, so the answer may show them as
    cards (ground.py: card IDs ⊆ this turn's tool results).
    """
    gathered.add(
        Fact(id="page", value=str(payload.get("title") or ""), source="read-page")
    )
    text = payload.get("text")
    if isinstance(text, str) and text:
        gathered.add(Fact(id="page.text", value=text, source="read-page"))
    figures = payload.get("figures")
    for figure, value in (figures if isinstance(figures, dict) else {}).items():
        if isinstance(figure, str) and isinstance(value, str) and value:
            gathered.add(Fact(id=figure, value=value, source="read-page"))
    for item in payload.get("products") or []:
        if isinstance(item, dict) and isinstance(item.get("product_id"), int):
            gathered.product_ids.add(item["product_id"])
            # The cart quantity, so `{fact:PRODUCTID.quantity}` hydrates. The
            # page figure (`page.nK`) is the citation the model is already told
            # to use; this is the same number, not a guess of 1.
            quantity = item.get("quantity")
            if isinstance(quantity, int) and quantity >= 0:
                gathered.add(
                    Fact(
                        id=f"p{item['product_id']}.quantity",
                        value=str(quantity),
                        source="read-page",
                    )
                )


def _from_solution(gathered: TurnFacts, payload: dict[str, Any]) -> None:
    """The saved solution the customer asks about (`solution.py`, #496): the ref
    `solution`, its text and figures (`solution.nK`), and the saved products.

    The products of the saved solution are this turn's products, so the answer may
    show them as cards (ground.py: card IDs ⊆ this turn's tool results). A refused
    login (`{"error": "login_required"}`) is not a solution: no fact, no products.
    """
    if payload.get("error") == "login_required":
        return
    gathered.add(
        Fact(
            id="solution",
            value=str(payload.get("title") or ""),
            source="read-solution",
        )
    )
    text = payload.get("text")
    if isinstance(text, str) and text:
        gathered.add(Fact(id="solution.text", value=text, source="read-solution"))
    figures = payload.get("figures")
    for figure, value in (figures if isinstance(figures, dict) else {}).items():
        if isinstance(figure, str) and isinstance(value, str) and value:
            gathered.add(Fact(id=figure, value=value, source="read-solution"))
    for item in payload.get("products") or []:
        if isinstance(item, dict) and isinstance(item.get("product_id"), int):
            gathered.product_ids.add(item["product_id"])


def _from_attachment(gathered: TurnFacts, payload: dict[str, Any], locale: str) -> None:
    """A file the customer attached (`attachments.py`, #236): the ref `attN` (its
    name), its text and its figures (`attN.nK`), as a page's are.

    The text is the customer's file read by deepseek-flash or from the PDF's text
    layer: an answer may cite it and state its figures, and only those. A figure is
    written with the turn's decimal mark (`figures.swap_decimals`; "bei 12.5" in a
    German answer, review round 1 of PR #309, item 9).
    """
    reading_id = payload.get("id")
    if not isinstance(reading_id, str) or not reading_id:
        return
    gathered.add(
        Fact(
            id=reading_id,
            value=str(payload.get("name") or ""),
            source="read-attachment",
        )
    )
    text = payload.get("text")
    if isinstance(text, str) and text:
        gathered.add(
            Fact(id=f"{reading_id}.text", value=text, source="read-attachment")
        )
    figures = payload.get("figures")
    # "" when the reading wrote no decimal number: its separators are thousands
    # marks, and swapping them blind would misplace the decimal (figures.py).
    mark = str(payload.get("decimal") or "")
    for figure, value in (figures if isinstance(figures, dict) else {}).items():
        if isinstance(figure, str) and isinstance(value, str) and value:
            gathered.add(
                Fact(
                    id=figure,
                    value=swap_decimals(value, mark, locale),
                    source="read-attachment",
                )
            )


def _from_inquiry(
    gathered: TurnFacts, payload: dict[str, Any], locale: str = "en"
) -> None:
    if payload.get("error") == "login_required":
        gathered.add(
            Fact(
                id="inquiry.login_required",
                value="login_required",
                source="inquiry-status",
            )
        )
        side = "de" if locale.startswith("de") else "en"
        gathered.add(
            Fact(
                id="inquiry.login", value=LOGIN_REQUIRED[side], source="inquiry-status"
            )
        )
        return
    for item in payload.get("inquiries") or []:
        if not isinstance(item, dict):
            continue
        inquiry_id = item.get("id")
        status = item.get("status")
        if isinstance(inquiry_id, int) and isinstance(status, str):
            gathered.add(
                Fact(
                    id=f"inquiry.{inquiry_id}.status",
                    value=status,
                    source="inquiry-status",
                )
            )


def _from_handoff(
    gathered: TurnFacts, payload: dict[str, Any], locale: str = "en"
) -> None:
    for key in ("sentence_en", "sentence_de", "mailto"):
        value = payload.get(key)
        if isinstance(value, str) and value:
            gathered.add(Fact(id=f"handoff.{key}", value=value, source="handoff-team"))
    # `{fact:handoff.sentence}` is the id both prompts write. The side is the
    # answer language, with the other side as a fallback when one is missing.
    side = "de" if locale.startswith("de") else "en"
    other = "en" if side == "de" else "de"
    chosen = payload.get(f"sentence_{side}")
    if not isinstance(chosen, str) or not chosen:
        chosen = payload.get(f"sentence_{other}")
    if isinstance(chosen, str) and chosen:
        gathered.add(Fact(id="handoff.sentence", value=chosen, source="handoff-team"))


def _add_figures(
    gathered: TurnFacts,
    product_id: int,
    figures: dict[str, Any],
    documents: list[Any],
    locale: str,
    evidence_owner: int,
    product_label: str | None,
) -> None:
    """The datasheet figures get-product returns (n_mppt, max_pv_input_v, …).

    Each is a cited value of the hosted datasheet (Products/SelectionFacts figures
    meta); without them the model had no placeholder for "how many MPPT" (trial
    question 3, 2026-10-17) and wrote the digit, which grounding refused. A German
    turn reads `value_de` where the figure has one. A selection fact of the same
    key stays: it is the one search-products filters on.
    """
    published_by_url = {
        document["url"]: document
        for document in documents
        if isinstance(document, dict)
        and isinstance(document.get("url"), str)
        and isinstance(document.get("document_id"), str)
    }
    for key, figure in figures.items():
        if not isinstance(figure, dict):
            continue
        fact_id = f"p{product_id}.{key}"
        if fact_id in gathered.facts:
            continue
        value = figure.get("value")
        german = figure.get("value_de")
        if locale.startswith("de") and isinstance(german, str) and german:
            value = german
        if not isinstance(value, str) or not value:
            continue
        unit = figure.get("unit")
        rendered = f"{value} {unit}" if isinstance(unit, str) and unit else value
        qualifier = figure.get("qualifier")
        gathered.add(
            Fact(
                id=fact_id,
                value=rendered,
                source="datasheet-figures",
                qualifier=qualifier if isinstance(qualifier, dict) else None,
                product_label=product_label,
            )
        )
        citation = figure.get("citation")
        if isinstance(citation, dict):
            url = citation.get("url")
            page = citation.get("page")
            if isinstance(url, str) and url and type(page) is int and page > 0:
                ref = f"{fact_id}.source"
                published = published_by_url.get(url, {})
                primary = _document(
                    citation,
                    url,
                    page,
                    evidence=DocumentEvidence.read(published, evidence_owner),
                    figure_product_id=product_id,
                )
                gathered.documents[ref] = primary
                supporting = [ref]
                for extra_page in _figure_evidence_pages(
                    figure, published.get("document_id")
                ):
                    if extra_page == page:
                        continue
                    extra_ref = f"{ref}.{len(supporting)}"
                    gathered.documents[extra_ref] = replace(primary, page=extra_page)
                    supporting.append(extra_ref)
                gathered.supporting_documents[fact_id] = tuple(supporting)


def _figure_evidence_pages(
    figure: dict[str, Any], document_id: str | None
) -> list[int]:
    # Woo checks the primary citation against this PDF's bytes. A reference to a
    # different document ID carries no such binding, even while it is published.
    refs = figure.get("evidence_refs")
    if document_id is None or not figure.get("qualifier") or not isinstance(refs, list):
        return []
    pages = []
    for ref in refs:
        if not isinstance(ref, str):
            continue
        owner, _, page = ref.rpartition(":p")
        if owner == document_id and re.fullmatch(r"[1-9][0-9]*", page):
            pages.append(int(page))
    return pages


def _compat_document(document: dict[str, Any], url: str, page: Any) -> Document:
    return _document(
        document,
        url,
        page,
        evidence=DocumentEvidence.read(document, document.get("product_id")),
    )


def _document(
    document: dict[str, Any],
    url: str,
    page: Any,
    *,
    evidence: DocumentEvidence | None = None,
    figure_product_id: int | None = None,
    warranty_language: str = "",
) -> Document:
    title = document.get("title")
    return Document(
        url=url,
        title=title if isinstance(title, str) and title else Document.file_title(url),
        page=page if isinstance(page, int) else None,
        evidence=evidence,
        figure_product_id=figure_product_id,
        warranty_language=warranty_language,
    )


def _condition_text(condition: Any, locale: str) -> str:
    """A compatibility condition in the turn's language.

    The contract's conditions are written as `{en, de}` pairs and the data is
    written English-first: a German turn reads the German side, falling back
    to the English one when the pair is half-written (`TradeRules::word`
    reads the data the same way), while an English turn reads the English
    side only - an English answer must not carry a German sentence any more
    than the reverse. The older plain-string or `text` shapes stay readable;
    an empty return means the condition is skipped.
    """
    if isinstance(condition, str):
        return condition
    if not isinstance(condition, dict):
        return ""
    sides = ("de", "en") if locale.startswith("de") else ("en",)
    for side in sides:
        value = condition.get(side)
        if isinstance(value, str) and value:
            return value
    text = condition.get("text")
    return str(text) if isinstance(text, str) else ""


def _add_selection_facts(
    gathered: TurnFacts, product_id: int, facts: dict[str, Any]
) -> None:
    for key, value in facts.items():
        if value in (None, "", "unknown"):
            continue
        if isinstance(value, dict) and "min" in value and "max" in value:
            rendered = f"{value['min']}–{value['max']}"
        else:
            rendered = str(value)
        gathered.add(
            Fact(
                id=f"p{product_id}.{key}",
                value=rendered,
                source="selection-facts",
            )
        )
