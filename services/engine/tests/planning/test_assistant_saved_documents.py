"""A valid hash identifies stored bytes; the assistant still has to validate their shape."""

import pytest

from linker_engine.planning.canonical import Object
from linker_engine.planning.records import Context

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
