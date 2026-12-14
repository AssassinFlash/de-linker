"""Verify original certificate chunks and the geometry of PDF markers and model wraps."""

from __future__ import annotations

import hashlib
import math
import re
from collections.abc import Mapping
from typing import Any, TypeGuard

from linker_genie.table_spans import native_chunk_id_matches, valid_box

# These labels are document roles, not manufacturer's model families.
_CERTIFICATE = frozenset({"certificate", "zertifikat"})
MODEL = re.compile(r"[A-Za-z0-9][A-Za-z0-9./-]{1,100}(?: [A-Za-z0-9./-]{1,40})?\Z")

_REJECT = re.compile(
    r"\b(?:not\s+(?:applicable|valid|covered|certified|listed|included)|"
    r"does\s+not\s+(?:apply\s+to|cover|include)|exclud(?:e|ed|es|ing)(?:\s+models?)?|"
    r"except\s+for|nicht\s+(?:gültig|anwendbar|zertifiziert|enthalten|abgedeckt|aufgeführt)|(?:gilt|gelten)\s+nicht\s+für|"
    r"ausgeschlossen\w*|ausgenommen\w*)\b",
    re.IGNORECASE,
)

REGISTRATION = re.compile(
    r"\bRegistration\s+No\.\s*:\s*"
    r"(?:(?:Product|Identification|Report\s+No\.|Tested\s+according\s+to)\s*:\s*)*"
    r"(?P<number>A[KN]\s+\d{8}\s+\d{4})\b",
    re.IGNORECASE,
)

_RED_NUMBER = re.compile(r"\bN°\s*:\s*(RED_\d{1,8})\b", re.IGNORECASE)


def has_explicit_exclusion(text: str) -> bool:
    """An exclusion is a denying boundary, never a positive model scope."""
    return _REJECT.search(text) is not None


def certificate_document(document: Mapping[str, Any]) -> bool:
    """Use the established explicit-role-first document purpose."""
    purpose = (
        str(document.get("role", "")).strip() or str(document.get("type", "")).strip()
    )
    return purpose.casefold() in _CERTIFICATE


def certificate_registration(source_text: str) -> str:
    match = REGISTRATION.search(source_text)
    if match:
        return re.sub(r"\s+", " ", match["number"]).casefold()
    red = _RED_NUMBER.search(source_text)
    return red.group(1).casefold() if red else ""


def source_identity(
    sha: str, page: int, chunk_id: str, text: str, kind: str = "text"
) -> bool:
    """Preserve the certificate's ASCII collision suffix without compiling a regex per chunk."""
    return (
        kind in ("text", "table")
        and chunk_id.isascii()
        and native_chunk_id_matches(sha, page, kind, text, chunk_id)
    )


def valid_source_anchor(anchor: Any, sha: str) -> TypeGuard[dict[str, Any]]:
    if not isinstance(anchor, dict):
        return False
    page, original, text, kind = (
        anchor.get("page"),
        anchor.get("chunk_id"),
        anchor.get("text"),
        anchor.get("kind"),
    )
    return (
        type(page) is int
        and page > 0
        and isinstance(original, str)
        and isinstance(text, str)
        and isinstance(kind, str)
        and source_identity(sha, page, original, text, kind)
    )


def _physical_fragment(fragment: Any, size: Any) -> bool:
    if (
        not isinstance(fragment, dict)
        or not isinstance(size, (list, tuple))
        or len(size) != 2
    ):
        return False
    start, end, text, box = (
        fragment.get(k) for k in ("char_start", "char_end", "text", "bbox")
    )
    return bool(
        type(start) is int
        and type(end) is int
        and isinstance(text, str)
        and start >= 0
        and end - start == len(text)
        and text
        and isinstance(box, (list, tuple))
        and valid_box(box)
        and all(type(n) in (int, float) and math.isfinite(n) for n in size)
        and 0 <= box[0]
        and box[2] <= size[0]
        and 0 <= box[1]
        and box[3] <= size[1]
    )


def certificate_page_marker(evidence: Any, sha: str, number: str) -> bool:
    if not isinstance(evidence, dict):
        return False
    marker = evidence.get("marker")
    return bool(
        evidence.get("kind") == "certificate_page_marker"
        and evidence.get("source_sha256") == sha
        and type(evidence.get("source_page")) is int
        and evidence["source_page"] == 2
        and type(evidence.get("page_count")) is int
        and evidence["page_count"] == 2
        and isinstance(marker, dict)
        and _physical_fragment(marker, evidence.get("page_size"))
        and certificate_registration(marker["text"]) == number
    )


def certificate_model_wrap(
    evidence: Any, sha: str, model: str, cell: Mapping[str, Any]
) -> bool:
    if not isinstance(evidence, dict):
        return False
    parts, size, gap = (
        evidence.get(k) for k in ("fragments", "page_size", "line_break")
    )
    cell_box = cell.get("bbox")
    if (
        evidence.get("kind") != "certificate_model_wrap"
        or evidence.get("source_sha256") != sha
        or type(evidence.get("source_page")) is not int
        or evidence["source_page"] != 1
        or evidence.get("model") != model
        or gap not in ("\n", "\r\n")
        or not isinstance(parts, list)
        or len(parts) != 2
        or not all(_physical_fragment(part, size) for part in parts)
        or cell.get("bbox_origin") != "TOPLEFT"
        or not isinstance(cell_box, (list, tuple))
        or not valid_box(cell_box)
    ):
        return False
    a, b = parts
    if (
        not a["text"].endswith("-")
        or a["text"] + b["text"] != model
        or cell.get("text") != a["text"] + " " + b["text"]
        or a["char_end"] + len(gap) != b["char_start"]
    ):
        return False
    first, second = a["bbox"], b["bbox"]
    return bool(
        all(
            cell_box[0] <= part[0] < part[2] <= cell_box[2]
            and cell_box[1] <= part[1] < part[3] <= cell_box[3]
            for part in (first, second)
        )
        and max(first[0], second[0]) < min(first[2], second[2])
        and 0 <= second[1] - first[3] <= min(first[3] - first[1], second[3] - second[1])
    )


def _passage_id(
    kind: str,
    sha: str,
    page: int,
    model: str,
    original: str,
    document_id: str,
    text: str,
) -> str:
    digest = hashlib.sha256(
        f"{model}\0{original}\0{document_id}\0{text}".encode()
    ).hexdigest()[:16]
    return f"{sha[:12]}-p{page}-{kind}-{digest}"


def certificate_id(
    sha: str, page: int, model: str, original: str, document_id: str, text: str
) -> str:
    return _passage_id("certificate", sha, page, model, original, document_id, text)


def certificate_fragment_id(
    sha: str, page: int, model: str, original: str, document_id: str, text: str
) -> str:
    return _passage_id(
        "certificate-fragment", sha, page, model, original, document_id, text
    )
