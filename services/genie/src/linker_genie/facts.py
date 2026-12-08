"""Facts collected from this turn's tool results, keyed for hydration and checks.

A fact ID is a stable string the model may put in `{fact:ID}` and in `refs`.
Product IDs come from search-products / get-product / compare-products.
Chunk IDs come from search-knowledge, and so do the figures of each chunk
(`CHUNK_ID.nK`, `figures.tag`).
"""

from __future__ import annotations

import re
from dataclasses import dataclass, field, replace
from typing import TYPE_CHECKING, Any, Literal

from linker_genie.figures import chunk_of, swap_decimals, tag
from linker_genie.hs3_evidence import (
    CERTIFICATE,
    DATA_MODELS,
    MANUAL_MODEL,
    conditional_answers,
    evidence_id,
    source_text,
)
from linker_genie.stock import phrase
from linker_genie.tools import READ_ATTACHMENT, READ_PAGE, READ_PLANNING, READ_SOLUTION
from linker_genie.warranty_answer import answers as warranty_answers
from linker_genie.warranty_scope import policy_document_is

if TYPE_CHECKING:
    from linker_genie.route import Route


@dataclass
class Fact:
    """One renderable value taken from a tool result."""

    id: str
    value: str
    source: str
    qualifier: dict[str, Any] | None = None
    product_label: str | None = None

    @property
    def per_input_current_direction(self) -> Literal["charge", "discharge"] | None:
        qualifier = self.qualifier or {}
        if (
            qualifier.get("scope") != "per_battery_port"
            or qualifier.get("quantity_kind") != "maximum"
        ):
            return None
        if qualifier.get("direction") == "charge":
            return "charge"
        if qualifier.get("direction") == "discharge":
            return "discharge"
        return None


@dataclass(frozen=True)
class DocumentEvidence:
    """The exact published association used by a tool's evidence."""

    document_id: str
    document_revision: str
    product_id: int

    @classmethod
    def read(cls, row: dict[str, Any], product_id: Any) -> DocumentEvidence | None:
        document_id = row.get("document_id")
        revision = row.get("document_revision")
        if (
            isinstance(document_id, str)
            and document_id
            and isinstance(revision, str)
            and revision
            and type(product_id) is int
            and product_id > 0
        ):
            return cls(document_id, revision, product_id)
        return None


@dataclass(frozen=True)
class Document:
    """A hosted document a tool of this turn returned, for a document block."""

    url: str
    title: str
    page: int | None
    evidence: DocumentEvidence | None = None
    figure_product_id: int | None = None
    warranty_language: str = ""

    @property
    def citation_owner(self) -> int | None:
        return self.evidence.product_id if self.evidence else self.figure_product_id


@dataclass(frozen=True)
class Qualification:
    """An original condition and the verified chunk containing it."""

    quote: str
    page: int
    chunk_id: str
    lang: str


