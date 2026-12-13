"""Join an analysis to its original inputs before exposing its profiles and proofs."""

from __future__ import annotations

from typing import cast

from .assets import Assets
from .canonical import Object
from .comparison_inputs import EnergyComparisonSide
from .dc_energy_kernel import DcEnergyKernel
from .dc_plant_inputs import DcPlantEnergyInputs
from .dc_plant_kernel import DcPlantEnergyKernel
from .direct_beam_read import KIND as DIRECT_BEAM_KIND
from .direct_beam_read import direct_beam_bundle
from .energy_inputs import EnergyInputs
from .energy_kernel import EnergyKernel
from .equipment_search_kernel import EquipmentSearchKernel
from .errors import InvalidInput, VersionUnavailable
from .geometric_pv_inputs import KIND as GEOMETRIC_PV_KIND
from .geometric_pv_inputs import MODEL_V3
from .geometric_pv_inputs import PROFILE_PURPOSE as GEOMETRIC_PV_PURPOSE
from .plant_energy_inputs import PlantEnergyInputs
from .plant_energy_kernel import PlantEnergyKernel
from .profile_assets import profile_dependencies
from .pv_preparation import PvReferenceKernel
from .pv_profile_preparation import PROFILE_PURPOSE as PVLIB_PURPOSE
from .pvgis_known_inputs import PROFILE_PURPOSE as KNOWN_AC_PURPOSE
from .pvgis_reference_kernel import PvgisRoofReferenceKernel
from .pvgis_reference_profile import PROFILE_PURPOSE as ROOF_AC_PURPOSE
from .records import Run
from .report_equipment_sources import ReportEquipment
from .report_profile_sources import ReportProfiles
from .report_pv_components import saved_roof_components
from .report_run_inputs import ReportInputsChanged, ReportRuns

Scenario = EnergyInputs | PlantEnergyInputs | DcPlantEnergyInputs


def _bind_profiles(
    runs: ReportRuns,
    profiles: ReportProfiles,
    run: Run,
    scenario: Scenario,
    inputs: Object,
    pinned: Object,
    *,
    comparison_role: str | None = None,
) -> Object | None:
    """Validate all current bindings and each historical side's own prepared PV."""
    workspace, actor, project = runs.workspace, runs.actor, runs.project
    component_list = None
    energy_profiles = (
        PlantEnergyKernel.profile_bindings(scenario)
        if isinstance(scenario, (PlantEnergyInputs, DcPlantEnergyInputs))
        else {role: (role, asset_id) for role, asset_id in scenario.profiles().items()}
    )
    for role, (measurement, asset_id) in energy_profiles.items():
        asset = Assets(workspace).get(actor, project.id, asset_id)
        if comparison_role and not profiles.supports(asset):
            continue
        try:
            bindings = profile_dependencies(
                asset, measurement, inputs, workspace.blobs, binding=role
            )
        except InvalidInput as error:
            if comparison_role:
                raise
            raise ReportInputsChanged(
                "report energy source does not match the saved project inputs"
            ) from error
        if any(pinned.get(name) != sha for name, sha in bindings.items()):
            if comparison_role:
                raise VersionUnavailable("comparison PV source bindings differ")
            raise ReportInputsChanged("report energy source dependencies have changed")
        if not profiles.supports(asset):
            continue
        profiles.record(
            asset,
            run,
            role,
            comparison_role=comparison_role,
            converter_id=scenario.pv_converter_id
            if measurement == "pv_available_dc" and isinstance(scenario, EnergyInputs)
            else None,
        )
        if not comparison_role and asset.purpose in (ROOF_AC_PURPOSE, KNOWN_AC_PURPOSE):
            component_list = profiles.components(
                asset.content_sha256, asset.metadata_sha256, asset.metadata
            )
    return component_list


