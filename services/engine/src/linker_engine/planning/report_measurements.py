"""Present the same measurements, ranges and citations in checks and linked scenarios."""

from __future__ import annotations

from typing import Any, cast

from linker_engine.models import (
    ReportRow,
    ReportSection,
    ReportTable,
)

from .canonical import Json, Object
from .discharge_assessment import BACKUP_OUTPUTS, GRID_BOUND_ONLY, continuous_output_kw
from .report_copy import check_label, row, text
from .report_numbers import number

_ENGINEERING_UNITS = {
    "converter_identity": "kW",
    "pv_dc_input": "kWp",
    "usable_energy": "kWh",
    "continuous_battery_ac_output": "kW",
    "continuous_battery_ac_charge": "kW",
}


def _measurement(value: Json, locale: str, unit: str) -> str:
    if (
        isinstance(value, list)
        and value
        and all(type(n) in (int, float) for n in value)
    ):
        return " – ".join(number(n, locale) for n in value) + (
            f" {unit}" if unit else ""
        )
    return number(value, locale, unit)


def product_names(assessment: Object) -> dict[int, str]:
    """Resolve product IDs only from the selected run, including unselected required parts."""
    names: dict[int, set[str]] = {}
    selected = cast(list[Object], assessment["selected_products"])
    bill = cast(list[Object], assessment.get("provisional_bill_of_materials", []))
    for product in [
        *selected,
        *(p for p in bill if str(p.get("basis")).startswith("manufacturer_required_")),
    ]:
        pid = product.get("product_id")
        if type(pid) is int and product.get("model"):
            name = " ".join(
                str(product.get(k) or "") for k in ("brand", "model")
            ).strip()
            names.setdefault(pid, set()).add(name)
    return {
        pid: next(iter(values)) for pid, values in names.items() if len(values) == 1
    }


def _missing_accessory(check: dict[str, Any]) -> bool:
    # The producer stores the manufacturer's required ID in actual even if it is absent.
    return (
        check.get("reason") == "manufacturer_required_component"
        and check["status"] == "violated"
    )


def _limit_only(check: dict[str, Any]) -> bool:
    """A rated converter or maximum battery power does not prove continuous output."""
    kind = check.get("semantic_id", check["id"])
    reason = check.get("reason")
    if kind == "battery_discharge_path":
        return (
            reason == "cited_battery_port_and_converter_output"
            and continuous_output_kw(check["facts"]) is None
        )
    if kind != "continuous_battery_ac_output":
        return False
    if reason == GRID_BOUND_ONLY:
        return True
    # Older snapshots used the same reason for both ceilings and direct readings.
    return (
        reason == "published_limit_comparison"
        and check.get("actual") != continuous_output_kw(check["facts"])
        and not any(
            (fact.get("source") or {}).get("figure_key") in BACKUP_OUTPUTS
            for fact in check["facts"]
        )
    )


def _check_status(check: dict[str, Any]) -> str:
    status = str(check["status"])
    return "unresolved" if status == "satisfied" and _limit_only(check) else status


def assessment_status(assessment: Object) -> str:
    status = str(assessment["overall_status"])
    if status == "satisfied" and any(
        _limit_only(check) for check in cast(list[dict[str, Any]], assessment["checks"])
    ):
        return "unresolved"
    return status


def _actual(check: dict[str, Any], locale: str, unit: str) -> str:
    shown = _measurement(check["actual"], locale, unit)
    return f"≤ {shown}" if shown != "—" and _limit_only(check) else shown


def observation_rows(
    check: dict[str, Any],
    semantic_id: str,
    products: dict[int, str],
    locale: str,
) -> list[ReportRow]:
    unit = _ENGINEERING_UNITS.get(semantic_id.partition(":")[0], check.get("unit", ""))
    rows = [row(locale, "status", text(_check_status(check), locale))]
    if isinstance(check["actual"], (int, float)) and not isinstance(
        check["actual"], bool
    ):
        if (
            semantic_id.split(":")[0] == "required_accessory"
            or check.get("value_kind") == "product_identity"
        ):
            name = check.get("actual_label") or (
                products.get(check["actual"]) if type(check["actual"]) is int else None
            )
            if name:
                rows.append(
                    row(
                        locale,
                        "required" if _missing_accessory(check) else "actual",
                        name,
                    )
                )
        else:
            rows.append(
                row(
                    locale,
                    "controller_group_size"
                    if semantic_id == "plant_controller_network_count"
                    else "actual",
                    _actual(check, locale, unit),
                )
            )
    if isinstance(check["required"], (int, float)) and not isinstance(
        check["required"], bool
    ):
        if check.get("value_kind") == "product_identity":
            if check.get("required_label"):
                rows.append(row(locale, "required", check["required_label"]))
        else:
            rows.append(
                row(
                    locale,
                    "controller_network_max"
                    if semantic_id == "plant_controller_network_count"
                    else "required",
                    number(check["required"], locale, unit),
                )
            )

    elif (
        isinstance(check["required"], list)
        and check["required"]
        and all(type(n) in (int, float) for n in check["required"])
    ):
        rows.append(
            row(locale, "required", _measurement(check["required"], locale, unit))
        )
    return rows


