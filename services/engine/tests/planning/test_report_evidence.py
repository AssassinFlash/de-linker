"""A reader can trace observations back to the actual string and cited source."""

import json
from copy import deepcopy
from pathlib import Path
from typing import cast

import pytest

from linker_engine.engine import Engine
from linker_engine.planning.canonical import Object
from linker_engine.planning.energy_comparison import EnergyComparisonSide, numerical_key
from linker_engine.planning.equipment_assessment import assess_equipment
from linker_engine.planning.geometry import panel_poses, read_geometry
from linker_engine.planning.plant_assessment import assess_plant
from linker_engine.planning.plant_energy_inputs import PlantEnergyInputs
from linker_engine.planning.project_materials import project_materials
from linker_engine.planning.records import Run
from linker_engine.planning.report_model import build_report
from linker_engine.planning.workspace import Workspace

from .conftest import FixtureObject, json_object
from .panel_fixture import panel_basis, panel_parameters
from .test_equipment import feed as feed
from .test_equipment import inputs, plant_inputs
from .test_project_materials import _source_data
from .test_pv_generation import geometry


@pytest.fixture
def plant_source(feed: FixtureObject, engine: Engine) -> Object:
    layout = geometry()
    spec = panel_parameters(electrical=True)["specification"]
    layout["module_specs"] = [{**spec, "id": "module"}]
    layout["arrays"][0].update(rows=2, columns=6, excluded_slots=[])
    panels = [p.id for p in panel_poses(read_geometry(layout)) if p.included]
    plant = plant_inputs(feed)
    plant["requirements"]["pv_dc_kw"] = 5.52
    for unit in plant["units"]:
        unit["selection"]["pv_dc_kw"] = 2.76
    inverter = next(p for p in feed["products"] if p["canonical_product_id"] == 4107)
    figures = inverter["figures"]
    figures["pv_standby_input_voltage_v"] = {
        "value": "950 ~ 1000",
        "unit": "V",
        "citation": figures["max_pv_input_v"]["citation"],
    }
    wiring: FixtureObject = {
        "schema_version": 1,
        "units": [
            {
                "unit_id": uid,
                "inverter_instance_id": None,
                "plan": {
                    "schema_version": 1,
                    "inverter_product_id": 4107,
                    "minimum_ambient_c": -10,
                    "temperature_source": "Synthetic fixture",
                    "strings": [
                        {
                            "id": "string_" + uid,
                            "mppt": 1,
                            "input": 1,
                            "module_ids": ids,
                        }
                    ],
                    "operating_conditions": {
                        "irradiance_w_m2": 1000,
                        "hot_cell_c": 60,
                        "cold_cell_c": 20,
                        "source_note": "Synthetic fixture",
                    },
                },
            }
            for uid, ids in (("a", panels[:6]), ("b", panels[6:]))
        ],
    }
    assessment = assess_plant(
        {"equipment_plant": plant, "geometry": layout, "pv_plant_string_plan": wiring},
        {
            "products": feed["products"],
            "compatibility": engine.compatibility.snapshot(),
            "pv_module_inputs": panel_basis(),
            "publication": {"products": [], "documents": [], "reference_inputs": []},
        },
    )
    return {
        "project_id": "a" * 32,
        "revision": 3,
        "input_sha256": "b" * 64,
        "generated_at": "2026-11-23T00:00:00Z",
        "source_runs": [],
        "equipment": assessment,
        "title": "Two converters",
    }


@pytest.mark.parametrize("locale", ["en", "de"])
def test_standby_points_refer_to_the_string_number_in_the_plant_schedule(
    plant_source: Object, locale: str
) -> None:
    snapshot = deepcopy(plant_source)
    report = build_report({**plant_source, "locale": locale})
    tables = {s.id: s.table.rows for s in report.sections if s.table}
    assert [row[2] for row in tables["pv-strings"]] == ["1", "2"]
    assert [row[0] for row in tables["pv-standby-0"]] == ["1"] * 3
    assert [row[0] for row in tables["pv-standby-1"]] == ["2"] * 3
    assert plant_source == snapshot


@pytest.mark.parametrize(
    ("locale", "unknown"), [("en", "Not recorded"), ("de", "Nicht erfasst")]
)
def test_unrecorded_inverter_in_an_older_report_never_inherits_a_neighbours_id(
    plant_source: Object, locale: str, unknown: str
) -> None:
    equipment = json_object(plant_source["equipment"])
    first, second = equipment["pv_electrical"]["units"]
    first["inverter_instance_id"] = "inv_a"
    del second["inverter_instance_id"]
    report = build_report({**plant_source, "locale": locale})
    tables = {s.id: s.table.rows for s in report.sections if s.table}
    assert [r[:3] for r in tables["pv-strings"]] == [
        ["A", "inv_a", "1"],
        ["B", unknown, "2"],
    ]
    assert [r[0] for r in tables["unit-b-pv-operating"]] == ["2", "2"]


@pytest.mark.parametrize("locale", ["de", "en"])
def test_hot_and_cold_points_use_the_same_numbers_as_the_report_checks(
    plant_source: Object, locale: str
) -> None:
    report = build_report({**plant_source, "locale": locale})
    tables = {s.id: s.table.rows for s in report.sections if s.table}
    assert any(s.title.startswith("B · String 2 · ") for s in report.sections)
    assert [row[0] for row in tables["unit-a-pv-operating"]] == ["1", "1"]
    assert [row[0] for row in tables["unit-b-pv-operating"]] == ["2", "2"]


