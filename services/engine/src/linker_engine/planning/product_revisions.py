"""Match selected devices and plant controllers to one frozen Woo generation."""

from __future__ import annotations

from typing import Any, cast

from .canonical import Object
from .equipment_inputs import EquipmentSelection
from .equipment_plant import EquipmentPlant
from .errors import ProductEvidenceChanged


def _products(basis: Object) -> dict[int, dict[str, Any]]:
    return {
        item["canonical_product_id"]: item
        for item in cast(list[dict[str, Any]], basis["products"])
    }


def check_selection(
    selection: EquipmentSelection, products: dict[int, dict[str, Any]]
) -> None:
    for identity, revision in selection.product_revisions.items():
        row = products.get(int(identity))
        if row is None or row["product_revision"] != revision:
            raise ProductEvidenceChanged("selected Woo equipment data changed")


def selection_products(
    selection: EquipmentSelection, basis: Object
) -> dict[int, dict[str, Any]]:
    products = _products(basis)
    check_selection(selection, products)
    return products


def plant_products(plant: EquipmentPlant, basis: Object) -> dict[int, dict[str, Any]]:
    products = _products(basis)
    for unit in plant.units:
        check_selection(unit.selection, products)
    for group in plant.parallel_groups:
        if group.controller_product_id is not None:
            row = products.get(group.controller_product_id)
            if row is None or row["product_revision"] != group.controller_revision:
                raise ProductEvidenceChanged("selected plant controller data changed")
    return products
