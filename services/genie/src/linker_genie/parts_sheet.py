"""Decode bounded CSV and Excel attachments into cells for the list parser."""

from __future__ import annotations

import csv
import io
import re
import zipfile
from itertools import islice
from xml.etree import ElementTree

from linker_genie.parts_input import MAX_ROWS

# The wire type of an Excel list (schema.UploadType); the same string as the
# proxy and the shell use (Attachments.php, prepare.ts).
XLSX_TYPE = "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
# The compressed workbook and the single sheet/shared-strings entries read at most:
# a list workbook is a few hundred kilobytes, and these ceilings stop a zip bomb
# before it is decompressed into memory. The sheet holds MAX_ROWS rows; 8 MiB is
# far above the largest real sheet that fits them.
MAX_XLSX_ENTRY = 8 * 1024 * 1024
# Excel's own sheet limits: 16,384 columns (XFD) and 1,048,576 rows (Microsoft
# support, "Excel specifications and limits"). A parts list uses a handful of
# columns; 1,024 leaves a hundredfold margin and stops a forged reference
# ("ZZZZZZ1") from allocating a sparse row.
MAX_XLSX_COLUMNS = 1_024
MAX_XLSX_ROWS = 1_048_576
# Cell references like "AB12": the column letters and the row number.
_CELL = re.compile(r"^([A-Z]+)(\d+)$")


def rows_of(
    data: bytes, kind: str = "text/csv", limit: int = MAX_ROWS
) -> list[list[str]]:
    """The rows of a CSV file or an Excel workbook, header row included.

    CSV: UTF-8 (a BOM is dropped), else Windows-1252 — the encoding Excel writes
    a German CSV in when "Unicode" is not chosen. The delimiter is the one that
    occurs most often among comma, semicolon and tab, so a German Excel export
    (`;`) reads like an English one (`,`). Excel: the first worksheet, shared
    strings and inline strings; the file is a zip and is read with a size ceiling
    per entry (a workbook that decompresses to more is refused).
    """
    if kind == XLSX_TYPE:
        return _xlsx_rows(data, limit)
    try:
        text = data.decode("utf-8-sig")
    except UnicodeDecodeError:
        text = data.decode("cp1252", errors="replace")
    sample = text[:8192]
    delimiter = max(",;\t", key=sample.count)
    if sample.count(delimiter) == 0:
        delimiter = ","
    reader = csv.reader(io.StringIO(text), delimiter=delimiter)
    try:
        return list(islice(reader, limit))
    except csv.Error as error:
        raise ValueError(f"unreadable csv: {error}") from error


def _xlsx_rows(data: bytes, limit: int) -> list[list[str]]:
    """The first worksheet of an .xlsx workbook as cell strings (stdlib only)."""
    try:
        with zipfile.ZipFile(io.BytesIO(data)) as book:
            names = set(book.namelist())
            if "xl/workbook.xml" not in names:
                raise ValueError("no workbook")
            target = _first_sheet(book)
            strings = _shared_strings(book) if "xl/sharedStrings.xml" in names else []
            if target not in names:
                raise ValueError("no first sheet")
            return _sheet(_read(book, target), strings, limit)
    except (zipfile.BadZipFile, KeyError, ElementTree.ParseError) as error:
        raise ValueError(f"unreadable workbook: {error}") from error


_NS = {
    "m": "http://schemas.openxmlformats.org/spreadsheetml/2006/main",
    "r": "http://schemas.openxmlformats.org/officeDocument/2006/relationships",
    "p": "http://schemas.openxmlformats.org/package/2006/relationships",
}


def _read(book: zipfile.ZipFile, name: str) -> bytes:
    """One zip entry, at most MAX_XLSX_ENTRY bytes read, not only stat'ed.

    `ZipInfo.file_size` is metadata from the archive; reading through the stream
    with a ceiling holds even if a crafted archive lies about it (a zip bomb of a
    few kilobytes expanding to gigabytes).
    """
    info = book.getinfo(name)
    if info.file_size > MAX_XLSX_ENTRY:
        raise ValueError(f"entry {name} is too large")
    with book.open(name) as stream:
        data = stream.read(MAX_XLSX_ENTRY + 1)
    if len(data) > MAX_XLSX_ENTRY:
        raise ValueError(f"entry {name} is too large")
    return data


