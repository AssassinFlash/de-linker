"""Derive answer rows, their surviving section labels and the exact required footnotes."""

from __future__ import annotations

import hashlib
import re
from collections.abc import Sequence

from linker_genie.source_models import (
    family_labels,
    mentions_other_model,
    model_shapes,
    unknown_models,
)
from linker_genie.table_axes import (
    Axis,
    ProjectionTable,
    aligned_column,
    model_axis,
    model_axis_data,
)
from linker_genie.table_cells import (
    aligned_property,
    cell_at,
    external_axis,
    row_context,
    section_before,
    single_section,
    value_column_start,
)
from linker_genie.table_spans import SourceCell, SourceFootnote, footnote_text, inside


def _incomplete_pair(
    label: SourceCell, value: SourceCell, *, allow_notes: bool
) -> bool:
    """Apply the same completeness checks to a fixed or a model-specific column."""
    return (
        label["column_header"]
        or value["column_header"]
        or label["row_section"]
        or value["row_section"]
        or not label["text"].strip()
        or not value["text"].strip()
        # A trailing separator is a cut-off list, not a complete rating.
        or value["text"].rstrip().endswith("/")
        # In the Lynx source parse a shared value lost the word before its
        # parenthetical qualifier. An orphan qualifier is not a complete fact.
        or re.match(r"^\((?:integrated|optional)\)(?:\s*;|\s*$)", value["text"], re.I)
        is not None
        or any("|" in cell["text"] or "\n" in cell["text"] for cell in [label, value])
        # A parser-merged pair of different unit-bearing properties is not a
        # single field. The source cannot tell which value belongs to which.
        or len(re.findall(r"\[[^\]]+\]", label["text"])) > 1
        or any(
            value["text"].count(left) != value["text"].count(right)
            for left, right in [("(", ")"), ("[", "]")]
        )
        # A star or dagger points to a source qualification. Without a separately
        # proven applicable footnote, the bare rating must not become an answer.
        or (
            not allow_notes
            and any(
                re.search(r"[*†‡]+(?:\s*\d+)?\s*$", cell["text"]) is not None
                for cell in (label, value)
            )
        )
    )


def row_cells_single(cells: Sequence[SourceCell], row: int) -> tuple[str, str] | None:
    """Original property/value pair of a two-column single-model table.

    Same integrity rules as _row_cells, but the value column is fixed: there is
    no multi-model axis whose physical order could need proving, so the axis
    alignment check is replaced by the strict single value column (exactly
    column 1, never merged across columns or rows).
    """
    label, value = cell_at(cells, row, 0), cell_at(cells, row, 1)
    if (
        row <= 0
        or label is None
        or value is None
        or label["col_end"] != 1
        or value["col_start"] != 1
        or value["col_end"] != 2
        or label["row_start"] != row
        or label["row_end"] != row + 1
        or value["row_start"] != row
        or value["row_end"] != row + 1
        or _incomplete_pair(label, value, allow_notes=False)
    ):
        return None
    if not aligned_property(cells, label, value):
        return None
    return label["text"], value["text"]


def _row_cells(
    cells: Sequence[SourceCell], row: int, column: int, axis: Axis
) -> tuple[str, str] | None:
    """Original property and value; a blank neighbour never inherits a value."""
    external = external_axis(cells)
    offset = value_column_start(cells)
    native_column = column + offset - 1
    label, value = cell_at(cells, row, 0), cell_at(cells, row, native_column)
    if (
        row < 0
        or (row == 0 and (external is None or not external["first_row_is_data"]))
        or label is None
        or value is None
        # A jointly spanning label and value do not provide a new reading on
        # each covered row. At least one of the two must actually start here.
        or (label["row_start"] != row and value["row_start"] != row)
        or label["col_end"] != offset
        or value["col_start"] < offset
        or _incomplete_pair(label, value, allow_notes=external is not None)
        or (
            re.search(
                r"\b(?:W\s*[×x*]\s*H\s*[×x*]\s*D|B\s*[×x*]\s*H\s*[×x*]\s*T)\b",
                label["text"],
                re.I,
            )
            and len(re.findall(r"(?<=\d)\s*[×x*]\s*(?=\d)", value["text"])) < 2
        )
        # The native ESA battery table has a multi-column value whose first
        # word was lost by the parser. Keep only its independent model cells.
        or (
            external is None
            and offset > 1
            and value["col_end"] - value["col_start"] != 1
        )
    ):
        return None
    if external is not None and (
        # A detached header does not establish that a parser-merged body cell
        # applies across multiple columns or rows.
        value["col_start"] > native_column
        or value["col_end"] <= native_column
        or any(
            cell["row_start"] != row or cell["row_end"] != row + 1
            for cell in (label, value)
        )
        or label["bbox"] is None
        or value["bbox"] is None
        or not inside(label["bbox"], external["table_bbox"])
        or not inside(value["bbox"], external["table_bbox"])
    ):
        return None
    if not aligned_property(cells, label, value):
        return None
    # A reviewer can establish full width for a specific printed row. Never
    # infer it from another row, an external axis, or a partial column span.
    shared = (
        isinstance(cells, ProjectionTable)
        and row in cells.reviewed_shared_rows
        and external is None
        and value["col_start"] == offset == 1
        and value["col_end"] == offset + len(axis[0])
        and value["row_start"] == row
        and value["row_end"] == row + 1
    )
    if not shared and not aligned_column(axis, value, column, offset):
        return None
    return label["text"], value["text"]


