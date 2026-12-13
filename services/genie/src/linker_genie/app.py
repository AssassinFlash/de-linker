"""Genie ASGI entry point for signed chat, private turns and service operations."""

from __future__ import annotations

import logging
import sqlite3
import time
from collections.abc import AsyncIterator, Iterator
from contextlib import contextmanager
from typing import Annotated, Any, Literal
from uuid import UUID, uuid4

import httpx
from fastapi import Depends, FastAPI, HTTPException, Request
from fastapi.responses import JSONResponse, StreamingResponse
from linker_judges.budget import BudgetError
from pydantic import BaseModel, ConfigDict

from linker_genie import summary
from linker_genie.abilities import USER_CONTEXT_HEADER
from linker_genie.agent import model_name
from linker_genie.chat import chat
from linker_genie.chat_transport import Capability, authenticate
from linker_genie.gate import Gate
from linker_genie.inquiry_assessment import AssessmentInput, assess
from linker_genie.jobs import Jobs
from linker_genie.knowledge import KnowledgeSearch
from linker_genie.preparation import RUNTIME_SERVING_REVISION
from linker_genie.provider_budget import take
from linker_genie.runtime import Runtime, lifespan, runtime_for
from linker_genie.schema import (
    MAX_REQUEST_BYTES,
    PageInvalidate,
    TurnRequest,
    VoteRequest,
)
from linker_genie.site_config import environment
from linker_genie.turn_execution import execute
from linker_genie.work import (
    WorkError,
    configured_slots,
    hold,
    require_subject,
    stream_slot,
)

app = FastAPI(
    title="Genie - Linker's AI assistant",
    docs_url=None,
    redoc_url=None,
    openapi_url=None,
    lifespan=lifespan,
)
app.state.runtime = Runtime(app.state)
logger = logging.getLogger(__name__)
# The shell's shared token and the body cap, before anything is parsed (gate.py).
app.add_middleware(Gate, limit=MAX_REQUEST_BYTES)


class ProviderDebit(BaseModel):
    model_config = ConfigDict(extra="forbid")
    provider: Literal["deepseek", "jev", "embedding"]
    attempt: UUID


@app.exception_handler(BudgetError)
async def provider_refused(request: Request, error: BudgetError) -> JSONResponse:
    return JSONResponse(
        status_code=error.status,
        content={
            "code": str(error),
            "detail": "The model request could not be admitted.",
        },
    )


@app.post("/budget/take")
def provider_debit(body: ProviderDebit) -> dict[str, int | None]:
    """Private PHP translation seam; Gate requires the existing service token.

    Not exposed through the public WordPress proxy. A successful receipt is for
    exactly one immediate send; a lost response must never be retried as a permit.
    """
    return {"remaining": take(body.provider, str(body.attempt))}


@app.get("/health")
def health() -> dict[str, str]:
    """Report liveness and the immutable release the process actually loaded."""
    return {"status": "ok", "serving_revision": RUNTIME_SERVING_REVISION}


async def admitted_chat(request: Request) -> AsyncIterator[Capability]:
    """Keep the signed owner's actual slot through the last stream frame."""
    claims = authenticate(request)
    with runtime_for(request).use():
        async with stream_slot(claims.subject):
            yield claims


@app.post("/api/genie/chat")
async def chat_stream(
    request: Request, claims: Annotated[Capability, Depends(admitted_chat)]
) -> StreamingResponse:
    runtime = runtime_for(request)
    return await chat(
        request,
        claims=claims,
        client=runtime.ability_client(),
        authority=runtime.current(),
        callbacks=runtime.state.callbacks,
        reader=getattr(runtime.state, "chat_jev", None),
        search=runtime.search(),
        ledger=runtime.turn_log,
        vocabulary=runtime.store_vocabulary(),
        vision=runtime.vision,
    )


@contextmanager
def _probe(request: Request) -> Iterator[KnowledgeSearch]:
    try:
        with runtime_for(request).use() as runtime:
            yield runtime.search()
    except (OSError, sqlite3.Error, RuntimeError, ValueError) as error:
        logger.error("genie.rag_probe_failed cause=%s", type(error).__name__)
        raise HTTPException(503, detail="rag_unavailable") from None


