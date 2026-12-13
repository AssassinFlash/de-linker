"""Render frozen PV and PVGIS profiles and array sources for a selected or compared run."""

from __future__ import annotations

from typing import cast

from linker_engine.models import (
    ReportRow,
    ReportSection,
    ReportTable,
)

from .canonical import Object
from .report_copy import row, text
from .report_materials import module_table
from .report_numbers import number, percent
from .report_pv_components import pv_components_note
from .report_pvlib import pvlib_sections


def _reference_rows(reference: Object, locale: str, *, roof: bool) -> list[ReportRow]:
    parameters = cast(Object, reference["parameters"])
    summary = cast(Object, reference["profile_summary"])
    result = [
        row(locale, "pvgis_calendar_year", parameters["year"]),
        row(locale, "pvgis_radiation_database", parameters["radiation_database"]),
        row(locale, "pvgis_reference_technology", parameters["pv_technology"]),
        row(
            locale,
            "pvgis_mounting_type",
            text("pvgis_mounting_" + str(parameters["mounting_place"]), locale),
        ),
        row(
            locale,
            "pvgis_system_loss",
            percent(parameters["system_loss_percent"], locale),
        ),
        row(
            locale,
            "pvgis_terrain_horizon",
            text(
                "pvgis_horizon_included"
                if parameters["use_terrain_horizon"]
                else "pvgis_horizon_omitted",
                locale,
            ),
        ),
    ]
    note = parameters.get("source_note")
    if not roof or (isinstance(note, str) and note.strip()):
        result.append(row(locale, "pvgis_reference_note", note))
    result.extend(
        [
            row(
                locale, "pvgis_ac_energy", number(summary["energy_kwh"], locale, "kWh")
            ),
            row(locale, "period", f"{summary['start_utc']} – {summary['end_utc']}"),
        ]
    )
    if roof:
        result.append(
            row(locale, "intervals", number(summary["interval_count"], locale))
        )
    result.extend(
        row(
            locale,
            "comparison_" + str(use["comparison_role"])
            if "comparison_role" in use
            else "pvgis_source_run",
            f"{use['run_id']} / {use['revision']}",
        )
        for use in cast(list[Object], reference["used_by"])
    )
    return result


def generation_sections(source: Object, locale: str) -> list[ReportSection]:
    sections: list[ReportSection] = []
    pv = source.get("pv")
    if isinstance(pv, dict) and pv.get("kind") != "prepare_pvgis_roof_ac_reference_v1":
        profile = cast(Object, pv["profile_summary"])
        sections.append(
            ReportSection(
                id="pv",
                title=text("pv", locale),
                paragraphs=[text("pv_scope", locale)],
                rows=[
                    row(
                        locale,
                        "generation",
                        number(profile["energy_kwh"], locale, "kWh"),
                    ),
                    row(
                        locale,
                        "period",
                        f"{profile['start_utc']} – {profile['end_utc']}",
                    ),
                    row(locale, "intervals", number(profile["interval_count"], locale)),
                ],
            )
        )
    sections.extend(pvlib_sections(source, locale))
    roof_references = source.get("pvgis_roof_ac_references")
    if isinstance(roof_references, list):
        for index, roof_reference in enumerate(cast(list[Object], roof_references)):
            reference_rows = _reference_rows(roof_reference, locale, roof=True)
            reference_uses = cast(list[Object], roof_reference["used_by"])
            for array in cast(list[Object], roof_reference["arrays"]):
                native_source = cast(Object, array["source_document"])
                capture = cast(Object, native_source["capture"])
                reference_rows.append(
                    row(
                        locale,
                        "pvgis_array_source",
                        array["id"],
                        cast(str, capture["requested_url"]),
                    )
                )
            reference_table: ReportTable | None = None
            reference_paragraphs = [text("pvgis_roof_reference_scope", locale)]
            if any("comparison_role" in use for use in reference_uses) and isinstance(
                roof_reference.get("pv_components"), dict
            ):
                reference_parts = cast(Object, roof_reference["pv_components"])
                if "nameplate_kwp" in reference_parts:
                    components = cast(list[Object], reference_parts["components"])
                    reference_paragraphs.append(text("pv_components_scope", locale))
                    reference_rows.append(
                        row(
                            locale,
                            "pv_components_capacity",
                            number(reference_parts["nameplate_kwp"], locale, "kWp"),
                        )
                    )
                    reference_table = module_table(components, locale)
                else:
                    component_note = pv_components_note(reference_parts, locale)
                    if component_note is not None:
                        reference_paragraphs.append(component_note)
            sections.append(
                ReportSection(
                    id=f"pvgis-roof-reference-{index}",
                    title=text("pvgis_roof_reference", locale),
                    paragraphs=reference_paragraphs,
                    rows=reference_rows,
                    table=reference_table,
                )
            )
    known_references = source.get("pvgis_known_ac_references")
    if isinstance(known_references, list):
        for index, known_reference in enumerate(cast(list[Object], known_references)):
            site = cast(Object, known_reference["site"])
            known_rows = [
                ReportRow(
                    label=text("pvgis_known_site", locale),
                    value=f"{site['latitude']}, {site['longitude']} · {site['location_label']}",
                ),
                *_reference_rows(known_reference, locale, roof=False),
            ]
            for array in cast(list[Object], known_reference["arrays"]):
                known_rows.extend(
                    [
                        row(
                            locale,
                            "pvgis_known_power",
                            number(array["peak_power_kwp"], locale, "kWp"),
                        ),
                        row(
                            locale,
                            "pvgis_known_tilt",
                            number(array["tilt_deg"], locale, "°"),
                        ),
                        row(
                            locale,
                            "pvgis_known_azimuth",
                            number(array["azimuth_north_clockwise_deg"], locale, "°"),
                        ),
                        row(locale, "pvgis_known_note", array["source_note"]),
                        row(
                            locale,
                            "pvgis_array_source",
                            array["id"],
                            str(
                                cast(
                                    Object,
                                    cast(Object, array["source_document"])["capture"],
                                )["requested_url"]
                            ),
                        ),
                    ]
                )
            sections.append(
                ReportSection(
                    id=f"pvgis-known-reference-{index}",
                    title=text("pvgis_known_title", locale),
                    paragraphs=[text("pvgis_known_scope", locale)],
                    rows=known_rows,
                )
            )
    return sections
