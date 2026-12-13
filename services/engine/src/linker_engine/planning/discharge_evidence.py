"""Interpret recorded discharge checks consistently without changing a saved run."""

from __future__ import annotations

from typing import Any, Literal, cast

from .canonical import Json, Object

CONTINUOUS_AC = "continuous_battery_discharge_ac_power_kw"
BACKUP_OUTPUTS = ("backup_ac_active_power_kw", "rated_backup_ac_active_power_kw")
GRID_BOUND_ONLY = "maximum_grid_output_is_necessary_bound_only"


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


def _kind(check: dict[str, Any]) -> object:
    return check.get("semantic_id", check.get("id"))


def discharge_bound_mode(
    check: dict[str, Any],
) -> Literal["grid_connected", "backup"] | None:
    if _kind(check) != "continuous_battery_ac_output":
        return None
    reason = check.get("reason")
    facts = check.get("facts", [])
    if reason == "backup_conversion_and_port_limits_not_established" or any(
        (fact.get("source") or {}).get("figure_key") in BACKUP_OUTPUTS for fact in facts
    ):
        return "backup"
    if reason == GRID_BOUND_ONLY:
        return "grid_connected"
    # Older snapshots used the same reason for both ceilings and direct readings.
    if reason == "published_limit_comparison":
        continuous = continuous_output_kw(facts)
        if continuous is None or continuous != check.get("actual"):
            return "grid_connected"
    return None


def reviewed_assessment(assessment: Object) -> Object:
    """Withhold unsupported approvals only within the originating unit.

    The saved output already includes applicable stack counts and port limits.
    Never recompute it from individual DC readings or a current product catalog.
    """
    rows = cast(list[dict[str, Any]], assessment.get("checks") or [])
    bounded_units = {
        row.get("unit_id") for row in rows if discharge_bound_mode(row) is not None
    }
    changed: list[Json] = []
    for index, row in enumerate(rows):
        if row.get("status") != "satisfied":
            continue
        kind = _kind(row)
        if kind == "continuous_battery_ac_output":
            unsupported = discharge_bound_mode(row) is not None
        elif kind == "battery_discharge_path":
            unsupported = row.get("unit_id") in bounded_units or (
                row.get("reason") == "cited_battery_port_and_converter_output"
                and continuous_output_kw(row.get("facts", [])) is None
            )
        else:
            continue
        if unsupported:
            if not changed:
                changed = list(rows)
            changed[index] = {**row, "status": "unresolved"}
    if not changed:
        return assessment
    result: Object = {**assessment, "checks": changed}
    for key in ("overall_status", "equipment_status"):
        if result.get(key) == "satisfied":
            result[key] = "unresolved"
    return result
