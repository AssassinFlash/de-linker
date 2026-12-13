"""Read a saved report in the requested language with its own frozen supporting evidence."""

from __future__ import annotations

from typing import cast

from pydantic import ValidationError

from linker_engine.models import Report

from .assistant_calculation_sources import (
    SavedSource,
    matches_run_inputs,
    source_periods,
)
from .assistant_installation import (
    _installation_report_projection,
    _report_source_projection,
)
from .assistant_materials import material_facts
from .canonical import Json, Object
from .certificate_information import report_source_with_information
from .errors import InvalidInput
from .installation_protection_report import protection_section
from .records import Run
from .report_copy import check_label, text
from .report_model import build_report
from .workspace import Workspace


class _SavedReport(Report):
    """Older stored section sets omitted display headings and the timestamp."""

    title: str = ""
    subtitle: str = ""
    generated_at: str = ""


def _validate_report(report: Object) -> None:
    # Validate against the producer's contract without reserializing history.
    try:
        saved = _SavedReport.model_validate(report, strict=True)
    except ValidationError as error:
        raise InvalidInput("saved report structure is invalid") from error
    for section in saved.sections:
        table = section.table
        if table is not None and any(
            len(cells) != len(table.columns) for cells in table.rows
        ):
            raise InvalidInput("saved report table differs from its columns")


def _equipment_report_labels(
    source: SavedSource, locale: str
) -> tuple[dict[str, str], dict[str, str]]:
    """Use frozen semantic identities, never private names in saved headings."""
    labels: dict[str, str] = {}
    scopes: dict[str, str] = {}
    plant = source.equipment_plant
    if plant is not None:
        names = {unit.id: unit.name for unit in plant.units if unit.id and unit.name}
        for index, unit_name in enumerate(names.values(), 1):
            scopes[unit_name] = f"{text('plant_unit', locale)} {index}"
        for index, group in enumerate(plant.parallel_groups, 1):
            if group.unit_ids and all(uid in names for uid in group.unit_ids):
                group_name = ", ".join(names[uid] for uid in group.unit_ids)
                scopes[group_name] = f"{text('plant_group', locale)} {index}"
    assessment = source.equipment
    if assessment is None:
        return labels, scopes
    for index, system in enumerate(assessment.systems, 1):
        if system.name:
            scopes[system.name] = f"{text('plant_unit', locale)} {index}"
    for index, check in enumerate(assessment.checks):
        semantic = check.semantic_id or check.id
        identifier = (
            f"check-controller-network-{index}"
            if semantic == "plant_controller_network_count"
            else f"check-{index}"
        )
        labels[identifier] = check_label(semantic, locale)
    for item in [*assessment.checks, *assessment.installation_requirements]:
        if item.unit_name:
            scopes.setdefault(item.unit_name, text("plant_unit", locale))
        if item.group_name:
            scopes.setdefault(item.group_name, text("plant_group", locale))
    return labels, scopes


def _equipment_scope_text(
    value: str, scopes: dict[str, str], *, exact: bool = True
) -> str:
    """Replace only producer scope prefixes; engineering numbers stay untouched."""
    for name, label in sorted(scopes.items(), key=lambda item: -len(item[0])):
        if exact and value == name:
            return label
        if value.startswith(name + " · "):
            return (
                label
                + " · "
                + _equipment_scope_text(value[len(name) + 3 :], scopes, exact=exact)
            )
    return value


def _localized_report(
    report: Object, source: Object | None, locale: str, *, private_materials: bool
) -> Object:
    if report.get("locale") != locale:
        if source is None:
            raise InvalidInput("saved report source is missing")
        return cast(
            Object,
            build_report(_report_source_projection(source, locale)).model_dump(
                mode="json"
            ),
        )
    if not private_materials:
        return report
    if source is not None:
        return _installation_report_projection(report, source, locale)
    # Source-less historical reports remain readable. Their fixed
    # installation scope is safe, but unstructured project details
    # cannot be separated from private text without the native source.
    sections: list[Json] = []
    for section in cast(list[Object], report.get("sections", [])):
        if str(section.get("id", "")).startswith("installation-"):
            sections.append(
                {
                    **section,
                    "title": text("installation", locale),
                    "rows": section.get("rows", [])
                    if section.get("id") == "installation-pv-string-links"
                    else [],
                    "table": None,
                }
            )
        elif section.get("id") in ("bom", "site-materials"):
            sections.append({**section, "table": None})
        else:
            sections.append(section)
    return {**report, "sections": sections}