@dataclass
class TurnFacts:
    """Everything this turn's tools returned that an answer may cite."""

    facts: dict[str, Fact] = field(default_factory=dict)
    product_ids: set[int] = field(default_factory=set)
    qualified_ids: set[int] = field(default_factory=set)
    chunk_ids: set[str] = field(default_factory=set)
    unknown_fields: list[str] = field(default_factory=list)
    tool_calls: list[dict[str, Any]] = field(default_factory=list)
    # Fact or chunk ID → the document it names (search-knowledge hits, pairing
    # documents), so a document block can link it instead of printing the URL.
    documents: dict[str, Document] = field(default_factory=dict)
    supporting_documents: dict[str, tuple[str, ...]] = field(default_factory=dict)
    # Only a complete, server-derived answer may use this conditional evidence.
    conditional_certificate_answers: dict[str, dict[str, str]] = field(
        default_factory=dict
    )
    # A table projection's figures all carry these original conditions.
    qualifications: dict[str, tuple[Qualification, ...]] = field(default_factory=dict)
    warranty_chunks: set[str] = field(default_factory=set)
    # A reviewed German rendering of an English policy, rechecked at collection.
    warranty_translated_de: set[str] = field(default_factory=set)
    warranty_procedures: set[str] = field(default_factory=set)
    technical_chunks: set[str] = field(default_factory=set)
    warranty_models: dict[str, tuple[str, ...]] = field(default_factory=dict)
    # Only these source-derived strings can be emitted as policy claims.
    warranty_answers: dict[str, dict[str, str]] = field(default_factory=dict)
    # The current Woo product association for each returned knowledge chunk.
    knowledge_products: dict[str, tuple[int, ...]] = field(default_factory=dict)
    # Product ID → the commerce object a product ability returned for this
    # customer (price_visible, price, price_line, price_reason; #242), from which
    # the service fills the product cards' price lines (prices.fill).
    commerce: dict[int, dict[str, Any]] = field(default_factory=dict)
    # Product ID → in_stock, only when the tool row is a real product
    # (_real_product). ProductCommerce::hidden is absent. A price line is
    # not this marker (#415).
    stock_flags: dict[int, bool] = field(default_factory=dict)

    def add(self, fact: Fact) -> None:
        self.facts[fact.id] = fact

    def configurator_link(self) -> Fact | None:
        """An owned project destination takes priority over a generic size hint."""
        return self.facts.get("planning.url") or self.facts.get("size.configurator_url")

    def ids(self) -> set[str]:
        return (
            set(self.facts)
            | {str(pid) for pid in self.product_ids}
            | self.chunk_ids
            # A document of this turn may be cited like a chunk (trial question
            # 10 cited `p4106.document.0` in refs, 2026-10-17).
            | set(self.documents)
        )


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
    elif name.endswith("search-knowledge"):
        _from_knowledge(gathered, payload, locale)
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


def merge(parts: list[TurnFacts]) -> TurnFacts:
    combined = TurnFacts()
    for part in parts:
        combined.facts.update(part.facts)
        combined.product_ids.update(part.product_ids)
        combined.qualified_ids.update(part.qualified_ids)
        combined.chunk_ids.update(part.chunk_ids)
        combined.tool_calls.extend(part.tool_calls)
        combined.documents.update(part.documents)
        combined.supporting_documents.update(part.supporting_documents)
        for cid, answers in part.conditional_certificate_answers.items():
            previous_answers = combined.conditional_certificate_answers.get(cid)
            combined.conditional_certificate_answers[cid] = (
                answers
                if previous_answers is None or previous_answers == answers
                else {}
            )
        combined.qualifications.update(part.qualifications)
        combined.warranty_chunks.update(part.warranty_chunks)
        combined.warranty_translated_de.update(part.warranty_translated_de)
        combined.warranty_procedures.update(part.warranty_procedures)
        combined.technical_chunks.update(part.technical_chunks)
        for cid, answers in part.warranty_answers.items():
            previous_answers = combined.warranty_answers.get(cid)
            combined.warranty_answers[cid] = (
                answers
                if previous_answers is None or previous_answers == answers
                else {}
            )
        for cid, models in part.warranty_models.items():
            previous_models = combined.warranty_models.get(cid)
            combined.warranty_models[cid] = (
                models if previous_models is None or previous_models == models else ()
            )
        for chunk_id in part.chunk_ids | set(part.knowledge_products):
            products = part.knowledge_products.get(chunk_id, ())
            previous = combined.knowledge_products.get(chunk_id)
            combined.knowledge_products[chunk_id] = (
                products if previous is None or previous == products else ()
            )
        combined.commerce.update(part.commerce)
        combined.stock_flags.update(part.stock_flags)
        for field_name in part.unknown_fields:
            if field_name not in combined.unknown_fields:
                combined.unknown_fields.append(field_name)
    return combined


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


_PROJECTION_NOTE = re.compile(r"\*\d+:\s+\S.* \(p\. [1-9]\d*\)")


