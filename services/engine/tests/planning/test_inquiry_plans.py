"""A saved inquiry count is relative to the original purchase plan, not the last edit."""

import csv
import io
from typing import Literal, cast

import pytest

from linker_engine.planning.canonical import Object
from linker_engine.planning.handoffs import HandoffIncomplete, Handoffs, purchase_items
from linker_engine.planning.http_views import owned_run_view
from linker_engine.planning.product_sources import ProductSources
from linker_engine.planning.project_input_contracts import SUPPORTED_INPUT_CONTRACTS
from linker_engine.planning.project_materials import materials_csv, project_materials
from linker_engine.planning.records import Actor
from linker_engine.planning.report_inputs import ReportOptions
from linker_engine.planning.report_kernel import ReportKernel, ReportService
from linker_engine.planning.workspace import Workspace

from .conftest import json_object
from .test_equipment import feed as feed
from .test_material_handoff import _run_worker
from .test_partial_equipment_report import products as products


@pytest.mark.parametrize("locale", ["en", "de"])
def test_same_visible_count_after_redesign_keeps_the_next_edit(
    workspace: Workspace,
    owner: Actor,
    products: ProductSources,
    locale: Literal["en", "de"],
) -> None:
    contract = SUPPORTED_INPUT_CONTRACTS[-1]
    project = workspace.create(owner, "Customer amendment", {}, key="new")
    kernel = ReportKernel(workspace, products)
    service = ReportService(workspace, kernel, max_attempts=1)
    options = ReportOptions(
        locale=locale,
        equipment_run_id=None,
        energy_run_id=None,
        pv_run_id=None,
        logo=None,
    )
    seen = []
    for design, base, requested in [(2, 2, 3), (3, 2, 3), (3, 3, 4)]:
        inputs: Object = {
            "equipment_setup": {
                "schema_version": 1,
                "inverter_product_id": None,
                "battery_product_id": 2090,
                "modules_per_stack": design,
                "parallel_stacks": 1,
                "accessory_product_ids": [],
            },
            "inquiry_quantities": {
                "2090": {"planned_purchase": base, "requested": requested}
            },
        }
        key = f"revision-{project.revision + 1}"
        project = workspace.revise(
            owner,
            project.id,
            project.revision,
            inputs,
            key=key,
            input_contract=contract,
        )
        run = service.evaluate(
            owner, project.id, project.revision, options, key=key + "-report"
        )
        _run_worker(workspace, kernel)
        saved = json_object(
            owned_run_view(workspace, owner, workspace.run(owner, run.id))
        )
        result = saved["result"]
        assert result["has_draft_items"]
        receipt = json_object(
            Handoffs(workspace).prepare(
                owner, project.id, run.id, project.revision, key=key + "-handoff"
            )
        )
        (item,) = receipt["snapshot"]["items"]
        assert set(item) == {"product_id", "quantity", "label"}
        assert item["product_id"] == 2090
        assert "inquiry_planned_purchases" not in receipt["snapshot"]
        seen.append((result.get("inquiry_planned_purchases"), item["quantity"]))
    assert seen == [({"2090": 2}, 3), ({"2090": 3}, 3), ({"2090": 3}, 4)]


@pytest.mark.parametrize("saved, expected", [(3, 4), (1, 3), (2, 3)])
def test_duplicate_product_id_uses_the_total_plan_once(
    saved: int, expected: int
) -> None:
    source: Object = {
        "project_id": "fixture",
        "revision": 1,
        "input_sha256": "a" * 64,
        "equipment": {
            "selected_products": [{"product_id": 101, "model": "Model A", "sku": "A"}],
            "provisional_bill_of_materials": [
                {"product_id": 101, "quantity": 1, "basis": "selected_converter"},
                {"product_id": 101, "quantity": 2, "basis": "selected_converter"},
            ],
        },
        "inquiry_quantities": {"101": {"planned_purchase": saved, "requested": 4}},
    }
    materials = project_materials(source)
    rows = cast(list[Object], materials["lines"])
    assert purchase_items(rows, {}) == [
        {"product_id": 101, "quantity": expected, "label": "Model A"}
    ]
    assert sum(cast(int, r["quantity"]) for r in rows) == 3
    for locale, heading in (("en", "Requested quantity"), ("de", "Anfragemenge")):
        csv_rows = list(
            csv.DictReader(
                io.StringIO(
                    materials_csv(materials, "a" * 64, locale).decode("utf-8-sig")
                )
            )
        )
        shown = [r[heading] for r in csv_rows if r.get(heading)]
        assert shown == (["4"] if saved == 3 else [])


def test_one_frozen_purchase_per_product_deducts_each_retained_share() -> None:
    shared: Object = {
        "product_id": 7,
        "quantity": 4,
        "model": "One",
        "retained_quantity": 1,
    }
    items = purchase_items(
        [
            shared,
            {"product_id": 8, "model": "Two", "quantity": 1},
            {**shared, "quantity": 2},
        ],
        {},
    )
    assert items == [
        {"product_id": 7, "quantity": 4, "label": "One"},
        {"product_id": 8, "quantity": 1, "label": "Two"},
    ]
    with pytest.raises(HandoffIncomplete):
        purchase_items([shared, {**shared, "quantity": 2**53 - 1}], {})
    with pytest.raises(HandoffIncomplete):
        purchase_items(
            [{**shared, "inquiry_quantity": 5}, {**shared, "inquiry_quantity": 6}], {}
        )


