"""Citable turn values, ownership and merge rules shared by all tool readers."""

from __future__ import annotations

from dataclasses import dataclass, field
from typing import Any, Literal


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

    @staticmethod
    def file_title(url: str) -> str:
        """The document's file name without extension, for a document with no title."""
        name = url.rstrip("/").rsplit("/", 1)[-1].split("?", 1)[0]
        return name.rsplit(".", 1)[0].replace("-", " ").replace("_", " ") or url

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
