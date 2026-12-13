"""Read immutable results through the private assistant endpoint with a local workspace."""

from dataclasses import replace

import pytest

from linker_engine.planning.canonical import Json, Object
from linker_engine.planning.jobs import Jobs
from linker_engine.planning.records import Context, Project
from linker_engine.planning.workspace import Workspace

from .conftest import FixtureObject
from .test_private_http import FOREIGN, USER, Rig, headers
from .test_private_http import rig as rig


def _publish(
    workspace: Workspace,
    project: Project,
    context: Context,
    result: Object,
    *,
    key: str = "run",
) -> str:
    run = workspace.evaluate(
        USER, project.id, project.revision, context, key=key, max_attempts=1
    )
    jobs = Jobs(workspace)
    lease = jobs.claim("synthetic", kinds=("evaluate",), lease_seconds=30)
    assert lease is not None and lease.run_id == run.id
    jobs.complete(
        lease,
        {
            "schema": 1,
            "project_id": project.id,
            "revision": project.revision,
            "input_sha256": project.input_sha256,
            "manifest_sha256": run.manifest_sha256,
            "runtime_sha256": context.code_sha256,
            **result,
        },
    )
    return run.id


def _refused(rig: Rig, project: Project, run_id: str) -> None:
    response = rig.client.post(
        "/projects/assistant",
        headers=headers(USER),
        json={
            "schema_version": 1,
            "project_id": project.id,
            "revision": project.revision,
            "run_ids": [run_id],
            "locale": "en",
        },
    )
    assert response.status_code == 422
    assert response.json() == {"error": {"code": "invalid_input"}}
    assert response.headers["cache-control"] == "no-store, private"


@pytest.mark.parametrize(
    ("field", "value"),
    [
        ("project_id", "different"),
        ("revision", 2),
        ("revision", True),
        ("input_sha256", "b" * 64),
        ("manifest_sha256", "c" * 64),
        ("runtime_sha256", "d" * 64),
    ],
)
def test_immutable_result_identity_must_match_its_run(
    rig: Rig, context: Context, field: str, value: Json
) -> None:
    workspace = rig.workspace
    project = workspace.create(USER, "Synthetic site", {}, key="project")
    if field == "project_id":
        value = workspace.create(FOREIGN, "Other customer", {}, key="foreign").id
    run_id = _publish(
        workspace,
        project,
        context,
        {
            "kind": "single_ac_energy_replay_v1",
            "metrics": {"load_kwh": 42},
            field: value,
        },
    )
    _refused(rig, project, run_id)


@pytest.mark.parametrize("omitted", [True, False])
def test_even_without_materials_a_frozen_report_requires_its_own_source(
    rig: Rig, context: Context, omitted: bool
) -> None:
    workspace = rig.workspace
    project = workspace.create(USER, "Saved report", {}, key="project")
    source: Object = {
        "project_id": project.id,
        "revision": 1,
        "input_sha256": project.input_sha256,
        "pv": None,
        "energy": None,
    }
    pinned = workspace.blobs.put_object(source)
    # Both sources describe this revision, but only one was used in the run.
    other = workspace.blobs.put_object(
        {
            **source,
            "pv": {
                "summary": {
                    "start_utc": "2024-01-01T00:00:00Z",
                    "end_utc": "2025-01-01T00:00:00Z",
                }
            },
        }
    )
    run_id = _publish(
        workspace,
        project,
        replace(context, assets={"report.source": pinned}),
        {
            "kind": "planning_report_v1",
            "report": {"locale": "en", "sections": []},
            "dependencies": {} if omitted else {"report_source": other},
        },
    )
    _refused(rig, project, run_id)


@pytest.mark.parametrize("substitution", ["body", "reference", "materials"])
def test_report_evidence_cannot_change_or_disappear_on_read(
    rig: Rig, context: Context, substitution: str
) -> None:
    workspace = rig.workspace
    project = workspace.create(USER, "Saved evidence", {}, key="project")
    original: Object = {"locale": "en", "sections": []}
    changed: Object = {
        "locale": "en",
        "sections": [{"id": "foreign", "paragraphs": ["Other report"]}],
    }
    sha = workspace.blobs.put_object(original)
    dependencies: Object = {"report_model": sha}
    if substitution == "reference":
        dependencies["report_model"] = workspace.blobs.put_object(changed)
    if substitution == "materials":
        dependencies["materials_model"] = workspace.blobs.put_object({"lines": []})
    run_id = _publish(
        workspace,
        project,
        context,
        {
            "kind": "planning_report_v1",
            "report": changed if substitution == "body" else original,
            "report_sha256": sha,
            "dependencies": dependencies,
        },
    )
    _refused(rig, project, run_id)