def test_retained_share_is_subtracted_once_before_the_product_override() -> None:
    source: Object = {
        "project_id": "fixture",
        "revision": 1,
        "input_sha256": "a" * 64,
        "equipment": {
            "selected_products": [{"product_id": 101, "model": "Model A", "sku": "A"}],
            "systems": [
                {
                    "selection": {
                        "inverter_product_id": 101,
                        "equipment_use": {"inverter": "retain"},
                    },
                    "assessment": {
                        "provisional_bill_of_materials": [
                            {"product_id": 101, "quantity": 1}
                        ]
                    },
                },
                {
                    "selection": {
                        "inverter_product_id": 101,
                        "equipment_use": {"inverter": "new"},
                    },
                    "assessment": {
                        "provisional_bill_of_materials": [
                            {"product_id": 101, "quantity": 2}
                        ]
                    },
                },
            ],
            "provisional_bill_of_materials": [
                {
                    "product_id": 101,
                    "quantity": 1,
                    "basis": "selected_converter",
                    "unit_ids": ["A"],
                },
                {
                    "product_id": 101,
                    "quantity": 2,
                    "basis": "selected_converter",
                    "unit_ids": ["B"],
                },
            ],
        },
        "inquiry_quantities": {"101": {"planned_purchase": 2, "requested": 5}},
    }
    (row,) = cast(list[Object], project_materials(source)["lines"])
    assert (row["quantity"], row["retained_quantity"], row["inquiry_quantity"]) == (
        3,
        1,
        5,
    )
    assert purchase_items([row], {}) == [
        {"product_id": 101, "quantity": 5, "label": "Model A"}
    ]


def test_partial_selection_reuses_the_confirmed_product_total_without_pending_rows() -> (
    None
):
    product: Object = {
        "product_id": 9,
        "quantity": 2,
        "handling": "woo_product",
        "model": "Nine",
        "basis": "customer_selected_equipment",
    }
    source: Object = {
        "project_id": "fixture",
        "revision": 1,
        "input_sha256": "a" * 64,
        "customer_equipment": [
            {**product, "id": "retained", "handling": "customer_equipment_retained"},
            {**product, "id": "new-a"},
            {
                **product,
                "id": "accessory",
                "product_id": 10,
                "handling": "customer_equipment_pending",
                "quantity": None,
            },
            {**product, "id": "new-b", "quantity": 1},
        ],
        "inquiry_quantities": {"9": {"planned_purchase": 3, "requested": 4}},
    }
    rows = cast(list[Object], project_materials(source)["lines"])
    selected = [line for line in rows if line["handling"] == "woo_product"]
    assert [line["id"] for line in rows if line["handling"] != "woo_product"] == [
        "retained",
        "accessory",
    ]
    assert purchase_items(selected, {}) == [
        {"product_id": 9, "quantity": 4, "label": "Nine"}
    ]


def test_pending_share_of_the_same_product_cannot_be_sold_as_a_complete_plan(
    workspace: Workspace, owner: Actor, products: ProductSources
) -> None:
    def unit(name: str, count: int | None) -> Object:
        return {
            "id": name,
            "name": name,
            "inputs": {
                "equipment_setup": {
                    "schema_version": 1,
                    "inverter_product_id": None,
                    "battery_product_id": 2090,
                    "modules_per_stack": count,
                    "parallel_stacks": 1,
                    "accessory_product_ids": [],
                }
            },
        }

    data: Object = {
        "equipment_plant_setup": {
            "schema_version": 1,
            "requirements": {},
            "parallel_groups": [],
            "units": [unit("main", 3), unit("annex", None)],
        },
        "inquiry_quantities": {"2090": {"planned_purchase": 3, "requested": 4}},
    }
    project = workspace.create(
        owner,
        "Unfinished selection",
        data,
        key="new",
        input_contract=SUPPORTED_INPUT_CONTRACTS[-1],
    )
    kernel = ReportKernel(workspace, products)
    service = ReportService(workspace, kernel, max_attempts=1)
    options = ReportOptions(
        locale="en",
        equipment_run_id=None,
        energy_run_id=None,
        pv_run_id=None,
        logo=None,
    )
    run = service.evaluate(owner, project.id, 1, options, key="report")
    _run_worker(workspace, kernel)
    result = json_object(workspace.run(owner, run.id).result)
    assert "Quantity to confirm" in str(result["report"])
    assert "Requested quantity: 4" not in str(result["report"])
    assert result["has_draft_items"] is False
    assert "inquiry_planned_purchases" not in result
    with pytest.raises(HandoffIncomplete):
        Handoffs(workspace).prepare(owner, project.id, run.id, 1, key="draft")
