"""Revalidate source-bound certificate excerpts before exposing individual facts."""

from __future__ import annotations

import hashlib
import re
from dataclasses import replace
from typing import Any

from index.chunking import Chunk, Tokenizer
from index.publication_proof import ScopeProof
from linker_genie.certificate_scope import (
    certificate_document,
    certificate_fragment_id,
    certificate_fragment_text,
    certificate_registration,
    lcie_declaration,
    lcie_limitation,
    split_declaration,
)
from linker_genie.publication import Snapshot
from linker_genie.publication_scope import authorize_chunk
from linker_genie.source_models import (
    model_pattern as _model_pattern,
)


def compile_certificate_fragments(
    chunks: list[Chunk],
    source: Snapshot,
    proofs: dict[str, ScopeProof],
    tokenizer: Tokenizer,
    max_tokens: int,
) -> tuple[list[Chunk], dict[str, ScopeProof]]:
    """Retain positive certificate facts only when their original proof holds."""
    originals = {chunk.id: chunk for chunk in chunks}
    positions = {chunk.id: position for position, chunk in enumerate(chunks)}
    links = [
        {
            "document_id": did,
            "document_revision": document["document_revision"],
            "blob_sha256": document["blob_sha256"],
            "product_id": pid,
            "product_revision": source.products[pid]["product_revision"],
        }
        for did, document in source.documents.items()
        for pid in document["product_ids"]
        if pid in source.products
    ]
    output: list[Chunk] = []
    result: dict[str, ScopeProof] = {}
    for original_id, origin in proofs.items():
        chunk = originals.get(original_id)
        if (
            chunk is None
            or chunk.source_picture
            or origin["basis"]
            not in {
                "passage",
                "section",
                "section_model",
                "document_model",
                "common_terms",
            }
        ):
            continue
        for did in origin["document_ids"]:
            document = source.documents.get(did)
            if document is None or not certificate_document(document):
                continue
            for pid in origin["product_ids"]:
                product = source.products.get(pid)
                if product is None or pid not in document["product_ids"]:
                    continue
                model = str(product.get("model", ""))
                anchors = [
                    originals[anchor_id]
                    for anchor_id in origin["source_chunk_ids"]
                    if anchor_id in originals
                    and originals[anchor_id].doc_sha256 == chunk.doc_sha256
                    and _model_pattern(model).search(originals[anchor_id].text)
                ]
                anchors.sort(key=lambda anchor: anchor.page != chunk.page)
                if not anchors:
                    continue
                anchor = anchors[0]
                middle: list[Chunk] = []
                if split_declaration(chunk.text):
                    distance = positions[anchor.id] - positions[chunk.id]
                    middle = chunks[positions[chunk.id] + 1 : positions[anchor.id]]
                    if (
                        anchor.page != chunk.page
                        or anchor.lang != chunk.lang
                        or distance not in (1, 2)
                        or any(
                            c.doc_sha256 != chunk.doc_sha256
                            or c.page != chunk.page
                            or not re.fullmatch(r"[A-Za-z]{1,8}", c.text.strip())
                            for c in middle
                        )
                    ):
                        continue
                registration = None
                if anchor.page != chunk.page:
                    number = certificate_registration(anchor.text)
                    registration = next(
                        (
                            candidate
                            for candidate in chunks
                            if candidate.doc_sha256 == chunk.doc_sha256
                            and candidate.page == chunk.page
                            and number
                            and certificate_registration(candidate.text) == number
                        ),
                        None,
                    )
                    if registration is None:
                        continue
                limitation = None
                if lcie_declaration(chunk.text):
                    limitation = next(
                        (
                            candidate
                            for candidate in chunks
                            if candidate.doc_sha256 == chunk.doc_sha256
                            and candidate.page == chunk.page
                            and lcie_limitation(candidate.text)
                        ),
                        None,
                    )
                    if limitation is None:
                        continue
                text = certificate_fragment_text(
                    chunk.text,
                    model,
                    subject_text=anchor.text,
                    limitation_text=limitation.text if limitation else "",
                )
                if text is None:
                    continue

                def anchor_evidence(item: Chunk) -> dict[str, Any]:
                    return {
                        "page": item.page,
                        "chunk_id": item.id,
                        "kind": item.kind,
                        "text": item.text,
                        "lang": item.lang,
                    }

                cid = certificate_fragment_id(
                    chunk.doc_sha256, chunk.page, model, chunk.id, did, text
                )
                header = f"{model} | {document['title']} | p. {chunk.page}"
                tokens = tokenizer.count(header + "\n" + text)
                if tokens > max_tokens:
                    continue
                proof: ScopeProof = {
                    "product_ids": [pid],
                    "basis": "certificate_fragment",
                    "source_chunk_ids": list(
                        dict.fromkeys(
                            [
                                chunk.id,
                                *origin["source_chunk_ids"],
                                *(c.id for c in middle),
                                *([registration.id] if registration else []),
                                *([limitation.id] if limitation else []),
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
                    "certificate_fragment": {
                        "product_id": pid,
                        "document_id": did,
                        "model": model,
                        "source_sha256": chunk.doc_sha256,
                        "source_page": chunk.page,
                        "source_chunk_id": chunk.id,
                        "source_kind": chunk.kind,
                        "source_text": chunk.text,
                        "origin_scope": origin,
                        "subject_anchor": anchor_evidence(anchor),
                        "registration_anchor": (
                            anchor_evidence(registration) if registration else None
                        ),
                        "limitation_anchor": (
                            anchor_evidence(limitation) if limitation else None
                        ),
                        "between_anchors": [anchor_evidence(c) for c in middle],
                        "source_lang": chunk.lang,
                        "text_sha256": hashlib.sha256(text.encode()).hexdigest(),
                    },
                }
                if not authorize_chunk(
                    chunk.doc_sha256,
                    [pid],
                    links,
                    proof,
                    products=source.products,
                    documents=source.documents,
                    chunk_id=cid,
                    text=text,
                ):
                    continue
                output.append(
                    replace(
                        chunk,
                        id=cid,
                        kind="text",
                        header=header,
                        text=text,
                        tokens=tokens,
                        source_table="",
                        source_headings=(),
                        preceding_text=(),
                        source_cells=(),
                        source_rows=(),
                    )
                )
                result[cid] = proof
    return output, result