def test_comparison_reads_each_saved_revision_and_report_source_once(
    rig: Rig, context: Context, monkeypatch: pytest.MonkeyPatch
) -> None:
    workspace = rig.workspace
    original = workspace.create(USER, "Synthetic comparison", {}, key="project")
    source = workspace.blobs.put_object(
        {
            "project_id": original.id,
            "revision": original.revision,
            "input_sha256": original.input_sha256,
            "pv": None,
            "energy": None,
        }
    )
    report = _publish(
        workspace,
        original,
        replace(context, assets={"report.source": source}),
        {
            "kind": "planning_report_v1",
            "report": {"locale": "en", "sections": []},
            "dependencies": {"report_source": source},
        },
    )
    energy = _publish(
        workspace,
        original,
        context,
        {"kind": "single_ac_energy_replay_v1", "metrics": {"load_kwh": 42}},
        key="other",
    )
    current = workspace.revise(USER, original.id, 1, {"edited": True}, key="edit")
    reads: list[str] = []
    read = workspace.blobs.read

    def counted(sha: str) -> bytes:
        reads.append(sha)
        return read(sha)

    monkeypatch.setattr(workspace.blobs, "read", counted)
    response = rig.post(
        "/projects/assistant",
        {
            "project_id": current.id,
            "revision": current.revision,
            "run_ids": [report, energy],
            "locale": "en",
        },
    )
    assert response["project"]["revision"] == 2
    report_view, energy_view = response["runs"]
    assert report_view["calculation_sources"] == {"schema_version": 1, "groups": []}
    assert energy_view["rows"][0] == {"label": "load_kwh", "value": "42 kWh"}
    assert all(
        row["revision"] == 1
        and not row["matches_view_revision"]
        and not row["is_current"]
        for row in response["runs"]
    )
    assert response["current_product_permission"] == "not_granted_by_this_context"
    assert [
        reads.count(sha)
        for sha in (current.input_sha256, original.input_sha256, source)
    ] == [1, 1, 1]


@pytest.mark.parametrize("archived", [False, True])
def test_comparison_keeps_each_retired_panel_rating_on_its_saved_revision(
    rig: Rig, context: Context, archived: bool
) -> None:
    from .test_pv_generation import geometry

    workspace = rig.workspace

    def inputs(power: int) -> Object:
        roof = geometry()
        roof["module_specs"][0].update(
            model="Oldmaker Series X",
            stc_power_w=power,
            source={
                "kind": "datasheet",
                "note": "Legacy fixture",
                "url": "https://example.org/old.pdf",
                "page": 2,
                "document_sha256": "a" * 64,
                "woo": {
                    "product_id": 180,
                    "product_revision": "a" * 64,
                    "reference_input_id": "old_panel_x",
                },
            },
        )
        return {"geometry": roof}

    def profile(project: Project) -> str:
        return _publish(
            workspace,
            project,
            context,
            {
                "kind": "prepare_roof_pv_reference_v1",
                "profile_summary": {"intervals": 2},
                "included_modules": [{"model": "Oldmaker Series X"}],
            },
            key=f"profile-{project.revision}",
        )

    earlier = workspace.create(USER, "Oldmaker Series X", inputs(420), key="project")
    initial = rig.post(
        "/projects/assistant",
        {
            "project_id": earlier.id,
            "revision": 1,
            "run_ids": [],
            "locale": "de",
            "unsaved_changes": True,
        },
    )
    assert "Oldmaker" not in str(initial) and "420 Wp" in initial["project"]["title"]
    assert initial["rows"] == initial["runs"] == []
    first = profile(earlier)
    latest = workspace.revise(USER, earlier.id, 1, inputs(460), key="edit")
    second = profile(latest)
    if archived:
        latest = workspace.revise(USER, earlier.id, 2, {}, key="archive")

    def view(run_ids: list[str], *, unsaved: bool = False) -> FixtureObject:
        return rig.post(
            "/projects/assistant",
            {
                "project_id": latest.id,
                "revision": latest.revision,
                "run_ids": run_ids,
                "locale": "en",
                "unsaved_changes": unsaved,
            },
        )

    response = view([first, second])
    old, new = response["runs"]
    assert "420 Wp" in str(old["rows"]) and "460 Wp" not in str(old["rows"])
    assert "460 Wp" in str(new["rows"]) and "420 Wp" not in str(new["rows"])
    reverse = view([second, first])
    assert reverse["runs"] == [new, old]
    empty = view([])
    dirty = view([], unsaved=True)
    assert dirty["status"] == "unsaved_changes" and dirty["runs"] == []
    for item in (response, reverse, empty, dirty):
        assert "Oldmaker" not in str(item)
        assert item["project"] == response["project"]
    if archived:
        assert "Wp" not in response["project"]["title"]
    else:
        assert "460 Wp" in response["project"]["title"]


