"""Certificate-only model evidence, replayed against the current Woo relations.

A declaration can list exact models or a finite placeholder enumeration. Its
model axis is evidence of the certificate's subject, never of technical ratings.
Only a small certificate-context fragment is returned to the retrieval layer.
"""

from __future__ import annotations

import hashlib
import re
from collections.abc import Mapping, Sequence
from dataclasses import dataclass
from typing import Any, TypeGuard

from linker_genie.certificate_evidence import (
    certificate_document,
    certificate_fragment_id,
    certificate_id,
    certificate_model_wrap,
    certificate_page_marker,
    certificate_registration,
    has_explicit_exclusion,
    source_identity,
    valid_source_anchor,
)
from linker_genie.certificate_passages import (
    Claims,
    certificate_boundaries_allow,
    certificate_fragment_text,
    certificate_text,
    split_declaration,
    valid_passage,
)
from linker_genie.certificate_statements import lcie_declaration, lcie_limitation
from linker_genie.certificate_tables import (
    attestation_table_valid,
    red_table_valid,
    report_table_text,
    unit_table_text,
    valid_table_passage,
)
from linker_genie.source_models import model_pattern

# The offline compiler and serving validator must use identical selection rules.
__all__ = [
    "attestation_table_valid",
    "certificate_boundaries_allow",
    "certificate_document",
    "certificate_fragment_id",
    "certificate_fragment_text",
    "certificate_id",
    "certificate_model_wrap",
    "certificate_page_marker",
    "certificate_registration",
    "certificate_text",
    "has_explicit_exclusion",
    "lcie_declaration",
    "lcie_limitation",
    "red_table_valid",
    "report_table_text",
    "split_declaration",
    "unit_table_text",
    "valid_certificate_fragment",
    "valid_certificate_scope",
]


def _source_ids(scope: Mapping[str, Any]) -> list[str]:
    ids = scope.get("source_chunk_ids")
    if not isinstance(ids, list) or any(
        not isinstance(cid, str) or not cid for cid in ids
    ):
        return []
    return ids


@dataclass(frozen=True, slots=True)
class _Source:
    """One verified Woo relation and the native chunk from which the excerpt was made."""

    pid: int
    did: str
    model: str
    sha: str
    page: int
    original: str
    text: str
    ids: list[str]

    def text_anchor(self, anchor: Any, page: int) -> TypeGuard[dict[str, Any]]:
        return (
            valid_source_anchor(anchor, self.sha)
            and anchor["kind"] == "text"
            and anchor["page"] == page
            and anchor["chunk_id"] in self.ids
        )


def _source(
    scope: Mapping[str, Any],
    proof: Mapping[str, Any],
    product_ids: Sequence[int],
    products: Mapping[int, Mapping[str, Any]],
    documents: Mapping[str, Mapping[str, Any]],
    sha: str,
    text: str,
) -> _Source | None:
    kind = proof.get("source_kind", "text")
    ids = _source_ids(scope)
    pid, did = proof.get("product_id"), proof.get("document_id")
    page, original, source_text = (
        proof.get("source_page"),
        proof.get("source_chunk_id"),
        proof.get("source_text"),
    )
    if type(pid) is not int or not isinstance(did, str):
        return None
    model = proof.get("model")
    declared = scope.get("product_ids")
    product = products.get(pid)
    document = documents.get(did)
    if (
        product is None
        or document is None
        or not isinstance(declared, list)
        or declared != [pid]
        or type(declared[0]) is not int
        or len(product_ids) != 1
        or type(product_ids[0]) is not int
        or product_ids[0] != pid
        or scope.get("document_ids") != [did]
        or not certificate_document(document)
        or document.get("blob_sha256") != sha
        or pid not in document.get("product_ids", [])
        or did not in product.get("documents", [])
        or proof.get("source_sha256") != sha
        or not isinstance(model, str)
        or model != product.get("model")
        or type(page) is not int
        or page <= 0
        or not isinstance(original, str)
        or original not in ids
        or not isinstance(source_text, str)
        or proof.get("text_sha256") != hashlib.sha256(text.encode()).hexdigest()
        or not isinstance(kind, str)
        or not source_identity(sha, page, original, source_text, kind)
    ):
        return None
    return _Source(pid, did, model, sha, page, original, source_text, ids)


