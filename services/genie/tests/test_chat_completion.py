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
        "duplicate_text",
        "tool_error_body",
        "tool_not_ok",
        "duplicate_call",
        "blank",
        "missing_step_end",
        "denied",
        "preliminary",
        "preliminary_with_final",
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
        if end == "duplicate_text":
            yield ui.TextStartChunk(id="text")
        yield ui.TextDeltaChunk(
            id="text", delta=" " if end == "blank" else "Which inverter do you have? "
        )
        if end.startswith("preliminary"):
            yield ui.ToolInputAvailableChunk(
                tool_call_id="file", tool_name="check_compatibility_and_docs", input={}
            )
            yield ui.ToolOutputAvailableChunk(
                tool_call_id="file", output={"summary": private}, preliminary=True
            )
            if end == "preliminary_with_final":
                yield ui.ToolOutputAvailableChunk(
                    tool_call_id="file",
                    output={"summary": "See the datasheet.", "citations": []},
                )
        if end in ("tool_error_body", "tool_not_ok"):
            yield ui.ToolInputAvailableChunk(
                tool_call_id="broken",
                tool_name="check_compatibility_and_docs",
                input={},
            )
            yield ui.ToolOutputAvailableChunk(
                tool_call_id="broken",
                output={"error": private}
                if end == "tool_error_body"
                else {"ok": False},
            )
        if end == "denied":
            yield ui.ToolOutputDeniedChunk(tool_call_id="unknown")
        if end == "duplicate_call":
            for _ in range(2):
                yield ui.ToolInputAvailableChunk(
                    tool_call_id="same", tool_name="search_ci_products", input={}
                )
                yield ui.ToolOutputAvailableChunk(
                    tool_call_id="same", output={"items": []}
                )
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
        if end != "missing_step_end":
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
    if end in ("ok", "preliminary_with_final"):
        assert kinds[-1] == "finish" and "error" not in kinds
        assert len(wp.commits) == 1
    else:
        assert kinds[-1] == "error" and "finish" not in kinds
        assert not wp.commits and not wp.history
        assert "stage=model_stream" in caplog.text and "cause=" in caplog.text


@pytest.mark.parametrize(
    ("tool", "output", "visible"),
    [
        ("search_ci_products", {"items": []}, False),
        ("compare_ci_products", {"models": [], "rows": []}, False),
        ("check_compatibility_and_docs", {"summary": " ", "citations": []}, False),
        (
            "check_compatibility_and_docs",
            {"summary": "See the datasheet.", "citations": []},
            True,
        ),
        ("open_b2b_handoff_or_draft_inquiry", {"kind": "handoff"}, True),
        ("open_b2b_handoff_or_draft_inquiry", {}, False),
        ("match_bom_or_nameplate", {"items": [], "unmatched": ["part"]}, True),
        (
            "build_configurator_prefill",
            {"url": "https://de-linker.com/solution-configurator/"},
            True,
        ),
        ("build_configurator_prefill", {"url": "https://elsewhere.test/"}, False),
    ],
)
def test_tool_only_answer_needs_a_visible_result(
    wp: WP,
    monkeypatch: pytest.MonkeyPatch,
    tool: str,
    output: dict[str, Any],
    visible: bool,
) -> None:
    async def source(*args: Any, **kwargs: Any) -> AsyncIterator[ui.BaseChunk]:
        yield ui.StartChunk()
        yield ui.StartStepChunk()
        yield ui.ToolInputAvailableChunk(tool_call_id="a", tool_name=tool, input={})
        yield ui.ToolOutputAvailableChunk(tool_call_id="a", output=output)
        yield ui.FinishStepChunk()
        yield ui.FinishChunk(finish_reason="stop")
        yield ui.DoneChunk()

    monkeypatch.setattr(VercelAIAdapter, "run_stream", source)
    monkeypatch.setattr(service.app.state, "chat_model", object(), raising=False)
    wire = events(
        TestClient(service.app).post(
            URL, json=ask("What systems might work?"), headers=headers()
        )
    )
    assert wire[-1]["type"] == ("finish" if visible else "error")
    assert len(wp.commits) == int(visible)