@app.get("/health/rag")
@app.get("/genie/health/rag")
def rag_health(request: Request) -> dict[str, Any]:
    with _probe(request) as search:
        return search.rag_health()


@app.get("/api/genie/health")
def public_health() -> dict[str, str]:
    return {"status": "ok"}


@app.exception_handler(WorkError)
async def work_refused(request: Request, error: WorkError) -> JSONResponse:
    return JSONResponse(status_code=error.status, content={"code": str(error)})


@app.post("/assistant/turn")
@app.post("/turn")
def assistant_turn(body: TurnRequest, request: Request) -> StreamingResponse:
    """Hold actual cross-worker capacity until this sync computation finishes."""
    with (
        runtime_for(request).use(),
        hold(request.headers.get("x-linker-resource-subject", "")),
    ):
        return _assistant_turn(body, request)


def _assistant_turn(body: TurnRequest, request: Request) -> StreamingResponse:
    return StreamingResponse(
        execute(body, runtime_for(request)),
        media_type="text/event-stream",
        headers={"Cache-Control": "no-cache"},
    )


@app.post("/assistant/turn/start", status_code=202)
@app.post("/turn/start", status_code=202)
def start_turn(body: TurnRequest, request: Request) -> JSONResponse:
    started = time.monotonic()
    subject = request.headers.get("x-linker-resource-subject", "")
    slots = configured_slots()
    require_subject(subject)
    slot = str(uuid4())
    jobs = Jobs(slots)
    first_stage = "reading_attachments" if body.attachments else "understanding"
    runtime = runtime_for(request)
    try:
        created = jobs.begin(slot, body.conversation_id, subject, "waiting")
    except (OSError, sqlite3.Error) as error:
        raise WorkError("storage") from error

    def renew(token: str) -> str:
        return jobs.user_context(slot, subject, token)

    def settle() -> bool:
        try:
            stream = "".join(
                execute(
                    body,
                    runtime,
                    lambda value: jobs.stage(slot, value),
                    renew if body.user.logged_in and body.user.context else None,
                )
            )
            return jobs.finish(slot, stream)
        except HTTPException as error:
            return jobs.fail(
                slot, error.status_code, str(error.detail), str(error.detail)
            )
        except (BudgetError, WorkError) as error:
            return jobs.fail(slot, error.status, str(error), str(error))
        except Exception:
            logger.exception("background Genie turn failed")
            return jobs.fail(slot, 503, "genie_turn_failed", "genie_turn_failed")

    def run_job() -> None:
        try:
            recorded = settle()
        except (OSError, sqlite3.Error):
            # A committed finish or failure already released the slot atomically.
            # Only an unsuccessful result transaction needs a separate release.
            slots.release(slot)
            raise
        # A deletion may precede the ledger write. Both successful and refused
        # releases must erase any readings that arrived after that deletion.
        if not recorded:
            runtime.turn_log().forget(body.conversation_id)

    try:
        runtime.workers.submit(jobs, slot, subject, first_stage, run_job)
    except RuntimeError:
        jobs.fail(slot, 503, "genie_turn_failed", "genie_turn_failed")
        raise WorkError("unavailable") from None
    return JSONResponse(
        status_code=202,
        content={
            "job_id": slot,
            "status": "running",
            "stage": "waiting",
            "started_at": created,
        },
        headers={
            "Cache-Control": "private, no-store",
            "Server-Timing": f"genie;dur={(time.monotonic() - started) * 1000:.1f}",
        },
    )


@app.get("/assistant/turn/{job_id}")
@app.get("/turn/{job_id}")
def read_turn(job_id: str, request: Request) -> dict[str, Any]:
    subject = request.headers.get("x-linker-resource-subject", "")
    require_subject(subject)
    try:
        state = Jobs(configured_slots()).read(
            job_id, subject, request.headers.get(USER_CONTEXT_HEADER)
        )
    except (OSError, sqlite3.Error) as error:
        raise WorkError("storage") from error
    if state is None:
        raise HTTPException(404, "unknown_turn")
    return state


