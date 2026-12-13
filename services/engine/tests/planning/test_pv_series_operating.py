"""Actual cited module fit with independent forward-string reference cases."""

from __future__ import annotations

import json
import math
from pathlib import Path
from typing import Any, cast

import numpy as np
import pytest
from conftest import SHIPPED_COMPATIBILITY, publication_feed
from pvlib import pvsystem
from scipy.optimize import minimize_scalar  # type: ignore[import-untyped]

from linker_engine.planning.canonical import Json, Object
from linker_engine.planning.declared_module import electrical_facts
from linker_engine.planning.errors import InvalidInput
from linker_engine.planning.geometry_documents import ModuleSpec
from linker_engine.planning.pv_iv_model import derive_iv_model, model_point
from linker_engine.planning.pv_series_operating import (
    SeriesBatch,
    series_operating_point,
)

from .panel_fixture import panel_basis, panel_parameters


def test_series_solves_once_per_distinct_condition_in_module_order(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    facts = electrical_facts(
        ModuleSpec.read(panel_parameters(electrical=True)["specification"])
    )
    params = cast(dict[str, Any], derive_iv_model(facts)["parameters"])
    original = pvsystem.calcparams_desoto
    calls = 0

    def counted(*args: Any, **kwargs: Any) -> Any:
        nonlocal calls
        calls += 1
        return original(*args, **kwargs)

    monkeypatch.setattr(pvsystem, "calcparams_desoto", counted)
    clear = np.array([1000.0, 800.0, 0.0])
    cooler = np.array([25.0, 22.0, 25.0])
    shaded = np.array([850.0, 500.0, 0.0])
    actual = series_operating_point(
        [
            (clear, cooler),
            (shaded, cooler),
            (clear.copy(), cooler.copy()),
            (clear, cooler + 1),
        ],
        params,
        (1.0, 1000.0),
        100.0,
    )
    assert calls == 3
    assert actual.dc_w[0] > 0 and actual.dc_w[1] > 0 and actual.dc_w[2] == 0

    # A repeated module still contributes its full voltage in its original slot.
    def expected_voltage(g: float, t: float) -> float:
        return float(
            pvsystem.v_from_i(
                actual.current_a[0], *original(g, t, **params), method="lambertw"
            )
        )

    assert actual.voltage_v[0] == pytest.approx(
        2 * expected_voltage(1000, 25)
        + expected_voltage(850, 25)
        + expected_voltage(1000, 26)
    )


def test_batch_shares_only_exact_adjacent_strings_with_the_same_bounds(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    from linker_engine.planning import pv_series_operating

    facts = electrical_facts(
        ModuleSpec.read(panel_parameters(electrical=True)["specification"])
    )
    params = cast(Object, derive_iv_model(facts)["parameters"])
    original = pv_series_operating.series_operating_point
    calls = 0

    def counted(*args: Any, **kwargs: Any) -> pv_series_operating.StringOperatingSeries:
        nonlocal calls
        calls += 1
        return original(*args, **kwargs)

    monkeypatch.setattr(pv_series_operating, "series_operating_point", counted)
    batch = SeriesBatch(params)
    g = np.array([1000.0, 800.0])
    t = np.array([25.0, 25.0])
    first = batch.solve([(g, t)], (1.0, 1000.0), 100.0)
    first.dc_w[:] = 0
    again = batch.solve([(g.copy(), t.copy())], (1.0, 1000.0), 100.0)
    assert calls == 1 and np.all(again.dc_w > 0)
    capped = batch.solve([(g, t)], (1.0, 1000.0), 2.0)
    assert calls == 2 and np.all(capped.current_a <= 2.0)
    assert np.all(batch.solve([(g, t)], (90.0, 1000.0), 2.0).dc_w == 0)
    assert calls == 3
    g[0] = 0.0
    batch.solve([(g, t)], (90.0, 1000.0), 2.0)
    assert calls == 4
    with pytest.raises(InvalidInput):
        batch.solve([(g.reshape(2, 1), t)], (90.0, 1000.0), 2.0)


@pytest.mark.parametrize("technology", ["monocrystalline", "polycrystalline", None])
def test_panel_cell_choices_resolve_the_operating_model(technology: str | None) -> None:
    specification = panel_parameters(electrical=True)["specification"]
    specification["electrical"]["cell_technology"] = technology
    model = derive_iv_model(electrical_facts(ModuleSpec.read(specification)))
    assert model["status"] == ("available" if technology else "unavailable")
    if technology is None:
        assert model["reason"] == "crystalline_module_basis_missing"


def test_fitted_module_series_conditions_follow_the_common_current() -> None:
    facts = electrical_facts(
        ModuleSpec.read(panel_parameters(electrical=True)["specification"])
    )
    model = derive_iv_model(facts)
    assert model["status"] == "available"
    params = cast(dict[str, Any], model["parameters"])
    first = (np.array([1000.0, 1000.0, 0.0]), np.array([25.0, 25.0, 25.0]))
    second = (np.array([1000.0, 300.0, 800.0]), np.array([25.0, 25.0, 25.0]))
    actual = series_operating_point([first, second], params, (1.0, 1000.0), 100.0)
    reference = model_point(cast(Object, params), 1000, 25)
    assert actual.dc_w[0] == pytest.approx(2 * cast(float, reference["p_mp"]), rel=1e-8)
    assert actual.voltage_v[0] == pytest.approx(
        2 * cast(float, reference["v_mp"]), rel=1e-7
    )
    assert actual.current_a[0] == pytest.approx(reference["i_mp"], rel=1e-7)
    assert actual.dc_w[2] == 0
    one = [pvsystem.calcparams_desoto(g, 25, **params) for g in (1000.0, 300.0)]
    high = min(float(pvsystem.i_from_v(0, *p, method="lambertw")) for p in one)

    def watts(i: float) -> float:
        return i * sum(float(pvsystem.v_from_i(i, *p, method="lambertw")) for p in one)

    independently = minimize_scalar(
        lambda i: -watts(i), bounds=(0.0, high), method="bounded"
    )
    assert independently.success
    assert actual.dc_w[1] == pytest.approx(-independently.fun, rel=1e-8)
    independent_sum = sum(
        cast(float, model_point(cast(Object, params), g, 25)["p_mp"])
        for g in (1000.0, 300.0)
    )
    assert 0 < actual.dc_w[1] < independent_sum
    capped = series_operating_point([first, second], params, (1.0, 1000.0), 2.0)
    assert capped.current_a[0] <= 2
    assert capped.dc_w[0] < actual.dc_w[0]
    outside = series_operating_point([first, second], params, (200.0, 1000.0), 100.0)
    assert outside.dc_w[0] == 0


@pytest.mark.parametrize("pitched", [False, True])
def test_real_roof_irradiance_flows_through_the_selected_woo_string(
    monkeypatch: pytest.MonkeyPatch,
    pitched: bool,
) -> None:
    from dataclasses import replace
    from datetime import timedelta

    from linker_engine.planning import geometric_pv_generation
    from linker_engine.planning.canonical import encode
    from linker_engine.planning.direct_beam_index import DirectBeamIndex, PlaneClearance
    from linker_engine.planning.geometric_pv_generation import generate_geometric_pv
    from linker_engine.planning.geometric_pv_inputs import (
        ELECTRICAL_V3,
        MODEL_V3,
        POLICY_V2,
        GeometricPvInputs,
        GeometricPvLimits,
    )
    from linker_engine.planning.geometry import panel_poses, read_geometry
    from linker_engine.planning.model_numbers import canonical_witness_document

    from .test_geometric_pv import perez_parameters
    from .test_pv_generation import geometry, weather

    raw = json.loads((Path(__file__).parents[1] / "fixtures/feed.json").read_text())
    feed = publication_feed(raw, json.loads(SHIPPED_COMPATIBILITY.read_text()))
    template = panel_parameters(electrical=True)
    geo = geometry()
    if pitched:
        geo["roofs"][0]["v_axis_enu"] = [
            0,
            math.cos(math.pi / 6),
            math.sin(math.pi / 6),
        ]
    geo["module_specs"] = [{**cast(Object, template["specification"]), "id": "module"}]
    geo["arrays"][0].update(rows=1, columns=6, excluded_slots=[])
    ids: list[Json] = [p.id for p in panel_poses(read_geometry(geo)) if p.included]
    inverter = next(item for item in feed["products"] if item["id"] == 4107)
    selection: Object = {
        "schema_version": 1,
        "inverter_product_id": 4107,
        "battery_product_id": None,
        "modules_per_stack": None,
        "parallel_stacks": None,
        "accessory_product_ids": [],
        "grid_phase": 3,
        "operating_mode": "grid_connected",
        "pv_dc_kw": 2.76,
        "required_usable_kwh": None,
        "required_discharge_ac_kw": None,
        "product_revisions": {"4107": inverter["product_revision"]},
    }
    wiring: Object = {
        "schema_version": 1,
        "inverter_product_id": 4107,
        "minimum_ambient_c": None,
        "temperature_source": None,
        "strings": [{"id": "s1", "mppt": 1, "input": 1, "module_ids": ids}],
    }
    par = perez_parameters()
    par["modules"] = [
        {**cast(Object, template["parameters"]), "module_spec_id": "module"}
    ]
    par["converters"][0]["input_assumption"] = (
        "one_string_per_tracker_independent_mpp_sum"
    )
    request = GeometricPvInputs.read(
        {
            "schema_version": 1,
            "model": MODEL_V3,
            "weather_asset_id": "a" * 32,
            "sampling": {"coarse_cells_per_edge": 1, "fine_cells_per_edge": 2},
            "diffuse_policy": POLICY_V2,
            "thermal_policy": "sapm_from_module_mean_poa_v1",
            "electrical_policy": ELECTRICAL_V3,
            "parameters": par,
        }
    )
    basis = {
        "products": feed["products"],
        "pv_module_inputs": panel_basis(),
    }
    limits = GeometricPvLimits(
        max_module_steps=20,
        max_samples=1000,
        max_ray_face_checks=100000,
        max_bounds_checks=100000,
        index_leaf_size=2,
    )
    first = weather()
    point = first.points[0]
    second = replace(
        point,
        interval=replace(
            point.interval,
            start=point.interval.end,
            end=point.interval.end + timedelta(hours=1),
        ),
        source_label_utc=point.source_label_utc + timedelta(hours=1),
        irradiance_at_utc=point.irradiance_at_utc + timedelta(hours=1),
    )
    meteo = replace(first, points=(point, second))
    with monkeypatch.context() as old:
        old.setattr(DirectBeamIndex, "upward_clearance", lambda *_a, **_k: None)
        old.setattr(PlaneClearance, "from_scene", lambda *_a, **_k: None)
        old.setattr(
            geometric_pv_generation,
            "canonical_witness_in_place",
            lambda value, **_kwargs: canonical_witness_document(value),
        )
        baseline = generate_geometric_pv(
            geo,
            meteo,
            request,
            limits,
            max_weather_rows=10,
            electrical_inputs={
                "equipment_selection": selection,
                "pv_string_plan": wiring,
            },
            electrical_basis=basis,
        )
    result = generate_geometric_pv(
        geo,
        meteo,
        request,
        limits,
        max_weather_rows=10,
        electrical_inputs={"equipment_selection": selection, "pv_string_plan": wiring},
        electrical_basis=basis,
    )
    witness = result.witness()
    baseline_witness = baseline.witness()
    cast(dict[str, Any], cast(dict[str, Any], witness["inputs"])["work"]).pop(
        "bounds_checks"
    )
    cast(dict[str, Any], cast(dict[str, Any], baseline_witness["inputs"])["work"]).pop(
        "bounds_checks"
    )
    cast(dict[str, Any], cast(dict[str, Any], witness["inputs"])["work"]).pop(
        "ray_face_checks"
    )
    cast(dict[str, Any], cast(dict[str, Any], baseline_witness["inputs"])["work"]).pop(
        "ray_face_checks"
    )
    assert witness == baseline_witness
    assert encode(witness) == encode(baseline_witness)
    assert result.profile.values_kw == baseline.profile.values_kw
    assert witness["kind"] == MODEL_V3
    string = cast(list[dict[str, Any]], witness["strings"])[0]
    assert string["module_ids"] == ids
    assert 180 <= string["voltage_v"][0] <= 900
    assert string["dc_available_w"][0] > 0
    assert result.profile.values_kw[0] > 0
    assert "cell_substring_bypass_diode_and_reverse_breakdown" in cast(
        list[str], cast(Object, witness["inputs"])["not_assessed"]
    )
