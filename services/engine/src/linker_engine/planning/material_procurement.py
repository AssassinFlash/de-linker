"""Frozen purchase intent shared by the report and its Woo handoff."""

from __future__ import annotations

from dataclasses import dataclass
from decimal import Decimal
from typing import cast

from .canonical import Json, Object
from .errors import InvalidInput
from .wire_numbers import MAX_WIRE_NUMBER


class HandoffIncomplete(InvalidInput):
    code = "handoff_incomplete"


def pending_products(lines: list[Object]) -> set[int]:
    """A confirmed subtotal cannot stand in for an unfinished model selection."""
    return {
        pid
        for row in lines
        if row.get("handling") == "customer_equipment_pending"
        and type(pid := row.get("product_id")) is int
    }


def planned_purchase(line: Object) -> int | None:
    """Zero means fully retained. An unknown or inconsistent share stays open."""
    quantity = line.get("quantity")
    retained = line.get("retained_quantity", 0)
    if (
        type(quantity) is int
        and 0 < quantity <= MAX_WIRE_NUMBER
        and type(retained) is int
        and 0 <= retained <= quantity
    ):
        return quantity - retained
    return None


def requested_quantity(line: Object) -> int | None:
    """Use the same positive inquiry count for documents and draft preparation."""
    return _apply_request(line, planned_purchase(line))


def _apply_request(line: Object, planned: int | None) -> int | None:
    if not planned:
        return planned
    requested = line.get("inquiry_quantity", planned)
    if type(requested) is int and 0 < requested <= MAX_WIRE_NUMBER:
        return requested
    return None


@dataclass(frozen=True)
class TransferContents:
    items: list[Json]
    planned_purchases: Object


def _purchase_plan(
    material_lines: list[Object], products: dict[int, Object]
) -> TransferContents:
    """Count confirmed new units before applying one inquiry edit per product."""
    labels: dict[int, str] = {}
    totals: dict[int, int] = {}
    requested: dict[int, int] = {}
    for line in material_lines:
        product_id = line.get("product_id")
        planned = planned_purchase(line)
        if (
            type(product_id) is not int
            or not 0 < product_id <= MAX_WIRE_NUMBER
            or planned is None
        ):
            raise HandoffIncomplete("selected product quantities remain unresolved")
        if planned == 0:
            continue
        product = products.get(product_id, {})
        brand = product.get("brand") or line.get("brand") or ""
        model = product.get("model") or line.get("model") or ""
        label = (
            f"{brand} {model}".strip()
            or str(product.get("sku") or line.get("sku") or "").strip()
        )
        if not label:
            raise HandoffIncomplete("selected product identity is unresolved")
        if labels.setdefault(product_id, label) != label:
            raise HandoffIncomplete("selected product identities disagree")
        total = totals.get(product_id, 0) + planned
        if total > MAX_WIRE_NUMBER:
            raise HandoffIncomplete(
                "selected product quantity exceeds supported precision"
            )
        totals[product_id] = total
        if "inquiry_quantity" in line:
            quantity = _apply_request(line, planned)
            if not quantity or requested.setdefault(product_id, quantity) != quantity:
                raise HandoffIncomplete("selected inquiry quantity is unresolved")
    return TransferContents(
        [
            {
                "product_id": pid,
                "quantity": requested.get(pid, amount),
                "label": labels[pid],
            }
            for pid, amount in totals.items()
        ],
        {str(pid): amount for pid, amount in totals.items()},
    )


def purchase_items(
    material_lines: list[Object], products: dict[int, Object]
) -> list[Json]:
    """The existing Woo item contract carries the approved final count only."""
    return _purchase_plan(material_lines, products).items


def transfer_contents(source: Object, materials: Object | None) -> TransferContents:
    """Select the complete draft or an allowed report-only transfer.

    Only older reports without a frozen materials hash use the assessment bill.
    Publication, ownership and asset validation remain with the handoff.
    """
    equipment = source.get("equipment")
    report_only = (
        isinstance(source.get("retained_inverter"), dict) and equipment is None
    )
    selected = source.get("customer_equipment")
    if not selected and not report_only and not isinstance(equipment, dict):
        raise HandoffIncomplete("the report has no selected products")
    products: dict[int, Object] = {}
    if isinstance(equipment, dict):
        products = {
            cast(int, product["product_id"]): product
            for product in cast(list[Object], equipment["selected_products"])
        }
    if materials is not None:
        recorded = cast(list[Object], materials["lines"])
        lines = [line for line in recorded if line["handling"] == "woo_product"]
        pending = pending_products(recorded) if len(lines) != len(recorded) else set()
        if pending and any(line.get("product_id") in pending for line in lines):
            raise HandoffIncomplete("selected product quantities remain unresolved")
    elif isinstance(equipment, dict):
        lines = cast(list[Object], equipment["provisional_bill_of_materials"])
    else:
        lines = []
    transfer = _purchase_plan(lines, products)
    if not transfer.items and not (selected or report_only):
        raise HandoffIncomplete("the report has no selected products")
    return transfer


def listed_materials(lines: list[Object]) -> list[Object]:
    """Allocate frozen package contents to the same supply lists as their parents."""
    retained = {
        cast(int, line["product_id"]): line
        for line in lines
        if line["handling"] == "woo_product"
        and "retained_quantity" in line
        and isinstance(line.get("product_id"), int)
    }
    result = []
    for line in lines:
        parent_id = line.get("parent_product_id")
        parent = retained.get(parent_id) if isinstance(parent_id, int) else None
        if line["handling"] != "manufacturer_included" or parent is None:
            result.append(line)
            continue
        planned = planned_purchase(parent)
        existing = parent["retained_quantity"]
        if planned is None:
            result.append({**line, "package_supply": "unresolved"})
        elif existing == 0:
            result.append(line)
        elif planned == 0:
            result.append({**line, "package_supply": "retained"})
        else:
            origin = line.get("source")
            per_unit = (
                origin.get("per_sales_unit") if isinstance(origin, dict) else None
            )
            if per_unit is None:
                per_unit = line.get("declared_quantity")
            if not isinstance(per_unit, (int, float)) or line.get("quantity") is None:
                result.append({**line, "package_supply": "unresolved"})
                continue
            factor = Decimal(str(per_unit))
            for use, parents in (("retained", cast(int, existing)), ("new", planned)):
                amount = factor * parents
                result.append(
                    {
                        **line,
                        "package_supply": use,
                        "quantity": float(amount)
                        if line.get("unit") == "m"
                        else int(amount),
                    }
                )
    return result
