"""Compile exact compatibility rows and condition-bound product overviews."""

from __future__ import annotations

from dataclasses import replace
from typing import Any, cast

from index.chunking import Chunk, Tokenizer
from index.document_metadata import document_kind_of
from index.publication_proof import ScopeProof, product_scope
from linker_genie.publication import Snapshot
from linker_genie.table_projection import (
    COMPATIBILITY_STATEMENT,
    cells_digest,
    compatibility_batteries,
    compatibility_inverters,
    compatibility_pair_id,
    compatibility_pair_text,
    compatibility_row_in_source,
    overview_id,
    overview_row,
    overview_row_in_source,
    overview_text,
    read_cells,
)


def compile_pairs(
    chunks: list[Chunk],
    source: Snapshot,
    statuses: dict[str, str],
    tokenizer: Tokenizer,
    max_tokens: int,
    anchors: dict[str, dict[str, Any]],
) -> tuple[list[Chunk], dict[str, ScopeProof]]:
    """Make a two-product unit only from an explicit statement and exact row."""
    models = {
        str(p.get("model", "")).casefold(): pid for pid, p in source.products.items()
    }
    output: list[Chunk] = []
    scopes: dict[str, ScopeProof] = {}
    for table in chunks:
        anchor = anchors.get(table.id, {})
        origins = anchor.get("axis_source", [])
        if (
            anchor.get("compatibility_section") != COMPATIBILITY_STATEMENT
            or len(origins) != 1
        ):
            continue
        cells = read_cells(table.source_cells)
        if cells is None:
            continue
        batteries = compatibility_batteries(origins[0]["text"])
        for row in sorted({c["row_start"] for c in cells if c["row_start"] > 0}):
            if not compatibility_row_in_source(
                cells, row, table.text, table.source_rows
            ):
                continue
            for inverter in compatibility_inverters(cells, row):
                for battery in batteries:
                    bid, iid = (
                        models.get(battery.casefold()),
                        models.get(inverter.casefold()),
                    )
                    if (
                        bid is None
                        or iid is None
                        or bid == iid
                        or statuses.get(battery.casefold()) != "published"
                        or statuses.get(inverter.casefold()) != "published"
                    ):
                        continue
                    for did, doc in source.documents.items():
                        if (
                            doc["blob_sha256"] != table.doc_sha256
                            or document_kind_of(
                                str(doc["type"]), str(doc.get("role", ""))
                            )
                            != "compatibility"
                            or not {bid, iid}.issubset(doc["product_ids"])
                            or did not in source.products[bid]["documents"]
                            or did not in source.products[iid]["documents"]
                        ):
                            continue
                        battery_model = str(source.products[bid]["model"])
                        inverter_model = str(source.products[iid]["model"])
                        text = compatibility_pair_text(battery_model, inverter_model)
                        header = f"{battery_model} | {inverter_model} | p. {table.page}"
                        tokens = tokenizer.count(header + "\n" + text)
                        if tokens > max_tokens:
                            continue
                        cid = compatibility_pair_id(
                            table.doc_sha256, table.page, table.source_table, text
                        )
                        if cid in scopes:
                            continue
                        ids = sorted([bid, iid])
                        proof: dict[str, Any] = {
                            "product_ids": ids,
                            "basis": "compatibility_pair",
                            "source_chunk_ids": [origins[0]["chunk_id"], table.id],
                            "document_ids": [did],
                            "associations": [
                                {
                                    "document_id": did,
                                    "document_revision": doc["document_revision"],
                                    "blob_sha256": table.doc_sha256,
                                    "product_id": pid,
                                    "product_revision": source.products[pid][
                                        "product_revision"
                                    ],
                                }
                                for pid in ids
                            ],
                            "compatibility_pair": {
                                "battery_id": bid,
                                "inverter_id": iid,
                                "battery": battery_model,
                                "inverter": inverter_model,
                                "source_sha256": table.doc_sha256,
                                "source_page": table.page,
                                "source_table": table.source_table,
                                "source_row": row,
                                "source_cells": list(cells),
                                "source_cells_sha256": cells_digest(cells),
                                "table_chunk_id": table.id,
                                "battery_source": origins[0],
                            },
                        }
                        output.append(
                            replace(
                                table,
                                id=cid,
                                kind="text",
                                header=header,
                                text=text,
                                tokens=tokens,
                                source_table="",
                                source_cells=(),
                                source_rows=(),
                                source_headings=(),
                                preceding_text=(),
                            )
                        )
                        scopes[cid] = cast(ScopeProof, proof)
    return output, scopes


