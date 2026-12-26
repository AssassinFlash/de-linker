"""Parse typed or tabular equipment into ordered descriptions and quantities."""

from __future__ import annotations

import re
from dataclasses import dataclass

from linker_genie.figures import tag

# Rows read of one list. The largest list in the research is 61 items (Taobao's
# 61-item bill of materials in 10 minutes, docs/research/2026-10-17-ai-assistants/
# CN.md S32); 200 leaves three times that and keeps one turn's card sane.
MAX_ROWS = 200
# A control row in the saved tab-separated reading, never a product.
SHEET_BREAK = "[next worksheet]"


# A quantity above this is a typo, not an order: the row still matches, and the
# number is clamped so one line cannot ask the draft for a million units. The
# Store API's own per-product ceiling is 9999 (`add_to_cart.maximum` of every
# product in the 2026-10-19 snapshot), so a larger line could not reach the draft
# anyway. Six digits are read, so "12000" is not mistaken for "1", and clamped
# here.
MAX_QUANTITY = 9_999
# The longest cell/line kept for display and matching: a product description in
# the research's lists is a model and a few words, not a paragraph; 300 characters
# keep a full German product name (the longest title in the 2026-10-15 snapshot is
# 95) with room for a brand and a note.
TEXT_CHARS = 300
# Rows a sheet's header is looked for in: the research's list exports (Home Depot,
# Lowe's, 京东 AI 清单选品, docs/research/2026-10-17-ai-assistants/) put the header in
# the first row; five leaves room for a title line or two.
HEADER_ROWS = 5


# Six digits: enough to read "12000" as a count (and clamp it to the cart's
# 9999), while a longer run is a model code or an id, not a quantity.
# The ways a customer writes a quantity, EN and DE:
#   "2x", "2 x", "2×", "2 pcs", "2 Stk.", "2 Stück", "qty 2", "menge: 2"
# and the same after the product ("SAJ H2-10K-T3 x2", "... - 2").
_QTY_UNIT = r"(?:x|×|\*|pcs?|pieces?|stk|st(?:ü|ue)ck|units?|qty|quantity|anzahl|menge)"


_LEAD_QTY = re.compile(
    rf"^(?P<qty>\d{{1,6}})\s*{_QTY_UNIT}\.?(?![A-Za-z0-9])\s*", re.IGNORECASE
)
_LEAD_NUMBER_QTY = re.compile(r"^(?P<qty>\d{1,6})\s+(?=[A-Za-zÄÖÜäöü])", re.IGNORECASE)
_TRAIL_QTY = re.compile(
    rf"\s*(?:(?:x|×|\*)\s*(?P<qty1>\d{{1,6}})|(?<![\d.,−-])(?P<qty2>\d{{1,6}})\s*{_QTY_UNIT}|"
    # " - 2" with spaces around the dash: a model code ends in "-20" without
    # spaces ("GW7K-HCA-20") and is never a quantity.
    r"\s+[-–—]\s+(?P<qty3>\d{1,6}))\s*$",
    re.IGNORECASE,
)
_QTY_WORD = re.compile(
    r"\b(?:qty|quantity|anzahl|menge)\s*[:.]?\s*(?P<qty>\d{1,6})\b", re.IGNORECASE
)
# A row number before the text ("1.", "2)", "(3)"): a list's own numbering, not a
# quantity. It is removed before any quantity is read.
_NUMBERING = re.compile(r"^\s*\(?\d{1,3}[.)]\s+")
_BULLET = re.compile(r"^[\s\-–—*•·]+")
# A bare number followed by one of these is a rating, not a quantity ("5 kW").
_UNITS_HINT = re.compile(
    r"^\s*(?:kw|kwh|w|wh|v|a|mm|cm|m|kg|kva|hz|%|°|℃)\b", re.IGNORECASE
)

