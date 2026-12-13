"""Compile verified certificate subjects from authored headings and statements."""

from __future__ import annotations

import hashlib
import re
from dataclasses import replace
from typing import Any, cast

from index.certificate_tables import compile_report_subjects, compile_unit_subjects
from index.chunking import Chunk, Tokenizer
from index.publication_proof import ScopeProof
from linker_genie.certificate_scope import (
    attestation_table_valid,
    certificate_boundaries_allow,
    certificate_document,
    certificate_id,
    certificate_text,
    red_table_valid,
    valid_certificate_scope,
)
from linker_genie.publication import Snapshot
from linker_genie.table_projection import cells_digest


def compile_certificate_subjects(
    chunks: list[Chunk],
    source: Snapshot,
    tokenizer: Tokenizer,
    max_tokens: int,
    contexts: dict[str, list[dict[str, Any]]],
) -> tuple[list[Chunk], dict[str, ScopeProof]]:
    """Bind a safe certificate excerpt to one current document/model relation."""
    output: list[Chunk] = []
    scopes: dict[str, ScopeProof] = {}
    covered: set[tuple[str, int, str]] = set()
    originals = {chunk.id: chunk for chunk in chunks}
    positions = {chunk.id: position for position, chunk in enumerate(chunks)}
    certificates: dict[str, list[tuple[str, dict[str, Any]]]] = {}
    for did, document in source.documents.items():
        if certificate_document(document):
            certificates.setdefault(document["blob_sha256"], []).append((did, document))
    for chunk in chunks:
        if (
            chunk.kind != "text"
            or chunk.source_picture
            or chunk.doc_sha256 not in certificates
        ):
            continue
        boundaries = []
        for boundary in contexts.get(chunk.id, []):
            prior = originals.get(boundary.get("source_chunk_id", ""))
            if (
                prior is None
                or prior.doc_sha256 != chunk.doc_sha256
                or prior.kind != "text"
            ):
                break
            boundaries.append(
                {
                    "kind": boundary.get("kind"),
                    "quote": boundary.get("quote"),
                    "source_chunk_id": prior.id,
                    "source_page": prior.page,
                    "source_text": prior.text,
                    "source_section": prior.section,
                    "source_headings": list(prior.source_headings),
                }
            )
        else:
            for did, document in certificates[chunk.doc_sha256]:
                for pid in document["product_ids"]:
                    product = source.products.get(pid)
                    if product is None or (did, pid, chunk.lang) in covered:
                        continue
                    model = str(product.get("model", ""))
                    text = certificate_text(chunk.text, model)
                    declaration: Chunk | None = None
                    between: list[Chunk] = []
                    statement: Chunk | None = None
                    statement_table: dict[str, Any] | None = None
                    limitation: Chunk | None = None
                    unit_standard: Chunk | None = None
                    unit_statement: Chunk | None = None
                    appendix_anchors: dict[str, Chunk] = {}
                    red_anchors: dict[str, Any] = {}
                    if text is None:
                        position = positions[chunk.id]
                        for start in range(position - 1, max(position - 3, -1), -1):
                            candidate = chunks[start]
                            middle = chunks[start + 1 : position]
                            if (
                                candidate.doc_sha256 != chunk.doc_sha256
                                or candidate.page != chunk.page
                                or candidate.section != chunk.section
                                or not chunk.section
                                or candidate.lang != chunk.lang
                                or candidate.kind != "text"
                                or candidate.source_picture
                                or any(
                                    item.doc_sha256 != chunk.doc_sha256
                                    or item.page != chunk.page
                                    or item.section != chunk.section
                                    or item.kind != "text"
                                    or not item.source_picture
                                    or not re.fullmatch(
                                        r"[A-Za-z]{1,8}", item.text.strip()
                                    )
                                    or item.text.strip().casefold()
                                    in {"only", "nur", "not", "no"}
                                    for item in middle
                                )
                            ):
                                continue
                            text = certificate_text(
                                chunk.text, model, declaration_text=candidate.text
                            )
                            if text is not None:
                                declaration, between = candidate, middle
                                break
                    if text is None:
                        position = positions[chunk.id]
                        if position + 2 < len(chunks):
                            table, candidate = chunks[position + 1 : position + 3]
                            table_evidence = {
                                "page": table.page,
                                "chunk_id": table.id,
                                "kind": table.kind,
                                "text": table.text,
                                "source_table": table.source_table,
                                "source_rows": list(table.source_rows),
                                "source_cells": list(table.source_cells),
                                "cells_sha256": cells_digest(table.source_cells),
                            }
                            if (
                                table.doc_sha256 == chunk.doc_sha256
                                and candidate.doc_sha256 == chunk.doc_sha256
                                and candidate.page == chunk.page
                                and candidate.kind == "text"
                                and not candidate.source_picture
                                and candidate.lang == chunk.lang
                                and attestation_table_valid(
                                    table_evidence, chunk.doc_sha256, chunk.page
                                )
                            ):
                                for limit in chunks[position + 2 : position + 6]:
                                    if (
                                        limit.doc_sha256 != chunk.doc_sha256
                                        or limit.page != chunk.page
                                        or limit.kind != "text"
                                        or limit.source_picture
                                        or limit.lang != chunk.lang
                                    ):
                                        continue
                                    text = certificate_text(
                                        chunk.text,
                                        model,
                                        attestation_text=candidate.text,
                                        limitation_text=limit.text,
                                    )
                                    if text is not None:
                                        statement, statement_table, limitation = (
                                            candidate,
                                            table_evidence,
                                            limit,
                                        )
                                        break
                    if text is None:
                        position = positions[chunk.id]
                        if position + 2 < len(chunks):
                            standard, candidate = chunks[position + 1 : position + 3]
                            if all(
                                item.doc_sha256 == chunk.doc_sha256
                                and item.page == chunk.page
                                and item.kind == "text"
                                and not item.source_picture
                                for item in (standard, candidate)
                            ):
                                text = certificate_text(
                                    chunk.text,
                                    model,
                                    unit_standard_text=standard.text,
                                    unit_statement_text=candidate.text,
                                )
                                if text is not None:
                                    unit_standard, unit_statement = standard, candidate
                    if (
                        text is None
                        and chunk.page > 1
                        and "Type Designation" in chunk.text
                        and "Input Voltage Range" in chunk.text
                    ):
                        previous_page_items = [
                            item
                            for item in chunks
                            if item.doc_sha256 == chunk.doc_sha256
                            and item.page == chunk.page - 1
                            and item.kind == "text"
                            and not item.source_picture
                        ]
                        matches = {
                            "identity": [
                                item
                                for item in previous_page_items
                                if "Certificate No.:" in item.text
                            ],
                            "standards": [
                                item
                                for item in previous_page_items
                                if "IEC 61010-1:2010+A1" in item.text
                            ],
                            "claim": [
                                item
                                for item in previous_page_items
                                if "This certificate is based on our Testing and Certification Regulation"
                                in item.text
                            ],
                        }
                        if all(len(items) == 1 for items in matches.values()):
                            anchors = {
                                role: items[0] for role, items in matches.items()
                            }
                            text = certificate_text(
                                chunk.text,
                                model,
                                appendix={
                                    role: item.text for role, item in anchors.items()
                                },
                            )
                            if text is not None:
                                appendix_anchors = anchors
                    if (
                        text is None
                        and chunk.page == 1
                        and "Composition du (of) document" in chunk.text
                    ):
                        position = positions[chunk.id]
                        header_chunk = chunks[position - 1] if position else None
                        statements = [
                            c
                            for c in chunks
                            if c.doc_sha256 == chunk.doc_sha256
                            and c.page == 2
                            and c.kind == "text"
                            and not c.source_picture
                            and "LCIE declares that" in c.text
                        ]
                        if (
                            header_chunk
                            and header_chunk.doc_sha256 == chunk.doc_sha256
                            and header_chunk.page == 1
                            and header_chunk.kind == "text"
                            and not header_chunk.source_picture
                            and len(statements) == 1
                        ):
                            red_statement = statements[0]
                            marker_candidates = [
                                e
                                for e in red_statement.source_certificate_evidence
                                if e.get("kind") == "certificate_page_marker"
                            ]
                            index = positions[red_statement.id]
                            if len(marker_candidates) == 1 and index + 2 < len(chunks):
                                table, limit = chunks[index + 1 : index + 3]
                                table_evidence = {
                                    "page": table.page,
                                    "chunk_id": table.id,
                                    "kind": table.kind,
                                    "text": table.text,
                                    "source_table": table.source_table,
                                    "source_rows": list(table.source_rows),
                                    "source_cells": list(table.source_cells),
                                    "cells_sha256": cells_digest(table.source_cells),
                                }
                                if (
                                    table.doc_sha256 == chunk.doc_sha256
                                    and limit.doc_sha256 == chunk.doc_sha256
                                    and limit.page == 2
                                    and limit.kind == "text"
                                    and not limit.source_picture
                                    and red_table_valid(
                                        table_evidence, chunk.doc_sha256
                                    )
                                    and all(
                                        contexts.get(item.id, [])
                                        == contexts.get(chunk.id, [])
                                        for item in (red_statement, table, limit)
                                    )
                                ):
                                    red = {
                                        "header": header_chunk.text,
                                        "statement": red_statement.text,
                                        "limitation": limit.text,
                                    }
                                    text = certificate_text(chunk.text, model, red=red)
                                    if text is not None:
                                        red_anchors = {
                                            "header": {
                                                "page": header_chunk.page,
                                                "chunk_id": header_chunk.id,
                                                "kind": header_chunk.kind,
                                                "text": header_chunk.text,
                                            },
                                            "statement": {
                                                "page": red_statement.page,
                                                "chunk_id": red_statement.id,
                                                "kind": red_statement.kind,
                                                "text": red_statement.text,
                                            },
                                            "limitation": {
                                                "page": limit.page,
                                                "chunk_id": limit.id,
                                                "kind": limit.kind,
                                                "text": limit.text,
                                            },
                                            "table": table_evidence,
                                            "page_marker": marker_candidates[0],
                                        }
                    if text is None or not certificate_boundaries_allow(
                        boundaries,
                        sha=chunk.doc_sha256,
                        page=chunk.page,
                        original=chunk.id,
                        source_text=chunk.text,
                        model=model,
                        declaration_text=declaration.text if declaration else "",
                        attestation_text=statement.text if statement else "",
                        limitation_text=limitation.text if limitation else "",
                        unit_standard_text=unit_standard.text if unit_standard else "",
                        unit_statement_text=unit_statement.text
                        if unit_statement
                        else "",
                        appendix={
                            role: item.text for role, item in appendix_anchors.items()
                        },
                        red={
                            role: red_anchors[role]["text"]
                            for role in ("header", "statement", "limitation")
                        }
                        if red_anchors
                        else {},
                    ):
                        continue
                    cid = certificate_id(
                        chunk.doc_sha256, chunk.page, model, chunk.id, did, text
                    )
                    header = f"{model} | {document['title']} | p. {chunk.page}"
                    tokens = tokenizer.count(header + "\n" + text)
                    if tokens > max_tokens:
                        continue
                    proof: ScopeProof = {
                        "product_ids": [pid],
                        "basis": "certificate_subject",
                        "source_chunk_ids": list(
                            dict.fromkeys(
                                [
                                    chunk.id,
                                    *([declaration.id] if declaration else []),
                                    *(item.id for item in between),
                                    *([statement.id] if statement else []),
                                    *(
                                        [statement_table["chunk_id"]]
                                        if statement_table
                                        else []
                                    ),
                                    *([limitation.id] if limitation else []),
                                    *([unit_standard.id] if unit_standard else []),
                                    *([unit_statement.id] if unit_statement else []),
                                    *(item.id for item in appendix_anchors.values()),
                                    *(
                                        [
                                            red_anchors[role]["chunk_id"]
                                            for role in (
                                                "header",
                                                "statement",
                                                "limitation",
                                                "table",
                                            )
                                        ]
                                        if red_anchors
                                        else []
                                    ),
                                    *(
                                        cast(str, b["source_chunk_id"])
                                        for b in boundaries
                                    ),
                                ]
                            )
                        ),
                        "document_ids": [did],
                        "associations": [
                            {
                                "document_id": did,
                                "document_revision": document["document_revision"],
                                "blob_sha256": chunk.doc_sha256,
                                "product_id": pid,
                                "product_revision": product["product_revision"],
                            }
                        ],
                        "certificate_scope": {
                            "product_id": pid,
                            "document_id": did,
                            "model": model,
                            "source_sha256": chunk.doc_sha256,
                            "source_page": chunk.page,
                            "source_chunk_id": chunk.id,
                            "source_text": chunk.text,
                            "author_boundaries": boundaries,
                            "text_sha256": hashlib.sha256(text.encode()).hexdigest(),
                            **({"red_anchors": red_anchors} if red_anchors else {}),
                            **(
                                {
                                    "appendix_anchors": {
                                        role: {
                                            "page": item.page,
                                            "chunk_id": item.id,
                                            "kind": item.kind,
                                            "text": item.text,
                                        }
                                        for role, item in appendix_anchors.items()
                                    }
                                }
                                if appendix_anchors
                                else {}
                            ),
                            **(
                                {
                                    "source_section": chunk.section,
                                    "source_lang": chunk.lang,
                                    "declaration_anchor": {
                                        "page": declaration.page,
                                        "chunk_id": declaration.id,
                                        "kind": declaration.kind,
                                        "text": declaration.text,
                                        "section": declaration.section,
                                        "lang": declaration.lang,
                                    },
                                    "between_anchors": [
                                        {
                                            "page": item.page,
                                            "chunk_id": item.id,
                                            "kind": item.kind,
                                            "text": item.text,
                                            "section": item.section,
                                            "lang": item.lang,
                                            "source_picture": item.source_picture,
                                        }
                                        for item in between
                                    ],
                                }
                                if declaration
                                else {}
                            ),
                            **(
                                {
                                    "unit_standard_anchor": {
                                        "page": unit_standard.page,
                                        "chunk_id": unit_standard.id,
                                        "kind": unit_standard.kind,
                                        "text": unit_standard.text,
                                    },
                                    "unit_statement_anchor": {
                                        "page": unit_statement.page,
                                        "chunk_id": unit_statement.id,
                                        "kind": unit_statement.kind,
                                        "text": unit_statement.text,
                                    },
                                }
                                if unit_standard and unit_statement
                                else {}
                            ),
                            **(
                                {
                                    "source_lang": chunk.lang,
                                    "statement_anchor": {
                                        "page": statement.page,
                                        "chunk_id": statement.id,
                                        "kind": statement.kind,
                                        "text": statement.text,
                                        "lang": statement.lang,
                                    },
                                    "statement_table": statement_table,
                                    "limitation_anchor": {
                                        "page": limitation.page,
                                        "chunk_id": limitation.id,
                                        "kind": limitation.kind,
                                        "text": limitation.text,
                                        "lang": limitation.lang,
                                    },
                                }
                                if statement and statement_table and limitation
                                else {}
                            ),
                        },
                    }
                    if not valid_certificate_scope(
                        proof,
                        [pid],
                        source.products,
                        source.documents,
                        sha=chunk.doc_sha256,
                        chunk_id=cid,
                        text=text,
                    ):
                        continue
                    output.append(
                        replace(
                            chunk,
                            id=cid,
                            header=header,
                            text=text,
                            tokens=tokens,
                            source_headings=(),
                            preceding_text=(),
                            source_cells=(),
                            source_rows=(),
                        )
                    )
                    scopes[cid] = proof
                    covered.add((did, pid, chunk.lang))
    report_units, report_scopes = compile_report_subjects(
        chunks, source, tokenizer, max_tokens, contexts, covered
    )
    output.extend(report_units)
    scopes.update(report_scopes)
    unit_units, unit_scopes = compile_unit_subjects(
        chunks, source, tokenizer, max_tokens, contexts, covered
    )
    output.extend(unit_units)
    scopes.update(unit_scopes)
    return output, scopes