def compile_overviews(
    chunks: list[Chunk],
    source: Snapshot,
    statuses: dict[str, str],
    tokenizer: Tokenizer,
    max_tokens: int,
    anchors: dict[str, dict[str, Any]],
) -> tuple[list[Chunk], dict[str, ScopeProof]]:
    models = {
        str(p.get("model", "")).casefold(): pid for pid, p in source.products.items()
    }
    output: list[Chunk] = []
    scopes: dict[str, ScopeProof] = {}
    for table in chunks:
        anchor = anchors.get(table.id, {})
        lang = anchor.get("overview_lang")
        origins, fragments = (
            anchor.get("axis_source", []),
            anchor.get("overview_fragments", []),
        )
        if lang not in ("en", "de") or len(origins) != 2:
            continue
        cells = read_cells(table.source_cells)
        if cells is None:
            continue
        for row in sorted({c["row_start"] for c in cells if c["row_start"] >= 2}):
            for col in (5, 6, 7):
                native = overview_row(cells, row, col, lang)
                if native is None:
                    continue
                model, series = native
                pid = models.get(model.casefold())
                if pid is None or statuses.get(model.casefold()) != "published":
                    continue
                matches = [
                    f for f in fragments if overview_row_in_source(model, col, row, f)
                ]
                if len(matches) != 1:
                    continue
                text = overview_text(model, series, lang, [o["text"] for o in origins])
                if text is None:
                    continue
                proof = product_scope(source, table.doc_sha256, pid)
                proof["basis"] = "compatibility_series"
                proof["associations"] = [
                    a
                    for a in proof["associations"]
                    if document_kind_of(
                        str(source.documents[a["document_id"]]["type"]),
                        str(source.documents[a["document_id"]].get("role", "")),
                    )
                    == "compatibility"
                ]
                proof["document_ids"] = sorted(
                    {a["document_id"] for a in proof["associations"]}
                )
                if not proof["associations"]:
                    continue
                header = f"{model} | p. {table.page}"
                tokens = tokenizer.count(header + "\n" + text)
                if tokens > max_tokens:
                    continue
                cid = overview_id(
                    table.doc_sha256, table.page, table.source_table, text
                )
                if cid in scopes:
                    continue
                proof["source_chunk_ids"] = list(
                    dict.fromkeys(
                        [
                            table.id,
                            matches[0]["chunk_id"],
                            *(o["chunk_id"] for o in origins),
                        ]
                    )
                )
                extended: dict[str, Any] = {
                    **proof,
                    "compatibility_series": {
                        "product_id": pid,
                        "model": model,
                        "lang": lang,
                        "source_sha256": table.doc_sha256,
                        "source_page": table.page,
                        "source_table": table.source_table,
                        "source_row": row,
                        "source_column": col,
                        "source_cells": list(cells),
                        "source_cells_sha256": cells_digest(cells),
                        "table_chunk_id": table.id,
                        "fragment_chunk_id": matches[0]["chunk_id"],
                    },
                }
                output.append(
                    replace(
                        table,
                        id=cid,
                        kind="text",
                        header=header,
                        text=text,
                        tokens=tokens,
                        source_table="",
                        source_cells=(),
                        source_rows=(),
                        source_headings=(),
                        preceding_text=(),
                    )
                )
                scopes[cid] = cast(ScopeProof, extended)
    return output, scopes
