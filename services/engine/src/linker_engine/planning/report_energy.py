"""Read saved energy balances and the parameter sources assigned to each storage unit."""

from __future__ import annotations

from datetime import UTC, datetime
from typing import cast

from linker_engine.models import (
    Report,
    ReportRow,
    ReportSection,
)
from linker_engine.proposal import monthly_chart

from .canonical import Object
from .report_capacity import capacity_section
from .report_copy import row, text, undefined_ratio
from .report_numbers import number, percent


def _battery_conditions(losses: Object, locale: str) -> list[ReportRow]:
    """Keep each port and temperature with its own saved loss scenario."""
    rows = []
    port = losses.get("battery_port_id")
    if port is not None and port != "":
        rows.append(row(locale, "dc_battery_port", port))
    if (temperature := losses.get("battery_temperature_c")) is not None:
        rows.append(
            row(locale, "dc_battery_temperature", number(temperature, locale, "°C"))
        )
    return rows


def energy_sections(source: Object, locale: str) -> list[ReportSection]:
    sections: list[ReportSection] = []
    brief = source.get("brief")
    energy = source.get("energy")
    if isinstance(energy, dict):
        metrics = cast(Object, energy["metrics"])
        dc = energy.get("kind") == "shared_dc_energy_replay_v1"
        joint_dc = energy.get("kind") == "plant_shared_dc_energy_replay_v1"
        joint = energy.get("kind") in {
            "plant_ac_energy_replay_v1",
            "plant_shared_dc_energy_replay_v1",
        }
        pv_only_plant = (
            joint and isinstance(brief, dict) and brief.get("system_scope") == "pv_only"
        )
        energy_rows, storage_only = _scenario_rows(
            source, locale, ac=not (dc or joint_dc)
        )
        energy_rows.extend(
            [
                row(locale, label, number(metrics.get(key), locale, "kWh"))
                for label, key in (
                    ("load", "load_demand_kwh"),
                    (
                        "plant_common_ac_generation"
                        if joint_dc
                        else "generation_dc"
                        if dc
                        else "generation",
                        "pv_generated_dc_kwh" if dc else "pv_generated_ac_kwh",
                    ),
                    ("import", "grid_import_kwh"),
                    ("export", "pv_export_ac_kwh" if dc else "pv_export_kwh"),
                    (
                        "curtailed_dc" if dc or joint_dc else "curtailed",
                        "pv_curtailed_dc_kwh" if dc or joint_dc else "pv_curtailed_kwh",
                    ),
                    ("unserved", "unserved_load_kwh"),
                )
            ]
        )
        if joint_dc:
            energy_rows.append(
                row(
                    locale,
                    "plant_dc_generation",
                    number(metrics["pv_generated_dc_kwh"], locale, "kWh"),
                )
            )
        for label, key in (
            ("autarky", "solar_autarky"),
            ("self_use", "pv_input_self_use"),
        ):
            ratio = cast(Object, metrics[key])
            value = ratio.get("value")
            energy_rows.append(
                row(
                    locale,
                    label,
                    percent(value * 100, locale)
                    if isinstance(value, (int, float))
                    else text("not_defined", locale)
                    if joint_dc
                    and ratio.get("undefined_reason") == "mixed_pv_measurement_stages"
                    else undefined_ratio(ratio.get("undefined_reason"), locale),
                )
            )
        energy_rows.append(
            row(locale, "intervals", number(energy["interval_count"], locale))
        )
        temperature = None
        if dc:
            parameters = cast(Object, energy.get("prepared_dc_parameters", {}))
            losses = cast(Object, parameters.get("loss_scenario", {}))
            temperature = losses.get("battery_temperature_c")
            energy_rows.extend(_battery_conditions(losses, locale))
        sections.append(
            ReportSection(
                id="energy",
                title=text("energy", locale),
                paragraphs=[
                    text(
                        "scenario_dc_plant_scope"
                        if joint_dc
                        else "scenario_pv_only_plant_scope"
                        if pv_only_plant
                        else "scenario_storage_plant_scope"
                        if joint and storage_only
                        else "scenario_plant_scope"
                        if joint
                        else "scenario_dc_scope"
                        if dc
                        else "scenario_scope",
                        locale,
                    )
                ]
                + (
                    [
                        text("plant_dc_stages", locale),
                        text("scenario_plant_limits", locale),
                    ]
                    if joint_dc
                    else [text("scenario_plant_limits", locale)]
                    if joint and (storage_only or pv_only_plant)
                    else []
                )
                + (
                    [text("dc_temperature_scope", locale)]
                    if temperature is not None
                    else []
                ),
                rows=energy_rows,
            )
        )
        if dc:
            reference = capacity_section(
                cast(Object, energy["prepared_dc_parameters"]),
                locale,
                number,
                identity="energy-capacity-reference",
            )
            if reference is not None:
                sections.append(reference)
        if joint:
            sections.extend(_plant_sections(source, energy, metrics, joint_dc, locale))
    return sections


