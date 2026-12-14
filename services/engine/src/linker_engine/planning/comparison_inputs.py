"""Validate and read one owned, completed energy result for a comparison."""

from __future__ import annotations

import math
from dataclasses import dataclass
from datetime import UTC, datetime
from typing import cast

from .canonical import Json, Object, digest, encode
from .dc_plant_inputs import DcPlantEnergyInputs
from .discharge_evidence import reviewed_assessment
from .energy_inputs import EnergyInputs
from .errors import InvalidInput, NotFound, VersionUnavailable
from .frozen_documents import FrozenDocuments
from .plant_energy_inputs import PlantEnergyInputs
from .records import Actor, Run
from .workspace import Workspace

KINDS = {
    "single_ac_energy_replay_v1",
    "shared_dc_energy_replay_v1",
    "plant_ac_energy_replay_v1",
    "plant_shared_dc_energy_replay_v1",
}

# Only the self-consumption strategies have counterparts across AC and DC.
# Keep the recorded controller for same-coupling comparisons and any other strategy.
_AC_COUNTERPART = {
    "self_consumption_shared_dc_v1": "self_consumption_with_reserve_v1",
    "local_dc_then_proportional_ac_self_consumption_v1": "proportional_available_power_self_consumption_v1",
}


@dataclass(frozen=True)
class EnergyComparisonSide:
    run: Run
    result: Object
    inputs: Object
    scenario: EnergyInputs | PlantEnergyInputs | DcPlantEnergyInputs

    @property
    def dc(self) -> bool:
        return self.scenario.coupling == "shared_dc"

    @property
    def joint(self) -> bool:
        return isinstance(self.scenario, (PlantEnergyInputs, DcPlantEnergyInputs))

    def numerical_models(self, *, common_ac: bool = False) -> Object:
        models = source_object(
            source_object(self.run.manifest.get("context")).get("models")
        )
        if not common_ac:
            return models
        common = {
            key: value
            for key, value in models.items()
            if key not in {"battery", "replay", "equipment_envelope", "profiles"}
        }
        controller = common.get("controller")
        if isinstance(controller, str):
            common["controller"] = _AC_COUNTERPART.get(controller, controller)
        return common

    def controller_recorded(self) -> bool:
        """Single shared DC uses its own fixed model for the generic authored strategy."""
        controller = self.numerical_models().get("controller")
        expected = (
            "self_consumption_shared_dc_v1" if self.dc else self.scenario.controller
        )
        return controller == expected

    def inventory_key(self) -> Json:
        if isinstance(self.scenario, (PlantEnergyInputs, DcPlantEnergyInputs)):
            return {
                u.unit_id: u.initial_inventory.energy().document()
                for u in self.scenario.units
            }
        return self.scenario.initial_inventory.energy().document()

    def terminal_key(self) -> Json:
        if isinstance(self.scenario, (PlantEnergyInputs, DcPlantEnergyInputs)):
            return {u.unit_id: u.terminal_min_kwh for u in self.scenario.units}
        return self.scenario.terminal_min_kwh

    def temperature_key(self) -> Json:
        if self.joint:
            sources = source_object(self.result.get("parameter_sources"))
            pool = source_object(sources.get("pool"))
            return {
                str(u["unit_id"]): source_object(
                    source_object(pool.get(str(u["parameter_sha256"]))).get(
                        "loss_scenario"
                    )
                ).get("battery_temperature_c")
                for u in cast(list[Object], sources["units"])
            }
        if self.dc:
            return source_object(
                source_object(self.result.get("prepared_dc_parameters")).get(
                    "loss_scenario"
                )
            ).get("battery_temperature_c")
        return None

    def capacity_key(self) -> Json:
        def basis(proof: Object) -> Json:
            assumption = source_object(proof.get("source_facts")).get(
                "capacity_window_assumption"
            )
            return assumption if isinstance(assumption, dict) else None

        if self.joint:
            sources = source_object(self.result.get("parameter_sources"))
            pool = source_object(sources.get("pool"))
            return {
                str(unit["unit_id"]): basis(
                    source_object(pool.get(str(unit["parameter_sha256"])))
                )
                for unit in cast(list[Object], sources["units"])
            }
        return (
            basis(source_object(self.result.get("prepared_dc_parameters")))
            if self.dc
            else None
        )

    @property
    def metrics(self) -> Object:
        return cast(Object, self.result["metrics"])

    @property
    def pinned(self) -> Object:
        return cast(Object, self.result["pinned_assets"])

    def storage_unit_references(self) -> list[Json]:
        if not isinstance(self.scenario, (PlantEnergyInputs, DcPlantEnergyInputs)):
            return []
        plant = source_object(
            source_object(self.result.get("equipment_binding")).get("plant")
        )
        names = {
            str(u["id"]): str(u["name"]) for u in cast(list[Object], plant["units"])
        }
        return [
            {
                "unit_id": u.unit_id,
                "name": names[u.unit_id],
                "starting_energy_kwh": u.initial_inventory.energy().total,
                "starting_inventory": u.initial_inventory.energy().document(),
                "reserve_kwh": u.reserve_kwh,
                "terminal_min_kwh": u.terminal_min_kwh,
            }
            for u in self.scenario.units
        ]

    def reference(self) -> Object:
        source_note: Json
        if self.joint:
            sources = source_object(self.result.get("parameter_sources"))
            notes = [
                source_object(u.get("provenance")).get("label")
                for u in cast(list[Object], sources["units"])
            ]
            if any(not isinstance(n, str) or not n for n in notes):
                raise VersionUnavailable(
                    "retained per-unit storage assumptions required"
                )
            source_note = " · ".join(dict.fromkeys(cast(list[str], notes)))
        else:
            metadata = source_object(self.result.get("battery_parameter_provenance"))
            source_note = source_object(metadata.get("provenance")).get("label")
            if not isinstance(source_note, str):
                raise VersionUnavailable("retained storage assumption label required")
        brief = self.inputs.get("brief")
        site = brief.get("site") if isinstance(brief, dict) else None
        binding = self.result.get("equipment_binding")
        assessment = binding.get("assessment") if isinstance(binding, dict) else None
        selection = binding.get("selection", {}) if isinstance(binding, dict) else {}
        selected = (
            assessment.get("selected_products", [])
            if isinstance(assessment, dict)
            else []
        )
        return {
            "run_id": self.run.id,
            "revision": self.run.revision,
            "manifest_sha256": self.run.manifest_sha256,
            "result_sha256": self.run.result_sha256,
            "input_sha256": self.result["input_sha256"],
            "runtime_sha256": self.result["runtime_sha256"],
            "coupling": self.scenario.coupling,
            "scenario_constraint_status": self.result["scenario_constraint_status"],
            "equipment_status": reviewed_assessment(assessment).get("overall_status")
            if isinstance(assessment, dict)
            else None,
            "equipment_models": [
                " ".join(str(p.get(k, "")) for k in ("brand", "model")).strip()
                for p in cast(list[Object], selected)
            ],
            "usable_window_kwh": math.fsum(
                float(cast(float, u["usable_window_kwh"]))
                for u in cast(list[Object], self.metrics["units"])
            )
            if self.joint
            else source_object(self.result.get("model"))["usable_window_kwh"],
            "modules_per_stack": selection.get("modules_per_stack")
            if isinstance(selection, dict)
            else None,
            "parallel_stacks": selection.get("parallel_stacks")
            if isinstance(selection, dict)
            else None,
            "source_note": source_note,
            **({"storage_units": self.storage_unit_references()} if self.joint else {}),
            "site": site,
            "operating_periods": operating_schedule(self, times_only=False),
            "starting_energy_kwh": math.fsum(
                u.initial_inventory.energy().total for u in self.scenario.units
            )
            if isinstance(self.scenario, (PlantEnergyInputs, DcPlantEnergyInputs))
            else self.scenario.initial_inventory.energy().total,
            "terminal_min_kwh": None
            if self.joint
            else cast(EnergyInputs, self.scenario).terminal_min_kwh,
        }


