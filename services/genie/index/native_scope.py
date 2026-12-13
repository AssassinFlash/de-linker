"""Resolve one Woo snapshot and prove which original passages belong to it."""

from __future__ import annotations

import re
from collections.abc import Iterator
from dataclasses import dataclass
from typing import Any

from index.chunking import Chunk
from index.document_metadata import document_kind_of
from index.native_columns import table_columns
from index.publication_proof import ScopeProof
from linker_genie.publication import PublicationClient, Snapshot
from linker_genie.source_models import (
    family_labels as _family_labels,
)
from linker_genie.source_models import (
    model_pattern as _model_pattern,
)
from linker_genie.source_models import (
    model_shapes,
)
from linker_genie.source_models import (
    unknown_models as _unknown_models,
)
from linker_genie.source_roles import (
    manual_scope_models,
    meter_references,
)

COMMON_SCOPE = re.compile(
    r"(?:covered\s+by|subject\s+to).{0,80}(?:these|this)\s+warranty"
    r"|warranty\s+terms\s+and\s+conditions.{0,80}(?:apply|cover)"
    r"|(?:certificate|declaration).{0,100}(?:refers\s+to|above.mentioned|listed\s+(?:models|products))"
    r"|Garantiebedingungen.{0,80}(?:gelten|umfassen)"
    r"|(?:Zertifikat|Erklärung).{0,100}(?:oben|genannt|aufgeführten)",
    re.IGNORECASE | re.DOTALL,
)
PARAMETER_PROSE = re.compile(
    r"\b(?:nominal|rated|capacity|voltage|frequency|efficiency|dimensions|weight|MPPT)\b"
    r"|\b(?:technical\s+(?:data|parameters)|Nennleistung|Kapazität|Spannung|Frequenz)\b"
    r"|\b\d+(?:[.,]\d+)?\s*(?:[kmunMGT]?(?:Hz|Wh|W|VA|V|Ah|A)|kg|mm|cm)\b"
    r"|\d\s*[°℃]",
    re.IGNORECASE,
)


def _manual_scopes(
    chunks: list[Chunk],
    documents: dict[str, list[dict[str, Any]]],
    models: dict[int, str],
) -> dict[str, dict[str, Any]]:
    """The manufacturer's literal declaration, not a generated file header.

    A declaration may also list unavailable models. Its positive, exact current
    subjects retain only their own Woo manual associations; those other models
    acquire no facts or permission (609, shared original A/B).
    """
    output: dict[str, dict[str, Any]] = {}
    for chunk in chunks:
        listed = (
            manual_scope_models(chunk.text)
            if chunk.kind == "text" and not chunk.source_picture
            else set()
        )
        if not listed:
            continue
        associated = {
            pid
            for doc in documents[chunk.doc_sha256]
            if document_kind_of(str(doc["type"]), str(doc.get("role", ""))) == "manual"
            for pid in doc["product_ids"]
        }
        subjects = sorted(pid for pid in associated if models[pid].casefold() in listed)
        if not subjects:
            continue
        # Competing declarations require a more specific source structure.
        if chunk.doc_sha256 in output:
            output[chunk.doc_sha256]["conflict"] = True
        else:
            output[chunk.doc_sha256] = {
                "product_ids": subjects,
                "source_chunk_ids": [chunk.id],
                "quote": chunk.text,
            }
    return {sha: scope for sha, scope in output.items() if not scope.get("conflict")}


