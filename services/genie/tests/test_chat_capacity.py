"""The signed stream shares work limits with both existing Genie turn routes."""

import asyncio
import json
from pathlib import Path
from threading import Event

import httpx
import pytest
from fastapi.testclient import TestClient
from test_chat import URL, WP, ask, events, headers
from test_chat import wp as wp

from linker_genie.app import app
from linker_genie.gate import Message, Scope
from linker_genie.work import Slots

SUBJECT = "a" * 64


@pytest.fixture
def slots(tmp_path: Path, monkeypatch: pytest.MonkeyPatch) -> Slots:
    path = tmp_path / "worker.sqlite"
    monkeypatch.setenv("LINKER_GENIE_WORK_MODE", "enforce")
    monkeypatch.setenv("LINKER_GENIE_WORK_PATH", str(path))
    return Slots(path)


def test_chat_uses_signed_subject_before_private_context_and_releases_after_stream(
    wp: WP, slots: Slots
) -> None:
    client = TestClient(app)
    first = slots.acquire(SUBJECT)
    assert first
    spoofed = {**headers(), "X-Linker-Resource-Subject": "b" * 64}
    denied = client.post(URL, json=ask("saj"), headers=spoofed)
    assert denied.status_code == 429 and denied.json() == {
        "code": "genie_resource_busy"
    }
    assert not wp.calls
    assert client.post(URL, json=ask("saj"), headers=headers(exp=0)).status_code == 401
    second = slots.acquire("b" * 64)
    assert second
    other = client.post(URL, json=ask("saj"), headers=headers(subject="c" * 64))
    assert other.status_code == 429 and not wp.calls
    slots.release(first)
    assert (
        events(client.post(URL, json=ask("saj"), headers=headers()))[-1]["type"]
        == "finish"
    )
    assert len(wp.commits) == 1 and slots.acquire(SUBJECT)


@pytest.mark.parametrize("abort", ["disconnect", "cancel", "cancel_twice"])
def test_disconnect_while_a_sync_read_runs_stops_followups_but_preserves_capacity(
    wp: WP, slots: Slots, monkeypatch: pytest.MonkeyPatch, abort: str
) -> None:
    entered, release = Event(), Event()
    real_call = WP.__call__

    def blocked(server: WP, request: httpx.Request) -> httpx.Response:
        if request.url.path.endswith(
            "/search-products/run" if abort == "disconnect" else "/context"
        ):
            entered.set()
            assert release.wait(5)
        return real_call(server, request)

    monkeypatch.setattr(WP, "__call__", blocked)
    signed = {**headers(), "Content-Type": "application/json"}
    scope: Scope = {
        "type": "http",
        "asgi": {"spec_version": "2.3"},
        "method": "POST",
        "path": URL,
        "query_string": b"",
        "headers": [(k.lower().encode(), v.encode()) for k, v in signed.items()],
    }

    async def scenario() -> None:
        sent = False
        disconnected = asyncio.Event()

        async def receive() -> Message:
            nonlocal sent
            if not sent:
                sent = True
                return {"type": "http.request", "body": json.dumps(ask("saj")).encode()}
            assert await asyncio.to_thread(entered.wait, 2)
            disconnected.set()
            return {"type": "http.disconnect"}

        async def send(event: Message) -> None:
            assert not disconnected.is_set()

        task = asyncio.create_task(app(scope, receive, send))
        try:
            if abort != "disconnect":
                assert await asyncio.to_thread(entered.wait, 2)
                task.cancel()
                if abort == "cancel_twice":
                    await asyncio.sleep(0.02)
                    assert task.cancel()
            else:
                await asyncio.wait_for(disconnected.wait(), timeout=3)
            await asyncio.wait({task}, timeout=0.1)
            assert slots.acquire(SUBJECT) is None
        finally:
            release.set()
            if abort != "disconnect":
                with pytest.raises(asyncio.CancelledError):
                    await asyncio.wait_for(task, timeout=3)
            else:
                await asyncio.wait_for(task, timeout=3)
        assert slots.acquire(SUBJECT) is not None
        assert not wp.commits

    asyncio.run(scenario())


def test_disconnect_closes_the_owned_model_transport_before_capacity_returns(
    wp: WP, slots: Slots, monkeypatch: pytest.MonkeyPatch
) -> None:
    from collections.abc import AsyncIterator
    from typing import Any

    from pydantic_ai.models.function import FunctionModel

    streaming, closed = asyncio.Event(), asyncio.Event()

    class Connection:
        async def close(self) -> None:
            await asyncio.sleep(0)
            assert slots.acquire(SUBJECT) is None
            closed.set()

    async def respond(messages: Any, info: Any) -> AsyncIterator[str]:
        streaming.set()
        await asyncio.Event().wait()
        yield "unreachable"

    model = FunctionModel(stream_function=respond)
    monkeypatch.setattr(model, "client", Connection(), raising=False)
    monkeypatch.setattr("linker_genie.chat.build_model", lambda: model)
    signed = {**headers(), "Content-Type": "application/json"}
    scope: Scope = {
        "type": "http",
        "asgi": {"spec_version": "2.3"},
        "method": "POST",
        "path": URL,
        "query_string": b"",
        "headers": [(k.lower().encode(), v.encode()) for k, v in signed.items()],
    }
    sent = False

    async def receive() -> Message:
        nonlocal sent
        if not sent:
            sent = True
            body = ask("What systems might work?")
            return {"type": "http.request", "body": json.dumps(body).encode()}
        await asyncio.wait_for(streaming.wait(), timeout=3)
        return {"type": "http.disconnect"}

    async def send(event: Message) -> None:
        assert b'"finish"' not in event.get("body", b"")

    asyncio.run(app(scope, receive, send))
    assert closed.is_set()
    assert not wp.commits
    assert slots.acquire(SUBJECT)
