"""Build the exact approved event stream and its matching conversation record."""

from __future__ import annotations

import hashlib
import re
from collections.abc import AsyncIterator
from copy import deepcopy
from dataclasses import dataclass, field

from pydantic_ai.ui.vercel_ai import response_types as ui

from linker_genie.agent import model_name
from linker_genie.chat_tools import Desk, Json, public_url
from linker_genie.chat_transport import Capability
from linker_genie.chat_voltage import verify_voltage
from linker_genie.log import TurnLog
from linker_genie.rendering.output_voltage import (
    has_voltage_pair,
    numeric_continuation,
    unfinished_voltage_field,
)
from linker_genie.work import blocking

FORBIDDEN = re.compile(
    r"(?:€|\$|\b(?:EUR|USD|wholesale|distributor|nettopreis)\b|commercial-energy-storage|gewerbespeicher-systeme|(?:inquiry|request|quote) (?:has been|was|is) (?:sent|submitted|forwarded)|\b(?:I|we)(?:'ve| have)? (?:sent|submitted|emailed|forwarded)|\b(?:wurde|habe|haben)\b.{0,80}\b(?:gesendet|geschickt|weitergeleitet|übermittelt)\b)",
    re.I,
)


@dataclass
class Transcript:
    """The exact same IDs and projections are committed and streamed."""

    message_id: str
    parts: list[Json] = field(default_factory=list)
    tools: dict[str, Json] = field(default_factory=dict)
    text: dict[str, Json] = field(default_factory=dict)
    approved_urls: set[str] = field(default_factory=set)

    def event(self, event: ui.BaseChunk, desk: Desk) -> ui.BaseChunk | None:
        if isinstance(
            event,
            (
                ui.ToolInputStartChunk,
                ui.ToolInputDeltaChunk,
                ui.ToolInputAvailableChunk,
                ui.ToolOutputAvailableChunk,
            ),
        ):
            key = (
                self.message_id
                + "-"
                + hashlib.sha256(event.tool_call_id.encode()).hexdigest()[:16]
            )
            event.tool_call_id = key
            if isinstance(event, ui.ToolInputAvailableChunk):
                self.tools[key] = {
                    "type": "tool-" + event.tool_name,
                    "toolCallId": key,
                    "input": event.input,
                    "state": "output-available",
                }
                self.parts.append(self.tools[key])
            if isinstance(event, ui.ToolOutputAvailableChunk):
                output = deepcopy(event.output)
                event.output = output
                if (
                    not isinstance(output, dict)
                    or output.get("error")
                    or output.get("ok") is False
                ):
                    raise ValueError("invalid tool output")
                for item in output.get("items", []):
                    if item.get("price_visible"):
                        item.update(desk.prices.get(item["product_id"], {}))
                for item in [
                    output,
                    *output.get("items", []),
                    *output.get("models", []),
                    *output.get("citations", []),
                ]:
                    for name in ("url", "canonical_url", "page_url", "datasheet_url"):
                        if url := public_url(item.get(name)):
                            self.approved_urls.add(url)
                self.tools.pop(key)["output"] = output
        elif isinstance(event, ui.StartStepChunk):
            self.parts.append({"type": "step-start"})
        elif isinstance(event, ui.TextStartChunk):
            self.text[event.id] = {"type": "text", "text": ""}
            self.parts.append(self.text[event.id])
        elif isinstance(event, ui.TextDeltaChunk):
            self.text[event.id]["text"] += event.delta
        elif isinstance(
            event, (ui.ErrorChunk, ui.ToolInputErrorChunk, ui.ToolOutputErrorChunk)
        ):
            raise RuntimeError("chat_provider_error")
        elif not isinstance(
            event, (ui.TextEndChunk, ui.StartStepChunk, ui.FinishStepChunk)
        ):
            # Provider reasoning, metadata and private errors never cross the UI boundary.
            return None
        return event

    def record(
        self, ledger: TurnLog, claims: Capability, desk: Desk, generated: bool
    ) -> int:
        from linker_genie.quality import documents

        blocks: list[Json] = []
        for part in self.parts:
            if part["type"] == "text":
                blocks.append({"type": "text", "text": part["text"], "refs": []})
            if part["type"] == "tool-check_compatibility_and_docs":
                docs = part["output"]
                cards = [
                    documents.document_card(row, desk, part["input"])
                    for row in docs["citations"]
                ]
                if docs["summary"]:
                    blocks.append(
                        {
                            "type": "text",
                            "text": docs["summary"],
                            "refs": [card["ref"] for card in cards],
                        }
                    )
                blocks.extend(cards)
            if part["type"] in (
                "tool-search_ci_products",
                "tool-match_bom_or_nameplate",
            ):
                items = part["output"]["items"]
                if items:
                    blocks.append(
                        {
                            "type": "cards",
                            "product_ids": [row["product_id"] for row in items],
                            "datasheets": [
                                documents.datasheet(row, desk.calls, desk.permission)
                                for row in items
                                if row.get("datasheet_url")
                            ],
                            "prices": [
                                {
                                    "product_id": row["product_id"],
                                    "text": row["price_line"],
                                }
                                for row in items
                                if row.get("price_visible") and row.get("price_line")
                            ],
                        }
                    )
            if part["type"] == "tool-compare_ci_products":
                blocks.append(
                    {
                        "type": "compare",
                        "product_ids": [
                            row["product_id"] for row in part["output"]["models"]
                        ],
                    }
                )
        documents.bind_references(
            blocks, desk.calls, _LINKS, rated_reference=desk.rated_reference
        )
        return ledger.record(
            timing=desk.clock.as_log(complete=False),
            conversation_id=str(claims.conv_id),
            locale=desk.lang,
            grounded=bool(desk.calls),
            failures=(),
            fallback=False,
            provider="deepseek" if generated else "service",
            model=model_name() if generated else "none",
            tool_calls=desk.calls,
            output={"language": desk.lang, "blocks": blocks},
            question=desk.question,
            page=desk.page.model_dump(exclude_none=True),
            approved=desk.sees_prices,
            understanding={"jev": desk.intent.as_log()} if desk.intent else {},
        )


