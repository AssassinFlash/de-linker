"""One frozen projection of established equipment, roof and included materials.

Woo remains the maintained authority. This projection introduces no manufacturer
facts or inferred installation quantities, and does not turn reference modules into
products that can be added to the solution draft.
"""

from __future__ import annotations

import csv
import io
from typing import Any, cast

from .canonical import Json, Object, encode
from .equipment_bill import product_bill
from .material_display import (
    conductor_specification,
    material_list,
    material_name,
    material_quantity,
    material_reference,
    material_scope,
    material_unit,
    mounting_quantity_explanation,
    panel_description,
)
from .material_equipment import equipment_lines
from .material_installation import installation_lines
from .material_procurement import (
    listed_materials,
    pending_products,
    planned_purchase,
    requested_quantity,
)
from .report_copy import text

# Public material interface used by existing reports and historical reissue tools.
__all__ = [
    "conductor_specification",
    "listed_materials",
    "material_list",
    "material_name",
    "material_quantity",
    "material_reference",
    "material_scope",
    "material_unit",
    "materials_csv",
    "mounting_quantity_explanation",
    "panel_description",
    "project_materials",
]


def project_materials(source: Object) -> Object:
    lines: list[Json] = list(
        product_bill(cast(list[Object], source.get("customer_equipment", [])))
    )
    equipment = source.get("equipment")
    if isinstance(equipment, dict):
        lines.extend(equipment_lines(equipment, source))
    pv = source.get("pv_components")
    if isinstance(pv, dict) and pv.get("status") == "available":
        for part in cast(list[Object], pv["components"]):
            citation = cast(Object, part["source"])
            lines.append(
                {
                    "id": f"pv:{part['module_spec_id']}",
                    "handling": "pv_reference",
                    "product_id": None,
                    "model": part["model"],
                    **{
                        key: part[key]
                        for key in ("stc_power_w", "length_m", "width_m")
                        if key in part
                    },
                    "quantity": part["quantity"],
                    "unit": "piece",
                    "basis": "saved_layout",
                    "source": citation,
                    "array_ids": part["array_ids"],
                    "layout_revision": pv["layout_revision"],
                    "scope": pv["scope"],
                }
            )
    declared_panels = source.get("declared_pv_panels")
    if isinstance(declared_panels, dict):
        lines.append(
            {
                "id": "pv:declared",
                "handling": "pv_declared",
                "product_id": None,
                "quantity": declared_panels["count"],
                "stc_power_w": declared_panels["stc_power_w"],
                "unit": "piece",
                "basis": "project_declared_panel_parameters",
                "source": {"kind": "user_declared"},
            }
        )
    installation = source.get("installation")
    if isinstance(installation, dict):
        lines.extend(installation_lines(installation))
    existing = source.get("existing_system")
    if isinstance(existing, dict):
        from .existing_system import retained_inverter_declared

        if not (
            existing["keep_inverter"]
            and equipment
            and retained_inverter_declared(source, selection=True)
        ):
            lines.append(
                {
                    "id": "existing-system",
                    "handling": "existing_system_declared",
                    "model": existing["name"],
                    "quantity": None,
                    "unit": "piece",
                    "basis": "customer_declared_existing_system",
                    "source": existing,
                }
            )
    retained = source.get("retained_inverter")
    if isinstance(retained, dict):
        declared_units = cast(list[Object], retained.get("units", []))
        demand_scopes = declared_units or [retained]
        for index, scope in enumerate(demand_scopes):
            requirements = cast(Object, scope["requirements"])
            if (
                any(
                    isinstance(value, (int, float)) and value > 0
                    for value in (
                        requirements.get("required_usable_kwh"),
                        requirements.get("required_discharge_ac_kw"),
                    )
                )
                or requirements.get("operating_mode") == "backup"
            ):
                lines.append(
                    {
                        "id": f"pending-battery:{index}",
                        "handling": "pending_battery_selection",
                        "quantity": None,
                        "unit": "piece",
                        "basis": "customer_declared_storage_demand",
                        "source": requirements,
                        **({"unit_name": scope["name"]} if "name" in scope else {}),
                    }
                )
    brief = source.get("brief")
    direction = brief.get("system_scope") if isinstance(brief, dict) else None
    requested = source.get("inquiry_quantities")
    if isinstance(requested, dict):
        pending = pending_products(cast(list[Object], lines))
        for raw_line in lines:
            material = cast(Object, raw_line)
            if (
                material["handling"] != "woo_product"
                or material["product_id"] in pending
            ):
                continue
            entry = requested.get(str(material["product_id"]))
            planned = planned_purchase(material)
            if (
                isinstance(entry, dict)
                and planned is not None
                and planned > 0
                and entry.get("planned_purchase") == planned
            ):
                material["inquiry_quantity"] = entry["requested"]
    return {
        "schema_version": 3,
        **({"system_scope": direction} if direction else {}),
        "kind": "project_materials_v3",
        "project_id": source["project_id"],
        "revision": source["revision"],
        "input_sha256": source["input_sha256"],
        "lines": lines,
        "installation_status": "not_assessed",
        "equipment_status": equipment.get("equipment_status")
        if isinstance(equipment, dict)
        else None,
    }


