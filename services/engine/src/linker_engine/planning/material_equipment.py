"""Project selected sales units and the documented contents of each package."""

from __future__ import annotations

import math
from decimal import Decimal
from typing import Any, cast

from .canonical import Json, Object


def _equipment_shares(
    equipment: Object, source: Object, use_kind: str
) -> dict[int, int | None]:
    """Read retained/replacement counts from the unmerged per-system bills.

    Same-model units can have different uses. A missing exact bill quantity
    stays unresolved rather than being inferred from the merged plant total.
    """
    owners: list[tuple[Object, list[Object]]] = []
    systems = equipment.get("systems")
    if isinstance(systems, list):
        for system in cast(list[Object], systems):
            raw_selection = system.get("selection")
            assessment = system.get("assessment")
            raw_bill = (
                assessment.get("provisional_bill_of_materials")
                if isinstance(assessment, dict)
                else None
            )
            if isinstance(raw_selection, dict) and isinstance(raw_bill, list):
                owners.append((raw_selection, cast(list[Object], raw_bill)))
    elif isinstance(source.get("equipment_selection"), dict):
        owners.append(
            (
                cast(Object, source["equipment_selection"]),
                cast(list[Object], equipment.get("provisional_bill_of_materials")),
            )
        )
    shares: dict[int, int | None] = {}
    for selection, bill in owners:
        use = selection.get("equipment_use")
        if not isinstance(use, dict):
            continue
        retained_ids: set[int] = set()
        for part in ("inverter", "battery"):
            if use.get(part) != use_kind:
                continue
            product_id = selection.get(f"{part}_product_id")
            if type(product_id) is int:
                retained_ids.add(product_id)
        for product_id in retained_ids:
            exact: list[int] = []
            for line in bill:
                if line.get("product_id") != product_id:
                    continue
                quantity = line.get("quantity")
                if type(quantity) is int:
                    exact.append(quantity)
            if product_id not in shares:
                shares[product_id] = sum(exact) if exact else None
                continue
            current = shares[product_id]
            if current is not None and exact:
                shares[product_id] = current + sum(exact)
            else:
                shares[product_id] = None
    plant = source.get("equipment_plant")
    if isinstance(plant, dict):
        for group in cast(list[Object], plant["parallel_groups"]):
            product_id = group.get("controller_product_id")
            if group.get("controller_use") == use_kind and type(product_id) is int:
                # plant_assessment emits one selected controller per AC group.
                current = shares.get(product_id, 0)
                shares[product_id] = current + 1 if current is not None else None
    return shares


