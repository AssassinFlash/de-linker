"""Small, language-independent facts from the selected immutable report source."""

from __future__ import annotations

from datetime import UTC, datetime
from typing import cast

from pydantic import BaseModel, ValidationError

from .canonical import Json, Object
from .errors import InvalidInput
from .records import Run
from .workspace import Workspace

type _Records = list[dict[str, object]]


class _ScopedEvidence(BaseModel):
    unit_name: str | None = None
    group_name: str | None = None
    conditions: _Records = []
    documents: _Records = []


class _SavedCheck(_ScopedEvidence):
    id: str
    semantic_id: str | None = None
    facts: _Records = []


class _SavedUnit(BaseModel):
    id: str | None = None
    name: str | None = None
    assessment: _SavedAssessment | None = None


class _SavedAssessment(BaseModel):
    checks: list[_SavedCheck] = []
    systems: list[_SavedUnit] = []
    installation_requirements: list[_ScopedEvidence] = []
    manufacturer_pair: _ScopedEvidence | None = None
    selected_products: _Records = []
    provisional_bill_of_materials: _Records = []


class _SavedGroup(BaseModel):
    unit_ids: list[str] = []


class _SavedPlant(BaseModel):
    units: list[_SavedUnit] = []
    parallel_groups: list[_SavedGroup] = []


class _SavedRows(BaseModel):
    rows: _Records


class _SavedMaterials(BaseModel):
    lines: _Records


class _SavedDevice(BaseModel):
    id: str
    ports: _Records


class _SavedCondition(BaseModel):
    condition: dict[str, object]
    limit: dict[str, object]
    segments: _Records


class _SavedCircuit(BaseModel):
    conditions: list[_SavedCondition] = []
    endpoints: _Records = []


class _SavedCircuits(BaseModel):
    circuits: list[_SavedCircuit]
    reference_current_segments: _Records = []


class _ProtectionCase(BaseModel):
    breaking: dict[str, object]
    disconnection: dict[str, object]
    thermal: _Records = []


class _SavedProtection(BaseModel):
    assessments: list[_ProtectionCase] = []


class _SavedInstallation(BaseModel):
    instances: list[_SavedDevice] = []
    cables: _Records = []
    material_review: _SavedRows | None = None
    pv_string_reconciliation: _SavedRows | None = None
    terminal_assessment: _SavedCircuits | None = None
    electrical: _SavedCircuits | None = None
    protection_review: _SavedProtection | None = None


class _SavedReference(BaseModel):
    arrays: _Records = []
    converters: _Records = []
    used_by: _Records = []


class _SavedEnergy(BaseModel):
    assessment: _SavedAssessment | None = None
    schedule: _Records = []
    operating_periods: _Records = []


class _SavedComparison(BaseModel):
    baseline: _SavedEnergy | None = None
    candidate: _SavedEnergy | None = None


class _Trace(BaseModel):
    run_id: str
    revision: int


class _SiteBrief(BaseModel):
    site: dict[str, object]


class _TranslatedCheck(BaseModel):
    status: str
    reason: str | None
    actual: object
    required: object
    facts: _Records


class _TranslatedAssessment(BaseModel):
    overall_status: str
    selected_products: _Records
    checks: list[_TranslatedCheck]


class _TranslationFields(BaseModel):
    """Only an actual language change needs the original renderer inputs."""

    title: str
    generated_at: str
    source_runs: list[_Trace]
    brief: _SiteBrief | None = None
    equipment: _TranslatedAssessment | None = None


