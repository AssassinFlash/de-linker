"""Only reports issued before materials were frozen can use an assessment bill."""

from dataclasses import replace
from typing import Literal, cast

import pytest

from linker_engine.models import Report, ReportSection
from linker_engine.pdf import render
from linker_engine.planning.asset_publication import AssetPublication
from linker_engine.planning.canonical import Object
from linker_engine.planning.equipment_kernel import EquipmentKernel
from linker_engine.planning.equipment_service import EquipmentService
from linker_engine.planning.errors import VersionUnavailable
from linker_engine.planning.handoffs import Handoffs
from linker_engine.planning.jobs import Jobs
from linker_engine.planning.product_sources import ProductSources
from linker_engine.planning.project_input_contracts import SUPPORTED_INPUT_CONTRACTS
from linker_engine.planning.records import Actor, Context
from linker_engine.planning.report_inputs import ReportOptions
from linker_engine.planning.report_kernel import ReportKernel, ReportService
from linker_engine.planning.worker import Control
from linker_engine.planning.workspace import Workspace

from .conftest import FixtureObject, json_object
from .test_equipment import feed as feed
from .test_equipment import inputs
from .test_material_handoff import _run_worker
from .test_partial_equipment_report import products as products


@pytest.mark.parametrize("locale", ["en", "de"])
@pytest.mark.parametrize("lost", [True, False])
def test_issued_report_never_falls_back_to_the_design_purchase_count(
    workspace: Workspace,
    owner: Actor,
    products: ProductSources,
    feed: FixtureObject,
    locale: Literal["en", "de"],
    lost: bool,
) -> None:
    data = inputs(feed, 3)
    data["equipment_selection"]["equipment_use"] = {
        "inverter": "retain",
        "battery": "new",
    }
    data["inquiry_quantities"] = {"2090": {"planned_purchase": 3, "requested": 5}}
    project = workspace.create(
        owner,
        "Frozen quantities",
        data,
        key="new",
        input_contract=SUPPORTED_INPUT_CONTRACTS[-1],
    )
    equipment = EquipmentKernel(workspace, products)
    checked = EquipmentService(workspace, equipment, max_attempts=1).evaluate(
        owner, project.id, 1, key="equipment"
    )
    _run_worker(workspace, equipment)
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
    jobs = Jobs(workspace)
    lease = jobs.claim("fixture", kinds=("evaluate",), lease_seconds=30)
    assert lease is not None and lease.run_id == run.id
    document = kernel(lease, Control())
    assert document.result["has_draft_items"]
    assert document.result["inquiry_planned_purchases"] == {"2090": 3, "2092": 1}
    if lost:
        del document.result["materials_sha256"]
    jobs.complete(
        lease, document.result, asset=document.asset, attachments=document.attachments
    )
    handoffs = Handoffs(workspace)
    if lost:
        with pytest.raises(VersionUnavailable):
            handoffs.prepare(owner, project.id, run.id, 1, key="draft")
        return
    ready = json_object(handoffs.prepare(owner, project.id, run.id, 1, key="draft"))
    items = {row["product_id"]: row["quantity"] for row in ready["snapshot"]["items"]}
    assert items[2090] == 5
    assert 4107 not in items
    assert handoffs.prepare(owner, project.id, run.id, 1, key="draft") == ready