def valid_certificate_fragment(
    scope: Mapping[str, Any],
    product_ids: Sequence[int],
    products: Mapping[int, Mapping[str, Any]],
    documents: Mapping[str, Mapping[str, Any]],
    *,
    sha: str,
    chunk_id: str,
    text: str,
) -> bool:
    """Check a safe excerpt before replaying its original proof separately."""
    proof = scope.get("certificate_fragment")
    if (
        scope.get("basis") != "certificate_fragment"
        or "certificate_scope" in scope
        or not isinstance(proof, dict)
    ):
        return False
    source = _source(scope, proof, product_ids, products, documents, sha, text)
    if source is None or "source_kind" not in proof:
        return False
    origin = proof.get("origin_scope")
    if (
        not isinstance(origin, dict)
        or origin.get("basis")
        not in ("passage", "section", "section_model", "document_model", "common_terms")
        or not isinstance(origin.get("product_ids"), list)
        or source.pid not in origin["product_ids"]
        or not isinstance(origin.get("document_ids"), list)
        or source.did not in origin["document_ids"]
    ):
        return False
    model, source_text, page, ids = source.model, source.text, source.page, source.ids
    anchor = proof.get("subject_anchor")
    if (
        not valid_source_anchor(anchor, sha)
        or anchor["chunk_id"] not in _source_ids(origin)
        or not model_pattern(model).search(anchor["text"])
        or has_explicit_exclusion(anchor["text"])
    ):
        return False
    if anchor["page"] != page:
        registration = proof.get("registration_anchor")
        if (
            not valid_source_anchor(registration, sha)
            or registration["page"] != page
            or registration["chunk_id"] not in ids
            or not certificate_registration(anchor["text"])
            or certificate_registration(registration["text"])
            != certificate_registration(anchor["text"])
        ):
            return False
    if split_declaration(source_text):
        between = proof.get("between_anchors")
        if (
            anchor["page"] != page
            or anchor.get("lang") != proof.get("source_lang")
            or not isinstance(between, list)
            or len(between) > 1
            or any(
                not valid_source_anchor(item, sha)
                or item["page"] != page
                or item["chunk_id"] not in ids
                or not re.fullmatch(r"[A-Za-z]{1,8}", item["text"].strip())
                for item in between
            )
        ):
            return False
    limitation = proof.get("limitation_anchor")
    limitation_text = ""
    if lcie_declaration(source_text):
        if (
            not valid_source_anchor(limitation, sha)
            or limitation["page"] != page
            or limitation["chunk_id"] not in ids
            or anchor["page"] == page
        ):
            return False
        limitation_text = limitation["text"]
    elif limitation is not None:
        # The compiler supplies a limitation only for an LCIE declaration.
        return False
    return (
        chunk_id
        == certificate_fragment_id(sha, page, model, source.original, source.did, text)
        and certificate_fragment_text(
            source_text,
            model,
            subject_text=anchor["text"],
            limitation_text=limitation_text,
        )
        == text
    )


# The compiler emits one subject shape. Do not silently choose whichever
# happens to be checked first when two incompatible proofs are present.
_TEXT_WITNESSES: tuple[set[str], ...] = (
    set(),
    {"declaration_anchor", "between_anchors"},
    {"statement_anchor", "limitation_anchor", "statement_table"},
    {"unit_statement_anchor", "unit_standard_anchor"},
    {"appendix_anchors"},
    {"red_anchors"},
)
_TABLE_WITNESSES = ({"report_table"}, {"unit_table"})
_WITNESS_KEYS = set[str]().union(*_TEXT_WITNESSES, *_TABLE_WITNESSES)


def _one_subject(proof: Mapping[str, Any]) -> bool:
    keys = _WITNESS_KEYS.intersection(proof)
    if any(proof[key] is None for key in keys):
        return False
    if proof.get("source_kind", "text") == "text":
        return keys in _TEXT_WITNESSES
    return proof.get("source_kind") == "table" and keys in _TABLE_WITNESSES


def _declaration(proof: Mapping[str, Any], source: _Source) -> Claims | None:
    anchor = proof["declaration_anchor"]
    between = proof["between_anchors"]
    section, lang = proof.get("source_section"), proof.get("source_lang")
    if (
        not source.text_anchor(anchor, source.page)
        or not isinstance(section, str)
        or not section
        or anchor.get("section") != section
        or not isinstance(lang, str)
        or not lang
        or anchor.get("lang") != lang
        or not isinstance(between, list)
        or len(between) > 1
        or any(
            not source.text_anchor(item, source.page)
            or item.get("section") != section
            or not isinstance(item.get("source_picture"), str)
            or not item["source_picture"]
            or not re.fullmatch(r"[A-Za-z]{1,8}", item["text"].strip())
            or item["text"].strip().casefold() in {"only", "nur", "not", "no"}
            for item in between
        )
    ):
        return None
    return {"declaration_text": anchor["text"]}


