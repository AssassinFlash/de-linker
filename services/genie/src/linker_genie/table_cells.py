"""Validate the original grid and distinguish property rows from section labels."""

from __future__ import annotations

import hashlib
import json
import math
import re
from collections.abc import Sequence

from linker_genie.table_spans import (
    ExternalAxis,
    SourceCell,
    inside,
    pdf_footnote_pattern,
    valid_box,
    valid_pdf_span,
    valid_word_wrap,
)


def _external_axis(value: object) -> ExternalAxis | None:
    if not isinstance(value, dict):
        return None
    text, items, spans = (
        value.get("source_text"),
        value.get("source_spans"),
        value.get("model_spans"),
    )
    ids = value.get("source_ids")
    sections, barriers = value.get("section_rows"), value.get("section_barriers")
    footnotes = value.get("footnotes")
    value_col_start, first_data = (
        value.get("value_col_start"),
        value.get("first_row_is_data"),
    )
    if (
        not isinstance(ids, list)
        or not ids
        or any(
            not isinstance(item, str) or re.fullmatch(r"#/texts/\d+", item) is None
            for item in ids
        )
        or len(set(ids)) != len(ids)
        or not isinstance(text, str)
        or not text
        or any(" ".join(line.split()) != line or not line for line in text.split("\n"))
        or not valid_box(value.get("table_bbox"))
        or not isinstance(items, list)
        or not items
        or not isinstance(spans, list)
        or not spans
        or not all(valid_pdf_span(span) for span in spans)
        or not isinstance(footnotes, list)
        or type(value_col_start) is not int
        or value_col_start < 1
        or type(first_data) is not bool
        or not isinstance(sections, list)
        or not isinstance(barriers, list)
        or any(type(row) is not int or row < 0 for row in [*sections, *barriers])
        or sections != sorted(set(sections))
        or barriers != sorted(set(barriers))
        or (not first_data and (not barriers or barriers[0] != 0))
        or (first_data and 0 in barriers)
        or not set(sections).issubset(barriers)
    ):
        return None
    for item in items:
        if (
            not isinstance(item, dict)
            or not valid_box(item.get("bbox"))
            or item.get("source_id") not in ids
            or type(item.get("char_start")) is not int
            or type(item.get("char_end")) is not int
            or not 0 <= item["char_start"] < item["char_end"] <= len(text)
        ):
            return None
    lines = text.split("\n")
    if len(ids) != len(lines):
        return None
    start = 0
    for source_id, line in zip(ids, lines, strict=True):
        end = start + len(line)
        if not any(item["source_id"] == source_id for item in items) or any(
            item["source_id"] == source_id
            and not start <= item["char_start"] < item["char_end"] <= end
            for item in items
        ):
            return None
        start = end + 1
    markers: set[str] = set()
    for note in footnotes:
        if not isinstance(note, dict):
            return None
        quote, source_id, native, pdf = (
            note.get("text"),
            note.get("source_id"),
            note.get("source_span"),
            note.get("pdf_span"),
        )
        if (
            not isinstance(quote, str)
            or "\n" in quote
            or "|" in quote
            or re.fullmatch(r"\*\d+:\s+\S.*", quote) is None
            or not isinstance(source_id, str)
            or re.fullmatch(r"#/texts/\d+", source_id) is None
            or not isinstance(native, dict)
            or native.get("source_id") != source_id
            or type(native.get("char_start")) is not int
            or type(native.get("char_end")) is not int
            or native.get("char_start") != 0
            or native.get("char_end") != len(quote)
            or not valid_box(native.get("bbox"))
            or not isinstance(pdf, dict)
            or not valid_pdf_span(pdf)
            or (
                pdf["text"] != quote
                and re.fullmatch(
                    pdf_footnote_pattern(quote, pdf["source_sha256"]), pdf["text"]
                )
                is None
            )
            or pdf["char_end"] - pdf["char_start"] != len(pdf["text"])
            or "fragments" in pdf
            or not (
                0 <= native["bbox"][0] < native["bbox"][2] <= pdf["page_size"][0]
                and 0 <= native["bbox"][1] < native["bbox"][3] <= pdf["page_size"][1]
            )
            or not inside(pdf["bbox"], native["bbox"])
        ):
            return None
        marker = quote.split(":", 1)[0]
        if marker in markers:
            return None
        markers.add(marker)
    return ExternalAxis(
        source_ids=ids,
        source_text=text,
        source_spans=items,
        table_bbox=value["table_bbox"],
        model_spans=spans,
        section_rows=sections,
        section_barriers=barriers,
        footnotes=footnotes,
        value_col_start=value_col_start,
        first_row_is_data=first_data,
    )