def test_run_hidden_by_the_shared_budget_does_not_claim_available_details(
    rig: Rig, context: Context
) -> None:
    project = rig.workspace.create(USER, "Long comparison", {}, key="project")
    first = _publish(
        rig.workspace,
        project,
        context,
        {
            "kind": "single_ac_energy_replay_v1",
            "metrics": {f"record_{i}": i for i in range(260)},
        },
    )
    second = _publish(
        rig.workspace,
        project,
        context,
        {"kind": "single_ac_energy_replay_v1", "metrics": {"load_kwh": 17}},
        key="second",
    )
    response = rig.post(
        "/projects/assistant",
        {
            "project_id": project.id,
            "revision": project.revision,
            "run_ids": [first, second],
            "locale": "de",
        },
    )
    visible, omitted = response["runs"]
    assert response["truncated"] is True and len(visible["rows"]) == 256
    assert visible["details_available"] is True
    assert omitted["state"] == "succeeded" and omitted["truncated"] is True
    assert omitted["rows"] == [] and omitted["details_available"] is False


def test_current_result_cannot_omit_its_frozen_input_identity(
    rig: Rig, context: Context
) -> None:
    workspace = rig.workspace
    project = workspace.create(USER, "Current run", {}, key="project")
    run = workspace.evaluate(USER, project.id, 1, context, key="run", max_attempts=1)
    jobs = Jobs(workspace)
    lease = jobs.claim("synthetic", kinds=("evaluate",), lease_seconds=30)
    assert lease is not None
    jobs.complete(
        lease,
        {
            "schema": 1,
            "kind": "single_ac_energy_replay_v1",
            "project_id": project.id,
            "revision": project.revision,
            "manifest_sha256": run.manifest_sha256,
            "runtime_sha256": context.code_sha256,
            "metrics": {"load_kwh": 42},
        },
    )
    _refused(rig, project, run.id)


def test_saved_report_boolean_revision_is_not_revision_one(
    rig: Rig, context: Context
) -> None:
    workspace = rig.workspace
    project = workspace.create(USER, "Saved source", {}, key="project")
    source = workspace.blobs.put_object(
        {
            "project_id": project.id,
            "revision": True,
            "input_sha256": project.input_sha256,
            "pv": None,
            "energy": None,
        }
    )
    run_id = _publish(
        workspace,
        project,
        replace(context, assets={"report.source": source}),
        {
            "kind": "planning_report_v1",
            "report": {"locale": "en", "sections": []},
            "dependencies": {"report_source": source},
        },
    )
    _refused(rig, project, run_id)


def test_another_customers_run_is_indistinguishable_from_a_missing_one(
    rig: Rig, context: Context
) -> None:
    workspace = rig.workspace
    project = workspace.create(USER, "Mine", {}, key="mine")
    other = workspace.create(FOREIGN, "Private", {}, key="other")
    foreign = workspace.evaluate(
        FOREIGN, other.id, 1, context, key="other-run", max_attempts=1
    )
    for run_id in (foreign.id, "0" * 32):
        response = rig.client.post(
            "/projects/assistant",
            headers=headers(USER),
            json={
                "schema_version": 1,
                "project_id": project.id,
                "revision": project.revision,
                "run_ids": [run_id],
                "locale": "de",
            },
        )
        assert response.status_code == 404
        assert response.json() == {"error": {"code": "not_found"}}


def test_report_cannot_drop_both_result_markers_for_frozen_materials(
    rig: Rig, context: Context
) -> None:
    from linker_engine.planning.project_materials import project_materials

    workspace = rig.workspace
    project = workspace.create(USER, "Signed materials", {}, key="project")
    source: Object = {
        "project_id": project.id,
        "revision": project.revision,
        "input_sha256": project.input_sha256,
    }
    materials = project_materials(source)
    source["materials"] = materials
    source["dependencies"] = {"materials_model": workspace.blobs.put_object(materials)}
    pinned = workspace.blobs.put_object(source)
    report: Object = {"locale": "en", "sections": []}
    sha = workspace.blobs.put_object(report)
    run_id = _publish(
        workspace,
        project,
        replace(
            context,
            models={"materials": "project_materials_v3"},
            assets={"report.source": pinned},
        ),
        {
            "kind": "planning_report_v1",
            "report": report,
            "report_sha256": sha,
            "dependencies": {"report_source": pinned, "report_model": sha},
        },
    )
    _refused(rig, project, run_id)