def _manual_peripheral(
    chunk: Chunk,
    previous: list[Chunk],
    declaration: dict[str, Any] | None,
    source: Snapshot,
    patterns: dict[str, re.Pattern[str]],
    shapes: set[str],
    families: set[str],
) -> list[dict[str, Any]]:
    """A literal meter role can support host compatibility, never meter facts."""
    if (
        declaration is None
        or chunk.kind != "text"
        or PARAMETER_PROSE.search(chunk.text)
    ):
        return []
    written = meter_references(chunk.text)
    if not written:
        return []
    by_model = {
        str(p.get("model", "")).casefold(): pid for pid, p in source.products.items()
    }
    references = []
    for label, quote in written:
        pid = by_model.get(label.casefold())
        if pid is None or pid in declaration["product_ids"]:
            return []
        references.append(
            {
                "product_id": pid,
                "product_revision": source.products[pid]["product_revision"],
                "model": str(source.products[pid]["model"]),
                "role": "meter",
                "source_chunk_id": chunk.id,
                "quote": quote,
            }
        )
    reference_labels = {ref["model"].casefold() for ref in references}
    # The same sentence explicitly labels METER.485 as a port, rather than a
    # product. Preserve its literal text; this role only classifies that token.
    port_labels = {
        match.casefold()
        for match in re.findall(
            r"\b([A-Za-z][A-Za-z0-9.]*\d[A-Za-z0-9.]*)\s+port\b",
            chunk.text,
            re.IGNORECASE,
        )
    }
    # No local product/model override, other model reference or unknown external
    # device may inherit this compatibility statement's document-wide scope.
    if any(
        pattern.search(chunk.section + "\n" + chunk.text)
        for label, pattern in patterns.items()
        if label not in reference_labels
    ) or _unknown_models(
        chunk.section + "\n" + chunk.text,
        reference_labels.union(port_labels),
        shapes,
        section=True,
        families=families,
    ):
        return []
    for prior in previous:
        if prior.id == chunk.id:
            break
        if prior.doc_sha256 != chunk.doc_sha256 or prior.section != chunk.section:
            continue
        if any(
            pattern.search(prior.text) for pattern in patterns.values()
        ) or _unknown_models(
            prior.text, set(), shapes, section=True, families=families
        ):
            return []
    return references


def _authored_text_parts(chunk: Chunk) -> Iterator[str]:
    """Bound original heading events and passage text for Woo identification."""
    # Woo's exact-text endpoint allows 16,000 UTF-8 bytes. Its exact model-label
    # contract allows 200 bytes; overlap preserves a label crossing a text window.
    limit, overlap = 16000, 200
    for text in (*chunk.source_headings, chunk.section + "\n" + chunk.text):
        if not text.strip():
            continue
        data = text.encode()
        start = 0
        while start < len(data):
            end = min(start + limit, len(data))
            # Byte offsets may land inside an original UTF-8 code point.
            while end < len(data) and data[end] & 0xC0 == 0x80:
                end -= 1
            yield data[start:end].decode()
            if end == len(data):
                break
            start = end - overlap
            while data[start] & 0xC0 == 0x80:
                start -= 1


def _recognized(
    chunks: list[Chunk], authority: PublicationClient, revision: str = ""
) -> dict[str, str]:
    """Woo recognizes original bounded text, including multi-word draft labels.

    A build must not infer an unknown code's permission from an old index. The
    16,000-byte limit is the existing Woo exact-text endpoint's request contract.
    Original empty ancestor headings retain scope; generated headers are excluded.
    """
    # Preserve the existing 16k request windows. A batch transports up to
    # twenty of those windows, rather than making every short heading its own
    # window or creating a new boundary-spanning match between requests.
    windows: list[str] = []
    batch = ""
    seen = set()
    for chunk in chunks:
        for text in _authored_text_parts(chunk):
            if text in seen:
                continue
            seen.add(text)
            joined = batch + "\n" + text if batch else text
            if len(joined.encode()) > 16000:
                windows.append(batch)
                batch = text
            else:
                batch = joined
    if batch:
        windows.append(batch)
    return authority.identify_texts(windows, revision)


@dataclass(frozen=True)
class NativePassages:
    """Keep all subsequent compilers on the exact same authority response."""

    source: Snapshot
    relevant: list[Chunk]
    statuses: dict[str, str]
    proofs: dict[str, ScopeProof]


