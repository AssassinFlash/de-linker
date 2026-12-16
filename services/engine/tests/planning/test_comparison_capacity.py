"""Equipment capacity remains available without the optional PVGIS worker."""

from __future__ import annotations

import pytest

from linker_engine.planning.equipment_search_kernel import EquipmentSearchKernel
from linker_engine.planning.equipment_search_limits import EquipmentSearchLimits
from linker_engine.planning.equipment_service import EquipmentService
from linker_engine.planning.product_sources import ProductSources
from linker_engine.planning.project_input_contracts import SUPPORTED_INPUT_CONTRACTS
from linker_engine.planning.records import Actor
from linker_engine.planning.report_inputs import ReportOptions
from linker_engine.planning.report_model import build_report
from linker_engine.planning.report_sources import report_sources
from linker_engine.planning.workspace import Workspace

from .conftest import FixtureObject, json_object
from .panel_fixture import panel_parameters
from .test_brief import incomplete_brief
from .test_equipment import feed as feed
from .test_material_handoff import _run_worker
from .test_partial_equipment_report import products as products
from .test_pv_generation import geometry


@pytest.mark.parametrize("known", [False, True], ids=["placed-roof", "known-arrays"])
def test_capacity_survives_comparison_and_report_without_weather(
    workspace: Workspace, owner: Actor, products: ProductSources, known: bool
) -> None:
    layout = geometry()
    layout["module_specs"] = [
        {
            **panel_parameters()["specification"],
            "id": "module",
            "model": "PV 430 Wp",
            "stc_power_w": 430,
        }
    ]
    layout["arrays"][0].update(rows=2, columns=9, excluded_slots=["0:0", "1:0"])
    expected = 6.4 if known else 6.88
    inputs: FixtureObject = {
        "brief": {**incomplete_brief(), "system_scope": "pv_only"},
        "geometry": layout,
        "equipment_setup": {
            "schema_version": 1,
            "grid_phase": 3,
            "operating_mode": "grid_connected",
            "pv_dc_kw": None,
        },
    }
    if known:
        # The declared arrays take priority over a retained roof layout.
        inputs["pvgis_reference_setup"] = {
            "model": "pvgis_5_3_known_ac_reference_v1",
            "arrays": [{"peak_power_kwp": 3.2}, {"peak_power_kwp": 3.2}],
        }
    project = workspace.create(owner, "Roof", {}, key="project")
    search = EquipmentSearchKernel(
        workspace, products, EquipmentSearchLimits(work_budget=5000)
    )
    contract = SUPPORTED_INPUT_CONTRACTS[-1]
    saved, queued = EquipmentService(workspace, search, max_attempts=1).find(
        owner,
        project.id,
        1,
        inputs,
        key="compare",
        input_contract=contract,
    )
    _run_worker(workspace, search)
    run = workspace.run(owner, queued.id)
    assert run.state == "succeeded", run.error
    candidates = json_object(run.result)["search"]["candidates"]
    assert candidates
    assert {row["selection"]["pv_dc_kw"] for row in candidates} == {expected}
    assert json_object(saved.inputs)["equipment_setup"]["pv_dc_kw"] is None
    selected = candidates[0]
    adopted = workspace.revise(
        owner,
        project.id,
        saved.revision,
        {
            **saved.inputs,
            "equipment_selection": selected["selection"],
            "equipment_candidate": {
                "run_id": run.id,
                "candidate_id": selected["id"],
                "assessment_sha256": selected["assessment_sha256"],
            },
        },
        key="adopt",
        input_contract=contract,
    )
    options = ReportOptions(
        locale="en",
        energy_run_id=None,
        pv_run_id=None,
        equipment_run_id=None,
        logo=None,
    )
    source = json_object(report_sources(workspace, products, owner, adopted, options))
    assert source["equipment_selection"]["pv_dc_kw"] == expected
    report = build_report({**source, "locale": "en"})
    assert any(card.value == f"{expected} kWp" for card in report.summary_cards)
