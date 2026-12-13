"""A valid hash identifies stored bytes; the assistant still has to validate their shape."""

from dataclasses import replace

import pytest

from linker_engine.planning.canonical import Object
from linker_engine.planning.records import Context, Project

from .conftest import FixtureObject
from .test_assistant_snapshots import _publish, _refused
from .test_private_http import USER, Rig
from .test_private_http import rig as rig

_SECTION: FixtureObject = {"id": "summary", "title": "Saved output"}


@pytest.mark.parametrize(
    "malformed",
    [
        {"sections": [None]},
        {"sections": None},
        {"sections": [{"id": [], "title": "Saved output"}]},
        {"sections": [{**_SECTION, "paragraphs": "customer input"}]},
        {"sections": [{**_SECTION, "rows": [None]}]},
        {"sections": [{**_SECTION, "rows": [{"label": "missing value"}]}]},
        {"sections": [{**_SECTION, "rows": [{"label": "Energy", "value": {}}]}]},
        {"sections": [{**_SECTION, "table": []}]},
        {"sections": [{**_SECTION, "table": {"columns": ["A"], "rows": [None]}}]},
        {"sections": [{**_SECTION, "table": {"columns": ["A"], "rows": [[]]}}]},
        {"sections": [{**_SECTION, "table": {"columns": ["A"], "rows": [[1]]}}]},
        {"title": {}},
        {"summary_cards": [None]},
        {"locale": []},
    ],
)
def test_malformed_report_with_matching_digest_is_refused(
    rig: Rig, context: Context, malformed: Object
) -> None:
    workspace = rig.workspace
    project = workspace.create(USER, "Malformed report", {}, key="project")
    report: Object = {
        "title": "Project",
        "subtitle": "Frozen",
        "generated_at": "2026-10-01T00:00:00Z",
        "locale": "en",
        "sections": [_SECTION],
        **malformed,
    }
    sha = workspace.blobs.put_object(report)
    run_id = _publish(
        workspace,
        project,
        context,
        {
            "kind": "planning_report_v1",
            "report": report,
            "report_sha256": sha,
            "dependencies": {"report_model": sha},
        },
    )
    _refused(rig, project, run_id)


@pytest.mark.parametrize(
    ("kind", "purpose"),
    [
        ("prepare_geometric_pv_reference_v1", "geometric_pv_reference_profile_v1"),
        ("prepare_pvgis_roof_ac_reference_v1", "pvgis_roof_ac_reference_profile_v1"),
    ],
)
@pytest.mark.parametrize("missing_asset", [True, False])
def test_invalid_pv_asset_or_metadata_is_refused(
    rig: Rig, context: Context, kind: str, purpose: str, missing_asset: bool
) -> None:
    workspace = rig.workspace
    project = workspace.create(USER, "Invalid profile", {}, key="project")
    run_id = _publish(
        workspace,
        project,
        context,
        {
            "kind": kind,
            "prepared_asset": None
            if missing_asset
            else {
                "project_id": project.id,
                "purpose": purpose,
                "metadata": [],
            },
        },
    )
    _refused(rig, project, run_id)


def _saved_source(
    rig: Rig, context: Context, fields: Object, *, locale: str = "en"
) -> tuple[Project, str]:
    workspace = rig.workspace
    project = workspace.create(USER, "Historical report", {}, key="project")
    source: Object = {
        "project_id": project.id,
        "revision": project.revision,
        "input_sha256": project.input_sha256,
        "title": project.title,
        "source_runs": [],
        "generated_at": "2026-10-01T00:00:00Z",
        "locale": locale,
        **fields,
    }
    source_sha = workspace.blobs.put_object(source)
    report: Object = {
        "locale": locale,
        "sections": [
            {
                "id": "check-0",
                "title": "PRIVATE SYSTEM",
                "rows": [{"label": "Reading", "value": "17 kW"}],
            }
        ],
    }
    model_sha = workspace.blobs.put_object(report)
    run_id = _publish(
        workspace,
        project,
        replace(context, assets={"report.source": source_sha}),
        {
            "kind": "planning_report_v1",
            "report": report,
            "report_sha256": model_sha,
            "dependencies": {"report_source": source_sha, "report_model": model_sha},
        },
    )
    return project, run_id


@pytest.mark.parametrize(
    "fields",
    [
        {"equipment": {"checks": [None]}},
        {"equipment": {"checks": None}},
        {"equipment": {"checks": {"id": "wrong type"}}},
        {"equipment": {"checks": [{}]}},
        {"equipment": {"checks": [{"id": []}]}},
        {"equipment": {"checks": [{"id": "grid_phase", "facts": [None]}]}},
        {"equipment": {"systems": [None]}},
        {"equipment": {"systems": [{"assessment": {"checks": [None]}}]}},
        {"equipment": {"installation_requirements": [None]}},
        {"equipment": {"installation_requirements": [{"conditions": [None]}]}},
        {"equipment": {"selected_products": [None]}},
        {"equipment": {"provisional_bill_of_materials": [None]}},
        {"equipment_plant": {"units": [None]}},
        {"equipment_plant": {"parallel_groups": [None]}},
        {"equipment_plant": {"parallel_groups": [{"unit_ids": [None]}]}},
        {"equipment": []},
    ],
)
def test_invalid_equipment_source_is_refused_before_presenting_a_valid_report(
    rig: Rig, context: Context, fields: Object
) -> None:
    project, run_id = _saved_source(rig, context, fields)
    _refused(rig, project, run_id)


