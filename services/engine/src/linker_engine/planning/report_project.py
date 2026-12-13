"""Read the project brief, retained installation and customer targets from one revision."""

from __future__ import annotations

from typing import Literal, cast

from linker_engine.models import (
    ReportRow,
    ReportSection,
)

from .canonical import Object
from .direct_beam_report import direct_beam_sections
from .geometric_pv_report import geometric_pv_sections
from .report_copy import row, text
from .report_numbers import number


def project_sections(
    source: Object, locale: Literal["en", "de"]
) -> list[ReportSection]:
    sections: list[ReportSection] = []
    sections.append(
        ReportSection(
            id="project",
            title=text("project", locale),
            rows=[
                row(locale, "project", source["title"]),
            ],
        )
    )
    brief = source.get("brief")
    if isinstance(brief, dict):
        if direction := brief.get("system_scope"):
            sections[0].rows.append(
                row(locale, "planned_system", text(f"scope_{direction}", locale))
            )
        site = cast(Object, brief["site"])
        brief_country_code = site.get("country_code")
        # A row the visitor never declared is left out rather than printed as a
        # dash: "Time zone —" reads as a field the report failed to fill, and a
        # postcode does not establish a time zone on its own.
        site_rows = [
            row(locale, label, value)
            for label, value in (
                ("location", site.get("location_label")),
                ("country", brief_country_code),
                ("timezone", site.get("timezone")),
                ("note", brief.get("project_note")),
            )
            if value
        ]
        if site_rows:
            sections.append(
                ReportSection(id="site", title=text("site", locale), rows=site_rows)
            )

    sections.extend(_retained_system(source, locale))
    direct_beam = source.get("direct_beam")
    if isinstance(direct_beam, dict):
        sections.extend(direct_beam_sections(direct_beam, locale))
    geometric_pv = source.get("geometric_pv_references")
    if isinstance(geometric_pv, list):
        sections.extend(geometric_pv_sections(geometric_pv, locale))

    sections.extend(_comparison_bounds(source, locale))
    return sections


def _retained_system(source: Object, locale: str) -> list[ReportSection]:
    sections: list[ReportSection] = []
    existing = source.get("existing_system")
    if isinstance(existing, dict):
        from .existing_system import retained_inverter_declared

        existing_rows = []
        if existing["name"]:
            existing_rows.append(row(locale, "existing_system", existing["name"]))
        if existing["inverter_power_kw"] is not None:
            existing_rows.append(
                row(
                    locale,
                    "existing_inverter_power",
                    number(existing["inverter_power_kw"], locale, "kW"),
                )
            )
        existing_paragraphs = [text("existing_system_declared", locale)]
        if existing["keep_inverter"]:
            existing_paragraphs.append(text("existing_inverter_keep", locale))
            if not retained_inverter_declared(source, selection=True):
                existing_paragraphs.append(text("existing_inverter_open", locale))
        sections.append(
            ReportSection(
                id="existing-system",
                title=text("existing_system", locale),
                paragraphs=existing_paragraphs,
                rows=existing_rows,
            )
        )

    retained = source.get("retained_inverter")
    if isinstance(retained, dict):

        def demand_rows(requirements: Object) -> list[ReportRow]:
            return [
                row(locale, label, number(value, locale, unit))
                for label, field, unit in (
                    ("declared_pv_power", "pv_dc_kw", "kWp"),
                    ("declared_usable_storage", "required_usable_kwh", "kWh"),
                    ("declared_discharge_power", "required_discharge_ac_kw", "kW"),
                )
                if (value := requirements.get(field)) is not None
            ] + [
                row(locale, label, value)
                for label, value in (
                    ("declared_grid_phase", requirements.get("grid_phase")),
                    (
                        "declared_operating_mode",
                        text(
                            "grid_connected"
                            if requirements.get("operating_mode") == "grid_connected"
                            else "declared_backup",
                            locale,
                        )
                        if requirements.get("operating_mode")
                        else None,
                    ),
                )
                if value is not None
            ]

        sections.append(
            ReportSection(
                id="declared-equipment-demand",
                title=text("declared_project_requirements", locale),
                rows=demand_rows(cast(Object, retained["requirements"])),
            )
        )
        for index, declared_unit in enumerate(
            cast(list[Object], retained.get("units", []))
        ):
            sections.append(
                ReportSection(
                    id=f"declared-equipment-demand-{index + 1}",
                    title=cast(str, declared_unit["name"]),
                    rows=demand_rows(cast(Object, declared_unit["requirements"])),
                )
            )

        profile = retained.get("profile_baseline")
        if isinstance(profile, dict):
            metrics = cast(Object, profile["baseline"])
            sections.append(
                ReportSection(
                    id="retained-energy-baseline",
                    title=text("retained_energy_baseline", locale),
                    rows=[
                        row(
                            locale,
                            "retained_profile_period",
                            f"{profile['horizon_start_utc']} – {profile['horizon_end_utc']}",
                        )
                    ]
                    + [
                        row(locale, label, number(value, locale, unit))
                        for label, field, unit in (
                            ("retained_profile_load", "load_kwh", "kWh"),
                            ("retained_profile_direct_pv", "direct_pv_use_kwh", "kWh"),
                            ("retained_profile_import", "grid_import_kwh", "kWh"),
                            ("retained_profile_peak", "peak_grid_import_kw", "kW"),
                        )
                        if (value := metrics.get(field)) is not None
                    ],
                )
            )

    return sections


