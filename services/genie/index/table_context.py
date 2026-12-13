"""Resolve authored heading boundaries and how they apply to a model axis."""

from __future__ import annotations

import re
from collections.abc import Mapping, Sequence
from typing import Any

from index.chunking import Chunk
from linker_genie.certificate_scope import has_explicit_exclusion
from linker_genie.publication import Snapshot
from linker_genie.source_models import (
    ENGINEERING,
    codes,
    family_labels,
    model_pattern,
    model_shapes,
    unknown_models,
)

SCOPE_DECLARATION = re.compile(
    r"\b(?:only|solely|exclusively|appl(?:y|ies|icable)|instructions?|procedures?"
    r"|models?|modelle?|nur|ausschließlich|gelten|gilt|anweisungen)\b",
    re.IGNORECASE,
)

# A declaration about the manual's own artwork governs figures, not the
# engineering content around it. The GoodWe BAT-C manual opens with
# "The illustrations in this manual are based on model GW112.6-BAT-AC-G10"
# while the spec tables on p.80-82 physically cover the whole model axis.
# Kept as a document-wide boundary, that sentence vetoes every other model's
# passage and table proof for the rest of the manual.
ILLUSTRATION_SCOPE = re.compile(
    r"\b(?:illustrations?|figures?|abbildungen|illustrationen)\b"
    r"[^.\n]*\b(?:based?|basieren|basiert|beziehen sich)\b",
    re.IGNORECASE,
)


def _strip_illustration_scope(text: str) -> str:
    """Remove artwork-attribution sentences, keep the rest verbatim.

    Sentence boundaries need whitespace after the punctuation so decimal
    points inside model codes (``GW112.6``) never split a sentence. A
    genuine narrowing that shares the chunk with an artwork sentence must
    survive on its own words.
    """
    sentences = re.split(r"(?<=[.!?])\s+|\n+", text)
    kept = [s for s in sentences if ILLUSTRATION_SCOPE.search(s) is None]
    return " ".join(kept)


