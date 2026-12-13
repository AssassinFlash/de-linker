"""Collect checks against the exact equipment facts selected for one proposal."""

from __future__ import annotations

from typing import Any, cast

from .canonical import Json, Object
from .equipment_evidence import EquipmentEvidence
from .equipment_fact_resolution import FactContext, FactUse, resolve_fact
from .equipment_inputs import EquipmentSelection
from .errors import InvalidInput
from .product_revisions import check_selection


class SelectionChecks:
    def __init__(
        self, selection: EquipmentSelection, evidence: EquipmentEvidence
    ) -> None:
        self.selection = selection
        self.evidence = evidence
        products = evidence.products
        check_selection(selection, products)
        selected = {
            selection.inverter_product_id,
            *selection.accessory_product_ids,
            *(
                ()
                if selection.battery_product_id is None
                else (selection.battery_product_id,)
            ),
        }
        if not selected.issubset(products):
            raise InvalidInput(
                "selected equipment is outside the current Woo-ready set"
            )
        self.typed = {key: evidence.compiled(key) for key in selected}
        self.fact_context = FactContext(selection, products)
        self.checks: list[Json] = []

    def add(
        self,
        identifier: str,
        status: str,
        reason: str,
        facts: list[dict[str, Any]] | None = None,
        actual: Json = None,
        required: Json = None,
        derivation: Object | None = None,
        documents: list[dict[str, Any]] | None = None,
        missing_facts: list[str] | None = None,
    ) -> None:
        self.checks.append(
            {
                "id": identifier,
                "status": status,
                "reason": reason,
                "facts": cast(list[Json], facts or []),
                "actual": actual,
                "required": required,
                **({"derivation": derivation} if derivation is not None else {}),
                **(
                    {"documents": cast(list[Json], documents)}
                    if documents is not None
                    else {}
                ),
                **(
                    {"missing_facts": cast(list[Json], missing_facts)}
                    if missing_facts is not None
                    else {}
                ),
            }
        )

    def fact(
        self, product_id: int, key: str, quantity: str | tuple[str, ...] | None = None
    ) -> dict[str, Any] | None:
        fields = cast(dict[str, dict[str, Any]], self.typed[product_id]["facts"])
        found = fields.get(key)
        if found is None or (
            quantity is not None
            and found["quantity"]
            not in ((quantity,) if isinstance(quantity, str) else quantity)
        ):
            return None
        return found

    def number(
        self,
        product_id: int,
        key: str,
        quantity: str | tuple[str, ...],
        use: FactUse = "numeric",
    ) -> tuple[float | None, list[dict[str, Any]]]:
        found = self.fact(product_id, key, quantity)
        resolved = (
            resolve_fact(cast(Object, found), self.fact_context, use).fact
            if found
            else None
        )
        if resolved and resolved["shape"] == "scalar":
            return float(cast(float, resolved["value"])), [
                cast(dict[str, Any], resolved)
            ]
        return None, [found] if found else []

    def limit(
        self,
        identifier: str,
        requested: float | None,
        product_id: int,
        key: str,
        quantity: str | tuple[str, ...],
        use: FactUse = "numeric",
    ) -> None:
        if requested is None:
            self.add(identifier, "unresolved", "project_requirement_missing")
            return
        value, refs = self.number(product_id, key, quantity, use)
        if value is None:
            self.add(
                identifier,
                "unresolved",
                "current_cited_limit_missing_or_conditional",
                refs,
                required=requested,
            )
        else:
            self.add(
                identifier,
                "satisfied" if requested <= value else "violated",
                "published_limit_comparison",
                refs,
                value,
                requested,
            )