def equipment_lines(equipment: Object, source: Object) -> list[Json]:
    lines: list[Json] = []
    covered_inclusions: set[tuple[str, str]] = set()
    products = {
        p["product_id"]: p for p in cast(list[Object], equipment["selected_products"])
    }
    retained_shares = _equipment_shares(equipment, source, "retain")
    replacement_shares = _equipment_shares(equipment, source, "replace")
    for index, line in enumerate(
        cast(list[Object], equipment["provisional_bill_of_materials"])
    ):
        product_id = cast(int, line["product_id"])
        product = products.get(product_id, {})
        identity = {
            field: line.get(field, product.get(field))
            for field in ("brand", "model", "sku")
        }
        facts = product.get("facts", {})
        sales = facts.get("sales_unit_kind") if isinstance(facts, dict) else None
        # Retained devices stay in the complete system list with their
        # exact on-site share; procurement reads quantity minus the share.
        retained_quantity = (
            {"retained_quantity": retained_shares[product_id]}
            if product_id in retained_shares
            else {}
        )
        lines.append(
            {
                "id": f"product:{index}:{product_id}",
                "handling": "woo_product",
                "product_id": product_id,
                **identity,
                **retained_quantity,
                **(
                    {"replacement_quantity": replacement_shares[product_id]}
                    if product_id in replacement_shares
                    else {}
                ),
                "quantity": line.get("quantity"),
                "unit": "piece",
                "basis": line["basis"],
                "source": {
                    "woo_basis": cast(Object, source.get("woo_bases", {})).get(
                        "equipment"
                    ),
                    "product_revision": product.get("product_revision"),
                    "quantity_citation": sales.get("source")
                    if isinstance(sales, dict)
                    else None,
                    "selection": source.get(
                        "equipment_plant", source.get("equipment_selection")
                    ),
                },
            }
        )
        package = product.get("package_contents")
        if isinstance(package, dict) and package.get("status") == "documented":
            parent_quantity = line.get("quantity")
            for item in cast(list[Object], package["items"]):
                known = type(parent_quantity) is int and parent_quantity > 0
                quantity = None
                if known:
                    total = Decimal(str(item["quantity"])) * cast(int, parent_quantity)
                    quantity = float(total) if item["unit"] == "m" else int(total)
                # Same exact-number browser transport bound as the source
                # contracts; a large product cannot publish an unsafe total.
                if quantity is not None and (
                    not math.isfinite(quantity) or quantity > 2**53 - 1
                ):
                    quantity = None
                # Package contents describe the complete system, so a
                # retained device's documented inclusions stay listed.
                lines.append(
                    {
                        "id": f"package:{line['product_id']}:{item['id']}",
                        "handling": "manufacturer_included",
                        "parent_product_id": line["product_id"],
                        "parent_label": " ".join(
                            str(identity[key])
                            for key in ("brand", "model")
                            if identity[key]
                        ),
                        "label": item["label"],
                        "quantity": quantity,
                        "unit": item["unit"],
                        "basis": "cited_contents_per_woo_sales_unit",
                        "source": {
                            "woo_basis": cast(Object, source.get("woo_bases", {})).get(
                                "equipment"
                            ),
                            "document": item["source"],
                            "per_sales_unit": item["quantity"],
                            "parent_quantity": parent_quantity,
                        },
                    }
                )
                if line.get("basis") in {
                    "selected_converter",
                    "selected_parallel_controller",
                }:
                    central = line.get("basis") == "selected_parallel_controller"
                    owners = line.get("group_ids" if central else "unit_ids")
                    scopes = (
                        [
                            ("group:" if central else "unit:") + str(uid)
                            for uid in owners
                        ]
                        if isinstance(owners, list)
                        else ["legacy"]
                    )
                    covered_inclusions.update(
                        (scope, cast(str, item["role"])) for scope in scopes
                    )
        installation = product.get("installation_facts")
        if (
            isinstance(installation, dict)
            and installation.get("status") == "documented"
        ):
            for item_index, item in enumerate(
                cast(list[Object], installation["items"])
            ):
                product_id = cast(int, line["product_id"])
                # Installation facts describe the complete system and stay
                # listed for a retained device, exactly as for a new one.
                lines.append(
                    _installation_fact_line(
                        product_id,
                        item_index,
                        item,
                        identity,
                        line.get("quantity"),
                        product.get("product_revision"),
                        cast(Object, source.get("woo_bases", {})).get("equipment"),
                    )
                )
    for index, requirement in enumerate(
        cast(list[Object], equipment.get("installation_requirements", []))
    ):
        inclusion_scope = (
            "unit:" + str(requirement["unit_id"])
            if "unit_id" in requirement
            else "group:" + str(requirement["group_id"])
            if "group_id" in requirement
            else "legacy"
        )
        if (
            requirement.get("included") is True
            and (inclusion_scope, requirement["kind"]) not in covered_inclusions
        ):
            lines.append(
                {
                    "id": f"included:{index}:{requirement['kind']}",
                    "handling": "manufacturer_included",
                    "kind": requirement["kind"],
                    # An inclusion statement is not a documented count.
                    "quantity": None,
                    "unit": "piece",
                    "basis": "manufacturer_included",
                    "conditions": requirement.get("conditions", []),
                    "source": {"documents": requirement.get("documents", [])},
                    **(
                        {"unit_name": requirement["unit_name"]}
                        if "unit_name" in requirement
                        else {}
                    ),
                }
            )
    # Keep declared retained/replacement devices visible when their module
    # count was not established by the assessment.
    billed = {
        line["product_id"]
        for line in cast(list[Object], equipment["provisional_bill_of_materials"])
    }
    for product_id in sorted((set(retained_shares) | set(replacement_shares)) - billed):
        product = products.get(product_id, {})
        use = "retained" if product_id in retained_shares else "replacement"
        lines.append(
            {
                "id": f"product:{use}:{product_id}",
                "handling": "woo_product",
                "product_id": product_id,
                **{field: product.get(field) for field in ("brand", "model", "sku")},
                **(
                    {"retained_quantity": None} if product_id in retained_shares else {}
                ),
                **(
                    {"replacement_quantity": None}
                    if product_id in replacement_shares
                    else {}
                ),
                "quantity": None,
                "unit": "piece",
                "basis": f"{use}_original_without_bill",
                "source": {
                    "woo_basis": cast(Object, source.get("woo_bases", {})).get(
                        "equipment"
                    ),
                    "product_revision": product.get("product_revision"),
                    "selection": source.get(
                        "equipment_plant", source.get("equipment_selection")
                    ),
                },
            }
        )
    return lines


def _installation_fact_line(
    product_id: int,
    item_index: int,
    item: Object,
    identity: Object,
    parent_quantity: Any,
    product_revision: Any,
    woo_basis: Any,
) -> Json:
    quantity = None
    conditions = item.get("conditions")
    is_conditional = isinstance(conditions, list) and bool(conditions)
    handling = (
        "site_engineering_required"
        if item["handling"] == "manufacturer_included" and is_conditional
        else item["handling"]
    )
    known = type(parent_quantity) is int and parent_quantity > 0
    declared = item.get("quantity")
    declared_quantity = (
        declared
        if (isinstance(declared, int) and not isinstance(declared, bool))
        or (isinstance(declared, float) and math.isfinite(declared))
        else None
    )
    if (
        item["handling"] == "manufacturer_included"
        and not is_conditional
        and known
        and isinstance(declared, (int, float))
        and not isinstance(declared, bool)
        and (isinstance(declared, int) or math.isfinite(declared))
    ):
        total = Decimal(str(declared)) * cast(int, parent_quantity)
        if total <= Decimal(2**53 - 1):
            candidate = float(total) if item["unit"] == "m" else int(total)
            if math.isfinite(float(candidate)) and candidate <= 2**53 - 1:
                quantity = candidate
    source = cast(Object, item["source"])
    return {
        "id": f"installation:{product_id}:{item_index}:{item['id']}",
        "handling": handling,
        "parent_product_id": product_id,
        "parent_label": " ".join(
            str(identity[key]) for key in ("brand", "model") if identity[key]
        ),
        "label": item["label"],
        "quantity": quantity,
        "declared_quantity": declared_quantity,
        "unit": item["unit"],
        "basis": f"installation_fact:{item['basis']}",
        "specification": item.get("specification"),
        "conditions": item.get("conditions", []),
        "source": {
            "woo_basis": woo_basis,
            "product_revision": product_revision,
            "authority": "woocommerce_product_meta",
            "origin": "_linker_installation_facts",
            "document_id": source["document_id"],
            "document_revision": source["document_revision"],
            "blob_sha256": source["blob_sha256"],
            "page": source["page"],
            "quote": source["quote"],
            "source": "linked_woo_document",
            "document": source,
        },
    }
