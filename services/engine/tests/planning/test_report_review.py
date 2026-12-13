"""Frozen comparisons and reports keep their original computations and evidence."""

import json
from copy import deepcopy
from pathlib import Path

import pytest

from linker_engine.planning.assets import Assets
from linker_engine.planning.canonical import Object, encode
from linker_engine.planning.energy_comparison import (
    EnergyComparisonSide,
    compare_energy_runs,
    numerical_key,
)
from linker_engine.planning.energy_inputs import EnergyInputs
from linker_engine.planning.energy_kernel import EnergyKernel
from linker_engine.planning.energy_service import EnergyService
from linker_engine.planning.equipment_assessment import assess_equipment
from linker_engine.planning.plant_energy_inputs import PlantEnergyInputs
from linker_engine.planning.project_input_contracts import SUPPORTED_INPUT_CONTRACTS
from linker_engine.planning.records import Actor, Run
from linker_engine.planning.report_model import build_report
from linker_engine.planning.workspace import Workspace

from .conftest import FixtureObject, json_object
from .test_brief import incomplete_brief
from .test_energy_kernel import BATTERY, PROVENANCE, TOLERANCE, create_scenario, worker
from .test_equipment import feed as feed
from .test_equipment import inputs


def test_changing_the_controller_withholds_deltas_for_two_saved_runs(
    workspace: Workspace, owner: Actor
) -> None:
    project = create_scenario(workspace, owner)
    brief = incomplete_brief()
    brief["system_scope"] = "storage_only"
    brief["site"].update(country_code="FR", timezone="Europe/Paris")
    kernel = EnergyKernel(workspace, TOLERANCE, max_intervals=10)
    energy = EnergyService(workspace, kernel, max_attempts=1)
    battery = Assets(workspace).add(
        owner,
        project.id,
        encode({**BATTERY, "eta_charge": 1, "eta_discharge": 1}),
        "application/json",
        "battery_parameters_v1",
        {"retention": "permanent", "provenance": PROVENANCE},
        key="controller-fixture",
    )
    original = json_object(project.inputs)["energy_replay"]
    runs = []
    for index, controller in enumerate(
        ("self_consumption_with_reserve_v1", "peak_shaving_with_reserve_v1")
    ):
        scenario: Object = {
            **original,
            "controller": controller,
            "battery_parameters_asset_id": battery.id,
            "initial_inventory": {
                **original["initial_inventory"],
                "initial_unknown_kwh": 2,
            },
            "pv_available_asset_id": None,
            "aux_ac_asset_id": None,
            "aux_ac_kw": 0,
            "terminal_min_kwh": None,
            "schedule": [
                {
                    **original["schedule"][0],
                    "pv_enabled": False,
                    "import_cap_kw": 5,
                    "end_utc": "2024-03-31T00:00:00Z",
                }
            ],
        }
        project = workspace.revise(
            owner,
            project.id,
            project.revision,
            {**project.inputs, "brief": brief, "energy_replay": scenario},
            key=f"controller-{index}",
            input_contract=SUPPORTED_INPUT_CONTRACTS[-1],
        )
        run = energy.evaluate(owner, project.id, project.revision, key=f"run-{index}")
        assert worker(workspace, kernel).run_once()
        assert workspace.run(owner, run.id).state == "succeeded"
        runs.append(run.id)
    comparison = json_object(
        compare_energy_runs(workspace, owner, project.id, runs[0], runs[1])
    )
    grid = next(m for m in comparison["metrics"] if m["id"] == "grid_import")
    assert (grid["baseline"], grid["candidate"]) == (0, 2)
    unmatched = {
        c["id"]: c["status"]
        for c in comparison["conditions"]
        if c["status"] != "matched"
    }
    assert unmatched == {"calculation_method": "different"}
    assert not comparison["conditions_aligned"]
    assert all(m["delta"] is None for m in comparison["metrics"])
    report = build_report(frozen("en", comparison=comparison))
    values = next(s for s in report.sections if s.id == "comparison-values")
    assert any(
        r.label.startswith("Baseline") and "generated PV energy is zero" in r.value
        for r in values.rows
    )
    assert any(
        r.label.startswith("Comparison calculation")
        and "generated PV energy is zero" in r.value
        for r in values.rows
    )


