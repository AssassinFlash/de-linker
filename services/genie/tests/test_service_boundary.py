"""Actual Genie endpoint inventory; no schema UI or unguarded write outlet."""

import asyncio
from pathlib import Path
from typing import Any

import pytest
from fastapi.testclient import TestClient

from linker_genie.app import app
from linker_genie.gate import Gate, Message

POSTS = {
    "/api/genie/chat",
    "/budget/take",
    "/turn",
    "/turn/start",
    "/assistant/turn/start",
    "/assistant/turn",
    "/assistant/turn/{turn_id}/vote",
    "/turn/{turn_id}/vote",
    "/summary",
    "/assistant/conversation/{conversation_id}/forget",
    "/pages/invalidate",
    "/knowledge/loaded",
    "/inquiries/assess",
}


def test_service_exposes_only_business_routes_without_schema_ui() -> None:
    assert {
        getattr(r, "path", "")
        for r in app.routes
        if "POST" in getattr(r, "methods", set())
    } == POSTS
    with TestClient(app) as client:
        for path in ["/docs", "/redoc", "/openapi.json", "/docs/oauth2-redirect"]:
            assert client.get(path).status_code == 404
        health = client.get("/health").json()
        assert health["status"] == "ok"
        assert len(health["serving_revision"]) == 64
        for path in POSTS:
            route = path.replace("{turn_id}", "synthetic").replace(
                "{conversation_id}", "synthetic"
            )
            assert client.post(route, content="{invalid JSON").status_code == 401


def test_unauthorized_headers_are_refused_without_reading_body() -> None:
    messages: list[Message] = []

    async def never(*_: Any) -> Any:
        raise AssertionError("neither upstream nor body may be read")

    async def send(message: Message) -> None:
        messages.append(message)

    asyncio.run(
        Gate(never, limit=30 * 1024 * 1024)(
            {"type": "http", "method": "POST", "path": "/turn", "headers": []},
            never,
            send,
        )
    )
    assert messages[0]["status"] == 401


def test_disconnect_before_final_body_chunk_does_not_authorize_a_send(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    # Even a syntactically complete JSON prefix is not a completed POST.
    path = tmp_path / "debits.sqlite"
    monkeypatch.setenv("LINKER_PROVIDER_BUDGET_MODE", "enforce")
    monkeypatch.setenv("LINKER_PROVIDER_BUDGET_PATH", str(path))
    scope: dict[str, Any] = {
        "type": "http",
        "method": "POST",
        "path": "/budget/take",
        "query_string": b"",
        "headers": [
            (b"x-linker-service-token", b"shell-test-token"),
            (b"content-type", b"application/json"),
        ],
    }
    body = b'{"provider":"deepseek","attempt":"983b5222-ab94-4016-801e-6589d2670fc7"}'
    pending: list[Message] = [
        {"type": "http.request", "body": body, "more_body": True},
        {"type": "http.disconnect"},
    ]
    sent: list[Message] = []

    async def receive() -> Message:
        return pending.pop(0)

    async def send(message: Message) -> None:
        sent.append(message)

    asyncio.run(app(scope, receive, send))
    assert not path.exists()
    assert sent == []