# Admission/read/presentation modules do not calculate these frozen results.
# All other source files, dependencies and interpreter bindings stay included;
# adding an unknown module cannot silently exempt it from the comparison.
_NON_NUMERICAL = {
    "assistant_context.py",
    "assistant_installation.py",
    "assistant_materials.py",
    "assistant_report.py",
    "assistant_rows.py",
    "assistant_calculation_sources.py",
    "energy_comparison.py",
    "comparison_inputs.py",
    "comparison_report.py",
    "http_app.py",
    "http_assets.py",
    "http_documents.py",
    "http_index.py",
    "http_places.py",
    "http_projects.py",
    "http_replay.py",
    "http_runs.py",
    "http_views.py",
    "pv_operating_report.py",
    "report_copy.py",
    "report_energy.py",
    "report_equipment.py",
    "report_generation.py",
    "report_materials.py",
    "report_measurements.py",
    "report_project.py",
    "report_text_certificates.py",
    "report_text_energy.py",
    "report_text_equipment.py",
    "report_text_generation.py",
    "report_text_grid.py",
    "report_text_materials.py",
    "report_text_rules.py",
    "report_text_wiring.py",
    "report_wiring.py",
    "direct_beam_report.py",
    "geometric_pv_report.py",
    "report_inputs.py",
    "report_kernel.py",
    "report_model.py",
    "report_pv_components.py",
    "report_pvlib.py",
    "report_analysis_sources.py",
    "report_equipment_sources.py",
    "report_profile_sources.py",
    "report_run_inputs.py",
    "report_sources.py",
}


