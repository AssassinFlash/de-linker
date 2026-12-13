"""Real complete retained-weather worker, profile, energy and report consumers."""

from __future__ import annotations

import json
import math
from pathlib import Path
from typing import Any, cast
from unittest.mock import call, patch

import pytest
from conftest import publication_manifest
from fastapi import FastAPI
from fastapi.testclient import TestClient

from linker_engine.planning.assets import Assets
from linker_engine.planning.assistant_calculation_sources import calculation_sources
from linker_engine.planning.assistant_context import assistant_context
from linker_engine.planning.canonical import Json, Object, encode
from linker_engine.planning.csv_mapping import CsvMapping
from linker_engine.planning.energy_kernel import EnergyKernel
from linker_engine.planning.energy_service import EnergyService
from linker_engine.planning.errors import (
    EvidenceMissing,
    InvalidInput,
    NotFound,
    ProjectInputContractRequired,
    VersionUnavailable,
)
from linker_engine.planning.execution_registry import (
    ExecutionRegistry,
    service_registry,
)
from linker_engine.planning.frozen_documents import FrozenDocuments
from linker_engine.planning.geometric_pv_inputs import (
    MODEL_V1,
    MODEL_V2,
    GeometricPvLimits,
)
from linker_engine.planning.geometric_pv_job import GeometricPvKernel
from linker_engine.planning.geometric_pv_profile import (
    prepared_profile,
    reference_bundle,
)
from linker_engine.planning.geometric_pv_report import geometric_pv_reference
from linker_engine.planning.geometric_pv_service import GeometricPvService
from linker_engine.planning.http_app import HttpLimits, create_private_app
from linker_engine.planning.http_views import asset_view, project_view, run_view
from linker_engine.planning.jobs import Jobs
from linker_engine.planning.power_series import Measurement
from linker_engine.planning.product_sources import ProductSources
from linker_engine.planning.profile_assets import profile_dependencies
from linker_engine.planning.profile_import import ProfileImport
from linker_engine.planning.profile_preview import ProfilePreview
from linker_engine.planning.profile_selections import check_profile_selections
from linker_engine.planning.project_input_contracts import (
    DIRECT_BEAM_INPUT_CONTRACT,
    GEOMETRIC_PV_INPUT_CONTRACT,
)
from linker_engine.planning.pv_source import PvSource
from linker_engine.planning.records import Actor
from linker_engine.planning.report_inputs import ReportOptions
from linker_engine.planning.report_kernel import ReportKernel, ReportService
from linker_engine.planning.report_pv_components import pv_components
from linker_engine.planning.weather_import import WeatherImport
from linker_engine.planning.worker import Worker
from linker_engine.planning.workspace import Workspace
from linker_engine.publication import Publication

from .panel_fixture import panel_parameters
from .test_energy_kernel import BATTERY, TOLERANCE
from .test_energy_kernel import PROVENANCE as SYNTHETIC
from .test_geometric_pv import perez_parameters, perez_request, scenario
from .test_private_http import TOKEN, headers
from .test_pv_generation import geometry, parameter_document
from .test_pv_profile import LIMITS, PROVENANCE
from .test_pvgis_tmy import capture, interpretation, raw
from .test_pvgis_tmy import request as weather_request


