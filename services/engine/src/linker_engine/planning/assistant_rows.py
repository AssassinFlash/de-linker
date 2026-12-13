"""Project saved intake, equipment, energy and PV evidence into labelled assistant rows."""

from __future__ import annotations

from typing import cast

from .brief import AnnualLoadBrief, PlanningBrief
from .canonical import Json, Object, digest, encode
from .direct_beam_read import KIND as DIRECT_BEAM_KIND
from .direct_beam_read import direct_beam_bundle, direct_beam_facts
from .equipment_kernel import EquipmentKernel
from .errors import InvalidInput
from .frozen_documents import FrozenDocuments
from .geometric_pv_inputs import KIND as GEOMETRIC_PV_KIND
from .geometric_pv_inputs import PROFILE_PURPOSE as GEOMETRIC_PV_PURPOSE
from .geometric_pv_profile import prepared_profile as geometric_pv_profile
from .geometric_pv_profile import reference_bundle as geometric_pv_bundle
from .grid_connection_report import grid_connection_sections
from .pvgis_reference_inputs import PvgisReferenceInputs
from .pvgis_reference_profile import (
    PROFILE_PURPOSE,
    prepared_reference_profile,
    reference_bundle,
)
from .records import Run
from .report_numbers import number, percent
from .workspace import Workspace

_RATIOS = frozenset(
    {
        "solar_autarky",
        "pv_input_self_use",
        "pv_onsite_available_share",
        "solar_load_share_of_requested_demand",
    }
)
_ENERGY = frozenset(
    {
        "single_ac_energy_replay_v1",
        "shared_dc_energy_replay_v1",
        "plant_ac_energy_replay_v1",
        "plant_shared_dc_energy_replay_v1",
    }
)


def _summary(value: Json) -> Json:
    """Keep aggregate metadata; interval/event arrays stay in the workbench."""
    if isinstance(value, list):
        return {
            "recorded_entries": len(value),
            "detail_scope": "not_in_assistant_summary",
        }
    if isinstance(value, dict):
        return {key: _summary(item) for key, item in value.items()}
    return value


def _rows(value: Json, locale: str, prefix: str = "") -> list[Json]:
    """Preserve producer field names and units; do not derive new metrics."""
    result: list[Json] = []
    if not isinstance(value, dict):
        return result
    for key, item in value.items():
        label = f"{prefix}.{key}" if prefix else key
        if key in _RATIOS and isinstance(item, dict):
            ratio = item.get("value")
            if isinstance(ratio, (int, float)) and not isinstance(ratio, bool):
                # Same ratio-to-percent presentation as report_model.build_report.
                result.append({"label": label, "value": percent(ratio * 100, locale)})
            else:
                result.append(
                    {
                        "label": label,
                        "value": None,
                        "undefined_reason": item.get("undefined_reason"),
                    }
                )
        elif isinstance(item, dict):
            result.extend(_rows(item, locale, label))
        elif isinstance(item, list):
            for index, child in enumerate(item):
                if isinstance(child, dict):
                    result.extend(_rows(child, locale, f"{label}[{index}]"))
                elif isinstance(child, (str, int, float, bool)) or child is None:
                    result.append({"label": f"{label}[{index}]", "value": child})
        elif isinstance(item, (int, float)) and not isinstance(item, bool):
            # Units are explicit in the existing producer's metric field names.
            unit = (
                "kWh"
                if key == "kwh" or key.endswith("_kwh")
                else "kW"
                if key.endswith("_kw")
                else "kWp"
                if key.endswith("_kwp")
                else ""
            )
            result.append({"label": label, "value": number(item, locale, unit)})
        else:
            if not isinstance(item, str) or not item.startswith(
                ("http://", "https://")
            ):
                result.append({"label": label, "value": item})
    return result


def _equipment_context(value: Json, *, system: bool = False) -> Json:
    """Display names are owner text; preserve native IDs and engineering values."""
    if isinstance(value, list):
        return [_equipment_context(item, system=system) for item in value]
    if isinstance(value, dict):
        return {
            key: _equipment_context(item, system=key in {"units", "systems"})
            for key, item in value.items()
            if key not in {"unit_name", "group_name", "rule_review"}
            and not (
                key == "project_facts"
                and value.get("model") == "declared_grid_connection_evidence_v1"
            )
            and not (system and key == "name")
        }
    return value


def _country_rule_rows(assessment: Object, locale: str) -> list[Json]:
    """Present the saved rule result without forwarding project declarations."""
    rows: list[Json] = []
    for section in grid_connection_sections(
        assessment.get("country_assessment"), locale
    ):
        if not section.id.startswith("country-rule-"):
            continue
        rows.extend({"label": section.title, "value": p} for p in section.paragraphs)
        rows.extend(
            {"label": f"{section.title}: {row.label}", "value": row.value}
            for row in section.rows
        )
    return rows