def _attestation(proof: Mapping[str, Any], source: _Source) -> Claims | None:
    statement, table, limit = (
        proof["statement_anchor"],
        proof["statement_table"],
        proof["limitation_anchor"],
    )
    lang = proof.get("source_lang")
    if (
        not isinstance(lang, str)
        or not lang
        or not source.text_anchor(statement, source.page)
        or statement.get("lang") != lang
        or not attestation_table_valid(table, source.sha, source.page)
        or table["chunk_id"] not in source.ids
        or not source.text_anchor(limit, source.page)
        or limit.get("lang") != lang
    ):
        return None
    return {"attestation_text": statement["text"], "limitation_text": limit["text"]}


def _red(anchors: Any, source: _Source) -> Claims | None:
    if (
        source.page != 1
        or not isinstance(anchors, dict)
        or set(anchors) != {"header", "statement", "limitation", "table", "page_marker"}
    ):
        return None
    red = {}
    for role in ("header", "statement", "limitation"):
        anchor = anchors[role]
        if not source.text_anchor(anchor, 1 if role == "header" else 2):
            return None
        red[role] = anchor["text"]
    table = anchors["table"]
    if (
        not red_table_valid(table, source.sha)
        or table["chunk_id"] not in source.ids
        or not certificate_page_marker(
            anchors["page_marker"], source.sha, certificate_registration(red["header"])
        )
    ):
        return None
    return {"red": red}


def _claims(proof: Mapping[str, Any], source: _Source) -> Claims | None:
    """Only pass text to the excerpt selector after verifying its page and source."""
    if "declaration_anchor" in proof:
        return _declaration(proof, source)
    if "statement_anchor" in proof:
        return _attestation(proof, source)
    if "unit_statement_anchor" in proof:
        statement, standard = (
            proof["unit_statement_anchor"],
            proof["unit_standard_anchor"],
        )
        if not source.text_anchor(statement, source.page) or not source.text_anchor(
            standard, source.page
        ):
            return None
        return {
            "unit_standard_text": standard["text"],
            "unit_statement_text": statement["text"],
        }
    if "appendix_anchors" in proof:
        anchors = proof["appendix_anchors"]
        if not isinstance(anchors, dict) or set(anchors) != {
            "identity",
            "standards",
            "claim",
        }:
            return None
        appendix = {}
        for role, anchor in anchors.items():
            if not source.text_anchor(anchor, source.page - 1):
                return None
            appendix[role] = anchor["text"]
        return {"appendix": appendix}
    if "red_anchors" in proof:
        return _red(proof["red_anchors"], source)
    return {}


def valid_certificate_scope(
    scope: Mapping[str, Any],
    product_ids: Sequence[int],
    products: Mapping[int, Mapping[str, Any]],
    documents: Mapping[str, Mapping[str, Any]],
    *,
    sha: str,
    chunk_id: str,
    text: str,
) -> bool:
    """Recheck subject, original chunk, current document purpose and relation."""
    proof = scope.get("certificate_scope")
    if (
        scope.get("basis") != "certificate_subject"
        or "certificate_fragment" in scope
        or not isinstance(proof, dict)
    ):
        return False
    source = _source(scope, proof, product_ids, products, documents, sha, text)
    if (
        source is None
        or not _one_subject(proof)
        or chunk_id
        != certificate_id(
            sha, source.page, source.model, source.original, source.did, text
        )
    ):
        return False
    boundaries = proof.get("author_boundaries")
    if not isinstance(boundaries, list) or any(
        not isinstance(item, dict) or item.get("source_chunk_id") not in source.ids
        for item in boundaries
    ):
        return False
    claims = _claims(proof, source)
    table = proof.get("source_kind") == "table"
    if claims is None or not valid_passage(
        boundaries,
        sha=sha,
        page=source.page,
        original=source.original,
        source_text=source.text,
        model=source.model,
        claims=claims,
        expected_text=None if table else text,
    ):
        return False
    if table:
        unit = "unit_table" in proof
        return valid_table_passage(
            proof["unit_table" if unit else "report_table"],
            unit=unit,
            sha=sha,
            page=source.page,
            model=source.model,
            text=text,
            source_ids=source.ids,
        )
    return True
