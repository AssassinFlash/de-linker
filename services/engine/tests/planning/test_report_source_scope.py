"""Historical reports bind only their selected runs and retained declarations."""

from collections import Counter

import pytest

from linker_engine.planning.assets import Assets
from linker_engine.planning.canonical import Object, encode
from linker_engine.planning.energy_kernel import EnergyKernel
from linker_engine.planning.energy_service import EnergyService
from linker_engine.planning.jobs import Jobs
from linker_engine.planning.product_sources import ProductSources
from linker_engine.planning.profile_import import ProfileImport
from linker_engine.planning.records import Actor, Project
from linker_engine.planning.report_inputs import ComparisonSelection, ReportOptions
from linker_engine.planning.report_kernel import ReportKernel, ReportService
from linker_engine.planning.report_sources import report_sources
from linker_engine.planning.worker import Worker
from linker_engine.planning.workspace import Workspace

from .conftest import FixtureObject, json_object, mapping_role
from .test_brief import incomplete_brief
from .test_energy_kernel import (
    BATTERY,
    PROVENANCE,
    TOLERANCE,
    create_scenario,
    mapping,
    worker,
)
from .test_equipment import feed as feed
from .test_equipment import inputs, plant_inputs
from .test_pvgis_roof_reference import prepared_reference_fixture
from .test_report_review import fixture_run


def comparison_request(
    workspace: Workspace, owner: Actor
) -> tuple[Project, ReportOptions]:
    project = create_scenario(workspace, owner)
    kernel = EnergyKernel(workspace, TOLERANCE, max_intervals=10)
    service = EnergyService(workspace, kernel, max_attempts=1)
    a = service.evaluate(owner, project.id, project.revision, key="report-a")
    assert worker(workspace, kernel).run_once()
    brief = incomplete_brief()
    brief["site"].update(country_code="FR", timezone="Europe/Paris", location_label="B")
    project = workspace.revise(
        owner,
        project.id,
        project.revision,
        {**project.inputs, "brief": brief},
        key="design-b",
    )
    b = service.evaluate(owner, project.id, project.revision, key="report-b")
    assert worker(workspace, kernel).run_once()
    options = ReportOptions(
        locale="en",
        energy_run_id=None,
        equipment_run_id=None,
        pv_run_id=None,
        logo=None,
        comparison=ComparisonSelection(baseline_run_id=a.id, candidate_run_id=b.id),
    )
    return project, options


@pytest.mark.parametrize("multi", [False, True])
def test_frozen_comparison_excludes_equipment_added_to_a_later_revision(
    workspace: Workspace, owner: Actor, feed: FixtureObject, multi: bool
) -> None:
    project, options = comparison_request(workspace, owner)
    selection = options.comparison
    assert selection is not None
    equipment: Object = (
        {"equipment_plant": plant_inputs(feed)} if multi else inputs(feed, 3)
    )
    active = workspace.revise(
        owner, project.id, project.revision, equipment, key="different-hardware"
    )
    source = json_object(
        report_sources(
            workspace,
            ProductSources(lambda: pytest.fail("unselected equipment")),
            owner,
            active,
            options,
        )
    )
    assert [s["run_id"] for s in source["source_runs"]] == [
        selection.baseline_run_id,
        selection.candidate_run_id,
    ]
    assert source["equipment"] is None and source["equipment_selection"] is None
    assert "equipment_plant" not in source


def test_two_consumers_share_one_verified_read_but_a_new_report_checks_again(
    workspace: Workspace, owner: Actor, monkeypatch: pytest.MonkeyPatch
) -> None:
    project, options = comparison_request(workspace, owner)
    selection = options.comparison
    assert selection is not None
    before = workspace.run(owner, selection.baseline_run_id)
    after = workspace.run(owner, selection.candidate_run_id)
    hashes = (before.result_sha256, after.result_sha256)
    assert all(hashes) and len(set(hashes)) == 2
    runtime = json_object(before.result)["pinned_assets"]["runtime_bundle"]
    assert runtime == json_object(after.result)["pinned_assets"]["runtime_bundle"]
    reads: Counter[str] = Counter()
    original = workspace.blobs.read

    def count(sha: str) -> bytes:
        reads[sha] += 1
        return original(sha)

    monkeypatch.setattr(workspace.blobs, "read", count)
    products = ProductSources(lambda: pytest.fail("read-only comparison"))
    for request in (1, 2):
        value = json_object(
            report_sources(workspace, products, owner, project, options)
        )
        for i, role in enumerate(("baseline", "candidate")):
            sha = hashes[i]
            assert sha is not None
            assert value["comparison"][role]["result_sha256"] == sha
            assert value["dependencies"][f"run.{i}.result"] == sha
            assert reads[sha] == request
        assert reads[runtime] == request


