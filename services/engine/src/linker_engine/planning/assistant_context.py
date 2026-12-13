"""Read owned saved inputs and selected immutable results without running work.

This is a bounded presentation of the same records the workbench displays.
It never grants current product permission or substitutes a new calculation.
"""

from __future__ import annotations

from dataclasses import replace
from typing import cast

from .access import positive_integer
from .assistant_installation import (
    _installation_report_projection as _installation_report_projection,
)
from .assistant_installation import (
    _report_source_projection as _report_source_projection,
)
from .assistant_materials import _report_materials as _report_materials
from .assistant_report import report_facts, report_rows
from .assistant_rows import _brief_rows as _brief_rows
from .assistant_rows import analysis_rows, assessment_rows, project_rows
from .canonical import Json, Object, digest, encode
from .equipment_candidate_store import EquipmentCandidateStore
from .errors import InvalidInput
from .records import Actor, Project, Run
from .retained_panels import RetainedPanel, display_document, project_panels
from .workspace import Workspace

# Assistant context resource policies, not numerical/engineering limits.
MAX_ROWS = 256
MAX_TEXT_BYTES = 64 * 1024


def _result_rows(
    workspace: Workspace, run: Run, locale: str, source_out: list[Object] | None = None
) -> list[Json]:
    if run.result and run.result.get("kind") == "planning_report_v1":
        rows, source = report_rows(workspace, run, locale)
        if source is not None and source_out is not None:
            source_out.append(source)
        return rows
    return analysis_rows(workspace, run, locale)


def _check_result_identity(run: Run, snapshot: Project) -> None:
    """Bind a saved result to its own authored revision, even in comparisons."""
    identity: Object = {
        "project_id": snapshot.id,
        "revision": snapshot.revision,
        "input_sha256": snapshot.input_sha256,
    }
    if type(run.manifest.get("revision")) is not int or any(
        run.manifest.get(key) != value for key, value in identity.items()
    ):
        raise InvalidInput("saved manifest differs from its project revision")
    result = run.result
    if result is None:
        return
    context = run.manifest.get("context")
    expected = {
        **identity,
        "manifest_sha256": run.manifest_sha256,
        "runtime_sha256": context.get("code_sha256")
        if isinstance(context, dict)
        else None,
    }
    # Schema 1 workers stamp all five fields. Unversioned history may omit
    # them, but any retained value must still agree with this run.
    if result.get("schema") == 1 and not expected.keys() <= result.keys():
        raise InvalidInput("saved result is missing its frozen identity")
    if any(
        key in result and (type(result[key]) is not type(value) or result[key] != value)
        for key, value in expected.items()
    ):
        raise InvalidInput("saved result differs from its frozen run")
    if result.get("kind") == "planning_report_v1":
        dependencies = result.get("dependencies", {})
        if not isinstance(dependencies, dict):
            raise InvalidInput("saved report dependencies are invalid")
        if "report_sha256" in result or "report_model" in dependencies:
            report_sha = result.get("report_sha256")
            if report_sha != dependencies.get("report_model") or report_sha != digest(
                encode(result.get("report"))
            ):
                raise InvalidInput("saved report differs from the frozen report model")


def _run_view(
    workspace: Workspace, run: Run, locale: str, revision: int, remaining: int
) -> Object:
    source_out: list[Object] = []
    rows = (
        _result_rows(workspace, run, locale, source_out)
        if run.state == "succeeded"
        else []
    )
    visible_rows = rows[:remaining]
    selected_run_view: dict[str, Json] = {
        "id": run.id,
        "revision": run.revision,
        "state": run.state,
        "matches_view_revision": run.revision == revision,
        "is_current": run.is_current,
        "manifest_sha256": run.manifest_sha256,
        "result_sha256": run.result_sha256,
        "kind": run.result.get("kind") if run.result else None,
        "scope": {
            key: run.result[key]
            for key in (
                "country_assessment",
                "equipment_release",
                "scenario_constraint_status",
                "near_shading_assessment",
            )
            if run.result.get(key) is not None
        }
        if run.result
        else {},
        "rows": visible_rows,
        "truncated": len(rows) > remaining,
        "details_available": bool(visible_rows),
    }
    if (
        run.state == "succeeded"
        and run.result
        and run.result.get("kind") == "planning_report_v1"
    ):
        selected_run_view.update(
            report_facts(
                workspace, run, run.result, source_out[0] if source_out else None
            )
        )
    return selected_run_view


