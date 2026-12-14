"""Require the model adapter's final acknowledgement before storing an answer."""

from collections.abc import AsyncIterator

from pydantic_ai.ui.vercel_ai import response_types as ui


class InterruptedReply(RuntimeError):
    """A finite diagnostic code, never a provider body or user content."""


async def complete_reply(
    events: AsyncIterator[ui.BaseChunk],
) -> AsyncIterator[ui.BaseChunk]:
    """Forward incremental content while reserving final success for WordPress."""
    texts: set[str] = set()
    tools: set[str] = set()
    finished = done = False
    async for event in events:
        if done or (finished and not isinstance(event, ui.DoneChunk)):
            raise InterruptedReply("event_after_finish")
        if isinstance(event, ui.AbortChunk):
            raise InterruptedReply("provider_abort")
        if isinstance(event, ui.ErrorChunk):
            raise InterruptedReply("provider_error")
        if isinstance(event, (ui.ToolInputErrorChunk, ui.ToolOutputErrorChunk)):
            raise InterruptedReply("tool_error")
        if isinstance(event, ui.FinishChunk):
            if event.finish_reason not in (None, "stop"):
                raise InterruptedReply("incomplete_generation")
            if texts or tools:
                raise InterruptedReply("unfinished_part")
            finished = True
            continue
        if isinstance(event, ui.DoneChunk):
            if not finished:
                raise InterruptedReply("missing_finish")
            done = True
            continue
        if isinstance(event, ui.TextStartChunk):
            texts.add(event.id)
        elif isinstance(event, ui.TextEndChunk):
            texts.discard(event.id)
        elif isinstance(event, (ui.ToolInputStartChunk, ui.ToolInputAvailableChunk)):
            tools.add(event.tool_call_id)
        elif isinstance(event, ui.ToolOutputAvailableChunk):
            tools.discard(event.tool_call_id)
        yield event
    if not done:
        raise InterruptedReply("missing_done" if finished else "missing_finish")
