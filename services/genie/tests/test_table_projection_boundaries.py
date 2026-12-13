"""Test original grid geometry through the serving authorization boundary."""

from __future__ import annotations

import hashlib
from contextlib import closing
from dataclasses import replace
from pathlib import Path
from typing import Any

import pytest
from test_publication import SHA, manifest
from test_table_compiler_axis import write_index

from index.chunking import Chunk
from index.publication_proof import product_scope
from index.table_anchors import external_axis_anchors
from linker_genie.publication import Snapshot
from linker_genie.publication_scope import authorize_chunk
from linker_genie.retrieval import DocumentIndex
from linker_genie.table_projection import (
    SourceCell,
    SourceSpan,
    cells_digest,
    model_axis,
    projection_id,
    render_projection,
    safe_rows,
)

TABLE = "docling:p2:#/tables/99"
LEFT = "H2-25K-T3"
RIGHT = "H2-30K-T3"


def catalogue(model: str) -> dict[str, Any]:
    raw = manifest()
    raw["products"] = raw["products"][:1]
    raw["products"][0]["model"] = model
    raw["documents"][0]["product_ids"] = [1]
    return raw


def cell(row: int, col: int, text: str, *, section: bool = False) -> SourceCell:
    x = 45.0 + 100 * col
    y = 30.0 + 20 * row
    return SourceCell(
        row_start=row,
        row_end=row + 1,
        col_start=col,
        col_end=col + 1,
        text=text,
        column_header=row == 0,
        row_header=False,
        row_section=section,
        bbox=(x - 10, y, x + 10, y + 10),
        bbox_origin="TOPLEFT",
    )


def header() -> list[SourceCell]:
    data = [cell(0, 0, "Model")]
    for col, name in enumerate((LEFT, RIGHT), 1):
        item = cell(0, col, name)
        box = item["bbox"]
        assert box
        item["model_spans"] = [
            SourceSpan(
                text=name,
                bbox=box,
                source_sha256=SHA,
                page=2,
                char_start=col * 10,
                char_end=col * 10 + len(name),
                page_size=(300.0, 600.0),
            )
        ]
        data.append(item)
    assert model_axis(data) == [LEFT, RIGHT]
    return data


def original(text: str, cells: list[SourceCell], declaration: str = "") -> Chunk:
    digest = hashlib.sha256(("table\0" + text).encode()).hexdigest()[:8]
    return Chunk(
        id=f"{SHA[:12]}-p2-{digest}",
        doc_sha256=SHA,
        page=2,
        kind="table",
        section="",
        header="",
        text=text,
        tokens=20,
        lang="en",
        source_cells=tuple(cells),
        source_table=TABLE,
        source_rows=tuple(sorted({c["row_start"] for c in cells})),
        preceding_text=(declaration,) if declaration else (),
    )


def permits(raw: Chunk, column: int, row: int, answer: str) -> bool:
    """Use the same immutable inputs a previously built index can supply."""
    model = (LEFT, RIGHT)[column - 1]
    snapshot = Snapshot.read(catalogue(model))
    scope = product_scope(snapshot, SHA, 1)
    scope["source_chunk_ids"] = [raw.id]
    scope["table_projection"] = {
        "model": model,
        "product_id": 1,
        "model_column": column,
        "source_table": TABLE,
        "source_page": 2,
        "source_rows": [row],
        "source_sha256": SHA,
        "source_cells": list(raw.source_cells),
        "source_cells_sha256": cells_digest(raw.source_cells),
        "text_sha256": hashlib.sha256(answer.encode()).hexdigest(),
    }
    return bool(
        authorize_chunk(
            SHA,
            [1],
            scope["associations"],
            scope,
            products=snapshot.products,
            documents=snapshot.documents,
            chunk_id=projection_id(SHA, 2, TABLE, model, answer),
            text=answer,
            external_axis_anchors=external_axis_anchors([raw]),
            require_table_anchor=True,
        )
    )