def read_cells(value: object) -> tuple[SourceCell, ...] | None:
    """Validate native coordinates without guessing across gaps or overlaps."""
    if not isinstance(value, (list, tuple)) or not value:
        return None
    output: list[SourceCell] = []
    for cell in value:
        if not isinstance(cell, dict):
            return None
        if any(
            type(cell.get(key)) is not int or cell[key] < 0
            for key in ["row_start", "row_end", "col_start", "col_end"]
        ) or any(
            type(cell.get(key)) is not bool
            for key in ["column_header", "row_header", "row_section"]
        ):
            return None
        if (
            cell["row_end"] <= cell["row_start"]
            or cell["col_end"] <= cell["col_start"]
            or not isinstance(cell.get("text"), str)
        ):
            return None
        box = cell.get("bbox")
        if box is not None:
            if (
                not isinstance(box, (tuple, list))
                or len(box) != 4
                or any(type(n) not in (int, float) or not math.isfinite(n) for n in box)
                or cell.get("bbox_origin") not in {"TOPLEFT", "BOTTOMLEFT"}
            ):
                return None
        elif cell.get("bbox_origin") != "":
            return None
        spans = cell.get("model_spans", [])
        if not isinstance(spans, list):
            return None
        # The owning cell supplies the header-containment proof for wraps
        # recovered beyond the glyph-height rule (index.extract).
        if not all(valid_pdf_span(span, cell) for span in spans):
            return None
        external = None
        if "external_axis" in cell:
            external = _external_axis(cell["external_axis"])
            if external is None:
                return None
        wraps = cell.get("word_wraps", [])
        if not isinstance(wraps, list) or not all(
            valid_word_wrap(wrap, cell) for wrap in wraps
        ):
            return None
        typed = SourceCell(
            row_start=cell["row_start"],
            row_end=cell["row_end"],
            col_start=cell["col_start"],
            col_end=cell["col_end"],
            text=cell["text"],
            column_header=cell["column_header"],
            row_header=cell["row_header"],
            row_section=cell["row_section"],
            bbox=(box[0], box[1], box[2], box[3]) if box is not None else None,
            bbox_origin=cell["bbox_origin"],
        )
        if spans:
            typed["model_spans"] = spans
        if external is not None:
            typed["external_axis"] = external
        if wraps:
            typed["word_wraps"] = wraps
        output.append(typed)
    return tuple(output)


def cells_digest(cells: Sequence[SourceCell]) -> str:
    """Bind native text, ordering, spans and role flags together."""
    return hashlib.sha256(
        json.dumps(list(cells), ensure_ascii=False, sort_keys=True).encode()
    ).hexdigest()


class CellGrid(tuple[SourceCell, ...]):
    """One compiler or authorization pass over a fixed native table.

    Keep merged spans intact. Expanding their declared ranges would make work
    depend on the coordinate magnitude and erase overlaps at lookup time.
    """

    def __init__(self, cells: Sequence[SourceCell]) -> None:
        self.rows: dict[int, list[SourceCell]] = {}
        self.starts: set[int] = set()
        self.merged: list[SourceCell] = []
        self.properties = [cell for cell in self if cell["col_start"] == 0]
        for cell in self:
            start = cell["row_start"]
            self.starts.add(start)
            if cell["row_end"] == start + 1:
                self.rows.setdefault(start, []).append(cell)
            else:
                self.merged.append(cell)
        self.external = _external(self)
        self.offset = _column_start(self)
        self.sections = _sections(self)


def cell_at(cells: Sequence[SourceCell], row: int, col: int) -> SourceCell | None:
    """A cell applies only where one original span explicitly covers the slot."""
    if isinstance(cells, CellGrid):
        cells = (*cells.rows.get(row, ()), *cells.merged)
    found = [
        cell
        for cell in cells
        if cell["row_start"] <= row < cell["row_end"]
        and cell["col_start"] <= col < cell["col_end"]
    ]
    return found[0] if len(found) == 1 else None


def _external(cells: Sequence[SourceCell]) -> ExternalAxis | None:
    return next(
        (cell["external_axis"] for cell in cells if "external_axis" in cell), None
    )


def external_axis(cells: Sequence[SourceCell]) -> ExternalAxis | None:
    return cells.external if isinstance(cells, CellGrid) else _external(cells)


def value_column_start(cells: Sequence[SourceCell]) -> int:
    return cells.offset if isinstance(cells, CellGrid) else _column_start(cells)


