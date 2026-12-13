"""Full-axis response reuse preserves the original physical and storage contracts."""

from __future__ import annotations

from typing import Any, cast
from unittest.mock import patch

import pytest
from pvlib import temperature

from linker_engine.planning.canonical import Object, encode
from linker_engine.planning.direct_beam_visibility import visibility_row
from linker_engine.planning.errors import InvalidInput
from linker_engine.planning.geometric_pv_generation import generate_geometric_pv
from linker_engine.planning.geometric_pv_modules import ModuleFrame, encode_with_modules
from linker_engine.planning.geometric_pv_response import ModuleExposure
from linker_engine.planning.model_numbers import canonical_witness_document

from .test_geometric_pv import policy, scenario
from .test_pv_generation import geometry, parameter_document, weather


def test_identical_modules_share_one_thermal_calculation_with_distinct_records() -> (
    None
):
    geo = geometry()
    geo["arrays"][0].update(rows=1, columns=5, excluded_slots=[])
    with patch.object(temperature, "sapm_cell", wraps=temperature.sapm_cell) as thermal:
        result = generate_geometric_pv(
            geo,
            weather(dni=600),
            scenario(parameter_document()),
            policy(),
            max_weather_rows=10,
        )
    assert thermal.call_count == 1
    document = result.witness()
    assert encode(document) == result.witness_json
    modules = cast(list[Object], document["modules"])
    assert len(modules) == 5
    for index, module in enumerate(modules):
        identifier = f"array:0:{index}"
        assert module == {
            **modules[0],
            "module_id": identifier,
            "module_ids": [identifier],
        }
    array = cast(list[Object], document["arrays"])[0]
    assert array["dc_available_w"] == [
        sum(cast(list[float], module["dc_available_w"])[0] for module in modules)
    ]


@pytest.mark.parametrize("change", ["beam", "status", "delta"])
def test_different_shadow_or_sampling_evidence_never_inherits_previous_module(
    monkeypatch: pytest.MonkeyPatch, change: str
) -> None:
    from linker_engine.planning import geometric_pv_generation

    geo = geometry()
    geo["arrays"][0].update(rows=1, columns=5, excluded_slots=[])
    meteo = weather(dni=600)
    request = scenario(parameter_document())

    def one_change(*args: Any, **kwargs: Any) -> Object:
        record = visibility_row(*args, **kwargs)
        module = cast(list[Object], record["modules"])[2]
        if change == "beam":
            cast(Object, module["fine"])["visible_fraction"] = 0.5
        elif change == "status":
            module["status"] = "test_status"
        else:
            module["observed_absolute_delta"] = 0.125
        return record

    monkeypatch.setattr(geometric_pv_generation, "visibility_row", one_change)
    with patch.object(ModuleExposure, "matches", return_value=False):
        reference = generate_geometric_pv(
            geo, meteo, request, policy(), max_weather_rows=1
        )
    result = generate_geometric_pv(geo, meteo, request, policy(), max_weather_rows=1)
    assert result.witness_json == reference.witness_json
    assert result.profile.values_kw == reference.profile.values_kw


def test_fragments_match_canonical_document_with_exact_watts_and_escaped_ids() -> None:
    value = 17.999999999912345
    identifiers = ["a", '冬"\\\n', "β"]
    document: Object = {
        "inputs": {"x": value},
        "available_ac_w": [value],
        "z": [{"modules": "nested key"}],
    }
    modules: list[Object] = [
        {
            "module_id": identifier,
            "module_ids": [identifier],
            "dc_available_w": [value],
            "irradiance": [value],
            "z": {"module_id": "nested key"},
        }
        for identifier in identifiers
    ]
    expected = canonical_witness_document({**document, "modules": modules})
    frame = ModuleFrame.from_row(expected["modules"][0])
    assert frame
    encoded = encode_with_modules(
        document, [(identifier, frame) for identifier in identifiers]
    )
    assert encoded == encode(expected)
    assert expected["modules"][0]["irradiance"] != [value]
    assert expected["modules"][0]["dc_available_w"] == [value]
    assert encode_with_modules({}, []) == encode({"modules": []})
    with pytest.raises(InvalidInput):
        encode_with_modules({"modules": []}, [])
    with pytest.raises(InvalidInput):
        encode_with_modules(document, [("\ud800", frame)])
    with pytest.raises(InvalidInput):
        ModuleFrame.from_row({**modules[0], "value": float("nan")})