def numerical_key(
    workspace: Workspace,
    side: EnergyComparisonSide,
    *,
    common_ac: bool = False,
    documents: FrozenDocuments | None = None,
) -> str:
    """Compare frozen algorithms within a coupling and common AC quantities across couplings."""
    # A shared release can reuse its verified inventory. Models, parameters and
    # the AC projection must still come from each individual calculation.
    reader = documents if documents is not None else workspace.blobs
    bundle = reader.object(str(side.pinned["runtime_bundle"]))
    files = bundle.get("files")
    if not isinstance(files, list):
        raise VersionUnavailable("retained calculation source inventory required")
    source: list[Json] = []
    for raw in files:
        item = source_object(raw)
        path, sha = item.get("path"), item.get("sha256")
        if not isinstance(path, str) or not isinstance(sha, str):
            raise VersionUnavailable("retained calculation source binding required")
        if (
            path.startswith("src/linker_engine/planning/")
            and path.removeprefix("src/linker_engine/planning/") in _NON_NUMERICAL
        ):
            continue
        source.append({"path": path, "sha256": sha})
    context = source_object(side.run.manifest.get("context"))
    parameters = source_object(context.get("parameters"))
    return digest(
        encode(
            {
                **{k: v for k, v in bundle.items() if k != "files"},
                "files": source,
                "policy": "retained_source_except_presentation_rpc_v1",
                "models": side.numerical_models(common_ac=common_ac),
                "parameters": {
                    k: v
                    for k, v in parameters.items()
                    if k not in {"kind", "max_intervals", "max_unit_intervals"}
                },
            }
        )
    )


def comparison_side(
    workspace: Workspace, actor: Actor, project_id: str, run_id: str
) -> EnergyComparisonSide:
    run = workspace.run(actor, run_id)
    if run.project_id != project_id:
        raise NotFound("comparison result not found in this project")
    result = run.result
    if (
        run.state != "succeeded"
        or not isinstance(result, dict)
        or result.get("kind") not in KINDS
    ):
        raise InvalidInput("comparison requires two completed energy calculations")
    if (
        result.get("project_id") != project_id
        or result.get("revision") != run.revision
        or result.get("manifest_sha256") != run.manifest_sha256
        or result.get("input_sha256") != run.manifest.get("input_sha256")
        or digest(encode(result)) != run.result_sha256
    ):
        raise VersionUnavailable(
            "comparison result identity differs from its saved run"
        )
    inputs = workspace.pinned_inputs(run.manifest)
    scenario: EnergyInputs | PlantEnergyInputs | DcPlantEnergyInputs = (
        DcPlantEnergyInputs.from_project(inputs)
        if result["kind"] == "plant_shared_dc_energy_replay_v1"
        else PlantEnergyInputs.from_project(inputs)
        if result["kind"] == "plant_ac_energy_replay_v1"
        else EnergyInputs.from_project(inputs)
    )
    if (result["kind"] == "shared_dc_energy_replay_v1") != (
        scenario.coupling == "shared_dc"
    ):
        raise VersionUnavailable("comparison coupling differs from its saved result")
    context = source_object(run.manifest.get("context"))
    models = source_object(context.get("models"))
    expected_battery = (
        "distinct_woo_shared_dc_ports_v1"
        if isinstance(scenario, DcPlantEnergyInputs)
        else "distinct_woo_battery_only_ac_equivalents_v1"
        if isinstance(scenario, PlantEnergyInputs)
        else "constant_window_shared_dc_bus_v1"
        if scenario.coupling == "shared_dc"
        else "constant_window_single_ac_bus_v1"
    )
    if (
        models.get("replay") != result["kind"]
        or models.get("battery") != expected_battery
        or source_object(result.get("model")).get("version") != expected_battery
        or result.get("runtime_sha256") != context.get("code_sha256")
    ):
        raise VersionUnavailable("saved comparison model is unsupported or mismatched")
    return EnergyComparisonSide(run, result, inputs, scenario)


def source_object(value: Json | None) -> Object:
    if not isinstance(value, dict):
        raise VersionUnavailable("comparison source document is unavailable")
    return value


def operating_schedule(side: EnergyComparisonSide, *, times_only: bool) -> Json:
    rows: list[Json] = []
    for period in side.scenario.schedule:
        row = period.model_dump(mode="json")
        for key in ("start_utc", "end_utc"):
            row[key] = datetime.fromisoformat(row[key]).astimezone(UTC).isoformat()
        rows.append(
            {
                k: v
                for k, v in row.items()
                if not times_only or k in ("start_utc", "end_utc")
            }
        )
    return rows
