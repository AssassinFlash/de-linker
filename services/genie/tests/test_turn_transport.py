"""Injected generators still read Woo for missing prices on their cards."""

import json
from contextlib import closing
from pathlib import Path

import httpx
import pytest
from conftest import SHELL
from fastapi.testclient import TestClient
from price_site import card_answer

from linker_genie.app import app
from linker_genie.facts import TurnFacts
from linker_genie.log import TurnLog
from linker_genie.quality.turns import TurnSource
from linker_genie.schema import TurnOutput, TurnRequest


def _generate(request: TurnRequest, retry: str | None) -> tuple[TurnOutput, TurnFacts]:
    facts = TurnFacts(product_ids={4107}, qualified_ids={4107})
    return card_answer(4107, language=request.locale), facts


@pytest.mark.parametrize(
    ("locale", "message", "approved", "line"),
    [
        ("en", "What does it cost?", False, "Net price after partner sign-in"),
        ("de", "Was kostet das?", False, "Nettopreis nach Partner-Anmeldung"),
        ("en", "What does it cost?", True, "€1,680.00"),
    ],
)
def test_injected_turn_uses_the_same_price_in_card_and_review(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
    locale: str,
    message: str,
    approved: bool,
    line: str,
) -> None:
    # A failed Store API read can still produce a grounded answer. Reject
    # the real network boundary even when that fallback would pass below.
    def reject_transport(
        _transport: httpx.HTTPTransport, _request: httpx.Request
    ) -> httpx.Response:
        pytest.fail("An injected turn attempted to read a live site")

    monkeypatch.setattr(httpx.HTTPTransport, "handle_request", reject_transport)
    path = tmp_path / "turns.sqlite"
    with closing(TurnLog(path)) as log:
        monkeypatch.setattr(app.state.runtime, "_log", log)
        monkeypatch.setattr(app.state, "generate", _generate, raising=False)
        response = TestClient(app, headers=SHELL).post(
            "/assistant/turn",
            json={
                "conversation_id": "price-check",
                "messages": [{"role": "user", "content": message}],
                "locale": locale,
                "user": {
                    "logged_in": approved,
                    "partner": approved,
                    "context": "token-approved" if approved else None,
                },
            },
        )
    assert response.status_code == 200
    blocks = (
        json.loads(event.split("data: ", 1)[1])
        for event in response.text.split("\n\n")
        if event.startswith("event: block")
    )
    [card] = [block for block in blocks if block["type"] == "cards"]
    [price] = card["prices"]
    assert (price["product_id"], price["text"]) == (4107, line)
    [turn] = TurnSource(path).after(0, 1)
    [lookup] = [
        call for call in turn.tool_calls if call["name"] == "linker/get-product"
    ]
    assert turn.approved is approved
    assert lookup["result"]["product_id"] == 4107
    assert lookup["result"]["commerce"]["price_line"] == line
