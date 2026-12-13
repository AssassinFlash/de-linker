"""Qualify continuous battery discharge from cited limits at the selected ports."""

from __future__ import annotations

from dataclasses import dataclass, field
from typing import Any, cast

from .backup_demand import BackupDemand
from .canonical import Object
from .converter_assessment import ConverterResult
from .selection_checks import SelectionChecks

CONTINUOUS_AC = "continuous_battery_discharge_ac_power_kw"
BACKUP_OUTPUTS = ("backup_ac_active_power_kw", "rated_backup_ac_active_power_kw")
GRID_BOUND_ONLY = "maximum_grid_output_is_necessary_bound_only"


@dataclass(frozen=True)
class DischargeEvidence:
    inverter_kw: float | None = None
    port_kw: float | None = None
    limit_kw: float | None = None
    facts: list[dict[str, Any]] = field(default_factory=list)


def continuous_output_kw(facts: list[dict[str, Any]]) -> float | None:
    """Recognize the same explicit AC evidence in new checks and frozen reports."""
    for fact in facts:
        if (
            (fact.get("source") or {}).get("figure_key") == CONTINUOUS_AC
            and fact.get("status") == "typed"
            and fact.get("quantity") == "active_power"
            and fact.get("shape") == "scalar"
            and isinstance(value := fact.get("value"), (int, float))
            and not isinstance(value, bool)
            and value > 0
        ):
            return float(value)
    return None


def _battery_power(
    review: SelectionChecks, battery_id: int
) -> tuple[float | None, list[dict[str, Any]]]:
    bat_discharge_kw: float | None = None
    bat_discharge_refs: list[dict[str, Any]] = []
    for bkey in (
        "system_rated_dc_power_w",
        "system_rated_dc_power_kw",
        "rated_power_w",
    ):
        bat_discharge_kw, bat_discharge_refs = review.number(
            battery_id, bkey, "active_power", "bank_rated_dc_power"
        )
        if bat_discharge_kw is not None:
            break
    if bat_discharge_kw is None:
        for bkey in (
            "max_input_output_power_kw",
            "max_charging_discharging_power_kw",
            "max_charge_discharge_power_kw",
        ):
            bfact = review.fact(battery_id, bkey, "active_power")
            if bfact is None or bfact["status"] != "typed":
                continue
            if bfact["shape"] == "scalar":
                bat_discharge_kw = float(cast(float, bfact["value"]))
                bat_discharge_refs = [bfact]
                break
            if (
                bfact["shape"] == "ordered_values"
                and isinstance(bfact["value"], list)
                and len(bfact["value"]) == 2
                and isinstance(bfact["value"][1], dict)
                and bfact["value"][1].get("shape") == "scalar"
            ):
                bat_discharge_kw = float(cast(float, bfact["value"][1]["value"]))
                bat_discharge_refs = [bfact]
                break
    return bat_discharge_kw, bat_discharge_refs


def assess_discharge(
    review: SelectionChecks,
    converter: ConverterResult,
    battery_id: int,
    voltage_path: list[dict[str, Any]],
) -> DischargeEvidence:
    selection = review.selection
    requested = selection.required_discharge_ac_kw
    backup = selection.operating_mode == "backup"
    if requested is None and not backup:
        review.add(
            "continuous_battery_ac_output",
            "unresolved",
            "discharge_requirement_not_declared",
        )
        return DischargeEvidence()
    inverter = selection.inverter_product_id
    keys = (
        BACKUP_OUTPUTS if backup else (CONTINUOUS_AC, "max_battery_discharge_power_kw")
    )
    for key in keys:
        inverter_kw, references = review.number(inverter, key, "active_power")
        if inverter_kw is not None or references:
            break
    if inverter_kw is None and not references and not backup:
        inverter_kw, references = converter.power, converter.references

    facts = list(references)
    bounds = [inverter_kw] if inverter_kw is not None else []
    battery_kw, battery_refs = _battery_power(review, battery_id)
    if battery_kw is not None and selection.parallel_stacks is not None:
        bounds.append(battery_kw * selection.parallel_stacks)
        facts.extend(battery_refs)
    port_kw = None
    if backup:
        port_kw, port_refs = review.number(
            inverter,
            "max_battery_terminal_discharge_power_kw",
            "active_power",
            "battery_terminal_power",
        )
        if port_kw is not None:
            bounds.append(port_kw)
        facts.extend(port_refs)

    limit = min(bounds) if bounds else None
    # A smaller DC ceiling constrains the result but is not itself continuous AC.
    continuous = (
        not backup
        and inverter_kw is not None
        and limit == continuous_output_kw(references)
    )
    status = "unresolved"
    reason = "current_cited_limit_missing_or_conditional"
    if limit is not None and (not backup or inverter_kw is not None):
        shortfall = requested is not None and requested > limit
        if shortfall:
            status = "violated"
        elif continuous:
            status = "satisfied"
        if backup and not shortfall:
            reason = "backup_conversion_and_port_limits_not_established"
        elif not backup and not continuous:
            reason = GRID_BOUND_ONLY
        else:
            reason = "published_limit_comparison"
    review.add("continuous_battery_ac_output", status, reason, facts, limit, requested)
    path_proven = continuous and bool(voltage_path)
    review.add(
        "battery_discharge_path",
        "satisfied" if path_proven else "unresolved",
        "cited_battery_port_and_converter_output"
        if path_proven
        else "battery_continuous_output_ports_and_conversion_require_assessment",
        [*voltage_path, *facts]
        if voltage_path and not backup and limit is not None
        else [],
    )
    return DischargeEvidence(inverter_kw, port_kw, limit, facts)


def assess_backup_runtime(
    review: SelectionChecks,
    backup: BackupDemand | None,
    discharge: DischargeEvidence,
    total: float | None,
    energy_refs: list[dict[str, Any]],
) -> None:
    selection = review.selection
    if backup is not None:
        summary = backup.summary()
        # Reuse the selected assembly's resolved limits. DC usable capacity is
        # an upper bound on AC energy, never a supported duration by itself.
        missing = ["starting_usable_energy_kwh", "documented_backup_discharge_losses"]
        if total is None:
            missing.append("usable_energy_at_selected_voltage_and_assembly")
        if discharge.inverter_kw is None:
            missing.append("backup_ac_active_power_kw")
        if discharge.port_kw is None:
            missing.append("battery_port_discharge_limits")
        if selection.battery_product_id is None:
            missing.append("selected_backup_battery")
        missing.extend(
            str(row["id"])
            for row in cast(list[Object], review.checks)
            if row["status"] == "unresolved" and row["id"] == "battery_discharge_path"
        )
        energy_shortfall = total is not None and total < cast(
            float, summary["ac_load_energy_kwh"]
        )
        power_shortfall = discharge.limit_kw is not None and discharge.limit_kw < cast(
            float, backup.load_kw
        )
        review.add(
            "backup_runtime",
            "violated"
            if energy_shortfall
            or power_shortfall
            or selection.battery_product_id is None
            else "unresolved",
            "backup_demand_exceeds_published_upper_bound"
            if energy_shortfall or power_shortfall
            else "backup_duration_requires_starting_energy_and_documented_losses",
            [*energy_refs, *discharge.facts],
            {
                "usable_energy_kwh": total,
                "backup_active_output_kw": discharge.inverter_kw,
                "discharge_upper_bound_kw": discharge.limit_kw,
            },
            summary,
            missing_facts=missing,
        )
    if selection.operating_mode == "backup":
        review.add(
            "backup_mode",
            "unresolved",
            "mode_ports_transfer_and_continuous_output_require_assessment",
        )