def compile_native(
    chunks: list[Chunk],
    manifest: dict[str, Any],
    authority: PublicationClient,
) -> NativePassages:
    """Prove authored model scope or a truly model-free Woo document purpose.

    Headers are deliberately excluded: the chunker prepends all document models,
    which is metadata about the file and cannot prove this passage applies to A.
    Mixed documents cannot assign an unnamed B table to remaining published A.
    """
    source = Snapshot.read(manifest)
    models = {
        pid: str(product.get("model", "")) for pid, product in source.products.items()
    }
    # One recognized label may describe several products. Retain them all so
    # an incomplete document association still blocks the whole passage.
    owners: dict[str, set[int]] = {}
    for pid, model in models.items():
        if model:
            owners.setdefault(model.casefold(), set()).add(pid)
    current_labels = set(owners)
    documents: dict[str, list[dict[str, Any]]] = {}
    for document in source.documents.values():
        documents.setdefault(document["blob_sha256"], []).append(document)
    by_document = {
        sha: {pid for doc in relations for pid in doc["product_ids"]}
        for sha, relations in documents.items()
    }
    relevant = [chunk for chunk in chunks if chunk.doc_sha256 in documents]
    native_tables: dict[tuple[str, str], list[str]] = {}
    for chunk in relevant:
        if chunk.kind == "table" and chunk.source_table:
            native_tables.setdefault((chunk.doc_sha256, chunk.source_table), []).append(
                chunk.id
            )
    statuses = _recognized(relevant, authority, source.model_identity_revision)
    labels = set(statuses).union(current_labels)
    families = _family_labels(labels)
    patterns = {label: _model_pattern(label) for label in labels}
    shapes = model_shapes(labels)
    observed: dict[str, tuple[set[int], bool]] = {}
    doc_models: dict[str, set[int]] = {}
    ambiguous: set[str] = set()
    origins: dict[str, list[str]] = {}
    common: dict[str, list[str]] = {}
    sections: dict[tuple[str, str], set[int]] = {}
    section_origins: dict[tuple[str, str], list[str]] = {}
    ambiguous_sections: set[tuple[str, str]] = set()
    for chunk in relevant:
        passage = chunk.section + "\n" + chunk.text
        contained = {
            label for label, pattern in patterns.items() if pattern.search(passage)
        }
        matched = {pid for label in contained for pid in owners.get(label, ())}
        associated = by_document[chunk.doc_sha256]
        blocked = (
            any(
                statuses.get(label) != "published"
                for label in contained
                if label in statuses
            )
            or any(label not in current_labels for label in contained)
            or not matched.issubset(associated)
            or _unknown_models(passage, contained, shapes, families=families)
            or _unknown_models(
                chunk.section, contained, shapes, section=True, families=families
            )
        )
        observed[chunk.id] = matched, blocked
        # A model written inside a diagram can prove that diagram's own text;
        # it does not establish the subject of unrelated body or document text.
        positive = (
            matched.intersection(associated) if not chunk.source_picture else set()
        )
        doc_models.setdefault(chunk.doc_sha256, set()).update(positive)
        section_key = chunk.doc_sha256, chunk.section
        sections.setdefault(section_key, set()).update(positive)
        if positive:
            origins.setdefault(chunk.doc_sha256, []).append(chunk.id)
            section_origins.setdefault(section_key, []).append(chunk.id)
        if not chunk.source_picture and COMMON_SCOPE.search(chunk.text):
            common.setdefault(chunk.doc_sha256, []).append(chunk.id)
        if blocked:
            ambiguous.add(chunk.doc_sha256)
            ambiguous_sections.add(section_key)
    columns, table_conflicts = table_columns(
        relevant, models, patterns, statuses, shapes, observed, families
    )
    manual_scopes = _manual_scopes(relevant, documents, models)
    result: dict[str, ScopeProof] = {}
    for chunk in relevant:
        matched, blocked = observed[chunk.id]
        relations = documents[chunk.doc_sha256]
        general = [
            doc
            for doc in relations
            if document_kind_of(str(doc["type"]), str(doc.get("role", "")))
            in {"warranty", "certificate"}
        ]
        basis, origin = "passage", [chunk.id]
        declaration = manual_scopes.get(chunk.doc_sha256)
        references = _manual_peripheral(
            chunk, relevant, declaration, source, patterns, shapes, families
        )
        if references:
            assert declaration is not None
            matched = set(declaration["product_ids"])
            relations = [
                doc
                for doc in relations
                if document_kind_of(str(doc["type"]), str(doc.get("role", "")))
                == "manual"
            ]
            basis = "manual_peripheral"
            origin = [*declaration["source_chunk_ids"], chunk.id]
        elif blocked or chunk.id in table_conflicts:
            continue
        elif matched:
            if not any(
                patterns[models[pid].casefold()].search(chunk.text) for pid in matched
            ):
                basis = "section"
        elif chunk.id in columns:
            matched = set(columns[chunk.id]["product_ids"])
            if not matched.issubset(by_document[chunk.doc_sha256]):
                continue
            basis, origin = "table_columns", columns[chunk.id]["header_chunk_ids"]
        elif (
            chunk.section
            and (chunk.doc_sha256, chunk.section) not in ambiguous_sections
            and len(sections[(chunk.doc_sha256, chunk.section)]) == 1
        ):
            matched = sections[(chunk.doc_sha256, chunk.section)]
            basis = "section_model"
            origin = section_origins[(chunk.doc_sha256, chunk.section)]
        elif (
            chunk.kind == "text"
            and not PARAMETER_PROSE.search(chunk.text)
            and common.get(chunk.doc_sha256)
            and doc_models.get(chunk.doc_sha256)
            and general
        ):
            # The manufacturer explicitly declares shared terms for the named
            # products. Only model-free non-parameter prose inherits that scope;
            # an unnamed B table/technical value cannot borrow current A's name.
            relations = general
            matched = doc_models[chunk.doc_sha256].intersection(
                pid for doc in general for pid in doc["product_ids"]
            )
            basis = "common_terms"
            origin = sorted(set(common[chunk.doc_sha256] + origins[chunk.doc_sha256]))
        elif chunk.doc_sha256 not in ambiguous:
            explicit = doc_models.get(chunk.doc_sha256, set())
            if len(explicit) == 1:
                matched = explicit
                basis, origin = "document_model", origins[chunk.doc_sha256]
            elif not explicit:
                # Only explicit general document purposes can authorize model-free
                # terms. A nameless technical datasheet/table is not inferred.
                if general:
                    relations = general
                    matched = {
                        pid
                        for doc in general
                        for pid in doc["product_ids"]
                        if pid in models
                    }
                    basis, origin = "woo_document", []
        if matched:
            result[chunk.id] = {
                "product_ids": sorted(matched),
                "basis": basis,
                "source_chunk_ids": origin,
                "document_ids": sorted(doc["document_id"] for doc in relations),
                "associations": [
                    {
                        "document_id": doc["document_id"],
                        "document_revision": doc["document_revision"],
                        "blob_sha256": doc["blob_sha256"],
                        "product_id": pid,
                        "product_revision": source.products[pid]["product_revision"],
                    }
                    for doc in relations
                    for pid in sorted(matched)
                    if pid in doc["product_ids"]
                ],
            }
            if basis == "table_columns":
                result[chunk.id]["table_columns"] = columns[chunk.id]
            if chunk.kind == "table" and chunk.source_table:
                result[chunk.id]["native_table"] = {
                    "source_table": chunk.source_table,
                    "source_chunk_ids": native_tables[
                        (chunk.doc_sha256, chunk.source_table)
                    ],
                }
            if basis == "manual_peripheral":
                assert declaration is not None
                result[chunk.id]["referenced_products"] = references
                result[chunk.id]["manual_scope"] = declaration
    for scope in result.values():
        scope["model_identity_revision"] = source.model_identity_revision
    return NativePassages(source, relevant, statuses, result)