def knowledge_qualifications(hit: dict[str, Any]) -> tuple[Qualification, ...] | None:
    """Validate the conditions accompanying a verified table projection.

    None means malformed or missing metadata; an empty tuple is an ordinary
    hit. A projection renders each source quote with its page on a line of
    its own. Requiring the same lines here prevents an omitted or changed
    condition from turning that projection into unqualified figures.
    """
    required = hit.get("qualification_required", False)
    raw = hit.get("qualifications", [])
    text = hit.get("text")
    if type(required) is not bool or not isinstance(raw, (list, tuple)):
        return None
    if not isinstance(text, str):
        return () if not required and not raw else None
    annotations = [
        line for line in text.splitlines() if _PROJECTION_NOTE.fullmatch(line)
    ]
    if not required:
        return None if raw or annotations else ()
    if not raw or not isinstance(hit.get("doc_url"), str) or not hit["doc_url"]:
        return None
    figures = hit.get("figures")
    if figures is not None and (
        not isinstance(figures, dict)
        or any(
            not isinstance(figure, str)
            or chunk_of(figure) != hit.get("chunk_id")
            or not isinstance(value, str)
            or not value
            for figure, value in figures.items()
        )
    ):
        return None
    if isinstance(figures, dict):
        tagged = re.findall(r"\[n([1-9]\d*)=([^\[\]\n]+)\]", text)
        shown = [
            (f"{hit.get('chunk_id')}.n{number}", value) for number, value in tagged
        ]
        if len({key for key, _ in shown}) != len(shown) or dict(shown) != figures:
            return None
    notes: list[Qualification] = []
    for item in raw:
        if not isinstance(item, dict):
            return None
        quote, page, chunk_id, lang = (
            item.get("quote"),
            item.get("page"),
            item.get("chunk_id"),
            item.get("lang"),
        )
        if (
            not isinstance(quote, str)
            or re.fullmatch(r"\*\d+:\s+\S[^\n]*", quote) is None
            or type(page) is not int
            or page < 1
            or not isinstance(chunk_id, str)
            or not chunk_id
            or lang not in ("en", "de")
        ):
            return None
        notes.append(Qualification(quote, page, chunk_id, lang))
    if hit.get("compatibility_iot") is True and (
        [note.page for note in notes] != [7, 9]
        or notes[0].chunk_id == notes[1].chunk_id
    ):
        return None
    expected = [f"{note.quote} (p. {note.page})" for note in notes]
    # Search may tag figures inside the original condition. Reconstruct the
    # exact original line before trusting it, and bind every tag to this hit's
    # own validated figure table. Source text remains in the proof; the quote
    # may already have a separately proven physical line wrap restored.
    valid = True
    figure_map = figures if isinstance(figures, dict) else {}

    def original(match: re.Match[str]) -> str:
        nonlocal valid
        key = f"{hit.get('chunk_id')}.n{match.group(1)}"
        if figure_map.get(key) != match.group(2):
            valid = False
        return match.group(2)

    annotations = [
        re.sub(r"\[n([1-9]\d*)=([^\[\]\n]+)\]", original, line) for line in annotations
    ]
    if (
        not valid
        or len(set(expected)) != len(expected)
        or sorted(annotations) != sorted(expected)
    ):
        return None
    return tuple(notes)


