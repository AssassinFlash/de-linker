"""Keep offered equipment, installation needs and reference panels in their own lists."""

from __future__ import annotations

from typing import cast

from linker_engine.models import (
    Report,
    ReportRow,
    ReportSection,
    ReportTable,
)

from .canonical import Object
from .project_materials import (
    listed_materials,
    material_list,
    material_name,
    material_quantity,
    material_reference,
    material_scope,
    panel_description,
    project_materials,
)
from .report_copy import row, text
from .report_numbers import number
from .report_pv_components import pv_components_note


def _material_table(
    lines: list[Object], section_id: str, title: str, locale: str
) -> ReportSection:
    material_documents: dict[tuple[str, int, str], ReportRow] = {}
    rows: list[list[str]] = []
    for line in lines:
        origin = line.get("source")
        citation = origin.get("document") if isinstance(origin, dict) else None
        if isinstance(citation, dict):
            url, page = cast(str, citation["url"]), cast(int, citation["page"])
            source_label = (
                "material_installation_source"
                if isinstance(origin, dict)
                and origin.get("origin") == "_linker_installation_facts"
                and line["handling"] != "manufacturer_included"
                else "material_package_source"
            )
            material_documents[(url, page, source_label)] = ReportRow(
                label=f"{text('source', locale)} · {text('page', locale)} {page}",
                value=text(source_label, locale),
                href=url,
            )
            reference = f"{text('page', locale)} {page}"
        else:
            reference = material_reference(line)
        rows.append(
            [
                material_quantity(line, locale),
                material_name(line, locale),
                reference,
                material_scope(line, locale),
            ]
        )
    if all(line.get("basis") == "manufacturer_one_end_mapping" for line in lines):
        scope_key = "terminal_material_scope"
    elif all(
        line["handling"] == "installation_requirement"
        and line.get("basis") != "manufacturer_one_end_mapping"
        for line in lines
    ):
        scope_key = "installation_scope"
    else:
        scope_key = "bom_scope"
    return ReportSection(
        id=section_id,
        title=title,
        paragraphs=[text(scope_key, locale)] if title == text("bom", locale) else [],
        rows=list(material_documents.values()),
        table=ReportTable(
            columns=[
                text("quantity", locale),
                text("product", locale),
                text("reference", locale),
                text("material_handling", locale),
            ],
            rows=rows,
        ),
    )


def _material_evidence(lines: list[Object], locale: str) -> list[ReportSection]:
    sources: dict[tuple[str, str, str, str], ReportSection] = {}
    quotations: set[tuple[str, str, str]] = set()
    for line in lines:
        source = line.get("source")
        document = source.get("document") if isinstance(source, dict) else None
        if not isinstance(document, dict):
            continue
        url = str(document["url"])
        document_id = str(document.get("document_id") or "")
        revision = str(document.get("document_revision") or "")
        file_hash = str(document.get("blob_sha256") or "")
        key = (url, document_id, revision, file_hash)
        section = sources.get(key)
        if section is None:
            section = ReportSection(
                id=f"material-evidence-{len(sources) + 1}",
                tier="appendix",
                title="Quellen zur Materialliste"
                if locale == "de"
                else "Material list sources",
                rows=[ReportRow(label=text("source", locale), value=url, href=url)],
            )
            sources[key] = section
            for label, value in (
                (
                    "Dokumentreferenz" if locale == "de" else "Document reference",
                    document_id,
                ),
                ("Dokumentstand" if locale == "de" else "Document revision", revision),
                ("PDF · SHA-256", file_hash),
            ):
                if value:
                    section.rows.append(ReportRow(label=label, value=value))
        quote = str(document.get("quote") or "")
        if not quote:
            continue
        page = document["page"]
        material = " · ".join(
            filter(
                None, (str(line.get("parent_label") or ""), material_name(line, locale))
            )
        )
        label = f"{material} · {text('page', locale)} {page}"
        citation = (section.id, label, quote)
        if citation not in quotations:
            quotations.add(citation)
            section.rows.append(ReportRow(label=label, value=quote))
    return list(sources.values())


