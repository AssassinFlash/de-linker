"""A single Woo product cannot inherit another model's page-local declaration."""

from __future__ import annotations

import gzip
import hashlib
import json
from contextlib import closing
from dataclasses import replace
from pathlib import Path

import pytest
from test_chunking import Words
from test_publication import authority
from test_publication_columns import ESA, FIXTURES, chunks, manifest
from test_table_compiler_axis import write_index
from test_table_projection_boundaries import LEFT, RIGHT, single_table
from test_table_scope_fixes import compile_all, table_units

from index.chunking import Chunk
from index.table_anchors import external_axis_anchors
from index.table_compiler import compile_scopes
from index.table_context import _author_contexts
from index.table_units import project_tables
from linker_genie.publication import Snapshot
from linker_genie.publication_scope import authorize_chunk
from linker_genie.retrieval import DocumentIndex


def local_declaration(original: Chunk, text: str) -> Chunk:
    digest = hashlib.sha256(("text\0" + text).encode()).hexdigest()[:8]
    return replace(
        original, page=2, text=text, id=f"{original.doc_sha256[:12]}-p2-{digest}"
    )


@pytest.mark.parametrize(
    "label",
    [
        RIGHT,
        f"Technical Data {RIGHT}",
        f"{RIGHT} only",
        f"Nur für {RIGHT}",
        "Modell: H2-25K-T4",
        "Type designation: ZX3300",
        f"Specifications for {RIGHT}",
        f"Technische Spezifikationen {RIGHT}",
        f"{RIGHT} — Off-grid",
        f"Gilt nur für {RIGHT}",
    ],
)
def test_a_new_model_on_the_page_overrides_the_cover_even_if_unpublished(
    label: str,
) -> None:
    raw, _, _, cover, table, _ = single_table()
    local = local_declaration(cover, label)
    table = replace(table, preceding_text=(cover.id, local.id))
    with closing(authority(raw)) as client:
        output, scopes = compile_scopes(
            [cover, local, table], raw, client, Words(), 120
        )
    assert not table_units(table.doc_sha256, output, scopes)


@pytest.mark.parametrize(
    "label",
    [
        LEFT,
        "Technical data",
        "IP65",
        "RS485",
        "RS485 / IP65",
        "IEC61000-6-2, EN50549-1",
        f"{LEFT}:",
        f"[{LEFT}]",
        "Compatible with meter ZX3300.",
        "Compatible with meter ZX3300*1 / ZX3301.",
        "Dieses Gerät unterstützt den Zähler ZX3300.",
        "Οδηγία ηλεκτρομαγνητικής συμβατότητας 2014/30/EU (EMC)",
        "Директива за радиооборудването 2014/53/EU (RED)",
        "Rádióberendezésekről szóló irányelv 2014/53/EU (RED)",
        "Radioiekārtu direktīva 2014/53/EU (RED)",
        "The RS485 ports A1/B1 and A2/B2 can only be connected to one device.",
    ],
)
def test_an_engineering_marker_or_accessory_is_not_a_new_subject(label: str) -> None:
    raw, _, _, cover, table, _ = single_table()
    local = local_declaration(cover, label)
    table = replace(table, preceding_text=(cover.id, local.id))
    with closing(authority(raw)) as client:
        output, scopes = compile_scopes(
            [cover, local, table], raw, client, Words(), 120
        )
    assert any(
        "Current (A)" in u.text for u in table_units(table.doc_sha256, output, scopes)
    )


def test_a_product_name_containing_a_space_is_one_declaration() -> None:
    raw, _, _, cover, table, _ = single_table()
    raw["products"][0]["model"] = "eManager-C1 Pro"
    heading = local_declaration(cover, "Technical Data eManager-C1 Pro")
    table = replace(table, preceding_text=(heading.id,))
    with closing(authority(raw)) as client:
        output, scopes = compile_scopes([heading, table], raw, client, Words(), 120)
    assert table_units(table.doc_sha256, output, scopes)


@pytest.mark.parametrize(
    "label",
    [
        RIGHT,
        f"{RIGHT}:",
        f"{RIGHT}*1",
        f"{RIGHT} / H2-36K-T3",
        f"Specifications for {RIGHT}",
        f"Technische Spezifikationen {RIGHT}",
        f"{RIGHT} — Off-grid",
        f"Gilt nur für {RIGHT}",
    ],
)
def test_stale_proof_cannot_hide_a_local_model_from_authorization_or_search(
    tmp_path: Path,
    label: str,
) -> None:
    raw, output, proofs, cover, table, unit = single_table()
    local = local_declaration(cover, label)
    index = output.index(table)
    output[index : index + 1] = [
        local,
        replace(table, preceding_text=(cover.id, local.id)),
    ]
    snapshot = Snapshot.read(raw)
    scope = proofs[unit.id]
    assert not authorize_chunk(
        unit.doc_sha256,
        [1],
        scope["associations"],
        scope,
        products=snapshot.products,
        documents=snapshot.documents,
        chunk_id=unit.id,
        text=unit.text,
        external_axis_anchors=external_axis_anchors(output),
        require_table_anchor=True,
    )
    with closing(
        DocumentIndex(write_index(tmp_path, raw, output, proofs), encoder=None)
    ) as loaded:
        assert not any(
            h.chunk_id == unit.id
            for h in loaded.search("Current", "en", [1], publication=snapshot)
        )


