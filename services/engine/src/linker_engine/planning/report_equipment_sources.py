"""Bind equipment, wiring, device declarations and certificate evidence to one source."""

from __future__ import annotations

from dataclasses import dataclass
from typing import cast

from .assets import Assets
from .canonical import Json, Object
from .certificate_evidence import certificate_documents
from .comparison_pv import is_known, roof_power
from .equipment_candidate_choice import check_equipment_candidate
from .equipment_candidate_store import EquipmentCandidateStore
from .equipment_condition_inputs import validate_condition_inputs
from .equipment_declarations import (
    comparison_model_preferences,
    normalize_discovery_inputs,
    restore_comparison_models,
)
from .equipment_inputs import EquipmentSelection
from .equipment_kernel import EquipmentKernel
from .equipment_plant import EquipmentPlant
from .equipment_search_kernel import EquipmentSearchKernel
from .errors import (
    InvalidInput,
    ReportSourceExportRequired,
    VersionUnavailable,
)
from .existing_system import require_retained_inverter
from .geometry import read_geometry
from .profile_assets import profile_dependencies
from .profile_demand_bounds import MODEL as PROFILE_BOUNDS_MODEL
from .profile_demand_bounds import peak_targets, periods
from .profile_selections import ProfileSelections
from .pvgis_reference_profile import PROFILE_PURPOSE as ROOF_AC_PURPOSE
from .records import Project, Run
from .report_run_inputs import (
    ReportInputsChanged,
    ReportRuns,
    ReportWiringCheckRequired,
    pinned_assets,
    runtime_sha,
)


@dataclass
class ReportEquipment:
    candidate: Json
    assessment: Object | None = None
    source_run: Run | None = None
    source_inputs: Object | None = None
    peak_comparison: Object | None = None
    self_use_comparison: Object | None = None
    frozen_certificates: Object | None = None

    def bind_energy(
        self, runs: ReportRuns, run: Run, energy: Object, joint: bool
    ) -> None:
        project = runs.project
        bases = runs.bases
        binding = energy.get("equipment_binding")
        if not isinstance(binding, dict):
            return
        if joint:
            if EquipmentPlant.read(binding.get("plant")) != EquipmentPlant.from_inputs(
                project.inputs
            ):
                raise ReportInputsChanged(
                    "report energy result belongs to another prepared plant"
                )
        elif EquipmentSelection.read(
            binding.get("selection")
        ) != EquipmentSelection.read(project.inputs.get("equipment_selection")):
            raise ReportInputsChanged(
                "report energy result belongs to a different equipment selection"
            )
        pinned_energy = cast(Object, energy["pinned_assets"])
        bases["energy_equipment"] = pinned_energy["woo.equipment_inputs"]
        if self.assessment is None:
            bound_assessment = binding.get("assessment")
            if not isinstance(bound_assessment, dict):
                raise VersionUnavailable("the energy equipment assessment is missing")
            # The selected run already froze these quantities and its Woo
            # proof. Do not require another equipment calculation or read
            # a newer product snapshot to fill the report and handoff.
            self.assessment = bound_assessment
            bases["equipment"] = pinned_energy["woo.equipment_inputs"]
            self.source_run = run
            self.source_inputs = runs.inputs(run)


def _candidate_demand(runs: ReportRuns, run: Run, use_wiring_check: bool) -> None:
    declared_inputs = runs.declared_inputs
    assert run.result is not None
    searched = normalize_discovery_inputs(runs.inputs(run))
    current = restore_comparison_models(
        normalize_discovery_inputs(declared_inputs), searched
    )
    previous_brief, current_brief = searched.get("brief"), current.get("brief")
    if use_wiring_check and searched.get("geometry") != current.get("geometry"):
        prepared = run.result.get("prepared_asset")
        if isinstance(prepared, dict) and prepared.get("purpose") == ROOF_AC_PURPOSE:
            raise ReportInputsChanged(
                "report roof differs from the comparison PV reference"
            )
        context = cast(Object, run.manifest["context"])
        if (
            run.result.get("pv_capacity_basis") != "declared_hardware"
            and "resolved_inputs" in pinned_assets(run)
            and "pvgis_execution_keys" in cast(Object, context["parameters"])
            and isinstance(previous_brief, dict)
            and previous_brief.get("system_scope") in ("new_pv_storage", "pv_only")
            and not is_known(
                searched.get("pvgis_reference_setup", searched.get("pvgis_reference"))
            )
            and roof_power(searched) != roof_power(current)
        ):
            raise ReportInputsChanged(
                "report roof capacity differs from the equipment comparison"
            )
    if (
        any(
            (previous_brief.get(field) if isinstance(previous_brief, dict) else None)
            != (current_brief.get(field) if isinstance(current_brief, dict) else None)
            for field in ("system_scope", "project_use", "site")
        )
        or any(
            searched.get(field) != current.get(field)
            for field in (
                "backup_demand",
                "existing_system",
                "energy_scenario",
                "energy_plant_setup",
                "profile_selections",
                "equipment_demand",
                "pvgis_reference_setup",
                "pvgis_reference",
                *(("geometry",) if not use_wiring_check else ()),
                "pv_generation",
                "pv_preparation",
                "geometric_pv_preparation",
            )
        )
        or comparison_model_preferences(searched)
        != comparison_model_preferences(current)
    ):
        raise ReportInputsChanged("report demand differs from the selected candidate")