# What a column header says, EN and DE. A row whose cells are all header words is
# the table's heading, not a product.
_HEADER_QTY = frozenset(
    {
        "qty",
        "quantity",
        "menge",
        "anzahl",
        "stk",
        "stück",
        "stueck",
        "pcs",
        "pieces",
        "units",
        "count",
    }
)
_HEADER_TEXT = frozenset(
    {
        "item",
        "items",
        "no",
        "nr",
        "pos",
        "position",
        "product",
        "products",
        "produkt",
        "produkte",
        "model",
        "modell",
        "article",
        "artikel",
        "sku",
        "description",
        "beschreibung",
        "bezeichnung",
        "brand",
        "marke",
        "hersteller",
        "unit",
        "einheit",
        "price",
        "preis",
    }
)
_HEADER_PRICE = frozenset({"eur", "euro", "€"}) | {
    label + currency
    for label in ("price", "unitprice", "preis", "einzelpreis", "total", "summe")
    for currency in ("", "eur")
}
_DELIMITERS = ("\t", "|", ";")


@dataclass(frozen=True)
class Parsed:
    """One row as the customer wrote it, before matching: the text and the count."""

    text: str
    quantity: int


def _key(cell: str) -> str:
    if cell.strip() == "€":
        return "€"
    return re.sub(r"[^a-z0-9äöüß]+", "", cell.strip().lower())


def _cells(line: str) -> list[str]:
    """A pasted line cut into cells when it carries a table separator."""
    for delimiter in _DELIMITERS:
        if delimiter in line:
            cells = [cell.strip() for cell in line.split(delimiter)]
            if len([cell for cell in cells if cell]) >= 2:
                return cells
    return [line.strip()]


def _quantity(value: str) -> int | None:
    """Return a whole count, None when absent, zero for a count needing correction."""
    value = value.strip()
    if not value:
        return None
    if re.search(
        r"(?:^|\s)(?:[x×*]|qty|quantity|menge|anzahl)\s*[:.]?\s*(?:[-−]\s*\d|\d+[.,]\d+|\d{7,})"
        rf"|(?:^|\s)(?:[-−]\s*\d+(?:[.,]\d+)?|\d+[.,]\d+|\d{{7,}})\s*{_QTY_UNIT}(?!\w)"
        r"|^(?:[-−]\d+|\d+[.,]\d+)$",
        value.removeprefix("- "),
        re.I,
    ):
        return 0
    if value.isdecimal():
        if len(value) > 6:
            return 0
        number = int(value)
        return min(number, MAX_QUANTITY)
    found = _QTY_WORD.search(value)
    if found:
        number = int(found.group("qty"))
        return min(number, MAX_QUANTITY)
    stripped = _NUMBERING.sub("", value)
    stripped = _BULLET.sub("", stripped)
    found = _LEAD_QTY.match(stripped)
    if found:
        number = int(found.group("qty"))
        return min(number, MAX_QUANTITY)
    found = _TRAIL_QTY.search(stripped)
    if found:
        number = int(found.group("qty1") or found.group("qty2") or found.group("qty3"))
        return min(number, MAX_QUANTITY)
    found = _LEAD_NUMBER_QTY.match(stripped)
    if found and not _UNITS_HINT.match(stripped[found.end() - 1 :]):
        number = int(found.group("qty"))
        return min(number, MAX_QUANTITY)
    return None


def has_rating(text: str) -> bool:
    """A measured value in a transcribed row, separate from an item's quantity."""
    return any(
        any(character.isalpha() or character in "%°℃" for character in value)
        for value in tag("row", text).figures.values()
    )


def _without_quantity(value: str) -> str:
    """The text without the row numbering, bullet and quantity it led/trailed with."""
    text = _NUMBERING.sub("", value.strip())
    text = _BULLET.sub("", text)
    text = _LEAD_QTY.sub("", text, count=1)
    text = _QTY_WORD.sub("", text, count=1)
    text = _TRAIL_QTY.sub("", text, count=1)
    found = _LEAD_NUMBER_QTY.match(text)
    if found and not _UNITS_HINT.match(text[found.end() - 1 :]):
        text = text[found.end() :]
    return text.strip(" \t-–—:;,")


