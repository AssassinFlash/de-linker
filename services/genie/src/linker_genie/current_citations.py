"""Reuse a proof only for exactly the same publication and open database."""

from __future__ import annotations

import json
from collections.abc import Callable
from copy import deepcopy
from typing import TYPE_CHECKING

from linker_genie.citation_permit import Permit

if TYPE_CHECKING:
    from linker_genie.publication import Snapshot


def _detached(permit: Permit) -> Permit:
    """Search hits and callers own every mutable field they receive."""
    current = permit.copy()
    current["product_ids"] = permit["product_ids"].copy()
    if "product_models" in permit:
        current["product_models"] = permit["product_models"].copy()
    if "qualifications" in permit:
        current["qualifications"] = [item.copy() for item in permit["qualifications"]]
    if "supporting_documents" in permit:
        current["supporting_documents"] = [
            item.copy() for item in permit["supporting_documents"]
        ]
    return current


class CurrentCitations:
    """One complete Woo input per index, with at most two language projections.

    The caller reselects the product rows and checks the SQLite generation
    under the same read lock. Every row's full source group is independent
    of which of its products led the request to that row.
    """

    def __init__(self) -> None:
        self._inputs: tuple[str, str] | None = None
        self._snapshot: Snapshot | None = None
        self._checked: dict[str, dict[int, tuple[Permit, ...]]] = {}
        self.model_proofs: dict[str, bool] = {}
        self.table_headers: dict[str, str | None] = {}

    @staticmethod
    def _values(snapshot: Snapshot) -> tuple[str, str]:
        # Revisions alone do not capture changed model labels, document
        # roles, owners, aliases or localized titles. Keep a value detached
        # from all mutable dicts and lists on the incoming snapshot.
        products = json.dumps(list(snapshot.products.items()), ensure_ascii=False)
        publication = json.dumps(
            (
                snapshot.source_revision,
                snapshot.compatibility_revision,
                snapshot.model_identity_revision,
                snapshot.revision_check,
                list(snapshot.documents.items()),
            ),
            ensure_ascii=False,
        )
        return products, publication

    def capture(self, snapshot: Snapshot) -> Snapshot:
        """Read and key the same private copy even if the caller edits a nested field."""
        if self._snapshot is not None and self._inputs == self._values(snapshot):
            return self._snapshot
        current = deepcopy(snapshot)
        values = self._values(current)
        if self._inputs is None or self._inputs[0] != values[0]:
            self.model_proofs.clear()
            self.table_headers.clear()
        self._checked.clear()
        self._inputs = values
        self._snapshot = current
        return current

    def select(
        self,
        lang: str,
        rows: set[int],
        wanted: set[int],
        check: Callable[[set[int]], dict[int, tuple[Permit, ...]]],
    ) -> dict[int, Permit]:
        checked = self._checked.setdefault("de" if lang == "de" else "en", {})
        missing = rows.difference(checked)
        if missing:
            result = check(missing)
            checked.update((row, result.get(row, ())) for row in missing)
        # A shared page can cite a different product on consecutive turns.
        # Pick the first matching current association without modifying the cache.
        selected: dict[int, Permit] = {}
        for row in sorted(rows):
            for permit in checked[row]:
                if permit["evidence_product_id"] in wanted:
                    selected[row] = _detached(permit)
                    break
        return selected
