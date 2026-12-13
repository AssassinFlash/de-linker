"""Compose original passages and reviewed answer units for a single Woo revision."""

from __future__ import annotations

import hashlib
from dataclasses import replace
from typing import Any

from index import hs3_warranty_terms
from index.certificate_fragments import compile_certificate_fragments
from index.certificate_units import compile_certificate_subjects
from index.chunking import Chunk, Tokenizer
from index.compatibility_esa import compile_esa
from index.compatibility_tables import compile_overviews, compile_pairs
from index.compatibility_units import compile_physical_compatibility
from index.document_listing import compile_listings
from index.hs3_evidence import compile_hs3_evidence
from index.manual_evidence import compile_manual_evidence
from index.native_scope import compile_native
from index.publication_proof import ScopeProof, constrain, product_scope
from index.table_anchors import external_axis_anchors as external_axis_anchors
from index.table_context import _author_contexts as _author_contexts
from index.table_context import _series_cover_for_axis as _series_cover_for_axis
from index.table_units import project_tables
from index.warranty import compile_procedures, compile_terms
from index.warranty_named import compile_named_terms
from linker_genie.family_scope import family_id
from linker_genie.publication import PublicationClient, Snapshot
from linker_genie.publication_scope import author_scope_allows
from linker_genie.source_models import (
    family_labels,
    family_mentions,
    model_pattern,
    model_shapes,
    unknown_models,
)


def _family_units(
    chunks: list[Chunk],
    source: Snapshot,
    statuses: dict[str, str],
    tokenizer: Tokenizer,
    max_tokens: int,
    strict: dict[str, ScopeProof],
    contexts: dict[str, list[dict[str, Any]]],
) -> tuple[list[Chunk], dict[str, ScopeProof]]:
    """Literal family manual scope plus Woo associations, with finer overrides.

    A family title can support shared instructions, never an unnamed parameter
    table or another variant's explicit facts. Each current model gets its own
    answer unit so removing B does not revoke unchanged common instructions for A.
    """
    models = {
        pid: str(product.get("model", "")) for pid, product in source.products.items()
    }
    labels = {model.casefold() for model in models.values() if model}.union(statuses)
    families = family_labels(labels)
    shapes = model_shapes(labels)
    origins: dict[str, dict[str, tuple[str, str]]] = {}
    for chunk in chunks:
        named = family_mentions(chunk.section, families)
        if len(named) != 1 or unknown_models(
            chunk.section, set(), shapes, section=True, families=families
        ):
            continue
        family = next(iter(named))
        origins.setdefault(chunk.doc_sha256, {}).setdefault(
            family, (chunk.id, chunk.section)
        )
    output: list[Chunk] = []
    scopes: dict[str, ScopeProof] = {}
    for chunk in chunks:
        if chunk.kind != "text":
            continue
        if chunk.id in strict or chunk.id in contexts:
            # Existing finer authored evidence is authoritative. A generic
            # family pass never widens it, including same-section continuation.
            continue
        own = family_mentions(chunk.section, families)
        candidates = origins.get(chunk.doc_sha256, {})
        if len(own) == 1:
            family = next(iter(own))
            anchor = (chunk.id, chunk.section)
        elif own or len(candidates) != 1:
            continue
        else:
            family, anchor = next(iter(candidates.items()))
        if any(
            model_pattern(label).search(chunk.text) for label in labels
        ) or unknown_models(
            chunk.section + "\n" + chunk.text,
            set(),
            shapes,
            section=True,
            families=families,
        ):
            continue
        for pid, model in models.items():
            if not model.casefold().startswith(family + "-"):
                continue
            proof = product_scope(source, chunk.doc_sha256, pid, manual=True)
            if not proof["associations"]:
                continue
            header = " | ".join(
                part
                for part in [model, family, chunk.section, f"p. {chunk.page}"]
                if part
            )
            tokens = tokenizer.count(header + "\n" + chunk.text)
            if tokens > max_tokens:
                continue
            cid = family_id(chunk.doc_sha256, chunk.page, model, chunk.id, chunk.text)
            output.append(replace(chunk, id=cid, header=header, tokens=tokens))
            scopes[cid] = {
                **proof,
                "basis": "family_manual",
                "source_chunk_ids": list(dict.fromkeys([anchor[0], chunk.id])),
                "family_scope": {
                    "family": family,
                    "quote": anchor[1],
                    "anchor_chunk_id": anchor[0],
                    "source_chunk_id": chunk.id,
                    "source_page": chunk.page,
                    "source_sha256": chunk.doc_sha256,
                    "product_id": pid,
                    "model": model,
                    "text_sha256": hashlib.sha256(chunk.text.encode()).hexdigest(),
                },
            }
    return output, scopes


