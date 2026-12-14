"""Render one frozen material in the report, CSV and localized assistant view."""

from __future__ import annotations

import math
import re
from decimal import Decimal
from typing import cast

from .canonical import Object
from .material_procurement import planned_purchase, requested_quantity
from .report_copy import text
from .report_numbers import number


def panel_description(panel: Object, locale: str) -> str:
    """Describe project parameters independently of the supply list."""
    power = panel.get("stc_power_w")
    length, width = panel.get("length_m"), panel.get("width_m")
    dimensions = ""
    if isinstance(length, (int, float)) and isinstance(width, (int, float)):
        dimensions = (
            f" · {number(length * 1000, locale)} × {number(width * 1000, locale)} mm"
        )
    if not isinstance(power, (int, float)):
        # Earlier materials stored these parameters in panel_label's display string.
        historical = re.fullmatch(
            r"(?:PV )?([0-9]+(?:\.[0-9]+)?) Wp(?: · ([0-9]+(?:\.[0-9]+)?) × ([0-9]+(?:\.[0-9]+)?) mm)?",
            str(panel.get("model") or ""),
        )
        if not historical:
            return text("panel_reference_only", locale)
        power = float(historical[1])
        if historical[2] and historical[3]:
            dimensions = f" · {number(float(historical[2]), locale)} × {number(float(historical[3]), locale)} mm"
    return (
        text("panel_reference_power", locale).format(power=number(power, locale))
        + dimensions
    )


def material_name(line: Object, locale: str) -> str:
    if line["handling"] in {"pv_declared", "pv_reference"}:
        return panel_description(line, locale)
    if line["handling"] == "existing_system_declared":
        return str(line.get("model") or text("existing_system", locale))
    if line["handling"] == "pending_battery_selection":
        name = text("pending_battery", locale)
    elif line["handling"] in {
        "manufacturer_included",
        "customer_supplied_required",
        "site_engineering_required",
        "installation_requirement",
    }:
        if isinstance(line.get("label"), dict):
            name = cast(str, cast(Object, line["label"])[locale])
        else:
            name = text(f"material_{line['kind']}", locale)
    else:
        name = " ".join(str(line[key]) for key in ("brand", "model") if line.get(key))
    return f"{line['unit_name']} · {name}" if line.get("unit_name") else name


def material_reference(line: Object) -> str:
    origin = line.get("source")
    if line["handling"] in {
        "manufacturer_included",
        "customer_supplied_required",
        "site_engineering_required",
    }:
        if (
            isinstance(origin, dict)
            and origin.get("origin") == "_linker_installation_facts"
        ):
            document = cast(Object, origin["document"])
            if isinstance(document, dict):
                return f"p. {document['page']} · {document['quote']}"
    if line["handling"] == "pv_reference":
        # The reference-input key is provenance, not a manufacturer SKU.
        return ""
    return str(line.get("sku") or "")


def mounting_quantity_explanation(result: Object, locale: str) -> str:
    if result.get("status") != "calculated":
        return (
            "Mengenregel erneut bestätigen"
            if locale == "de"
            else "Reconfirm the quantity rule"
        )
    if locale == "de":
        return (
            f"{result['modules']} Module × {result['per_module']} + "
            f"{result['segments']} belegte Reihenabschnitte × {result['per_segment']} + "
            f"{result['adjacencies']} Paare benachbarter Modulplätze × {result['per_adjacency']} = {result['quantity']} Stück"
        )
    return (
        f"{result['modules']} modules × {result['per_module']} + "
        f"{result['segments']} occupied row segments × {result['per_segment']} + "
        f"{result['adjacencies']} neighboring slot pairs × {result['per_adjacency']} = {result['quantity']} pieces"
    )


