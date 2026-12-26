"""Resolve array ratings for equipment sizing independently of generation profiles."""

from __future__ import annotations

import math
from typing import Literal, cast

from .canonical import Json, Object
from .energy_inputs import project_coupling
from .geometry import panel_poses, read_geometry
from .pvgis_known_inputs import MODEL as KNOWN_MODEL


def apply_comparison_capacity(inputs: Object) -> None:
    """Set capacity on the run-owned declarations, leaving the saved project intact."""
    if shared_dc(inputs):
        # Only the declared DC hardware demand belongs to these converters.
        return
    source = project_capacity_source(inputs)
    if source is None:
        return
    power = (
        known_capacity(
            inputs.get("pvgis_reference_setup", inputs.get("pvgis_reference"))
        )
        if source == "known_arrays"
        else roof_power(inputs)
    )
    plant = inputs.get("equipment_plant_setup")
    demand = (
        plant.get("requirements")
        if isinstance(plant, dict)
        else inputs.get("equipment_setup")
    )
    if power and isinstance(demand, dict):
        demand["pv_dc_kw"] = power


def project_capacity_source(inputs: Object) -> Literal["known_arrays", "roof"] | None:
    brief = inputs.get("brief")
    if not isinstance(brief, dict) or brief.get("system_scope") not in (
        "new_pv_storage",
        "pv_only",
    ):
        return None
    setup = inputs.get("pvgis_reference_setup", inputs.get("pvgis_reference"))
    return "known_arrays" if is_known(setup) else "roof"


def shared_dc(inputs: Object) -> bool:
    return project_coupling(inputs) in ("shared_dc", "plant_shared_dc")


def is_known(setup: Json) -> bool:
    return isinstance(setup, dict) and setup.get("model") == KNOWN_MODEL


def known_capacity(setup: Json) -> float:
    arrays = setup.get("arrays") if isinstance(setup, dict) else None
    if not isinstance(arrays, list) or not arrays:
        return 0
    powers = [a.get("peak_power_kwp") if isinstance(a, dict) else None for a in arrays]
    if any(
        type(power) not in (int, float)
        or not math.isfinite(cast(float, power))
        or cast(float, power) <= 0
        for power in powers
    ):
        return 0
    return math.fsum(cast(list[float], powers))


def roof_power(inputs: Object) -> float:
    if "geometry" not in inputs:
        return 0
    return math.fsum(
        pose.stc_power_w / 1000
        for pose in panel_poses(read_geometry(inputs["geometry"]))
        if pose.included
    )
