"""Project checked equipment-list and compatibility-matrix references."""

from __future__ import annotations

from collections.abc import Iterator
from dataclasses import replace
from typing import Any

from index.chunking import Chunk, Tokenizer
from index.publication_proof import ScopeProof
from index.warranty import reviewed_sheet
from linker_genie.compatibility_esa import valid_row
from linker_genie.document_listing import REGISTER, listing
from linker_genie.matrix_reference import (
    MATRIX,
    conditions,
    lynx_sources,
    matrix_entry,
    needs_sheet,
    physical_row,
    source_ids,
)
from linker_genie.publication import Snapshot
from linker_genie.table_projection import cells_digest


def _fragment(c: Chunk) -> dict[str, Any]:
    return {
        "chunk": c.id,
        "page": c.page,
        "text": c.text,
        "source_sha256": c.doc_sha256,
        "source_table": c.source_table,
        "section": c.section,
        "headings": list(c.source_headings),
        "rows": list(c.source_rows),
        "grid": cells_digest(c.source_cells),
    }


def _entries(
    c: Chunk,
    doc: dict[str, Any],
    product: dict[str, Any],
    source: Snapshot,
    by_id: dict[str, Chunk],
) -> Iterator[tuple[str, str, list[str], dict[str, Any]]]:
    role = str(doc.get("role") or doc.get("type", ""))
    model = str(product.get("model", ""))
    if c.id in REGISTER:
        src = {
            "chunk": c.id,
            "page": c.page,
            "text": c.text,
            "kind": c.kind,
            "section": c.section,
            "headings": list(c.source_headings),
            "table": c.source_table,
        }
        pair = listing(src, c.doc_sha256, model, role)
        if pair:
            yield *pair, [c.id], {"listing": src}
    elif (
        c.id in MATRIX
        and role in {"compatibility", "compatibility_list"}
        and c.kind == "table"
    ):
        ref = _fragment(c)
        required = physical_row(c.id)
        if required:
            original = by_id.get(required)
            if (
                not original
                or original.doc_sha256 != c.doc_sha256
                or original.kind != "table"
                or original.source_picture
            ):
                return
            proof = next(
                (
                    row
                    for row in original.source_physical_evidence
                    if valid_row(row, c.doc_sha256, required, original.text)
                ),
                None,
            )
            if proof is None:
                return
            ref["physical"] = proof
        extra = conditions(c.id)
        if extra:
            ref["conditions"] = [
                _fragment(part)
                for key in extra
                if (part := by_id.get(key)) is not None
                and part.kind == "table"
                and not part.source_picture
            ]
        lynx = lynx_sources(c.id, c.doc_sha256)
        if lynx:
            manual = by_id.get(lynx[0])
            if not manual or manual.kind != "table" or manual.source_picture:
                return
            if len(lynx) == 2:
                footnote = by_id.get(lynx[1])
                if not footnote or footnote.kind != "text" or footnote.source_picture:
                    return
                ref["derating"] = _fragment(footnote)
            for did in product.get("documents", []):
                bound = source.documents.get(did)
                if (
                    not bound
                    or bound["blob_sha256"] != manual.doc_sha256
                    or (bound.get("role") or bound.get("type")) != "manual"
                    or product["product_id"] not in bound["product_ids"]
                ):
                    continue
                ref["manual"] = {
                    **_fragment(manual),
                    "document_id": did,
                    "document_revision": bound["document_revision"],
                }
                if pair := matrix_entry(ref, model, None):
                    yield *pair, source_ids(ref), {"matrix_reference": ref}
                    return
            return
        if needs_sheet(c.id):
            for did in product.get("documents", []):
                other = source.documents.get(did)
                if other and (sheet := reviewed_sheet(other, product, by_id)):
                    if pair := matrix_entry(ref, model, sheet):
                        yield (
                            *pair,
                            [c.id, sheet["cover_chunk_id"], sheet["model_chunk_id"]],
                            {"matrix_reference": {**ref, "sheet": sheet}},
                        )
        elif pair := matrix_entry(ref, model, None):
            yield *pair, source_ids(ref), {"matrix_reference": ref}


def compile_listings(
    chunks: list[Chunk],
    source: Snapshot,
    statuses: dict[str, str],
    tokenizer: Tokenizer,
    limit: int,
) -> tuple[list[Chunk], dict[str, ScopeProof]]:
    out: list[Chunk] = []
    scopes: dict[str, ScopeProof] = {}
    by_id = {c.id: c for c in chunks}
    for c in chunks:
        if (c.id not in REGISTER and c.id not in MATRIX) or c.source_picture:
            continue
        for did, doc in source.documents.items():
            if doc["blob_sha256"] != c.doc_sha256:
                continue
            for pid in doc["product_ids"]:
                product = source.products.get(pid, {})
                model = str(product.get("model", ""))
                if (
                    did not in product.get("documents", [])
                    or statuses.get(model.casefold()) != "published"
                    or str(product.get("brand", "")).casefold() != "goodwe"
                ):
                    continue
                for cid, text, ids, proof in _entries(c, doc, product, source, by_id):
                    header = f"{model} | p. {c.page}"
                    tokens = tokenizer.count(header + "\n" + text)
                    if tokens > limit or cid in scopes:
                        continue
                    out.append(
                        replace(
                            c,
                            id=cid,
                            kind="text",
                            section="",
                            source_table="",
                            source_rows=(),
                            source_cells=(),
                            source_headings=(),
                            header=header,
                            text=text,
                            tokens=tokens,
                        )
                    )
                    grant: ScopeProof = {
                        "basis": "matrix_reference"
                        if "matrix_reference" in proof
                        else "document_listing",
                        "product_ids": [pid],
                        "source_chunk_ids": ids,
                        "document_ids": [did],
                        "associations": [
                            {
                                "document_id": did,
                                "document_revision": doc["document_revision"],
                                "blob_sha256": c.doc_sha256,
                                "product_id": pid,
                                "product_revision": product["product_revision"],
                            }
                        ],
                    }
                    if "matrix_reference" in proof:
                        grant["matrix_reference"] = proof["matrix_reference"]
                    else:
                        grant["listing"] = proof["listing"]
                    scopes[cid] = grant
    return out, scopes