def test_equal_roof_bytes_do_not_merge_distinct_retained_asset_ids(
    workspace: Workspace, owner: Actor
) -> None:
    products = ProductSources(lambda: pytest.fail("declared panels"))
    project, original = prepared_reference_fixture(workspace, owner, products)
    assets = Assets(workspace)
    duplicate = assets.add(
        owner,
        project.id,
        workspace.blobs.read(original.content_sha256),
        original.media_type,
        original.purpose,
        original.metadata,
        key="reissued",
    )
    assert (
        original.id != duplicate.id
        and original.metadata_sha256 == duplicate.metadata_sha256
    )
    replay = fixture_run("energy-inputs.json")
    replay["schedule"][0].update(
        start_utc="2020-01-01T00:00:00Z", end_utc="2020-01-01T02:00:00Z"
    )
    for role, kw in (("gross_load", 2), ("aux_ac", 0)):
        profile = f"time,power\n2020-01-01T00:00:00Z,{kw}\n2020-01-01T01:00:00Z,{kw}\n".encode()
        replay[f"{role}_asset_id"] = (
            ProfileImport(assets)
            .csv(
                owner,
                project.id,
                profile,
                mapping(mapping_role(role)),
                PROVENANCE,
                key=role,
            )
            .id
        )
    replay["battery_parameters_asset_id"] = assets.add(
        owner,
        project.id,
        encode(BATTERY),
        "application/json",
        "battery_parameters_v1",
        {"retention": "permanent", "provenance": PROVENANCE},
        key="battery",
    ).id
    kernel = EnergyKernel(workspace, TOLERANCE, max_intervals=4, products=products)
    service = EnergyService(workspace, kernel, max_attempts=1)
    ids = []
    for asset in (original, duplicate):
        values: Object = {
            **project.inputs,
            "energy_replay": {**replay, "pv_available_asset_id": asset.id},
            "profile_selections": {
                "schema_version": 1,
                "selected": {"pv_available_ac": asset.id},
            },
        }
        project = workspace.revise(
            owner, project.id, project.revision, values, key=f"adopt-{asset.id}"
        )
        run = service.evaluate(
            owner, project.id, project.revision, key=f"use-{asset.id}"
        )
        assert worker(workspace, kernel).run_once()
        ids.append(run.id)
    options = ReportOptions(
        locale="en",
        energy_run_id=None,
        pv_run_id=None,
        equipment_run_id=None,
        logo=None,
        comparison=ComparisonSelection(baseline_run_id=ids[0], candidate_run_id=ids[1]),
    )
    source = json_object(report_sources(workspace, products, owner, project, options))
    refs = source["pvgis_roof_ac_references"]
    assert [r["asset_id"] for r in refs] == [original.id, duplicate.id]
    assert [r["used_by"][0]["run_id"] for r in refs] == ids
    assert [r["used_by"][0]["comparison_role"] for r in refs] == [
        "baseline",
        "candidate",
    ]
    assert "monthly_energy" not in source

    # A later draft may remove the roof entirely. Only the two retained
    # alternatives should determine what the report can describe.
    geometry = json_object(project.inputs["geometry"])
    current = workspace.revise(
        owner,
        project.id,
        project.revision,
        {**project.inputs, "geometry": {**geometry, "arrays": []}},
        key="remove-current-arrays",
    )
    reports = ReportService(
        workspace, ReportKernel(workspace, products), max_attempts=1
    )
    report = reports.evaluate(
        owner, current.id, current.revision, options, key="historical-report"
    )
    saved = workspace.blobs.object(
        json_object(report.manifest)["context"]["assets"]["report.source"]
    )
    for name in (
        "pvgis_roof_ac_references",
        "historical_woo_bases",
        "woo_bases",
        "comparison",
    ):
        assert saved[name] == source[name]
    renderer = Worker(
        Jobs(workspace),
        "historic-roof",
        {"evaluate": reports.kernel},
        lease_seconds=30,
        heartbeat_seconds=1,
        retry_seconds=1,
    )
    assert renderer.run_once()
    completed = workspace.run(owner, report.id)
    assert completed.state == "succeeded", completed.error
    pdf = json_object(completed.result)["prepared_asset"]["id"]
    assert assets.content(owner, current.id, pdf).startswith(b"%PDF-")