def _from_knowledge(gathered: TurnFacts, payload: dict[str, Any], locale: str) -> None:
    """Chunk IDs, the documents they stand in, and their figures.

    A chunk is linked as a document (`documents`, a document block, #233);
    `{fact:CHUNK_ID.nK}` renders a figure as the chunk prints it (`figures.tag`,
    #257); `CHUNK_ID.text` keeps the chunk's text for the check that a hydrated
    document number stands in a chunk of this turn.
    """
    for hit in payload.get("hits") or []:
        if not isinstance(hit, dict):
            continue
        chunk_id = hit.get("chunk_id")
        if not isinstance(chunk_id, str) or not chunk_id:
            continue
        if chunk_id.startswith(f"{CERTIFICATE[:12]}-p1-hs3-conditional-") and (
            hit.get("conditional_certificate") is not True
        ):
            continue
        notes = knowledge_qualifications(hit)
        if notes is None:
            continue
        if hit.get("conditional_certificate") is True:
            models = hit.get("product_models")
            products = hit.get("product_ids")
            support = hit.get("supporting_documents")
            if (
                hit.get("doc_type") != "certificate"
                or not isinstance(hit.get("title"), str)
                or not hit["title"].strip()
                or hit.get("page") != 1
                or not isinstance(hit.get("doc_url"), str)
                or not hit["doc_url"]
                or not isinstance(hit.get("document_id"), str)
                or not hit["document_id"]
                or not isinstance(products, list)
                or len(products) != 1
                or type(products[0]) is not int
                or products[0] < 1
                or not isinstance(models, list)
                or len(models) != 1
                or not isinstance(models[0], str)
                or not isinstance(support, list)
                or len(support) != 2
                or not all(isinstance(item, dict) for item in support)
                or not all(
                    isinstance(item.get("chunk_id"), str)
                    and type(item.get("page")) is int
                    for item in support
                )
                or {(item.get("chunk_id"), item.get("page")) for item in support}
                != {(DATA_MODELS, 2), (MANUAL_MODEL, 18)}
                or not all(
                    isinstance(item.get("doc_url"), str)
                    and item["doc_url"]
                    and isinstance(item.get("document_id"), str)
                    and item["document_id"]
                    and isinstance(item.get("document_revision"), str)
                    and item["document_revision"]
                    for item in support
                )
            ):
                continue
            model = models[0]
            original = source_text(model)
            answers = conditional_answers(chunk_id, model)
            if original is None or not answers:
                continue
            tagged = tag(chunk_id, original)
            if (
                chunk_id != evidence_id(model, hit["document_id"], original)
                or hit.get("text") != tagged.text
                or hit.get("figures") != tagged.figures
                or tagged.figures != {f"{chunk_id}.n{i}": str(i) for i in range(1, 9)}
                or hit.get("conditional_certificate_answers") != answers
            ):
                continue
            gathered.conditional_certificate_answers[chunk_id] = answers
        if (
            hit.get("doc_type") in {"manual", "datasheet"}
            and isinstance(hit.get("doc_url"), str)
            and hit["doc_url"]
            and hit.get("warranty_terms") is not True
            and hit.get("warranty_procedure") is not True
        ):
            gathered.technical_chunks.add(chunk_id)
        if hit.get("warranty_terms") is True or hit.get("warranty_procedure") is True:
            models = hit.get("product_models")
            products = hit.get("product_ids")
            if (
                (hit.get("warranty_terms") is True and not notes)
                or (
                    hit.get("warranty_terms") is True
                    and hit.get("qualification_required") is not True
                )
                or not isinstance(models, list)
                or not models
                or not isinstance(products, list)
                or len(models) != len(products)
                or not all(isinstance(m, str) and m for m in models)
                or not all(type(pid) is int and pid > 0 for pid in products)
            ):
                continue
            if hit.get("warranty_terms") is True:
                rendered = warranty_answers(hit, notes)
                if not rendered or hit.get("warranty_answers") != rendered:
                    continue
                gathered.warranty_chunks.add(chunk_id)
                gathered.warranty_answers[chunk_id] = rendered
                if (
                    locale == "de"
                    and hit.get("answer_language") == "de"
                    and "| Model / Modell |" in str(hit.get("text", ""))
                    and len(notes) == 11
                    and all(note.lang == "en" for note in notes)
                ):
                    # The named renderer accepts only reviewed full original
                    # source conditions and verifies every translated exclusion.
                    gathered.warranty_translated_de.add(chunk_id)
                if (
                    locale == "de"
                    and hit.get("answer_language") == "de"
                    and chunk_id.startswith("be0569b4602a-p1-hs3-warranty-terms-")
                    and len(notes) == 7
                    and all(note.lang == "en" for note in notes)
                ):
                    # The HS3 renderer above verifies every original condition
                    # and its localized answer before this flag is granted.
                    gathered.warranty_translated_de.add(chunk_id)
            else:
                gathered.warranty_procedures.add(chunk_id)
            gathered.warranty_models[chunk_id] = tuple(models)
        gathered.chunk_ids.add(chunk_id)
        products = hit.get("product_ids")
        scope = (
            tuple(sorted(set(products)))
            if (
                isinstance(products, list)
                and products
                and all(type(product) is int and product > 0 for product in products)
            )
            else ()
        )
        previous = gathered.knowledge_products.get(chunk_id)
        gathered.knowledge_products[chunk_id] = (
            scope if previous is None or previous == scope else ()
        )
        page = hit.get("page")
        title = hit.get("title") or ""
        if isinstance(page, int):
            gathered.add(
                Fact(
                    id=chunk_id,
                    value=f"{title} · p.{page}" if title else f"p.{page}",
                    source="search-knowledge",
                )
            )
        text = hit.get("text")
        if isinstance(text, str) and text:
            gathered.add(
                Fact(id=f"{chunk_id}.text", value=text, source="search-knowledge")
            )
        url = hit.get("doc_url")
        if isinstance(url, str) and url:
            evidence = DocumentEvidence.read(hit, hit.get("evidence_product_id"))
            gathered.documents[chunk_id] = Document(
                url=url,
                title=str(title) or _file_name(url),
                page=page if isinstance(page, int) else None,
                evidence=evidence,
            )
            support_ids: list[str] = []
            for support in hit.get("supporting_documents", []):
                if not isinstance(support, dict):
                    continue
                ref, support_url, support_page = (
                    support.get("chunk_id"),
                    support.get("doc_url"),
                    support.get("page"),
                )
                if (
                    not isinstance(ref, str)
                    or not ref
                    or not isinstance(support_url, str)
                    or not support_url
                    or type(support_page) is not int
                    or support_page < 1
                ):
                    continue
                gathered.documents[ref] = Document(
                    url=support_url,
                    title=str(support.get("title") or _file_name(support_url)),
                    page=support_page,
                    evidence=DocumentEvidence.read(
                        support, support.get("evidence_product_id")
                    ),
                )
                gathered.chunk_ids.add(ref)
                support_ids.append(ref)
            if support_ids:
                gathered.supporting_documents[chunk_id] = tuple(
                    dict.fromkeys(support_ids)
                )
            if notes:
                gathered.qualifications[chunk_id] = notes
                for note in notes:
                    # This registers only the verified note's page as a link;
                    # it does not add that chunk's text or figures to the turn.
                    # A supporting document can be a different PDF and has
                    # already supplied its own authorized URL and page.
                    if note.chunk_id in support_ids:
                        continue
                    gathered.documents[note.chunk_id] = Document(
                        url=url,
                        title=str(title) or _file_name(url),
                        page=note.page,
                        evidence=evidence,
                    )
        figures = hit.get("figures")
        for figure, value in (figures if isinstance(figures, dict) else {}).items():
            if isinstance(figure, str) and isinstance(value, str) and value:
                gathered.add(Fact(id=figure, value=value, source="search-knowledge"))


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
        # The sentence the placeholder `{fact:inquiry.login}` names. Imported
        # here: template imports hydrate, which imports this module.
        from linker_genie.template import LOGIN_REQUIRED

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
        title=title if isinstance(title, str) and title else _file_name(url),
        page=page if isinstance(page, int) else None,
        evidence=evidence,
        figure_product_id=figure_product_id,
        warranty_language=warranty_language,
    )


def _file_name(url: str) -> str:
    """The document's file name without extension, for a document with no title."""
    name = url.rstrip("/").rsplit("/", 1)[-1].split("?", 1)[0]
    return name.rsplit(".", 1)[0].replace("-", " ").replace("_", " ") or url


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
