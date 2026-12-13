"""Startup refusal and ownership of Genie resources across server restarts."""

import asyncio
import shutil
import sqlite3
from pathlib import Path
from threading import Event
from typing import Any

import pytest
from conftest import SHELL
from fastapi.testclient import TestClient
from test_publication import path as path

from linker_genie import app as service
from linker_genie.gate import Message, Scope
from linker_genie.retrieval import DocumentIndex
from linker_genie.storeapi import StoreVocabulary
from linker_genie.work import WorkError


@pytest.mark.parametrize("storage", ["missing", "relative", "corrupt"])
def test_enforced_work_storage_must_be_ready_before_healthy(
    storage: str, tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    monkeypatch.setenv("LINKER_GENIE_WORK_MODE", "enforce")
    monkeypatch.setenv("GENIE_LOG", str(tmp_path / "turns.sqlite"))
    monkeypatch.setattr(StoreVocabulary, "refresh", lambda self: None)
    path = tmp_path / "private.sqlite"
    if storage == "corrupt":
        path.write_bytes(b"corrupt")
        path.chmod(0o600)
        monkeypatch.setenv("LINKER_GENIE_WORK_PATH", str(path))
    elif storage == "relative":
        monkeypatch.setenv("LINKER_GENIE_WORK_PATH", "relative.sqlite")
    else:
        monkeypatch.delenv("LINKER_GENIE_WORK_PATH", raising=False)
    entered = False
    with pytest.raises(
        WorkError, match="storage" if storage == "corrupt" else "configuration"
    ):
        with TestClient(service.app):
            entered = True
    assert not entered


def test_each_server_owns_its_current_link_and_observes_an_atomic_switch(
    tmp_path: Path, path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    monkeypatch.setattr(StoreVocabulary, "refresh", lambda self: None)
    second = tmp_path / "other.sqlite"
    shutil.copyfile(path, second)
    with sqlite3.connect(second) as db:
        db.execute("UPDATE meta SET value='build2' WHERE key='version'")
    current = tmp_path / "first-current"
    current.symlink_to(path)

    def loaded(client: TestClient) -> str:
        response = client.post("/knowledge/loaded", headers=SHELL)
        assert response.status_code == 200
        data = response.json()
        assert (
            data["serving_revision"] == client.get("/health").json()["serving_revision"]
        )
        return str(data["index_version"])

    monkeypatch.setenv("GENIE_INDEX", str(current))
    monkeypatch.setenv("GENIE_LOG", str(tmp_path / "first.sqlite"))
    with TestClient(service.app) as first:
        assert loaded(first) == "build1"
        monkeypatch.setenv("GENIE_INDEX", str(second))
        monkeypatch.setenv("GENIE_LOG", str(tmp_path / "second.sqlite"))
        with TestClient(service.app) as other:
            assert loaded(other) == "build2"
            assert loaded(first) == "build1"
        assert loaded(first) == "build1"
        switched = tmp_path / "switch"
        switched.symlink_to(second)
        switched.replace(current)
        assert loaded(first) == "build2"


def test_cancelled_index_read_finishes_before_shutdown_closes_it(
    tmp_path: Path, path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    monkeypatch.setattr(StoreVocabulary, "refresh", lambda self: None)
    monkeypatch.setenv("GENIE_INDEX", str(path))
    monkeypatch.setenv("GENIE_LOG", str(tmp_path / "turns.sqlite"))
    entered, release, finished = Event(), Event(), Event()
    loaded = DocumentIndex.loaded

    def reading(index: DocumentIndex) -> dict[str, Any]:
        entered.set()
        assert release.wait(5)
        data = loaded(index)
        finished.set()
        return data

    monkeypatch.setattr(DocumentIndex, "loaded", reading)

    async def scenario() -> None:
        state: dict[str, Any] = {}
        ready, stop = asyncio.Event(), asyncio.Event()

        async def serve() -> None:
            async with service.app.router.lifespan_context(service.app) as session:
                state.update(session or {})
                ready.set()
                await stop.wait()

        async def receive() -> Message:
            return {"type": "http.request", "body": b""}

        async def send(message: Message) -> None:
            raise AssertionError("cancelled request emitted a response")

        server = asyncio.create_task(serve())
        await asyncio.wait_for(ready.wait(), timeout=3)
        scope: Scope = {
            "type": "http",
            "state": state.copy(),
            "method": "POST",
            "path": "/knowledge/loaded",
            "query_string": b"",
            "headers": [(b"x-linker-service-token", b"shell-test-token")],
        }
        task = asyncio.create_task(service.app(scope, receive, send))
        try:
            assert await asyncio.to_thread(entered.wait, 3)
            task.cancel()
            stop.set()
            await asyncio.wait({server}, timeout=0.1)
            assert not server.done()
        finally:
            stop.set()
            release.set()
            with pytest.raises(asyncio.CancelledError):
                await asyncio.wait_for(task, timeout=3)
            await asyncio.wait_for(server, timeout=3)
        assert finished.is_set()

    asyncio.run(scenario())


def test_loaded_refuses_missing_index_without_leaking_storage_details(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    monkeypatch.setenv("GENIE_INDEX", str(tmp_path / "missing.sqlite"))
    monkeypatch.setenv("GENIE_LOG", str(tmp_path / "turns.sqlite"))
    monkeypatch.setattr(StoreVocabulary, "refresh", lambda self: None)
    with TestClient(service.app, raise_server_exceptions=False) as client:
        assert client.post("/knowledge/loaded").status_code == 401
        result = client.post("/knowledge/loaded", headers=SHELL)
        assert result.status_code == 503
        assert result.json() == {"detail": "rag_unavailable"}
        assert client.get("/health").json()["status"] == "ok"