@pytest.mark.parametrize(
    "label",
    [
        f"{RIGHT}:",
        f"{RIGHT}*1",
        f"{RIGHT} / H2-36K-T3",
        f"{RIGHT}：",
        f"• {RIGHT} †2",
        f"{RIGHT} (1)",
        f"[{RIGHT}]",
        f"{RIGHT}¹",
        f"{RIGHT} (EU)",
        f"{LEFT} | {RIGHT}",
        f"{RIGHT}/{LEFT}",
        f"{LEFT}, {RIGHT}*2",
        f"{RIGHT} and {LEFT}",
        f"{LEFT} oder {RIGHT} (DE)",
        f"{LEFT}\n{RIGHT}‡",
        f"{RIGHT} • {LEFT} • H2-36K-T3",
        f"{RIGHT}*1 / {LEFT}*2",
        f"**{RIGHT.lower()}**",
        f"{LEFT} / H2-25K-T4",
        f"Product: Hybrid inverter\n• {LEFT},{RIGHT},STS200-80-10\nDirective 2014/53/EU",
        f"{RIGHT}: AC output",
    ],
)
def test_decorated_or_mixed_model_headings_close_both_paths(label: str) -> None:
    raw, _, previous, cover, table, unit = single_table()
    local = local_declaration(cover, label)
    native = [cover, local, replace(table, preceding_text=(cover.id, local.id))]
    snapshot = Snapshot.read(raw)
    statuses = {LEFT.casefold(): "published"}
    contexts = _author_contexts(native, snapshot, statuses)
    units, scopes = project_tables(native, snapshot, statuses, contexts, Words(), 120)
    # Exercise the normal path, then the same native anchors with a previous
    # generation's projection even when the new compiler refused the table.
    scope = scopes.get(unit.id, previous[unit.id])
    allowed = authorize_chunk(
        unit.doc_sha256,
        [1],
        scope["associations"],
        scope,
        products=snapshot.products,
        documents=snapshot.documents,
        chunk_id=unit.id,
        text=unit.text,
        external_axis_anchors=external_axis_anchors(native),
        require_table_anchor=True,
    )
    assert (units, allowed) == ([], [])


def test_two_edition_headings_with_no_row_review_are_not_a_single_model() -> None:
    original = chunks(ESA)
    unreviewed = [
        replace(part, source_table="docling:p2:#/tables/103")
        if part.source_table
        else part
        for part in original
    ]
    output, scopes = compile_all(unreviewed)
    assert not table_units(ESA, output, scopes)


def test_the_reviewed_shared_column_has_two_physical_page_two_headings(
    tmp_path: Path,
) -> None:
    """The first Docling text runs across the page break. Its last span is on p. 2."""
    raw = manifest()
    product = next(p["model"] for p in raw["products"] if p["product_id"] == 6321)
    data = json.loads(gzip.decompress((FIXTURES / f"{ESA}.json.gz").read_bytes()))
    positions = {}
    for item in data["texts"]:
        for span in item["prov"]:
            start, end = span["charspan"]
            word = item["text"][start:end]
            if span["page_no"] == 2 and word.startswith(product.rsplit("-", 1)[0]):
                positions[word] = span["bbox"]
    (other,) = positions.keys() - {product}
    left, right = positions[product], positions[other]
    assert left["r"] < right["l"] and left["t"] == right["t"]
    output, scopes = compile_all(chunks(ESA))
    units = table_units(ESA, output, scopes)
    assert not any(24 in unit.source_rows for unit in units)
    (current,) = [unit for unit in units if 41 in unit.source_rows]
    assert (
        "Off-grid" in current.text
        and "| Max. AC Output Current (A) | 198.5 |" in current.text
    )
    cells = scopes[current.id]["single_model_projection"]["source_cells"]
    (value,) = [c for c in cells if c["row_start"] == 41 and c["col_start"] == 1]
    x0, _, x1, _ = value["bbox"]
    assert left["r"] < (x0 + x1) / 2 < right["l"]
    raw["documents"].sort(key=lambda doc: doc["blob_sha256"] != ESA)
    with closing(
        DocumentIndex(write_index(tmp_path, raw, output, scopes), encoder=None)
    ) as loaded:
        hits = loaded.search(
            "Max. AC Output Current",
            "en",
            [6321],
            neighbours=False,
            publication=Snapshot.read(raw),
        )
        assert any(h.chunk_id == current.id and h.page == 2 for h in hits)
        assert not any("198.5" in h.text and "Off-grid" not in h.text for h in hits)


def test_a_native_model_column_keeps_its_own_physical_axis() -> None:
    from test_table_projection_boundaries import cell, header, original

    raw, _, _, cover, _, _ = single_table()
    heading = local_declaration(cover, "Technical Data")
    grid = [*header()[:2], cell(1, 0, "Current (A)"), cell(1, 1, "9")]
    table = original(f"| Model | {LEFT} |\n| Current (A) | 9 |", grid, heading.id)
    with closing(authority(raw)) as client:
        output, scopes = compile_scopes([heading, table], raw, client, Words(), 120)
    (unit,) = [u for u in output if "table_projection" in scopes.get(u.id, {})]
    snapshot = Snapshot.read(raw)
    scope = scopes[unit.id]
    assert authorize_chunk(
        unit.doc_sha256,
        [1],
        scope["associations"],
        scope,
        products=snapshot.products,
        documents=snapshot.documents,
        chunk_id=unit.id,
        text=unit.text,
        external_axis_anchors=external_axis_anchors(output),
        require_table_anchor=True,
    )
