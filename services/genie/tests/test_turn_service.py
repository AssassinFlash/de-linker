"""Provider attribution in the private turn record follows actual generation."""

from contextlib import closing
from pathlib import Path

import pytest
from conftest import SHELL
from fastapi.testclient import TestClient
from test_planning import protection_display, source
from test_publication import authority, manifest

from linker_genie.app import app
from linker_genie.log import TurnLog
from linker_genie.routing.contract import Route
from linker_genie.understand import Prepared


def test_saved_protection_explanation_does_not_claim_a_model_call(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    raw, page = source()
    raw["runs"][0].update(
        kind="planning_report_v1", protection_comparisons=protection_display()
    )
    prepared = Prepared(
        route=Route(
            "planning_project", reasons=("verified saved protection explanation",)
        )
    )
    with (
        closing(authority(manifest())) as permission,
        closing(TurnLog(tmp_path / "turns.sqlite")) as log,
    ):
        monkeypatch.setattr(app.state, "publication", permission, raising=False)
        monkeypatch.setattr(app.state.runtime, "_log", log)
        monkeypatch.setattr(app.state, "prepare", lambda _: prepared, raising=False)
        monkeypatch.setattr(
            app.state,
            "generate",
            lambda *_: pytest.fail("unexpected model call"),
            raising=False,
        )
        response = TestClient(app, headers=SHELL).post(
            "/turn",
            json={
                "conversation_id": "site",
                "messages": [
                    {"role": "user", "content": "Which protection check failed?"}
                ],
                "page_context": page.model_dump(),
                "planning_context": raw,
            },
        )
        assert response.status_code == 200 and "6,000 A" in response.text
        assert log._db.execute("SELECT provider,model FROM turns").fetchall() == [
            ("service", "none")
        ]
