"""Bind report and unit certificates to their original native table rows."""

from __future__ import annotations

import hashlib
from dataclasses import replace
from typing import Any

from index.chunking import Chunk, Tokenizer
from index.publication_proof import ScopeProof
from linker_genie.certificate_scope import (
    certificate_document,
    certificate_id,
    report_table_text,
    unit_table_text,
    valid_certificate_scope,
)
from linker_genie.publication import Snapshot
from linker_genie.table_projection import cells_digest


def compile_unit_subjects(
    chunks: list[Chunk],
    source: Snapshot,
    tokenizer: Tokenizer,
    max_tokens: int,
    contexts: dict[str, list[dict[str, Any]]],
    covered: set[tuple[str, int, str]],
) -> tuple[list[Chunk], dict[str, ScopeProof]]:
    """Bind a unit certificate's visible wrapped model to its native table."""
    originals = {chunk.id: chunk for chunk in chunks}
    groups: dict[tuple[str, str], list[Chunk]] = {}
    for chunk in chunks:
        if chunk.kind == "table" and chunk.source_table and not chunk.source_picture:
            groups.setdefault((chunk.doc_sha256, chunk.source_table), []).append(chunk)
    output: list[Chunk] = []
    scopes: dict[str, ScopeProof] = {}
    for (sha, table_id), parts in groups.items():
        first = parts[0]
        wraps = [
            e
            for e in first.source_certificate_evidence
            if e.get("kind") == "certificate_model_wrap"
        ]
        if (
            not first.source_cells
            or not wraps
            or any(p.page != first.page for p in parts)
        ):
            continue
        statements = [
            c
            for c in chunks
            if c.doc_sha256 == sha
            and c.page == first.page
            and c.kind == "text"
            and not c.source_picture
            and "The power generating unit mentioned above meets the requirements"
            in c.text
        ]
        if len(statements) != 1:
            continue
        statement = statements[0]
        for did, document in source.documents.items():
            if document["blob_sha256"] != sha or not certificate_document(document):
                continue
            for pid in document["product_ids"]:
                product = source.products.get(pid)
                if product is None or (did, pid, first.lang) in covered:
                    continue
                model = str(product.get("model", ""))
                candidates = [w for w in wraps if w.get("model") == model]
                if len(candidates) != 1:
                    continue
                found = unit_table_text(
                    first.source_cells, model, candidates[0], sha, statement.text
                )
                if found is None:
                    continue
                text, fields = found
                witnesses: list[Chunk] = []
                for row, value in fields:
                    witness = next(
                        (p for p in parts if row in p.source_rows and value in p.text),
                        None,
                    )
                    if witness is None:
                        break
                    if witness not in witnesses:
                        witnesses.append(witness)
                else:
                    boundaries: list[dict[str, Any]] = []
                    seen: set[tuple[str, str, str]] = set()
                    for witness in [*witnesses, statement]:
                        for boundary in contexts.get(witness.id, []):
                            prior = originals.get(boundary.get("source_chunk_id", ""))
                            if (
                                prior is None
                                or prior.kind != "text"
                                or prior.doc_sha256 != sha
                            ):
                                break
                            key = (
                                str(boundary.get("kind")),
                                str(boundary.get("quote")),
                                prior.id,
                            )
                            if key not in seen:
                                seen.add(key)
                                boundaries.append(
                                    {
                                        "kind": key[0],
                                        "quote": key[1],
                                        "source_chunk_id": prior.id,
                                        "source_page": prior.page,
                                        "source_text": prior.text,
                                        "source_section": prior.section,
                                        "source_headings": list(prior.source_headings),
                                    }
                                )
                        else:
                            continue
                        break
                    else:
                        cid = certificate_id(
                            sha, first.page, model, first.id, did, text
                        )
                        header = f"{model} | {document['title']} | p. {first.page}"
                        tokens = tokenizer.count(header + "\n" + text)
                        if tokens > max_tokens:
                            continue
                        proof: ScopeProof = {
                            "product_ids": [pid],
                            "basis": "certificate_subject",
                            "source_chunk_ids": list(
                                dict.fromkeys(
                                    [
                                        first.id,
                                        statement.id,
                                        *(w.id for w in witnesses),
                                        *(
                                            str(b["source_chunk_id"])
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
                                    "blob_sha256": sha,
                                    "product_id": pid,
                                    "product_revision": product["product_revision"],
                                }
                            ],
                            "certificate_scope": {
                                "product_id": pid,
                                "document_id": did,
                                "model": model,
                                "source_sha256": sha,
                                "source_page": first.page,
                                "source_chunk_id": first.id,
                                "source_kind": "table",
                                "source_text": first.text,
                                "author_boundaries": boundaries,
                                "text_sha256": hashlib.sha256(
                                    text.encode()
                                ).hexdigest(),
                                "unit_table": {
                                    "source_table": table_id,
                                    "source_cells": list(first.source_cells),
                                    "cells_sha256": cells_digest(first.source_cells),
                                    "model_wrap": candidates[0],
                                    "statement_anchor": {
                                        "page": statement.page,
                                        "chunk_id": statement.id,
                                        "kind": statement.kind,
                                        "text": statement.text,
                                    },
                                    "fragments": [
                                        {
                                            "page": w.page,
                                            "chunk_id": w.id,
                                            "kind": w.kind,
                                            "text": w.text,
                                            "source_table": w.source_table,
                                            "source_rows": list(w.source_rows),
                                        }
                                        for w in witnesses
                                    ],
                                },
                            },
                        }
                        if not valid_certificate_scope(
                            proof,
                            [pid],
                            source.products,
                            source.documents,
                            sha=sha,
                            chunk_id=cid,
                            text=text,
                        ):
                            continue
                        output.append(
                            replace(
                                first,
                                id=cid,
                                kind="text",
                                header=header,
                                text=text,
                                tokens=tokens,
                                source_table="",
                                preceding_text=(),
                                source_rows=(),
                                source_cells=(),
                                source_headings=(),
                                source_certificate_evidence=(),
                            )
                        )
                        scopes[cid] = proof
                        covered.add((did, pid, first.lang))
    return output, scopes


def compile_report_subjects(
    chunks: list[Chunk],
    source: Snapshot,
    tokenizer: Tokenizer,
    max_tokens: int,
    contexts: dict[str, list[dict[str, Any]]],
    covered: set[tuple[str, int, str]],
) -> tuple[list[Chunk], dict[str, ScopeProof]]:
    """Bind a test conclusion and exact subject to native rows of one table."""
    originals = {chunk.id: chunk for chunk in chunks}
    groups: dict[tuple[str, str], list[Chunk]] = {}
    for chunk in chunks:
        if chunk.kind == "table" and chunk.source_table and not chunk.source_picture:
            groups.setdefault((chunk.doc_sha256, chunk.source_table), []).append(chunk)
    output: list[Chunk] = []
    scopes: dict[str, ScopeProof] = {}
    for (sha, table_id), parts in groups.items():
        first = parts[0]
        if not first.source_cells or any(p.page != first.page for p in parts):
            continue
        for did, document in source.documents.items():
            if document["blob_sha256"] != sha or not certificate_document(document):
                continue
            for pid in document["product_ids"]:
                product = source.products.get(pid)
                if product is None or (did, pid, first.lang) in covered:
                    continue
                model = str(product.get("model", ""))
                found = report_table_text(first.source_cells, model)
                if found is None:
                    continue
                text, fields = found
                witnesses: list[Chunk] = []
                for row, label, value in fields:
                    witness = next(
                        (
                            p
                            for p in parts
                            if row in p.source_rows
                            and label in p.text
                            and value in p.text
                        ),
                        None,
                    )
                    if witness is None:
                        break
                    if witness not in witnesses:
                        witnesses.append(witness)
                else:
                    boundaries: list[dict[str, Any]] = []
                    seen: set[tuple[str, str, str]] = set()
                    for witness in witnesses:
                        for boundary in contexts.get(witness.id, []):
                            prior = originals.get(boundary.get("source_chunk_id", ""))
                            if (
                                prior is None
                                or prior.kind != "text"
                                or prior.doc_sha256 != sha
                            ):
                                break
                            key = (
                                str(boundary.get("kind")),
                                str(boundary.get("quote")),
                                prior.id,
                            )
                            if key not in seen:
                                seen.add(key)
                                boundaries.append(
                                    {
                                        "kind": key[0],
                                        "quote": key[1],
                                        "source_chunk_id": prior.id,
                                        "source_page": prior.page,
                                        "source_text": prior.text,
                                        "source_section": prior.section,
                                        "source_headings": list(prior.source_headings),
                                    }
                                )
                        else:
                            continue
                        break
                    else:
                        cid = certificate_id(
                            sha, first.page, model, first.id, did, text
                        )
                        header = f"{model} | {document['title']} | p. {first.page}"
                        tokens = tokenizer.count(header + "\n" + text)
                        if tokens > max_tokens:
                            continue
                        proof: ScopeProof = {
                            "product_ids": [pid],
                            "basis": "certificate_subject",
                            "source_chunk_ids": list(
                                dict.fromkeys(
                                    [
                                        first.id,
                                        *(w.id for w in witnesses),
                                        *(
                                            str(b["source_chunk_id"])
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
                                    "blob_sha256": sha,
                                    "product_id": pid,
                                    "product_revision": product["product_revision"],
                                }
                            ],
                            "certificate_scope": {
                                "product_id": pid,
                                "document_id": did,
                                "model": model,
                                "source_sha256": sha,
                                "source_page": first.page,
                                "source_chunk_id": first.id,
                                "source_kind": "table",
                                "source_text": first.text,
                                "author_boundaries": boundaries,
                                "text_sha256": hashlib.sha256(
                                    text.encode()
                                ).hexdigest(),
                                "report_table": {
                                    "source_table": table_id,
                                    "source_cells": list(first.source_cells),
                                    "cells_sha256": cells_digest(first.source_cells),
                                    "fragments": [
                                        {
                                            "page": w.page,
                                            "chunk_id": w.id,
                                            "kind": w.kind,
                                            "text": w.text,
                                            "source_table": w.source_table,
                                            "source_rows": list(w.source_rows),
                                        }
                                        for w in witnesses
                                    ],
                                },
                            },
                        }
                        if not valid_certificate_scope(
                            proof,
                            [pid],
                            source.products,
                            source.documents,
                            sha=sha,
                            chunk_id=cid,
                            text=text,
                        ):
                            continue
                        output.append(
                            replace(
                                first,
                                id=cid,
                                kind="text",
                                header=header,
                                text=text,
                                tokens=tokens,
                                source_table="",
                                preceding_text=(),
                                source_rows=(),
                                source_cells=(),
                                source_headings=(),
                            )
                        )
                        scopes[cid] = proof
                        covered.add((did, pid, first.lang))
    return output, scopes