def _cell(value: Any) -> str:
    shown = "" if value is None else str(value)
    # Product/project labels and conditions are untrusted spreadsheet cells.
    # Quoting alone does not prevent formulas when the file is opened in Excel.
    if shown[:1] in ("\t", "\r", "\n") or shown.lstrip().startswith(
        ("=", "+", "-", "@")
    ):
        return "'" + shown
    return shown


def materials_csv(materials: Object, sha256: str, locale: str) -> bytes:
    output = io.StringIO(newline="")
    writer = csv.writer(output)
    direction = materials.get("system_scope")
    if not materials["lines"] and direction:
        writer.writerow(
            text(key, locale) for key in ("project_id", "revision", "planned_system")
        )
        writer.writerow(
            [
                _cell(materials["project_id"]),
                materials["revision"],
                text(f"scope_{direction}", locale),
            ]
        )
        return output.getvalue().encode("utf-8-sig")
    has_requested = any(
        "inquiry_quantity" in row for row in cast(list[Object], materials["lines"])
    )
    writer.writerow(
        [
            text(key, locale)
            for key in (
                "project_id",
                "revision",
                "quantity",
                "product",
                "reference",
                "material_handling",
                "material_source",
                "material_snapshot",
                "material_assessment",
                "material_unit",
                "material_list",
                *(("inquiry_quantity",) if has_requested else ()),
            )
        ]
    )
    lines = listed_materials(cast(list[Object], materials["lines"]))
    pending = pending_products(lines) if has_requested else set()
    order = [
        text(key, locale)
        for key in (
            "equipment_list",
            "site_material_list",
            "pv_components_title",
            "material_pv_declared",
        )
    ]
    for line in sorted(lines, key=lambda row: order.index(material_list(row, locale))):
        origin = line.get("source")
        comparison = (
            origin.get("manufacturer_comparison") if isinstance(origin, dict) else None
        )
        assessment = text("material_installation_open", locale)
        protection_checks = (
            origin.get("protection_assessments") if isinstance(origin, dict) else None
        )
        if isinstance(protection_checks, list) and protection_checks:
            from .installation_protection_report import protection_section

            section = protection_section({"assessments": protection_checks}, locale)
            assessment += " · " + " · ".join(
                f"{row.label}: {row.value}" for row in section.rows
            )
        if isinstance(comparison, dict):
            labels = {
                "within_recommendation": (
                    "Within the recommended cross-section range",
                    "Innerhalb des empfohlenen Querschnittsbereichs",
                ),
                "outside_recommendation": (
                    "Outside the recommended cross-section range",
                    "Außerhalb des empfohlenen Querschnittsbereichs",
                ),
            }
            label = labels.get(
                str(comparison.get("status")),
                ("Comparison unavailable", "Vergleich nicht verfügbar"),
            )
            assessment = label[1 if locale == "de" else 0] + " · " + assessment
        provenance = encode(
            {
                key: line[key]
                for key in (
                    "basis",
                    "source",
                    "array_ids",
                    "layout_revision",
                    "scope",
                    "conditions",
                )
                if key in line
            }
        ).decode("utf-8")
        requested = (
            requested_quantity(line)
            if has_requested
            and line["handling"] == "woo_product"
            and line.get("product_id") not in pending
            else None
        )
        writer.writerow(
            _cell(value)
            for value in (
                materials["project_id"],
                materials["revision"],
                line["quantity"],
                material_name(line, locale),
                material_reference(line),
                material_scope(line, locale)
                if line["quantity"] is not None
                else f"{material_scope(line, locale)} · {material_quantity(line, locale)}",
                provenance,
                sha256,
                assessment,
                material_unit(line, locale),
                material_list(line, locale),
                *((requested or None,) if has_requested else ()),
            )
        )
    # BOM ensures Excel also recognizes German names as UTF-8.
    return output.getvalue().encode("utf-8-sig")