def material_scope(line: Object, locale: str) -> str:
    if line["handling"] == "pending_battery_selection":
        return text("pending_battery_compatibility", locale)
    if line["handling"] == "existing_system_declared":
        existing = cast(Object, line["source"])
        return " · ".join(
            text(key, locale)
            for key in (
                (
                    "existing_system_declared",
                    "existing_inverter_keep",
                    "existing_inverter_open",
                )
                if existing["keep_inverter"]
                else ("existing_system_declared",)
            )
        )
    if line.get("basis") == "project_declared_installation_materials_v1":
        source = line.get("source")
        declaration = source.get("declaration") if isinstance(source, dict) else None
        result = (
            declaration.get("mounting_quantity_result")
            if isinstance(declaration, dict)
            else None
        )
        if isinstance(result, dict):
            return mounting_quantity_explanation(result, locale) + (
                " · Projektangabe; technische Eignung nicht geprüft"
                if locale == "de"
                else " · Project declaration; technical suitability not assessed"
            )
        return (
            "Projektangabe · technische Eignung nicht geprüft"
            if locale == "de"
            else "Project declaration · technical suitability not assessed"
        )
    if line.get("basis") == "manufacturer_one_end_mapping":
        return "Klemmenprüfung" if locale == "de" else "Terminal check"
    if line.get("basis") in {
        "pv_string_circuit_identity_v1",
        "pv_plant_string_circuit_identity_v2",
    }:
        source = cast(Object, line["source"])
        link = source["link"]
        status = (
            text(f"installation_string_link_{link['status']}", locale)
            if isinstance(link, dict)
            else text(f"installation_string_plan_{source['plan_status']}", locale)
        )
        return (
            f"{text('installation_string_link_material_scope', locale)} · "
            + (
                f"{link['unit_id']} · {link['inverter_instance_id'] or text('pv_instance_not_recorded', locale)} · "
                if isinstance(link, dict) and "unit_id" in link
                else ""
            )
            + status
        )
    if line["handling"] == "installation_requirement":
        # A recorded cross-section is still not a sizing result, so the scope
        # names what is declared instead of claiming the specification is done.
        origin = line.get("source")
        specification = (
            origin.get("specification") if isinstance(origin, dict) else None
        )
        return text(
            "material_installation_declared"
            if specification == "declared"
            else "material_installation_requirement",
            locale,
        )
    if line["handling"] == "woo_product":
        scope = text("material_woo_product", locale)
        if "retained_quantity" in line:
            retained = line["retained_quantity"]
            quantity = line.get("quantity")
            planned = planned_purchase(line)
            if planned is None:
                scope += f" · {text('material_retention_unresolved', locale)}"
            elif planned == 0:
                scope = text("material_retained_full", locale)
            elif locale == "de":
                scope += (
                    f" · {retained} von {quantity} vorhanden · Beschaffung {planned}"
                )
            else:
                scope += (
                    f" · {retained} of {quantity} retained on site · purchase {planned}"
                )
        if "replacement_quantity" in line:
            replacement = line["replacement_quantity"]
            description = (
                text("material_replacements", locale).format(quantity=replacement)
                if type(replacement) is int
                else text("material_replacements_unresolved", locale)
            )
            scope += f" · {description}"
        if "inquiry_quantity" in line and requested_quantity(line):
            scope += (
                f" · {text('inquiry_quantity', locale)}: {line['inquiry_quantity']}"
            )
        return scope
    if line.get("package_supply") == "retained":
        scope = (
            "Lieferumfang der vorhandenen Geräte"
            if locale == "de"
            else "Package contents of existing equipment"
        )
    elif line.get("package_supply") == "unresolved":
        scope = (
            "Zuordnung zu vorhandenen oder neuen Geräten offen"
            if locale == "de"
            else "Allocation to existing or new equipment unconfirmed"
        )
    elif (
        line["handling"] == "manufacturer_included" and line.get("quantity") is not None
    ):
        scope = text("material_included_documented", locale)
        parent = line.get("parent_label")
        scope = f"{scope} · {parent}" if parent else scope
    else:
        scope = text(f"material_{line['handling']}", locale)
    origin = line.get("source")
    if (
        isinstance(origin, dict)
        and origin.get("origin") == "_linker_installation_facts"
    ):
        conditions = line.get("conditions")
        if isinstance(conditions, list):
            localized: list[str] = []
            for condition in conditions:
                if not isinstance(condition, dict):
                    continue
                value = condition.get(locale)
                if isinstance(value, str) and value:
                    localized.append(value)
            if localized:
                return f"{scope} · {'; '.join(localized)}"
    return scope


def material_unit(line: Object, locale: str) -> str:
    return text(f"material_unit_{line.get('unit', 'piece')}", locale)


def conductor_specification(line: Object, locale: str) -> str:
    """A declared cross-section shown as declared, never as a sizing result."""
    # Routing rows carry the run at top level; BOM lines nest it as source.
    source = line.get("source")
    declared = line.get("conductor")
    if declared is None and isinstance(source, dict):
        declared = source.get("conductor")
    if not isinstance(declared, dict):
        return text("installation_conductor_open", locale)
    value = format(Decimal(str(declared["cross_section_mm2"])), ",f")
    if "." in value:
        value = value.rstrip("0").rstrip(".")
    if locale == "de":
        value = value.translate(str.maketrans(",.", ".,"))
    return f"{value} mm²"


def material_quantity(line: Object, locale: str) -> str:
    value = line.get("quantity")
    if type(value) not in (int, float) or not math.isfinite(cast(float, value)):
        origin = line.get("source")
        if isinstance(origin, dict) and origin.get("selected_role") == "accessory":
            return "Nach Anlagenplanung" if locale == "de" else "Per site layout"
        if line.get("handling") in (
            "customer_equipment_pending",
            "pending_battery_selection",
            "woo_product",
            "customer_equipment_retained",
            "manufacturer_included",
        ):
            return "Menge zu bestätigen" if locale == "de" else "Quantity to confirm"
        return "Nach Anlagenplanung" if locale == "de" else "Per site layout"
    unit = material_unit(line, locale)
    if locale == "en" and unit == "pc" and value != 1:
        unit = "pcs"
    return number(value, locale, unit)


def material_list(line: Object, locale: str) -> str:
    if line.get("package_supply") in ("retained", "unresolved"):
        return text("site_material_list", locale)
    if line["handling"] == "pv_declared":
        return text("material_pv_declared", locale)
    if line["handling"] == "pv_reference":
        return text("pv_components_title", locale)
    if line["handling"] == "woo_product" and planned_purchase(line) == 0:
        return text("site_material_list", locale)
    if line["handling"] in (
        "woo_product",
        "manufacturer_included",
        "customer_equipment_pending",
    ):
        return text("equipment_list", locale)
    return text("site_material_list", locale)
