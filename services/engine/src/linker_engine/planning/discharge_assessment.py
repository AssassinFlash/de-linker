"""Qualify continuous battery discharge from cited limits at the selected ports."""

from __future__ import annotations

from dataclasses import dataclass, field
from typing import Any, cast

from .backup_demand import BackupDemand
from .canonical import Object
from .converter_assessment import ConverterResult
from .discharge_evidence import (
    BACKUP_OUTPUTS,
    CONTINUOUS_AC,
    GRID_BOUND_ONLY,
    continuous_output_kw,
)
from .selection_checks import SelectionChecks


@dataclass(frozen=True)
class DischargeEvidence:
    inverter_kw: float | None = None
    port_kw: float | None = None
    limit_kw: float | None = None
    facts: list[dict[str, Any]] = field(default_factory=list)


@dataclass
class _PowerLimits:
    kw: float | None = None
    facts: list[dict[str, Any]] = field(default_factory=list)
    unresolved: bool = False

    def include(self, value: float | None, facts: list[dict[str, Any]]) -> None:
        self.facts.extend(facts)
        if value is not None:
            self.kw = min(self.kw, value) if self.kw is not None else value
        elif facts:
            self.unresolved = True


def _discharge_value(fact: dict[str, Any]) -> float | None:
    if fact["status"] != "typed":
        return None
    value = fact["value"]
    if fact["shape"] == "scalar":
        return float(value)
    if (
        fact["shape"] == "ordered_values"
        and isinstance(value, list)
        and len(value) == 2
        and isinstance(value[1], dict)
        and value[1].get("shape") == "scalar"
    ):
        return float(value[1]["value"])
    return None


def _battery_power(review: SelectionChecks, battery_id: int) -> _PowerLimits:
    bank = _PowerLimits()
    for key in ("system_rated_dc_power_w", "system_rated_dc_power_kw", "rated_power_w"):
        value, refs = review.number(
            battery_id, key, "active_power", "bank_rated_dc_power"
        )
        # An unscoped generic product rating cannot describe the selected bank.
        if key != "rated_power_w" or value is not None:
            bank.include(value, refs)
    for key in (
        "max_input_output_power_kw",
        "max_charging_discharging_power_kw",
        "max_charge_discharge_power_kw",
    ):
        fact = review.fact(battery_id, key, "active_power")
        if fact is not None:
            bank.include(_discharge_value(fact), [fact])
    return bank


def _inverter_power(
    review: SelectionChecks, converter: ConverterResult
) -> _PowerLimits:
    inverter = review.selection.inverter_product_id
    backup = review.selection.operating_mode == "backup"
    limits = _PowerLimits()
    keys = (
        BACKUP_OUTPUTS if backup else (CONTINUOUS_AC, "max_battery_discharge_power_kw")
    )
    for key in keys:
        limits.include(*review.number(inverter, key, "active_power"))
    if not backup:
        if not limits.facts or (
            limits.kw is not None
            and converter.power is not None
            and converter.power < limits.kw
        ):
            limits.include(converter.power, converter.references)
        if (
            converter.grid_ceiling_kw is not None
            and limits.kw is not None
            and converter.grid_ceiling_kw < limits.kw
        ):
            limits.include(converter.grid_ceiling_kw, converter.grid_references)
    return limits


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
    limits = _inverter_power(review, converter)
    inverter_kw = limits.kw
    continuous_kw = continuous_output_kw(limits.facts)
    stacks = selection.parallel_stacks
    if stacks is not None:
        bank = _battery_power(review, battery_id)
        limits.include(bank.kw * stacks if bank.kw is not None else None, bank.facts)
        limits.unresolved |= bank.unresolved
    port_kw, port_refs = review.number(
        selection.inverter_product_id,
        "max_battery_terminal_discharge_power_kw",
        "active_power",
        "battery_terminal_power",
    )
    limits.include(port_kw, port_refs)
    facts, limit = limits.facts, limits.kw
    # A tighter ceiling can rule a demand out. It never proves continuous AC.
    continuous = (
        not backup
        and continuous_kw is not None
        and continuous_kw == limit
        and not limits.unresolved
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
