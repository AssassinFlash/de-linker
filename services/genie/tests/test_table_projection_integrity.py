"""Exercise original source cells through compilation and current association checks."""

from __future__ import annotations

import hashlib
from dataclasses import replace
from pathlib import Path

from test_publication_columns import ESA, chunks, manifest
from test_table_compiler_axis import write_index
from test_table_scope_fixes import compile_all, table_units

from linker_genie.figures import tag
from linker_genie.publication import Snapshot
from linker_genie.publication_scope import authorize_chunk
from linker_genie.retrieval import DocumentIndex


def test_a_shifted_value_does_not_turn_a_property_into_a_section() -> None:
    """The original ESA scan has two labels whose value landed one logical row up."""
    output, scopes = compile_all(chunks(ESA))
    snapshot = Snapshot.read(manifest())
    text = []
    for unit in table_units(ESA, output, scopes):
        scope = scopes[unit.id]
        allowed = authorize_chunk(
            ESA,
            scope["product_ids"],
            scope["associations"],
            scope,
            products=snapshot.products,
            documents=snapshot.documents,
            chunk_id=unit.id,
            text=unit.text,
        )
        assert [item["product_id"] for item in allowed] == [6321]
        text.append(unit.text)
    combined = "\n".join(text)
    assert "| Cell Capacity (Ah) | 314 |" in combined
    assert "| Max. System Efficiency | 92.0% |" in combined
    assert "| AC Output Data (On-grid) |  |" in combined
    assert "| AC Output Data (Off-grid) |  |" in combined
    assert "| Output THDi (@Linear |  |" not in combined
    assert "| Cell Type |  |" not in combined
    assert all(
        "Off-grid" not in part for part in text if "Max. System Efficiency" in part
    )


def test_efficiency_reaches_the_index_with_its_page_and_condition_intact(
    tmp_path: Path,
) -> None:
    raw = manifest()
    raw["documents"].sort(key=lambda doc: doc["blob_sha256"] != ESA)
    output, proofs = compile_all(chunks(ESA))
    loaded = DocumentIndex(write_index(tmp_path, raw, output, proofs), encoder=None)
    try:
        for lang in ("en", "de"):
            hits = loaded.search(
                "Max. System Efficiency",
                lang,
                [6321],
                neighbours=False,
                publication=Snapshot.read(raw),
            )
            match = next(
                h for h in hits if "| Max. System Efficiency | 92.0% |" in h.text
            )
            assert match.page == 2 and match.product_ids == (6321,)
            assert "Output THDi" not in match.text and "Off-grid" not in match.text
            assert "92.0%" in tag(match.chunk_id, match.text).figures.values()
            assert (
                proofs[match.chunk_id]["single_model_projection"]["source_rows"][0]
                == 48
            )
        current = next(p for p in raw["products"] if p["product_id"] == 6321)
        current["product_revision"] += "-changed"
        assert not loaded.search(
            "Max. System Efficiency", "en", [6321], publication=Snapshot.read(raw)
        )
    finally:
        loaded.close()


def unreviewed_heading(heading: str, column: int = 1) -> list[str]:
    inputs = chunks(ESA)
    for i, part in enumerate(inputs):
        if not part.source_table:
            continue
        for cell in part.source_cells:
            if cell["row_start"] == 0 and cell["col_start"] == column:
                cell["text"] = heading
        inputs[i] = replace(
            part,
            # Isolate the heading from the second edition's own declaration.
            # Unreviewed twin headings have a separate refusal regression.
            preceding_text=tuple(
                cid
                for cid in part.preceding_text
                if any(c.id == cid and c.page < part.page for c in inputs)
            ),
            text=part.text.replace(("Battery Data", "LFP (LiFePO4)")[column], heading),
            source_table="docling:p2:#/tables/103",
        )
    output, proofs = compile_all(inputs)
    return [
        unit.text
        for unit in table_units(ESA, output, proofs)
        if proofs[unit.id]["basis"] == "table_single_model"
    ]


def test_a_second_product_in_an_unproven_column_cannot_borrow_the_cover_model() -> None:
    """An unreviewed heading may name chemistry, but never another product."""
    assert unreviewed_heading("LFP (LiFePO4)")
    assert not unreviewed_heading("GW7K-HCA-20")


def test_a_damaged_heading_cannot_abort_preparation() -> None:
    assert not unreviewed_heading("Battery | Data", column=0)


def test_a_later_declaration_with_a_valid_text_digest_cannot_authorize_earlier_rows() -> (
    None
):
    """The model may precede its table on a previous page, never follow it."""
    output, scopes = compile_all(chunks(ESA))
    chunk = table_units(ESA, output, scopes)[0]
    proof = scopes[chunk.id]
    source = proof["single_model_projection"]
    declaration = source["declaration"]
    assert declaration["page"] < chunk.page
    digest = hashlib.sha256(("text\0" + declaration["text"]).encode()).hexdigest()[:8]
    declaration["page"] = chunk.page + 1
    later = f"{ESA[:12]}-p{declaration['page']}-{digest}"
    old = declaration["chunk_id"]
    declaration["chunk_id"] = later
    proof["source_chunk_ids"] = [
        later if c == old else c for c in proof["source_chunk_ids"]
    ]
    snapshot = Snapshot.read(manifest())
    assert not authorize_chunk(
        ESA,
        proof["product_ids"],
        proof["associations"],
        proof,
        products=snapshot.products,
        documents=snapshot.documents,
        chunk_id=chunk.id,
        text=chunk.text,
    )


def test_an_invalid_source_reference_cannot_break_the_entire_read() -> None:
    """Malformed stored references deny the affected passage, without a server error."""
    output, scopes = compile_all(chunks(ESA))
    unit = table_units(ESA, output, scopes)[0]
    proof = scopes[unit.id]
    snapshot = Snapshot.read(manifest())
    for damaged in (1, proof["single_model_projection"]["declaration"]["chunk_id"]):
        assert not authorize_chunk(
            ESA,
            proof["product_ids"],
            proof["associations"],
            dict(proof, source_chunk_ids=damaged),
            products=snapshot.products,
            documents=snapshot.documents,
            chunk_id=unit.id,
            text=unit.text,
        )
