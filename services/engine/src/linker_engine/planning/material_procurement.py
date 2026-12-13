"""Frozen purchase intent shared by the report and its Woo handoff."""

from __future__ import annotations

from decimal import Decimal
from typing import cast

from .canonical import Json, Object
from .errors import InvalidInput
from .wire_numbers import MAX_WIRE_NUMBER


class HandoffIncomplete(InvalidInput):
    code = "handoff_incomplete"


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
    planned = planned_purchase(line)
    if not planned:
        return planned
    requested = line.get("inquiry_quantity", planned)
    if type(requested) is int and 0 < requested <= MAX_WIRE_NUMBER:
        return requested
    return None


def purchase_items(
    material_lines: list[Object], products: dict[int, Object]
) -> list[Json]:
    """Purchasable items per line: quantity minus the exact retained share.

    The complete system list keeps retained originals visible; this purchase
    view subtracts 'retained_quantity' when the report states one, so a mixed
    retain/new line buys only the new units. A declared retention without an
    exact share, or a share exceeding the quantity, stops the handoff instead
    of guessing a purchase count.
    """
    items: list[Json] = []
    for line in material_lines:
        product_id = line.get("product_id")
        quantity = requested_quantity(line)
        if (
            type(product_id) is not int
            or not 0 < product_id <= MAX_WIRE_NUMBER
            or quantity is None
        ):
            raise HandoffIncomplete("selected product quantities remain unresolved")
        if quantity == 0:
            continue
        product = products.get(product_id, {})
        label = (
            " ".join(
                str(product.get(key) or line.get(key) or "")
                for key in ("brand", "model")
            ).strip()
            or str(product.get("sku") or line.get("sku") or "").strip()
        )
        if not label:
            raise HandoffIncomplete("selected product identity is unresolved")
        items.append({"product_id": product_id, "quantity": quantity, "label": label})
    return items


def transfer_contents(
    source: Object, materials: Object | None
) -> tuple[list[Json], bool]:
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
        lines = [
            line
            for line in cast(list[Object], materials["lines"])
            if line["handling"] == "woo_product"
        ]
    elif isinstance(equipment, dict):
        lines = cast(list[Object], equipment["provisional_bill_of_materials"])
    else:
        lines = []
    items = purchase_items(lines, products)
    if not items and not (selected or report_only):
        raise HandoffIncomplete("the report has no selected products")
    return items, not items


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