class SavedSource(BaseModel):
    """The collections the assistant consumes, independent of the report layout.

    Historical reports may omit entire collections. A present collection still
    has to contain records, including the checks on each converter.
    """

    equipment: _SavedAssessment | None = None
    equipment_plant: _SavedPlant | None = None
    customer_equipment: _Records = []
    materials: _SavedMaterials | None = None
    installation: _SavedInstallation | None = None
    source_runs: _Records = []
    pvlib_references: list[_SavedReference] = []
    geometric_pv_references: list[_SavedReference] = []
    pvgis_roof_ac_references: list[_SavedReference] = []
    pvgis_known_ac_references: list[_SavedReference] = []
    energy_equipment: _SavedEnergy | None = None
    energy_scenario: _SavedEnergy | None = None
    comparison: _SavedComparison | None = None

    @classmethod
    def read(
        cls, source: Object, *, translate: bool = False, installation: bool = False
    ) -> SavedSource:
        try:
            saved = cls.model_validate(source, strict=True)
            if translate:
                _TranslationFields.model_validate(source, strict=True)
        except ValidationError as error:
            raise InvalidInput("saved report source structure is invalid") from error
        if translate or installation:
            plan = saved.installation
            if (
                plan is not None
                and not {"instances", "cables"} <= plan.model_fields_set
            ):
                raise InvalidInput("saved installation source is incomplete")
            if saved.equipment is not None and saved.materials is None:
                required = {"selected_products", "provisional_bill_of_materials"}
                if not required <= saved.equipment.model_fields_set:
                    raise InvalidInput("saved equipment materials are incomplete")
        return saved


def _object(value: Json) -> Object:
    return value if isinstance(value, dict) else {}


def _saved_summary(value: Object) -> Object:
    """The frozen period object, under either retained name.

    Reports saved before this object was called `profile_summary` keep it as
    `summary`. Either name is that saved object. A missing object stays
    missing; this does not invent a period.
    """
    saved = value.get("profile_summary")
    if not isinstance(saved, dict):
        saved = value.get("summary")
    return _object(saved)


def _period(value: Object) -> Object | None:
    values = [value.get(key) for key in ("start_utc", "end_utc")]
    if all(item is None for item in values):
        return None
    try:
        instants = [datetime.fromisoformat(cast(str, item)) for item in values]
        if any(item.tzinfo is None for item in instants) or instants[0] >= instants[1]:
            raise ValueError
    except (TypeError, ValueError) as error:
        raise InvalidInput("the saved calculation period is invalid") from error
    return {
        key: instant.astimezone(UTC).isoformat()
        for key, instant in zip(("start_utc", "end_utc"), instants, strict=True)
    }


def _timezone(source: Object) -> Json:
    value = _object(_object(source.get("brief")).get("site")).get("timezone")
    return value if isinstance(value, str) else None


def matches_run_inputs(document: Object, run: Run) -> bool:
    """Report evidence must identify the exact revision and authored inputs."""
    return (
        document.get("project_id") == run.project_id
        and type(document.get("revision")) is int
        and document.get("revision") == run.revision
        and document.get("input_sha256") == run.manifest.get("input_sha256")
    )


def calculation_sources(workspace: Workspace, run: Run) -> Object | None:
    """No live inputs, source acquisition, calculation, localization or blob writes."""
    result = run.result
    if not result or result.get("kind") != "planning_report_v1":
        return None
    sha = _object(result.get("dependencies")).get("report_source")
    if not isinstance(sha, str):
        return None  # Older stored reports may have no retained source bundle.
    source = workspace.blobs.object(sha)
    if not matches_run_inputs(source, run):
        raise InvalidInput("saved report source differs from selected result")
    return source_periods(source)


