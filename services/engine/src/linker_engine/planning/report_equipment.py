"""Translate frozen checks into a project summary, per-device findings and conditions."""

from __future__ import annotations

from typing import Any, Literal, cast

from linker_engine.models import (
    ReportPhaseConflict,
    ReportRow,
    ReportSection,
)

from .canonical import Object
from .discharge_evidence import reviewed_assessment
from .grid_connection_report import (
    grid_connection_sections,
    unfilled_grid_connection_sections,
)
from .report_copy import TEXT, check_label, row, text
from .report_measurements import (
    check_evidence,
    observation_rows,
    product_names,
)
from .report_numbers import number
from .report_wiring import wiring_sections


def equipment_sections(
    source: Object, locale: str
) -> tuple[list[ReportSection], list[ReportPhaseConflict]]:
    sections: list[ReportSection] = []
    phase_conflicts: list[ReportPhaseConflict] = []
    brief = source.get("brief")
    brief_country_code = (
        cast(Object, brief["site"]).get("country_code")
        if isinstance(brief, dict)
        else None
    )
    if source.get("customer_equipment"):
        sections.append(
            ReportSection(
                id="customer-selected-equipment",
                title=text("customer_selected_equipment", locale),
                paragraphs=[text("customer_selected_equipment_scope", locale)],
            )
        )
    assessment = source.get("equipment")
    if isinstance(assessment, dict):
        assessment = reviewed_assessment(assessment)
        products = product_names(assessment)
        wiring, string_numbers = wiring_sections(
            assessment.get("pv_electrical"), locale
        )
        sections.extend(wiring)
        country_assessment_value = assessment.get("country_assessment")
        grid_sections = grid_connection_sections(country_assessment_value, locale)
        if not grid_sections:
            unfilled_country = (
                country_assessment_value.get("country_code")
                if isinstance(country_assessment_value, dict)
                else None
            ) or brief_country_code
            grid_sections = unfilled_grid_connection_sections(unfilled_country, locale)
        sections.append(
            ReportSection(
                id="equipment",
                title=text("equipment", locale),
                rows=[
                    row(
                        locale,
                        "status",
                        text(str(assessment["overall_status"]), locale),
                    )
                ],
                paragraphs=([] if grid_sections else [text("country_open", locale)])
                + (
                    [text("plant_scope", locale)]
                    if assessment.get("model") == "woo_multi_converter_plant_v1"
                    else []
                ),
            )
        )
        sections.extend(grid_sections)
        for index, check in enumerate(cast(list[dict[str, Any]], assessment["checks"])):
            semantic_id = str(check.get("semantic_id", check["id"]))
            actual, required = check["actual"], check["required"]
            if (
                semantic_id == "grid_phase"
                and check["status"] == "violated"
                and type(actual) is int
                and actual in (1, 3)
                and type(required) is int
                and required in (1, 3)
                and actual != required
            ):
                phase_conflicts.append(
                    ReportPhaseConflict(
                        unit=check.get("unit_name"),
                        actual=cast(Literal[1, 3], actual),
                        required=cast(Literal[1, 3], required),
                    )
                )
            if isinstance(source.get("energy_equipment"), dict) and check["id"] in {
                "scenario_operating_mode",
                "scenario_parameter_basis",
                "scenario_model_domain",
            }:
                # These checks and their stated scope appear together in the
                # dedicated energy-equipment section below.
                continue
            sections.append(
                _finding(index, check, semantic_id, products, string_numbers, locale)
            )
        sections.extend(_manufacturer_conditions(assessment, locale))
    elif isinstance(brief_country_code, str) and brief_country_code:
        sections.extend(unfilled_grid_connection_sections(brief_country_code, locale))
    return sections, phase_conflicts


