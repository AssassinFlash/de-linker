"""A report must advertise the same purchasable quantities as its frozen transfer."""

import csv
import io
from typing import Literal, cast

import pytest

from linker_engine.planning.assets import Assets
from linker_engine.planning.assistant_context import assistant_context
from linker_engine.planning.canonical import Object
from linker_engine.planning.equipment_kernel import EquipmentKernel
from linker_engine.planning.equipment_search_kernel import EquipmentSearchKernel
from linker_engine.planning.equipment_search_limits import EquipmentSearchLimits
from linker_engine.planning.equipment_service import EquipmentService
from linker_engine.planning.handoffs import HandoffIncomplete, Handoffs, purchase_items
from linker_engine.planning.installation_takeoff import route_takeoff
from linker_engine.planning.jobs import Jobs
from linker_engine.planning.product_sources import ProductSources
from linker_engine.planning.project_input_contracts import SUPPORTED_INPUT_CONTRACTS
from linker_engine.planning.project_materials import materials_csv, project_materials
from linker_engine.planning.records import Actor, Context
from linker_engine.planning.report_inputs import ReportOptions
from linker_engine.planning.report_kernel import ReportKernel, ReportService
from linker_engine.planning.report_model import build_report
from linker_engine.planning.worker import Worker
from linker_engine.planning.workspace import Workspace

from .conftest import FixtureObject, json_object
from .test_equipment import feed as feed
from .test_equipment import inputs
from .test_installation_electrical import circuit_fixture
from .test_partial_equipment_report import BATTERY
from .test_partial_equipment_report import products as products


def _run_worker(workspace: Workspace, kernel: EquipmentKernel | ReportKernel) -> None:
    assert Worker(
        Jobs(workspace),
        "material-transfer",
        {"evaluate": kernel},
        lease_seconds=30,
        heartbeat_seconds=1,
        retry_seconds=1,
    ).run_once()


@pytest.mark.parametrize("use", ["retain", "replace"])
@pytest.mark.parametrize("locale", ["en", "de"])
def test_unresolved_selected_quantity_keeps_the_report_without_a_dead_transfer(
    workspace: Workspace,
    owner: Actor,
    products: ProductSources,
    feed: FixtureObject,
    use: str,
    locale: Literal["en", "de"],
) -> None:
    data = inputs(feed, 3)
    data["equipment_selection"].update(
        modules_per_stack=None,
        equipment_use={"inverter": "new", "battery": use},
    )
    project = workspace.create(
        owner,
        "Mixed supply",
        data,
        key="project",
        input_contract=SUPPORTED_INPUT_CONTRACTS[-1],
    )
    equipment = EquipmentKernel(workspace, products)
    checked = EquipmentService(workspace, equipment, max_attempts=1).evaluate(
        owner, project.id, 1, key="equipment"
    )
    _run_worker(workspace, equipment)
    assert workspace.run(owner, checked.id).state == "succeeded"
    kernel = ReportKernel(workspace, products)
    run = ReportService(workspace, kernel, max_attempts=1).evaluate(
        owner,
        project.id,
        1,
        ReportOptions(
            locale=locale,
            equipment_run_id=checked.id,
            energy_run_id=None,
            pv_run_id=None,
            logo=None,
        ),
        key="report",
    )
    _run_worker(workspace, kernel)
    report = workspace.run(owner, run.id)
    assert report.state == "succeeded", report.error
    result = json_object(report.result)
    assert ("Menge zu bestätigen" if locale == "de" else "Quantity to confirm") in str(
        result["report"]
    )
    with pytest.raises(HandoffIncomplete, match="quantities remain unresolved"):
        Handoffs(workspace).prepare(owner, project.id, run.id, 1, key="draft")
    assert result["has_draft_items"] is False
    assert "inquiry_planned_purchases" not in result
    assert not result.get("has_report_only_handoff")


def test_partial_selection_preserves_verified_counts_for_the_owned_assistant(
    workspace: Workspace, owner: Actor, products: ProductSources
) -> None:
    project = workspace.create(
        owner,
        "Partial equipment",
        {
            "equipment_setup": {
                **cast(Object, BATTERY),
                "equipment_use": {"inverter": "new", "battery": "retain"},
            }
        },
        key="project",
        input_contract=SUPPORTED_INPUT_CONTRACTS[-1],
    )
    kernel = ReportKernel(workspace, products)
    run = ReportService(workspace, kernel, max_attempts=1).evaluate(
        owner,
        project.id,
        1,
        ReportOptions(
            locale="en",
            equipment_run_id=None,
            energy_run_id=None,
            pv_run_id=None,
            logo=None,
        ),
        key="report",
    )
    _run_worker(workspace, kernel)
    result = json_object(workspace.run(owner, run.id).result)
    assert result["has_report_only_handoff"]
    assert "inquiry_planned_purchases" not in result
    for locale in ("en", "de"):
        saved = json_object(
            assistant_context(workspace, owner, project.id, 1, [run.id], locale)
        )
        materials = saved["runs"][0]["materials"]
        assert materials["sha256"] == result["materials_sha256"]
        assert materials["line_count"] == 2
        assert materials["unresolved_quantity_count"] == 1
        assert materials["handling_counts"] == {
            "customer_equipment_retained": 1,
            "customer_equipment_pending": 1,
        }
        assert saved["current_product_permission"] == "not_granted_by_this_context"