def compile_scopes(
    chunks: list[Chunk],
    manifest: dict[str, Any],
    authority: PublicationClient,
    tokenizer: Tokenizer,
    max_tokens: int,
) -> tuple[list[Chunk], dict[str, ScopeProof]]:
    """Reuse original parses, binding each derived unit to its own Woo links."""
    native = compile_native(chunks, manifest, authority)
    source, relevant = native.source, native.relevant
    statuses, result = native.statuses, native.proofs
    contexts = _author_contexts(relevant, source, statuses)
    for cid in list(result):
        if cid not in contexts:
            continue
        constrained = constrain(result[cid], contexts[cid])
        if author_scope_allows(
            constrained, set(constrained["product_ids"]), source.products
        ):
            result[cid] = constrained
        else:
            del result[cid]
    output = list(chunks)
    projected, projections = project_tables(
        relevant, source, statuses, contexts, tokenizer, max_tokens
    )
    output.extend(projected)
    result.update(projections)
    source_anchors = external_axis_anchors(relevant)
    compatibility, compatibility_scopes = compile_pairs(
        relevant, source, statuses, tokenizer, max_tokens, source_anchors
    )
    output.extend(compatibility)
    result.update(compatibility_scopes)
    overviews, overview_scopes = compile_overviews(
        relevant, source, statuses, tokenizer, max_tokens, source_anchors
    )
    output.extend(overviews)
    result.update(overview_scopes)

    physical, physical_scopes = compile_physical_compatibility(
        relevant,
        overviews,
        overview_scopes,
        source,
        statuses,
        tokenizer,
        max_tokens,
        source_anchors,
    )
    output.extend(physical)
    result.update(physical_scopes)

    esa, esa_scopes = compile_esa(
        relevant, source, statuses, tokenizer, max_tokens, source_anchors
    )
    output.extend(esa)
    result.update(esa_scopes)

    hs3_units, hs3_scopes = compile_hs3_evidence(
        relevant, source, statuses, tokenizer, max_tokens
    )
    output.extend(hs3_units)
    result.update(hs3_scopes)

    hs3_terms, hs3_term_scopes = hs3_warranty_terms.compile_hs3_warranty_terms(
        relevant, source, statuses, tokenizer, max_tokens
    )
    output.extend(hs3_terms)
    result.update(hs3_term_scopes)
    manual_units, manual_scopes = _family_units(
        relevant, source, statuses, tokenizer, max_tokens, result, contexts
    )
    output.extend(manual_units)
    result.update(manual_scopes)

    reviewed_manuals, reviewed_scopes = compile_manual_evidence(
        relevant, source, tokenizer, max_tokens, restricted_contexts=contexts
    )
    output.extend(reviewed_manuals)
    result.update(reviewed_scopes)

    procedures, procedure_scopes = compile_procedures(
        relevant,
        output,
        result,
        source,
        tokenizer,
        max_tokens,
        restricted_contexts=contexts,
        axis_anchors=source_anchors,
    )
    output.extend(procedures)
    result.update(procedure_scopes)
    terms, term_scopes = compile_terms(
        relevant,
        procedures,
        procedure_scopes,
        tokenizer,
        max_tokens,
        restricted_contexts=contexts,
    )
    output.extend(terms)
    result.update(term_scopes)

    named_terms, named_scopes = compile_named_terms(
        relevant, source, tokenizer, max_tokens, restricted_contexts=contexts
    )
    output.extend(named_terms)
    result.update(named_scopes)
    certificates, certificate_scopes = compile_certificate_subjects(
        relevant, source, tokenizer, max_tokens, contexts
    )
    output.extend(certificates)
    result.update(certificate_scopes)
    fragments, fragment_scopes = compile_certificate_fragments(
        relevant, source, result, tokenizer, max_tokens
    )
    output.extend(fragments)
    result.update(fragment_scopes)

    units, listing_scopes = compile_listings(
        relevant, source, statuses, tokenizer, max_tokens
    )
    output.extend(units)
    result.update(listing_scopes)
    for scope in result.values():
        scope["model_identity_revision"] = source.model_identity_revision
    return output, result