def _author_contexts(
    chunks: list[Chunk], source: Snapshot, statuses: dict[str, str]
) -> dict[str, list[dict[str, Any]]]:
    """Keep narrower context until an explicit family-wide heading resets it.

    Docling's heading levels are not consistently available. A generic next
    heading therefore cannot prove that a narrow parent ended. This deliberately
    fails closed across that boundary instead of guessing a sibling hierarchy.
    """
    models = {str(p.get("model", "")).casefold() for p in source.products.values()}
    labels = models.union(statuses)
    families = family_labels(labels)
    shapes = model_shapes(labels)
    rating_range = (
        r"\d+(?:[.,]\d+)?\s*[-–]\s*\d+(?:[.,]\d+)?\s*"
        r"(?:kWh|MWh|Wh|kW|MW|W)"
    )
    # A capacity cover's engineering values are dash ranges ('5-30kW/5-108kWh')
    # or slash-joined/singular unit values ('125kW/261kWh', the ESA 261kWh
    # manual cover heading of #900 §5.1; the dash-only regex misses it).
    unit_value = r"\d+(?:[.,]\d+)?\s*[kmunMGT]?(?:Hz|Wh|W|VA|V|Ah|A)"
    ratings = re.compile(
        rf"(?<![\w./-])(?:{rating_range}|{unit_value})"
        rf"(?:\s*/\s*(?:{rating_range}|{unit_value}))*(?![\w./-])",
        re.IGNORECASE,
    )
    active: dict[str, list[dict[str, Any]]] = {}
    figure_active: dict[str, tuple[str, list[dict[str, Any]]]] = {}
    previous: dict[str, str] = {}
    paths: dict[str, tuple[int, ...]] = {}
    output = {}
    for chunk in chunks:
        sha = chunk.doc_sha256
        boundaries = list(active.get(sha, []))
        headings = chunk.source_headings
        if not headings and chunk.section != previous.get(sha):
            headings = (chunk.section,) if chunk.section else ()
        previous[sha] = chunk.section
        outer: list[dict[str, Any]] | None = None
        for kind, text in [
            *(("heading", h) for h in headings),
            ("declaration", chunk.text),
        ]:
            if kind == "declaration":
                if chunk.source_picture:
                    # A figure's own labels can restrict its later fragments,
                    # but must never restrict the surrounding document.
                    outer = list(boundaries)
                    previous_figure = figure_active.get(sha)
                    if previous_figure and previous_figure[0] == chunk.source_picture:
                        boundaries.extend(previous_figure[1])
                elif chunk.kind != "text" or (
                    SCOPE_DECLARATION.search(text) is None
                    and not has_explicit_exclusion(text)
                ):
                    continue
                elif ILLUSTRATION_SCOPE.search(text) is not None:
                    # Artwork attribution scopes the figures it describes; it
                    # is not an author restriction on the document's content.
                    # Strip those sentences and judge the remainder on its own
                    # words so a co-located real narrowing still lands.
                    text = _strip_illustration_scope(text)
                    if not text or (
                        SCOPE_DECLARATION.search(text) is None
                        and not has_explicit_exclusion(text)
                    ):
                        continue
            if kind == "heading":
                numbered = re.match(r"^\s*(\d+(?:\.\d+)*)(?:[.)]\s*|\s+)", text)
                if numbered is not None:
                    path = tuple(int(part) for part in numbered[1].split("."))
                    # Original chapter numbers prove a sibling/ancestor boundary.
                    # Missing/flat parser levels and unnumbered child titles do not.
                    boundaries = [
                        boundary
                        for boundary in boundaries
                        if not boundary.get("heading_path")
                        or path[: len(boundary["heading_path"])]
                        == tuple(boundary["heading_path"])
                    ]
                    paths[sha] = path
                else:
                    # An unnumbered narrower heading has no proven level. It
                    # must not borrow the previous chapter's path and later be
                    # cleared as though it were a numbered sibling's child.
                    paths.pop(sha, None)
            # Standalone original family headings are explicit broader resets.
            # A child title merely mentioning a family ('ports of H2') is not.
            plain = re.sub(r"^\s*[\d.]+\s*", "", text).strip()
            if kind == "heading" and any(
                re.fullmatch(
                    re.escape(family) + r"[-\s]+(?:series?|serie)", plain, re.IGNORECASE
                )
                for family in families
            ):
                boundaries = []
                continue
            broad_family = (
                kind == "heading"
                and not re.search(
                    r"\b(?:only|nur|solely|exclusively)\b", text, re.IGNORECASE
                )
                and re.search(
                    r"\b(?:series?|serie|solutions?|systems?|inverters?|wechselrichter)\b",
                    text,
                    re.IGNORECASE,
                )
                and any(
                    re.search(
                        r"(?<![\w./-])" + re.escape(f) + r"(?=[/\s]|$)",
                        text,
                        re.IGNORECASE,
                    )
                    for f in families
                )
                and all(
                    ENGINEERING.fullmatch(token)
                    or all(
                        re.fullmatch(r"[A-Za-z]+\d+", part) for part in token.split("/")
                    )
                    for token in codes(text)
                )
            )
            contained = {
                label for label in labels if label and model_pattern(label).search(text)
            }
            unknown = unknown_models(
                text, contained, shapes, section=kind == "heading", families=families
            )
            if contained or (not broad_family and unknown):
                # A heading whose only digit-bearing codes are accessories or
                # topics ('WiFi/LAN Kit-20') names no model and no capacity
                # segment of one. It is not an author restriction at all.
                if (
                    kind == "heading"
                    and not contained
                    and unknown
                    and SCOPE_DECLARATION.search(text) is None
                    and not ratings.search(text)
                    and _accessory_heading(text, labels, families, shapes)
                ):
                    continue
                boundary: dict[str, Any] = {
                    "kind": kind,
                    "quote": text,
                    "source_chunk_id": chunk.id,
                    "heading_path": list(paths.get(sha, ())),
                }
                # A generic cover's unit-bearing engineering range is not a
                # model identity — on any page, not only a cover (#900 §5.1:
                # capacity covers like 'ESA Series 125kW/261kWh' with no current
                # model inside denied 146 physically proven tables). The former
                # page-1 'All-in-One' special case is a subset of this rule.
                if (
                    kind == "heading"
                    and not contained
                    and unknown
                    and SCOPE_DECLARATION.search(text) is None
                    and ratings.search(text) is not None
                    and not unknown_models(
                        ratings.sub(" ", text),
                        contained,
                        shapes,
                        section=True,
                        families=families,
                    )
                ):
                    boundary["rating_cover"] = True
                boundaries.append(boundary)
        if chunk.source_picture:
            assert outer is not None
            figure_active[sha] = (chunk.source_picture, boundaries[len(outer) :])
            active[sha] = outer
        else:
            figure_active.pop(sha, None)
            active[sha] = boundaries
        if boundaries:
            output[chunk.id] = boundaries
    return output