@pytest.mark.parametrize(
    "version,damage",
    [
        (0, ""),
        (1, ""),
        (2, ""),
        (3, ""),
        (3, "model_only"),
        (3, "source_only"),
        (3, "source_dependency"),
        (3, "model_version"),
        (3, "foreign_materials"),
        (3, "foreign_source"),
        (3, "other_pin"),
        (3, "stale_plan"),
        (3, "float_plan"),
    ],
)
def test_archived_report_may_use_the_assessment_only_before_material_models(
    workspace: Workspace, owner: Actor, context: Context, version: int, damage: str
) -> None:
    # The original report contract predates the material model introduced in 718588381.
    project = workspace.create(owner, "Archive", {}, key="project")
    identity: Object = {
        "project_id": project.id,
        "revision": 1,
        "input_sha256": project.input_sha256,
    }
    product: Object = {
        "product_id": 107,
        "brand": "Fixture",
        "model": "A",
        "product_revision": "d" * 64,
    }
    basis = workspace.blobs.put_object(
        {"compatibility_revision": "a" * 64, "products": [product]}
    )
    source: Object = {
        **identity,
        "dependencies": {},
        "woo_bases": {"equipment": basis},
        "equipment": {
            "selected_products": [product],
            "provisional_bill_of_materials": [{"product_id": 107, "quantity": 5}],
        },
    }
    models = {"task": "planning_report_v1", "report": "frozen_project_report_v1"}
    material_sha = None
    if version:
        model = f"project_materials_v{version}"
        materials: Object = {
            **identity,
            "schema_version": version,
            "kind": model,
            "installation_status": "not_assessed",
            "lines": [
                {
                    "id": "product:0:107",
                    "product_id": 107,
                    "handling": "woo_product",
                    "quantity": 5,
                    **({"retained_quantity": 2} if version == 3 else {}),
                }
            ],
        }
        if damage == "foreign_materials":
            materials["project_id"] = "other-project"
        if damage != "source_only":
            models["materials"] = (
                model if damage != "model_version" else "project_materials_v2"
            )
        if damage != "model_only":
            material_sha = workspace.blobs.put_object(materials)
            source["materials"] = materials
            if damage != "source_dependency":
                source["dependencies"] = {"materials_model": material_sha}
    if damage == "foreign_source":
        source["project_id"] = "other-project"
    pinned = workspace.blobs.put_object(source)
    issued = replace(
        context,
        models=models,
        assets={
            "report.source": workspace.blobs.put_object({})
            if damage == "other_pin"
            else pinned
        },
    )
    run = workspace.evaluate(owner, project.id, 1, issued, key="run", max_attempts=1)
    report = Report(
        title="Project",
        subtitle="Saved assessment",
        locale="en",
        generated_at="2026-10-01T00:00:00Z",
        sections=[
            ReportSection(
                id="project", title="Project", paragraphs=["Archived fixture"]
            )
        ],
    )
    document = cast(Object, report.model_dump(mode="json"))
    digest = workspace.blobs.put_object(document)
    deps: Object = {"report_source": pinned, "report_model": digest}
    if material_sha and damage != "source_only":
        deps["materials_model"] = material_sha
    pdf = AssetPublication.prepare(
        workspace.blobs,
        project.id,
        render(report),
        "application/pdf",
        "planning_report_pdf_v1",
        {
            "retention": "permanent",
            "report_model_sha256": digest,
            "locale": "en",
            "dependencies": deps,
            "provenance": {
                "label": "Demo",
                "basis": "Fixture",
                "rights_basis": "Synthetic",
            },
        },
    )
    result: Object = {
        **identity,
        "kind": "planning_report_v1",
        "report": document,
        "report_sha256": digest,
        "dependencies": deps,
        "pinned_assets": {"report.source": pinned},
    }
    if material_sha and damage != "source_only":
        result["materials_sha256"] = material_sha
    if damage in {"stale_plan", "float_plan"}:
        result["inquiry_planned_purchases"] = {
            "107": 5 if damage == "stale_plan" else 3.0
        }
    jobs = Jobs(workspace)
    lease = jobs.claim("fixture", kinds=("evaluate",), lease_seconds=30)
    assert lease is not None
    jobs.complete(lease, result, asset=pdf)
    if damage:
        with pytest.raises(VersionUnavailable):
            Handoffs(workspace).prepare(owner, project.id, run.id, 1, key="draft")
        return
    receipt = json_object(
        Handoffs(workspace).prepare(owner, project.id, run.id, 1, key="draft")
    )
    snapshot = receipt["snapshot"]
    assert snapshot.get("materials_sha256") == material_sha
    assert snapshot["items"] == [
        {"product_id": 107, "quantity": 3 if version == 3 else 5, "label": "Fixture A"}
    ]
