"""Stable value objects shared by the Docling extraction pipeline.

The extraction implementation keeps compatibility exports from ``index.extract``
while these small data contracts live in their own module. Moving the contracts
does not change their equality or provenance semantics.
"""

from __future__ import annotations

from dataclasses import dataclass, field
from typing import Literal

from docling_core.types.doc.common.reference import ProvenanceItem

from linker_genie.table_projection import SourceCell

BlockKind = Literal["heading", "text", "table"]


@dataclass(frozen=True)
class Block:
    """One unit of a page body."""

    kind: BlockKind
    text: str = ""
    rows: tuple[tuple[str, ...], ...] = ()
    header_rows: int = 0
    # Native Docling identity. Equality of the extracted body remains textual.
    source_id: str = field(default="", compare=False)
    row_indices: tuple[int, ...] = field(default=(), compare=False)
    source_cells: tuple[SourceCell, ...] = field(default=(), compare=False)
    # Text inside a picture is local to that figure, not a document heading.
    source_picture: str = field(default="", compare=False)
    # Exact Docling provenance stays in memory for physical table-axis proof.
    source_original: str = field(default="", compare=False)
    source_prov: tuple[ProvenanceItem, ...] = field(default=(), compare=False)


@dataclass
class Page:
    """The body of one physical page (numbered from 1) and where it came from."""

    number: int
    source: Literal["docling", "ocr"]
    blocks: list[Block] = field(default_factory=list)
