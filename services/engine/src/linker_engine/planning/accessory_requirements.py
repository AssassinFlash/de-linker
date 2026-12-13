"""Apply product pairing and installation obligations to the provisional bill."""

from __future__ import annotations

import re
from dataclasses import dataclass

from ..compatibility import PairResult, Requirement
from .canonical import Json
from .errors import InvalidInput
from .selection_checks import SelectionChecks


@dataclass(frozen=True)
class AccessoryRequirements:
    installation: list[Requirement]
    bill: list[Json]
    pair: PairResult | None
    unresolved: bool
    missing: bool


def assess_accessories(review: SelectionChecks) -> AccessoryRequirements:
    evidence = review.evidence
    selection = review.selection
    products = evidence.products
    inverter = products[selection.inverter_product_id]
    raw = evidence.rows
    stacks = selection.parallel_stacks
    contract = evidence.contract
    installation = [
        requirement
        for kind in (
            "meter",
            *(("backup",) if selection.operating_mode == "backup" else ()),
        )
        for requirement in contract.requirements(
            inverter["model"], kind, inverter_id=selection.inverter_product_id
        )
        if requirement.phase is None
        or selection.grid_phase is None
        or requirement.phase == selection.grid_phase
    ]
    bom: list[Json] = [
        {
            "product_id": selection.inverter_product_id,
            "quantity": 1,
            "basis": "selected_converter",
        }
    ]
    pair_result = (
        contract.pair(
            inverter["model"],
            products[selection.battery_product_id]["model"],
            inverter_id=selection.inverter_product_id,
            battery_id=selection.battery_product_id,
        )
        if selection.battery_product_id is not None
        else None
    )
    pair_accessories = list(pair_result.accessories) if pair_result else []
    requirements = [
        *pair_accessories,
        *(a for r in installation if not r.included for a in r.accessories),
    ]
    resolved: dict[int, tuple[int, str]] = {}
    pair_accessory_unresolved = False
    pair_accessory_missing = False
    for index_acc, accessory in enumerate(requirements):
        from_pair = index_acc < len(pair_accessories)
        matches = [
            p
            for p in raw
            if (
                (
                    accessory.product_id is None
                    and re.search(accessory.model, p["model"])
                )
                or p["canonical_product_id"] == accessory.product_id
            )
        ]
        accessory_multiplier = (
            stacks
            if accessory.per == "stack"
            else 1
            if accessory.per in {"system", "unit"}
            else None
        )
        if len(matches) != 1 or accessory_multiplier is None:
            if from_pair:
                pair_accessory_unresolved = True
            review.add(
                "required_accessory:" + accessory.model,
                "unresolved",
                "accessory_identity_or_quantity_unresolved",
            )
            continue
        pid, quantity = (
            matches[0]["canonical_product_id"],
            accessory.quantity * accessory_multiplier,
        )
        if pid in resolved and resolved[pid] != (quantity, accessory.per):
            if from_pair:
                pair_accessory_unresolved = True
            review.add(
                "required_accessory:" + str(pid),
                "unresolved",
                "accessory_quantity_rules_conflict",
            )
            continue
        resolved[pid] = (quantity, accessory.per)
        if from_pair and pid not in selection.accessory_product_ids:
            pair_accessory_missing = True
        review.add(
            "required_accessory:" + str(pid),
            "satisfied" if pid in selection.accessory_product_ids else "violated",
            "manufacturer_required_component",
            actual=pid,
        )
    for pid, (quantity, per) in resolved.items():
        if quantity > 9007199254740991:
            raise InvalidInput("accessory quantity exceeds interoperable integers")
        bom.append(
            {
                "product_id": pid,
                "quantity": quantity,
                "basis": "manufacturer_required_" + per,
            }
        )
    for pid in selection.accessory_product_ids:
        if pid not in resolved:
            bom.append(
                {
                    "product_id": pid,
                    "quantity": None,
                    "basis": "selected_accessory_quantity_unresolved",
                }
            )
            review.add(
                "accessory_quantity:" + str(pid),
                "unresolved",
                "selected_accessory_quantity_requires_evidence",
            )

    return AccessoryRequirements(
        installation,
        bom,
        pair_result,
        pair_accessory_unresolved,
        pair_accessory_missing,
    )
