"""Native PDF spans, text fragments and physical coordinate checks."""

from __future__ import annotations

import hashlib
import math
import re
from collections.abc import Mapping, Sequence
from typing import Any, NotRequired, TypedDict


class SourceFragment(TypedDict):
    """One physical line of a model code split by PDFium's line-break marker."""

    text: str
    bbox: tuple[float, float, float, float]
    char_start: int
    char_end: int


class SourceSpan(TypedDict):
    """One original visible PDF text-layer token, in cropped page coordinates."""

    text: str
    bbox: tuple[float, float, float, float]
    char_start: int
    char_end: int
    page: int
    source_sha256: str
    page_size: tuple[float, float]
    fragments: NotRequired[list[SourceFragment]]


class SourceTextSpan(TypedDict):
    """A Docling text item's original character range and cropped-page box."""

    bbox: tuple[float, float, float, float]
    char_start: int
    char_end: int
    source_id: str


class SourceFootnote(TypedDict):
    """One complete original note with matching Docling and PDF text geometry."""

    source_id: str
    text: str
    source_span: SourceTextSpan
    pdf_span: SourceSpan


class ExternalAxis(TypedDict):
    """Native text items immediately preceding, but outside, a table."""

    source_ids: list[str]
    source_text: str
    source_spans: list[SourceTextSpan]
    table_bbox: tuple[float, float, float, float]
    model_spans: list[SourceSpan]
    section_rows: list[int]
    section_barriers: list[int]
    footnotes: list[SourceFootnote]
    value_col_start: int
    first_row_is_data: bool


class SourceWordWrap(TypedDict):
    """Two physical text fragments inside one native PDF cell."""

    head: str
    tail: str
    head_bbox: tuple[float, float, float, float]
    tail_bbox: tuple[float, float, float, float]
    head_start: int
    head_end: int
    tail_start: int
    tail_end: int
    source_sha256: str
    page: int
    page_size: tuple[float, float]


class SourceCell(TypedDict):
    """Original Docling cell coordinates; end offsets are exclusive."""

    row_start: int
    row_end: int
    col_start: int
    col_end: int
    text: str
    column_header: bool
    row_header: bool
    row_section: bool
    bbox: tuple[float, float, float, float] | None
    bbox_origin: str
    model_spans: NotRequired[list[SourceSpan]]
    external_axis: NotRequired[ExternalAxis]
    word_wraps: NotRequired[list[SourceWordWrap]]


TOKEN = re.compile(r"LX C[0-9]+-[0-9]+(?![A-Za-z0-9./-])|[A-Za-z0-9][A-Za-z0-9./-]*")
# The physical warranty fixture has a 16-letter stem and one final glyph.
# Half that observed stem length keeps short words and units out of scope.
MIN_WRAPPED_STEM = 8


def footnote_text(raw: str) -> str:
    """Docling can insert a bell after the note marker in a German datasheet."""
    return re.sub(r"^(\*\d+: )\x07", r"\1", raw)


def pdf_footnote_pattern(raw: str, sha: str) -> str:
    """The German Lynx C original wraps control-prefixed Docling notes on page 2."""
    display = footnote_text(raw)
    if (
        display == raw
        or sha != "2f4cff9fa8fc2d27e4711bc3a2417f82f59b280ebcff5f8176c6886af0b6bbc1"
    ):
        return re.escape(raw)
    return re.escape(display).replace(r"\ ", r"(?: | ?\r\n ?)")


def valid_box(value: object) -> bool:
    return (
        isinstance(value, (tuple, list))
        and len(value) == 4
        and all(type(n) in (int, float) and math.isfinite(n) for n in value)
        and value[0] < value[2]
        and value[1] < value[3]
    )


def subtitle_above_title(subtitle: Sequence[float], title: Sequence[float]) -> bool:
    """Match a smaller subtitle immediately above a title.

    PDFium geometry in the SHA-verified manufacturer originals
    (`warranty-sts-production.json.gz`) supplies this relative check, not a
    universal pixel tolerance.
    """
    height = title[3] - title[1]
    return (
        subtitle[3] < title[1]
        and title[1] - subtitle[3] < height
        and abs(subtitle[0] - title[0]) < height
        and subtitle[3] - subtitle[1] < height
    )


