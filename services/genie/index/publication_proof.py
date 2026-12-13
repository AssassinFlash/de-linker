"""Evidence carried by indexed passages and derived per-product units."""

from __future__ import annotations

from typing import Any, NotRequired, TypedDict

from index.document_metadata import document_kind_of
from linker_genie.publication import Snapshot


class TableColumns(TypedDict):
    """Original ordered column labels for one native parsed TableItem."""

    source_table: str
    header_chunk_ids: list[str]
    product_ids: list[int]
    labels: list[str]
    heading: str
    source_rows: NotRequired[list[int]]
    source_chunk_id: NotRequired[str]
    text_sha256: NotRequired[str]
    excluded_role_rows: NotRequired[list[dict[str, Any]]]
    excluded_labels: NotRequired[list[str]]


class NativeTable(TypedDict):
    """All original fragments of one native table, in source order."""

    source_table: str
    source_chunk_ids: list[str]


class ScopeProof(TypedDict):
    """The authored or explicit Woo document scope behind an allowed passage."""

    product_ids: list[int]
    basis: str
    source_chunk_ids: list[str]
    document_ids: list[str]
    associations: list[dict[str, Any]]
    matrix_reference: NotRequired[dict[str, Any]]
    listing: NotRequired[dict[str, Any]]
    table_columns: NotRequired[TableColumns]
    native_table: NotRequired[NativeTable]
    referenced_products: NotRequired[list[dict[str, Any]]]
    manual_scope: NotRequired[dict[str, Any]]
    reviewed_manual: NotRequired[dict[str, Any]]
    compatibility_pair: NotRequired[dict[str, Any]]
    compatibility_series: NotRequired[dict[str, Any]]
    compatibility_overview_statement: NotRequired[dict[str, Any]]
    hs3_conditional_certificate: NotRequired[dict[str, Any]]
    hs3_datasheet_de: NotRequired[dict[str, Any]]
    table_projection: NotRequired[dict[str, Any]]
    single_model_projection: NotRequired[dict[str, Any]]
    family_scope: NotRequired[dict[str, Any]]
    author_restrictions: NotRequired[list[dict[str, Any]]]
    warranty_scope: NotRequired[dict[str, Any]]
    certificate_scope: NotRequired[dict[str, Any]]
    certificate_fragment: NotRequired[dict[str, Any]]
    model_identity_revision: NotRequired[str]


def constrain(proof: ScopeProof, boundaries: list[dict[str, Any]]) -> ScopeProof:
    return {
        **proof,
        "author_restrictions": boundaries,
        "source_chunk_ids": list(
            dict.fromkeys(
                [
                    *proof["source_chunk_ids"],
                    *(b["source_chunk_id"] for b in boundaries),
                ]
            )
        ),
    }


def product_scope(
    source: Snapshot, sha: str, pid: int, *, manual: bool = False
) -> ScopeProof:
    documents = [
        document
        for document in source.documents.values()
        if document["blob_sha256"] == sha
        and pid in document["product_ids"]
        and (
            not manual
            or document_kind_of(str(document["type"]), str(document.get("role", "")))
            == "manual"
        )
    ]
    return {
        "product_ids": [pid],
        "basis": "table_projection",
        "source_chunk_ids": [],
        "document_ids": sorted(d["document_id"] for d in documents),
        "associations": [
            {
                "document_id": document["document_id"],
                "document_revision": document["document_revision"],
                "blob_sha256": sha,
                "product_id": pid,
                "product_revision": source.products[pid]["product_revision"],
            }
            for document in documents
        ],
    }