@pytest.fixture
def module_source(feed: FixtureObject, engine: Engine) -> Object:
    # The battery's own module-count limits and the manufacturer's pairing
    # limits differ. The report must retain the sources for both.
    selected = inputs(feed, 1)
    assessed = assess_equipment(
        selected,
        {
            "products": feed["products"],
            "compatibility": engine.compatibility.snapshot(),
        },
    )
    return {
        "project_id": "a" * 32,
        "revision": 4,
        "input_sha256": "c" * 64,
        "generated_at": "2026-11-23T00:00:00Z",
        "source_runs": [],
        "equipment": assessed,
        "energy_equipment": {
            "selection": selected["equipment_selection"],
            "assessment": assessed,
        },
        "title": "Equipment selection",
    }


@pytest.mark.parametrize(
    ("locale", "count"), [("en", "Module count"), ("de", "Anzahl der Module")]
)
def test_citations_keep_both_limits_from_a_single_page(
    module_source: Object, locale: str, count: str
) -> None:
    report = build_report({**module_source, "locale": locale})
    check = next(s for s in report.sections if s.title == count)
    binding = next(s for s in report.sections if s.id == "energy-equipment")
    for rows in (check.rows, [r for r in binding.rows if r.label.startswith(count)]):
        references = [r for r in rows if r.href]
        assert [r.value for r in references] == ["1", "5"]
        assert len({r.href for r in references}) == 1
        assert all(r.label.endswith(" 2") for r in references)


@pytest.mark.parametrize(
    ("locale", "count"), [("en", "Module count"), ("de", "Anzahl der Module")]
)
def test_linked_scenario_explains_which_pairing_range_was_violated(
    module_source: Object, locale: str, count: str
) -> None:
    report = build_report({**module_source, "locale": locale})
    binding = next(s for s in report.sections if s.id == "energy-equipment")
    assert binding.table
    check = next(r for r in binding.table.rows if r[0] == count)
    assert check[2:] == ["1", "2 – 5"]


def test_saved_runs_remain_comparable_across_report_and_rpc_releases(
    workspace: Workspace,
) -> None:
    fixture = json.loads(
        (
            Path(__file__).resolve().parents[4]
            / "apps/planner/tests/fixtures/plant-energy-run.json"
        ).read_text()
    )
    run = Run(**fixture["run"])
    inputs = fixture["project"]["inputs"]
    scenario = PlantEnergyInputs.from_project(inputs)

    def identity(files: dict[str, str]) -> str:
        bundle = workspace.blobs.put_object(
            {
                "files": [
                    {"path": "src/linker_engine/planning/" + name, "sha256": sha}
                    for name, sha in sorted(files.items())
                ]
            }
        )
        result: Object = {"pinned_assets": {"runtime_bundle": bundle}}
        return numerical_key(
            workspace, EnergyComparisonSide(run, result, inputs, scenario)
        )

    before = {
        "report_copy.py": "a" * 64,
        "report_model.py": "b" * 64,
        "pv_operating_report.py": "c" * 64,
        "energy_kernel.py": "d" * 64,
    }
    display = (
        "comparison_inputs",
        "http_app",
        "http_projects",
        "http_runs",
        "http_assets",
        "http_places",
        "http_replay",
        "report_copy",
        "report_model",
        "pv_operating_report",
        "report_wiring",
        "report_equipment",
        "report_measurements",
        "report_run_inputs",
        "report_equipment_sources",
        "report_profile_sources",
        "report_analysis_sources",
        "report_project",
        "report_materials",
        "report_energy",
        "report_generation",
        "report_text_grid",
        "report_text_rules",
        "report_text_energy",
        "report_text_generation",
        "report_text_wiring",
        "report_text_materials",
        "report_text_equipment",
        "report_text_certificates",
    )
    after = {**before, **{name + ".py": "e" * 64 for name in display}}
    assert identity(before) == identity(after)
    assert identity(before) != identity({**after, "energy_kernel.py": "f" * 64})
    assert identity(before) != identity({**after, "http_unknown.py": "f" * 64})
    assert identity(before) != identity({**after, "report_unknown.py": "f" * 64})
    assert identity(before) != identity({**after, "comparison_unknown.py": "f" * 64})


def test_one_appendix_keeps_the_first_occurrence_of_each_distinct_material_quote() -> (
    None
):
    source = cast(Object, _source_data())
    materials = project_materials(source)
    item = cast(list[FixtureObject], materials["lines"])[1]
    initial = item["source"]["document"]["quote"]
    other = deepcopy(item)
    other["source"]["document"]["quote"] = "Additional material wording"
    materials["lines"] = [item, other, item, other]
    report = build_report(
        {**source, "materials": materials, "locale": "en", "title": "Scope"}
    )
    (appendix,) = (s for s in report.sections if s.id.startswith("material-evidence-"))
    assert [r.value for r in appendix.rows if r.label.endswith(" · Page 12")] == [
        initial,
        "Additional material wording",
    ]