def _xml(data: bytes) -> ElementTree.Element:
    """Parse a workbook part, refusing a document type or entity declaration.

    Excel writes neither; a `<!DOCTYPE`/`<!ENTITY` is a crafted document (the
    "billion laughs" expansion), not a workbook, and ElementTree's own parser
    expands it. Refusing the declaration keeps the parser on plain XML.
    """
    upper = data.upper()
    if b"<!DOCTYPE" in upper or b"<!ENTITY" in upper:
        raise ValueError("a workbook part declares an entity")
    return ElementTree.fromstring(data)


def _first_sheet(book: zipfile.ZipFile) -> str:
    """The path of the first sheet, through the workbook's relationships."""
    workbook = _xml(_read(book, "xl/workbook.xml"))
    sheet = workbook.find("m:sheets/m:sheet", _NS)
    if sheet is None:
        raise ValueError("no sheet")
    rel_id = sheet.get(f"{{{_NS['r']}}}id")
    rels = _xml(_read(book, "xl/_rels/workbook.xml.rels"))
    for relationship in rels.findall("p:Relationship", _NS):
        if relationship.get("Id") == rel_id:
            target = relationship.get("Target") or ""
            return target.lstrip("/") if target.startswith("/") else "xl/" + target
    raise ValueError("no sheet relationship")


def _shared_strings(book: zipfile.ZipFile) -> list[str]:
    root = _xml(_read(book, "xl/sharedStrings.xml"))
    values: list[str] = []
    for item in root.findall("m:si", _NS):
        values.append(
            "".join(node.text or "" for node in item.iter(f"{{{_NS['m']}}}t"))
        )
    return values


def _column(reference: str) -> int:
    """A cell's zero-based column, bounded by Excel's (and our) sheet limits.

    A forged reference ("ZZZZZZ1") would otherwise allocate a sparse row of
    millions of cells; more than three letters cannot be a valid reference
    (XFD is the last column).
    """
    letters = _CELL.match(reference)
    if letters is None or len(letters.group(1)) > 3:
        raise ValueError(f"bad cell reference {reference}")
    row = int(letters.group(2))
    if not 1 <= row <= MAX_XLSX_ROWS:
        raise ValueError(f"row out of range {reference}")
    value = 0
    for character in letters.group(1):
        value = value * 26 + (ord(character) - ord("A") + 1)
    index = value - 1
    if not 0 <= index < MAX_XLSX_COLUMNS:
        raise ValueError(f"column out of range {reference}")
    return index


def _sheet(data: bytes, strings: list[str], limit: int = MAX_ROWS) -> list[list[str]]:
    root = _xml(data)
    rows: list[list[str]] = []
    for row in root.findall("m:sheetData/m:row", _NS):
        row_number = row.get("r")
        if row_number is not None and (
            not row_number.isdigit() or not 1 <= int(row_number) <= MAX_XLSX_ROWS
        ):
            raise ValueError(f"row out of range {row_number}")
        cells: dict[int, str] = {}
        found = row.findall("m:c", _NS)
        if len(found) > MAX_XLSX_COLUMNS:
            raise ValueError("too many cells in one row")
        for position, cell in enumerate(found):
            reference = cell.get("r")
            index = _column(reference) if reference else position
            if not 0 <= index < MAX_XLSX_COLUMNS:
                raise ValueError("cell column out of range")
            kind = cell.get("t")
            value = cell.find("m:v", _NS)
            if kind == "inlineStr":
                inline = cell.find("m:is", _NS)
                text = (
                    "".join(node.text or "" for node in inline.iter(f"{{{_NS['m']}}}t"))
                    if inline is not None
                    else ""
                )
            elif value is None:
                text = ""
            elif kind == "s":
                shared = int(value.text or "0")
                text = strings[shared] if 0 <= shared < len(strings) else ""
            else:
                text = value.text or ""
            cells[index] = text
        if cells:
            rows.append([cells.get(index, "") for index in range(max(cells) + 1)])
        if len(rows) >= limit:
            break
    return rows
