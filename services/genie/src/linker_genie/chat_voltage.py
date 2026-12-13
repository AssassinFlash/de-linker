"""Bind a streamed voltage field to the exact document card already released."""

from __future__ import annotations

import re

from linker_genie.chat_tools import Desk, Json
from linker_genie.facts import TurnFacts
from linker_genie.knowledge_facts import collect_knowledge
from linker_genie.quality.documents import document_card
from linker_genie.rendering.output_voltage import checked_line
from linker_genie.rendering.seal import _seal_sources
from linker_genie.routing.contract import Route
from linker_genie.schema import TextBlock, TurnOutput
from linker_genie.source_models import model_pattern

_PAGE = re.compile(
    r"\[(?:p\.|page|s\.|seite)\s*([1-9]\d*)\]\(([^)\s]+)\)[.!]?\s*$", re.I
)


def selected_model(desk: Desk) -> int | None:
    """The model requested by the customer, independently of the tool's choice."""
    named = {
        pid
        for pid, product in desk.permission.products.items()
        if product.get("model")
        and model_pattern(product["model"]).search(desk.question)
    }
    if len(named) == 1:
        return named.pop()
    if named or re.search(r"(?i)\b(?=\w*[\d])[\w]+(?:[-/][\w]+)+", desk.question):
        return None
    return (
        desk.permission.canonical(desk.page.product_id)
        if desk.page.product_id
        else None
    )


def verify_voltage(section: str, desk: Desk, parts: list[Json]) -> str:
    """A tool or another sentence mentioning a PDF does not cite this field."""
    marker = _PAGE.search(section)
    if marker:
        matches = [
            (row, part["input"])
            for part in parts
            if part.get("type") == "tool-check_compatibility_and_docs"
            for row in (part.get("output") or {}).get("citations", [])
            if row.get("page_url") == marker[2] and str(row.get("page")) == marker[1]
        ]
        if len(matches) == 1:
            row, query = matches[0]
            binding = document_card(row, desk, query).get("source")
            if binding and binding.get("canonical") == [binding.get("product_id")]:
                source = desk.calls[binding["call"]]["result"]
                _, facts = collect_knowledge(source, desk.lang)
                ref = row["chunk_id"]
                owner = binding["product_id"]
                if owner == selected_model(desk) and facts.knowledge_products.get(
                    ref
                ) == (owner,):
                    claim = " ".join(section[: marker.start()].split())
                    draft = TextBlock(text=claim, refs=[str(owner), ref])
                    scoped = _seal_sources(
                        TurnOutput(language=desk.lang, blocks=[draft]),
                        facts,
                        Route("documents"),
                    )
                    result = checked_line(claim, {ref}, facts, scoped, desk.lang)
                    return result + " " + marker[0]
    return checked_line(section, set(), TurnFacts(), TurnFacts(), desk.lang)
