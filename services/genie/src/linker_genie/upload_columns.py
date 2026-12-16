"""Read a named model's scalar cells from a physically ruled PDF text table."""

from __future__ import annotations

import ctypes
import math
import re
from collections import defaultdict
from collections.abc import Callable
from dataclasses import dataclass
from typing import Any

import pypdfium2.raw as raw
from PIL import Image, ImageChops

from linker_genie.imaging import TARGET_PIXELS
from linker_genie.source_models import model_pattern
from linker_genie.table_projection import row_text_is_safe

Box = tuple[float, float, float, float]
Span = tuple[float, float]
# Adjacent endpoints in a manufacturer's transformed paths can differ by 0.001 pt.
JOIN = 0.01
NUMBER = re.compile(r"[+\-−]?\d+(?:[.,]\d+)?")
# A scalar needs its own printed unit. A footnote, second unit or numeric
# qualification requires stronger evidence than an isolated row provides.
PROPERTY = re.compile(r"[^\d|[\]*†‡]+\[[^\d|[\]*†‡]+\][^\d|[\]*†‡]*")


@dataclass
class Field:
    text: str
    box: Box
    obj: Any


def _inside(inner: Box, outer: Box) -> bool:
    return (
        outer[0] <= inner[0] < inner[2] <= outer[2]
        and outer[1] <= inner[1] < inner[3] <= outer[3]
    )


def _intersects(a: Box, b: Box) -> bool:
    return a[0] < b[2] and b[0] < a[2] and a[1] < b[3] and b[1] < a[3]


def _rules(
    page: Any,
    active_unclipped: Callable[[Any], bool],
) -> tuple[dict[Span, set[float]], list[tuple[float, float, float]], list[Any]]:
    """Horizontal table-width rules and vertical separators in actual page coordinates."""
    horizontal: dict[Span, set[float]] = defaultdict(set)
    vertical: list[tuple[float, float, float]] = []
    strokes = []
    for obj in page.get_objects(filter=[raw.FPDF_PAGEOBJ_PATH], max_depth=1):
        fill, stroke = ctypes.c_int(), ctypes.c_int()
        if not (
            active_unclipped(obj.raw)
            and raw.FPDFPath_GetDrawMode(
                obj.raw, ctypes.byref(fill), ctypes.byref(stroke)
            )
            and stroke.value
            and not fill.value
        ):
            continue
        strokes.append(obj)
        matrix = obj.get_matrix()
        last = None
        start = None
        for index in range(raw.FPDFPath_CountSegments(obj.raw)):
            point = raw.FPDFPath_GetPathSegment(obj.raw, index)
            x, y = ctypes.c_float(), ctypes.c_float()
            if not raw.FPDFPathSegment_GetPoint(
                point, ctypes.byref(x), ctypes.byref(y)
            ):
                last = None
                continue
            pos = tuple(round(v, 2) for v in matrix.on_point(x.value, y.value))
            kind = raw.FPDFPathSegment_GetType(point)
            edges = []
            if kind == raw.FPDF_SEGMENT_MOVETO:
                start = pos
            elif kind == raw.FPDF_SEGMENT_LINETO and last is not None:
                edges.append((last, pos))
            if raw.FPDFPathSegment_GetClose(point) and start is not None:
                edges.append((pos, start))
            for (x0, y0), (x1, y1) in edges:
                if y0 == y1 and x0 != x1:
                    horizontal[min(x0, x1), max(x0, x1)].add(y0)
                elif x0 == x1 and y0 != y1:
                    vertical.append((x0, min(y0, y1), max(y0, y1)))
            last = pos
    return horizontal, vertical, strokes


def _cells(
    fields: list[Field],
    left: float,
    right: float,
    top: float,
    bottom: float,
    dividers: list[tuple[float, float, float]],
) -> tuple[list[float], list[list[Field]]] | None:
    cuts = sorted(
        {
            x
            for x, lo, hi in dividers
            if left - JOIN <= x <= right + JOIN
            and lo <= bottom + JOIN
            and hi >= top - JOIN
        }
    )
    if len(cuts) < 2 or abs(cuts[0] - left) > JOIN or abs(cuts[-1] - right) > JOIN:
        return None
    boxes = [(a, bottom, b, top) for a, b in zip(cuts, cuts[1:], strict=False)]
    cells: list[list[Field]] = [[] for _ in boxes]
    for field in fields:
        if not _intersects(field.box, (left, bottom, right, top)):
            continue
        owner = next(
            (i for i, box in enumerate(boxes) if _inside(field.box, box)), None
        )
        if owner is None:
            return None
        cells[owner].append(field)
    return cuts, cells


