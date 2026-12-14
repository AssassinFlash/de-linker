"""Read the saved bill of materials through the signed public chat stream."""

from typing import Any

import httpx
import pytest
from fastapi.testclient import TestClient
from test_chat import ORIGIN, URL, WP, ask, events, headers
from test_chat import wp as wp
from test_planning import source
from test_publication import authority

import linker_genie.app as service

type Json = dict[str, Any]


def saved_requirements(lang: str) -> Json:
    raw, page = source()
    de = lang == "de"
    raw.update(locale=lang, rows=[{"label": "annual_load.kwh", "value": "6000 kWh"}])
    raw["project"]["current_revision"] = page.planning_revision
    rows = []
    for number, energy in [(1, "12 kWh"), (2, "17 kWh")]:
        rows.append(
            {
                "label": "Vorläufige Stückliste"
                if de
                else "Provisional bill of materials",
                "value": {
                    "Produkt" if de else "Product": f"System {number} · "
                    + ("Batterie" if de else "Battery"),
                    "Menge" if de else "Quantity": "Menge zu bestätigen"
                    if de
                    else "Quantity to confirm",
                    "Lieferumfang"
                    if de
                    else "Supply scope": "Bestätigen Sie die Batteriekompatibilität und Stückzahl."
                    if de
                    else "Confirm battery compatibility and quantity.",
                    "Referenz" if de else "Reference": "",
                },
            }
        )
        rows.append(
            {
                "label": f"System {number}: "
                + (
                    "Erforderliche nutzbare Speicherkapazität"
                    if de
                    else "Required usable storage"
                ),
                "value": energy,
            }
        )
    raw["runs"][0].update(
        revision=page.planning_revision,
        matches_view_revision=True,
        is_current=True,
        kind="planning_report_v1",
        declared_panel_count=16,
        rows=rows,
        materials={
            "status": "verified",
            "sha256": "c" * 64,
            "model": "project_materials_v3",
            "line_count": 2,
            "unresolved_quantity_count": 2,
            "handling_counts": {"pending_battery_selection": 2},
            "scope": "provisional_not_complete_bos",
        },
    )
    return raw


@pytest.fixture
def project(wp: WP, monkeypatch: pytest.MonkeyPatch) -> WP:
    original = WP.__call__

    def respond(server: WP, request: httpx.Request) -> httpx.Response:
        if request.url.path.endswith("/size-hint/run"):
            return httpx.Response(
                200,
                json={
                    "configurator_url": ORIGIN + "/solution-configurator/",
                    "summary": "A sizing hint cannot answer a saved report question.",
                },
            )
        return original(server, request)

    monkeypatch.setattr(WP, "__call__", respond)
    return wp


def stream(project: WP, raw: Json, question: str, locale: str) -> list[Json]:
    project.context.update(
        page_context={
            "planning_project_id": raw["project"]["id"],
            "planning_revision": raw["project"]["revision"],
            "planning_run_ids": [r["id"] for r in raw["runs"]],
        },
        planning_context=raw,
    )
    client = TestClient(service.app)
    return events(
        client.post(URL, headers=headers(uid=7, locale=locale), json=ask(question))
    )


def answer(project: WP, raw: Json, question: str, locale: str) -> str:
    wire = stream(project, raw, question, locale)
    (output,) = [e["output"] for e in wire if e["type"] == "tool-output-available"]
    (card,) = [
        p
        for p in project.commits[-1]["assistant"]["parts"]
        if p["type"] == "tool-build_configurator_prefill"
    ]
    assert card["output"] == output
    return str(output["summary"])


def test_system_two_question_uses_only_its_own_unresolved_requirement(
    project: WP,
) -> None:
    text = answer(
        project,
        saved_requirements("de"),
        "Welche Batterie ist in der Stückliste für System 2 vorgesehen?",
        "de",
    )
    assert "System 2" in text and "17 kWh" in text
    assert "Bedarf" in text and "Stückzahl" in text
    assert not any(
        word in text for word in ("12 kWh", "System 1", "6000", "16 PV", "pending_")
    )


