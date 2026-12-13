"""Authorize reconstructed table passages against the current Woo product.

The offline compiler and the serving index use the same model, section,
physical and source checks. Re-export their shared vocabulary here.
"""

from __future__ import annotations

import hashlib
import re
from collections.abc import Mapping, Sequence
from typing import Any

from linker_genie.manual_tables import regional_label, reviewed_rows
from linker_genie.model_aliases import woo_model
from linker_genie.source_models import model_pattern
from linker_genie.table_axes import (
    ProjectionTable,
    model_axis,
)
from linker_genie.table_cells import (
    cell_at,
    cells_digest,
    read_cells,
    single_section,
)
from linker_genie.table_compatibility import (
    COMPATIBILITY_STATEMENT,
    OVERVIEW_ARM_NOTES,
    OVERVIEW_POWER_NOTES,
    OVERVIEW_SECTIONS,
    compatibility_batteries,
    compatibility_inverters,
    compatibility_pair_id,
    compatibility_pair_text,
    compatibility_row_in_source,
    overview_id,
    overview_notes,
    overview_row,
    overview_row_in_source,
    overview_text,
    valid_compatibility_pair,
    valid_compatibility_series,
)
from linker_genie.table_coverage import (
    independent_projection,
    page_declarations_match,
    reviewed_pairs,
    unqualified_table_columns,
)
from linker_genie.table_rows import (
    projection_id,
    render_projection,
    render_single_model,
    row_cells_single,
    row_footnotes,
    row_text_is_safe,
    safe_rows,
    safe_rows_single,
)
from linker_genie.table_spans import (
    MIN_WRAPPED_STEM,
    TOKEN,
    ExternalAxis,
    SourceCell,
    SourceFootnote,
    SourceFragment,
    SourceSpan,
    SourceTextSpan,
    SourceWordWrap,
    display_cell_text,
    native_chunk_id_matches,
    pdf_footnote_pattern,
    subtitle_above_title,
    valid_word_wrap,
)

__all__ = [
    "COMPATIBILITY_STATEMENT",
    "ExternalAxis",
    "MIN_WRAPPED_STEM",
    "OVERVIEW_ARM_NOTES",
    "OVERVIEW_POWER_NOTES",
    "OVERVIEW_SECTIONS",
    "SourceCell",
    "SourceFootnote",
    "SourceFragment",
    "SourceSpan",
    "SourceTextSpan",
    "SourceWordWrap",
    "TOKEN",
    "cell_at",
    "cells_digest",
    "compatibility_batteries",
    "compatibility_inverters",
    "compatibility_pair_id",
    "compatibility_pair_text",
    "compatibility_row_in_source",
    "display_cell_text",
    "external_axis_anchored",
    "model_axis",
    "native_chunk_id_matches",
    "overview_id",
    "overview_notes",
    "overview_row",
    "overview_row_in_source",
    "overview_text",
    "pdf_footnote_pattern",
    "projection_id",
    "read_cells",
    "render_projection",
    "render_single_model",
    "reviewed_pairs",
    "row_cells_single",
    "row_footnotes",
    "row_text_is_safe",
    "safe_rows",
    "safe_rows_single",
    "single_section",
    "subtitle_above_title",
    "unqualified_table_columns",
    "valid_compatibility_pair",
    "valid_compatibility_series",
    "valid_projection",
    "valid_single_model_projection",
    "valid_word_wrap",
]


def external_axis_anchored(
    scope: Mapping[str, Any],
    anchors: Mapping[str, Any] | None,
    *,
    required: bool = False,
) -> bool:
    """Compare a projection with separately recorded canonical table evidence."""
    if scope.get("basis") == "table_single_model":
        projection = scope.get("single_model_projection")
        if not isinstance(projection, dict):
            return False
        if not required and anchors is None:
            return True
        return _single_anchor(scope, projection, anchors)
    projection = scope.get("table_projection")
    if not isinstance(projection, dict):
        return False
    if not required and "axis_source" not in projection:
        return True
    source_ids = scope.get("source_chunk_ids")
    if not isinstance(source_ids, list) or not isinstance(anchors, Mapping):
        return False
    fields = (
        "source_sha256",
        "source_page",
        "source_table",
        "source_cells_sha256",
    )
    return any(
        isinstance(cid, str)
        and isinstance(anchors.get(cid), Mapping)
        and all(anchors[cid].get(field) == projection.get(field) for field in fields)
        and anchors[cid].get("axis_source", []) == projection.get("axis_source", [])
        and isinstance(projection.get("footnote_sources", []), list)
        and isinstance(anchors[cid].get("footnote_sources", []), list)
        and all(
            source in anchors[cid].get("footnote_sources", [])
            for source in projection.get("footnote_sources", [])
        )
        for cid in source_ids
    )