def test_work_envelope_prices_the_declared_scene_not_its_roof_shape() -> None:
    """Multi-array and occluded roofs are the customer case, not an exception."""
    from copy import deepcopy

    from linker_engine.planning.errors import GeometricPvExpandedScopeRequired
    from linker_engine.planning.geometric_pv_admission import admitted_limits
    from linker_engine.planning.geometric_pv_inputs import (
        ELECTRICAL_V3,
        MODEL_V3,
        POLICY_V2,
        GeometricPvInputs,
    )
    from linker_engine.planning.geometric_pv_limits import ClearFlatRoofLimits
    from linker_engine.planning.geometry import panel_poses, read_geometry

    from .test_geometric_pv import perez_parameters
    from .test_pvgis_tmy import parse

    geo = geometry()
    geo["roofs"][0]["boundary_uv"] = [[0, 0], [40, 0], [40, 40], [0, 40]]
    geo["module_specs"][0].update(width_m=1.134, length_m=1.762, thickness_m=0.03)
    geo["arrays"][0].update(rows=8, columns=12, excluded_slots=[])
    par = perez_parameters()
    par["converters"][0]["input_assumption"] = (
        "one_string_per_tracker_independent_mpp_sum"
    )

    def request_for(converters: int = 1) -> GeometricPvInputs:
        return GeometricPvInputs.read(
            {
                "schema_version": 1,
                "model": MODEL_V3,
                "weather_asset_id": "a" * 32,
                "sampling": {"coarse_cells_per_edge": 1, "fine_cells_per_edge": 2},
                "diffuse_policy": POLICY_V2,
                "thermal_policy": "sapm_from_module_mean_poa_v1",
                "electrical_policy": ELECTRICAL_V3,
                "parameters": {**par, "converters": par["converters"] * converters},
            }
        )

    def wiring_for(candidate: dict[str, Any]) -> Object:
        geometry_value = candidate.get("geometry", candidate)
        module_ids: list[Json] = [
            pose.id
            for pose in panel_poses(read_geometry(geometry_value))
            if pose.included
        ]
        return {
            "schema_version": 1,
            "inverter_product_id": 1961,
            "minimum_ambient_c": None,
            "temperature_source": None,
            "strings": [
                {
                    "id": f"s{index // 16 + 1}",
                    "mppt": index // 16 + 1,
                    "input": 1,
                    "module_ids": module_ids[index : index + 16],
                }
                for index in range(0, len(module_ids), 16)
            ],
        }

    request = request_for()
    inputs: dict[str, Any] = {"geometry": geo, "pv_string_plan": wiring_for(geo)}
    ordinary = GeometricPvLimits(
        max_module_steps=220000,
        max_samples=2000000,
        max_ray_face_checks=20000000,
        max_bounds_checks=50000000,
        index_leaf_size=8,
    )
    expanded = ClearFlatRoofLimits(
        max_module_steps=841000,
        max_samples=4300000,
        max_modules=96,
        max_strings=6,
        max_weather_rows=8760,
    )
    weather = parse()
    # 96 modules over a complete year is 840,960 steps: above the ordinary
    # envelope, inside the isolated one.
    assert (
        admitted_limits(inputs, weather, request, ordinary, expanded).max_module_steps
        == 841000
    )
    # The measured customer shapes. Each was refused while a roof had to be a
    # single clear array; none of them costs more than the declared work.
    customer_shapes: list[dict[str, Any]] = []
    across_arrays = deepcopy(inputs)
    across_arrays["geometry"]["arrays"] = [
        {
            **geo["arrays"][0],
            "id": "west",
            "origin_uv": [1, 1],
            "rows": 4,
            "columns": 12,
        },
        {
            **geo["arrays"][0],
            "id": "east",
            "origin_uv": [16, 1],
            "rows": 4,
            "columns": 12,
        },
    ]
    across_arrays["pv_string_plan"] = wiring_for(across_arrays)
    customer_shapes.append(across_arrays)
    occluded = deepcopy(inputs)
    occluded["geometry"]["obstacles"] = [
        {
            "id": "parapet",
            "name": "Parapet",
            "source_id": "survey",
            "roof_id": "roof",
            "footprint_uv": [[30, 30], [31, 30], [31, 31], [30, 31]],
            "extrusion_axis_enu": [0, 0, 1],
            "height_m": 4,
        }
    ]
    customer_shapes.append(occluded)
    keepout = deepcopy(inputs)
    keepout["geometry"]["keepouts"] = [
        {
            "id": "skylight",
            "name": "Skylight",
            "source_id": "survey",
            "roof_id": "roof",
            "footprint_uv": [[6, 6], [7, 6], [7, 7], [6, 7]],
            "reason": "Roof opening kept module-free",
        }
    ]
    customer_shapes.append(keepout)
    tight_gap = deepcopy(inputs)
    tight_gap["geometry"]["arrays"][0]["row_gap_m"] = 0.1
    customer_shapes.append(tight_gap)
    for shape in customer_shapes:
        assert (
            admitted_limits(
                shape, weather, request, ordinary, expanded
            ).max_module_steps
            == 841000
        ), shape["geometry"]["arrays"]
    # The series scenario keeps its own contract: one inverter, one string per
    # tracker, at most sixteen modules per string.
    plant = deepcopy(inputs)
    plant["equipment_plant"] = {"schema_version": 1}
    rejections = [(plant, request)]
    long_string = deepcopy(inputs)
    long_string["pv_string_plan"]["strings"] = [
        {
            "id": "s1",
            "mppt": 1,
            "input": 1,
            "module_ids": [
                pose.id for pose in panel_poses(read_geometry(geo)) if pose.included
            ][:17],
        }
    ]
    rejections.append((long_string, request))
    many_arrays = deepcopy(inputs)
    many_arrays["geometry"]["arrays"] = [
        {
            **geo["arrays"][0],
            "id": f"a{index}",
            "origin_uv": [1 + index * 5, 1],
            "rows": 8,
            "columns": 12,
        }
        for index in range(2)
    ]
    many_arrays["pv_string_plan"] = wiring_for(many_arrays)
    rejections.append((many_arrays, request))
    for shape, candidate in rejections:
        with pytest.raises(GeometricPvExpandedScopeRequired):
            admitted_limits(shape, weather, candidate, ordinary, expanded)
    # The ordinary envelope still answers whenever the saved work fits it.
    small = deepcopy(inputs)
    small["geometry"]["arrays"][0].update(rows=1, columns=6)
    small["pv_string_plan"] = wiring_for(small)
    assert (
        admitted_limits(
            small,
            weather,
            request,
            ordinary.model_copy(
                update={"max_module_steps": 60000, "max_samples": 3000000}
            ),
            expanded,
        ).max_module_steps
        == 60000
    )
    # Module planes, not roof count, decide which class samples them.
    pitched = deepcopy(inputs)
    pitched["geometry"]["roofs"][0]["v_axis_enu"] = [
        0,
        math.cos(math.pi / 6),
        math.sin(math.pi / 6),
    ]
    assert (
        admitted_limits(
            pitched, weather, request, ordinary, expanded, pitched=True
        ).max_module_steps
        == 841000
    )
    # A tilted mounting frame on a flat roof is a pitched-class surface, so the
    # flat envelope does not price it and the pitched envelope does.
    raised = deepcopy(inputs)
    raised["geometry"]["arrays"][0]["mount_tilt_deg"] = 10
    with pytest.raises(GeometricPvExpandedScopeRequired):
        admitted_limits(raised, weather, request, ordinary, expanded)
    assert (
        admitted_limits(
            raised, weather, request, ordinary, expanded, pitched=True
        ).max_module_steps
        == 841000
    )
    for changed in (deepcopy(inputs), deepcopy(occluded)):
        with pytest.raises(GeometricPvExpandedScopeRequired):
            admitted_limits(changed, weather, request, ordinary, expanded, pitched=True)
    near_vertical = deepcopy(pitched)
    near_vertical["geometry"]["roofs"][0]["v_axis_enu"] = [
        0,
        math.cos(math.radians(70)),
        math.sin(math.radians(70)),
    ]
    with pytest.raises(GeometricPvExpandedScopeRequired):
        admitted_limits(
            near_vertical, weather, request, ordinary, expanded, pitched=True
        )