def fixture_run(name: str) -> FixtureObject:
    return json_object(
        json.loads(
            (
                Path(__file__).resolve().parents[4]
                / "apps/planner/tests/fixtures"
                / name
            ).read_text()
        )
    )


def test_admission_budget_changes_do_not_mask_a_different_numerical_method(
    workspace: Workspace,
) -> None:
    fixture = fixture_run("plant-energy-run.json")
    inputs = fixture["project"]["inputs"]
    scenario = PlantEnergyInputs.from_project(inputs)
    bundle = workspace.blobs.put_object(
        {"files": [{"path": "dispatch.py", "sha256": "a" * 64}]}
    )
    result: Object = {"pinned_assets": {"runtime_bundle": bundle}}

    def identity(
        limit: int, *, tolerance: float = 1e-7, controller: str | None = None
    ) -> str:
        saved = deepcopy(fixture["run"])
        context = saved["manifest"]["context"]
        context["parameters"]["max_unit_intervals"] = limit
        context["parameters"]["tolerance"]["absolute_kw"] = tolerance
        if controller is not None:
            context["models"]["controller"] = controller
        return numerical_key(
            workspace, EnergyComparisonSide(Run(**saved), result, inputs, scenario)
        )

    assert identity(5) == identity(10)
    assert identity(5) != identity(5, tolerance=1e-6)
    assert identity(5) != identity(5, controller="proportional_peak_shaving_v1")


def test_a_common_ac_comparison_retains_accounting_and_unknown_algorithms(
    workspace: Workspace,
) -> None:
    fixture = fixture_run("plant-energy-run.json")
    inputs = fixture["project"]["inputs"]
    scenario = PlantEnergyInputs.from_project(inputs)
    bundle = workspace.blobs.put_object({"files": []})
    result: Object = {"pinned_assets": {"runtime_bundle": bundle}}

    def side(changes: FixtureObject) -> EnergyComparisonSide:
        saved = deepcopy(fixture["run"])
        saved["manifest"]["context"]["models"].update(changes)
        return EnergyComparisonSide(Run(**saved), result, inputs, scenario)

    baseline = side({})
    assert baseline.controller_recorded()
    assert not side({"controller": None}).controller_recorded()
    assert not side(
        {"controller": "proportional_peak_shaving_v1"}
    ).controller_recorded()
    original = numerical_key(workspace, baseline, common_ac=True)
    other = fixture_run("dc-plant-energy-run.json")["run"]["manifest"]["context"][
        "models"
    ]
    assert original == numerical_key(workspace, side(other), common_ac=True)
    for change in (
        {"source_accounting": "different"},
        {"unknown_numerical_model": "v2"},
        {"controller": "proportional_peak_shaving_v1"},
    ):
        assert original != numerical_key(workspace, side(change), common_ac=True)


def test_cross_coupling_matches_self_consumption_but_not_peak_shaving(
    workspace: Workspace,
) -> None:
    bundle = workspace.blobs.put_object({"files": []})
    result: Object = {"pinned_assets": {"runtime_bundle": bundle}}
    saved = fixture_run("dc-energy-run.json")["run"]
    shared = fixture_run("energy-inputs.json")
    shared["schedule"][0].update(import_cap_kw=5, end_utc="2024-03-31T00:00:00Z")
    shared["initial_inventory"]["initial_unknown_kwh"] = 2

    def key(*, dc: bool = False, peak: bool = False) -> str:
        record = deepcopy(saved)
        replay = deepcopy(shared)
        if dc:
            replay.update(coupling="shared_dc", pv_converter_id="pv", aux_dc_kw=0)
        else:
            if peak:
                replay["controller"] = "peak_shaving_with_reserve_v1"
            context = record["manifest"]["context"]
            context["models"] = {
                **EnergyKernel.models,
                "controller": replay["controller"],
            }
            context["parameters"]["kind"] = EnergyKernel.kind
        project: Object = {"energy_replay": replay}
        scenario = EnergyInputs.from_project(project)
        side = EnergyComparisonSide(Run(**record), result, project, scenario)
        assert side.controller_recorded()
        return numerical_key(workspace, side, common_ac=True)

    assert key(dc=True) == key()
    assert key(dc=True) != key(peak=True)


