"""Build the customer-facing summary and evidence appendix from one frozen project revision."""

from __future__ import annotations

from typing import Literal, cast

from linker_engine.models import (
    Report,
    ReportRow,
    ReportSection,
)

from .canonical import Object
from .certificate_report import certificate_sections
from .comparison_report import comparison_sections
from .installation_report import installation_sections
from .report_copy import row, text
from .report_energy import attach_monthly_chart, energy_sections
from .report_equipment import equipment_sections
from .report_generation import generation_sections
from .report_materials import material_sections, panel_schedule
from .report_materials import separate_panel_lists as separate_panel_lists
from .report_measurements import energy_equipment_sections
from .report_numbers import number as number
from .report_overview import summary_cards
from .report_project import project_sections


def build_report(source: Object) -> Report:
    locale = cast(Literal["en", "de"], source["locale"])
    sections = project_sections(source, locale)
    equipment, phase_conflicts = equipment_sections(source, locale)
    sections.extend(equipment)
    sections.extend(installation_sections(source, locale))
    materials, lines = material_sections(source, locale)
    sections.extend(materials)
    sections.extend(energy_equipment_sections(source, locale))
    sections.extend(generation_sections(source, locale))
    sections.extend(energy_sections(source, locale))
    comparison = source.get("comparison")
    if isinstance(comparison, dict):
        sections.extend(comparison_sections(comparison, locale, number))

    sections.extend(_traceability(source, locale))
    if isinstance(source.get("certificates"), dict):
        sections.extend(
            certificate_sections(
                cast(Object, source["certificates"]),
                locale,
                cast(Object | None, source.get("certificate_context")),
            )
        )
    report = Report(
        title=text("title", locale),
        subtitle=text("subtitle", locale),
        generated_at=str(source["generated_at"]),
        locale=locale,
        sections=sections,
        phase_conflicts=phase_conflicts,
    )
    panel_schedule(report.sections, lines, locale)
    report.summary_cards = summary_cards(source, locale)
    attach_monthly_chart(report, source)
    _arrange_appendix(report)
    return report


def _traceability(source: Object, locale: str) -> list[ReportSection]:
    sections: list[ReportSection] = []
    identity = [
        row(locale, "project_id", source["project_id"]),
        row(locale, "revision", source["revision"]),
    ]
    if source.get("input_sha256"):
        identity.append(
            ReportRow(
                label="Eingabedaten · SHA-256"
                if locale == "de"
                else "Project inputs · SHA-256",
                value=str(source["input_sha256"]),
            )
        )
    references: list[ReportRow] = []
    references.extend(
        row(locale, "data_source", label)
        for label in cast(list[str], source.get("source_labels", []))
    )
    for item in cast(list[Object], source["source_runs"]):
        value = f"{item['run_id']} · {text('revision', locale)} {item['revision']}"
        if item.get("candidate_id"):
            value += f" · {item['candidate_id']}"
        references.append(row(locale, "run", value))
        for field in (
            "manifest_sha256",
            "result_sha256",
            "input_sha256",
            "runtime_sha256",
        ):
            if item.get(field):
                references.append(ReportRow(label=field, value=str(item[field])))
    for name, dep_hash in cast(Object, source.get("dependencies", {})).items():
        if isinstance(dep_hash, str) and len(dep_hash) == 64:
            identity.append(ReportRow(label=f"{name} · SHA-256", value=dep_hash))
    sections.append(
        ReportSection(
            id="project-traceability",
            tier="appendix",
            title="Projektstand" if locale == "de" else "Project revision",
            rows=identity,
            paragraphs=[text("scope", locale)],
        )
    )
    if references:
        sections.append(
            ReportSection(id="basis", title=text("basis", locale), rows=references)
        )
    return sections


def _arrange_appendix(report: Report) -> None:
    locale = report.locale
    commercial = {
        "project",
        "site",
        "existing-system",
        "declared-equipment-demand",
        "self-consumption-comparison",
        "peak-shaving-comparison",
        "customer-selected-equipment",
        "equipment",
        "bom",
        "site-materials",
        "pv-components",
        "energy",
        "pv",
        "country-rule-review",
        "grid-connection-evidence",
    }
    for section in report.sections:
        if section.id not in commercial:
            section.tier = "appendix"
    grid = next(
        (
            section
            for section in report.sections
            if section.id == "grid-connection-evidence"
        ),
        None,
    )
    if grid:
        archives = [
            r for r in grid.rows if "https://" in r.value or "http://" in r.value
        ]
        if archives:
            grid.rows = [r for r in grid.rows if r not in archives]
            report.sections.append(
                ReportSection(
                    id="grid-source-register",
                    tier="appendix",
                    title="Netzanschluss · Quellen"
                    if locale == "de"
                    else "Grid connection sources",
                    rows=archives,
                )
            )
    material_urls = {
        row.href
        for section in report.sections
        if section.id.startswith("material-evidence-")
        for row in section.rows
        if row.href
    }
    source_links = list(
        dict.fromkeys(
            row.href
            for section in report.sections
            if section.tier == "commercial"
            for row in section.rows
            if row.href and row.href not in material_urls
        )
    )
    if source_links:
        report.sections.append(
            ReportSection(
                id="document-addresses",
                tier="appendix",
                title="Originaldokumente" if locale == "de" else "Original documents",
                paragraphs=source_links,
            )
        )
    report.sections.sort(key=lambda section: section.tier == "appendix")