def test_owned_complete_weather_to_profile_two_hour_energy_report_and_frozen_read(
    workspace: Workspace,
    owner: Actor,
    client: TestClient,
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    withdrawn = False

    def current(publication: Publication) -> dict[str, Any]:
        value = publication_manifest(publication.feed)
        for row in value["products"]:
            row["ready"]["engineering"] = True
        if withdrawn:
            value["products"] = [
                row
                for row in value["products"]
                if row.get("engineering_role") != "reference_pv_module"
            ]
        return value

    monkeypatch.setattr(Publication, "read", current)
    assert isinstance(client.app, FastAPI)
    products = ProductSources(client.app.state.planning_product_provider)
    template = panel_parameters()
    assert isinstance(template, dict)
    geo, par = geometry(), parameter_document()
    specification = template["specification"]
    assert isinstance(specification, dict)
    geo["module_specs"] = [{**specification, "id": "module"}]
    geo["arrays"][0].update(rows=1, columns=1, excluded_slots=[])
    parameter = template["parameters"]
    assert isinstance(parameter, dict)
    par["modules"] = [{**parameter, "module_spec_id": "module"}]
    project = workspace.create(
        owner,
        "Actual weather / synthetic one-module geometric scenario",
        {"geometry": geo},
        key="create",
    )
    source = WeatherImport(Assets(workspace), LIMITS).tmy(
        owner,
        project.id,
        PvSource(
            raw(), weather_request(), capture(), interpretation(), encode(PROVENANCE)
        ),
        key="weather",
    )
    options = scenario(par).model_copy(update={"weather_asset_id": source.id})
    project = workspace.revise(
        owner,
        project.id,
        1,
        {**project.inputs, "geometric_pv_preparation": options.model_dump(mode="json")},
        key="parameters",
        input_contract=GEOMETRIC_PV_INPUT_CONTRACT,
    )
    # Full8760 source / one synthetic module / explicit1+2 grids:43800
    # worst-case samples. These limits are this diagnostic's work policy.
    kernel = GeometricPvKernel(
        workspace,
        LIMITS,
        GeometricPvLimits(
            max_module_steps=9000,
            max_samples=45000,
            max_ray_face_checks=1_000_000,
            max_bounds_checks=1_000_000,
            index_leaf_size=2,
        ),
        products=products,
    )
    service = GeometricPvService(workspace, kernel, max_attempts=1)
    energy = EnergyService(
        workspace,
        EnergyKernel(workspace, TOLERANCE, max_intervals=9000, products=products),
        max_attempts=1,
    )
    reports = ReportService(
        workspace, ReportKernel(workspace, products), max_attempts=1
    )
    registry = service_registry(energy, None, reports=reports, geometric_pv=service)
    worker = Worker(
        Jobs(workspace),
        "geometric-full-source",
        {"evaluate": registry},
        lease_seconds=30,
        heartbeat_seconds=5,
        retry_seconds=1,
        routing=registry.routing(1),
    )
    app = create_private_app(
        workspace,
        energy,
        credential=lambda: TOKEN,
        limits=HttpLimits(100_000, 10_000, 2, 32),
        product_provider=client.app.state.planning_product_provider,
        geometric_pv=service,
        reports=reports,
    )
    with pytest.raises(NotFound):
        service.evaluate(Actor("user", "foreign"), project.id, 2, key="foreign")
    with TestClient(app) as http:
        command = {
            "schema_version": 1,
            "project_id": project.id,
            "expected_revision": 2,
            "key": "full-geometric",
        }
        reply = http.post("/runs/geometric-pv", json=command, headers=headers(owner))
        assert reply.status_code == 200, reply.text
        run_id = reply.json()["id"]
        assert worker.run_once()
        run = workspace.run(owner, run_id)
        assert run.state == "succeeded", run.error
        assert run.result is not None
        result = run.result
        asset = Assets(workspace).get(
            owner, project.id, str(cast(Object, result["prepared_asset"])["id"])
        )
        profile = prepared_profile(
            workspace.blobs, asset.content_sha256, asset.metadata
        )
        assert len(profile.intervals) == 8760
        assert profile.intervals[0].start.isoformat() == "2023-01-01T00:00:00+00:00"
        assert profile.intervals[-1].end.isoformat() == "2024-01-01T00:00:00+00:00"
        assert cast(Object, asset.metadata["weather"])["interval_count"] == 8760
        # profile_summary carries the exact-model total. The separately stored
        # energy is platform-stable spelled, so comparison uses its bound.
        assert math.isclose(
            float(cast(float, cast(Object, result["profile_summary"])["energy_kwh"])),
            profile.total_kwh,
            rel_tol=2e-9,
            abs_tol=1e-12,
        )
        assert (
            http.post(
                "/operations/replay/runs/geometric-pv",
                json=command,
                headers=headers(owner),
            ).json()["result"]["id"]
            == run_id
        )
    # A read and downstream workers consume the original complete output.
    # A second call to the numerical producer would be a product defect.
    import linker_engine.planning.geometric_pv_job as job

    def no_recompute(*args: Any, **kwargs: Any) -> None:
        pytest.fail("frozen profile/report tried to rerun PV generation")

    monkeypatch.setattr(job, "generate_geometric_pv", no_recompute)
    preview = ProfilePreview(Assets(workspace)).page(
        owner, project.id, asset.id, offset=3995, page_size=2
    )

    # One report reads the same retained artifacts for the profile, the rows and
    # the component list. A shared reader must reach the store once per artifact
    # even though each consumer re-verifies the manifest.
    class CountingBlobs:
        def __init__(self, blobs: Any) -> None:
            self.blobs = blobs
            self.reads: list[str] = []

        def read(self, sha256: str) -> bytes:
            self.reads.append(sha256)
            return cast(bytes, self.blobs.read(sha256))

        def object(self, sha256: str) -> Object:
            raise AssertionError("the shared reader verifies through read")

    store = CountingBlobs(workspace.blobs)
    shared = FrozenDocuments(store)  # type: ignore[arg-type]
    geometric_pv_reference(
        workspace.blobs, asset.content_sha256, asset.metadata, shared
    )
    prepared_profile(workspace.blobs, asset.content_sha256, asset.metadata, shared)
    bundle = reference_bundle(
        workspace.blobs, asset.content_sha256, asset.metadata, shared
    )
    pv_components(
        workspace.blobs,
        asset.content_sha256,
        asset.metadata,
        documents=shared,
        geometric_bundle=bundle,
    )
    dependencies = cast(Object, asset.metadata["dependencies"])
    assert sorted(store.reads) == sorted(
        [asset.content_sha256, *cast(list[str], list(dependencies.values()))]
    )
    with pytest.raises(EvidenceMissing):
        profile_dependencies(asset, "pv_available_dc", project.inputs, workspace.blobs)
    changed = {**project.inputs, "geometry": {}}
    with pytest.raises(InvalidInput):
        profile_dependencies(asset, "pv_available_ac", changed, workspace.blobs)
    with pytest.raises(ProjectInputContractRequired):
        workspace.revise(
            owner,
            project.id,
            2,
            {"geometry": geo},
            key="old-editor",
            input_contract=DIRECT_BEAM_INPUT_CONTRACT,
        )
    tampered = {
        **asset.metadata,
        "interpretation": {
            **cast(Object, asset.metadata["interpretation"]),
            "interval_count": 2,
        },
    }
    with pytest.raises(VersionUnavailable, match="summary"):
        prepared_profile(workspace.blobs, asset.content_sha256, tampered)
    before_project = project_view(project)
    assets = Assets(workspace)
    imported = {}
    for role, power in (("gross_load", 2), ("aux_ac", 0)):
        data = f"time,power\n2023-06-16T11:00:00Z,{power}\n2023-06-16T12:00:00Z,{power}\n".encode()
        imported[role] = (
            ProfileImport(assets)
            .csv(
                owner,
                project.id,
                data,
                CsvMapping(
                    "time",
                    "power",
                    cast(Measurement, role),
                    "interval_average_kw",
                    "start",
                    "UTC",
                    "synthetic",
                    3600,
                    ",",
                    ".",
                ),
                SYNTHETIC,
                key=role,
            )
            .id
        )
    battery = assets.add(
        owner,
        project.id,
        encode(
            {**BATTERY, "usable_window_kwh": 0, "charge_ac_kw": 0, "discharge_ac_kw": 0}
        ),
        "application/json",
        "battery_parameters_v1",
        {"retention": "permanent", "provenance": SYNTHETIC},
        key="battery",
    )
    project = workspace.revise(
        owner,
        project.id,
        2,
        {
            **project.inputs,
            "profile_selections": {
                "schema_version": 1,
                "selected": {"pv_available_ac": asset.id},
            },
            "energy_replay": {
                "schema_version": 1,
                "gross_load_asset_id": imported["gross_load"],
                "aux_ac_asset_id": imported["aux_ac"],
                "critical_load_asset_id": None,
                "pv_available_asset_id": asset.id,
                "battery_parameters_asset_id": battery.id,
                "initial_inventory": {
                    "pv_kwh": 0,
                    "grid_kwh": 0,
                    "initial_unknown_kwh": 0,
                    "basis": "synthetic_fixture",
                    "source_note": "No battery",
                },
                "schedule": [
                    {
                        "start_utc": "2023-06-16T11:00:00Z",
                        "end_utc": "2023-06-16T13:00:00Z",
                        "mode": "connected",
                        "reserve_kwh": 0,
                        "import_cap_kw": None,
                        "export_cap_kw": None,
                        "pv_enabled": True,
                        "allow_grid_charge": False,
                    }
                ],
                "controller": "self_consumption_with_reserve_v1",
                "terminal_min_kwh": 0,
            },
        },
        key="adopt-and-scenario",
        input_contract=GEOMETRIC_PV_INPUT_CONTRACT,
    )
    check_profile_selections(assets, owner, project.id, project.inputs)
    energy_run = energy.evaluate(owner, project.id, 3, key="energy")
    assert worker.run_once()
    energy_result = workspace.run(owner, energy_run.id)
    assert energy_result.state == "succeeded", energy_result.error
    assert energy_result.result is not None
    metrics = cast(Object, energy_result.result["metrics"])
    selected_pv = sum(profile.values_kw[3995:3997])
    assert metrics["gross_load_kwh"] == 4
    assert metrics["solar_load_kwh"] == pytest.approx(selected_pv, abs=1e-7)
    assert metrics["grid_import_kwh"] == pytest.approx(4 - selected_pv, abs=1e-7)
    report = reports.evaluate(
        owner,
        project.id,
        3,
        ReportOptions(
            locale="de",
            pv_run_id=run.id,
            energy_run_id=energy_result.id,
            equipment_run_id=None,
            logo=None,
        ),
        key="report",
    )
    assert worker.run_once()
    report_run = workspace.run(owner, report.id)
    assert report_run.state == "succeeded", report_run.error
    assert report_run.result is not None
    sections = cast(list[Object], cast(Object, report_run.result["report"])["sections"])
    assert any(
        str(section["id"]).startswith("geometric-pv-reference-") for section in sections
    )
    for selected in (run, report_run):
        with patch.object(workspace.blobs, "read", wraps=workspace.blobs.read) as reads:
            context = assistant_context(
                workspace, owner, project.id, selected.revision, [selected.id], "en"
            )
        if selected.id == run.id:
            assert reads.call_args_list.count(call(asset.content_sha256)) == 1
        assert "uniform" in str(context)
        assert "latitude_deg" not in str(context) and weather_request().url not in str(
            context
        )
        assert "SARAH3" in str(context)
    groups = cast(
        list[Object], cast(Object, calculation_sources(workspace, report_run))["groups"]
    )
    pv_source = next(group for group in groups if group["kind"] == "pv")
    energy_source = next(group for group in groups if group["kind"] == "energy")
    assert pv_source["radiation_database"] == "PVGIS-SARAH3"
    assert pv_source["synthetic_calculation_year"] == 2023
    assert (
        cast(list[Object], pv_source["periods_utc"])[0]["start_utc"]
        == "2023-01-01T00:00:00+00:00"
    )
    assert (
        cast(list[Object], energy_source["periods_utc"])[0]["start_utc"]
        == "2023-06-16T11:00:00+00:00"
    )
    withdrawn = True
    assert service.evaluate(owner, project.id, 2, key="full-geometric").id == run.id
    products.check_profile(asset.metadata)
    withdrawn = False
    # Native seam for browser readers: actual completed objects and hashes;
    # no provider originals, runtime bytes or live site/customer claim.
    # Every key of the committed browser fixture is produced here, so the
    # fixture can be regenerated from this test instead of being hand-edited.
    seam = {
        "project": before_project,
        "run": run_view(run),
        "weather_asset": asset_view(source),
        "profile_asset": asset_view(asset),
        "profile_preview": preview,
        "profile_preview_initial": ProfilePreview(Assets(workspace)).page(
            owner, project.id, asset.id, offset=0, page_size=2
        ),
        "report_run": run_view(report_run),
        "run_assistant": assistant_context(
            workspace, owner, project.id, run.revision, [run.id], "en"
        ),
        "report_run_assistant": assistant_context(
            workspace, owner, project.id, report_run.revision, [report_run.id], "en"
        ),
        "calculation_sources": calculation_sources(workspace, report_run),
        "source_note": "Actual retained complete weather; synthetic one-module layout and declared scenario; native task/asset/report, not site/equipment approval",
    }
    out = tmp_path / "geometric-pv-native-seam.json"
    out.write_text(json.dumps(seam, ensure_ascii=False, indent=2) + "\n")
    print(f"GEOMETRIC_NATIVE_SEAM={out}")


def test_new_manifest_freezes_the_requested_generation_model(
    workspace: Workspace,
    owner: Actor,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    sha = workspace.blobs.put(b"{}")

    class Source:
        content_sha256 = sha
        metadata_sha256 = sha

    monkeypatch.setattr(
        "linker_engine.planning.geometric_pv_job.selected_source",
        lambda *_args: Source(),
    )
    kernel = GeometricPvKernel(
        workspace,
        LIMITS,
        GeometricPvLimits(
            max_module_steps=10,
            max_samples=100,
            max_ray_face_checks=1000,
            max_bounds_checks=1000,
            index_leaf_size=2,
        ),
        products=ProductSources(lambda: cast(Any, object())),
    )
    monkeypatch.setattr(
        kernel.products, "pv_basis", lambda _inputs: {"module": "frozen"}
    )
    service = GeometricPvService(workspace, kernel, max_attempts=1)
    registry = ExecutionRegistry(kernel)
    routing = registry.routing(1)
    assert kernel.execution_key_for(MODEL_V1) in routing.execution_keys
    assert kernel.execution_key_for(MODEL_V2) in routing.execution_keys
    assert registry._by_key[kernel.execution_key_for(MODEL_V2)] is kernel

    def enqueue(model_request: object, key: str) -> Object:
        document = cast(Object, cast(Any, model_request).model_dump(mode="json"))
        model = cast(str, document["model"])
        project = workspace.create(
            owner,
            key,
            {"geometric_pv_preparation": document, "geometry": geometry()},
            key=key,
            input_contract=GEOMETRIC_PV_INPUT_CONTRACT,
        )
        run = service.evaluate(owner, project.id, 1, key=key)
        models = cast(Object, cast(Object, run.manifest["context"])["models"])
        assert models["generation"] == model
        with workspace.database.read() as connection:
            route = cast(
                Any,
                connection.execute(
                    "SELECT evaluation_routes.execution_sha256 FROM evaluation_routes "
                    "JOIN jobs ON jobs.id=evaluation_routes.job_id WHERE jobs.run_id=?",
                    (run.id,),
                ).fetchone(),
            )
        assert route is not None
        assert route["execution_sha256"] == kernel.execution_key_for(model)
        return run.manifest

    retained = enqueue(scenario(parameter_document()), "freeze-v1")
    current = enqueue(perez_request(perez_parameters()), "freeze-v2")
    retained_models = cast(Object, cast(Object, retained["context"])["models"])
    current_models = cast(Object, cast(Object, current["context"])["models"])
    assert retained_models["generation"] == MODEL_V1
    assert current_models["generation"] == MODEL_V2
    assert kernel.execution_key_for(MODEL_V1) != kernel.execution_key_for(MODEL_V2)


@pytest.mark.parametrize(
    "mode",
    [
        "ordinary",
        pytest.param("clear-flat-roof", marks=pytest.mark.ci_expensive),
        "budget-tamper",
        pytest.param("pitched", marks=pytest.mark.ci_expensive),
    ],
)
def test_series_iv_complete_weather_worker_freezes_wiring_and_supports_energy_and_report(
    workspace: Workspace,
    owner: Actor,
    client: TestClient,
    monkeypatch: pytest.MonkeyPatch,
    mode: str,
) -> None:
    from linker_engine.planning.equipment_kernel import EquipmentKernel
    from linker_engine.planning.equipment_service import EquipmentService
    from linker_engine.planning.geometric_pv_inputs import (
        ELECTRICAL_V3,
        MODEL_V3,
        POLICY_V2,
        GeometricPvInputs,
    )
    from linker_engine.planning.geometric_pv_limits import (
        ClearFlatRoofLimits,
        ClearPitchedRoofLimits,
    )
    from linker_engine.planning.geometry import panel_poses, read_geometry

    from .test_country_rules import rule_input
    from .test_equipment import inputs as equipment_inputs
    from .test_geometric_pv import perez_parameters
    from .test_grid_connection import declared

    def current(publication: Publication) -> dict[str, Any]:
        value = publication_manifest(publication.feed)
        for row in value["products"]:
            row["ready"]["engineering"] = True
        return value

    monkeypatch.setattr(Publication, "read", current)
    assert isinstance(client.app, FastAPI)
    products = ProductSources(client.app.state.planning_product_provider)
    provider = client.app.state.planning_product_provider()
    feed = provider.publication.feed
    feed.update(figure_projection_version=2, compatibility_origin="woocommerce")
    template = panel_parameters(electrical=True)
    expanded = mode in ("clear-flat-roof", "budget-tamper")
    pitched = mode == "pitched"
    large = expanded or pitched
    geo = geometry()
    geo["module_specs"] = [{**template["specification"], "id": "module"}]
    if large:
        geo["roofs"][0]["boundary_uv"] = [[0, 0], [40, 0], [40, 40], [0, 40]]
    if pitched:
        geo["roofs"][0]["v_axis_enu"] = [
            0,
            math.cos(math.pi / 6),
            math.sin(math.pi / 6),
        ]
    geo["arrays"][0].update(
        rows=8 if large else 1,
        columns=12 if large else 6,
        excluded_slots=[],
    )
    ids: list[Json] = [
        pose.id for pose in panel_poses(read_geometry(geo)) if pose.included
    ]
    selection = equipment_inputs(feed, 3)["equipment_selection"]
    selection["pv_dc_kw"] = 44.16 if large else 2.76
    if large:
        inverter = next(
            product for product in feed["products"] if product["id"] == 1961
        )
        revisions = selection["product_revisions"]
        revisions.pop(str(selection["inverter_product_id"]))
        revisions["1961"] = inverter["product_revision"]
        selection["inverter_product_id"] = 1961
    wiring: Object = {
        "schema_version": 1,
        "inverter_product_id": 1961 if large else 4107,
        "minimum_ambient_c": None,
        "temperature_source": None,
        "strings": (
            [
                {
                    "id": f"s{i + 1}",
                    "mppt": i + 1,
                    "input": 1,
                    "module_ids": ids[i * 16 : (i + 1) * 16],
                }
                for i in range(6)
            ]
            if large
            else [{"id": "s1", "mppt": 1, "input": 1, "module_ids": ids}]
        ),
    }
    country = declared(country="DE", complete=True)
    rules = rule_input(
        "de_pv_installed",
        power_kw=44.16 if large else 2.76,
        de_before_control_test=True,
        de_remuneration="feed_in_or_tenant",
    )
    project = workspace.create(
        owner,
        "Berlin weather, cited equipment and declared country rules; synthetic layout",
        {
            **country,
            "country_rule_inputs": rules,
            "geometry": geo,
            "equipment_selection": selection,
            "pv_string_plan": wiring,
        },
        key="series-create",
        input_contract="project_panel_parameters_v1",
    )
    source = WeatherImport(Assets(workspace), LIMITS).tmy(
        owner,
        project.id,
        PvSource(
            raw(), weather_request(), capture(), interpretation(), encode(PROVENANCE)
        ),
        key="series-weather",
    )
    par = perez_parameters()
    par["modules"] = [{**template["parameters"], "module_spec_id": "module"}]
    par["converters"][0]["input_assumption"] = (
        "one_string_per_tracker_independent_mpp_sum"
    )
    if large:
        par["converters"][0]["reference_dc_power_w"] = 50000
    request = GeometricPvInputs.read(
        {
            "schema_version": 1,
            "model": MODEL_V3,
            "weather_asset_id": source.id,
            "sampling": {"coarse_cells_per_edge": 1, "fine_cells_per_edge": 2},
            "diffuse_policy": POLICY_V2,
            "thermal_policy": "sapm_from_module_mean_poa_v1",
            "electrical_policy": ELECTRICAL_V3,
            "parameters": par,
        }
    )
    project = workspace.revise(
        owner,
        project.id,
        1,
        {**project.inputs, "geometric_pv_preparation": request.model_dump(mode="json")},
        key="series-parameters",
        input_contract="project_panel_parameters_v1",
    )
    kernel = GeometricPvKernel(
        workspace,
        LIMITS,
        GeometricPvLimits(
            max_module_steps=220000 if large else 60000,
            max_samples=2000000 if large else 300000,
            max_ray_face_checks=20000000 if large else 10000000,
            max_bounds_checks=50000000 if large else 10000000,
            index_leaf_size=8 if large else 2,
        ),
        products=products,
        expanded_limits=ClearFlatRoofLimits(
            max_module_steps=841000,
            max_samples=4300000,
            max_modules=96,
            max_strings=6,
            max_weather_rows=8760,
        )
        if expanded
        else None,
        pitched_limits=ClearPitchedRoofLimits(
            max_module_steps=841000,
            max_samples=4300000,
            max_modules=96,
            max_strings=6,
            max_weather_rows=8760,
        )
        if pitched
        else None,
    )
    service = GeometricPvService(workspace, kernel, max_attempts=1)
    energy = EnergyService(
        workspace,
        EnergyKernel(workspace, TOLERANCE, max_intervals=9000, products=products),
        max_attempts=1,
    )
    reports = ReportService(
        workspace, ReportKernel(workspace, products), max_attempts=1
    )
    equipment = EquipmentService(
        workspace, EquipmentKernel(workspace, products), max_attempts=1
    )
    registry = service_registry(
        energy, None, equipment=equipment, reports=reports, geometric_pv=service
    )
    worker = Worker(
        Jobs(workspace),
        "series-full-source",
        {"evaluate": registry},
        lease_seconds=60,
        heartbeat_seconds=5,
        retry_seconds=1,
        routing=registry.routing(1),
    )
    source_revision = 2
    if expanded:
        from copy import deepcopy

        from linker_engine.planning.errors import GeometricPvExpandedScopeRequired

        bad_inputs = cast(dict[str, Any], deepcopy(project.inputs))
        bad_inputs["geometry"]["arrays"][0]["mount_tilt_deg"] = 10
        bad = workspace.revise(
            owner,
            project.id,
            source_revision,
            bad_inputs,
            key="series-outside-scope",
            input_contract="project_panel_parameters_v1",
        )
        with pytest.raises(GeometricPvExpandedScopeRequired):
            service.evaluate(owner, project.id, bad.revision, key="series-rejected")
        project = workspace.revise(
            owner,
            project.id,
            bad.revision,
            project.inputs,
            key="series-recovered",
            input_contract="project_panel_parameters_v1",
        )
        source_revision = project.revision
    queued = service.evaluate(owner, project.id, source_revision, key="series-full")
    from linker_engine.planning.execution_identity import execution_key

    frozen_context = cast(Object, queued.manifest["context"])
    assert execution_key(frozen_context) == kernel.execution_key_for(
        MODEL_V3, expanded=large, pitched=pitched
    )
    if not large:
        assert "execution_class" not in cast(Object, frozen_context["parameters"])
    if large:
        frozen_assets = cast(Object, cast(Object, queued.manifest["context"])["assets"])
        budget_sha = str(frozen_assets["work_budget"])
        budget = workspace.blobs.object(budget_sha)
        assert budget["profile"] == (
            "clear_pitched_roof_v1" if pitched else "clear_flat_roof_v1"
        )
        assert cast(Object, budget["limits"])["max_module_steps"] == 841000
        if mode == "budget-tamper":
            original_object = workspace.blobs.object

            def altered(sha: str) -> Object:
                if sha == budget_sha:
                    return {**budget, "profile": "different"}
                return original_object(sha)

            with monkeypatch.context() as changed_budget:
                changed_budget.setattr(workspace.blobs, "object", altered)
                assert worker.run_once()
            rejected = workspace.run(owner, queued.id)
            assert rejected.state == "failed"
            assert cast(Object, rejected.error)["code"] == "version_unavailable"
            return
    assert worker.run_once()
    completed = workspace.run(owner, queued.id)
    assert completed.state == "succeeded", completed.error
    assert completed.result is not None
    asset = Assets(workspace).get(
        owner, project.id, str(cast(Object, completed.result["prepared_asset"])["id"])
    )
    profile = prepared_profile(workspace.blobs, asset.content_sha256, asset.metadata)
    assert len(profile.intervals) == 8760
    assert profile.total_kwh > 0
    bundle = reference_bundle(
        workspace.blobs,
        asset.content_sha256,
        asset.metadata,
        include_modules=not large,
    )
    assert (
        cast(Object, cast(Object, bundle["inputs"])["electrical_inputs"])[
            "pv_string_plan"
        ]
        == wiring
    )
    changed: Object = {**project.inputs, "pv_string_plan": {**wiring, "strings": []}}
    with pytest.raises(InvalidInput, match="equipment or string assignments"):
        profile_dependencies(asset, "pv_available_ac", changed, workspace.blobs)
    if mode == "ordinary":
        from .report_source_permissions import verify_series_report_permissions

        verify_series_report_permissions(
            reports, worker, owner, completed, asset, monkeypatch
        )
    with pytest.raises(ProjectInputContractRequired):
        workspace.revise(
            owner,
            project.id,
            source_revision,
            project.inputs,
            key="old-series-editor",
            input_contract=GEOMETRIC_PV_INPUT_CONTRACT,
        )
    from linker_engine.planning.project_input_contracts import MATERIALS_INPUT_CONTRACT

    for key, attempted in (
        ("preserve-both", project.inputs),
        (
            "remove-country",
            {k: v for k, v in project.inputs.items() if k != "country_rule_inputs"},
        ),
        (
            "remove-series",
            {
                k: v
                for k, v in project.inputs.items()
                if k != "geometric_pv_preparation"
            },
        ),
    ):
        with pytest.raises(ProjectInputContractRequired):
            workspace.revise(
                owner,
                project.id,
                source_revision,
                attempted,
                key=key,
                input_contract=MATERIALS_INPUT_CONTRACT,
            )
    assert workspace.get(owner, project.id).revision == source_revision
    assets = Assets(workspace)
    imported: dict[str, str] = {}
    for role, power in (("gross_load", 2), ("aux_ac", 0)):
        data = (
            (
                "time,power\n"
                + "".join(
                    f"{interval.start.isoformat()},{power}\n"
                    for interval in profile.intervals
                )
            ).encode()
            if large
            else f"time,power\n2023-06-16T11:00:00Z,{power}\n2023-06-16T12:00:00Z,{power}\n".encode()
        )
        imported[role] = (
            ProfileImport(assets)
            .csv(
                owner,
                project.id,
                data,
                CsvMapping(
                    "time",
                    "power",
                    cast(Measurement, role),
                    "interval_average_kw",
                    "start",
                    "UTC",
                    "synthetic",
                    3600,
                    ",",
                    ".",
                ),
                SYNTHETIC,
                key="series-" + role,
            )
            .id
        )
    battery = assets.add(
        owner,
        project.id,
        encode(BATTERY),
        "application/json",
        "battery_parameters_v1",
        {"retention": "permanent", "provenance": SYNTHETIC},
        key="series-battery",
    )
    project = workspace.revise(
        owner,
        project.id,
        source_revision,
        {
            **project.inputs,
            "profile_selections": {
                "schema_version": 1,
                "selected": {"pv_available_ac": asset.id},
            },
            "energy_replay": {
                "schema_version": 1,
                "gross_load_asset_id": imported["gross_load"],
                "aux_ac_asset_id": imported["aux_ac"],
                "critical_load_asset_id": None,
                "pv_available_asset_id": asset.id,
                "battery_parameters_asset_id": battery.id,
                "initial_inventory": {
                    "pv_kwh": 0,
                    "grid_kwh": 0,
                    "initial_unknown_kwh": 0,
                    "basis": "synthetic_fixture",
                    "source_note": "Initially empty synthetic battery",
                },
                "schedule": [
                    {
                        "start_utc": profile.intervals[0].start.isoformat()
                        if large
                        else "2023-06-16T11:00:00Z",
                        "end_utc": profile.intervals[-1].end.isoformat()
                        if large
                        else "2023-06-16T13:00:00Z",
                        "mode": "connected",
                        "reserve_kwh": 0,
                        "import_cap_kw": None,
                        "export_cap_kw": None,
                        "pv_enabled": True,
                        "allow_grid_charge": False,
                    }
                ],
                "controller": "self_consumption_with_reserve_v1",
                "terminal_min_kwh": 0,
            },
        },
        key="series-energy-inputs",
        input_contract="project_panel_parameters_v1",
    )
    energy_revision = source_revision + 1
    energy_run = energy.evaluate(
        owner, project.id, energy_revision, key="series-energy"
    )
    assert worker.run_once()
    energy_result = workspace.run(owner, energy_run.id)
    assert energy_result.state == "succeeded", energy_result.error
    metrics = cast(Object, cast(Object, energy_result.result)["metrics"])
    assert metrics[
        "pv_direct_load_kwh" if large else "solar_load_kwh"
    ] == pytest.approx(
        sum(
            min(2, value)
            for value in (profile.values_kw if large else profile.values_kw[3995:3997])
        ),
        abs=1e-7,
    )
    assert cast(float, metrics["pv_charge_ac_kwh"]) > 0
    equipment_run = equipment.evaluate(
        owner, project.id, energy_revision, key="series-equipment"
    )
    assert worker.run_once()
    assert workspace.run(owner, equipment_run.id).state == "succeeded"
    report = reports.evaluate(
        owner,
        project.id,
        energy_revision,
        ReportOptions(
            locale="de",
            pv_run_id=queued.id,
            energy_run_id=energy_run.id,
            equipment_run_id=equipment_run.id,
            logo=None,
        ),
        key="series-report",
    )
    import time

    report_started = time.monotonic()
    assert worker.run_once()
    print(f"SERIES_REPORT_WORKER_SECONDS={time.monotonic() - report_started:.3f}")
    report_run = workspace.run(owner, report.id)
    assert report_run.state == "succeeded", report_run.error
    report_result = cast(Object, report_run.result)
    sections = cast(list[Object], cast(Object, report_result["report"])["sections"])
    section = next(
        item
        for item in sections
        if str(item["id"]).startswith("geometric-pv-reference-")
    )
    assert "String-I–V" in str(section["title"])
    assert "Bypassdioden" in str(section["paragraphs"])
    import csv
    import hashlib
    import io

    from pypdf import PdfReader

    from linker_engine.planning.report_copy import text

    assert text("country_rule_de_eeg_export", "de") in str(sections)
    assert report_result["revision"] == energy_revision
    source_runs = cast(list[Object], report_result["source_runs"])
    assert {queued.id, energy_run.id, equipment_run.id} <= {
        row["run_id"] for row in source_runs
    }
    assert all(
        row["revision"] in (source_revision, energy_revision) for row in source_runs
    )
    attachments = cast(Object, report_result["prepared_attachments"])
    assert set(attachments) == {
        "bill_of_materials_csv",
        "country_rule_review_csv",
        "pv_series_csv",
    }
    report_source_sha = cast(Object, report_result["pinned_assets"])["report.source"]
    for item in attachments.values():
        entry = cast(Object, item)
        assert (
            cast(Object, cast(Object, entry["metadata"])["dependencies"])[
                "report_source"
            ]
            == report_source_sha
        )
        stored = Assets(workspace).content(owner, project.id, str(entry["id"]))
        assert hashlib.sha256(stored).hexdigest() == entry["content_sha256"]
    report_asset = Assets(workspace).get(
        owner, project.id, str(cast(Object, report_result["prepared_asset"])["id"])
    )
    pdf = workspace.blobs.read(report_asset.content_sha256)
    assert pdf.startswith(b"%PDF-")
    pdf_text = " ".join(
        page.extract_text() for page in PdfReader(io.BytesIO(pdf)).pages
    )
    assert text("country_rule_de_eeg_export", "de") in pdf_text
    assert "Bypassdioden" in pdf_text
    rules_asset = cast(Object, attachments["country_rule_review_csv"])
    country_bytes = Assets(workspace).content(owner, project.id, str(rules_asset["id"]))
    country_reader = csv.DictReader(io.StringIO(country_bytes.decode("utf-8-sig")))
    assert country_reader.fieldnames is not None
    country_reader.fieldnames = [
        name.rsplit(" [", 1)[1][:-1] for name in country_reader.fieldnames
    ]
    country_rows = list(country_reader)
    assert country_rows
    assert all(
        row["project_id"] == project.id
        and row["revision"] == str(energy_revision)
        and row["report_source_sha256"] == report_source_sha
        for row in country_rows
    )
    assert all(
        row["source_text_sha256"] and row["source_url"].startswith("https://")
        for row in country_rows
    )
    csv_asset = Assets(workspace).get(
        owner,
        project.id,
        str(cast(Object, attachments["bill_of_materials_csv"])["id"]),
    )
    assert workspace.blobs.read(csv_asset.content_sha256)
    series_asset = Assets(workspace).get(
        owner,
        project.id,
        str(cast(Object, attachments["pv_series_csv"])["id"]),
    )
    started = time.monotonic()
    content = workspace.blobs.read(series_asset.content_sha256)
    # Force the large-witness projection on this same frozen run and compare
    # the actual CSV bytes, not just summary values or row counts.
    from linker_engine.planning.geometric_pv_csv import series_csv
    from linker_engine.planning.storage import Blobs

    frozen_source = workspace.blobs.object(str(report_source_sha))
    if not large:
        with (
            monkeypatch.context() as forced,
            patch.object(
                workspace.blobs, "mapped", wraps=workspace.blobs.mapped
            ) as opened,
        ):
            forced.setattr(Blobs, "size", lambda _self, _sha: 97 * 1024 * 1024)
            assert (
                series_csv(
                    workspace.blobs,
                    cast(list[Any], frozen_source["geometric_pv_references"]),
                )
                == content
            )
            opened.assert_called_once_with(
                cast(Object, bundle["dependencies"])["model.witness"]
            )
    reader = csv.DictReader(io.StringIO(content.decode("utf-8")))
    if large:
        first = next(reader)
        assert json.loads(first["module_ids_json"]) == ids[:16]
        assert 1 + sum(1 for _ in reader) == 6 * 8760
        return
    rows = list(reader)
    print(
        f"SERIES_CSV_BYTES={len(content)} ROWS={len(rows)} READ_SECONDS={time.monotonic() - started:.3f}"
    )
    assert len(rows) == len(profile.intervals)
    row = rows[3995]
    witness = cast(Object, bundle["witness"])
    string = cast(list[Object], witness["strings"])[0]
    modules = cast(list[Object], witness["modules"])
    assert row["start_utc"] == profile.intervals[3995].start.isoformat()
    assert json.loads(row["module_ids_json"]) == string["module_ids"]
    assert json.loads(row["effective_irradiance_w_m2_json"]) == [
        cast(list[float], module["effective_irradiance_w_m2"])[3995]
        for module in modules
    ]
    assert (
        float(row["string_current_a"]) == cast(list[float], string["current_a"])[3995]
    )
    assert (
        float(row["string_voltage_v"]) == cast(list[float], string["voltage_v"])[3995]
    )
    assert (
        float(row["scenario_total_ac_w"])
        == cast(list[float], witness["available_ac_w"])[3995]
    )
    from .report_source_permissions import verify_historical_series_permissions

    verify_historical_series_permissions(
        energy, reports, worker, owner, energy_result, asset, monkeypatch
    )