def _single_anchor(
    scope: Mapping[str, Any],
    projection: Mapping[str, Any],
    anchors: Mapping[str, Any] | None,
) -> bool:
    """Check the native owner and the original reading-order chain, independently of the projection."""
    refs = scope.get("source_chunk_ids")
    declaration = projection.get("declaration")
    if (
        not isinstance(anchors, Mapping)
        or not isinstance(refs, list)
        or not isinstance(declaration, dict)
    ):
        return False
    fields = ("source_sha256", "source_page", "source_table", "source_cells_sha256")
    for cid in refs:
        anchor = anchors.get(cid) if isinstance(cid, str) else None
        if not isinstance(anchor, dict) or any(
            anchor.get(k) != projection.get(k) for k in fields
        ):
            continue
        native, preceding = anchor.get("native_ids"), anchor.get("preceding")
        if (
            isinstance(native, list)
            and native
            and cid == native[0]
            and all(isinstance(i, str) and i in refs for i in native)
            and isinstance(preceding, list)
            and all(isinstance(item, str) for item in preceding)
            and declaration.get("chunk_id") in preceding
        ):
            origins = anchor.get("axis_source")
            sha, page = anchor.get("source_sha256"), anchor.get("source_page")
            model = projection.get("model")
            if (
                not isinstance(sha, str)
                or type(page) is not int
                or not isinstance(model, str)
                or not isinstance(origins, list)
                or any(
                    not isinstance(row, dict)
                    or not isinstance(row.get("chunk_id"), str)
                    or not isinstance(row.get("text"), str)
                    or not native_chunk_id_matches(
                        sha, page, "text", row["text"], row["chunk_id"]
                    )
                    for row in origins
                )
                or [row["chunk_id"] for row in origins]
                != [i for i in preceding if i.startswith(f"{sha[:12]}-p{page}-")]
            ):
                return False
            return page_declarations_match(
                model,
                [row["text"] for row in origins],
                sha,
                str(anchor["source_table"]),
                str(anchor["source_cells_sha256"]),
            )
    return False


def _verified_table(
    scope: Mapping[str, Any],
    value: Mapping[str, Any],
    product_ids: Sequence[int],
    products: Mapping[int, Mapping[str, Any]],
    sha: str,
) -> ProjectionTable | None:
    """Bind one current product to its precise native cells and source references."""
    pid = value.get("product_id")
    cells = read_cells(value.get("source_cells"))
    if (
        type(pid) is not int
        or list(product_ids) != [pid]
        or scope.get("product_ids") != [pid]
        or pid not in products
        or cells is None
        or value.get("source_sha256") != sha
        or value.get("source_cells_sha256") != cells_digest(cells)
        or not isinstance(value.get("source_table"), str)
        or not value["source_table"]
        or type(value.get("source_page")) is not int
        or value["source_page"] <= 0
        or not isinstance(value.get("source_rows"), list)
        or type(value.get("model_column")) is not int
        or not isinstance(value.get("model"), str)
        or value["model"].casefold() != str(products[pid].get("model", "")).casefold()
        or not isinstance(scope.get("source_chunk_ids"), list)
        or not scope["source_chunk_ids"]
        or not all(isinstance(cid, str) and cid for cid in scope["source_chunk_ids"])
    ):
        return None
    physical = re.match(r"docling:p([0-9]+):", value["source_table"])
    if physical and physical[1] != str(value["source_page"]):
        return None
    if any(
        span["source_sha256"] != sha or span["page"] != value["source_page"]
        for cell in cells
        for span in cell.get("model_spans", [])
    ):
        return None
    return ProjectionTable.from_source(cells, sha, value["source_table"])


