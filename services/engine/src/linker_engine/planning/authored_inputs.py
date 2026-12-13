"""Normalize editable inputs independently of assessment or job execution."""

from __future__ import annotations

from .canonical import Json, Object, decode_object, encode
from .errors import InvalidInput


def object_value(value: Json, name: str) -> Object:
    if not isinstance(value, dict):
        raise InvalidInput(f"{name} requires an object")
    return value


def normalize_authored_inputs(inputs: Object) -> Object:
    """Drop only the execution projections this command owns."""
    result = decode_object(encode(inputs))
    result.pop("energy_replay", None)
    result.pop("energy_plant", None)
    scenario = result.get("energy_scenario")
    if isinstance(scenario, dict):
        scenario.pop("battery_binding", None)
    plant = result.get("energy_plant_setup")
    if isinstance(plant, dict):
        units = plant.get("units")
        if isinstance(units, list):
            for unit in units:
                settings = unit.get("settings") if isinstance(unit, dict) else None
                if isinstance(settings, dict):
                    settings.pop("battery_binding", None)
    return result


def electrical_project_inputs(inputs: Object) -> Object:
    """Exact saved single-inverter selection and wiring, not caller assertions."""
    return {
        key: inputs.get(key)
        for key in (
            "equipment_selection",
            "pv_string_plan",
            "equipment_plant",
            "pv_plant_string_plan",
        )
    }