def frozen(locale: str, **details: FixtureObject) -> Object:
    return {
        "project_id": "a" * 32,
        "revision": 5,
        "input_sha256": "f" * 64,
        "source_runs": [],
        "title": "Configuration",
        "locale": locale,
        "generated_at": "2026-12-13T00:00:00Z",
        **details,
    }


@pytest.fixture
def missing_accessory(feed: FixtureObject) -> FixtureObject:
    source = inputs(feed, 3)
    selection = source["equipment_selection"]
    selection["accessory_product_ids"] = []
    del selection["product_revisions"]["2092"]
    assessed = assess_equipment(
        source, {"products": feed["products"], "compatibility": feed["compatibility"]}
    )
    return {
        "equipment": assessed,
        "energy_equipment": {"selection": selection, "assessment": assessed},
    }


@pytest.mark.parametrize(
    ("locale", "title", "required"),
    [
        ("en", "Required accessory", "Requirement"),
        ("de", "Erforderliches Zubehör", "Anforderung"),
    ],
)
def test_missing_model_is_named_as_a_requirement_without_claiming_it_was_selected(
    missing_accessory: FixtureObject, locale: str, title: str, required: str
) -> None:
    source = frozen(locale, **missing_accessory)
    snapshot = deepcopy(source)
    report = build_report(source)
    section = next(s for s in report.sections if s.title == title)
    assert [(r.label, r.value) for r in section.rows if "BC2" in r.value] == [
        (required, "SAJ BC2-HV1")
    ]
    linked = next(s for s in report.sections if s.id == "energy-equipment")
    assert linked.table
    accessory = next(r for r in linked.table.rows if r[0] == title)
    assert accessory[2:] == ["—", "SAJ BC2-HV1"]
    assert not any("BC2" in r.value for r in linked.rows)
    assert source == snapshot


@pytest.mark.parametrize(
    ("locale", "port", "temperature"),
    [
        ("en", "Selected battery port", "Battery temperature for this scenario"),
        ("de", "Gewählter Batterieanschluss", "Batterietemperatur im Szenario"),
    ],
)
def test_plant_keeps_the_declared_battery_port_and_temperature_with_their_unit(
    locale: str, port: str, temperature: str
) -> None:
    fixture = fixture_run("dc-plant-energy-run.json")
    energy = fixture["run"]["result"]
    sources = energy["parameter_sources"]
    for unit in sources["units"]:
        losses = sources["pool"][unit["parameter_sha256"]]["loss_scenario"]
        if unit["unit_id"] == "a":
            losses.update(battery_temperature_c=-12, battery_port_id="BAT1")
        else:
            losses.pop("battery_temperature_c", None)
            losses.pop("battery_port_id", None)
    source = frozen(
        locale,
        energy=energy,
        energy_scenario=fixture["project"]["inputs"]["energy_plant"],
    )
    snapshot = deepcopy(source)
    report = build_report(source)
    groups = {
        s.paragraphs[0]: {r.label: r.value for r in s.rows}
        for s in report.sections
        if s.id.startswith("energy-parameters-")
    }
    assert groups["A"][temperature] == "-12 °C"
    assert groups["A"][port] == "BAT1"
    assert temperature not in groups["B"] and port not in groups["B"]
    assert source == snapshot


