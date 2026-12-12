"""Public tool results must contain only localised customer-facing facts."""

from typing import Any

from linker_genie.chat_tools import display_value, report_summary
from linker_genie.schema import PageContext


def test_facts_keep_zero_ranges_and_unknowns_distinct() -> None:
    assert display_value(0, "en") == "0"
    assert display_value(False, "de") == "Nein"
    assert display_value(90.2, "de") == "90,2"
    assert display_value({"min": 57.3, "max": 100.3}, "de") == "57,3–100,3"
    assert display_value("50 kW", "en") == "50 kW"
    value: Any
    for value in (None, "unknown", {"min": 1}, {"secret": "private"}, []):
        assert display_value(value, "de") == "—"


def test_saved_report_exposes_only_verified_display_fields() -> None:
    page = PageContext(
        planning_project_id="a" * 32, planning_revision=3, planning_run_ids=["b" * 32]
    )
    source: dict[str, Any] = {
        "schema_version": 1,
        "status": "available",
        "project": {"id": "a" * 32, "revision": 3, "current_revision": 3},
        "rows": [
            {"label": "annual_load.kwh", "value": "250,000 kWh"},
            {"label": "equipment_setup.arrays[0].peak_power_kwp", "value": "100 kWp"},
            {"label": "site.timezone", "value": "private"},
        ],
        "runs": [
            {
                "id": "b" * 32,
                "revision": 3,
                "state": "succeeded",
                "kind": "planning_report_v1",
                "declared_panel_count": 16,
            }
        ],
    }
    answer = report_summary(source, page, "en", "PV capacity and demand?")
    assert "100 kWp" in answer and "250,000 kWh" in answer
    assert "private" not in answer and "schema_version" not in answer
    assert "haben Sie 16 PV-Module angegeben" in report_summary(
        source, page, "de", "Wie viele Module?"
    )
    source["runs"][0]["declared_panel_count"] = None
    source["runs"][0]["declared_panel_stc_power_w"] = 445
    assert "The panel count is unknown" in report_summary(
        source, page, "en", "How many panels?"
    )
    source["rows"][1] = {"label": "equipment_setup.pv_dc_kw", "value": "100 kW"}
    answer = report_summary(source, page, "en", "PV capacity and demand?")
    assert "100 kWp" in answer and "250,000 kWh" in answer
    source["rows"][1] = {
        "label": "equipment_setup.required_discharge_ac_kw",
        "value": "100 kW",
    }
    assert "100 kWp" not in report_summary(source, page, "de", "PV-Leistung?")
    source["project"]["revision"] = 4
    assert "250,000" not in report_summary(source, page, "en", "How much?")
