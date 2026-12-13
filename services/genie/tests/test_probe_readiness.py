"""Test the same command boundary used by the native WordPress process."""

from __future__ import annotations

import asyncio
import socket
from collections.abc import AsyncIterator
from contextlib import asynccontextmanager

import page_cache_probe as probe
import pytest
import uvicorn
from fastapi import FastAPI


@pytest.mark.parametrize("fail", [False, True])
def test_probe_reports_a_live_listener_only_after_startup(
    monkeypatch: pytest.MonkeyPatch, capsys: pytest.CaptureFixture[str], fail: bool
) -> None:
    before = []
    listening = []

    @asynccontextmanager
    async def lifespan(app: FastAPI) -> AsyncIterator[None]:
        # Stall application initialization without assuming a machine's boot time.
        await asyncio.sleep(0)
        before.append(capsys.readouterr().out)
        if fail:
            raise RuntimeError("fixture startup refused")
        yield

    async def check(server: uvicorn.Server) -> None:
        message = capsys.readouterr().out.strip().split()
        if len(message) == 2 and message[0] == "READY":
            port = int(message[1])
            with socket.create_connection(("127.0.0.1", port), timeout=2):
                listening.append(port)

    monkeypatch.setattr(probe, "app", FastAPI(lifespan=lifespan))
    monkeypatch.setattr(uvicorn.Server, "main_loop", check)
    try:
        probe.main()
    except SystemExit as error:
        assert fail and error.code
    assert before == [""]
    assert len(listening) == int(not fail)
    assert "READY" not in capsys.readouterr().out