def _finding(
    index: int,
    check: dict[str, Any],
    semantic_id: str,
    products: dict[int, str],
    string_numbers: dict[str, int],
    locale: str,
) -> ReportSection:
    rows = observation_rows(check, semantic_id, products, locale)
    if semantic_id == "plant_operating_mode":
        for field in ("actual", "required"):
            if check.get(field) in ("grid_connected", "backup"):
                rows.append(row(locale, field, text(check[field], locale)))
    if semantic_id == "plant_controller_network_count":
        network = check.get("control_network")
        rows.append(
            row(
                locale,
                "control_network",
                str(network).upper() if network else text("not_specified", locale),
            )
        )
    if semantic_id == "plant_operating_scope":
        network = check.get("control_network")
        rows.append(
            row(
                locale,
                "actual",
                text(check["actual"], locale)
                + " · "
                + (str(network).upper() if network else text("not_specified", locale)),
            )
        )
    plant_backup = check["id"] == "plant:backup_runtime"
    if plant_backup:
        for label, values, field, suffix_unit in (
            ("plant_backup_load", check["required"], "load_kw", "kW"),
            ("plant_backup_duration", check["required"], "duration_hours", "h"),
            (
                "plant_backup_load_energy",
                check["required"],
                "ac_load_energy_kwh",
                "kWh",
            ),
            (
                "plant_backup_power_ceiling",
                check["actual"],
                "discharge_upper_bound_kw",
                "kW",
            ),
            (
                "plant_backup_storage",
                check["actual"],
                "usable_energy_kwh",
                "kWh",
            ),
        ):
            if (value := values.get(field)) is not None:
                rows.append(row(locale, label, number(value, locale, suffix_unit)))
    paragraphs: list[str] = (
        [text(check["reason"], locale)] if check["reason"] in TEXT else []
    )
    if plant_backup and check["status"] == "unresolved":
        paragraphs.append(text("plant_backup_open", locale))
    check_evidence(check, locale, rows, paragraphs)
    check_title = (
        text("plant_backup_runtime", locale)
        if plant_backup
        else check_label(semantic_id, locale)
    )
    suffix = semantic_id.partition(":")[2]
    if suffix in string_numbers:
        check_title = (
            f"{text('pv_string', locale)} {string_numbers[suffix]} · {check_title}"
        )
    elif semantic_id.split(":")[0] in {
        "pv_stc_current",
        "pv_stc_isc",
        "pv_parallel_match",
        "pv_parallel_count",
        "pv_hot_current",
        "pv_cold_current",
        "pv_hot_isc",
        "pv_cold_isc",
    }:
        check_title = f"MPPT {suffix} · {check_title}"
    if isinstance(check.get("unit_name"), str):
        check_title = f"{check['unit_name']} · {check_title}"
    elif isinstance(check.get("group_name"), str):
        check_title = (
            f"{text('plant_group', locale)} {check['group_name']} · {check_title}"
        )
    return ReportSection(
        id=f"check-controller-network-{index}"
        if semantic_id == "plant_controller_network_count"
        else "plant-backup-runtime"
        if plant_backup
        else f"check-{index}",
        title=check_title,
        rows=rows,
        paragraphs=paragraphs,
    )


def _manufacturer_conditions(assessment: Object, locale: str) -> list[ReportSection]:
    sections: list[ReportSection] = []
    requirements = list(
        cast(list[dict[str, Any]], assessment.get("installation_requirements", []))
    )
    pair = assessment.get("manufacturer_pair")
    if isinstance(pair, dict):
        requirements = [*requirements, pair]
    for system in cast(list[dict[str, Any]], assessment.get("systems", [])):
        unit_pair = system.get("assessment", {}).get("manufacturer_pair")
        if isinstance(unit_pair, dict):
            requirements.append({**unit_pair, "unit_name": system["name"]})
    conditions: list[str] = []
    documents: list[ReportRow] = []
    for requirement in requirements:
        scope_name = requirement.get("unit_name", requirement.get("group_name"))
        scope_prefix = str(scope_name) + " · " if scope_name else ""
        conditions.extend(
            scope_prefix + str(condition[locale])
            for condition in requirement.get("conditions", [])
            if condition.get(locale)
        )
        for doc in requirement.get("documents", []):
            label = (
                scope_prefix
                + text("source", locale)
                + (
                    f" · {text('page', locale)} {doc['page']}"
                    if doc.get("page")
                    else ""
                )
            )
            documents.append(ReportRow(label=label, value=doc["url"], href=doc["url"]))
    if conditions or documents:
        sections.append(
            ReportSection(
                id="conditions",
                title=text("conditions", locale),
                paragraphs=list(dict.fromkeys(conditions)),
                rows=list({(d.label, d.href): d for d in documents}.values()),
            )
        )
    return sections