def _brief_rows(brief: Object) -> Object:
    """Reduce the saved brief to assistant-relevant facts, schema-bounded."""
    try:
        data = PlanningBrief.model_validate(brief).model_dump(mode="json")
    except ValueError:
        # A brief that fails the current schema is presented only through
        # the field names the declared models themselves define; arbitrary
        # saved keys are never forwarded to the assistant.
        data = {
            name: brief[name] for name in PlanningBrief.model_fields if name in brief
        }
        annual = data.get("annual_load")
        if isinstance(annual, dict):
            data["annual_load"] = {
                name: annual[name]
                for name in AnnualLoadBrief.model_fields
                if name in annual
            }
    # Exact coordinates and free-form project notes are unnecessary for this read.
    site = data.get("site")
    if isinstance(site, dict):
        data["site"] = {key: site.get(key) for key in ("country_code", "timezone")}
    data.pop("project_note", None)
    annual = data.get("annual_load")
    if isinstance(annual, dict):
        data["annual_load"] = {
            key: value for key, value in annual.items() if key != "source_note"
        }
    return cast(Object, data)


def project_rows(inputs: Object, locale: str) -> list[Json]:
    brief = inputs.get("brief")
    rows = _rows(_brief_rows(brief), locale) if isinstance(brief, dict) else []
    for key in ("equipment_setup", "equipment_plant"):
        if isinstance(inputs.get(key), dict):
            rows.extend(_rows(_equipment_context(inputs[key]), locale, key))
    return rows


def assessment_rows(assessment: Object, locale: str) -> list[Json]:
    return _country_rule_rows(assessment, locale) + _rows(
        _equipment_context(assessment), locale
    )


def _pv_reference(
    workspace: Workspace, run: Run, result: Object, *, purpose: str, parameters: str
) -> tuple[Object, Object, str]:
    """Bind a retained PV profile to its run before reading the provider-specific bundle."""
    asset = result.get("prepared_asset")
    if not isinstance(asset, dict):
        raise InvalidInput("saved PV reference asset is missing")
    metadata = asset.get("metadata")
    metadata_sha, raw_sha = asset.get("metadata_sha256"), asset.get("content_sha256")
    if (
        asset.get("project_id") != run.project_id
        or asset.get("purpose") != purpose
        or not isinstance(metadata, dict)
        or not isinstance(metadata_sha, str)
        or not isinstance(raw_sha, str)
        or type(metadata.get("derived_from_revision")) is not int
        or metadata.get("derived_from_revision") != run.revision
        or not isinstance(result.get("profile_summary"), dict)
        or result["profile_summary"] != metadata.get("interpretation")
    ):
        raise InvalidInput("saved PV reference metadata differs from its run")
    inputs = workspace.pinned_inputs(run.manifest)
    if (
        metadata.get("geometry_sha256") != digest(encode(inputs.get("geometry")))
        or metadata.get("parameters_sha256") != digest(encode(inputs.get(parameters)))
        or workspace.blobs.object(metadata_sha) != metadata
    ):
        raise InvalidInput("saved PV reference differs from its source")
    return inputs, metadata, raw_sha


def _geometric_rows(
    workspace: Workspace, run: Run, result: Object, locale: str
) -> list[Json]:
    inputs, metadata, raw_sha = _pv_reference(
        workspace,
        run,
        result,
        purpose=GEOMETRIC_PV_PURPOSE,
        parameters="geometric_pv_preparation",
    )
    bundle = geometric_pv_bundle(
        workspace.blobs, raw_sha, metadata, include_modules=False
    )
    geometric_pv_profile(workspace.blobs, raw_sha, metadata, bundle=bundle)
    model_inputs = cast(Object, bundle["inputs"])
    if result.get("model") == "opaque_perez_series_iv_forward_reference_v1":
        from .authored_inputs import electrical_project_inputs

        if model_inputs.get("electrical_inputs") != electrical_project_inputs(inputs):
            raise InvalidInput("saved geometric PV wiring differs from its source")
    witness = cast(Object, bundle["witness"])
    weather = cast(Object, model_inputs["weather"])
    weather_source = cast(Object, weather["source"])
    weather_details = cast(Object, weather_source["details"])
    request = cast(Object, weather_details["request"])
    interpretation = cast(Object, weather_details["interpretation"])
    geometry = cast(Object, model_inputs["geometry"])
    specifications = {
        str(item["id"]): item for item in cast(list[Object], geometry["module_specs"])
    }
    counts: dict[str, int] = {}
    for array in cast(list[Object], witness["arrays"]):
        identity = str(array["module_spec_id"])
        counts[identity] = counts.get(identity, 0) + cast(int, array["module_count"])
    return _rows(
        {
            "profile_summary": result["profile_summary"],
            "model": result["model"],
            "scope": result["scope"],
            "weather_reference": {
                "selection_start_year": request["start_year"],
                "selection_end_year": request["end_year"],
                "radiation_database": request["expected_radiation_database"],
                "meteo_database": request["expected_meteo_database"],
                "synthetic_energy_year": interpretation["synthetic_energy_year"],
                "irradiance_time_offset_hours": weather_details[
                    "irradiance_time_offset_hours"
                ],
                "months_selected": weather_details["months_selected"],
            },
            "included_modules": [
                {
                    "model": specifications[identity]["model"],
                    "quantity": count,
                    "module_power_w": number(
                        specifications[identity]["stc_power_w"], locale, "W"
                    ),
                }
                for identity, count in counts.items()
            ],
            **{
                key: result[key]
                for key in (
                    "country_assessment",
                    "equipment_release",
                    "near_shading_assessment",
                )
            },
        },
        locale,
    )


