"""Public tool results must contain only localised customer-facing facts."""

from typing import Any

from linker_genie.chat_cards import display_value
from linker_genie.chat_report import report_card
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
    answer = report_card(source, page, "en", "PV capacity and demand?")["summary"]
    assert "100 kWp" in answer and "250,000 kWh" in answer
    assert "private" not in answer and "schema_version" not in answer
    assert (
        "haben Sie 16 PV-Module angegeben"
        in report_card(source, page, "de", "Wie viele Module?")["summary"]
    )
    source["runs"][0]["declared_panel_count"] = None
    source["runs"][0]["declared_panel_stc_power_w"] = 445
    assert (
        "The panel count is unknown"
        in report_card(source, page, "en", "How many panels?")["summary"]
    )
    source["rows"][1] = {"label": "equipment_setup.pv_dc_kw", "value": "100 kW"}
    answer = report_card(source, page, "en", "PV capacity and demand?")["summary"]
    assert "100 kWp" in answer and "250,000 kWh" in answer
    source["rows"][1] = {
        "label": "equipment_setup.required_discharge_ac_kw",
        "value": "100 kW",
    }
    assert "100 kWp" not in report_card(source, page, "de", "PV-Leistung?")["summary"]
    source["project"]["revision"] = 4
    assert "250,000" not in report_card(source, page, "en", "How much?")["summary"]


def test_report_card_accepts_only_the_site_link_for_the_exact_selection() -> None:
    from test_planning import PROJECT, RUN, source

    raw, page = source()
    other = "e" * 32
    root = "https://de-linker.com/solution-configurator/"
    base = f"{root}?project={PROJECT}"
    question = "Annual consumption?"
    for url in (
        f"https://elsewhere.test/?project={PROJECT}&run={RUN}",
        f"{root}?project={other}&run={RUN}",
        f"{base}&run={other}",
        f"{base}&run={RUN}&run={other}",
        root,
    ):
        card = report_card({**raw, "workspace_url": url}, page, "en", question)
        assert not card["url"] and card["summary"]

    raw["runs"].append({**raw["runs"][0], "id": other})
    raw["workspace_url"] = f"{base}&compare={RUN}%2C{other}#sc-energy"
    page = page.model_copy(update={"planning_run_ids": [RUN, other]})
    assert report_card(raw, page, "en", question)["url"] == raw["workspace_url"]

    raw.update(runs=[], workspace_url=base + "#sc-project")
    page = page.model_copy(update={"planning_run_ids": []})
    assert report_card(raw, page, "en", question)["url"] == raw["workspace_url"]