def test_confirming_storage_demands_does_not_export_site_or_unit_names(
    workspace: Workspace, owner: Actor, products: ProductSources
) -> None:
    project = workspace.create(
        owner,
        "Storage plans",
        {
            "existing_system": {
                "schema_version": 1,
                "name": "PRIVATE-INVERTER",
                "keep_inverter": True,
                "inverter_power_kw": 7.5,
            },
            "equipment_plant_setup": {
                "schema_version": 1,
                "requirements": {"operating_mode": "grid_connected", "grid_phase": 3},
                "units": [
                    {
                        "id": "a",
                        "name": "PRIVATE-NORTH",
                        "inputs": {"equipment_setup": {"required_usable_kwh": 12}},
                    },
                    {
                        "id": "b",
                        "name": "PRIVATE-SOUTH",
                        "inputs": {"equipment_setup": {"required_usable_kwh": 17}},
                    },
                ],
                "parallel_groups": [],
            },
        },
        key="project",
        input_contract=SUPPORTED_INPUT_CONTRACTS[-1],
    )
    search = EquipmentSearchKernel(
        workspace, products, EquipmentSearchLimits(work_budget=10)
    )
    checked = EquipmentService(workspace, search, max_attempts=1).evaluate(
        owner, project.id, 1, key="search"
    )
    _run_worker(workspace, search)
    assert workspace.run(owner, checked.id).state == "succeeded"
    kernel = ReportKernel(workspace, products)
    run = ReportService(workspace, kernel, max_attempts=1).evaluate(
        owner,
        project.id,
        1,
        ReportOptions(
            locale="en",
            equipment_run_id=checked.id,
            energy_run_id=None,
            pv_run_id=None,
            logo=None,
        ),
        key="report",
    )
    _run_worker(workspace, kernel)
    result = json_object(workspace.run(owner, run.id).result)
    assert result["has_report_only_handoff"]
    assert "PRIVATE-INVERTER" in str(result["report"])
    materials = result["prepared_attachments"]["bill_of_materials_csv"]
    content = Assets(workspace).content(owner, project.id, materials["id"])
    rows = list(csv.reader(io.StringIO(content.decode("utf-8-sig"))))
    expected = ["PRIVATE-NORTH · Battery", "PRIVATE-SOUTH · Battery"]
    assert [row[3] for row in rows[2:]] == expected
    bom = next(
        section for section in result["report"]["sections"] if section["id"] == "bom"
    )
    assert [row[1] for row in bom["table"]["rows"][1:]] == expected
    assert all(row[0] == "Quantity to confirm" for row in bom["table"]["rows"][1:])
    for locale in ("en", "de"):
        saved = json_object(
            assistant_context(workspace, owner, project.id, 1, [run.id], locale)
        )
        materials = saved["runs"][0]["materials"]
        assert materials["sha256"] == result["materials_sha256"]
        assert materials["unresolved_quantity_count"] == 3
        assert materials["handling_counts"] == {
            "existing_system_declared": 1,
            "pending_battery_selection": 2,
        }
        assert "PRIVATE-" not in str(saved)
        assert all(power in str(saved) for power in ("12 kWh", "17 kWh"))
        battery = "Batterie" if locale == "de" else "Battery"
        assert all(f"System {n} · {battery}" in str(saved) for n in (1, 2))
    assert workspace.run(owner, run.id).result == result