def selected_energy(
    runs: ReportRuns, equipment: ReportEquipment, profiles: ReportProfiles
) -> tuple[Object | None, Scenario | None, Object | None]:
    workspace, project, options, bases = (
        runs.workspace,
        runs.project,
        runs.options,
        runs.bases,
    )
    if options.energy_run_id is None:
        return None, None, None
    joint = "energy_plant" in project.inputs
    raw_plant = project.inputs.get("energy_plant")
    joint_dc = (
        isinstance(raw_plant, dict) and raw_plant.get("coupling") == "plant_shared_dc"
    )
    scenario: Scenario = (
        DcPlantEnergyInputs.from_project(project.inputs)
        if joint_dc
        else PlantEnergyInputs.from_project(project.inputs)
        if joint
        else EnergyInputs.from_project(project.inputs)
    )
    run = runs.owned(
        options.energy_run_id,
        DcPlantEnergyKernel.kind
        if joint_dc
        else PlantEnergyKernel.kind
        if joint
        else DcEnergyKernel.kind
        if scenario.coupling == "shared_dc"
        else EnergyKernel.kind,
        ("energy_plant", "equipment_plant") if joint else ("energy_replay",),
    )
    energy = run.result
    assert energy is not None
    equipment.bind_energy(runs, run, energy, joint)
    pinned_energy = cast(Object, energy["pinned_assets"])
    component_list = _bind_profiles(
        runs, profiles, run, scenario, project.inputs, pinned_energy
    )
    for name, sha in pinned_energy.items():
        if name.endswith(".metadata") and isinstance(sha, str):
            metadata = workspace.blobs.object(sha)
            runs.provenance(metadata)
            if name in {
                "pv_available_ac.metadata",
                "pv_available_dc.metadata",
                "pv_reference.metadata",
            }:
                raw_sha = pinned_energy.get(name.replace(".metadata", ".raw"))
                if not isinstance(raw_sha, str):
                    raise VersionUnavailable(
                        "the saved PV profile raw source is missing"
                    )
                component_list = profiles.components(
                    raw_sha,
                    sha,
                    metadata,
                    converter_id=scenario.pv_converter_id
                    if name == "pv_available_dc.metadata"
                    and isinstance(scenario, EnergyInputs)
                    else None,
                )
            module_basis = metadata.get("woo_module_inputs")
            if isinstance(module_basis, dict):
                bases[f"energy.{name}"] = workspace.blobs.put_object(module_basis)

    return energy, scenario, component_list


def selected_pv(
    runs: ReportRuns, profiles: ReportProfiles, scenario: Scenario | None, run_id: str
) -> tuple[Object, Object]:
    workspace, actor, project = runs.workspace, runs.actor, runs.project
    selected_run = runs.run(run_id)
    result = selected_run.result or {}
    prepared = result.get("prepared_asset")
    purpose = prepared.get("purpose") if isinstance(prepared, dict) else None
    pv_choice = project.inputs.get("equipment_candidate")
    comparison_pv = (
        result.get("kind") == EquipmentSearchKernel.kind
        and isinstance(pv_choice, dict)
        and pv_choice.get("run_id") == selected_run.id
        and purpose in (ROOF_AC_PURPOSE, KNOWN_AC_PURPOSE)
    )
    roof_ac = result.get("kind") == PvgisRoofReferenceKernel.kind or comparison_pv
    geometric = (
        selected_run.result is not None
        and selected_run.result.get("kind") == GEOMETRIC_PV_KIND
    )
    series_iv = geometric and result.get("model") == MODEL_V3
    run = runs.owned(
        run_id,
        GEOMETRIC_PV_KIND
        if geometric
        else EquipmentSearchKernel.kind
        if comparison_pv
        else PvgisRoofReferenceKernel.kind
        if roof_ac
        else PvReferenceKernel.kind,
        (
            "geometry",
            "geometric_pv_preparation",
            "weather_acquisition",
            *(
                (
                    "equipment_selection",
                    "pv_string_plan",
                    "equipment_plant",
                    "pv_plant_string_plan",
                )
                if series_iv
                else ()
            ),
        )
        if geometric
        else ("pvgis_reference",)
        if roof_ac and purpose == KNOWN_AC_PURPOSE
        else ("geometry", "pvgis_reference")
        if roof_ac
        else ("geometry", "pv_generation", "pv_preparation", "weather_acquisition"),
    )
    pv = run.result
    assert pv is not None
    if scenario is not None and cast(Object, pv["prepared_asset"])["id"] != (
        scenario.pv_reference_asset_id
        if isinstance(scenario, DcPlantEnergyInputs)
        else scenario.pv_available_asset_id
    ):
        raise ReportInputsChanged(
            "report PV and energy results use different generation profiles"
        )
    for name, sha in cast(Object, pv["pinned_assets"]).items():
        if name.endswith(".metadata") and isinstance(sha, str):
            runs.provenance(workspace.blobs.object(sha))
    # An explicitly selected complete PV result defines the report scope.
    # Without it, the energy profile's actual AC/DC group defines the list.
    prepared_pv = cast(Object, pv["prepared_asset"])

    asset = Assets(workspace).get(actor, project.id, str(prepared_pv["id"]))
    if geometric:
        expected: tuple[str, ...] = (GEOMETRIC_PV_PURPOSE,)
        description = "geometric PV reference"
    elif roof_ac:
        expected = (ROOF_AC_PURPOSE, KNOWN_AC_PURPOSE)
        description = "roof AC reference"
    else:
        expected = (PVLIB_PURPOSE,)
        description = "weather-based PV"
    if (
        asset.purpose not in expected
        or asset.content_sha256 != prepared_pv.get("content_sha256")
        or asset.metadata_sha256 != prepared_pv.get("metadata_sha256")
        or asset.metadata != prepared_pv.get("metadata")
    ):
        raise VersionUnavailable(f"the saved {description} asset differs")
    if geometric or roof_ac:
        bindings = profile_dependencies(
            asset, "pv_available_ac", project.inputs, workspace.blobs
        )
        if geometric:
            proof = bindings.get("pv_available_ac.woo.equipment_inputs")
            if (proof is not None) != series_iv or (
                series_iv
                and proof
                != cast(Object, pv["pinned_assets"]).get("woo.equipment_inputs")
            ):
                raise VersionUnavailable(
                    "the series PV equipment proof differs from its run"
                )
    if roof_ac:
        runs.provenance(asset.metadata)
    profiles.record(asset, run, "pv_available_ac")
    if asset.purpose != KNOWN_AC_PURPOSE:
        runs.bases["pv"] = workspace.blobs.put_object(
            cast(Object, asset.metadata["woo_module_inputs"])
        )
    return pv, profiles.components(
        asset.content_sha256, asset.metadata_sha256, asset.metadata
    )