def _has_wiring(project: Project) -> bool:
    return any(
        project.inputs.get(key) is not None
        for key in ("pv_string_plan", "pv_plant_string_plan")
    )


def selected_equipment(runs: ReportRuns) -> ReportEquipment:
    workspace, actor = runs.workspace, runs.actor
    project, options = runs.project, runs.options
    sources, bases = runs.sources, runs.bases
    retained_comparison = runs.retained_comparison
    candidate = (
        None
        if runs.comparison_only or retained_comparison is not None
        else project.inputs.get("equipment_candidate")
    )
    evidence = ReportEquipment(candidate)
    if isinstance(candidate, dict) or (
        options.equipment_run_id is not None and retained_comparison is None
    ):
        require_retained_inverter(project.inputs, selection=True)
    use_wiring_check = False
    if isinstance(candidate, dict):
        use_wiring_check = options.equipment_run_id not in (
            None,
            candidate.get("run_id"),
        )
        if use_wiring_check and not _has_wiring(project):
            raise InvalidInput(
                "report equipment differs from the adopted project candidate"
            )
        # Validate the historical choice here; the common report boundary
        # confirms current permission for every distinct proof once below.
        check_equipment_candidate(
            workspace, actor, project.id, project.inputs, previous=project.inputs
        )
        run = runs.run(cast(str, candidate["run_id"]))
        assert run.result is not None

        _candidate_demand(runs, run, use_wiring_check)
        evidence.source_run = run
        evidence.source_inputs = runs.inputs(run)
        detail = EquipmentCandidateStore(workspace).read(
            actor, run.id, cast(str, candidate["candidate_id"])
        )
        evidence.assessment = cast(Object, detail["assessment"])
        search = cast(Object, run.result["search"])
        summary = search.get("demand")
        if isinstance(summary, dict) and summary.get("model") == PROFILE_BOUNDS_MODEL:
            selected_option = next(
                item
                for item in cast(list[Object], search["candidates"])
                if item["id"] == candidate["candidate_id"]
            )
            bounds = cast(Object, selected_option["demand"])
            baseline = cast(Object, summary["baseline"])
            if summary.get("controller") == "self_consumption_with_reserve_v1":
                evidence.self_use_comparison = {
                    "horizon_start_utc": summary["horizon_start_utc"],
                    "horizon_end_utc": summary["horizon_end_utc"],
                    "baseline": baseline,
                    "upper_kwh": bounds["additional_pv_use_upper_kwh"],
                }
            elif summary.get("controller") == "peak_shaving_with_reserve_v1":
                # Older comparisons may have only a scalar, or null for varying caps.
                targets = summary
                if (
                    targets.get("peak_target_kw") is None
                    and "peak_target_periods" not in targets
                ):
                    targets = peak_targets(periods(evidence.source_inputs))
                evidence.peak_comparison = {
                    "target_kw": targets.get("peak_target_kw"),
                    "target_periods": targets.get("peak_target_periods", []),
                    "baseline_kw": baseline["peak_grid_import_kw"],
                    "lower_bound_kw": bounds["peak_import_lower_bound_kw"],
                    "status": bounds["status"],
                }
        sources.append(
            {
                "run_id": run.id,
                "revision": run.revision,
                "kind": run.result["kind"],
                "candidate_id": candidate["candidate_id"],
                "assessment_sha256": candidate["assessment_sha256"],
                "manifest_sha256": run.manifest_sha256,
                "result_sha256": run.result_sha256,
                "input_sha256": run.manifest["input_sha256"],
                "runtime_sha256": runtime_sha(run),
            }
        )
        pinned = pinned_assets(run)
        if "pv_available_ac.raw" in pinned:
            profiles = ProfileSelections.read(
                project.inputs.get("profile_selections")
            ).selected
            asset = Assets(workspace).get(
                actor, project.id, profiles["pv_available_ac"]
            )
            try:
                bindings = profile_dependencies(
                    asset, "pv_available_ac", project.inputs, workspace.blobs
                )
            except InvalidInput as error:
                raise ReportInputsChanged(
                    "report candidate PV source differs from the saved project"
                ) from error
            if any(pinned.get(name) != sha for name, sha in bindings.items()):
                raise ReportInputsChanged(
                    "report candidate PV source dependencies have changed"
                )
        bases["comparison_equipment.adopted" if use_wiring_check else "equipment"] = (
            pinned["woo.equipment_inputs"]
        )
    if retained_comparison is not None and options.equipment_run_id is not None:
        run = runs.owned(options.equipment_run_id, EquipmentSearchKernel.kind, ())
        for role in ("gross_load", "pv_available_ac"):
            name = f"{role}.metadata"
            sha = pinned_assets(run).get(name)
            if isinstance(sha, str):
                metadata = workspace.blobs.object(sha)
                runs.provenance(metadata)
                module_basis = metadata.get("woo_module_inputs")
                if isinstance(module_basis, dict):
                    bases[f"energy.{name}"] = workspace.blobs.put_object(module_basis)
                equipment_basis = metadata.get("woo_equipment_inputs")
                if isinstance(equipment_basis, dict):
                    bases["energy_equipment"] = workspace.blobs.put_object(
                        equipment_basis
                    )
    elif options.equipment_run_id is not None and (
        not isinstance(candidate, dict) or use_wiring_check
    ):
        run = runs.owned(
            options.equipment_run_id, EquipmentKernel.kind, ("backup_demand",)
        )
        previous = runs.inputs(run)
        evidence.source_run = run
        evidence.source_inputs = previous
        if "equipment_plant" in previous or "equipment_plant" in project.inputs:
            matches = EquipmentPlant.from_inputs(
                previous
            ) == EquipmentPlant.from_inputs(project.inputs)
        else:
            matches = EquipmentSelection.read(
                previous.get("equipment_selection")
            ) == EquipmentSelection.read(project.inputs.get("equipment_selection"))
        if not matches:
            raise InvalidInput(
                "report equipment does not match the saved project selection"
            )
        assert run.result is not None
        evidence.assessment = cast(Object, run.result["assessment"])
        recorded_certificates = run.result.get("certificates")
        if isinstance(recorded_certificates, dict):
            evidence.frozen_certificates = recorded_certificates
        pinned = pinned_assets(run)
        bases["equipment"] = pinned["woo.equipment_inputs"]

    return evidence