def _reading(fact: dict[str, Any], locale: str) -> str:
    cited = fact["source"]
    source_display_value = str(fact.get("raw_value", "—"))
    if cited.get("figure_key") == "sales_unit_kind" and source_display_value in {
        "battery_module",
        "battery_system",
        "integrated_system",
    }:
        source_display_value = text("sales_" + source_display_value, locale)
    if cited.get("figure_key") == "max_lan_inverters":
        source_display_value = "LAN · " + source_display_value
    if fact.get("raw_unit") and fact.get("unit") != "count":
        source_display_value += f" {fact['raw_unit']}"

    return source_display_value


def check_evidence(
    check: dict[str, Any],
    locale: str,
    rows: list[ReportRow],
    paragraphs: list[str],
    *,
    linked: bool = False,
) -> None:
    if _limit_only(check) and (linked or check.get("reason") != GRID_BOUND_ONLY):
        paragraphs.append(text(GRID_BOUND_ONLY, locale))
    derivation = check.get("derivation")
    if isinstance(derivation, dict):
        factors = cast(list[float], derivation["factors"])
        paragraphs.append(
            " × ".join(number(n, locale) for n in factors)
            + " = "
            + number(check["actual"], locale, str(derivation["unit"]))
        )

    # A single cited page can supply several distinct limits. Collapse only
    # repeated readings, while omitting generic page links already cited.
    pages: set[tuple[str, int | None]] = set()
    readings: set[tuple[str, int | None, str]] = set()
    prefix = check_label(check["id"], locale) + " · " if linked else ""

    def label(page: int | None) -> str:
        return (
            prefix
            + text("source", locale)
            + (f" · {text('page', locale)} {page}" if page else "")
        )

    for fact in check["facts"]:
        cited = fact.get("source")
        if not isinstance(cited, dict) or not isinstance(cited.get("url"), str):
            continue
        url, page = cited["url"], cited.get("page")
        value = _reading(fact, locale)
        key = (url, page, value)
        if key in readings:
            continue
        readings.add(key)
        pages.add((url, page))
        rows.append(ReportRow(label=label(page), value=value, href=url))
    if linked:
        return
    for doc in check.get("documents", []):
        url, page = doc.get("url"), doc.get("page")
        if isinstance(url, str) and (url, page) not in pages:
            rows.append(ReportRow(label=label(page), value=url, href=url))
            pages.add((url, page))


def energy_equipment_sections(source: Object, locale: str) -> list[ReportSection]:
    sections: list[ReportSection] = []
    binding = source.get("energy_equipment")
    if isinstance(binding, dict) and "selection" in binding:
        linked = cast(Object, binding["assessment"])
        linked_checks = [
            check
            for check in cast(list[dict[str, Any]], linked["checks"])
            if check["id"]
            in {
                "usable_energy",
                "continuous_battery_ac_output",
                "continuous_battery_ac_charge",
                "scenario_operating_mode",
                "scenario_parameter_basis",
                "scenario_model_domain",
            }
            or check["status"] == "violated"
        ]
        bound_products = cast(list[Object], linked["selected_products"])
        names = product_names(linked)
        selection = cast(Object, binding["selection"])
        linked_rows = [row(locale, "status", text(assessment_status(linked), locale))]
        linked_rows.extend(
            row(
                locale,
                "model",
                " ".join(str(product[key]) for key in ("brand", "model")),
            )
            for product in bound_products
        )
        linked_rows.extend(
            ReportRow(
                label=check_label(key, locale), value=number(selection[key], locale)
            )
            for key in ("modules_per_stack", "parallel_stacks")
        )
        paragraphs = [text("energy_equipment_scope", locale)]
        for check in linked_checks:
            check_evidence(check, locale, linked_rows, paragraphs, linked=True)

        def linked_value(check: dict[str, Any], field: str) -> str:
            # Count, voltage and an accessory's product ID must not be printed
            # as kW when a decisive non-core failure is retained in this table.

            unit = _ENGINEERING_UNITS.get(
                check["id"].partition(":")[0], check.get("unit", "")
            )
            value = check[field]
            if check["id"].partition(":")[0] == "required_accessory":
                if _missing_accessory(check):
                    value = check["actual"] if field == "required" else None
                return names.get(value, "—") if type(value) is int else "—"
            return (
                _actual(check, locale, unit)
                if field == "actual"
                else _measurement(value, locale, unit)
            )

        sections.append(
            ReportSection(
                id="energy-equipment",
                title=text("energy_equipment", locale),
                paragraphs=paragraphs,
                rows=linked_rows,
                table=ReportTable(
                    column_weights=[0.32, 0.36, 0.16, 0.16],
                    columns=[
                        text("check", locale),
                        text("status", locale),
                        text("actual", locale),
                        text("required", locale),
                    ],
                    rows=[
                        [
                            check_label(check["id"], locale),
                            text(_check_status(check), locale),
                            linked_value(check, "actual"),
                            linked_value(check, "required"),
                        ]
                        for check in linked_checks
                    ],
                ),
            )
        )

    return sections