@app.post("/knowledge/loaded")
def knowledge_loaded(request: Request) -> dict[str, object]:
    """Actually open the current release; workers acknowledge this process's version."""
    with _probe(request) as search:
        return search.loaded()


@app.post("/turn/{turn_id}/vote")
@app.post("/assistant/turn/{turn_id}/vote")
def turn_vote(turn_id: int, body: VoteRequest, request: Request) -> dict[str, bool]:
    """Store the customer's vote on one logged turn."""
    with runtime_for(request).use() as runtime:
        if not runtime.turn_log().vote(turn_id, body.vote):
            raise HTTPException(status_code=404, detail="unknown turn")
    return {"ok": True}


@app.post("/summary")
def conversation_summary(
    body: summary.SummaryRequest, request: Request
) -> JSONResponse:
    """The checked summary of a conversation for an inquiry (#244), or 422 with the
    reason it was refused; WordPress then assembles its own by rule."""
    complete = getattr(request.app.state, "summary_model", None) or summary.deepseek()
    try:
        result = summary.summarise(body, complete)
    except summary.SummaryError as error:
        # Never silent: the reason is logged here and recorded with the inquiry.
        logger.warning("summary refused: %s", error.reason)
        return JSONResponse(status_code=422, content={"error": error.reason})
    if result.dropped:
        logger.info("summary dropped quantities: %s", ", ".join(result.dropped))
    return JSONResponse(content={**result.model_dump(), "model": model_name()})


@app.post("/assistant/conversation/{conversation_id}/forget")
def forget(conversation_id: str, request: Request) -> dict[str, int]:
    """The customer deleted the conversation, or Retention did: the reading text of
    its files leaves the turn log too (log.TurnLog.forget, #236)."""
    with runtime_for(request).use() as runtime:
        try:
            try:
                if environment().get("LINKER_GENIE_WORK_PATH"):
                    Jobs(configured_slots()).forget(conversation_id)
            finally:
                # The two stores are independent. A queue outage must not
                # prevent purging either recorded or still in-flight readings.
                purged = runtime.turn_log().forget(conversation_id)
        except (OSError, sqlite3.Error) as error:
            raise WorkError("storage") from error
        return {"purged": purged}


@app.post("/pages/invalidate")
def invalidate_pages(body: PageInvalidate, request: Request) -> dict[str, int]:
    """Drop cached page text and every cached solution draft (page.py, #405).

    The shell calls this when a page, product, post or term is saved, including
    when the German auto-translation writes the twin. The paths are the object,
    its language twin, a previous slug, and the listings that show it (the blog
    index, the post's categories and tags, the shop, the product's categories).
    A path that was not cached does not add to the count. Pages that are none of
    those stay cached. Filtered, searched, and paginated listings are not named;
    they expire with the ten-minute TTL. Every cached solution draft is dropped:
    the body names paths, not which draft contains a product.
    """
    with runtime_for(request).use() as runtime:
        forgotten = runtime.page_reader().invalidate(body.paths)
    logger.info(
        "page cache: forgot %d entries for %d paths", forgotten, len(body.paths)
    )
    return {"forgotten": forgotten}


@app.post("/inquiries/assess")
async def assess_inquiry(body: AssessmentInput) -> dict[str, object]:
    """Authenticated shell background jobs only; never a browser submit call."""
    if environment().get("LINKER_GENIE_ASSESS_DETERMINISTIC") == "1":
        # Local instances only (tools/local sets this env; production never
        # does): the mail verdict otherwise spends a real Jev call inside the
        # shell's 10 s window on every e2e submit. Same parser, synthetic
        # provider answer - the wire contract is still exercised end to end.
        return await assess(
            body,
            key="deterministic-local",
            transport=httpx.MockTransport(
                lambda request: httpx.Response(
                    200,
                    json={
                        "model": "typesafe/jev-1.13-20260917",
                        "answers": {
                            "classification": {
                                "type": "choice",
                                "choice": "normal",
                                "confidence": 1,
                            },
                            "basis": {
                                "type": "choice",
                                "choice": "business_request",
                                "confidence": 1,
                            },
                        },
                    },
                )
            ),
        )
    return await assess(body)