_SENTENCE = re.compile(r"(?<!\b[a-uw-z]\.)(?<!\bno\.)(?<=[.!?])(?=\s)|(?<=\n)", re.I)
_INCOMPLETE_LINK = re.compile(
    r"\[[^\]]*\Z|\]\([^)]*\Z|\[[^\]]*\b(?:p{1,2}|s|page|seite)\.?\s*\d+\]\s*\Z", re.I
)
_LINKS = re.compile(r"\]\(([^)]*)\)|\bhttps?://[^\s)]+", re.I)


async def text_reply(text: str) -> AsyncIterator[ui.BaseChunk]:
    yield ui.StartStepChunk()
    yield ui.TextStartChunk(id="answer")
    yield ui.TextDeltaChunk(id="answer", delta=text)
    yield ui.TextEndChunk(id="answer")
    yield ui.FinishStepChunk()


async def checked_stream(
    source: AsyncIterator[ui.BaseChunk], desk: Desk, transcript: Transcript
) -> AsyncIterator[ui.BaseChunk]:
    """Check each sentence before release, including claims split across deltas."""
    pending = ""
    emitted = False
    voltage = False
    async for event in source:
        if isinstance(event, ui.ToolOutputAvailableChunk):
            with desk.clock.phase("authorize"):
                await blocking(desk.authority.validate, desk.permission)
        if isinstance(event, ui.TextStartChunk):
            pending = ""
            emitted = False
        if isinstance(event, (ui.TextDeltaChunk, ui.TextEndChunk)):
            if isinstance(event, ui.TextDeltaChunk):
                pending += event.delta
                # A page label such as [DE, S. 2] may span several deltas.
                # Validate the whole sentence with its target before emitting it.
                sections = []
                start = 0
                for boundary in _SENTENCE.finditer(pending):
                    end = boundary.start()
                    if pending.rfind("[", start, end) > pending.rfind("]", start, end):
                        continue
                    if pending[end - 1] == "\n" and unfinished_voltage_field(
                        pending[start:end]
                    ):
                        continue
                    sections.append(pending[start:end])
                    start = end
                pending = pending[start:]
            else:
                sections = [pending]
            for section in sections:
                if voltage and numeric_continuation(section):
                    continue
                if section.strip():
                    voltage = has_voltage_pair(section) or unfinished_voltage_field(
                        section
                    )
                urls = [
                    match[1] or match[0].rstrip(".,")
                    for match in _LINKS.finditer(section)
                ]
                if (
                    not section
                    or _INCOMPLETE_LINK.search(section)
                    or FORBIDDEN.search(section)
                    or any(
                        public_url(url) not in transcript.approved_urls for url in urls
                    )
                ):
                    continue
                if has_voltage_pair(section):
                    with desk.clock.phase("authorize"):
                        await blocking(desk.authority.validate, desk.permission)
                    section = await blocking(
                        verify_voltage, section, desk, transcript.parts
                    )
                emitted = True
                yield ui.TextDeltaChunk(id=event.id, delta=section)
            if isinstance(event, ui.TextDeltaChunk):
                continue
            if not emitted:
                yield ui.TextDeltaChunk(
                    id=event.id,
                    delta=desk.wording(
                        "Please check this with our team at sales@de-linker.com.",
                        "Bitte klären Sie das mit unserem Team unter sales@de-linker.com.",
                    ),
                )
        yield event
