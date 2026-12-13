"""Own a single report request and restore only matching frozen declarations."""

from __future__ import annotations

from dataclasses import replace
from typing import cast

from .canonical import Json, Object
from .equipment_kernel import EquipmentKernel
from .equipment_plant import assert_plant_exclusivity
from .errors import (
    InvalidInput,
)
from .existing_system import unverified_retained_inverter
from .records import Actor, Project, Run
from .report_inputs import ReportOptions
from .workspace import Workspace


class ReportInputsChanged(InvalidInput):
    code = "report_inputs_changed"


class ReportWiringCheckRequired(ReportInputsChanged):
    code = "report_wiring_check_required"


def runtime_sha(run: Run) -> Json:
    if run.result is not None and "runtime_sha256" in run.result:
        return run.result["runtime_sha256"]
    context = run.manifest.get("context")
    return context.get("code_sha256") if isinstance(context, dict) else None


def pinned_assets(run: Run) -> Object:
    if run.result is not None and isinstance(run.result.get("pinned_assets"), dict):
        return cast(Object, run.result["pinned_assets"])
    context = run.manifest.get("context")
    assets = context.get("assets") if isinstance(context, dict) else None
    return assets if isinstance(assets, dict) else {}


_EQUIPMENT_DECLARATIONS = (
    "equipment_setup",
    "equipment_selection",
    "equipment_plant_setup",
    "equipment_plant",
)
_EQUIPMENT_OUTPUTS = ("equipment_selection", "equipment_plant")


def _scope(inputs: Object) -> Json:
    brief = inputs.get("brief")
    return brief.get("system_scope") if isinstance(brief, dict) else None


class ReportRuns:
    """Request-local reads of immutable runs. Current permissions are checked separately."""

    def __init__(
        self,
        workspace: Workspace,
        actor: Actor,
        project: Project,
        options: ReportOptions,
    ) -> None:
        self.workspace = workspace
        self.actor = actor
        self.options = options
        self.project = project
        self.declared_inputs = project.inputs
        self._runs: dict[str, Run] = {}
        self._inputs: dict[str, Object] = {}
        self.sources: list[Json] = []
        self.bases: Object = {}
        self.labels: list[str] = []
        self.retained_comparison: Object | None = None
        if options.energy_run_id is not None:
            run = self.run(options.energy_run_id)
            if run.project_id != project.id:
                raise InvalidInput("report analysis must belong to this project")
            self._restore(
                run,
                (
                    "energy_scenario",
                    "energy_plant_setup",
                    "profile_selections",
                    *_EQUIPMENT_DECLARATIONS,
                ),
                ("energy_replay", "energy_plant", *_EQUIPMENT_OUTPUTS),
                "report energy declarations differ from the selected calculation",
            )
        if options.equipment_run_id is not None:
            checked = self.run(options.equipment_run_id)
            if checked.project_id != project.id:
                raise InvalidInput("report equipment check must belong to this project")
            retained = (
                checked.result.get("retained_inverter")
                if checked.result is not None
                else None
            )
            if isinstance(retained, dict):
                if (
                    checked.manifest["input_sha256"] != project.input_sha256
                    or unverified_retained_inverter(self.declared_inputs) is None
                ):
                    raise ReportInputsChanged(
                        "the retained-inverter comparison differs from the saved project"
                    )
                self.retained_comparison = retained
            else:
                self._restore(
                    checked,
                    _EQUIPMENT_DECLARATIONS,
                    _EQUIPMENT_OUTPUTS,
                    "report hardware declarations differ from the selected check",
                )
        self.comparison_only = (
            not options.include_installation
            and options.comparison is not None
            and all(
                identity is None
                for identity in (
                    options.direct_beam_run_id,
                    options.energy_run_id,
                    options.pv_run_id,
                    options.equipment_run_id,
                )
            )
        )
        assert_plant_exclusivity(self.project.inputs)

    def run(self, run_id: str) -> Run:
        if run_id not in self._runs:
            self._runs[run_id] = self.workspace.run(self.actor, run_id)
        return self._runs[run_id]

    def inputs(self, run: Run) -> Object:
        if run.id not in self._inputs:
            self._inputs[run.id] = self.workspace.pinned_inputs(run.manifest)
        return self._inputs[run.id]

    def _restore(
        self,
        run: Run,
        declared: tuple[str, ...],
        outputs: tuple[str, ...],
        message: str,
    ) -> None:
        context = run.manifest.get("context")
        pinned = context.get("assets") if isinstance(context, dict) else None
        if not isinstance(pinned, dict) or "resolved_inputs" not in pinned:
            return
        authored = self.workspace.get(
            self.actor, self.project.id, revision=run.revision
        ).inputs
        # Compare against the authored revision before any resolved values were overlaid.
        if _scope(authored) != _scope(self.declared_inputs) or any(
            authored.get(field) != self.declared_inputs.get(field) for field in declared
        ):
            raise ReportInputsChanged(message)
        resolved = self.inputs(run)
        self.project = replace(
            self.project,
            inputs={
                **self.project.inputs,
                **{field: resolved[field] for field in outputs if field in resolved},
            },
        )

    def provenance(self, metadata: Object) -> None:
        source = metadata.get("provenance")
        if isinstance(source, dict) and isinstance(source.get("label"), str):
            self.labels.append(cast(str, source["label"]))

    def owned(self, run_id: str, kind: str, fields: tuple[str, ...]) -> Run:
        run = self.run(run_id)
        if (
            run.project_id != self.project.id
            or run.state != "succeeded"
            or run.result is None
        ):
            raise InvalidInput(
                "report analysis must be completed and belong to this project"
            )
        actual_kind = run.result.get("kind")
        if (
            actual_kind is None
            and kind == EquipmentKernel.kind
            and isinstance(run.result.get("assessment"), dict)
        ):
            actual_kind = EquipmentKernel.kind
        if actual_kind != kind:
            raise InvalidInput("report analysis has a different task kind")
        previous = self.inputs(run)
        if any(
            previous.get(field) != self.project.inputs.get(field) for field in fields
        ):
            raise ReportInputsChanged(
                "report analysis does not match the saved project inputs"
            )
        self.sources.append(
            {
                "run_id": run.id,
                "revision": run.revision,
                "kind": kind,
                "manifest_sha256": run.manifest_sha256,
                "result_sha256": run.result_sha256,
                "input_sha256": run.manifest["input_sha256"],
                "runtime_sha256": runtime_sha(run),
            }
        )
        return run
