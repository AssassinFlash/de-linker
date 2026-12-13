"""Present the same measurements, ranges and citations in checks and linked scenarios."""

from __future__ import annotations

from typing import Any, cast

from linker_engine.models import (
    ReportRow,
    ReportSection,
    ReportTable,
)

from .canonical import Json, Object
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


def observation_rows(
    check: dict[str, Any],
    semantic_id: str,
    selected: dict[int, dict[str, Any]],
    locale: str,
) -> list[ReportRow]:
    unit = _ENGINEERING_UNITS.get(semantic_id.partition(":")[0], check.get("unit", ""))
    rows = [row(locale, "status", text(check["status"], locale))]
    if isinstance(check["actual"], (int, float)) and not isinstance(
        check["actual"], bool
    ):
        if (
            semantic_id.split(":")[0] == "required_accessory"
            or check.get("value_kind") == "product_identity"
        ):
            product = (
                selected.get(check["actual"], {})
                if type(check["actual"]) is int
                else {}
            )
            name = " ".join(
                str(product.get(key, "")) for key in ("brand", "model")
            ).strip()
            name = check.get("actual_label") or name
            if name:
                rows.append(row(locale, "actual", name))
        else:
            rows.append(
                row(
                    locale,
                    "controller_group_size"
                    if semantic_id == "plant_controller_network_count"
                    else "actual",
                    number(check["actual"], locale, unit),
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
        selection = cast(Object, binding["selection"])
        linked_rows = [
            row(locale, "status", text(str(linked["overall_status"]), locale))
        ]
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
            if check["id"].split(":")[0] == "required_accessory" and isinstance(
                value, int
            ):
                product = next(
                    (p for p in bound_products if p["product_id"] == value), None
                )
                return (
                    " ".join(str(product[key]) for key in ("brand", "model"))
                    if product
                    else "—"
                )
            return _measurement(value, locale, unit)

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
                            text(check["status"], locale),
                            linked_value(check, "actual"),
                            linked_value(check, "required"),
                        ]
                        for check in linked_checks
                    ],
                ),
            )
        )

    return sections