def _visible_rows(
    workspace: Workspace, run: Run, report: Object, source: Object | None, locale: str
) -> list[Json]:
    identifiers = [
        str(section["id"]) for section in cast(list[Object], report["sections"])
    ]
    has_checks = any(key.startswith("check-") for key in identifiers)
    has_installation = any(key.startswith("installation-") for key in identifiers)
    if source is None and has_checks:
        # Source-less history can recover unit aliases from its authored inputs.
        inputs = workspace.pinned_inputs(run.manifest)
        saved = SavedSource.read(
            {key: inputs.get(key) for key in ("equipment", "equipment_plant")}
        )
    else:
        saved = SavedSource.read(
            source or {},
            translate=source is not None and report.get("locale") != locale,
            installation=has_installation,
        )
    check_titles, scope_names = _equipment_report_labels(saved, locale)
    report = _localized_report(
        report,
        source,
        locale,
        private_materials=has_installation
        or "existing-system" in identifiers
        or "site-materials" in identifiers,
    )
    rows: list[Json] = []
    saved_sections = cast(list[Object], report.get("sections", []))
    # A large report can exceed the bounded assistant view. The selected
    # national review must reach Genie before unrelated detailed tables.
    ordered_sections = [
        section
        for section in saved_sections
        if str(section.get("id", "")).startswith("country-rule-")
    ] + [
        section
        for section in saved_sections
        if not str(section.get("id", "")).startswith("country-rule-")
    ]
    declared_unit = 0
    for section in ordered_sections:
        if section.get("id") in {"site", "grid-connection-declarations"}:
            continue  # Owner-entered addresses, references and notes stay in the report.
        title = str(section.get("title", ""))
        if str(section.get("id", "")).startswith("declared-equipment-demand-"):
            declared_unit += 1
            title = f"{text('plant_unit', locale)} {declared_unit}"
        elif str(section.get("id", "")).startswith("check-controller-network-"):
            # The saved owner heading contains the project’s free group name.
            title = check_label("plant_controller_network_count", locale)
        elif str(section.get("id", "")).startswith("check-"):
            # Older source-less reports remain readable without releasing
            # an unstructured customer-defined system/group heading.
            title = check_titles.get(str(section["id"]), text("equipment", locale))
        title = _equipment_scope_text(title, scope_names)
        # Comparison-side paragraphs contain the customer's free source note.
        paragraphs = (
            []
            if section.get("id") in {"comparison-baseline", "comparison-candidate"}
            or (source is None and has_checks and section.get("id") == "conditions")
            else section.get("paragraphs", [])
        )
        for paragraph in cast(list[str], paragraphs):
            rows.append(
                {
                    "label": title,
                    "value": _equipment_scope_text(paragraph, scope_names),
                }
            )
        for row in cast(list[Object], section.get("rows", [])):
            # The comparison also repeats site fields outside the site section.
            if section.get("id") == "existing-system" and row.get("label") == text(
                "existing_system", locale
            ):
                continue  # Owner-entered name. Keep the recorded power and scope.
            if row.get("label") == text("location", locale):
                continue
            # Device source notes stay in the owned report like other private
            # project notes; they are not part of the assistant projection.
            if str(section.get("id", "")).startswith("certificate-device-") and (
                row.get("label") == text("certificate_condition_source_note", locale)
            ):
                continue
            if str(section.get("id", "")).startswith("pvgis-roof-reference-") and (
                row.get("label") == text("pvgis_reference_note", locale)
            ):
                continue  # The owned report retains this free-form assumption.
            if str(section.get("id", "")).startswith(
                ("pvlib-reference-", "geometric-pv-reference-")
            ) and (
                row.get("label")
                in {
                    text(key, locale)
                    for key in (
                        "pvlib_note",
                        "geometric_pv_original_note",
                        "pvlib_original_request",
                        "pvlib_array",
                        "pvlib_converter",
                        "pvlib_selected_dc_group",
                    )
                }
            ):
                # Notes, editable identifiers and the coordinate-bearing
                # request remain in the owner's report, not assistant input.
                continue
            # Original report text is history; current document access is separate.
            rows.append(
                {
                    "label": f"{title}: "
                    + (
                        text("source", locale)
                        if source is None
                        and has_checks
                        and section.get("id") == "conditions"
                        else _equipment_scope_text(str(row["label"]), scope_names)
                    ),
                    "value": row["value"],
                }
            )
        table = section.get("table")
        if section.get("id") == "installation-pv-string-links":
            # Keep the fixed scope/missing-plan explanation above, while
            # user-defined string/circuit/endpoint IDs stay owner-only.
            continue
        if isinstance(table, dict):
            if (
                source is None
                and has_checks
                and section.get("id") in ("bom", "site-materials")
            ):
                continue  # Historical unstructured product labels can embed names.
            columns = cast(list[str], table["columns"])
            for cells in cast(list[list[str]], table["rows"]):
                rows.append(
                    {
                        "label": title,
                        "value": {
                            column: text("plant_unit", locale)
                            if source is None
                            and has_checks
                            and column == text("plant_unit", locale)
                            else _equipment_scope_text(
                                cell,
                                scope_names,
                                exact=column == text("plant_unit", locale),
                            )
                            for column, cell in zip(columns, cells, strict=True)
                        },
                    }
                )
    return rows