def _series_cover_for_axis(
    boundary: dict[str, Any], axis: Sequence[str], by_id: dict[str, Chunk]
) -> bool:
    """A generic cover can be narrower only if it conflicts with the source axis.

    The Lynx D G2 cover and its original D-G20 model columns establish the
    observed letter and generation pattern.  A different letter, generation,
    declaration, exclusion or explicit model stays a binding restriction.
    """
    quote = boundary.get("quote")
    origin = by_id.get(str(boundary.get("source_chunk_id", "")))
    if (
        boundary.get("kind") != "heading"
        or not isinstance(quote, str)
        or origin is None
        or origin.page != 1
        or quote not in origin.source_headings
        or has_explicit_exclusion(quote)
    ):
        return False
    match = re.fullmatch(
        r"[A-Za-z]+\s+([A-Za-z])\s+(G\d+)\s+Series", quote, re.IGNORECASE
    )
    return bool(
        match
        and axis
        and all(
            re.search(
                r"-" + re.escape(match[1]) + r"-" + re.escape(match[2]) + r"\d$",
                label,
                re.IGNORECASE,
            )
            for label in axis
        )
    )


def _quote_covers_axis(quote: Any, axis: Sequence[str]) -> bool:
    """A declaration naming every axis label covers the family, not a column.

    The BAT-C manual opens with "This document applies to battery systems of
    the following models: GW61.4-BAT-AC-G10 GW92.1-BAT-AC-G10 ..." — that list
    is the family cover for the spec-table axis, not a narrowing of it.
    Explicit restrictive wording still narrows, even on a one-label axis.
    """
    return bool(
        isinstance(quote, str)
        and axis
        and all(model_pattern(label).search(quote) for label in axis)
        and not re.search(r"\b(?:only|nur|solely|exclusively)\b", quote, re.IGNORECASE)
    )


def _quote_shares_axis_family(
    quote: Any,
    axis_products: set[int],
    products: Mapping[int, Mapping[str, Any]],
) -> bool:
    """A plain topic heading about other products cannot narrow this axis.

    "Connect to SEC3000C" inside a battery manual restricts its own
    connectivity section, not spec tables whose header cells physically
    prove the models they cover. Two classes keep their fail-closed veto:

    - Explicitly restrictive wording ("Only GW10K-ETA-G20", "Nur für …")
      narrows even across families; a battery-options table is still scoped
      by the inverter section it belongs to.
    - A quote naming no known product (an engineering range such as
      "Only 5-30kW/5-108kWh All-in-One models") carries no family
      information to relax.
    """
    if not isinstance(quote, str) or not axis_products:
        return True
    if SCOPE_DECLARATION.search(quote) is not None:
        return True
    subjects = {
        pid
        for pid, product in products.items()
        if product.get("model") and model_pattern(str(product["model"])).search(quote)
    }
    if not subjects:
        return True
    return bool(subjects & axis_products)


TABLE_CAPTION = re.compile(r"^\s*table\s*\d+\b", re.IGNORECASE)


def _accessory_heading(
    text: str, labels: set[str], families: set[str], shapes: set[str]
) -> bool:
    """A heading naming only accessory/topic codes narrows nothing.

    'WiFi/LAN Kit-20' (#900 §5.1) carries no current model, no capacity segment
    and no code shaped like a known model family. Only 'Letters-Digits'
    accessory codes qualify ('Kit-20'); a fused code like the real meter model
    'DTSU666' or a digit-led fragment keeps the fail-closed boundary.
    """
    tokens = codes(text)
    if not tokens:
        return False
    for token in tokens:
        if (
            token.casefold() in labels
            or token.casefold() in families
            or re.fullmatch(r"[A-Za-z]+-\d+", token) is None
        ):
            return False
        prefix = re.match(r"[A-Za-z]+", token)
        if prefix is not None and prefix[0].casefold() in shapes:
            return False
    return True


# "This function is available only on battery systems that support cloud
# board communication" (GoodWe BAT-C manual p.61) restricts a capability,
# not which models the spec tables cover.
FEATURE_AVAILABILITY = re.compile(
    r"\b(?:function|feature|funktion)\b[^.\n]*\bavailable\b[^.\n]*\bonly\b",
    re.IGNORECASE,
)


def _is_table_caption(quote: Any) -> bool:
    """A caption titles its own table ("Table38 BAT Port Quantity …")."""
    return isinstance(quote, str) and TABLE_CAPTION.search(quote) is not None


def _is_feature_availability_note(quote: Any) -> bool:
    """A capability note narrows a feature, not a table's model membership."""
    return isinstance(quote, str) and FEATURE_AVAILABILITY.search(quote) is not None
