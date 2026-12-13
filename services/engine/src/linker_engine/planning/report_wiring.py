"""Number each PV string once across its plant schedule, checks and operating points."""

from __future__ import annotations

from typing import Any, cast

from linker_engine.models import (
    ReportRow,
    ReportSection,
    ReportTable,
)

from .canonical import Json, Object
from .pv_operating_report import operating_sections
from .report_copy import row, text
from .report_numbers import comparison_values, number


def wiring_sections(
    pv_wiring: Json, locale: str
) -> tuple[list[ReportSection], dict[str, int]]:
    if not isinstance(pv_wiring, dict):
        return [], {}
    sections: list[ReportSection] = []

    plant_wiring = pv_wiring.get("method") == "woo_plant_layout_electrical_v1"
    wiring_units = cast(list[dict[str, Any]], pv_wiring.get("units", []))
    wiring_rows = (
        [
            {
                **string,
                "unit_name": unit["unit_name"],
                "inverter_instance_id": unit.get("inverter_instance_id"),
            }
            for unit in wiring_units
            for string in unit["assessment"]["strings"]
        ]
        if plant_wiring
        else cast(list[dict[str, Any]], pv_wiring["strings"])
    )
    string_numbers = {s["id"]: i + 1 for i, s in enumerate(wiring_rows)}
    sections.append(
        ReportSection(
            id="pv-strings",
            title=text("pv_strings_title", locale),
            paragraphs=[text("pv_strings_scope", locale)],
            rows=(
                [
                    ReportRow(
                        label=unit["unit_name"]
                        + " · "
                        + text("pv_min_ambient", locale),
                        value=number(
                            unit["assessment"]["minimum_ambient_c"],
                            locale,
                            "°C",
                        )
                        + " · "
                        + str(unit["assessment"]["temperature_source"] or "—"),
                    )
                    for unit in wiring_units
                ]
                if plant_wiring
                else [
                    row(
                        locale,
                        "pv_min_ambient",
                        number(pv_wiring.get("minimum_ambient_c"), locale, "°C"),
                    ),
                    row(
                        locale,
                        "pv_temperature_source",
                        pv_wiring.get("temperature_source"),
                    ),
                ]
            ),
            table=ReportTable(
                # At the native A4 width, the German inverter heading
                # is 69.6 pt; equal columns leave only 54.2 pt of text.
                column_weights=[1, 1.4, 0.8, 0.8, 1, 1, 1, 1] if plant_wiring else None,
                columns=[
                    *(
                        [
                            text("plant_unit", locale),
                            text("pv_inverter_instance", locale),
                        ]
                        if plant_wiring
                        else []
                    ),
                    text("pv_string", locale),
                    "MPPT",
                    text("pv_input", locale),
                    text("pv_count", locale),
                    text("pv_stc_vmpp", locale),
                    text("pv_cold_voc", locale),
                ],
                rows=[
                    [
                        *(
                            [
                                s["unit_name"],
                                s["inverter_instance_id"]
                                or text("pv_instance_not_recorded", locale),
                            ]
                            if plant_wiring
                            else []
                        ),
                        str(string_numbers[s["id"]]),
                        str(s["mppt"]),
                        str(s["input"]),
                        str(s["module_count"]),
                        number(s["stc_vmpp_v"], locale, "V"),
                        number(s["cold_voc_v"], locale, "V"),
                    ]
                    for s in wiring_rows
                ],
            ),
        )
    )
    sections.extend(
        _standby_sections(
            pv_wiring, wiring_units if plant_wiring else None, string_numbers, locale
        )
    )

    if isinstance(pv_wiring.get("operating"), dict):
        sections.extend(
            operating_sections(
                cast(Object, pv_wiring["operating"]), string_numbers, locale
            )
        )
    if plant_wiring:
        for unit in wiring_units:
            unit_result = unit["assessment"]
            if isinstance(unit_result.get("operating"), dict):
                for section in operating_sections(
                    unit_result["operating"], string_numbers, locale
                ):
                    sections.append(
                        section.model_copy(
                            update={
                                "id": f"unit-{unit['unit_id']}-{section.id}",
                                "title": f"{unit['unit_name']} · {section.title}",
                            }
                        )
                    )
    return sections, string_numbers


def _standby_sections(
    pv_wiring: Object,
    wiring_units: list[dict[str, Any]] | None,
    string_numbers: dict[str, int],
    locale: str,
) -> list[ReportSection]:
    sections: list[ReportSection] = []

    def standby_voltage(value: float | None, interval: list[float]) -> str:
        if value is None:
            return number(None, locale, "V")
        shown = number(value, locale, "V")
        for bound in interval:
            distinct, _ = comparison_values(value, bound, locale, "V")
            if distinct != shown:
                if len(str(value).partition(".")[2]) > 8:
                    return ("< " if value < bound else "> ") + number(
                        bound, locale, "V"
                    )
                return distinct
        return shown

    standby_units = (
        [(u["unit_name"], u["assessment"]) for u in wiring_units]
        if wiring_units is not None
        else [(None, pv_wiring)]
    )
    for unit_index, (unit_name, unit_wiring) in enumerate(standby_units):
        standby_data = unit_wiring.get("standby")
        if not isinstance(standby_data, dict):
            continue
        source_fact = cast(dict[str, Any], standby_data["fact"])
        standby_cited = cast(dict[str, Any], source_fact["source"])
        interval = cast(list[float], standby_data["interval_v"])

        sections.append(
            ReportSection(
                id=f"pv-standby-{unit_index}",
                title=(f"{unit_name} · " if unit_name else "")
                + text("pv_standby_title", locale),
                paragraphs=[text("pv_standby_scope", locale)],
                rows=[
                    row(
                        locale,
                        "pv_standby_title",
                        " – ".join(number(v, locale) for v in interval) + " V",
                    ),
                    ReportRow(
                        label=text("source", locale),
                        value=f"{text('page', locale)} {standby_cited['page']}",
                        href=standby_cited["url"],
                    ),
                ],
                table=ReportTable(
                    columns=[
                        text("pv_string", locale),
                        text("pv_standby_case", locale),
                        text("pv_standby_value", locale),
                        text("pv_standby_observation", locale),
                    ],
                    rows=[
                        [
                            str(string_numbers[p["string_id"]]),
                            text("pv_standby_case_" + p["case"], locale),
                            standby_voltage(p["voltage_v"], interval),
                            text("pv_standby_" + p["observation"], locale),
                        ]
                        for p in standby_data["points"]
                    ],
                ),
            )
        )

    return sections