@pytest.mark.parametrize("centre,allowed", [(145, False), (245, False), (195, True)])
def test_a_merged_value_must_have_physical_support_for_all_columns(
    centre: int, allowed: bool
) -> None:
    power = cell(1, 1, "25000")
    power["col_end"] = 3
    power["bbox"] = (centre - 10, 50, centre + 10, 60)
    cells = [
        *header(),
        cell(1, 0, "Rated power (W)"),
        power,
        cell(2, 0, "Current (A)"),
        cell(2, 1, "12"),
        cell(2, 2, "19"),
    ]
    table = original(
        f"| Model | {LEFT} | {RIGHT} |\n| Rated power (W) | 25000 |  |\n| Current (A) | 12 | 19 |",
        cells,
    )
    wanted = f"| Model | {RIGHT} |\n| Rated power (W) | 25000 |"
    assert permits(table, 2, 1, wanted) is allowed
    assert render_projection(cells, 2, [1]) == (wanted if allowed else None)
    assert safe_rows(cells, 2, [1], RIGHT, [LEFT, RIGHT]) is allowed
    independent = f"| Model | {RIGHT} |\n| Current (A) | 19 |"
    assert render_projection(cells, 2, [2]) == independent
    assert permits(table, 2, 2, independent)


@pytest.mark.parametrize("centre", [245, 255])
def test_middle_model_value_does_not_prove_a_three_column_span(centre: int) -> None:
    right = "H2-36K-T3"
    cells = header()
    cells.append(cell(0, 3, right))
    for col, item in enumerate(cells[1:], 1):
        x = centre if col == 2 else 45 + col * 100
        item["bbox"] = (x - 10.0, 30.0, x + 10.0, 40.0)
        item["model_spans"] = [
            SourceSpan(
                text=item["text"],
                bbox=(x - 10.0, 30.0, x + 10.0, 40.0),
                source_sha256=SHA,
                page=2,
                char_start=col * 12,
                char_end=col * 12 + len(item["text"]),
                page_size=(410.0, 600.0),
            )
        ]
    assert model_axis(cells) == [LEFT, RIGHT, right]
    value = cell(1, 1, "30000")
    value["col_end"] = 4
    value["bbox"] = (centre - 15.0, 50.0, centre + 15.0, 60.0)
    cells.extend([cell(1, 0, "Rated power (W)"), value])
    assert not safe_rows(cells, 3, [1], right, [LEFT, RIGHT, right])
    assert render_projection(cells, 3, [1]) is None


@pytest.mark.parametrize("conflict", [False, True])
def test_unresolved_section_blocks_its_rows_only(conflict: bool) -> None:
    sections = [cell(2, 0, RIGHT + " only *2", section=True)]
    if conflict:
        sections.append(cell(2, 0, "Off-grid", section=True))
    cells = [
        *header(),
        cell(1, 0, "Weight (kg)"),
        cell(1, 1, "90"),
        cell(1, 2, "94"),
        *sections,
        cell(3, 0, "Rated voltage (V)"),
        cell(3, 1, "100"),
        cell(3, 2, "110"),
        cell(4, 0, "Charging"),
        cell(4, 1, "31"),
        cell(4, 2, "37"),
        cell(5, 0, "General data", section=True),
        cell(6, 0, "Current (A)"),
        cell(6, 1, "9"),
        cell(6, 2, "12"),
    ]
    source = f"| Model | {LEFT} | {RIGHT} |\n| Weight (kg) | 90 | 94 |\n| {RIGHT} only *2 | | |\n"
    if conflict:
        source += "| Off-grid | | |\n"
    source += "| Rated voltage (V) | 100 | 110 |\n| Charging | 31 | 37 |\n| General data | | |\n| Current (A) | 9 | 12 |"
    table = original(source, cells)
    head = f"| Model | {LEFT} |\n"
    assert permits(table, 1, 1, head + "| Weight (kg) | 90 |")
    assert not permits(table, 1, 3, head + "| Rated voltage (V) | 100 |")
    for row in (3, 4):
        assert render_projection(cells, 1, [row]) is None
        assert not safe_rows(cells, 1, [row], LEFT, [LEFT, RIGHT])
    final = head + "| General data |  |\n| Current (A) | 9 |"
    assert render_projection(cells, 1, [6]) == final
    assert permits(table, 1, 6, final)