@pytest.mark.parametrize(
    ("locale", "critical", "zero_load", "zero_pv"),
    [
        (
            "en",
            "critical-load periods",
            "gross demand is zero",
            "generated PV energy is zero",
        ),
        ("de", "kritischer Last", "Gesamtbedarf von null", "keine PV-Energie erzeugt"),
    ],
)
def test_undefined_ratios_explain_different_denominators_without_changing_zero_results(
    locale: str, critical: str, zero_load: str, zero_pv: str
) -> None:
    def report_values(scope: str, reason: str | None) -> list[str]:
        metrics = {
            "load_measurement_scope": scope,
            "solar_autarky": {
                "value": 0 if reason is None else None,
                "undefined_reason": reason,
            },
            "pv_input_self_use": {
                "value": None,
                "undefined_reason": "pv_generation_is_zero",
            },
        }
        report = build_report(
            frozen(
                locale,
                energy={
                    "kind": "single_ac_energy_replay_v1",
                    "interval_count": 1,
                    "metrics": metrics,
                },
            )
        )
        return [r.value for s in report.sections if s.id == "energy" for r in s.rows]

    limited = report_values(
        "critical_load", "requested_load_scope_is_not_whole_site_gross"
    )
    assert any(critical in value for value in limited)
    assert any(zero_pv in value for value in limited)
    assert not any(zero_load in value for value in limited)
    assert any(
        zero_load in value
        for value in report_values("gross_load", "gross_load_is_zero")
    )
    assert "0 %" in report_values("gross_load", None)


@pytest.mark.parametrize(
    ("locale", "title", "pending", "caution"),
    [
        (
            "en",
            "Continuous AC discharge power",
            "Further checks required",
            "does not establish continuous battery output",
        ),
        (
            "de",
            "AC-Dauerleistung bei Entladung",
            "Weitere Prüfung erforderlich",
            "weist keine Dauerentladeleistung der Batterie nach",
        ),
    ],
)
def test_nominal_inverter_output_is_only_a_bound_in_both_report_views(
    missing_accessory: FixtureObject,
    locale: str,
    title: str,
    pending: str,
    caution: str,
) -> None:
    source = frozen(locale, **missing_accessory)
    snapshot = deepcopy(source)
    check = next(
        c
        for c in missing_accessory["equipment"]["checks"]
        if c["id"] == "continuous_battery_ac_output"
    )
    assert check["status"] == "satisfied" and check["actual"] == 10
    assert [f["source"]["figure_key"] for f in check["facts"]] == [
        "ac_output_kw_nominal"
    ]
    report = build_report(source)
    main = next(s for s in report.sections if s.title == title)
    assert [r.value for r in main.rows[:3]] == [pending, "≤ 10 kW", "5 kW"]
    assert any(r.href and r.value == "10000 W" for r in main.rows)
    linked = next(s for s in report.sections if s.id == "energy-equipment")
    assert linked.table
    assert next(r for r in linked.table.rows if r[0] == title) == [
        title,
        pending,
        "≤ 10 kW",
        "5 kW",
    ]
    for section in (main, linked):
        assert any(caution in p for p in section.paragraphs)
    assert source == snapshot


def test_explicit_continuous_evidence_and_an_actual_violation_are_preserved(
    feed: FixtureObject,
) -> None:
    inverter = next(p for p in feed["products"] if p["canonical_product_id"] == 4107)
    figures = inverter["figures"]
    figures["continuous_battery_discharge_ac_power_kw"] = {
        "value": "6",
        "unit": "kW",
        "citation": figures["ac_output_kw_nominal"]["citation"],
    }
    for requested, expected in [
        (5, "Checked requirements met"),
        (8, "Requirements not met"),
    ]:
        values = inputs(feed, 3)
        values["equipment_selection"]["required_discharge_ac_kw"] = requested
        assessment = assess_equipment(
            values,
            {"products": feed["products"], "compatibility": feed["compatibility"]},
        )
        report = build_report(frozen("en", equipment=assessment))
        check = next(
            s for s in report.sections if s.title == "Continuous AC discharge power"
        )
        assert [r.value for r in check.rows[:3]] == [
            expected,
            "6 kW",
            f"{requested} kW",
        ]


def test_contradictory_accessory_lines_cannot_supply_an_invented_model(
    missing_accessory: FixtureObject,
) -> None:
    items = missing_accessory["energy_equipment"]["assessment"][
        "provisional_bill_of_materials"
    ]
    required = next(i for i in items if i["product_id"] == 2092)
    items.append({**required, "model": "Contradiction"})
    report = build_report(frozen("en", **missing_accessory))
    linked = next(s for s in report.sections if s.id == "energy-equipment")
    assert linked.table
    assert next(r for r in linked.table.rows if r[0] == "Required accessory")[2:] == [
        "—",
        "—",
    ]
