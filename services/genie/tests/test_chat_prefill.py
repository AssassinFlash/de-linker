"""A localized prefill summary must never change the Woo configurator URL."""

from __future__ import annotations

from types import SimpleNamespace

import httpx
import pytest
from fastapi.testclient import TestClient
from test_chat import URL, WP, Json, ask, events, headers
from test_chat import wp as wp
from test_prefill import _configurator_url, _wire
from test_solution import _raw

import linker_genie.app as service
from linker_genie.jev import Reading


@pytest.fixture
def sizing(wp: WP, monkeypatch: pytest.MonkeyPatch) -> list[Json]:
    hints: list[Json] = []
    original = WP.__call__

    def handle(server: WP, request: httpx.Request) -> httpx.Response:
        if request.url.path.endswith("/size-hint/run"):
            arguments = _wire(request)
            hints.append(arguments)
            return httpx.Response(
                200,
                json={
                    "configurator_url": _configurator_url(arguments),
                    "summary": "Open the Solution Configurator.",
                },
            )
        if request.url.path.endswith("/read-solution/run"):
            if request.headers.get("X-Linker-User-Context") == "private-user":
                return httpx.Response(200, json=_raw())
            return httpx.Response(401, json={"error": "login_required"})
        return original(server, request)

    monkeypatch.setattr(WP, "__call__", handle)
    reader = SimpleNamespace(read=lambda *_: Reading("sizing", 1.0, 0, 0, 0, 0, 0))
    monkeypatch.setattr(service.app.state, "chat_jev", reader)
    return hints


def submit(wp: WP, locale: str, message: str) -> Json:
    response = TestClient(service.app).post(
        URL,
        json=ask(message, str(len(wp.commits))),
        headers=headers(locale=locale, uid=7 if wp.context["user_context"] else 0),
    )
    wire = events(response)
    assert wire[-1]["type"] == "finish"
    assert not any(e["type"] == "text-delta" for e in wire)
    [card] = [e["output"] for e in wire if e["type"] == "tool-output-available"]
    [saved] = [
        p["output"]
        for p in wp.commits[-1]["assistant"]["parts"]
        if p["type"] == "tool-build_configurator_prefill"
    ]
    assert isinstance(saved, dict) and card == saved
    assert "lang=" not in card["url"]
    return saved


@pytest.mark.parametrize(
    ("locale", "lang", "message"),
    [
        (
            "en",
            "de",
            "Ich möchte eine PV-Anlage mit Speicher für einen Gewerbebetrieb planen.",
        ),
        (
            "de",
            "de",
            "Ich möchte eine PV-Anlage mit Speicher für einen Gewerbebetrieb planen.",
        ),
        ("de", "en", "I want to plan a solar system for my business."),
    ],
)
def test_empty_prefill_leaves_the_localized_button_as_the_only_action(
    wp: WP, sizing: list[Json], locale: str, lang: str, message: str
) -> None:
    card = submit(wp, locale, message)
    assert sizing == [{"lang": lang}]
    landing = "/de/loesungskonfigurator/" if lang == "de" else "/solution-configurator/"
    assert card == {"url": "https://de-linker.com" + landing, "summary": ""}


@pytest.mark.parametrize(
    ("locale", "lang", "message", "expected"),
    [
        (
            "en",
            "de",
            "Ich habe 12,5 kWp PV und 4500 kWh im Jahr, dreiphasig, Notstrom benötigt.",
            "PV-Leistung 12,5 kWp · Jahresverbrauch 4500 kWh · Dreiphasig · Ersatzstrom erforderlich",
        ),
        (
            "de",
            "en",
            "My site has 12.5 kWp PV and 4500 kWh per year, three-phase, backup needed.",
            "PV capacity 12.5 kWp · Annual consumption 4500 kWh · Three-phase · Backup required",
        ),
    ],
)
def test_summary_uses_answer_language_and_the_original_woo_inputs(
    wp: WP, sizing: list[Json], locale: str, lang: str, message: str, expected: str
) -> None:
    card = submit(wp, locale, message)
    assert sizing[0]["lang"] == lang
    assert card["url"] == _configurator_url(
        {
            "lang": lang,
            "pv_kwp": 12.5,
            "annual_load_kwh": 4500,
            "phase": 3,
            "backup": "needed",
        }
    )
    assert card["summary"] == expected