def _visible(
    page: Any, textpage: Any, fields: list[Field], strokes: list[Any], boxes: list[Box]
) -> bool:
    """Every nonspace glyph of the released fields must contribute visible ink."""
    objects = {ctypes.cast(f.obj.raw, ctypes.c_void_p).value: f for f in fields}
    width, height = page.get_size()
    scale = min(2, math.sqrt(TARGET_PIXELS / (width * height)))
    original = page.render(scale=scale, draw_annots=True)
    position = original.get_posconv(page)
    image = original.to_pil().copy()
    original.close()

    def difference(items: list[Any]) -> Image.Image | None:
        hidden = []
        try:
            for obj in items:
                if not raw.FPDFPageObj_SetIsActive(obj.raw, False):
                    return None
                hidden.append(obj)
            without = page.render(scale=scale, draw_annots=True)
            try:
                return ImageChops.difference(
                    image.convert("RGB"), without.to_pil().convert("RGB")
                )
            finally:
                without.close()
        finally:
            for obj in hidden:
                raw.FPDFPageObj_SetIsActive(obj.raw, True)

    grid = difference(strokes)
    if grid is None:
        return False
    for left, bottom, right, top in boxes:
        xmid, ymid = (left + right) / 2, (bottom + top) / 2
        for x, y in [(left, ymid), (right, ymid), (xmid, top), (xmid, bottom)]:
            px, py = position.to_bitmap(x, y)
            if not grid.crop((px - 1, py - 1, px + 2, py + 2)).getbbox():
                return False
    diff = difference([f.obj for f in objects.values()])
    if diff is None:
        return False
    seen: set[int | None] = set()
    for index in range(textpage.count_chars()):
        obj = raw.FPDFText_GetTextObject(textpage.raw, index)
        address = ctypes.cast(obj, ctypes.c_void_p).value
        if (
            address not in objects
            or chr(raw.FPDFText_GetUnicode(textpage.raw, index)).isspace()
        ):
            continue
        left, bottom, right, top = textpage.get_charbox(index)
        x0, y0 = position.to_bitmap(left, top)
        x1, y1 = position.to_bitmap(right, bottom)
        if x0 >= x1 or y0 >= y1 or not diff.crop((x0, y0, x1, y1)).getbbox():
            return False
        seen.add(address)
    return seen == objects.keys()


def _model_label(value: str) -> bool:
    return bool(
        re.fullmatch(r"[A-Za-z0-9][\w./–-]*", value)
        and re.search(r"\d", value)
        and re.search(r"[A-Za-z]", value)
    )


def _table(
    fields: list[Field],
    left: float,
    right: float,
    heights: list[float],
    dividers: list[tuple[float, float, float]],
    model: str,
) -> tuple[list[str], list[Field], list[Box]] | None:
    head = _cells(fields, left, right, heights[0], heights[1], dividers)
    if head is None:
        return None
    axis, cells = head
    if len(cells) < 3 or any(len(cell) != 1 for cell in cells):
        return None
    headings = [cell[0] for cell in cells]
    if headings[0].text.casefold() not in {"model", "modell"}:
        return None
    labels = [f.text for f in headings[1:]]
    if len({label.casefold() for label in labels}) != len(labels) or not all(
        _model_label(label) for label in labels
    ):
        return None
    target = next(
        (
            idx
            for idx, label in enumerate(labels, 1)
            if model_pattern(model).fullmatch(label)
        ),
        None,
    )
    if target is None:
        return None
    rows = [f"| {headings[0].text} | {headings[target].text} |"]
    evidence = list(headings)
    boxes: list[Box] = [
        (axis[i], heights[1], axis[i + 1], heights[0]) for i in (0, target)
    ]
    section: Field | None = None
    for top, bottom in zip(heights[1:], heights[2:], strict=False):
        data = _cells(fields, left, right, top, bottom, dividers)
        if data is None:
            break
        cuts, cells = data
        if not all(any(abs(cut - base) <= JOIN for base in axis) for cut in cuts):
            break
        if len(cells[0]) != 1:
            if any(cells[1:]):
                continue
            break
        label = cells[0][0]
        if label.text.casefold() in {"model", "modell"} or (
            len(cells) >= 3
            and all(len(cell) == 1 and _model_label(cell[0].text) for cell in cells[1:])
        ):
            break
        if not any(cells[1:]):
            if not re.fullmatch(r"[^\W\d_][^\d|*†‡]{0,79}", label.text):
                break
            section = label
            continue
        if (
            len(axis) != len(cuts)
            or any(abs(a - b) > JOIN for a, b in zip(axis, cuts, strict=True))
            or not PROPERTY.fullmatch(label.text)
            or any(
                len(cell) != 1 or not NUMBER.fullmatch(cell[0].text)
                for cell in cells[1:]
            )
        ):
            # A shared or qualified value belongs to no individual model.
            # A later row can resume only on the same physical header axis.
            continue
        value = cells[target][0]
        context = " ".join((section.text if section else "", label.text, value.text))
        if not row_text_is_safe(context, model.casefold(), labels):
            break
        if section:
            rows.append(f"| {section.text} | |")
            evidence.append(section)
            section = None
        rows.append(f"| {label.text} | {value.text} |")
        evidence.extend((label, value))
        boxes.extend((cuts[i], bottom, cuts[i + 1], top) for i in (0, target))
    return (rows, evidence, boxes) if len(rows) > 1 else None