def frozen_material_sections(lines: list[Object], locale: str) -> list[ReportSection]:
    if not lines:
        return []
    lines = listed_materials(lines)
    panel_types = ("pv_reference", "pv_declared")
    if not any(
        line["handling"] in panel_types or "package_supply" in line for line in lines
    ):
        return [
            _material_table(lines, "bom", text("bom", locale), locale),
            *_material_evidence(lines, locale),
        ]
    sections = []
    lists: dict[str, list[Object]] = {}
    for line in lines:
        lists.setdefault(material_list(line, locale), []).append(line)
    for section_id, key in (
        ("bom", "equipment_list"),
        ("site-materials", "site_material_list"),
    ):
        title = text(key, locale)
        group = lists.get(title)
        if group:
            sections.append(_material_table(group, section_id, title, locale))
    return [*sections, *_material_evidence(lines, locale)]


def panel_schedule(
    sections: list[ReportSection], lines: list[Object], locale: str
) -> None:
    panels = [
        line for line in lines if line["handling"] in ("pv_reference", "pv_declared")
    ]
    if not panels:
        return
    design = next(
        (section for section in sections if section.id == "pv-components"), None
    )
    if design is None:
        design = ReportSection(
            id="pv-components", title=text("pv_components_title", locale)
        )
        sections.append(design)
    design.title = material_list(panels[0], locale)
    if design.table:
        design.table.columns[1] = text("panel_parameters", locale)
    else:
        design.paragraphs = (
            []
            if panels[0]["handling"] == "pv_declared"
            else [text("panel_design_only", locale)]
        )
        design.table = ReportTable(
            columns=[text("quantity", locale), text("panel_parameters", locale)],
            rows=[
                [
                    str(line["quantity"])
                    if line.get("quantity") is not None
                    else text("not_defined", locale),
                    material_name(line, locale),
                ]
                for line in panels
            ],
        )


def separate_panel_lists(report: Report, materials: Object) -> Report:
    """Reissue only material tables from their original frozen quantities and sources."""
    lines = cast(list[Object], materials.get("lines", []))
    if not any(line["handling"] in ("pv_reference", "pv_declared") for line in lines):
        return report
    revised = report.model_copy(deep=True)
    materials_to_insert = frozen_material_sections(lines, revised.locale)
    sections = []
    for section in revised.sections:
        if section.id in ("bom", "site-materials"):
            sections.extend(materials_to_insert)
            materials_to_insert = []
        elif not section.id.startswith("material-evidence-"):
            sections.append(section)
    sections.extend(materials_to_insert)
    panel_schedule(sections, lines, revised.locale)
    revised.sections = sorted(sections, key=lambda section: section.tier == "appendix")
    return revised


def module_table(components: list[Object], locale: str) -> ReportTable:
    return ReportTable(
        columns=[
            text("quantity", locale),
            text("model", locale),
            text("pv_components_module_power", locale),
        ],
        rows=[
            [
                number(component["quantity"], locale),
                panel_description(component, locale),
                number(component["stc_power_w"], locale, "W"),
            ]
            for component in components
        ],
        column_weights=[1, 3, 2],
    )


def material_sections(
    source: Object, locale: str
) -> tuple[list[ReportSection], list[Object]]:
    sections: list[ReportSection] = []
    materials = source.get("materials")
    if not isinstance(materials, dict):
        materials = project_materials(source)
    lines = cast(list[Object], materials["lines"])
    sections.extend(frozen_material_sections(lines, locale))

    pv_parts = source.get("pv_components")
    if isinstance(pv_parts, dict):
        part_rows: list[ReportRow] = []
        part_table: ReportTable | None = None
        if pv_parts["status"] == "available":
            components = cast(list[Object], pv_parts["components"])
            part_paragraphs = [
                text(
                    "pv_components_roof_scope"
                    if pv_parts["scope"] == "saved_roof"
                    else "pv_components_scope",
                    locale,
                )
            ]
            if pv_parts["scope"] == "dc_group":
                part_paragraphs.append(text("pv_components_dc_scope", locale))
            if pv_parts["layout_revision"] is not None:
                part_rows.append(row(locale, "revision", pv_parts["layout_revision"]))
            part_rows.append(
                row(
                    locale,
                    "pv_components_capacity",
                    number(pv_parts["nameplate_kwp"], locale, "kWp"),
                )
            )
            part_table = module_table(components, locale)
        else:
            component_note = pv_components_note(pv_parts, locale)
            part_paragraphs = [component_note] if component_note is not None else []
        sections.append(
            ReportSection(
                id="pv-components",
                title=text("pv_components_title", locale),
                paragraphs=part_paragraphs,
                rows=part_rows,
                table=part_table,
            )
        )

    return sections, lines