def row_footnotes(
    cells: Sequence[SourceCell], row: int, column: int
) -> list[SourceFootnote] | None:
    """Every marker affecting a row needs one complete original PDF note."""
    external = external_axis(cells)
    offset = value_column_start(cells)
    label, value = cell_at(cells, row, 0), cell_at(cells, row, column + offset - 1)
    if label is None or value is None:
        return None
    context = section_before(cells, row)
    section = context[1] if context else ""
    if section is None:
        # Competing headings may have different models or note requirements.
        return None
    # These source sections spell out their STS requirement inline. It is
    # rendered with the row; the asterisk does not refer to a separate note.
    if section in {
        "AC Output Data (Back-up)*requires additional STS box",
        "AC Ausgangsdaten (Notstrom)*erfordert eine zusätzliche STS-Box",
    }:
        section = section.replace("*", " ")
    original = " ".join([section, label["text"], value["text"]])
    markers = [
        match.group().replace(" ", "")
        for match in re.finditer(r"[*†‡]\s*\d*", original)
    ]
    if not markers:
        return []
    if any(re.fullmatch(r"\*\d+", marker) is None for marker in markers):
        return None
    if external is None:
        return None
    output: list[SourceFootnote] = []
    for marker in dict.fromkeys(markers):
        notes = [
            note
            for note in external["footnotes"]
            if note["text"].startswith(marker + ":")
        ]
        if len(notes) != 1:
            return None
        output.append(notes[0])
    return output


def render_projection(
    cells: Sequence[SourceCell], column: int, rows: Sequence[int]
) -> str | None:
    """Reconstruct the exact answer text; no numeric inference or alias expansion."""
    axis = model_axis_data(cells)
    external = external_axis(cells)
    if (
        axis is None
        or not 1 <= column <= len(axis[0])
        or "*" in axis[0][column - 1]
        or not rows
        or any(
            type(row) is not int
            or row < 0
            or (row == 0 and (external is None or not external["first_row_is_data"]))
            for row in rows
        )
        or list(rows) != sorted(set(rows))
    ):
        return None
    return _render(cells, column, rows, axis[0][column - 1], axis)


def _render(
    cells: Sequence[SourceCell],
    column: int,
    rows: Sequence[int],
    model: str,
    axis: Axis | None,
) -> str | None:
    """Use the same source order, context and note text in both projection modes."""
    heading = cell_at(cells, 0, 0)
    label = (
        heading["text"]
        if heading and heading["text"] and "external_axis" not in heading
        else "Model"
    )
    if "|" in label or "\n" in label:
        return None
    lines = [f"| {label} | {model} |"]
    previous_context = None
    notes: dict[str, SourceFootnote] = {}
    for row in rows:
        pair = (
            _row_cells(cells, row, column, axis)
            if axis is not None
            else row_cells_single(cells, row)
        )
        required = row_footnotes(cells, row, column)
        if pair is None or required is None:
            return None
        for note in required:
            notes[note["text"].split(":", 1)[0]] = note
        context = (
            row_context(cells, row) if axis is not None else single_section(cells, row)
        )
        if axis is None and previous_context and context is None:
            return None
        if context is not None and context != previous_context:
            if "|" in context[1] or "\n" in context[1]:
                return None
            lines.append(f"| {context[1]} |  |")
        lines.append("| " + " | ".join(pair) + " |")
        previous_context = context
    for note in notes.values():
        lines.append(f"{footnote_text(note['text'])} (p. {note['pdf_span']['page']})")
    return "\n".join(lines)