def _roof_rows(
    workspace: Workspace, run: Run, result: Object, locale: str
) -> list[Json]:
    _, metadata, raw_sha = _pv_reference(
        workspace, run, result, purpose=PROFILE_PURPOSE, parameters="pvgis_reference"
    )
    documents = FrozenDocuments(workspace.blobs)
    prepared_reference_profile(workspace.blobs, raw_sha, metadata, documents)
    bundle = reference_bundle(workspace.blobs, raw_sha, metadata, documents)
    parameters = PvgisReferenceInputs.read(bundle["parameters"])
    geometry, plan = cast(Object, bundle["geometry"]), cast(Object, bundle["plan"])
    arrays = cast(list[Object], plan["arrays"])
    modules: list[Json] = []
    for module in cast(list[Object], geometry["module_specs"]):
        count = sum(
            cast(int, a["module_count"])
            for a in arrays
            if a["module_spec_id"] == module["id"]
        )
        if not count:
            continue
        source = cast(Object, module["source"])
        modules.append(
            {
                "model": module["model"],
                "quantity": count,
                "stc_power_w": module["stc_power_w"],
                "woo": source.get("woo"),
                "document_sha256": source.get("document_sha256"),
                "page": source.get("page"),
            }
        )
    return _rows(
        {
            "profile_summary": result["profile_summary"],
            "reference_model_choices": {
                **cast(
                    Object,
                    parameters.model_dump(mode="json", exclude={"source_note"}),
                ),
                "year": str(parameters.year),
            },
            "included_modules": modules,
            "source_dependencies": metadata["dependencies"],
            "country_assessment": result.get("country_assessment"),
            "equipment_release": result.get("equipment_release"),
            "near_shading_assessment": result.get("near_shading_assessment"),
        },
        locale,
    )


def analysis_rows(workspace: Workspace, run: Run, locale: str) -> list[Json]:
    result = run.result
    if result is None:
        return []
    kind = result.get("kind")
    if not isinstance(kind, str):
        # Same legacy inference as report_sources.owned(): a result frozen
        # before kind stamps that carries an assessment is an equipment
        # qualification of the current Woo candidate pool.
        if isinstance(result.get("assessment"), dict):
            kind = EquipmentKernel.kind
        else:
            raise InvalidInput("saved result kind is missing")
    if kind == DIRECT_BEAM_KIND:
        return _rows(
            direct_beam_facts(
                cast(Object, direct_beam_bundle(workspace, run)["witness"])
            ),
            locale,
        )
    if kind in _ENERGY:
        return _rows(result.get("metrics"), locale) + _rows(
            {
                key: _summary(result.get(key))
                for key in (
                    "profile_interpretation",
                    "country_assessment",
                    "equipment_release",
                    "scenario_constraint_status",
                    "verification",
                    "model",
                    "battery_parameter_provenance",
                )
            },
            locale,
        )
    if kind == GEOMETRIC_PV_KIND:
        return _geometric_rows(workspace, run, result, locale)
    if kind == "prepare_pvgis_roof_ac_reference_v1":
        return _roof_rows(workspace, run, result, locale)
    if isinstance(result.get("profile_summary"), dict):
        return _rows(
            {
                key: result.get(key)
                for key in (
                    "profile_summary",
                    "verification",
                    "scope",
                    "warnings",
                    "model",
                    "included_modules",
                    "capacity_kwp",
                    "country_assessment",
                    "equipment_release",
                    "near_shading_assessment",
                )
            },
            locale,
        )
    if kind == "search_woo_equipment_v1":
        return _rows(_equipment_context(result.get("search")), locale)
    assessment = result.get("assessment")
    if isinstance(assessment, dict):
        # The assessment is a saved observation, not current recommendation permission.
        return assessment_rows(assessment, locale)
    return []