def bind_comparison(
    runs: ReportRuns,
    profiles: ReportProfiles,
    sides: tuple[EnergyComparisonSide, EnergyComparisonSide],
) -> None:
    """A historical pair may differ from the editable project and from one another."""
    workspace, sources, bases = runs.workspace, runs.sources, runs.bases
    for index, side in enumerate(sides):
        sources.append(
            {
                "run_id": side.run.id,
                "revision": side.run.revision,
                "kind": side.result["kind"],
                "manifest_sha256": side.run.manifest_sha256,
                "result_sha256": side.run.result_sha256,
                "input_sha256": side.result["input_sha256"],
                "runtime_sha256": side.result["runtime_sha256"],
            }
        )
        if isinstance(side.result.get("equipment_binding"), dict):
            bases[f"comparison_equipment.{index}"] = side.pinned["woo.equipment_inputs"]
        for name, sha in side.pinned.items():
            if name.endswith(".metadata") and isinstance(sha, str):
                metadata = workspace.blobs.object(sha)
                runs.provenance(metadata)
                module_basis = metadata.get("woo_module_inputs")
                if isinstance(module_basis, dict):
                    bases[f"energy.comparison.{index}.{name}"] = (
                        workspace.blobs.put_object(module_basis)
                    )
        _bind_profiles(
            runs,
            profiles,
            side.run,
            side.scenario,
            side.inputs,
            side.pinned,
            comparison_role="baseline" if index == 0 else "candidate",
        )


def selected_beam(
    runs: ReportRuns, component_list: Object | None
) -> tuple[Object | None, Object | None]:
    options, bases, workspace = runs.options, runs.bases, runs.workspace
    direct_beam: Object | None = None
    if options.direct_beam_run_id is not None:
        run = runs.owned(
            options.direct_beam_run_id,
            DIRECT_BEAM_KIND,
            ("geometry", "direct_beam_visibility"),
        )
        direct_beam = {
            **direct_beam_bundle(workspace, run),
            "run_id": run.id,
            "revision": run.revision,
            "result_sha256": run.result_sha256,
            "manifest_sha256": run.manifest_sha256,
        }
        bases["direct_beam"] = cast(Object, direct_beam["dependencies"])[
            "woo.module_inputs"
        ]
        if component_list is None:
            component_list = saved_roof_components(
                direct_beam["geometry"],
                cast(Object, direct_beam["woo_module_inputs"]),
                workspace.blobs,
                run.revision,
            )

    return direct_beam, component_list