@pytest.mark.parametrize("lang", ["en", "de"])
def test_battery_quantities_do_not_fall_through_to_panel_count(
    project: WP, lang: str
) -> None:
    query = (
        "How many batteries are in my saved report?"
        if lang == "en"
        else "Wie viele Batterien stehen in der Stückliste?"
    )
    text = answer(project, saved_requirements(lang), query, lang)
    assert "System 1" in text and "System 2" in text
    assert "12 kWh" in text and "17 kWh" in text
    assert ("quantity" if lang == "en" else "Stückzahl") in text
    assert "16" not in text and "6000" not in text


@pytest.mark.parametrize(
    ("lang", "question"),
    [
        ("en", "Battery requirements for all systems?"),
        ("de", "Batterien für alle Systeme?"),
    ],
)
def test_plural_system_noun_does_not_imply_an_unknown_selector(
    project: WP, lang: str, question: str
) -> None:
    text = answer(project, saved_requirements(lang), question, lang)
    assert "12 kWh" in text and "17 kWh" in text


def test_explicit_second_topic_survives_battery_question(project: WP) -> None:
    text = answer(
        project,
        saved_requirements("en"),
        "How many panels and batteries are in my saved report?",
        "en",
    )
    assert "16" in text and "panels" in text
    assert "Battery" in text and "quantity" in text and "6000" not in text


def test_battery_modules_are_not_solar_panels(project: WP) -> None:
    text = answer(
        project,
        saved_requirements("en"),
        "How many battery modules for System 2?",
        "en",
    )
    assert "17 kWh" in text and "16" not in text


def test_stale_multi_topic_report_cannot_restore_unverified_panel_count(
    project: WP,
) -> None:
    raw = saved_requirements("en")
    raw["runs"][0]["revision"] = 1
    text = answer(project, raw, "How many panels and batteries are in my report?", "en")
    assert "16" not in text and "kWh" not in text and "verify" in text


def test_system_quantity_question_cannot_fall_back_to_panel_count(project: WP) -> None:
    text = answer(
        project,
        saved_requirements("de"),
        "Welche Stückzahl ist für System 2 vorgesehen?",
        "de",
    )
    assert "Stückzahl" in text and "17 kWh" in text
    assert "16 PV" not in text and "12 kWh" not in text


def test_unknown_system_never_inherits_another_demand(project: WP) -> None:
    text = answer(
        project, saved_requirements("de"), "Welche Batterie für System 3?", "de"
    )
    assert "kWh" not in text and "16" not in text


def test_unnumbered_pending_battery_has_no_borrowed_capacity(project: WP) -> None:
    raw = saved_requirements("en")
    run = raw["runs"][0]
    run["rows"] = run["rows"][:2]
    run["rows"][0]["value"]["Product"] = "Battery"
    run["materials"].update(
        line_count=1,
        unresolved_quantity_count=1,
        handling_counts={"pending_battery_selection": 1},
    )
    text = answer(project, raw, "How many batteries are in my saved report?", "en")
    assert "quantity" in text and "confirmation" in text
    assert "kWh" not in text and "System 1" not in text


def test_an_unknown_system_alias_cannot_request_every_unit(project: WP) -> None:
    text = answer(
        project, saved_requirements("en"), "Which battery for System A?", "en"
    )
    assert "kWh" not in text and "16" not in text


def test_storage_and_annual_consumption_keep_distinct_subjects(project: WP) -> None:
    text = answer(
        project,
        saved_requirements("de"),
        "What are the battery requirements for System 2 and the annual consumption?",
        "en",
    )
    assert "17 kWh" in text and "annual consumption of 6000 kWh" in text
    assert "12 kWh" not in text and "16" not in text


