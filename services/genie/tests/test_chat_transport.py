"""Keep retries bound to a single authorized chat pair without a live service."""

import asyncio
import json
from typing import Any

import httpx
import pytest
from fastapi import HTTPException, Request

from linker_genie.chat_transport import callback, incoming, without_prices

PAIR = {
    "user": {"role": "user", "id": "q1", "parts": [{"type": "text", "text": "GoodWe"}]},
    "assistant": {
        "role": "assistant",
        "id": "a1",
        "parts": [{"type": "text", "text": "OK"}],
    },
    "turn_id": 31,
    "source_revision": "revision",
    "readings": [{"id": "att1", "text": "synthetic"}],
}


def test_lost_ack_retries_the_exact_commit_once() -> None:
    saved: dict[str, bytes] = {}
    calls: list[bytes] = []

    def send(request: httpx.Request) -> httpx.Response:
        assert request.url.path.endswith("/commit")
        assert request.headers["x-linker-chat-cap"] == "synthetic"
        calls.append(request.content)
        key = json.loads(request.content)["user"]["id"]
        if key not in saved:
            saved[key] = request.content
            raise httpx.ReadError("lost after commit")
        assert request.content == saved[key]
        return httpx.Response(200, json={"ok": True})

    with httpx.Client(
        base_url="https://wp.test", transport=httpx.MockTransport(send)
    ) as client:
        assert callback(client, "synthetic", "commit", PAIR) == {"ok": True}
    assert len(saved) == 1 and len(calls) == 2


@pytest.mark.parametrize(
    ("route", "status", "expected"),
    [
        ("context", 0, 1),
        ("commit", 0, 2),
        ("commit", 403, 1),
        ("commit", 409, 1),
        ("commit", 503, 1),
    ],
)
def test_refusal_and_retry_budget(route: str, status: int, expected: int) -> None:
    attempts = 0

    def fail(request: httpx.Request) -> httpx.Response:
        nonlocal attempts
        attempts += 1
        if not status:
            raise httpx.RemoteProtocolError("lost connection")
        return httpx.Response(status, json={"code": "private"})

    with httpx.Client(
        base_url="https://wp.test", transport=httpx.MockTransport(fail)
    ) as client:
        with pytest.raises(HTTPException) as exc:
            callback(client, "synthetic", route, PAIR if route == "commit" else {})
    assert exc.value.status_code == (status or 503)
    assert attempts == expected


@pytest.mark.parametrize("role", ["user", "assistant"])
def test_only_trusted_history_can_block_reuse_of_an_occupied_message_id(
    role: str,
) -> None:
    current = PAIR["user"]
    body = {"messages": [current, current], "server_context": {"messages": []}}

    async def receive() -> dict[str, Any]:
        return {"type": "http.request", "body": json.dumps(body).encode()}

    def request() -> Request:
        return Request(
            {"type": "http", "headers": [(b"content-type", b"application/json")]},
            receive,
        )

    assert asyncio.run(incoming(request(), probe=False))[1] == "GoodWe"
    body["server_context"] = {"messages": [{"id": "q1", "role": role}]}
    with pytest.raises(HTTPException) as exc:
        asyncio.run(incoming(request(), probe=False))
    assert exc.value.status_code == 409


def test_historical_authorization_is_not_part_of_the_next_prompt() -> None:
    history = [
        {
            "items": [
                {"model": "A", "price_visible": True, "prices": ["old"], "proof": "old"}
            ]
        }
    ]
    assert without_prices(history) == [
        {"items": [{"model": "A", "price_visible": False}]}
    ]
    assert history[0]["items"][0]["price_visible"] is True


def test_a_list_of_pairs_is_not_a_commit_acknowledgement() -> None:
    transport = httpx.MockTransport(lambda _: httpx.Response(200, json=[["ok", True]]))
    with httpx.Client(base_url="https://wp.test", transport=transport) as client:
        with pytest.raises(HTTPException) as exc:
            callback(client, "synthetic", "commit", PAIR)
    assert exc.value.status_code == 503