def valid_word_wrap(value: object, cell: Mapping[str, Any]) -> bool:
    """Accept only an alphabetic final glyph wrapped inside its own cell.

    This is layout evidence, not a correction by itself. The caller must also
    prove the joined word in another original text chunk on the same page.
    """
    if not isinstance(value, dict):
        return False
    head, tail = value.get("head"), value.get("tail")
    first, second = value.get("head_bbox"), value.get("tail_bbox")
    box, size = cell.get("bbox"), value.get("page_size")
    sha, page = value.get("source_sha256"), value.get("page")
    offsets = [
        value.get(key) for key in ("head_start", "head_end", "tail_start", "tail_end")
    ]
    if (
        not isinstance(head, str)
        or len(head) < MIN_WRAPPED_STEM
        or not head.isalpha()
        or not isinstance(tail, str)
        or len(tail) != 1
        or not tail.isalpha()
        or not tail.islower()
        or not isinstance(cell.get("text"), str)
        or len(
            re.findall(
                r"(?<!\w)" + re.escape(head + " " + tail) + r"(?!\w)",
                cell["text"],
            )
        )
        != 1
        or cell.get("bbox_origin") != "TOPLEFT"
        or not valid_box(box)
        or not valid_box(first)
        or not valid_box(second)
        or not isinstance(size, (tuple, list))
        or len(size) != 2
        or any(
            type(n) not in (int, float) or not math.isfinite(n) or n <= 0 for n in size
        )
        or not isinstance(sha, str)
        or re.fullmatch(r"[a-f0-9]{64}", sha) is None
        or type(page) is not int
        or page < 1
        or any(type(offset) is not int for offset in offsets)
    ):
        return False
    head_start, head_end, tail_start, tail_end = (
        int(value[key]) for key in ("head_start", "head_end", "tail_start", "tail_end")
    )
    if not (
        0 <= head_start < head_end
        and head_end - head_start == len(head)
        and 1 <= tail_start - head_end <= 2  # PDF text line separator: LF or CRLF.
        and tail_end - tail_start == 1
    ):
        return False
    assert isinstance(box, (tuple, list))
    assert isinstance(first, (tuple, list)) and isinstance(second, (tuple, list))
    if not (0 <= box[0] < box[2] <= size[0] and 0 <= box[1] < box[3] <= size[1]):
        return False
    if any(
        not (
            box[0] <= part[0] < part[2] <= box[2]
            and box[1] <= part[1] < part[3] <= box[3]
        )
        for part in (first, second)
    ):
        return False
    # The SHA-verified original wrap in warranty-word-wrap-physical.json supplies
    # these measured relative bounds: vertical gap, left offset and right margin.
    height = max(first[3] - first[1], second[3] - second[1])
    return bool(
        0 <= second[1] - first[3] <= height
        and abs(first[0] - second[0]) <= height
        and 0 <= box[2] - first[2] <= height
    )


def display_cell_text(
    cell: SourceCell, sha: str, page: int, witnesses: Sequence[str]
) -> str:
    """Restore only physically proven wraps also spelled out in source text."""
    display = cell["text"]
    for wrap in cell.get("word_wraps", []):
        if (
            not valid_word_wrap(wrap, cell)
            or wrap["source_sha256"] != sha
            or wrap["page"] != page
        ):
            continue
        split = wrap["head"] + " " + wrap["tail"]
        joined = wrap["head"] + wrap["tail"]
        if not any(
            re.search(r"(?<!\w)" + re.escape(joined) + r"(?!\w)", witness)
            for witness in witnesses
        ):
            continue
        display = re.sub(
            r"(?<!\w)" + re.escape(split) + r"(?!\w)",
            joined,
            display,
            count=1,
        )
    return display


def _header_cell_wrap(fragments: object, cell: object) -> bool:
    """Mirror of index.extract: a wrap whose every fragment sits inside one
    native column-header cell is proven by that cell, even when the manual's
    header leading exceeds the glyph-height rule (GoodWe BAT-C manual blob
    c29cbf257d51559ef53f5da36a46ca10b4e5738fbd4a0d06fd74fbaff4a7fcb7,
    p.80-83: 9.02405 pt gap over 8.93994 pt glyphs)."""
    if not isinstance(fragments, list) or not isinstance(cell, dict):
        return False
    box = cell.get("bbox")
    if (
        not isinstance(box, (tuple, list))
        or cell.get("bbox_origin") != "TOPLEFT"
        or cell.get("column_header") is not True
    ):
        return False
    return all(
        isinstance(part, dict)
        and isinstance(part.get("bbox"), (tuple, list))
        # The same 0.5 pt sub-glyph slop as index.extract: Docling's own
        # cell box can sit a fraction of a glyph inside the text-layer ink
        # (BAT-C p.80: box top 160.5 against fragment top 160.3), far below
        # the ≈15 pt gutters between value columns.
        and box[0] - 0.5 <= part["bbox"][0]
        and part["bbox"][2] <= box[2] + 0.5
        and box[1] - 0.5 <= part["bbox"][1]
        and part["bbox"][3] <= box[3] + 0.5
        for part in fragments
    )