_COUNT_LABEL = re.compile(
    r"(?:qty|quantity|menge|anzahl)(?:pcs?|pieces?|stk|st(?:ü|ue)ck|units?)"
)
_COUNT_UNITS = {"pc", "pcs", "pieces", "stk", "stück", "stueck", "units"}


def _quantity_heading(key: str) -> bool:
    return key in _HEADER_QTY or bool(_COUNT_LABEL.fullmatch(key))


def _column_count(value: str) -> int:
    """A declared count must be explicit. Never substitute an index or a default."""
    value = value.strip()
    # Common spreadsheet formatting for integral values. Three decimal places
    # are ambiguous with a thousands separator, so ask for a whole count.
    if number := re.fullmatch(r"(\d{1,6})[.,]0{1,2}", value):
        value = number[1]
    return (_quantity(value) or 0) if _looks_like_quantity_cell(value) else 0


def _header(cells: list[str]) -> bool:
    """Whether a row is a table heading (product/qty/price words)."""
    keys = [_key(cell) for cell in cells if cell.strip()]
    if len(keys) < 2:
        return False
    return all(
        _quantity_heading(key) or key in _HEADER_TEXT | _HEADER_PRICE for key in keys
    ) and any(_quantity_heading(key) or key in _HEADER_TEXT for key in keys)


# A money cell: digits with separators and an optional currency, never a product
# ("10,00", "1.299 €"). Shared by the table shapes so the two filters cannot
# drift.
_MONEY = re.compile(r"[\d.,]+\s*(?:€|eur)?", re.IGNORECASE)


def _money(cell: str) -> bool:
    return bool(_MONEY.fullmatch(cell.strip()))


def _parsed(text: str, quantity: int) -> Parsed | None:
    text = text.strip(" \t-–—:;,")
    if not text or not any(character.isalpha() for character in text):
        return None
    return Parsed(text[:TEXT_CHARS], min(max(quantity, 0), MAX_QUANTITY))


def _from_cells(cells: list[str]) -> Parsed | None:
    """A table row: the quantity cell is the count, the other cells the product."""
    kept = [cell.strip() for cell in cells]
    if _header(kept):
        return None
    quantities: list[int] = []
    texts: list[str] = []
    qty_at: set[int] = set()
    for index, cell in enumerate(kept):
        if not cell:
            continue
        number = _quantity(cell)
        if number is not None and (_looks_like_quantity_cell(cell) or number == 0):
            quantities.append(number)
            qty_at.add(index)
    for index, cell in enumerate(kept):
        if not cell or index in qty_at:
            continue
        if _key(cell) in _HEADER_PRICE | _COUNT_UNITS or _money(cell):
            continue
        texts.append(cell)
    quantity = quantities[0] if len(quantities) == 1 else (0 if quantities else 1)
    return _parsed(" ".join(texts), quantity)


def _looks_like_quantity_cell(cell: str) -> bool:
    """A cell that is a count, not a model or a rating: "2", "2 Stück", "qty 2"."""
    if cell.strip().isdigit():
        return True
    return bool(
        re.fullmatch(rf"\s*\d{{1,6}}\s*{_QTY_UNIT}\.?\s*", cell, re.IGNORECASE)
        or re.fullmatch(
            r"\s*(?:qty|quantity|anzahl|menge)\s*[:.]?\s*\d{1,6}\s*",
            cell,
            re.IGNORECASE,
        )
    )