def valid_projection(
    scope: Mapping[str, Any],
    product_ids: Sequence[int],
    products: Mapping[int, Mapping[str, Any]],
    *,
    sha: str,
    chunk_id: str,
    text: str,
) -> bool:
    """Store and runtime accept only an exact current-model source projection."""
    value = scope.get("table_projection")
    if not isinstance(value, dict) or scope.get("basis") != "table_projection":
        return False
    cells = _verified_table(scope, value, product_ids, products, sha)
    if cells is None:
        return False
    external = [cell["external_axis"] for cell in cells if "external_axis" in cell]
    if external:
        if len(external) != 1 or any(
            span["source_sha256"] != sha or span["page"] != value["source_page"]
            for span in external[0]["model_spans"]
        ):
            return False
        if any(
            note["pdf_span"]["source_sha256"] != sha
            for note in external[0]["footnotes"]
        ):
            return False
        origins = value.get("axis_source")
        if not isinstance(origins, list) or not origins:
            return False
        if any(
            not isinstance(origin, dict)
            or not isinstance(origin.get("chunk_id"), str)
            or not isinstance(origin.get("text"), str)
            or origin["chunk_id"] not in scope["source_chunk_ids"]
            or not native_chunk_id_matches(
                sha, value["source_page"], "text", origin["text"], origin["chunk_id"]
            )
            for origin in origins
        ) or len({origin["chunk_id"] for origin in origins}) != len(origins):
            return False
        origin_text = "\n".join(origin["text"] for origin in origins)
        if (
            not origin_text.endswith(external[0]["source_text"])
            or origin_text.count(external[0]["source_text"]) != 1
            or (
                len(origin_text) > len(external[0]["source_text"])
                and origin_text[-len(external[0]["source_text"]) - 1] != "\n"
            )
        ):
            return False
    elif "axis_source" in value or "footnote_sources" in value:
        return False
    axis = model_axis(cells)
    column = value["model_column"]
    if axis is None or not 1 <= column <= len(axis):
        return False
    if woo_model(axis[column - 1]) != value["model"].casefold():
        return False
    if external:
        required: dict[str, SourceFootnote] = {}
        for row in value["source_rows"]:
            if type(row) is not int:
                return False
            notes = row_footnotes(cells, row, column)
            if notes is None:
                return False
            required.update({note["text"]: note for note in notes})
        sources = value.get("footnote_sources", [])
        if not isinstance(sources, list) or len(sources) != len(required):
            return False
        for source in sources:
            if not isinstance(source, dict):
                return False
            quote = source.get("quote")
            note = required.pop(quote, None) if isinstance(quote, str) else None
            if (
                note is None
                or source.get("source_id") != note["source_id"]
                or source.get("page") != note["pdf_span"]["page"]
                or source.get("lang") not in ("en", "de")
                or not isinstance(source.get("chunk_id"), str)
                or source["chunk_id"] not in scope["source_chunk_ids"]
                or not isinstance(source.get("text"), str)
                or source["text"].splitlines().count(note["text"]) != 1
                or not native_chunk_id_matches(
                    sha, source["page"], "text", source["text"], source["chunk_id"]
                )
            ):
                return False
        if required:
            return False
    review = value.get("reviewed_section", {})
    if not isinstance(review, dict):
        return False
    approved = reviewed_rows(
        sha,
        value["source_page"],
        value["source_table"],
        value["source_cells_sha256"],
        review,
    )
    if approved is not None and any(
        row not in approved for row in value["source_rows"]
    ):
        return False
    rendered = render_projection(cells, column, value["source_rows"])
    return (
        rendered is not None
        and regional_label(sha, value["source_table"]) + rendered == text
        and safe_rows(
            cells,
            column,
            value["source_rows"],
            value["model"],
            [*(str(p.get("model", "")) for p in products.values()), *axis],
        )
        and value.get("text_sha256") == hashlib.sha256(text.encode()).hexdigest()
        and chunk_id
        == projection_id(
            sha, value["source_page"], value["source_table"], value["model"], text
        )
    )


def valid_single_model_projection(
    scope: Mapping[str, Any],
    product_ids: Sequence[int],
    products: Mapping[int, Mapping[str, Any]],
    *,
    sha: str,
    chunk_id: str,
    text: str,
) -> bool:
    """Store and runtime accept only an exact current-model single-column source.

    The projection is proven by the table's own native cells plus one preceding
    text declaration of exactly this model (#900 §9.1: a single-product
    document's two-column table has no other authorization path). Everything
    is re-derived from the stored cells; nothing is trusted from the
    compile-time decision beyond the recorded anchors.
    """
    value = scope.get("single_model_projection")
    if not isinstance(value, dict) or scope.get("basis") != "table_single_model":
        return False
    cells = _verified_table(scope, value, product_ids, products, sha)
    if cells is None or value["model_column"] != 1:
        return False
    reviewed = reviewed_pairs(sha, value["source_table"], value["source_cells_sha256"])
    if reviewed is not None and not independent_projection(
        scope, sha, value["source_page"]
    ):
        return False
    declaration = value.get("declaration")
    if (
        not isinstance(declaration, dict)
        or not isinstance(declaration.get("chunk_id"), str)
        or declaration["chunk_id"] not in scope["source_chunk_ids"]
        or not isinstance(declaration.get("text"), str)
        or not declaration["text"]
        or type(declaration.get("page")) is not int
        or not 0 < declaration["page"] <= value["source_page"]
        or not native_chunk_id_matches(
            sha,
            declaration["page"],
            "text",
            declaration["text"],
            declaration["chunk_id"],
        )
    ):
        return False
    own = value["model"]
    if not model_pattern(own).search(declaration["text"]) or any(
        str(product.get("model", "")).casefold() != own.casefold()
        and model_pattern(str(product.get("model", ""))).search(declaration["text"])
        for product in products.values()
        if product.get("model")
    ):
        return False
    rendered = render_single_model(cells, value["source_rows"], own)
    return (
        rendered == text
        and safe_rows_single(
            cells,
            value["source_rows"],
            own,
            [*(str(p.get("model", "")) for p in products.values())],
        )
        and value.get("text_sha256") == hashlib.sha256(text.encode()).hexdigest()
        and chunk_id
        == projection_id(sha, value["source_page"], value["source_table"], own, text)
    )
