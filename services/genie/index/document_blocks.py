"""Docling document block extraction and page grouping.

This module owns the pure cached-Docling-to-Block boundary. ``index.extract``
keeps compatibility re-exports because downstream publication and table tests
import the historical helpers from that module.
"""

from __future__ import annotations

from collections.abc import Iterable
from pathlib import Path

from docling_core.types.doc.document import DoclingDocument
from docling_core.types.doc.items.node import NodeItem
from docling_core.types.doc.items.picture.picture import PictureItem
from docling_core.types.doc.items.table.table import TableItem
from docling_core.types.doc.items.text import SectionHeaderItem, TextItem, TitleItem

from index.extract_types import Block
from linker_genie.table_projection import SourceCell


def clean(text: str) -> str:
    """Whitespace collapsed to single spaces.

    U+FFFE becomes a hyphen: it is how PDFium hands back a hyphen at a line break,
    and in the corpus it sits inside model codes (`GW99.99K\\ufffeBTR-G10`).
    """
    return " ".join(text.replace("￾", "-").split())


def _table_rows(item: TableItem) -> tuple[tuple[tuple[str, ...], ...], int]:
    rows = tuple(tuple(clean(cell.text) for cell in row) for row in item.data.grid)
    rows = tuple(row for row in rows if any(row))
    header_rows = 0
    for row in item.data.grid:
        cells = [cell for cell in row if clean(cell.text)]
        if not cells or not all(cell.column_header for cell in cells):
            break
        header_rows += 1
    return rows, min(header_rows, len(rows))


def _picture_ancestor(document: DoclingDocument, item: NodeItem) -> str:
    parent = item.parent
    while parent is not None:
        node = parent.resolve(document)
        if isinstance(node, PictureItem):
            return node.self_ref
        parent = node.parent
    return ""


def _blocks(document: DoclingDocument) -> Iterable[tuple[int, Block]]:
    """(page number, block) in reading order, for every body item that holds text."""
    for item, _level in document.iterate_items(traverse_pictures=True):
        if isinstance(item, TableItem) and item.prov:
            picture = _picture_ancestor(document, item)
            rows, header_rows = _table_rows(item)
            if rows:
                yield (
                    item.prov[0].page_no,
                    Block(
                        kind="table",
                        rows=rows,
                        header_rows=header_rows,
                        source_id=item.self_ref,
                        source_picture=picture,
                        source_prov=tuple(item.prov),
                        row_indices=tuple(
                            i
                            for i, row in enumerate(item.data.grid)
                            if any(clean(cell.text) for cell in row)
                        ),
                        source_cells=tuple(
                            SourceCell(
                                row_start=cell.start_row_offset_idx,
                                row_end=cell.end_row_offset_idx,
                                col_start=cell.start_col_offset_idx,
                                col_end=cell.end_col_offset_idx,
                                text=clean(cell.text),
                                column_header=cell.column_header,
                                row_header=cell.row_header,
                                row_section=cell.row_section,
                                bbox=(
                                    (
                                        cell.bbox.l,
                                        cell.bbox.t,
                                        cell.bbox.r,
                                        cell.bbox.b,
                                    )
                                    if cell.bbox is not None
                                    else None
                                ),
                                bbox_origin=(
                                    cell.bbox.coord_origin.value
                                    if cell.bbox is not None
                                    else ""
                                ),
                            )
                            for cell in item.data.table_cells
                        ),
                    ),
                )
        elif isinstance(item, TextItem) and item.prov:
            text = clean(item.text)
            if text:
                picture = _picture_ancestor(document, item)
                heading = isinstance(item, (SectionHeaderItem, TitleItem))
                yield (
                    item.prov[0].page_no,
                    Block(
                        kind="heading" if heading else "text",
                        text=text,
                        source_id=item.self_ref,
                        source_picture=picture,
                        source_original=item.text,
                        source_prov=tuple(item.prov),
                    ),
                )


def load_document(path: Path) -> DoclingDocument:
    """A DoclingDocument cached by `index.parse`."""
    return DoclingDocument.model_validate_json(path.read_text(encoding="utf-8"))


def pages_of(document: DoclingDocument) -> dict[int, list[Block]]:
    """Page number -> blocks of that page."""
    pages: dict[int, list[Block]] = {}
    for page, block in _blocks(document):
        pages.setdefault(page, []).append(block)
    return pages