def _columns(rows: list[list[str]]) -> tuple[int | None, int | None]:
    """Return the header row and the count column. Price-only lists need counts."""
    for index, row in enumerate(rows[:HEADER_ROWS]):
        keys = [_key(cell) for cell in row]
        # An isolated "Stk." or "pcs" on a product line describes its unit.
        if not _header(row) and not any(key in _HEADER_TEXT for key in keys):
            continue
        counts = [i for i, key in enumerate(keys) if _quantity_heading(key)]
        if counts:
            return index, min(counts, key=lambda i: keys[i] in _COUNT_UNITS)
        if len(keys) > 1 and any(key in _HEADER_PRICE for key in keys):
            return index, None
    return None, None


def table_delimiter(lines: list[str]) -> str | None:
    """Identify a pasted sheet even when chat trimmed the last empty cell."""
    sample = lines[:HEADER_ROWS]
    for delimiter in _DELIMITERS:
        if not any(delimiter in line for line in sample):
            continue
        header, _ = _columns([line.split(delimiter) for line in sample])
        if header is None or header == len(lines) - 1:
            continue
        # A heading above free-form rows like "2x SAJ H2-10K-T3" is not a sheet.
        data = lines[header + 1 :]
        if any(delimiter in line for line in data) or not any(
            _quantity(line) is not None for line in data
        ):
            return delimiter
    return None


def parse_text(text: str, limit: int) -> list[Parsed]:
    """A pasted list: one row per non-empty line, a delimiter line as a table row."""
    lines = [line for line in text.splitlines() if line.strip()]
    if delimiter := table_delimiter(lines):
        return parse_table([line.split(delimiter) for line in lines], limit)
    return parse_transcript(text, limit)


def parse_transcript(text: str, limit: int) -> list[Parsed]:
    """Photo and PDF line breaks do not preserve spreadsheet columns."""
    rows: list[Parsed] = []
    for line in text.splitlines():
        if not line.strip():
            continue
        line = line.strip()
        cells = _cells(line)
        if len(cells) > 1:
            parsed = _from_cells(cells)
        else:
            stated = _quantity(line)
            quantity = 1 if stated is None else stated
            parsed = _parsed(_without_quantity(line), quantity)
        if parsed is not None:
            rows.append(parsed)
        if len(rows) >= limit:
            break
    return rows


def parse_table(
    rows: list[list[str]], limit: int, *, truncated: bool = False
) -> list[Parsed]:
    """Parse every tab with its own heading and preserve the workbook's order."""
    if [SHEET_BREAK] not in rows:
        return _parse_sheet(rows, limit)
    parsed: list[Parsed] = []
    start = 0
    for index, row in enumerate([*rows, [SHEET_BREAK]]):
        if row != [SHEET_BREAK]:
            continue
        tab = _parse_sheet(rows[start:index], limit - len(parsed), require_all=True)
        if not tab and not (truncated and index == len(rows)):
            # Only an explicit cut can leave the last tab without its data rows.
            return []
        parsed.extend(tab)
        if len(parsed) >= limit:
            break
        start = index + 1
    return parsed


def _parse_sheet(
    rows: list[list[str]], limit: int, *, require_all: bool = False
) -> list[Parsed]:
    """Use the header's quantity column or the row's standalone count."""
    header_at, qty_column = _columns(rows)
    parsed: list[Parsed] = []
    for index, row in enumerate(rows):
        if header_at is not None and index == header_at:
            continue
        if header_at is not None:
            quantity = (
                _column_count(row[qty_column])
                if qty_column is not None and qty_column < len(row)
                else 0
            )
            texts = [
                cell
                for column, cell in enumerate(row)
                if column != qty_column
                and cell.strip()
                and _key(cell) not in _HEADER_PRICE | _COUNT_UNITS
                and not _money(cell)
            ]
            item = _parsed(" ".join(texts), quantity)
        else:
            item = _from_cells(row)
        if item is not None:
            parsed.append(item)
        elif require_all and not _header(row) and any(cell.strip() for cell in row):
            # A quantity with no model is not a complete line on another tab.
            return []
        if len(parsed) >= limit:
            break
    return parsed