def verify_wiring(runs: ReportRuns, equipment: ReportEquipment) -> None:
    project = runs.project
    assessment = equipment.assessment
    equipment_source_inputs = equipment.source_inputs
    # Both adopted-candidate and direct-run paths must have evaluated the saved
    # wiring. An equipment-only candidate cannot silently omit new PV work.
    if assessment is not None and equipment_source_inputs is not None:
        has_result = isinstance(assessment.get("pv_electrical"), dict)
        if _has_wiring(project) and not has_result:
            raise ReportWiringCheckRequired(
                "report equipment has not assessed the saved PV wiring plan"
            )
        if has_result:
            fields: tuple[str, ...] = (
                "geometry",
                "pv_string_plan",
                "pv_plant_string_plan",
            )

            if any(
                equipment_source_inputs.get(field) != project.inputs.get(field)
                for field in fields
            ):
                raise ReportInputsChanged(
                    "report PV strings differ from the saved roof, wiring or physical instances"
                )
            if any(
                source.permissions.export != "permitted"
                for source in read_geometry(project.inputs.get("geometry")).sources
            ):
                raise ReportSourceExportRequired(
                    "PV wiring reports require export permission for the roof sources"
                )
            if project.inputs.get("pv_plant_string_plan") is not None:
                from .pv_string_inputs import (
                    PvPlantStringPlan,
                    plant_instance_projection,
                    plant_instance_statuses,
                )

                if plant_instance_projection(
                    equipment_source_inputs
                ) != plant_instance_projection(project.inputs):
                    raise ReportInputsChanged(
                        "report PV inverter instance identities changed"
                    )
                statuses = plant_instance_statuses(
                    project.inputs, PvPlantStringPlan.from_inputs(project.inputs)
                )
                if any(
                    status not in {"declared", "not_recorded"}
                    for status in statuses.values()
                ):
                    raise ReportInputsChanged(
                        "report PV inverter instance identity requires correction"
                    )


