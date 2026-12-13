"""Interpret recorded discharge checks consistently without changing a saved run."""

from __future__ import annotations

from typing import Any, Literal, cast

from .canonical import Json, Object
from .equipment_fact_resolution import total_terminal_limit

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


def _saved_ceiling(
    row: dict[str, Any], products: dict[tuple[int, str], dict[str, Any]]
) -> dict[str, Any]:
    """Older checklists stopped at the first AC reading.

    Consult only the matching frozen inverter revision. Do not combine battery
    ratings or port-specific constraints without their original selection.
    """
    if _kind(row) != "continuous_battery_ac_output" or row.get("status") != "satisfied":
        return row
    facts = row.get("facts", [])
    ac = continuous_output_kw(facts)
    if ac is None or ac != row.get("actual") or discharge_bound_mode(row) is not None:
        return row
    owners = [
        f["source"]
        for f in facts
        if (f.get("source") or {}).get("figure_key") == CONTINUOUS_AC
    ]
    if len(owners) != 1:
        return {**row, "status": "unresolved", "reason": GRID_BOUND_ONLY}
    owner = owners[0]
    identity = owner.get("product_id"), owner.get("product_revision")
    selected = products.get(identity)
    if not selected:
        return row
    ceiling = ac
    additional = []
    for key in (
        "max_battery_discharge_power_kw",
        "max_battery_terminal_discharge_power_kw",
    ):
        fact = selected.get(key)
        if not fact or any(
            (f.get("source") or {}).get("figure_key") == key for f in facts
        ):
            continue
        source = fact.get("source") or {}
        if (
            source.get("product_id"),
            source.get("product_revision"),
        ) != identity or source.get("figure_key") != key:
            continue
        raw = fact.get("value")
        condition = fact.get("qualifier")
        if not (
            fact.get("shape") == "scalar"
            and fact.get("quantity") == "active_power"
            and fact.get("unit") == "kW"
            and isinstance(raw, (float, int))
            and not isinstance(raw, bool)
            and raw > 0
            and (
                (fact.get("status") == "typed" and not condition)
                or (
                    key == "max_battery_terminal_discharge_power_kw"
                    and fact.get("status") == "conditional"
                    and total_terminal_limit(condition)
                )
            )
        ):
            # Unknown conditions cannot be treated as an unconditional number.
            return {**row, "status": "unresolved", "reason": GRID_BOUND_ONLY}
        if raw < ac:
            ceiling = min(ceiling, raw)
            additional.append(fact)
    if not additional:
        return row
    return {
        **row,
        "status": "unresolved",
        "actual": ceiling,
        "reason": GRID_BOUND_ONLY,
        "facts": [*facts, *additional],
    }


def reviewed_assessment(assessment: Object) -> Object:
    """Withhold unsupported approvals only within the originating unit.

    The saved output already includes applicable stack counts and port limits.
    Never recompute it from individual DC readings or a current product catalog.
    """
    original = cast(list[dict[str, Any]], assessment.get("checks") or [])
    products = {
        (p["product_id"], p["product_revision"]): p.get("facts", {})
        for p in cast(list[dict[str, Any]], assessment.get("selected_products") or [])
        if p.get("product_id") and p.get("product_revision")
    }
    rows = [_saved_ceiling(row, products) for row in original]
    bounded_units = {
        row.get("unit_id") for row in rows if discharge_bound_mode(row) is not None
    }
    changed: list[Json] = list(rows) if rows != original else []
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