def test_stated_battery_capacity_never_becomes_annual_consumption(
    wp: WP, sizing: list[Json]
) -> None:
    card = submit(wp, "de", "Ich habe 12 kWp PV und möchte einen 15-kWh-Speicher.")
    assert card["url"] == _configurator_url({"lang": "de", "pv_kwp": 12})
    assert card["summary"] == "PV-Leistung 12 kWp"


def test_postcode_phase_and_explicit_backup_choice_survive_the_projection(
    wp: WP, sizing: list[Json]
) -> None:
    card = submit(
        wp,
        "de",
        "Ich habe 10 kWp PV und 4000 kWh im Jahr, dreiphasig, PLZ 80538, Notstrom benötigt.",
    )
    assert card["url"] == _configurator_url(
        {
            "lang": "de",
            "pv_kwp": 10,
            "annual_load_kwh": 4000,
            "phase": 3,
            "backup": "needed",
            "plz": "80538",
        }
    )
    assert "PLZ 80538" in card["summary"]


def test_saved_solution_authorization_message_takes_precedence(
    wp: WP, sizing: list[Json]
) -> None:
    wp.context["page_context"] = {"solution_id": 42}
    card = submit(wp, "de", "Ich habe 12 kWp PV.")
    assert (
        card["summary"] == "Melden Sie sich an, um Ihre gespeicherte Lösung anzusehen."
    )


@pytest.mark.parametrize(
    ("message", "expected"),
    [
        ("Kein Ersatzstrom", "none"),
        ("Ersatzstrom, bei Bedarf mit Zubehör", "needed_accessory_ok"),
    ],
)
def test_an_explicit_preference_is_never_promoted_to_built_in_backup(
    wp: WP, sizing: list[Json], message: str, expected: str
) -> None:
    card = submit(wp, "de", message)
    assert card["summary"] == message
    assert card["url"] == _configurator_url({"lang": "de", "backup": expected})


def test_neutral_numeric_input_uses_the_page_locale(wp: WP, sizing: list[Json]) -> None:
    card = submit(wp, "de", "12.5 kWp")
    assert card["summary"] == "PV-Leistung 12,5 kWp"
    assert sizing[0]["lang"] == "de"
    assert card["url"] == _configurator_url({"lang": "de", "pv_kwp": 12.5})


def test_authorized_saved_report_keeps_its_own_figures(
    wp: WP, sizing: list[Json]
) -> None:
    wp.context.update(user_context="private-user", page_context={"solution_id": 45})
    card = submit(wp, "en", "I have 12 kWp of PV.")
    assert "11,190" in card["summary"] and "5.8" in card["summary"]
    assert "PV capacity 12 kWp" not in card["summary"]


@pytest.mark.parametrize(
    ("locale", "message", "path"),
    [
        ("en", "How many panels are in my saved report?", "/solution-configurator/"),
        ("de", "Wie viele Module sind in meinem Bericht?", "/de/loesungskonfigurator/"),
    ],
)
def test_saved_report_returns_to_the_selected_run_even_with_prior_sizing(
    wp: WP, sizing: list[Json], locale: str, message: str, path: str
) -> None:
    from test_chat_materials import saved_requirements

    # The restored conversation contains a valid but unrelated sizing link.
    submit(wp, locale, "12 kWp")
    sizing.clear()
    raw = saved_requirements(locale)
    project, run = raw["project"]["id"], raw["runs"][0]["id"]
    url = f"https://de-linker.com{path}?project={project}&run={run}#sc-review"
    wp.context.update(
        page_context={
            "planning_project_id": project,
            "planning_revision": raw["project"]["revision"],
            "planning_run_ids": [run],
        },
        planning_context={**raw, "workspace_url": url},
    )
    card = submit(wp, locale, message)
    assert card["url"] == url and "16" in card["summary"]
    assert not sizing

    # Reload that saved answer but deny its old revision on the next turn.
    wp.context["page_context"]["planning_revision"] += 1
    unavailable = submit(wp, locale, message)
    assert not unavailable["url"] and "16" not in unavailable["summary"]
    assert unavailable["summary"] and not sizing