def test_sparse_equipment_source_remains_readable_in_the_recorded_language(
    rig: Rig, context: Context
) -> None:
    project, run_id = _saved_source(
        rig,
        context,
        {
            "equipment": {"checks": [{"id": "grid_phase"}]},
            "equipment_plant": {"units": [{"id": "a", "name": "PRIVATE SYSTEM"}]},
        },
    )
    view = rig.post(
        "/projects/assistant",
        {"project_id": project.id, "revision": 1, "run_ids": [run_id], "locale": "en"},
    )
    assert view["runs"][0]["rows"][0]["value"] == "17 kW"
    assert "PRIVATE SYSTEM" not in str(view)


@pytest.mark.parametrize(
    "fields",
    [
        {"installation": {"instances": [None], "cables": []}},
        {
            "installation": {
                "instances": [{"id": "unit", "ports": [None]}],
                "cables": [],
            }
        },
        {"installation": {"instances": [], "cables": [None]}},
        {"installation": {"material_review": {"rows": [None]}}},
        {"installation": {"protection_review": {"assessments": [None]}}},
        {"installation": {"protection_review": {"assessments": [{}]}}},
        {
            "installation": {
                "protection_review": {
                    "assessments": [
                        {
                            "breaking": {"status": "unknown"},
                            "disconnection": {"status": "unknown"},
                            "thermal": [None],
                        }
                    ]
                }
            }
        },
        {"installation": {"terminal_assessment": {"circuits": [None]}}},
        {"installation": {"electrical": {"circuits": [{"conditions": [None]}]}}},
        {"installation": {"pv_string_reconciliation": {"rows": [None]}}},
        {"materials": {"lines": [None]}},
        {"customer_equipment": [None]},
        {"source_runs": [None]},
        {"pvlib_references": [{"used_by": [None]}]},
        {"geometric_pv_references": [{"arrays": [None]}]},
        {"pvgis_roof_ac_references": [{"used_by": [None]}]},
        {"energy_equipment": {"assessment": {"checks": [None]}}},
        {"energy_scenario": {"schedule": [None]}},
        {"comparison": {"baseline": {"operating_periods": [None]}}},
    ],
)
def test_malformed_nested_records_are_refused_before_projection(
    rig: Rig, context: Context, fields: Object
) -> None:
    project, run_id = _saved_source(rig, context, fields)
    _refused(rig, project, run_id)


def test_invalid_equipment_is_refused_before_translation(
    rig: Rig, context: Context
) -> None:
    project, run_id = _saved_source(
        rig, context, {"equipment": {"checks": [None]}}, locale="de"
    )
    _refused(rig, project, run_id)


@pytest.mark.parametrize(
    "fields",
    [
        {"equipment": {"checks": [{"id": "grid_phase"}]}},
        {
            "equipment": {
                "overall_status": "unresolved",
                "selected_products": [],
                "provisional_bill_of_materials": [],
                "checks": [{"id": "grid_phase"}],
            }
        },
        {"source_runs": [{}]},
        {"installation": {"cables": []}},
        {"installation": {"instances": []}},
        {"brief": {}},
    ],
)
def test_incomplete_source_cannot_be_used_to_rebuild_another_language(
    rig: Rig, context: Context, fields: Object
) -> None:
    project, run_id = _saved_source(rig, context, fields, locale="de")
    _refused(rig, project, run_id)


def test_unavailable_saved_file_remains_a_service_failure(
    rig: Rig, context: Context, monkeypatch: pytest.MonkeyPatch
) -> None:
    from linker_engine.planning.errors import VersionUnavailable

    from .conftest import json_object
    from .test_private_http import headers

    project, run_id = _saved_source(rig, context, {})
    saved = json_object(rig.workspace.run(USER, run_id).result)
    source_sha = saved["dependencies"]["report_source"]
    read = rig.workspace.blobs.read

    def unavailable(sha: str) -> bytes:
        if sha == source_sha:
            raise VersionUnavailable("storage unavailable")
        return read(sha)

    monkeypatch.setattr(rig.workspace.blobs, "read", unavailable)
    response = rig.client.post(
        "/projects/assistant",
        headers=headers(USER),
        json={
            "schema_version": 1,
            "project_id": project.id,
            "revision": 1,
            "run_ids": [run_id],
            "locale": "en",
        },
    )
    assert response.status_code == 503
    assert response.json() == {"error": {"code": "version_unavailable"}}


def test_report_without_source_keeps_equipment_aliases_from_frozen_inputs(
    rig: Rig, context: Context
) -> None:
    workspace = rig.workspace
    project = workspace.create(
        USER,
        "Old report",
        {
            "equipment": {
                "checks": [{"id": "grid_phase", "unit_name": "PRIVATE SYSTEM"}],
            }
        },
        key="project",
    )
    run_id = _publish(
        workspace,
        project,
        context,
        {
            "kind": "planning_report_v1",
            "report": {
                "locale": "en",
                "sections": [
                    {
                        "id": "check-0",
                        "title": "PRIVATE SYSTEM",
                        "rows": [
                            {"label": "PRIVATE SYSTEM · Reading", "value": "17 kW"}
                        ],
                    }
                ],
            },
        },
    )
    view = rig.post(
        "/projects/assistant",
        {"project_id": project.id, "revision": 1, "run_ids": [run_id], "locale": "en"},
    )
    assert view["runs"][0]["rows"][0]["value"] == "17 kW"
    assert "PRIVATE SYSTEM" not in str(view)