def safe_rows(
    cells: Sequence[SourceCell],
    column: int,
    rows: Sequence[int],
    model: str,
    known_labels: Sequence[str],
) -> bool:
    """Finer model references never borrow the host column's permission.

    Unresolved model-like fields are localized to their row. They do not make
    independent native power/current rows unusable for the current product.
    """
    axis = model_axis_data(cells)
    if axis is None:
        return False
    own = model.casefold()
    external = external_axis(cells)
    for row in rows:
        pair = _row_cells(cells, row, column, axis)
        if pair is None:
            return False
        context = row_context(cells, row)
        if external is not None:
            barriers = [
                number for number in external["section_barriers"] if number < row
            ]
            if not barriers:
                if not external["first_row_is_data"] or context is not None:
                    return False
            else:
                if (
                    barriers[-1] not in external["section_rows"]
                    or context is None
                    or context[0] != barriers[-1]
                ):
                    return False
                section = cell_at(cells, barriers[-1], 0)
                if (
                    section is None
                    or section["row_start"] != barriers[-1]
                    or section["row_end"] != barriers[-1] + 1
                    or section["col_start"] != 0
                    or section["col_end"] != external["value_col_start"]
                    or section["bbox"] is None
                    or section["bbox_origin"] != "TOPLEFT"
                    or not inside(section["bbox"], external["table_bbox"])
                ):
                    return False
        notes = row_footnotes(cells, row, column)
        if notes is None:
            return False
        text = " ".join(
            [*(context[1:2] if context else ()), *pair, *(n["text"] for n in notes)]
        )
        if not row_text_is_safe(text, own, known_labels):
            return False
    return True


def row_text_is_safe(text: str, own: str, labels: Sequence[str]) -> bool:
    """A row's full text names no other model and no unresolved model code."""
    known = {label.casefold() for label in labels if label}
    # The manufacturer's capacity-test note gives a charge/discharge C-rate.
    rated_text = re.sub(r"\b\d+\.\d+C(?= charge & discharge\b)", "", text)
    if mentions_other_model(text, own, known) or unknown_models(
        rated_text,
        {own},
        model_shapes(known),
        section=True,
        families=family_labels(known),
    ):
        return False
    return True


def safe_rows_single(
    cells: Sequence[SourceCell],
    rows: Sequence[int],
    model: str,
    known_labels: Sequence[str],
) -> bool:
    """Row-local model safety for a two-column single-model table (#900 §9.1).

    Same judgment as safe_rows without the external-axis machinery: a row
    naming any other or unresolved model denies itself, never the table.
    """
    own = model.casefold()
    # The rendered heading replaces a chemistry/category cell with the cover
    # model. A failed physical axis check must not erase a different model.
    known = {label.casefold() for label in known_labels if label}
    for cell in cells:
        if cell["row_start"] == 0 and (
            mentions_other_model(cell["text"], own, known)
            or unknown_models(cell["text"], {own}, model_shapes(known))
        ):
            return False
    for row in rows:
        pair = row_cells_single(cells, row)
        if pair is None:
            return False
        context = row_context(cells, row)
        notes = row_footnotes(cells, row, 1)
        if notes is None:
            return False
        text = " ".join(
            [*(context[1:2] if context else ()), *pair, *(n["text"] for n in notes)]
        )
        if not row_text_is_safe(text, own, known_labels):
            return False
    return True


def projection_id(sha: str, page: int, table: str, model: str, text: str) -> str:
    """A new answer unit cannot reuse the original multi-model chunk identity."""
    digest = hashlib.sha256(f"{table}\0{model}\0{text}".encode()).hexdigest()[:16]
    return f"{sha[:12]}-p{page}-model-{digest}"


def render_single_model(
    cells: Sequence[SourceCell], rows: Sequence[int], model: str
) -> str | None:
    """Attribute/value projection of a two-column table for its single model.

    Same output shape as render_projection: the header line names the property
    column and the model, every body line is the original property/value pair,
    and no numeric inference or alias expansion happens. The axis label is the
    preceding declaration's model, not the native header cell (a
    single-model table's header is a chemistry or category text, e.g.
    'Battery Data | LFP (LiFePO4)'). Row 0 is the native header row and is
    never projected.
    """
    if (
        max((cell["col_end"] for cell in cells), default=0) != 2
        or model_axis(cells) is not None
        or not model
        or "|" in model
        or "\n" in model
        or not rows
        or any(type(row) is not int or row <= 0 for row in rows)
        or list(rows) != sorted(set(rows))
    ):
        return None
    return _render(cells, 1, rows, model, None)
