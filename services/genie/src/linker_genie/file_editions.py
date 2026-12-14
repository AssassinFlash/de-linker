"""Prefer the buyer's edition among the already authorised file passages."""

from __future__ import annotations

import re
from collections.abc import Iterator, Sequence
from typing import TYPE_CHECKING, Any

if TYPE_CHECKING:
    from linker_genie.citation_permit import Permit
    from linker_genie.publication import Snapshot

_USER_MANUAL = re.compile(
    r"\b(?:user[\s_-]+manual|benutzerhandbuch|betriebshandbuch)\b", re.I
)


def _local_edition(doc: dict[str, Any], lang: str) -> bool:
    if str(doc.get("lang", "")).lower()[:2] != lang:
        return False
    if doc["type"] == "datasheet":
        return True
    # Some products also list quick guides or configuration instructions
    # as manuals. A translated supplement must not suppress a bilingual book.
    return doc.get("role") == "user_manual" or bool(
        _USER_MANUAL.search(str(doc.get("title", "")))
    )


def file_scopes(
    publication: Snapshot,
    permits: dict[int, Permit],
    kinds: Sequence[str],
    lang: str,
) -> Iterator[tuple[str, dict[int, Permit], dict[int, Permit]]]:
    """Yield each requested type's preferred and complete permitted row sets."""
    groups: dict[str, dict[int, Permit]] = {kind: {} for kind in kinds}
    local: dict[str, bool] = {}
    for row, permit in permits.items():
        key = permit["document_id"]
        doc = publication.documents.get(key)
        if doc and doc.get("type") in groups:
            groups[doc["type"]][row] = permit
            if key not in local:
                local[key] = _local_edition(doc, lang)
    for kind, rows in groups.items():
        if rows:
            preferred = {row: p for row, p in rows.items() if local[p["document_id"]]}
            yield kind, preferred or rows, rows