def _comparison_bounds(source: Object, locale: str) -> list[ReportSection]:
    sections: list[ReportSection] = []
    self_use = source.get("self_use_comparison")
    if isinstance(self_use, dict):
        baseline = cast(Object, self_use["baseline"])
        upper = self_use["upper_kwh"]
        rows = [
            row(
                locale,
                "retained_profile_period",
                f"{self_use['horizon_start_utc']} – {self_use['horizon_end_utc']}",
            )
        ]
        rows.extend(
            row(locale, label, number(value, locale, unit))
            for label, key, unit in (
                ("retained_profile_load", "load_kwh", "kWh"),
                ("generation", "pv_available_kwh", "kWh"),
                ("retained_profile_direct_pv", "direct_pv_use_kwh", "kWh"),
                ("retained_profile_import", "grid_import_kwh", "kWh"),
                ("export", "grid_export_kwh", "kWh"),
                ("retained_profile_peak", "peak_grid_import_kw", "kW"),
            )
            if (value := baseline[key]) is not None
        )
        if upper is not None:
            rows.append(row(locale, "self_use_upper", number(upper, locale, "kWh")))
        sections.append(
            ReportSection(
                id="self-consumption-comparison",
                title=text("self_use_comparison", locale),
                paragraphs=[text("self_use_bound_basis", locale)]
                if upper is not None
                else [],
                rows=rows,
            )
        )

    peak_comparison = source.get("peak_comparison")
    if isinstance(peak_comparison, dict):
        sections.append(
            ReportSection(
                id="peak-shaving-comparison",
                title=text("peak_comparison", locale),
                paragraphs=[text("peak_bound_basis", locale)]
                if peak_comparison["lower_bound_kw"] is not None
                else [],
                rows=[
                    row(
                        locale,
                        "peak_target",
                        f"{period['start_utc']} – {period['end_utc']}: "
                        + number(period["import_cap_kw"], locale, "kW"),
                    )
                    for period in cast(
                        list[Object], peak_comparison.get("target_periods", [])
                    )
                ]
                + [
                    row(locale, label, number(value, locale, "kW"))
                    for label, field in (
                        ("peak_target", "target_kw"),
                        ("retained_profile_peak", "baseline_kw"),
                        ("peak_optimistic_bound", "lower_bound_kw"),
                    )
                    if (value := peak_comparison[field]) is not None
                ]
                + [
                    row(
                        locale,
                        "peak_result",
                        text(
                            "violated"
                            if peak_comparison["status"] == "violated"
                            else "unresolved",
                            locale,
                        ),
                    )
                ],
            )
        )

    return sections