def _common_rows(
    fields: list[Field],
    left: float,
    right: float,
    heights: list[float],
    dividers: list[tuple[float, float, float]],
) -> tuple[list[str], list[Field], list[Box]] | None:
    """Keep only shared, printed scalars for questions about the table as a whole."""
    header = _cells(fields, left, right, heights[0], heights[1], dividers)
    if not header:
        return None
    labels = sorted(
        (field for cell in header[1] for field in cell), key=lambda f: f.box[0]
    )
    if (
        len(labels) < 3
        or labels[0].text.casefold() not in {"model", "modell"}
        or not all(_model_label(label.text) for label in labels[1:])
        or len({label.text.casefold() for label in labels}) != len(labels)
    ):
        return None
    evidence = list(labels)
    boxes = [(left, heights[1], right, heights[0])]
    rows = []
    for top, bottom in zip(heights[1:], heights[2:], strict=False):
        data = _cells(fields, left, right, top, bottom, dividers)
        if not data:
            break
        cuts, cells = data
        if not cells[0]:
            continue
        label = cells[0][0]
        if label.text.casefold() in {"model", "modell"}:
            break
        if (
            len(cells) < 2
            or len(cells[0]) != 1
            or not PROPERTY.fullmatch(label.text)
            or not labels[0].box[2] < cuts[1] < labels[1].box[0]
        ):
            continue
        # Slight stroke offsets can hide a divider from _cells. Reject a value
        # that would cover any part of one, even if an adjacent cell is blank.
        if any(
            cuts[1] + 1 < x < right - JOIN
            and lo < (top + bottom) / 2 < hi
            and not any(abs(x - cut) <= JOIN for cut in cuts)
            for x, lo, hi in dividers
        ):
            continue
        if len(cells) not in (2, len(labels)) or any(
            len(cell) != 1 for cell in cells[1:]
        ):
            continue
        values = [cell[0] for cell in cells[1:]]
        if len(values) > 1 and not all(
            cuts[i] < f.box[0] < f.box[2] < cuts[i + 1]
            for i, f in enumerate(labels[1:], 1)
        ):
            continue
        if len({f.text for f in values}) != 1 or not NUMBER.fullmatch(values[0].text):
            continue
        rows.append(f"| {label.text} | {values[0].text} |")
        evidence.extend((label, *values))
        boxes.extend((a, bottom, b, top) for a, b in zip(cuts, cuts[1:], strict=False))
    return (rows, evidence, boxes) if rows else None


def project(
    page: Any, textpage: Any, model: str | None, active_unclipped: Callable[[Any], bool]
) -> list[str]:
    """One result per visible mixed-model header; an unproved table yields no text."""
    if page.get_rotation() != 0:
        return []
    crop = page.get_bbox()
    fields = [
        Field(obj.extract().strip(), obj.get_bounds(), obj)
        for obj in page.get_objects(
            filter=[raw.FPDF_PAGEOBJ_TEXT], max_depth=1, textpage=textpage
        )
        if active_unclipped(obj.raw)
        and raw.FPDFTextObj_GetTextRenderMode(obj.raw) in (0, 1, 2)
        and _inside(obj.get_bounds(), crop)
    ]
    matches: list[str] = []
    for header in fields:
        if header.text.casefold() not in {"model", "modell"}:
            continue
        mid = (header.box[1] + header.box[3]) / 2
        neighbors = [
            f
            for f in fields
            if header.box[2] <= f.box[0] and f.box[1] <= mid <= f.box[3]
        ]
        if (
            len(neighbors) < 2
            or model is not None
            and not any(model_pattern(model).search(f.text) for f in neighbors)
        ):
            continue
        matches.append("")
        if raw.FPDFPage_GetAnnotCount(page.raw) != 0:
            continue
        horizontal, vertical, strokes = _rules(page, active_unclipped)
        tables: list[str] = []
        for (left, right), rules in horizontal.items():
            if (
                not crop[0] - JOIN
                <= left
                <= header.box[0]
                < header.box[2]
                <= right
                <= crop[2] + JOIN
            ):
                continue
            heights = sorted(
                (y for y in rules if crop[1] - JOIN <= y <= crop[3] + JOIN),
                reverse=True,
            )
            start = next(
                (
                    i
                    for i, (top, bottom) in enumerate(
                        zip(heights, heights[1:], strict=False)
                    )
                    if bottom <= header.box[1] < header.box[3] <= top
                ),
                None,
            )
            if start is None:
                continue
            table = (
                _table(fields, left, right, heights[start:], vertical, model)
                if model is not None
                else _common_rows(fields, left, right, heights[start:], vertical)
            )
            if table is not None:
                rows, evidence, boxes = table
                if _visible(page, textpage, evidence, strokes, boxes):
                    tables.append("\n".join(rows))
        if len(tables) == 1:
            matches[-1] = tables[0]
    return matches