def valid_pdf_span(span: object, cell: object = None) -> bool:
    if not isinstance(span, dict):
        return False
    size, box = span.get("page_size"), span.get("bbox")
    valid = (
        isinstance(span.get("text"), str)
        and bool(span["text"])
        and isinstance(span.get("source_sha256"), str)
        and all(type(span.get(k)) is int for k in ["char_start", "char_end", "page"])
        and 0 <= span["char_start"] < span["char_end"]
        and span["page"] > 0
        and isinstance(size, (list, tuple))
        and len(size) == 2
        and all(type(n) in (int, float) and math.isfinite(n) and n > 0 for n in size)
        and isinstance(box, (tuple, list))
        and valid_box(box)
        and 0 <= box[0] < box[2] <= size[0]
        and 0 <= box[1] < box[3] <= size[1]
    )
    if not valid:
        return False
    if "fragments" not in span:
        return True
    assert isinstance(box, (tuple, list))
    fragments = span["fragments"]
    if not isinstance(fragments, list) or len(fragments) < 2:
        return False
    for part in fragments:
        if (
            not isinstance(part, dict)
            or not isinstance(part.get("text"), str)
            or not part["text"]
            or TOKEN.fullmatch(part["text"]) is None
            or not valid_box(part.get("bbox"))
            or type(part.get("char_start")) is not int
            or type(part.get("char_end")) is not int
            or not span["char_start"]
            <= part["char_start"]
            < part["char_end"]
            <= span["char_end"]
            or not (
                box[0] <= part["bbox"][0] < part["bbox"][2] <= box[2]
                and box[1] <= part["bbox"][1] < part["bbox"][3] <= box[3]
            )
        ):
            return False
    if (
        "-".join(part["text"] for part in fragments).casefold()
        != span["text"].casefold()
    ):
        return False
    # The containing header cell — not a wider global gap tolerance — can
    # prove a wrap beyond the glyph-height rule; see _header_cell_wrap.
    header_wrap = _header_cell_wrap(fragments, cell)
    for a, b in zip(fragments, fragments[1:], strict=False):
        first, second = a["bbox"], b["bbox"]
        if (
            a["char_end"] + 1 != b["char_start"]
            or not first[0] <= (second[0] + second[2]) / 2 <= first[2]
            or not second[0] <= (first[0] + first[2]) / 2 <= second[2]
            or not (
                0
                <= second[1] - first[3]
                <= min(first[3] - first[1], second[3] - second[1])
                or header_wrap
            )
        ):
            return False
    return True


def inside(box: Sequence[float], outer: Sequence[float]) -> bool:
    """The original glyph or cell centre must be in its claimed source box."""
    x, y = (box[0] + box[2]) / 2, (box[1] + box[3]) / 2
    return outer[0] <= x <= outer[2] and outer[1] <= y <= outer[3]


def nearest_column(positions: Sequence[float], centre: float) -> int | None:
    distances = [abs(centre - x) for x in positions]
    if not distances:
        return None
    minimum = min(distances)
    return distances.index(minimum) + 1 if distances.count(minimum) == 1 else None


def native_chunk_id_matches(
    sha: str, page: int, kind: str, text: str, cid: str
) -> bool:
    """Bind an original chunk ID to the actual body used by the chunker."""
    digest = hashlib.sha256(f"{kind}\0{text}".encode()).hexdigest()[:8]
    expected = f"{sha[:12]}-p{page}-{digest}"
    # The prefix is a literal digest. Compiling a different regex for each
    # passage used to evict all the shared catalogue patterns during load.
    if cid == expected:
        return True
    return (
        cid.startswith(expected + "-")
        and re.fullmatch(r"[2-9]|[1-9]\d+", cid[len(expected) + 1 :]) is not None
    )