def _column_start(cells: Sequence[SourceCell]) -> int:
    """Respect an original technical-data heading spanning the label columns."""
    external = external_axis(cells)
    if external is not None:
        return external["value_col_start"]
    heading = cell_at(cells, 0, 0)
    if (
        heading is not None
        and heading["row_start"] == 0
        and heading["row_end"] == 1
        and heading["col_start"] == 0
        and heading["col_end"] > 1
        and heading["column_header"]
        and re.fullmatch(r"(?:Technical Data|Technische Daten)", heading["text"], re.I)
    ):
        return heading["col_end"]
    return 1


def _same_line(label: SourceCell, value: SourceCell) -> bool:
    a, b = label["bbox"], value["bbox"]
    if a is None or b is None or label["bbox_origin"] != value["bbox_origin"]:
        return False
    a_low, a_high = sorted((a[1], a[3]))
    b_low, b_high = sorted((b[1], b[3]))
    return (
        a_low <= (b_low + b_high) / 2 <= a_high
        and b_low <= (a_low + a_high) / 2 <= b_high
    )


def aligned_property(
    cells: Sequence[SourceCell], label: SourceCell, value: SourceCell
) -> bool:
    """Logical row offsets alone cannot prove a property/value relationship.

    Cached native output includes rows shifted by a merged line: e.g. a weight
    label beside a warranty value. Both original bounding-box centres must lie
    inside the other's vertical extent, and no other property centre may share
    that value box. No guessed distance or numeric-value heuristic is used.
    """
    b = value["bbox"]
    if b is None or not _same_line(label, value):
        return False
    b_low, b_high = sorted((b[1], b[3]))
    b_mid = (b_low + b_high) / 2
    for other in cells.properties if isinstance(cells, CellGrid) else cells:
        if (
            other is label
            or other["col_start"] != 0
            or other["col_end"] > label["col_end"]
            or other["column_header"]
            or other["row_section"]
            or not other["text"]
            or other["bbox"] is None
        ):
            continue
        box = other["bbox"]
        if other["bbox_origin"] != value["bbox_origin"]:
            return False
        low, high = sorted((box[1], box[3]))
        if low <= b_mid <= high or b_low <= (low + high) / 2 <= b_high:
            return False
    return True


def _sections(cells: Sequence[SourceCell]) -> list[tuple[int, str | None]]:
    external = external_axis(cells)
    offset = value_column_start(cells)
    # Check each value cell once. A merged cell covers every label in its
    # half-open row span, so retain intervals rather than expanding row ranges.
    occupied: set[int] = set()
    merged: list[tuple[int, int]] = []
    if offset == 1 and external is None:
        for other in cells:
            if other["col_start"] >= offset and other["text"]:
                start, end = other["row_start"], other["row_end"]
                if end == start + 1:
                    occupied.add(start)
                elif end > start:
                    merged.append((start, end))
    sections = [
        (cell["row_start"], cell["text"])
        for cell in cells
        if cell["col_start"] == 0
        and cell["text"]
        and (
            cell["row_start"] in external["section_rows"]
            if external is not None
            else (
                cell["row_section"]
                or (
                    offset == 1
                    and cell["col_end"] == offset
                    and not cell["column_header"]
                    and cell["row_start"] not in occupied
                    and not any(
                        start <= cell["row_start"] < end for start, end in merged
                    )
                )
            )
        )
    ]
    grouped: dict[int, set[str]] = {}
    for number, text in sections:
        grouped.setdefault(number, set()).add(text)
    return [
        (number, next(iter(texts)) if len(texts) == 1 else None)
        for number, texts in sorted(grouped.items(), reverse=True)
    ]


def section_before(
    cells: Sequence[SourceCell], row: int
) -> tuple[int, str | None] | None:
    """Distinguish the lack of a heading from a heading with conflicting text."""
    sections = cells.sections if isinstance(cells, CellGrid) else _sections(cells)
    for number, text in sections:
        if number < row:
            return number, text
    return None


def row_context(cells: Sequence[SourceCell], row: int) -> tuple[int, str] | None:
    section = section_before(cells, row)
    if section is None or section[1] is None:
        return None
    return section[0], section[1]


def single_section(cells: Sequence[SourceCell], row: int) -> tuple[int, str] | None:
    """A property opposite a shifted value cannot label the rows below.

    Do not fall back to a previous section. Retain the raw candidate when
    checking source qualifications and mentions of other models.
    """
    context = row_context(cells, row)
    if not context:
        return None
    label = cell_at(cells, context[0], 0)
    if label is None:
        return None
    if not label["row_section"] and any(
        other["col_start"] == 1 and other["text"] and _same_line(label, other)
        for other in cells
    ):
        return None
    return context