def single_table() -> tuple[
    dict[str, Any], list[Chunk], dict[str, Any], Chunk, Chunk, Chunk
]:
    from test_chunking import Words
    from test_publication import authority

    from index.table_compiler import compile_scopes

    raw = catalogue(LEFT)
    text = f"Technical data for {LEFT}"
    digest = hashlib.sha256(("text\0" + text).encode()).hexdigest()[:8]
    declaration = Chunk(
        id=f"{SHA[:12]}-p1-{digest}",
        doc_sha256=SHA,
        page=1,
        kind="text",
        section="",
        header="",
        text=text,
        tokens=4,
        lang="en",
    )
    cells = [
        cell(0, 0, "Battery Data"),
        cell(0, 1, "LFP"),
        cell(1, 0, "Current (A)"),
        cell(1, 1, "9"),
    ]
    table = original(
        "| Battery Data | LFP |\n| Current (A) | 9 |", cells, declaration.id
    )
    client = authority(raw)
    try:
        output, proofs = compile_scopes([declaration, table], raw, client, Words(), 120)
    finally:
        client.close()
    unit = next(
        c
        for c in output
        if c.id in proofs and proofs[c.id]["basis"] == "table_single_model"
    )
    return raw, output, proofs, declaration, table, unit


def test_normal_single_table_is_prepared_and_retrievable(tmp_path: Path) -> None:
    raw, output, proofs, declaration, table, unit = single_table()
    target = write_index(tmp_path, raw, output, proofs)
    with closing(DocumentIndex(target, encoder=None)) as index:
        hits = index.search("Current", "en", [1], publication=Snapshot.read(raw))
        match = next(h for h in hits if h.chunk_id == unit.id)
        assert "| Current (A) | 9 |" in match.text
        assert match.product_ids == (1,) and match.page == 2
        assert set(proofs[unit.id]["source_chunk_ids"]) == {declaration.id, table.id}


@pytest.mark.parametrize(
    "change",
    ["table", "declaration", "marker", "source-id", "origin", "cells", "position"],
)
def test_unverified_single_sources_do_not_reach_the_index(
    tmp_path: Path, change: str
) -> None:
    raw, output, proofs, declaration, table, unit = single_table()
    if change in ("table", "declaration"):
        missing = table if change == "table" else declaration
        output.remove(missing)
        proofs.pop(missing.id, None)
    elif change == "marker":
        amended = original(
            table.text.replace("Current (A)", "Current (A) *2"),
            list(table.source_cells),
            declaration.id,
        )
        output[output.index(table)] = amended
        proofs[unit.id]["source_chunk_ids"] = [declaration.id, amended.id]
    elif change == "source-id":
        proofs[unit.id]["source_chunk_ids"] = [declaration.id]
    elif change == "origin":
        output[output.index(table)] = replace(table, preceding_text=())
    elif change == "position":
        output.remove(declaration)
        output.insert(output.index(table) + 1, declaration)
    else:
        table.source_cells[-1]["text"] = "7"
    target = write_index(tmp_path, raw, output, proofs)
    with closing(DocumentIndex(target, encoder=None)) as index:
        hits = index.search("Current", "en", [1], publication=Snapshot.read(raw))
        assert not any(h.chunk_id == unit.id for h in hits)


def test_a_recomputed_identifier_cannot_move_a_reviewed_value_to_another_page() -> None:
    from test_publication_columns import ESA, chunks
    from test_publication_columns import manifest as snapshot_manifest
    from test_table_scope_fixes import compile_all, table_units

    output, proofs = compile_all(chunks(ESA))
    unit = next(
        c
        for c in table_units(ESA, output, proofs)
        if "Max. System Efficiency" in c.text
    )
    scope = proofs[unit.id]
    evidence = scope["single_model_projection"]
    snapshot = Snapshot.read(snapshot_manifest())
    anchors = external_axis_anchors(output)

    def authorized(cid: str) -> bool:
        return bool(
            authorize_chunk(
                ESA,
                [6321],
                scope["associations"],
                scope,
                products=snapshot.products,
                documents=snapshot.documents,
                chunk_id=cid,
                text=unit.text,
                external_axis_anchors=anchors,
                require_table_anchor=True,
            )
        )

    assert authorized(unit.id)
    evidence["source_page"] = 3
    assert not authorized(
        projection_id(ESA, 3, evidence["source_table"], evidence["model"], unit.text)
    )


