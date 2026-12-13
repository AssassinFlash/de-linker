"""Assess converter output, grid phase and PV input limits from cited facts."""

from __future__ import annotations

from dataclasses import dataclass
from typing import Any, cast

from .canonical import Json, Object
from .selection_checks import SelectionChecks

# Nominal active AC output figures, tried in this order at the cited boundary.
AC_OUTPUT_KEYS = (
    "ac_output_kw_nominal",
    "ac_output_w_nominal",
    "rated_ac_power_kw",
    "nominal_ac_power_kw",
    "rated_ac_power",
    "rated_power_kw",
    "power_kw",
)


@dataclass(frozen=True)
class ConverterResult:
    power: float | None
    references: list[dict[str, Any]]
    pv_electrical: Object | None
    grid_ceiling_kw: float | None
    grid_references: list[dict[str, Any]]


def assess_converter(
    review: SelectionChecks, inputs: Object, pv_module_scope: set[str] | None
) -> ConverterResult:
    basis = review.evidence.basis
    products = review.evidence.products
    selection = review.selection
    pv_electrical: Object | None = None
    inverter = products[selection.inverter_product_id]
    converter_power: float | None = None
    converter_refs: list[dict[str, Any]] = []
    for ac_key in AC_OUTPUT_KEYS:
        converter_power, converter_refs = review.number(
            selection.inverter_product_id,
            ac_key,
            "active_power",
            "nominal_ac_output",
        )
        if converter_power is not None or converter_refs:
            break
    review.add(
        "converter_identity",
        "satisfied"
        if converter_power is not None and converter_power > 0
        else "unresolved",
        "cited_nominal_active_ac_output_required",
        converter_refs,
        converter_power,
    )
    ceiling: float | None = None
    ceiling_refs: list[dict[str, Any]] = []
    if (
        selection.operating_mode == "grid_connected"
        and selection.required_discharge_ac_kw is not None
        and selection.required_discharge_ac_kw > 0
    ):
        ceilings: list[float] = []
        for key in ("ac_output_kw_max", "max_apparent_power_kva"):
            value, refs = review.number(
                selection.inverter_product_id,
                key,
                ("active_power", "apparent_power"),
                "grid_output_ceiling",
            )
            if value is not None:
                ceilings.append(value)
                ceiling_refs.extend(refs)
        if ceilings:
            # |P| <= S: a cited maximum apparent output gives a necessary
            # active-power upper bound, never continuous battery capability.
            # Retain the original quantity/unit in every bound source fact.
            ceiling = min(ceilings)
            review.checks.append(
                {
                    "id": "grid_output_ceiling",
                    "status": "satisfied"
                    if selection.required_discharge_ac_kw <= ceiling
                    else "violated",
                    "reason": "maximum_grid_output_is_necessary_bound_only",
                    "facts": cast(list[Json], ceiling_refs),
                    "actual": ceiling,
                    "required": selection.required_discharge_ac_kw,
                    "unit": "kW",
                    "calculation": {
                        "relation": "abs(P)<=S",
                        "role": "necessary_upper_bound_only",
                    },
                }
            )
    phase = inverter["phase"]
    review.add(
        "grid_phase",
        "unresolved"
        if selection.grid_phase is None or phase == "unknown"
        else "satisfied"
        if selection.grid_phase == phase
        else "violated",
        "woocommerce_phase_attribute",
        actual=phase,
        required=selection.grid_phase,
    )
    if selection.pv_dc_kw is not None:
        pv_key = (
            "max_pv_input_power_w"
            if review.fact(
                selection.inverter_product_id,
                "max_pv_input_power_w",
                ("pv_nameplate_power", "active_power"),
            )
            is not None
            or review.fact(selection.inverter_product_id, "max_pv_array_power") is None
            else "max_pv_array_power"
        )
        review.limit(
            "pv_dc_input",
            selection.pv_dc_kw,
            selection.inverter_product_id,
            pv_key,
            ("pv_nameplate_power", "active_power"),
            "pv_nameplate_limit",
        )
    if inputs.get("pv_string_plan") is not None and "pv_module_inputs" in basis:
        from .pv_string_assessment import assess_pv_strings

        pv_electrical = assess_pv_strings(inputs, basis, module_scope=pv_module_scope)
        review.checks.extend(cast(list[Json], pv_electrical["checks"]))
    elif selection.pv_dc_kw is not None:
        if selection.pv_dc_kw == 0:
            review.add(
                "pv_electrical_topology",
                "satisfied",
                "no_pv_dc_input_requested",
                actual=0,
                required=0,
            )
        else:
            mppt_count, mppt_refs = review.number(
                selection.inverter_product_id, "n_mppt", "count"
            )
            mppt_window = review.fact(
                selection.inverter_product_id, "mppt_voltage_range_v", "voltage"
            )
            max_pv_v, max_pv_v_refs = review.number(
                selection.inverter_product_id, "max_pv_input_v", "voltage"
            )
            window_valid = (
                mppt_window is not None
                and mppt_window["status"] == "typed"
                and mppt_window["shape"] == "interval"
                and 0 < mppt_window["value"][0] < mppt_window["value"][1]
                and (max_pv_v is None or max_pv_v >= mppt_window["value"][1])
            )
            topology_refs = [
                *mppt_refs,
                *([mppt_window] if mppt_window is not None else []),
                *max_pv_v_refs,
            ]
            if mppt_count is not None and mppt_count >= 1 and window_valid:
                review.add(
                    "pv_electrical_topology",
                    "satisfied",
                    "cited_mppt_inputs_and_voltage_window",
                    topology_refs,
                    actual=int(mppt_count),
                )
            else:
                review.add(
                    "pv_electrical_topology",
                    "unresolved",
                    "string_ports_voltage_current_and_temperature_require_assessment",
                    topology_refs,
                )

    return ConverterResult(
        converter_power, converter_refs, pv_electrical, ceiling, ceiling_refs
    )
