"""Bind text, card, placeholder and document references to facts returned this turn."""

from __future__ import annotations

import re
from dataclasses import dataclass
from typing import Literal

from linker_genie.facts import Fact, TurnFacts
from linker_genie.hydrate import leftover_placeholders
from linker_genie.schema import (
    AskBlock,
    CardsBlock,
    CompareBlock,
    DocumentBlock,
    HandoffBlock,
    TextBlock,
    TurnOutput,
)

PLACEHOLDER = re.compile(r"\{fact:[^}]+\}")
_URL = re.compile(r"https?://|www\.", re.IGNORECASE)
CitationKind = Literal["document", "chunk", "product", "placeholder", "ref", "number"]


@dataclass(frozen=True)
class Citation:
    """A ref the check refused, classified where the failure is raised.

    `document` and `chunk` select the degraded sentence (#396). `product`,
    `placeholder` and `ref` do not. `number` is a bare digit this turn's
    model text was not allowed to write (#439); it does not select that
    sentence. `CheckResult.failures` stays prose for the retry and the turn
    log. `cites_outside_turn` reads this record and ignores `number`.
    """

    kind: CitationKind
    ref: str


# A chunk id is built by `index/chunking.py` `_emit`: the document's hex
# prefix, `-p{page}-`, a content digest, and an optional `-{n}` collision
# suffix. The pattern spells that shape out, so a product id and a short id
# such as `c1` do not match. Example: `770ccafa080c-p37-63a0f610`.
_CHUNK_REF = re.compile(r"[0-9a-f]{12}-p\d+-[0-9a-f]{8}(?:-\d+)?")
_OUTSIDE_KINDS = frozenset({"document", "chunk"})


def _ref_kind(ref: str) -> CitationKind:
    """The kind of a text ref, from the id itself.

    A document id contains `.document.`. A product id is digits or `p` plus
    digits. Anything else that matches `_CHUNK_REF` is a search-knowledge
    chunk. The failure prose is not parsed.
    """
    if ".document." in ref:
        return "document"
    if ref.isdigit() or re.fullmatch(r"p\d+", ref):
        return "product"
    if _CHUNK_REF.fullmatch(ref) is not None:
        return "chunk"
    return "ref"


def cites_outside_turn(citations: tuple[Citation, ...] | list[Citation]) -> bool:
    """True when grounding refused a document or chunk this turn did not return.

    That is the #396 defect (`p3612.document.2`, a chunk id). A product id
    and a placeholder do not: they keep the card and absence rules, and the
    turn is not replaced by the degraded sentence. The kind is `Citation`,
    set where the failure is raised.
    """
    return any(item.kind in _OUTSIDE_KINDS for item in citations)


def model_texts(output: TurnOutput) -> list[str]:
    texts: list[str] = []
    for block in output.blocks:
        if isinstance(block, TextBlock):
            texts.append(block.text)
        elif isinstance(block, HandoffBlock):
            texts.append(block.summary)
        elif isinstance(block, AskBlock):
            texts.extend(block.options)
    return texts


def check_documents(
    output: TurnOutput, facts: TurnFacts
) -> tuple[list[str], list[Citation]]:
    failures: list[str] = []
    citations: list[Citation] = []
    for block in output.blocks:
        if isinstance(block, DocumentBlock):
            if block.ref not in facts.documents:
                failures.append(f"document {block.ref!r} is not in this turn's tools")
                citations.append(Citation("document", block.ref))
            if block.label is not None or block.url is not None:
                failures.append("a document block carries only its ref")
    for text in model_texts(output):
        if _URL.search(PLACEHOLDER.sub("", text)):
            failures.append("a URL stands in the text; use a document block")
        for fact_id in leftover_placeholders(text):
            fact = fact_known(facts, fact_id)
            if fact_id in facts.documents or (fact and _URL.search(fact.value)):
                failures.append(
                    f"placeholder {fact_id!r} would print a URL; use a document block"
                )
    return failures, citations


def _placeholder_failure(facts: TurnFacts, fact_id: str) -> str:
    """The retry reason, with the condition refs this turn returned (#396).

    b09's model counted the conditions from one and repeated it on the retry.
    Naming the refs it may use is the same help the document line gives.
    """
    message = f"placeholder {fact_id!r} is not in this turn's tools"
    if not fact_id.startswith("compat.condition."):
        return message
    available = [
        key
        for key in facts.facts
        if key.rpartition(".")[0] == "compat.condition"
        and key.rpartition(".")[2].isdigit()
    ]
    if not available:
        return message
    return message + (
        f" (this turn returned {', '.join(available)}; the first condition is index 0)"
    )


def check_references(
    output: TurnOutput, facts: TurnFacts
) -> tuple[list[str], list[Citation]]:
    known = facts.ids()
    failures: list[str] = []
    citations: list[Citation] = []
    for block in output.blocks:
        if isinstance(block, TextBlock):
            for fact_id in leftover_placeholders(block.text):
                if fact_known(facts, fact_id) is None:
                    failures.append(_placeholder_failure(facts, fact_id))
                    citations.append(Citation("placeholder", fact_id))
            for ref in block.refs:
                if ref not in known:
                    failures.append(f"ref {ref!r} is not in this turn's tools")
                    citations.append(Citation(_ref_kind(ref), ref))
        elif isinstance(block, HandoffBlock):
            # The handoff summary hydrates too (the team mailbox sentence is a
            # fact of the handoff-team tool), so its placeholder is checked.
            for fact_id in leftover_placeholders(block.summary):
                if fact_known(facts, fact_id) is None:
                    failures.append(_placeholder_failure(facts, fact_id))
                    citations.append(Citation("placeholder", fact_id))
    return failures, citations


def check_cards(
    output: TurnOutput, facts: TurnFacts
) -> tuple[list[str], list[Citation]]:
    failures: list[str] = []
    citations: list[Citation] = []
    text_product_refs: set[int] = set()
    for block in output.blocks:
        if isinstance(block, TextBlock):
            for ref in block.refs:
                if ref.isdigit():
                    text_product_refs.add(int(ref))
                elif ref.startswith("p") and ref[1:].split(".", 1)[0].isdigit():
                    text_product_refs.add(int(ref[1:].split(".", 1)[0]))
    for block in output.blocks:
        if isinstance(block, CardsBlock | CompareBlock):
            for product_id in block.product_ids:
                if product_id not in facts.product_ids:
                    failures.append(
                        f"product {product_id} is not in this turn's tool results"
                    )
                    citations.append(Citation("product", str(product_id)))
                if facts.qualified_ids and product_id not in facts.qualified_ids:
                    failures.append(
                        f"product {product_id} is not in search-products qualified"
                    )
            if isinstance(block, CardsBlock):
                extra = set(block.product_ids) - text_product_refs
                for product_id in extra:
                    failures.append(f"card {product_id} is not cited in the text refs")
    return failures, citations


def fact_known(facts: TurnFacts, fact_id: str) -> Fact | None:
    """The fact for an ID, tolerating a missing leading 'p' (model shorthand)."""
    fact = facts.facts.get(fact_id)
    if fact is None and not fact_id.startswith("p"):
        fact = facts.facts.get(f"p{fact_id}")
    return fact