@pytest.mark.parametrize("change", ["declaration", "table", "anchor"])
def test_open_index_revokes_the_projection_if_a_source_changes(
    tmp_path: Path, change: str
) -> None:
    import sqlite3

    raw, output, proofs, declaration, table, unit = single_table()
    target = write_index(tmp_path, raw, output, proofs)
    with closing(DocumentIndex(target, encoder=None)) as index:

        def results() -> set[str]:
            return {
                h.chunk_id
                for h in index.search(
                    "Current", "en", [1], publication=Snapshot.read(raw)
                )
            }

        assert unit.id in results()
        with closing(sqlite3.connect(target)) as db, db:
            if change == "anchor":
                db.execute("DELETE FROM meta WHERE key='external_axis_anchors'")
            else:
                cid = declaration.id if change == "declaration" else table.id
                db.execute("UPDATE chunks SET text = 'changed' WHERE id=?", (cid,))
        assert unit.id not in results()


def test_merged_ranges_do_not_manufacture_new_evidence_rows() -> None:
    from test_chunking import Words

    from index.table_units import project_tables

    spans = [cell(1, 0, "Current (A)"), cell(1, 1, "12"), cell(1, 2, "19")]
    for item in spans:
        item["row_end"] = 16
    independent = [cell(16, 0, "Mass (kg)"), cell(16, 1, "80"), cell(16, 2, "90")]
    source = original(
        f"| Model | {LEFT} | {RIGHT} |\n| Current (A) | 12 | 19 |\n| Mass (kg) | 80 | 90 |",
        [*header(), *spans, *independent],
    )
    snapshot = Snapshot.read(catalogue(RIGHT))
    compiled, proofs = project_tables([source], snapshot, {}, {}, Words(), 120)
    assert [row for unit in compiled for row in unit.source_rows] == [1, 16]
    assert len(proofs) == 1
    assert not render_projection(source.source_cells, 2, [9])
    assert not permits(source, 2, 9, f"| Model | {RIGHT} |\n| Current (A) | 19 |")


def test_an_original_full_width_cell_needs_its_exact_review(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    from test_chunking import Words
    from test_publication import authority

    from index.table_compiler import compile_scopes
    from linker_genie import manual_tables

    power = cell(1, 1, "25000")
    power["col_end"] = 3
    cells = [*header(), cell(1, 0, "Rated power (W)"), power]
    table = original(
        f"| Model | {LEFT} | {RIGHT} |\n| Rated power (W) | 25000 |  |", cells
    )
    answer = f"| Model | {RIGHT} |\n| Rated power (W) | 25000 |"
    assert not permits(table, 2, 1, answer)
    key = (SHA, TABLE)
    reviews = {key: (cells_digest(cells), (1,))}
    monkeypatch.setattr(manual_tables, "FULL_WIDTH_CELLS", reviews, raising=False)
    assert permits(table, 2, 1, answer)
    raw = catalogue(RIGHT)
    with closing(authority(raw)) as client:
        output, proofs = compile_scopes([table], raw, client, Words(), 120)
    assert [
        chunk.text for chunk in output if "table_projection" in proofs.get(chunk.id, {})
    ] == [answer]
    moved = [replace(unit, page=3) if unit.id in proofs else unit for unit in output]
    path = write_index(tmp_path, raw, moved, proofs)
    with closing(DocumentIndex(path, encoder=None)) as index:
        assert not index.loaded()["preparation_complete"]
        assert not index.search("power", "en", [1], publication=Snapshot.read(raw))
    reviews[key] = (cells_digest(cells), (2,))
    assert not permits(table, 2, 1, answer)
    reviews[key] = (cells_digest(cells), (1,))
    power["bbox"] = (139.0, 50.0, 159.0, 60.0)
    assert not permits(table, 2, 1, answer)