def _scenario_rows(
    source: Object, locale: str, *, ac: bool
) -> tuple[list[ReportRow], bool]:
    # The report resolves this scenario against the selected frozen run.
    # Display each actual segment, rather than suggesting an annual total
    # or merging different operating states. The label explicitly says UTC.
    scenario = source.get("energy_scenario")
    schedule = scenario.get("schedule") if isinstance(scenario, dict) else None
    energy_rows = (
        [
            row(
                locale,
                "period",
                " – ".join(
                    datetime.fromisoformat(str(segment[key]))
                    .astimezone(UTC)
                    .isoformat()
                    for key in ("start_utc", "end_utc")
                ),
            )
            for segment in cast(list[Object], schedule)
        ]
        if isinstance(schedule, list) and schedule
        else [row(locale, "period", None)]
    )
    storage_only = False
    if isinstance(scenario, dict) and ac:
        storage_only = scenario["pv_available_asset_id"] is None
        constant_aux = (
            scenario["aux_ac_asset_id"] is None
            and scenario.get("aux_ac_kw") is not None
        )
        # Keep legacy profile-based self-consumption reports unchanged.
        if (
            storage_only
            or constant_aux
            or scenario["controller"]
            in {
                "peak_shaving_with_reserve_v1",
                "proportional_peak_shaving_v1",
            }
        ):
            energy_rows.append(
                row(
                    locale,
                    "energy_controller",
                    text(str(scenario["controller"]), locale),
                )
            )
        if storage_only:
            energy_rows.append(
                row(locale, "energy_pv_source", text("energy_no_pv", locale))
            )
        if constant_aux:
            energy_rows.append(
                row(
                    locale,
                    "energy_constant_aux",
                    number(scenario["aux_ac_kw"], locale, "kW"),
                )
            )
    return energy_rows, storage_only


def _plant_sections(
    source: Object, energy: Object, metrics: Object, joint_dc: bool, locale: str
) -> list[ReportSection]:
    sections: list[ReportSection] = []
    binding = cast(Object, energy.get("equipment_binding", {}))
    plant = cast(Object, binding.get("plant", {}))
    scenarios = {
        str(unit["unit_id"]): unit
        for unit in cast(list[Object], cast(Object, source["energy_scenario"])["units"])
    }
    parameter_sources = cast(Object, energy["parameter_sources"])
    names = {
        str(unit["id"]): str(unit["name"])
        for unit in cast(list[Object], plant.get("units", []))
    }
    for unit in cast(list[Object], metrics.get("units", [])):
        start = cast(Object, unit["stored_initial"])
        finish = cast(Object, unit["stored_final"])
        rows = [
            row(
                locale,
                "plant_unit_window",
                number(unit["usable_window_kwh"], locale, "kWh"),
            ),
            row(
                locale,
                "plant_unit_start",
                number(
                    sum(
                        float(cast(float, start[k]))
                        for k in ("pv_kwh", "grid_kwh", "initial_unknown_kwh")
                    ),
                    locale,
                    "kWh",
                ),
            ),
            row(
                locale,
                "plant_unit_finish",
                number(
                    sum(
                        float(cast(float, finish[k]))
                        for k in ("pv_kwh", "grid_kwh", "initial_unknown_kwh")
                    ),
                    locale,
                    "kWh",
                ),
            ),
        ]
        for key in ("pv_kwh", "grid_kwh", "initial_unknown_kwh"):
            rows.append(
                row(
                    locale,
                    "plant_unit_finish_" + key,
                    number(finish[key], locale, "kWh"),
                )
            )
        condition = scenarios[str(unit["unit_id"])]
        if joint_dc:
            rows.extend(
                [
                    row(
                        locale,
                        "plant_dc_generation",
                        number(unit["pv_generated_dc_kwh"], locale, "kWh"),
                    ),
                    row(
                        locale,
                        "plant_pv_group",
                        str(condition["pv_converter_id"])
                        if condition["pv_converter_id"] is not None
                        else text("plant_pv_unused", locale),
                    ),
                    row(
                        locale,
                        "comparison_dc_auxiliary",
                        number(condition["aux_dc_kw"], locale, "kW"),
                    ),
                    row(
                        locale,
                        "plant_ac_charge_policy",
                        text(
                            "plant_ac_charge_on"
                            if condition["allow_ac_charge"]
                            else "plant_ac_charge_off",
                            locale,
                        ),
                    ),
                ]
            )
        rows.extend(
            [
                row(
                    locale,
                    "plant_unit_reserve",
                    number(condition["reserve_kwh"], locale, "kWh"),
                ),
                row(
                    locale,
                    "plant_unit_terminal",
                    number(condition["terminal_min_kwh"], locale, "kWh")
                    if condition["terminal_min_kwh"] is not None
                    else text("plant_no_terminal_minimum", locale),
                ),
            ]
        )
        sections.append(
            ReportSection(
                id="energy-unit-" + str(unit["unit_id"]),
                title=names.get(str(unit["unit_id"]), str(unit["unit_id"])),
                rows=rows,
            )
        )

    sections.extend(_parameter_sections(parameter_sources, names, locale))
    return sections