def assistant_context(
    workspace: Workspace,
    actor: Actor,
    project_id: str,
    revision: int | None = None,
    run_ids: list[str] | tuple[str, ...] = (),
    locale: str = "en",
    *,
    unsaved_changes: bool = False,
) -> Object:
    if locale not in ("en", "de"):
        locale = "de" if locale.lower().startswith("de") else "en"
    run_ids = list(run_ids)
    current = workspace.get(actor, project_id)
    revisions = {current.revision: current}

    def owned_revision(number: int) -> Project:
        positive_integer(number, "revision")
        if number not in revisions:
            revisions[number] = workspace.get(actor, project_id, revision=number)
        return revisions[number]

    project = current if revision is None else owned_revision(revision)
    # The title is fixed at creation. A later revision may have removed the
    # roof altogether, so use the original names without asserting old ratings.
    panels = project_panels(project.inputs)
    if project.revision != 1:
        original = project_panels(owned_revision(1).inputs)
        generic = "PV-Modul" if locale == "de" else "PV module"
        panels.extend(
            replace(panel, label=generic) for panel in original if panel not in panels
        )

    result: Object = {
        "schema_version": 1,
        "status": "unsaved_changes" if unsaved_changes else "available",
        "project": {
            "id": project.id,
            "title": project.title,
            "revision": project.revision,
            "current_revision": current.revision,
            "input_sha256": project.input_sha256,
        },
        "rows": [],
        "runs": [],
        "truncated": False,
        "adopted_equipment": None,
        "locale": locale,
        "authority": "owned_saved_inputs_and_immutable_analysis_snapshots",
        "current_product_permission": "not_granted_by_this_context",
    }
    if unsaved_changes:
        return display_document(result, panels)
    if len(run_ids) > 2 or len(set(run_ids)) != len(run_ids):
        raise InvalidInput("choose one result or the workbench's two-result comparison")
    inputs = project_rows(project.inputs, locale)
    result["rows"] = inputs[:MAX_ROWS]
    result["truncated"] = len(inputs) > MAX_ROWS
    remaining = max(0, MAX_ROWS - len(inputs))
    choice = project.inputs.get("equipment_candidate")
    if isinstance(choice, dict):
        run_id, candidate_id = choice.get("run_id"), choice.get("candidate_id")
        if isinstance(run_id, str) and isinstance(candidate_id, str):
            selected_run = workspace.run(actor, run_id)
            if selected_run.project_id != project.id:
                raise InvalidInput("adopted assessment belongs to another project")
            _check_result_identity(selected_run, owned_revision(selected_run.revision))
            selected = EquipmentCandidateStore(workspace).read(
                actor, run_id, candidate_id
            )
            if selected["assessment_sha256"] != choice.get("assessment_sha256"):
                raise InvalidInput("adopted assessment binding differs")
            assessment = cast(Object, selected["assessment"])
            rows = assessment_rows(assessment, locale)
            result["adopted_equipment"] = {
                "run_id": run_id,
                "candidate_id": candidate_id,
                "assessment_sha256": selected["assessment_sha256"],
                "rows": rows[:remaining],
            }
            result["truncated"] = result["truncated"] or len(rows) > remaining
            remaining -= min(remaining, len(rows))
    # Selected runs must never change the displayed project or its title.
    result = display_document(result, panels)
    selected_views: list[tuple[Object, list[RetainedPanel]]] = []
    for run_id in run_ids:
        run = workspace.run(actor, run_id)
        if run.project_id != project.id:
            raise InvalidInput("selected result belongs to a different project")
        historical = owned_revision(run.revision)
        _check_result_identity(run, historical)
        view = _run_view(workspace, run, locale, project.revision, remaining)
        own_panels = project_panels(historical.inputs)
        panels.extend(panel for panel in own_panels if panel not in panels)
        selected_views.append((view, own_panels))
        remaining -= len(cast(list[Json], view["rows"]))
        if view["truncated"]:
            result["truncated"] = True
    # Each result resolves reused names against its own revision first.
    runs: list[Json] = []
    for view, own_panels in selected_views:
        others = [panel for panel in panels if panel not in own_panels]
        runs.append(display_document(view, own_panels + others))
    result["runs"] = runs
    if len(encode(result)) > MAX_TEXT_BYTES:
        # Keep explicit provenance/status and refuse an oversized source, not a partial fact.
        raise InvalidInput("assistant context exceeds its presentation budget")
    return result