@pytest.mark.parametrize(
    "with_source,lists_only",
    [(True, False), (False, False), (False, True), (True, True)],
)
@pytest.mark.parametrize("split", [False, True])
@pytest.mark.parametrize("issued", ["en", "de"])
def test_site_list_redacts_names_and_keeps_each_material_in_its_own_list(
    workspace: Workspace,
    owner: Actor,
    context: Context,
    with_source: bool,
    lists_only: bool,
    split: bool,
    issued: str,
) -> None:
    data, basis = circuit_fixture()
    installation = route_takeoff(cast(Object, data), cast(Object, basis))
    json_object(installation)["cables"][0]["name"] = "PRIVATE-RUN"
    project = workspace.create(owner, "Mixed lists", {}, key="new")
    source: Object = {
        "title": project.title,
        "project_id": project.id,
        "revision": 1,
        "input_sha256": project.input_sha256,
        "locale": issued,
        "generated_at": "2026-11-01T00:00:00Z",
        "source_runs": [],
        "installation": installation,
        "customer_equipment": [
            {
                "id": "sale",
                "product_id": 101,
                "model": "SALE-MODEL",
                "quantity": 2,
                "unit": "piece",
                "handling": "woo_product",
            }
        ],
    }
    if split:
        source["declared_pv_panels"] = {"count": 22, "stc_power_w": 440}
    source["materials"] = project_materials(source)
    report = cast(Object, build_report(source).model_dump(mode="json"))
    if lists_only:
        source.pop("installation")
        report["sections"] = [
            section
            for section in json_object(report)["sections"]
            if section["id"] in ("bom", "site-materials", "pv-components")
        ]
    assert "PRIVATE-RUN" in str(report)
    assert ("site-materials" in str(report)) == split
    run = workspace.evaluate(owner, project.id, 1, context, key="run", max_attempts=1)
    jobs = Jobs(workspace)
    lease = jobs.claim("fixture", kinds=("evaluate",), lease_seconds=30)
    assert lease is not None
    jobs.complete(
        lease,
        {
            "kind": "planning_report_v1",
            "report": report,
            "dependencies": {"report_source": workspace.blobs.put_object(source)}
            if with_source
            else {},
        },
    )
    for locale in ("en", "de") if with_source else (issued,):
        saved = json_object(
            assistant_context(workspace, owner, project.id, 1, [run.id], locale)
        )
        assert "PRIVATE-RUN" not in str(saved)
        if with_source:
            rows = saved["runs"][0]["rows"]
            assert sum("SALE-MODEL" in str(r) for r in rows) == 1
            assert sum(
                "440" in str(r["value"]) and isinstance(r["value"], dict) for r in rows
            ) == int(split)
    assert json_object(workspace.run(owner, run.id).result)["report"] == report


@pytest.mark.parametrize(
    "invalid",
    [
        {"retained_quantity": -1},
        {"retained_quantity": True},
        {"inquiry_quantity": 0},
        {"inquiry_quantity": 1.5},
        {"inquiry_quantity": True},
        {"inquiry_quantity": 2**53},
    ],
)
def test_invalid_archived_shares_and_overrides_supply_no_purchase_count(
    invalid: Object,
) -> None:
    valid: Object = {
        "handling": "woo_product",
        "product_id": 1,
        "model": "A",
        "quantity": 5,
        "retained_quantity": 2,
        "unit": "piece",
        "inquiry_quantity": 4,
    }
    row = {**valid, **invalid}
    with pytest.raises(HandoffIncomplete):
        purchase_items([row], {})
    materials: Object = {"project_id": "saved", "revision": 2, "lines": [row]}
    exported = list(
        csv.DictReader(
            io.StringIO(materials_csv(materials, "a" * 64, "en").decode("utf-8-sig"))
        )
    )
    assert exported[0]["Requested quantity"] == ""
    assert "Requested quantity:" not in exported[0]["Supply scope"]
    assert "purchase 6" not in exported[0]["Supply scope"]


@pytest.mark.parametrize("retained", [-1, 4, True])
def test_impossible_retained_shares_cannot_create_or_remove_package_units(
    retained: int,
) -> None:
    materials: Object = {
        "project_id": "saved",
        "revision": 1,
        "lines": [
            {
                "handling": "woo_product",
                "model": "A",
                "product_id": 1,
                "quantity": 3,
                "retained_quantity": retained,
                "unit": "piece",
            },
            {
                "handling": "manufacturer_included",
                "label": {"en": "Clip"},
                "parent_product_id": 1,
                "quantity": 6,
                "unit": "piece",
                "source": {"per_sales_unit": 2},
            },
        ],
    }
    rows = list(
        csv.DictReader(
            io.StringIO(materials_csv(materials, "a" * 64, "en").decode("utf-8-sig"))
        )
    )
    clips = [(r["Quantity"], r["Supply scope"]) for r in rows if r["Product"] == "Clip"]
    assert clips == [("6", "Allocation to existing or new equipment unconfirmed")]


@pytest.mark.parametrize("locale", ["en", "de"])
def test_saved_demand_excerpt_does_not_renumber_the_second_system(
    workspace: Workspace, owner: Actor, context: Context, locale: str
) -> None:
    project = workspace.create(owner, "Partial history", {}, key="new")
    run = workspace.evaluate(owner, project.id, 1, context, key="run", max_attempts=1)
    jobs = Jobs(workspace)
    lease = jobs.claim("fixture", kinds=("evaluate",), lease_seconds=30)
    assert lease is not None
    jobs.complete(
        lease,
        {
            "kind": "planning_report_v1",
            "report": {
                "locale": locale,
                "sections": [
                    {
                        "id": "declared-equipment-demand-2",
                        "title": "PRIVATE-SOUTH",
                        "rows": [
                            {
                                "label": "Storage" if locale == "en" else "Speicher",
                                "value": "17 kWh",
                            }
                        ],
                    }
                ],
            },
        },
    )
    saved = json_object(
        assistant_context(workspace, owner, project.id, 1, [run.id], locale)
    )
    (row,) = saved["runs"][0]["rows"]
    assert row["value"] == "17 kWh"
    assert row["label"].startswith("System 2")
    assert "PRIVATE-" not in str(saved)