def _parameter_sections(
    parameter_sources: Object, names: dict[str, str], locale: str
) -> list[ReportSection]:
    sections: list[ReportSection] = []
    parameter_pool = cast(Object, parameter_sources["pool"])
    assignments: dict[str, list[str]] = {}
    for allocation in cast(list[Object], parameter_sources["units"]):
        assignments.setdefault(str(allocation["parameter_sha256"]), []).append(
            names[str(allocation["unit_id"])]
        )
    for index, (sha, raw) in enumerate(parameter_pool.items()):
        proof = cast(Object, raw)
        losses = cast(Object, proof["loss_scenario"])
        assigned = assignments.get(sha, [])
        reference = capacity_section(
            proof,
            locale,
            number,
            identity="energy-capacity-reference-" + str(index),
            unit_names=" · ".join(assigned),
        )
        if reference is not None:
            sections.append(reference)
        rows = _battery_conditions(losses, locale)
        for key in (
            "eta_bus_to_battery",
            "eta_battery_to_bus",
            "eta_store_charge",
            "eta_store_discharge",
            "eta_inverter_forward",
            "eta_inverter_reverse",
            "internal_aux_kw",
            "standing_loss_rate_per_hour",
        ):
            value = losses[key]
            efficiency = key.startswith("eta_")
            rows.append(
                row(
                    locale,
                    "plant_loss_" + key,
                    percent(float(cast(float, value)) * 100, locale)
                    if efficiency and value is not None
                    else number(
                        value,
                        locale,
                        "kW" if key == "internal_aux_kw" else "1/h",
                    ),
                )
            )
        unit_citations = {}
        for fact in cast(Object, proof["source_facts"]).values():
            cited = fact.get("source") if isinstance(fact, dict) else None
            if isinstance(cited, dict):
                unit_citations[(str(cited["url"]), int(cast(int, cited["page"])))] = (
                    cited
                )
        for url, page in unit_citations:
            rows.append(
                ReportRow(
                    label=f"{text('source', locale)} · {text('page', locale)} {page}",
                    value=url,
                    href=url,
                )
            )
        sections.append(
            ReportSection(
                id="energy-parameters-" + str(index),
                title=text("plant_parameter_sources", locale),
                paragraphs=[" · ".join(assigned), str(losses["source_note"])],
                rows=rows,
            )
        )
    return sections


def attach_monthly_chart(report: Report, source: Object) -> None:
    locale = report.locale
    energy = source.get("energy")
    monthly = source.get("monthly_energy")
    if isinstance(monthly, dict):
        dates = f"{monthly['start']} – {monthly['end']} UTC"
        dc_bus = bool(
            isinstance(energy, dict)
            and "pv_generated_dc_kwh" in cast(Object, energy.get("metrics", {}))
            and "pv_generated_ac_kwh" not in cast(Object, energy.get("metrics", {}))
        )
        bus = "DC" if dc_bus else "AC"
        basis = (
            (
                f"Gespeicherte {bus}-Bilanz · Monatsmittel"
                if locale == "de"
                else f"Saved {bus} energy balance · monthly means"
            )
            if energy
            else (
                "PV-Referenzprofil · Monatsmittel"
                if locale == "de"
                else "PV reference profile · monthly means"
            )
        )
        if monthly.get("load_timezone"):
            dates += (
                " · Lastprofil: " if locale == "de" else " · Load profile: "
            ) + str(monthly["load_timezone"])
        report.monthly_chart = monthly_chart(
            locale,
            cast(list[float], monthly["pv_kwh"]),
            cast(list[float] | None, monthly["load_kwh"]),
            f"{basis} · {dates}",
        )
