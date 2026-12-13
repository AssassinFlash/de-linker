"""Resolve model columns from the printed header or a physically anchored external axis."""

from __future__ import annotations

import re
from collections.abc import Sequence

from linker_genie import manual_tables
from linker_genie.source_models import (
    family_labels,
    model_pattern,
    model_shapes,
    unknown_models,
)
from linker_genie.table_cells import (
    CellGrid,
    aligned_property,
    cell_at,
    cells_digest,
    value_column_start,
)
from linker_genie.table_spans import (
    TOKEN,
    SourceCell,
    inside,
    nearest_column,
)


def _axis_labels(text: str) -> list[str]:
    # Preserve a source-qualified model as the literal, non-interchangeable
    # column label. The physical span must include the same suffix.
    if re.fullmatch(r"GW\d+K-ET-10\*\d+", text):
        return [text]
    tokens = TOKEN.findall(text)
    labels = [
        token
        for token in tokens
        if any(c.isalpha() for c in token) and any(c.isdigit() for c in token)
    ]
    # A few native heading cells also contain the first numeric value. It is
    # not an extra model and is never emitted as a property value from the axis.
    residual = text
    for token in tokens:
        if token in labels or not any(c.isalpha() for c in token):
            residual = residual.replace(token, "", 1)
    return labels if not residual.strip(" \t,;•⚫") else []


type Axis = tuple[list[str], list[float], tuple[float, float]]