def certificate_fields(runs: ReportRuns, equipment: ReportEquipment) -> Object:
    workspace, project, options = runs.workspace, runs.project, runs.options
    bases = runs.bases
    candidate, assessment = equipment.candidate, equipment.assessment
    equipment_source_run, equipment_source_inputs = (
        equipment.source_run,
        equipment.source_inputs,
    )
    frozen_certificates = equipment.frozen_certificates
    source: Object = {}
    condition_inputs: Object | None = None
    certificate_context: Object | None = None
    if assessment is not None and "equipment" in bases:
        if equipment_source_run is None or equipment_source_inputs is None:
            raise VersionUnavailable("the equipment source calculation is missing")
        if (
            "grid_connection" in equipment_source_inputs
            or "grid_connection" in project.inputs
            or "country_rule_inputs" in equipment_source_inputs
            or "country_rule_inputs" in project.inputs
        ):

            def grid_context(values: Object) -> tuple[bool, Json, bool, Json, Json]:
                from .country_rules import CountryRuleInputs
                from .grid_connection import GridConnection

                brief = values.get("brief")
                site = brief.get("site") if isinstance(brief, dict) else None
                raw_grid = values.get("grid_connection")
                raw_rules = values.get("country_rule_inputs")
                if isinstance(raw_grid, dict):
                    try:
                        raw_grid = GridConnection.read(raw_grid).model_dump(mode="json")
                    except InvalidInput:
                        pass
                if isinstance(raw_rules, dict):
                    try:
                        raw_rules = CountryRuleInputs.read(raw_rules).model_dump(
                            mode="json"
                        )
                    except InvalidInput:
                        pass
                return (
                    "grid_connection" in values,
                    raw_grid,
                    "country_rule_inputs" in values,
                    raw_rules,
                    site.get("country_code") if isinstance(site, dict) else None,
                )

            # The declarations and country scope belong to the selected
            # assessment/search/energy source, not the report's editable site.
            # No new field on either side preserves the legacy projection.
            if grid_context(equipment_source_inputs) != grid_context(project.inputs):
                raise ReportInputsChanged(
                    "report grid entries or country differ from the selected result; check the selection again"
                )
        condition_key = "equipment_condition_inputs"
        if (
            condition_key in equipment_source_inputs,
            equipment_source_inputs.get(condition_key),
        ) != (condition_key in project.inputs, project.inputs.get(condition_key)):
            raise ReportInputsChanged(
                "report device entries differ from the selected result; prepare and check the selection again"
            )
        if condition_key in equipment_source_inputs:
            validate_condition_inputs(equipment_source_inputs, require_prepared=True)
            condition_inputs = cast(Object, equipment_source_inputs[condition_key])
            certificate_context = {
                "run_id": equipment_source_run.id,
                "revision": equipment_source_run.revision,
                "kind": cast(Object, equipment_source_run.result)["kind"],
                **(
                    {"candidate_id": candidate["candidate_id"]}
                    if isinstance(candidate, dict)
                    and equipment_source_run.id == candidate["run_id"]
                    else {}
                ),
            }
            source["equipment_condition_inputs"] = condition_inputs
            source["certificate_context"] = certificate_context
    if assessment is not None and "equipment" in bases:
        certificates = certificate_documents(
            workspace.blobs.object(cast(str, bases["equipment"])), assessment
        )
        if frozen_certificates is not None:
            associated = {
                key: value
                for key, value in frozen_certificates.items()
                if key not in {"inspections", "condition_review"}
            }
            if associated != certificates:
                raise VersionUnavailable(
                    "recorded certificate review differs from frozen equipment sources"
                )
            certificates = frozen_certificates
        source["certificates"] = certificates
    if options.inspect_certificate_declarations or condition_inputs is not None:
        if "certificates" not in source:
            raise InvalidInput("certificate inspection requires selected equipment")
        source["inspect_certificate_declarations"] = True
    return source