def test_partial_equipment_uses_the_original_handling_and_no_customer_labels(
    project: WP,
) -> None:
    raw = saved_requirements("en")
    run = raw["runs"][0]
    run["materials"].update(
        handling_counts={
            "customer_equipment_pending": 1,
            "customer_equipment_retained": 1,
        },
        unresolved_quantity_count=1,
    )
    run["rows"] = [
        {
            "label": "Provisional bill of materials",
            "value": {
                "Product": "Private site",
                "Reference": "private-ref",
                "Quantity": qty,
                "Supply scope": scope,
            },
        }
        for qty, scope in [
            ("6 pcs", "Existing equipment retained on site"),
            ("Per site layout", "Confirm the required quantity in your inquiry"),
        ]
    ]
    text = answer(project, raw, "What is in my bill of materials?", "en")
    assert "retained" in text and "confirm the quantity for one item" in text
    assert not any(x in text for x in ("Private", "private-ref", "6 pcs", "6000", "16"))


def test_split_site_table_does_not_renumber_system_two(project: WP) -> None:
    raw = saved_requirements("en")
    run = raw["runs"][0]
    run["rows"] = run["rows"][2:]
    run["rows"][0]["label"] = "Site and installation materials"
    run["materials"].update(
        handling_counts={"pending_battery_selection": 1, "pv_declared": 1},
        unresolved_quantity_count=1,
    )
    text = answer(project, raw, "Which battery for System 2?", "en")
    assert "17 kWh" in text and "System 2" in text
    assert "System 1" not in text and "16" not in text


@pytest.mark.parametrize(
    "failure",
    [
        "stale",
        "missing",
        "truncated",
        "not_selected",
        "unknown",
        "duplicate",
        "private",
        "conflict",
        "stale_status",
    ],
)
def test_unverified_rows_cannot_supply_a_system_or_expose_private_names(
    project: WP, failure: str
) -> None:
    raw = saved_requirements("en")
    run = raw["runs"][0]
    if failure == "stale":
        run["revision"] = 1
    if failure == "missing":
        del run["materials"]
    if failure == "truncated":
        run["truncated"] = True
    if failure == "not_selected":
        raw["runs"] = []
    if failure == "unknown":
        run["materials"]["handling_counts"] = {"approved": 2}
    if failure == "duplicate":
        run["rows"][2]["value"]["Product"] = "System 1 · Battery"
    if failure == "private":
        run["rows"][2]["value"]["Product"] = "Private client site · Battery"
    if failure == "conflict":
        run["rows"].append({**run["rows"][3], "value": "private 42 kWh"})
    if failure == "stale_status":
        run["is_current"] = False
    text = answer(project, raw, "Which battery for System 2?", "en")
    assert not any(x in text for x in ["kWh", "Private", "client", "16", "6000"])