def _external_axis_data(cells: Sequence[SourceCell], width: int) -> Axis | None:
    """Prove a detached native text header against the PDF and table geometry.

    The parser must have recorded the immediately preceding native text items.
    Each model token or wrapped fragment must match its original Docling
    character range and visible PDF glyph box. Only physical x positions
    establish the column order.
    """
    owners = [cell for cell in cells if "external_axis" in cell]
    if len(owners) != 1:
        return None
    owner = owners[0]
    evidence = owner["external_axis"]
    offset = evidence["value_col_start"]
    first_data = evidence["first_row_is_data"]
    if (
        owner["row_start"] != 0
        or owner["row_end"] != 1
        or owner["col_start"] != 0
        or owner["col_end"] != offset
        or not owner["text"]
        or (
            not first_data
            and any(
                cell is not owner
                and cell["row_start"] == 0
                and cell["col_end"] > offset
                for cell in cells
            )
        )
    ):
        return None
    if first_data:
        first_value = cell_at(cells, 0, offset)
        if (
            owner["column_header"]
            or owner["row_section"]
            or first_value is None
            or first_value["col_start"] != offset
            or first_value["row_section"]
            or not first_value["text"]
        ):
            return None
    source_text = evidence["source_text"]
    match = re.fullmatch(
        r"(?:technical data|technische daten)\s+(.+)",
        source_text,
        re.IGNORECASE | re.DOTALL,
    )
    if match is None:
        return None
    spans, native = evidence["model_spans"], evidence["source_spans"]
    labels = [span["text"] for span in spans]
    if (
        len(labels) < 2
        or len(labels) != width - offset
        or len({s.casefold() for s in labels}) != len(labels)
        or any(_axis_labels(label) != [label] for label in labels)
        or TOKEN.sub("", match[1]).strip()
    ):
        return None
    if first_data:
        native_first = " ".join(
            cell["text"] for cell in cells if cell["row_start"] == 0
        )
        if (
            any(model_pattern(label).search(native_first) for label in labels)
            or unknown_models(
                native_first,
                set(),
                model_shapes(labels),
                families=family_labels(set(labels)),
            )
            or any(
                "-" in token
                and any(c.isalpha() for c in token)
                and any(c.isdigit() for c in token)
                for token in TOKEN.findall(native_first)
            )
        ):
            return None
    size = (spans[0]["page_size"][0], spans[0]["page_size"][1])
    page_box = (0.0, 0.0, *size)
    table_box = evidence["table_bbox"]
    if (
        not (
            0 <= table_box[0] < table_box[2] <= size[0]
            and 0 <= table_box[1] < table_box[3] <= size[1]
        )
        or owner["bbox"] is None
        or owner["bbox_origin"] != "TOPLEFT"
        or not inside(owner["bbox"], table_box)
        or any(
            tuple(s["page_size"]) != size
            or s["page"] != spans[0]["page"]
            or s["source_sha256"] != spans[0]["source_sha256"]
            for s in spans
        )
    ):
        return None
    # The source item must be wholly represented by its original nonoverlapping
    # Docling text ranges, and its visible boxes must sit above this table.
    native = sorted(native, key=lambda item: item["char_start"])
    if any(
        a["char_end"] > b["char_start"]
        for a, b in zip(native, native[1:], strict=False)
    ) or any(
        not char.isspace()
        and not any(item["char_start"] <= i < item["char_end"] for item in native)
        for i, char in enumerate(source_text)
    ):
        return None
    if any(
        not inside(item["bbox"], page_box)
        or item["bbox"][0] < 0
        or item["bbox"][2] > size[0]
        or item["bbox"][1] < 0
        or item["bbox"][3] > table_box[1]
        for item in native
    ):
        return None
    offsets = sorted((s["char_start"], s["char_end"]) for s in spans)
    if any(a[1] > b[0] for a, b in zip(offsets, offsets[1:], strict=False)):
        return None
    ordered = sorted(spans, key=lambda s: (s["bbox"][0] + s["bbox"][2]) / 2)
    if any(
        a["bbox"][2] >= b["bbox"][0] for a, b in zip(ordered, ordered[1:], strict=False)
    ) or max(s["bbox"][1] for s in spans) >= min(s["bbox"][3] for s in spans):
        return None
    tokens = list(TOKEN.finditer(source_text, match.start(1)))
    used: set[tuple[int, int]] = set()
    for span in ordered:
        if (
            not table_box[0] <= (span["bbox"][0] + span["bbox"][2]) / 2 <= table_box[2]
            or span["bbox"][3] > table_box[1]
        ):
            return None
        fragments = span.get("fragments", [])
        pieces = (
            [
                (part["text"] + ("-" if i < len(fragments) - 1 else ""), part["bbox"])
                for i, part in enumerate(fragments)
            ]
            if fragments
            else [(span["text"], span["bbox"])]
        )
        for piece, box in pieces:
            matches = [
                token
                for token in tokens
                if token[0].casefold() == piece.casefold()
                and any(
                    item["char_start"]
                    <= token.start()
                    < token.end()
                    <= item["char_end"]
                    and inside(box, item["bbox"])
                    for item in native
                )
            ]
            if len(matches) != 1 or matches[0].span() in used:
                return None
            used.add(matches[0].span())
    if used != {token.span() for token in tokens}:
        return None
    positions = [(s["bbox"][0] + s["bbox"][2]) / 2 for s in ordered]
    # At least one original row must independently demonstrate all value
    # columns. A merged or missing cell cannot establish the detached axis.
    rows = sorted({cell["row_start"] for cell in cells if cell["row_start"] > 0})
    for row in rows:
        label = cell_at(cells, row, 0)
        values = [cell_at(cells, row, column) for column in range(offset, width)]
        if (
            label is None
            or label["col_start"] != 0
            or label["col_end"] != offset
            or label["row_start"] != row
            or label["row_end"] != row + 1
            or label["column_header"]
            or label["row_section"]
            or not label["text"]
            or label["bbox"] is None
            or label["bbox_origin"] != "TOPLEFT"
            or not inside(label["bbox"], table_box)
            or any(
                cell is None
                or cell["col_start"] != col
                or cell["col_end"] != col + 1
                or cell["row_start"] != row
                or cell["row_end"] != row + 1
                or cell["column_header"]
                or cell["row_section"]
                or not cell["text"]
                or cell["bbox"] is None
                or cell["bbox_origin"] != "TOPLEFT"
                or not inside(cell["bbox"], table_box)
                or not aligned_property(cells, label, cell)
                or nearest_column(positions, (cell["bbox"][0] + cell["bbox"][2]) / 2)
                != col - offset + 1
                for col, cell in enumerate(values, offset)
            )
        ):
            continue
        return [span["text"] for span in ordered], positions, size
    return None


class ProjectionTable(CellGrid):
    """Prove the printed column order once for this table, never across reads."""

    def __init__(self, cells: Sequence[SourceCell]) -> None:
        super().__init__(cells)
        self.axis = _detect_axis(self)
        self.reviewed_shared_rows: tuple[int, ...] = ()

    @classmethod
    def from_source(
        cls, cells: Sequence[SourceCell], sha: str, table: str
    ) -> ProjectionTable:
        grid = cls(cells)
        review = manual_tables.FULL_WIDTH_CELLS.get((sha, table))
        if review and cells_digest(grid) == review[0]:
            grid.reviewed_shared_rows = review[1]
        return grid


