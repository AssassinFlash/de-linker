"""Require the model adapter's final acknowledgement before storing an answer."""

from collections.abc import AsyncIterator

from pydantic_ai.ui.vercel_ai import response_types as ui


class InterruptedReply(RuntimeError):
    """A finite diagnostic code, never a provider body or user content."""


async def complete_reply(
    events: AsyncIterator[ui.BaseChunk],
) -> AsyncIterator[ui.BaseChunk]:
    """Forward incremental content while reserving final success for WordPress."""
    active_text: str | None = None
    text_ids: set[str] = set()
    calls: dict[str, str] = {}
    in_step = finished = done = False
    async for event in events:
        if done or (finished and not isinstance(event, ui.DoneChunk)):
            raise InterruptedReply("event_after_finish")
        if isinstance(event, ui.AbortChunk):
            raise InterruptedReply("provider_abort")
        if isinstance(event, ui.ErrorChunk):
            raise InterruptedReply("provider_error")
        if isinstance(
            event,
            (ui.ToolInputErrorChunk, ui.ToolOutputErrorChunk, ui.ToolOutputDeniedChunk),
        ):
            raise InterruptedReply("tool_error")
        if isinstance(event, ui.FinishChunk):
            if event.finish_reason not in (None, "stop"):
                raise InterruptedReply("incomplete_generation")
            if (
                in_step
                or active_text is not None
                or any(state != "done" for state in calls.values())
            ):
                raise InterruptedReply("unfinished_part")
            finished = True
            continue
        if isinstance(event, ui.DoneChunk):
            if not finished:
                raise InterruptedReply("missing_finish")
            done = True
            continue
        if isinstance(event, ui.StartStepChunk):
            if in_step:
                raise InterruptedReply("overlapping_steps")
            in_step = True
        elif isinstance(event, ui.FinishStepChunk):
            if not in_step or active_text is not None:
                raise InterruptedReply("bad_step_end")
            in_step = False
        elif isinstance(event, ui.TextStartChunk):
            if not in_step or active_text is not None or event.id in text_ids:
                raise InterruptedReply("bad_text_start")
            active_text = event.id
            text_ids.add(event.id)
        elif isinstance(event, (ui.TextDeltaChunk, ui.TextEndChunk)):
            if active_text != event.id:
                raise InterruptedReply("unexpected_text")
            if isinstance(event, ui.TextEndChunk):
                active_text = None
        elif isinstance(event, ui.ToolInputStartChunk):
            if event.tool_call_id in calls:
                raise InterruptedReply("duplicate_tool")
            calls[event.tool_call_id] = "streaming"
        elif isinstance(event, ui.ToolInputAvailableChunk):
            # A complete non-streaming input need not have a start event.
            if calls.get(event.tool_call_id) not in (None, "streaming"):
                raise InterruptedReply("duplicate_tool")
            calls[event.tool_call_id] = "waiting"
        elif isinstance(event, ui.ToolOutputAvailableChunk):
            if calls.get(event.tool_call_id) != "waiting":
                raise InterruptedReply("unexpected_result")
            if event.preliminary:
                # Ignore progress payloads. Only the final, authorized value
                # can be displayed or count toward closing the pending call.
                continue
            calls[event.tool_call_id] = "done"
        yield event
    if not done:
        raise InterruptedReply("missing_done" if finished else "missing_finish")