def report_rows(
    workspace: Workspace, run: Run, locale: str
) -> tuple[list[Json], Object | None]:
    """Read the frozen source once for presentation and the associated evidence."""
    result = run.result
    if result is None:
        raise InvalidInput("saved report model is missing")
    report = result.get("report")
    if not isinstance(report, dict):
        raise InvalidInput("saved report model is missing")
    _validate_report(report)
    dependencies = result.get("dependencies", {})
    if not isinstance(dependencies, dict):
        raise InvalidInput("saved report dependencies are invalid")
    context = run.manifest.get("context")
    assets = context.get("assets") if isinstance(context, dict) else None
    if isinstance(assets, dict) and "report.source" in assets:
        if dependencies.get("report_source") != assets["report.source"]:
            raise InvalidInput("saved report differs from the frozen report source")
    source: Object | None = None
    if isinstance(dependencies.get("report_source"), str):
        source = report_source_with_information(workspace.blobs, dependencies)
        if not matches_run_inputs(source, run):
            raise InvalidInput("saved report source differs from selected result")
    # Unversioned reports may have inline material rows only. Once a materials
    # model is frozen, deleting both result references must not downgrade it.
    models = context.get("models") if isinstance(context, dict) else None
    source_dependencies = source.get("dependencies") if source else None
    if result.get("materials_sha256") is None and (
        "materials_model" in dependencies
        or isinstance(source_dependencies, dict)
        and "materials_model" in source_dependencies
        or isinstance(models, dict)
        and "materials" in models
    ):
        raise InvalidInput("saved report materials identity is missing")
    return _visible_rows(workspace, run, report, source, locale), source


def _comparison(row: Object) -> Object:
    return {
        key: row[key]
        for key in (
            "status",
            "reason",
            "measured",
            "maximum",
            "voltage_v",
            "current_kind",
            "minimum_fault_a",
            "core_role",
            "cross_section_mm2",
            "k_a_sqrt_s_per_mm2",
            "maximum_clear_s",
            "coverage_min_fault_a",
            "coverage_max_fault_a",
        )
        if key in row
    }


def _protection_comparisons(protection: Object) -> Object:
    descriptions: dict[str, Json] = {}
    for lang in ("en", "de"):
        cases: list[Json] = []
        for index, case in enumerate(cast(list[Object], protection["assessments"]), 1):
            thermal: list[Json] = []
            for position, row in enumerate(
                cast(list[Object], case.get("thermal", [])), 1
            ):
                thermal.append(
                    {
                        **_comparison(row),
                        "run_id": f"{'Leiter' if lang == 'de' else 'Conductor'} {position}",
                    }
                )
            cases.append(
                {
                    "scenario": f"{'Schutzfall' if lang == 'de' else 'Protection case'} {index}",
                    "breaking": _comparison(cast(Object, case["breaking"])),
                    "disconnection": _comparison(cast(Object, case["disconnection"])),
                    "thermal": thermal,
                }
            )
        section = protection_section({"assessments": cases}, lang)
        descriptions[lang] = {
            "scope": section.paragraphs[0],
            "rows": [
                {"label": row.label, "value": row.value}
                for row in section.rows
                if row.href is None
            ],
        }
    return descriptions


def report_facts(
    workspace: Workspace, run: Run, result: Object, source: Object | None
) -> Object:
    """Bind language-independent facts and bilingual explanations to this saved report."""
    facts: Object = {"calculation_sources": source_periods(source) if source else None}
    installation = source.get("installation") if source else None
    protection = (
        installation.get("protection_review")
        if isinstance(installation, dict)
        else None
    )
    if isinstance(protection, dict) and isinstance(protection.get("assessments"), list):
        manifest_context = run.manifest.get("context")
        assets = (
            manifest_context.get("assets")
            if isinstance(manifest_context, dict)
            else None
        )
        dependencies = result.get("dependencies")
        if (
            not isinstance(assets, dict)
            or not isinstance(dependencies, dict)
            or assets.get("report.source") != dependencies.get("report_source")
        ):
            raise InvalidInput("saved protection differs from the frozen report source")
        facts["protection_comparisons"] = _protection_comparisons(protection)
    facts.update(material_facts(workspace, run, result, source))
    return facts