def source_periods(source: Object) -> Object | None:
    """Read the periods from the same verified source as the report and its materials."""
    groups: list[Json] = []
    timezone = _timezone(source)
    comparison = _object(source.get("comparison"))
    for key, tmy in (
        ("pvlib_references", True),
        ("geometric_pv_references", True),
        ("pvgis_roof_ac_references", False),
    ):
        references = source.get(key, [])
        if not isinstance(references, list):
            raise InvalidInput("saved calculation sources are invalid")
        for raw in references:
            if not isinstance(raw, dict):
                raise InvalidInput("saved calculation sources are invalid")
            reference = _object(raw)
            weather = (
                _object(_object(reference.get("weather_source")).get("details"))
                if key == "geometric_pv_references"
                else _object(reference.get("weather"))
            )
            request = _object(weather.get("request"))
            interpretation = _object(weather.get("interpretation"))
            typical_year = tmy and any(
                key in weather for key in ("request", "interpretation")
            )
            parameters = _object(reference.get("parameters"))
            used = reference.get("used_by", [])
            if not isinstance(used, list):
                raise InvalidInput("saved calculation source scope is invalid")
            converter = reference.get("converter_id")
            scope = (
                "whole_reference"
                if converter is None
                else "selected_dc_group"
                if isinstance(converter, str) and converter
                else None
            )
            uses: list[tuple[str, str | None, str | None]] = []
            for item in used:
                role = _object(item).get("comparison_role", "selected")
                if not isinstance(role, str) or role not in (
                    "selected",
                    "baseline",
                    "candidate",
                ):
                    raise InvalidInput("saved calculation source scope is invalid")
                binding = _object(item).get("binding")
                # PlantEnergyKernel.profile_bindings gives pv_reference the DC quantity.
                quantity = (
                    {
                        "pv_available_ac": "pv_available_ac",
                        "pv_available_dc": "pv_available_dc",
                        "pv_reference": "pv_available_dc",
                    }.get(binding)
                    if isinstance(binding, str)
                    else None
                )
                usage = (role, quantity, scope)
                if usage not in uses:
                    uses.append(usage)
            if not uses:
                uses.append(("selected", None, scope))
            for role, quantity, source_scope in uses:
                if role not in ("selected", "baseline", "candidate"):
                    raise InvalidInput("saved calculation source scope is invalid")
                groups.append(
                    {
                        "kind": "pv",
                        "role": role,
                        "input_quantity": quantity,
                        "source_scope": source_scope,
                        "timezone": timezone
                        if role == "selected"
                        else _object(_object(comparison.get(role)).get("site")).get(
                            "timezone"
                        ),
                        "radiation_database": weather.get("radiation_database")
                        if tmy
                        else parameters.get("radiation_database"),
                        "meteorological_database": weather.get("meteo_database")
                        if tmy
                        else None,
                        **(
                            {
                                "weather_selection_period": {
                                    "start_year": request["start_year"],
                                    "end_year": request["end_year"],
                                }
                                if "start_year" in request and "end_year" in request
                                else None,
                                "synthetic_calculation_year": interpretation.get(
                                    "synthetic_energy_year"
                                ),
                            }
                            if typical_year
                            else {}
                        ),
                        "periods_utc": [_period(_saved_summary(reference))],
                    }
                )
    if not groups and isinstance(source.get("pv"), dict):
        groups.append(
            {
                "kind": "pv",
                "role": "selected",
                "input_quantity": None,
                "source_scope": None,
                "timezone": timezone,
                "periods_utc": [_period(_saved_summary(_object(source["pv"])))],
            }
        )
    scenario = _object(source.get("energy_scenario"))
    schedule = scenario.get("schedule")
    if isinstance(source.get("energy"), dict):
        groups.append(
            {
                "kind": "energy",
                "role": "selected",
                "timezone": timezone,
                "periods_utc": [_period(_object(item)) for item in schedule]
                if isinstance(schedule, list)
                else [],
            }
        )
    for role in ("baseline", "candidate"):
        side = _object(comparison.get(role))
        if not side:
            continue
        periods = side.get("operating_periods")
        groups.append(
            {
                "kind": "energy",
                "role": role,
                "timezone": _object(side.get("site")).get("timezone"),
                "periods_utc": [_period(_object(item)) for item in periods]
                if isinstance(periods, list)
                else [],
            }
        )
    # A retained source which explicitly records neither calculation is a
    # verified empty set. Older bundles missing these fields remain unknown.
    if groups or (
        "pv" in source
        and source["pv"] is None
        and "energy" in source
        and source["energy"] is None
    ):
        return {"schema_version": 1, "groups": groups}
    return None