def model_axis_data(cells: Sequence[SourceCell]) -> Axis | None:
    return cells.axis if isinstance(cells, ProjectionTable) else _detect_axis(cells)


def _detect_axis(
    cells: Sequence[SourceCell],
) -> Axis | None:
    """The first native header row supplies one exact ordered label per column.

    A merged model-list cell needs one original physical text span per value
    column; its extracted string order is not trusted. An ambiguous or incomplete
    axis cannot be repaired by current-product names or parameter values.
    """
    width = max((cell["col_end"] for cell in cells), default=0)
    if width < 2:
        return None
    if any("external_axis" in cell for cell in cells):
        return _external_axis_data(cells, width)
    axis: list[str] = []
    positions: list[float] = []
    page_size: tuple[float, float] | None = None
    col = value_column_start(cells)
    while col < width:
        cell = cell_at(cells, 0, col)
        if (
            cell is None
            or cell["row_start"] != 0
            or cell["row_end"] != 1
            or not cell["column_header"]
            or cell["col_start"] != col
        ):
            return None
        labels = _axis_labels(cell["text"])
        if len(labels) != cell["col_end"] - cell["col_start"]:
            return None
        # A single-label native header needs the same visible text-layer proof
        # as a merged one. Logical offsets cannot make hidden/off-crop text
        # into the axis of a displayed table.
        spans = cell.get("model_spans", [])
        box = cell["bbox"]
        if (
            len(spans) != len(labels)
            or sorted(s["text"].casefold() for s in spans)
            != sorted(label.casefold() for label in labels)
            or box is None
            or cell["bbox_origin"] != "TOPLEFT"
        ):
            return None
        ordered = sorted(spans, key=lambda s: (s["bbox"][0] + s["bbox"][2]) / 2)
        if any(
            a["bbox"][2] >= b["bbox"][0]
            for a, b in zip(ordered, ordered[1:], strict=False)
        ):
            return None
        for span in ordered:
            sx, sy = (
                (span["bbox"][0] + span["bbox"][2]) / 2,
                (span["bbox"][1] + span["bbox"][3]) / 2,
            )
            if not (
                box[0] <= sx <= box[2]
                and min(box[1], box[3]) <= sy <= max(box[1], box[3])
            ):
                return None
            size = (span["page_size"][0], span["page_size"][1])
            if page_size is not None and page_size != size:
                return None
            page_size = size
            positions.append(sx)
        labels = [span["text"] for span in ordered]
        axis.extend(labels)
        col = cell["col_end"]
    if (
        len({label.casefold() for label in axis}) != len(axis)
        or any(a >= b for a, b in zip(positions, positions[1:], strict=False))
        or page_size is None
    ):
        return None
    return axis, positions, page_size


def model_axis(cells: Sequence[SourceCell]) -> list[str] | None:
    data = model_axis_data(cells)
    return list(data[0]) if data is not None else None


def aligned_column(
    axis: Axis,
    value: SourceCell,
    column: int,
    offset: int,
) -> bool:
    """Check the value against the same physical axis used to select this column."""
    box = value["bbox"]
    if box is None or value["bbox_origin"] != "TOPLEFT":
        return False
    _, positions, size = axis
    if not (
        0 <= box[0] < box[2] <= size[0]
        and 0 <= min(box[1], box[3]) < max(box[1], box[3]) <= size[1]
    ):
        return False
    centre = (box[0] + box[2]) / 2
    if value["col_end"] - value["col_start"] > 1:
        first = value["col_start"] - offset
        last = value["col_end"] - offset - 1
        if not 0 <= first < last < len(positions):
            return False
        midpoint = (positions[first] + positions[last]) / 2
        # The native cell explicitly spans these columns, and the one visible
        # source value must occupy their centre rather than an individual model's
        # position. A wide or parser-shifted value cannot prove sharing merely
        # by reaching the midpoint with its edge.
        return (
            value["col_start"] <= column + offset - 1 < value["col_end"]
            and box[0] <= midpoint <= box[2]
            and abs(centre - midpoint)
            < min(abs(centre - x) for x in positions[first : last + 1])
        )
    nearest = nearest_column(positions, centre)
    return (
        nearest is not None
        and value["col_start"] <= nearest + offset - 1 < value["col_end"]
        and value["col_start"] <= column + offset - 1 < value["col_end"]
    )