def test_publication_revocation_stops_the_report_before_the_stream_or_commit(
    project: WP,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    revoked = authority(project.manifest, valid=False)
    monkeypatch.setattr(service.app.state, "publication", revoked)
    try:
        wire = stream(
            project, saved_requirements("en"), "How many batteries for System 2?", "en"
        )
        assert wire[-1]["type"] == "error"
        assert not any(e["type"] == "tool-output-available" for e in wire)
        assert "17 kWh" not in str(wire)
        assert not project.commits
    finally:
        revoked.close()


@pytest.mark.parametrize(
    "subject", ["Batteriespeicher", "Speicherkapazität", "Stromspeicher"]
)
def test_real_storage_nouns_in_a_saved_report_remain_scoped(
    project: WP, subject: str
) -> None:
    text = answer(
        project,
        saved_requirements("de"),
        f"Was ist für den {subject} von System 2 im gespeicherten Bericht vorgesehen?",
        "de",
    )
    assert "17 kWh" in text and "12 kWh" not in text and "6000" not in text


@pytest.mark.parametrize(
    "query,expected",
    [
        ("Wie viele Module sind in meinem gespeicherten Bericht?", "16"),
        ("Wie hoch ist der Jahresverbrauch im gespeicherten Projekt?", "6000 kWh"),
        ("Wie viele Module habe ich gespeichert?", "16"),
        ("Wie viele Module soll ich in meinem Bericht speichern?", "16"),
    ],
)
def test_german_save_verb_never_selects_batteries(
    project: WP, query: str, expected: str
) -> None:
    text = answer(project, saved_requirements("de"), query, "de")
    assert expected in text
    assert "17 kWh" not in text and "12 kWh" not in text and "Batterie" not in text
    if expected != "16":
        assert "16" not in text


@pytest.mark.parametrize(
    "query,lang",
    [
        ("How many inverters are in System 2?", "en"),
        ("How many PV panels for System 2?", "en"),
        ("Wie viele Wechselrichter hat System 2?", "de"),
        ("Wie viele PV-Module sind für System 2 vorgesehen?", "de"),
    ],
)
def test_system_question_cannot_borrow_a_total_or_an_unrelated_battery(
    project: WP, query: str, lang: str
) -> None:
    text = answer(project, saved_requirements(lang), query, lang)
    assert "verify" in text or "bestätigen" in text
    assert not any(amount in text for amount in ("16", "17 kWh", "12 kWh", "6000"))


@pytest.mark.parametrize(
    ("source", "display", "wanted"),
    [
        ("de", "1.500", "1,500"),
        ("de", "1.500,5", "1,500.5"),
        ("en", "1,500", "1.500"),
        ("en", "1,500.5", "1.500,5"),
        ("de", "0,005", "0.005"),
        ("en", "12.25", "12,25"),
        ("de", "1.000.500,15", "1,000,500.15"),
    ],
)
def test_storage_uses_the_saved_locale_before_formatting_in_the_requested_language(
    project: WP, source: str, display: str, wanted: str
) -> None:
    raw = saved_requirements(source)
    raw["runs"][0]["rows"][3]["value"] = display + " kWh"
    target = "en" if source == "de" else "de"
    text = answer(
        project,
        raw,
        "System 2 battery?" if target == "en" else "Batterie für System 2?",
        target,
    )
    assert f" {wanted} kWh" in text and f" {display} kWh" not in text


@pytest.mark.parametrize(
    "display", ["1,500.5", "0.005", "20.21", "1.500,0,7", "12,1.5", "1 500"]
)
def test_storage_never_guesses_malformed_german_decimal_groups(
    project: WP, display: str
) -> None:
    raw = saved_requirements("de")
    raw["runs"][0]["rows"][3]["value"] = display + " kWh"
    text = answer(project, raw, "Battery for System 2?", "en")
    assert "kWh" not in text and "pending" in text


@pytest.mark.parametrize(
    "source,display,wanted",
    [("de", "1.500,5", "1,500.5"), ("en", "1,500.5", "1.500,5")],
)
def test_saved_annual_load_and_pv_follow_the_question_locale(
    project: WP, source: str, display: str, wanted: str
) -> None:
    raw = saved_requirements(source)
    raw["rows"] = [
        {"label": "annual_load.kwh", "value": display + " kWh"},
        {"label": "equipment_setup.pv_dc_kw", "value": display + " kW"},
    ]
    query = (
        "Annual load and PV capacity?"
        if source == "de"
        else "Jahresverbrauch und PV-Leistung?"
    )
    text = answer(project, raw, query, "en" if source == "de" else "de")
    assert wanted + " kWh" in text and wanted + " kWp" in text
    assert display not in text


@pytest.mark.parametrize(
    ("lang", "query", "battery"),
    [
        ("en", "How many panels and batteries are in System 2?", True),
        ("de", "Wie viele PV-Module und Batterien hat System 2?", True),
        ("en", "What is the panel wattage for System 2?", False),
        ("en", "How many modules in System 2?", False),
        ("en", "How many meters in System 2?", False),
        ("de", "Wie hoch ist die PV-Leistung für System 2?", False),
    ],
)
def test_subsystem_questions_never_use_a_project_wide_equipment_figure(
    project: WP, lang: str, query: str, battery: bool
) -> None:
    raw = saved_requirements(lang)
    raw["runs"][0]["declared_panel_stc_power_w"] = 445
    raw["rows"].append({"label": "equipment_setup.pv_dc_kw", "value": "100 kW"})
    text = answer(project, raw, query, lang)
    assert not any(
        amount in text for amount in ("16", "445", "100 kWp", "6000", "12 kWh")
    )
    assert ("17 kWh" in text) == battery
    assert "verify" in text or "bestätigen" in text


@pytest.mark.parametrize(
    ("lang", "question"),
    [
        (
            "en",
            "What are the battery requirement, PV capacity and annual load for System 2?",
        ),
        (
            "de",
            "Welche Batterie, PV-Leistung und welchen Jahresverbrauch hat System 2?",
        ),
        ("en", "For System 2, number of batteries, PV capacity and annual load?"),
        ("en", "I have System 2 and no PV. What battery and annual load are required?"),
        ("en", "Battery, PV capacity and annual load for System2?"),
        ("en", "Battery, PV capacity and annual load for System No. 2?"),
        (
            "de",
            "Welche Batterie, PV-Leistung und welchen Jahresverbrauch hat System Nr. 2?",
        ),
        ("en", "Battery, PV capacity and annual load for System number 2?"),
        (
            "de",
            "Welche Batterie, PV-Leistung und welchen Jahresverbrauch hat System Nummer 2?",
        ),
        ("de", "Batterie, PV-Leistung und Jahresverbrauch für System-Nr. 2?"),
    ],
)
def test_combining_project_load_with_a_subsystem_never_unlocks_pv_totals(
    project: WP, lang: str, question: str
) -> None:
    raw = saved_requirements(lang)
    raw["rows"].append({"label": "equipment_setup.pv_dc_kw", "value": "100 kW"})
    text = answer(project, raw, question, lang)
    assert "17 kWh" in text and "6000 kWh" in text
    assert "100 kWp" not in text and "16" not in text and "12 kWh" not in text
    assert ("Projekt" if lang == "de" else "project") in text


@pytest.mark.parametrize(
    "label",
    [
        "System No. A",
        "System number two",
        "System Nummer zwei",
        "System 1 and number two",
        "System 1 und Nummer zwei",
        "System 1 and No. two",
        "SystemA",
        "SystemB",
        "System 1 and SystemB",
        "Systems 1 and No. X",
        "System Nr. 1 und Nr. X",
        "System 1, #2.5",
        "System A2",
        "System Nr. 0",
        "System #2.5",
        "System Nr. 2b",
        "System 1 and System Nr. X",
    ],
)
def test_unclear_system_reference_cannot_expand_to_all_saved_systems(
    project: WP, label: str
) -> None:
    raw = saved_requirements("en")
    raw["rows"].append({"label": "equipment_setup.pv_dc_kw", "value": "100 kW"})
    text = answer(
        project, raw, f"Battery, PV capacity and annual load for {label}?", "en"
    )
    assert "kWh" not in text and "100 kWp" not in text


@pytest.mark.parametrize(
    ("lang", "query"),
    [
        ("en", "Battery requirements and PV capacity for Systems No. 1 and No. 2?"),
        ("en", "Battery requirements and PV capacity for System #1, #2?"),
        ("de", "Batterien und PV-Leistung für Systeme Nr. 1 und Nr. 2?"),
    ],
)
def test_each_explicit_system_number_is_respected(
    project: WP, lang: str, query: str
) -> None:
    raw = saved_requirements(lang)
    raw["rows"].append({"label": "equipment_setup.pv_dc_kw", "value": "100 kW"})
    text = answer(project, raw, query, lang)
    assert "12 kWh" in text and "17 kWh" in text and "100 kWp" not in text
