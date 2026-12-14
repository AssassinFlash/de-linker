"""A network stream ending is not permission to save a partial provider reply."""

from __future__ import annotations

from collections.abc import AsyncIterator
from typing import Any

import pytest
from fastapi.testclient import TestClient
from pydantic_ai.ui.vercel_ai import VercelAIAdapter
from pydantic_ai.ui.vercel_ai import response_types as ui
from test_chat import URL, WP, ask, events, headers
from test_chat import wp as wp

import linker_genie.app as service


@pytest.mark.parametrize(
    "end",
    [
        "ok",
        "cut",
        "abort",
        "error",
        "length",
        "content-filter",
        "interrupted_text",
        "unfinished_tool",
        "after_done",
        "missing_done",
        "duplicate_finish",
    ],
)
def test_generated_answer_requires_a_complete_reply(
    wp: WP, monkeypatch: pytest.MonkeyPatch, end: str, caplog: pytest.LogCaptureFixture
) -> None:
    private = "private-cause-marker"

    async def source(*args: Any, **kwargs: Any) -> AsyncIterator[ui.BaseChunk]:
        yield ui.StartChunk()
        yield ui.StartStepChunk()
        yield ui.TextStartChunk(id="text")
        yield ui.TextDeltaChunk(id="text", delta="Which inverter do you have? ")
        if end != "interrupted_text":
            yield ui.TextEndChunk(id="text")
        if end == "cut":
            return
        if end == "abort":
            yield ui.AbortChunk(reason=private)
        if end == "error":
            yield ui.ErrorChunk(error_text=private)
        if end == "unfinished_tool":
            yield ui.ToolInputStartChunk(
                tool_call_id="waiting", tool_name="search_ci_products"
            )
        yield ui.FinishStepChunk()
        if end == "length":
            yield ui.FinishChunk(finish_reason="length")
        elif end == "content-filter":
            yield ui.FinishChunk(finish_reason="content-filter")
        else:
            yield ui.FinishChunk(finish_reason="stop")
        if end == "duplicate_finish":
            yield ui.FinishChunk(finish_reason="stop")
        if end != "missing_done":
            yield ui.DoneChunk()
        if end == "after_done":
            yield ui.StartStepChunk()

    monkeypatch.setattr(VercelAIAdapter, "run_stream", source)
    monkeypatch.setattr(service.app.state, "chat_model", object(), raising=False)
    response = TestClient(service.app).post(
        URL, json=ask("What systems might work?"), headers=headers()
    )
    wire = events(response)
    kinds = [e["type"] for e in wire]
    assert private not in response.text and private not in caplog.text
    if end == "ok":
        assert kinds[-1] == "finish" and "error" not in kinds
        assert len(wp.commits) == 1
    else:
        assert kinds[-1] == "error" and "finish" not in kinds
        assert not wp.commits and not wp.history
        assert "stage=model_stream" in caplog.text and "cause=" in caplog.text
