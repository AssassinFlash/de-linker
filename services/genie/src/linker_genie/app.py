"""HTTP entry point: `uvicorn linker_genie.app:app`.

POST /assistant/turn and POST /turn (alias) stream one grounded turn as SSE: the
understanding layer prepares the turn (understand.py; it reads the turn's attached
files first, attachments.py), the agent writes it. The stream is `meta`, an
`attachment` and a `reading` event per file of the turn (the proxy keeps the readings
with the conversation and takes them out of what the browser gets), a `block` per
block, `done`.
POST /turn/{id}/vote and POST /assistant/turn/{id}/vote store a customer's
thumbs-up or thumbs-down for a logged turn. POST /summary writes the checked summary
of a conversation an inquiry carries (summary.py, #244). POST
/assistant/conversation/{id}/forget takes a deleted conversation's file readings out
of the turn log. POST /pages/invalidate drops the cached text of pages that were
just saved, so the next read is the page as it is now (page.py, #405). Every POST
carries the shell's shared token and a capped body (gate.py). GET /health reports
that the process is up.
"""

from __future__ import annotations

import asyncio
import json
import logging
import os
import sqlite3
import time
from collections.abc import AsyncIterator, Iterator
from contextlib import asynccontextmanager, contextmanager
from pathlib import Path
from threading import Lock
from typing import Any, Literal
from uuid import UUID, uuid4

import httpx
from fastapi import FastAPI, HTTPException, Request
from fastapi.responses import JSONResponse, StreamingResponse
from linker_judges.budget import BudgetError, take
from pydantic import BaseModel, ConfigDict

from linker_genie import (
    contact,
    ground,
    inquiry,
    jev,
    page,
    parts,
    planning,
    retention,
    summary,
    timing,
)
from linker_genie.abilities import USER_CONTEXT_HEADER, Abilities, AbilityClient
from linker_genie.agent import (
    deepseek_access,
    make_generate,
    model_name,
    provider_name,
)
from linker_genie.chat import chat
from linker_genie.conversation import last_customer_message, without_upload_footer
from linker_genie.cycle import TurnResult, fatal_class, run
from linker_genie.facts import TurnFacts
from linker_genie.failure import from_log, is_row
from linker_genie.gate import Gate
from linker_genie.inquiry_assessment import AssessmentInput, assess
from linker_genie.jobs import Jobs, TurnWorkers, expire_results
from linker_genie.knowledge import SEARCH
from linker_genie.language import turn_language
from linker_genie.log import TurnLog
from linker_genie.preparation import RUNTIME_SERVING_REVISION
from linker_genie.prices import LOOKUP_DEADLINE, Lookup, commerce_lookup, fill
from linker_genie.publication import (
    PublicationChanged,
    PublicationClient,
    PublicationUnavailable,
    Snapshot,
    current,
    document_urls,
    product_ids,
)
from linker_genie.route import simple_stock
from linker_genie.schema import (
    MAX_REQUEST_BYTES,
    Block,
    CardsBlock,
    HandoffBlock,
    PageInvalidate,
    TextBlock,
    TurnOutput,
    TurnRequest,
    VoteRequest,
)
from linker_genie.storeapi import TTL_SECONDS, StoreVocabulary, VocabularyError
from linker_genie.template import (
    fallback,
    finish,
    prepared_answer,
    roof_answer,
    stock_answer,
    team_sentence,
)
from linker_genie.understand import Prepared, Understander
from linker_genie.vision import Vision
from linker_genie.work import (
    WorkError,
    configured_slots,
    hold,
    require_subject,
)


async def refresh_vocabulary(stop: asyncio.Event) -> None:
    """Start at service boot and refresh halfway through the foreground cache lifetime."""
    while not stop.is_set():
        try:
            await asyncio.to_thread(store_vocabulary().refresh)
        except VocabularyError as error:
            logger.warning("genie vocabulary refresh failed: %s", error)
        try:
            await asyncio.wait_for(stop.wait(), timeout=TTL_SECONDS / 2)
        except TimeoutError:
            pass


@asynccontextmanager
async def lifespan(application: FastAPI) -> AsyncIterator[None]:
    path = _log_path()
    application.state.chat_jev = jev.from_env()
    application.state.callbacks = httpx.Client(base_url=_wp_url(), timeout=15.0)
    stop = asyncio.Event()
    task = asyncio.create_task(
        retention.run(path, retention.judgments_path(path), stop),
        name="genie-log-retention",
    )
    prewarm = asyncio.create_task(refresh_vocabulary(stop), name="genie-vocabulary")
    expiration = asyncio.create_task(
        expire_results(stop), name="genie-result-retention"
    )
    try:
        yield
    finally:
        if application.state.chat_jev is not None:
            application.state.chat_jev.close()
            application.state.chat_jev = None
        application.state.callbacks.close()
        stop.set()
        application.state.turn_workers.close()
        application.state.turn_workers = TurnWorkers()
        await asyncio.gather(task, prewarm, expiration)


app = FastAPI(
    title="Genie - Linker's AI assistant",
    docs_url=None,
    redoc_url=None,
    openapi_url=None,
    lifespan=lifespan,
)
app.state.turn_workers = TurnWorkers()
logger = logging.getLogger(__name__)
# The shell's shared token and the body cap, before anything is parsed (gate.py).
app.add_middleware(Gate, limit=MAX_REQUEST_BYTES)

_log: TurnLog | None = None
_log_lock = Lock()
_client: AbilityClient | None = None
_understander: Understander | None = None
_vocabulary: StoreVocabulary | None = None
_pages: page.PageReader | None = None
_vision: Vision | None = None


def _log_path() -> Path:
    return Path(
        os.environ.get(
            "GENIE_LOG", str(Path.home() / ".cache" / "linker-genie" / "turns.sqlite")
        )
    )


def turn_log() -> TurnLog:
    global _log
    with _log_lock:
        if _log is None:
            _log = TurnLog(_log_path())
        return _log


def ability_client() -> AbilityClient:
    global _client
    if _client is None:
        # No service token, ever: the only identity is the customer's own
        # short-lived token, passed per call (linker_genie.abilities).
        _client = AbilityClient(_wp_url(), publication=current())
    return _client


def _wp_url() -> str:
    return os.environ.get("GENIE_WP_URL", "http://127.0.0.1")


def page_reader() -> page.PageReader:
    """The pages of the site this service serves (page.py, #234)."""
    global _pages
    if _pages is None:
        _pages = page.PageReader(_wp_url(), publication=current())
    return _pages


def vision() -> Vision | None:
    """deepseek-flash reading the customer's images (vision.py, #236), with the chat
    model's own key, address and name; None when no key is configured."""
    global _vision
    if _vision is None:
        access = deepseek_access()
        if access.key:
            _vision = Vision(access.key, access.base_url, model_name())
    return _vision


def store_vocabulary() -> StoreVocabulary:
    """The native Store API cache; each caller supplies its own turn permission."""
    global _vocabulary
    if _vocabulary is None:
        _vocabulary = StoreVocabulary(_wp_url(), publication=current())
    return _vocabulary


def understander() -> Understander:
    """Product words from the site's Store API, Jev on OpenRouter, the customer's
    page read from the site, and their files read by deepseek-flash (understand.py)."""
    global _understander
    if _understander is None:
        _understander = Understander(
            store_vocabulary().get,
            jev.from_env(),
            pages=page_reader().read,
            see=vision(),
            publication=current(),
        )
    return _understander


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


@app.post("/api/genie/chat")
async def chat_stream(request: Request) -> StreamingResponse:
    return await chat(
        request,
        client=ability_client(),
        authority=getattr(request.app.state, "publication", None) or current(),
        callbacks=request.app.state.callbacks,
        ledger=turn_log,
        vocabulary=store_vocabulary(),
        vision=vision,
    )


@app.get("/health/rag")
@app.get("/genie/health/rag")
def rag_health() -> dict[str, Any]:
    try:
        return SEARCH.rag_health()
    except (OSError, sqlite3.Error, RuntimeError, ValueError) as error:
        logger.error("genie.rag_probe_failed cause=%s", type(error).__name__)
        raise HTTPException(503, detail="rag_unavailable") from None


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
    with hold(request.headers.get("x-linker-resource-subject", "")):
        return _assistant_turn(body, request)


def _assistant_turn(body: TurnRequest, request: Request) -> StreamingResponse:
    authority = getattr(request.app.state, "publication", None) or current()
    snapshot = _start_permission(body, authority)
    return StreamingResponse(
        _execute_turn(body, request, authority, snapshot),
        media_type="text/event-stream",
        headers={"Cache-Control": "no-cache"},
    )


@contextmanager
def _publication_errors() -> Iterator[None]:
    try:
        yield
    except PublicationChanged as error:
        logger.warning("publication changed during turn")
        raise HTTPException(status_code=409, detail="publication_changed") from error
    except PublicationUnavailable as error:
        logger.warning("publication authority unavailable")
        raise HTTPException(
            status_code=503, detail="publication_unavailable"
        ) from error


def _start_permission(body: TurnRequest, authority: PublicationClient) -> Snapshot:
    with _publication_errors():
        snapshot = authority.snapshot()
        snapshot.require_products(list(product_ids(body.page_context.model_dump())))
    return snapshot


def _execute_turn(
    body: TurnRequest,
    request: Request,
    authority: PublicationClient,
    snapshot: Snapshot,
    on_stage: timing.Stage | None = None,
) -> Iterator[str]:
    clean = body.model_copy(
        update={"messages": [m for m in body.messages if m.role == "user"]}
    )
    with _publication_errors():
        events = _compute_turn(clean, request, snapshot, on_stage)
        authority.validate(snapshot)
    return events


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
    authority = getattr(request.app.state, "publication", None) or current()
    try:
        created = jobs.begin(slot, body.conversation_id, subject, "waiting")
    except (OSError, sqlite3.Error) as error:
        raise WorkError("storage") from error

    if body.user.logged_in and body.user.context:
        request.state.current_user_context = lambda token: jobs.user_context(
            slot, subject, token
        )

    def execute() -> None:
        try:
            snapshot = _start_permission(body, authority)
            stream = "".join(
                _execute_turn(
                    body,
                    request,
                    authority,
                    snapshot,
                    lambda value: jobs.stage(slot, value),
                )
            )
            if not jobs.finish(slot, stream):
                turn_log().forget(body.conversation_id)
        except HTTPException as error:
            jobs.fail(slot, error.status_code, str(error.detail), str(error.detail))
        except (BudgetError, WorkError) as error:
            jobs.fail(slot, error.status, str(error), str(error))
        except Exception:
            logger.exception("background Genie turn failed")
            jobs.fail(slot, 503, "genie_turn_failed", "genie_turn_failed")
        finally:
            slots.release(slot)

    try:
        request.app.state.turn_workers.submit(jobs, slot, subject, first_stage, execute)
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
def knowledge_loaded() -> dict[str, object]:
    """Actually open the current release; workers acknowledge this process's version."""
    return SEARCH.loaded()


def _compute_turn(
    body: TurnRequest,
    request: Request,
    original_permission: Snapshot,
    on_stage: timing.Stage | None = None,
) -> Iterator[str]:
    """One conversation turn, grounded and hydrated, as SSE."""
    started = time.monotonic()
    # The turn's passive phase timings (#336, timing.py): measurement only, no
    # decision reads them.
    clock = timing.Timing(on_stage)
    # A start row before any wait: a model hang or a killed process leaves it
    # behind, so the unfinished turns the p95 tail must not silently omit are
    # countable (TurnLog.start; ops/turn_latency.py reports them).
    start_token = turn_log().start(body.conversation_id, body.locale)
    abilities = ability_client().for_turn(
        original_permission, getattr(request.state, "current_user_context", None)
    )
    prepare = getattr(request.app.state, "prepare", None)
    try:
        with timing.phase(clock, timing.UNDERSTAND):
            prepared: Prepared = (
                prepare(body)
                if prepare is not None
                else understander().prepare(
                    body,
                    abilities,
                    get_vocabulary=lambda: store_vocabulary().get(original_permission),
                    permission=original_permission,
                    on_stage=on_stage,
                )
            )
    except PublicationChanged as error:
        _record_incomplete_turn(body, None, clock, start_token, f"publication: {error}")
        raise
    body = without_upload_footer(body)
    if prepared.timing is not None:
        clock.adopt(prepared.timing)
    # Which earlier turns of this conversation offered the team's contact, newest
    # first: one per customer message is all the repeat rule can look back on.
    offers = turn_log().offers(
        body.conversation_id, sum(1 for m in body.messages if m.role == "user")
    )
    # The cards' price lookups end LOOKUP_DEADLINE s after the turn began, so the
    # turn stays inside the shell's timeout (prices.py).
    commerce = getattr(request.app.state, "commerce", None) or commerce_lookup(
        abilities, body, started + LOOKUP_DEADLINE
    )
    try:
        result, service_block = _answer(
            body,
            prepared,
            request,
            commerce,
            clock,
            abilities=abilities,
            publication=original_permission,
        )
    except Exception as error:  # noqa: BLE001 - logged, then re-raised
        _record_incomplete_turn(
            body, prepared, clock, start_token, f"internal: {error}"
        )
        raise
    if result.retried and result.attempts > 1:
        prepared.log["retried"] = list(result.retried)
    if result.price_failures:
        # A card whose price line could not be read shows none; the cause is
        # logged with the turn, never swallowed (prices.fill).
        prepared.log["price_failures"] = list(result.price_failures)
    shipped = result.output.model_dump()
    for block in shipped["blocks"]:
        if block["type"] == "cards":
            block["quantities"] = {
                pid: prepared.card_quantities.get(pid, 1)
                for pid in block["product_ids"]
            }
        elif block.get("name") in ("add_to_draft", "save_solution"):
            args = block["args"]
            pid = args.get("product_id")
            if type(pid) is int:
                args["quantity"] = prepared.card_quantities.get(pid, 1)
    if any(
        call.get("name") == planning.NAME and call.get("ok") is True
        for call in result.facts.tool_calls
    ):
        planning.add_source_card(
            shipped,
            body.planning_context,
            body.page_context,
            last_customer_message(body),
            prepared.route.name,
        )
    offer = None
    if service_block is not None:
        # A parts list's card (#251): code's block, never the model's. The inquiry
        # and contact cards are the model turns' shapes and do not apply here; the
        # customer can ask for either in a later turn.
        shipped["blocks"].append(service_block)
    else:
        # The inquiry confirmation card (#250): the model may ask for it, and an
        # explicit "send an inquiry" adds the action when the model did not
        # (inquiry.decide). Only the card's Send button writes the inquiry.
        if inquiry.decide(last_customer_message(body), shipped["blocks"]):
            shipped["blocks"].append(
                {"type": "action", "name": inquiry.ACTION, "args": {}}
            )
            prepared.log["inquiry"] = True
        offer = contact.decide(prepared.route, prepared.reading, body.messages, offers)
        if offer is not None:
            # The offer follows the answer; the model never writes it (contact.py).
            shipped["blocks"].append(offer.block().model_dump())
            problems = ground.shipped(shipped, prepared.route, offer.reason)
            if problems:
                # The service's own mistake: the answer ships without the card.
                shipped["blocks"] = [
                    b for b in shipped["blocks"] if b.get("type") != "contact"
                ]
                prepared.log["contact_failures"] = problems
                offer = None
            else:
                prepared.log["contact"] = offer.reason
    # A request for a person, a parts list, a short-code clarification, a scripted
    # sentence, the Roof detail step's sentence, and a simple stock status are
    # answered by the service alone: no model ran (model-routing audits read
    # provider/model). The four model channels are unchanged; these routes are
    # sentences, not channels.
    if on_stage is not None:
        on_stage("verifying_answer")
    try:
        _check_shipped_publication(shipped, result.facts, original_permission)
    except PublicationChanged as error:
        _record_incomplete_turn(
            body, prepared, clock, start_token, f"publication: {error}"
        )
        raise
    code_made = prepared.route.name in (
        "card_selection",
        "person",
        "parts",
        "clarify",
        "scripted",
        "roof",
    ) or (simple_stock(prepared.route) and result.attempts == 0)
    code_made = code_made or prepared.log.get("prepared_answer") is True
    code_made = code_made or prepared.log.get("saved_material_answer") is True
    with timing.phase(clock, timing.LOG):
        turn_id = turn_log().record(
            conversation_id=body.conversation_id,
            locale=body.locale,
            grounded=result.grounded,
            failures=result.failures,
            fallback=result.fallback,
            # A request for a person is answered by the service alone: no model ran.
            provider="service" if code_made else provider_name(),
            # "none": no model wrote this turn (model-routing audits read the field).
            model="none" if code_made else model_name(),
            tool_calls=result.facts.tool_calls,
            output=shipped,
            question=last_customer_message(body),
            page=body.page_context.model_dump(),
            understanding=prepared.log,
            approved=body.user.partner,
            contact=offer.reason if offer is not None else None,
            # Phases only: `total` and the first-event mark belong to the served
            # stream, written by _sse when it ends (a turn that never streams
            # stays partial and counts as incomplete, not as a fast turn).
            timing=clock.as_log(complete=False),
        )
        turn_log().finish(start_token)
    return _sse(result, shipped, turn_id, prepared, clock)


def _check_shipped_publication(
    shipped: dict[str, Any], facts: TurnFacts, permission: Snapshot
) -> None:
    # Keep the computed facts/citations bound to their original input set. The
    # outer handler freshly validates this same S0 immediately before SSE release.
    permission.require_products(list(product_ids(shipped)))
    permission.require_urls(list(document_urls(shipped)))
    # Stored citations carry content identity. A historical same-URL link cannot
    # silently point its old page references at newly replaced bytes.
    for block in shipped["blocks"]:
        if block.get("type") != "document" or not block.get("url"):
            continue
        url = block["url"].split("#")[0]
        cited = facts.documents.get(block["ref"])
        evidence = cited.evidence if cited is not None else None
        if evidence is not None:
            document = permission.documents.get(evidence.document_id)
            owner = permission.canonical(evidence.product_id)
            if (
                document is None
                or owner not in document["product_ids"]
                or document["document_revision"] != evidence.document_revision
                or url not in [document["url"], *document.get("aliases", [])]
            ):
                raise PublicationChanged("cited document association changed")
            block["evidence_product_id"] = owner
            block["document_id"] = evidence.document_id
            block["document_revision"] = evidence.document_revision
            continue
        if block["ref"].startswith("compat.document."):
            block["url"] = None
            continue
        document = next(
            (
                d
                for d in permission.documents.values()
                if url in [d["url"], *d.get("aliases", [])]
            ),
            None,
        )
        if document is not None:
            block["document_id"] = document["document_id"]
            block["document_revision"] = document["document_revision"]


def _record_incomplete_turn(
    body: TurnRequest,
    prepared: Prepared | None,
    clock: timing.Timing,
    start_token: int,
    failure: str,
) -> None:
    with timing.phase(clock, timing.LOG):
        turn_log().record(
            conversation_id=body.conversation_id,
            locale=body.locale,
            grounded=False,
            failures=(failure,),
            fallback=True,
            provider=provider_name(),
            model=model_name(),
            tool_calls=[],
            output={},
            question=last_customer_message(body),
            page=body.page_context.model_dump(),
            understanding=prepared.log if prepared is not None else None,
            approved=body.user.partner,
            # No stream will run: the record stays partial (no total) and is
            # reported as incomplete, never as a fast turn.
            timing=clock.as_log(complete=False),
        )
        turn_log().finish(start_token)


@app.post("/turn/{turn_id}/vote")
@app.post("/assistant/turn/{turn_id}/vote")
def turn_vote(turn_id: int, body: VoteRequest) -> dict[str, bool]:
    """Store the customer's vote on one logged turn."""
    if not turn_log().vote(turn_id, body.vote):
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
def forget(conversation_id: str) -> dict[str, int]:
    """The customer deleted the conversation, or Retention did: the reading text of
    its files leaves the turn log too (log.TurnLog.forget, #236)."""
    if os.environ.get("LINKER_GENIE_WORK_PATH"):
        Jobs(configured_slots()).forget(conversation_id)
    return {"purged": turn_log().forget(conversation_id)}


@app.post("/pages/invalidate")
def invalidate_pages(body: PageInvalidate) -> dict[str, int]:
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
    forgotten = page_reader().invalidate(body.paths)
    logger.info(
        "page cache: forgot %d entries for %d paths", forgotten, len(body.paths)
    )
    return {"forgotten": forgotten}


def _answer(
    body: TurnRequest,
    prepared: Prepared,
    request: Request,
    commerce: Lookup,
    clock: timing.Timing | None = None,
    *,
    abilities: Abilities,
    publication: Snapshot | None = None,
) -> tuple[TurnResult, dict[str, object] | None]:
    """The turn's answer: the model's; the service's own for a request for a person
    (contact.answer; #243); a short-code clarification (route.answer); a scripted
    sentence (route.answer); the Roof detail step's sentence and configurator
    action (#497); or the parts list's (parts.answer; #251). With a service
    block, no model runs and none can claim it sent anything."""
    # A person request and a parts list are written by the service. Their
    # sentences follow the question, the same rule as a model answer.
    language = turn_language(body)
    if (
        prepared.reading is not None
        and prepared.reading.saved_panel_rating_question is not None
        and prepared.reading.saved_panel_rating_question >= 0.5
        and prepared.route.name
        in {"model", "planning_project", "sizing", "documents", "products"}
    ):
        answer = planning.saved_panel_rating_answer(
            body.planning_context, body.page_context, language
        )
        if answer is not None:
            _, facts = planning.record(body.planning_context, body.page_context)
            return TurnResult(
                output=TurnOutput(language=language, blocks=[TextBlock(text=answer)]),
                facts=facts,
                grounded=True,
                failures=(),
                fallback=False,
                attempts=0,
            ), None
    if (
        prepared.reading is not None
        and prepared.reading.saved_panel_count_question is not None
        and prepared.reading.saved_panel_count_question >= 0.5
        and prepared.route.name
        in {"model", "planning_project", "sizing", "documents", "products"}
    ):
        saved_count = planning.saved_panel_count(
            body.planning_context, body.page_context
        )
        if saved_count is not None:
            count, basis = saved_count
            if count is None:
                text = (
                    "Im gespeicherten Bericht ist die Leistung je Modul angegeben. Die Modulanzahl ist offen."
                    if language == "de"
                    else "Your saved report records the power per panel. The panel count is unknown."
                )
            elif basis == "declared":
                text = (
                    f"Im gespeicherten Bericht haben Sie {count} PV-{'Modul' if count == 1 else 'Module'} angegeben."
                    if language == "de"
                    else f"You entered {count} solar {'panel' if count == 1 else 'panels'} in the saved report."
                )
            elif language == "de":
                text = f"Die Dachbelegung im gespeicherten Bericht enthält {count} PV-{'Modul' if count == 1 else 'Module'}."
            else:
                text = f"The roof layout in your saved report contains {count} solar {'panel' if count == 1 else 'panels'}."
            _, facts = planning.record(body.planning_context, body.page_context)
            return TurnResult(
                output=TurnOutput(language=language, blocks=[TextBlock(text=text)]),
                facts=facts,
                grounded=True,
                failures=(),
                fallback=False,
                attempts=0,
            ), None
    if prepared.route.name == "card_selection":
        ids = list(prepared.card_quantities)
        text = (
            "Fügen Sie das Modell über die Produktkarte hinzu. Die Menge können Sie im Lösungsentwurf ändern."
            if language == "de"
            else "Add the model using the product card. You can change the quantity in your solution draft."
        )
        if not any(prepared.card_quantities.values()):
            if len(ids) > 1:
                text = (
                    "Welches Modell meinen Sie und wie viele Stück möchten Sie?"
                    if language == "de"
                    else "Which model do you mean, and how many units would you like?"
                )
            else:
                text = (
                    "Wie viele Stück möchten Sie?"
                    if language == "de"
                    else "How many units would you like?"
                )
        output = TurnOutput(
            language=language,
            blocks=[TextBlock(text=text), CardsBlock(product_ids=ids)],
        )
        output, facts, selection_price_failures = fill(output, TurnFacts(), commerce)
        return TurnResult(
            output=output,
            facts=facts,
            grounded=True,
            failures=(),
            fallback=False,
            attempts=0,
            price_failures=tuple(selection_price_failures),
        ), None
    if "verified saved protection explanation" in prepared.route.reasons:
        answer = planning.protection_answer(
            body.planning_context, body.page_context, language
        )
        _, saved_facts = planning.record(body.planning_context, body.page_context)
        prepared.log["saved_protection_answer"] = True
        return (
            TurnResult(
                output=TurnOutput(language=language, blocks=[TextBlock(text=answer)]),
                facts=saved_facts,
                grounded=True,
                failures=(),
                fallback=False,
                attempts=0,
            ),
            None,
        )
    if "verified saved material explanation" in prepared.route.reasons:
        material_answer = planning.material_answer(
            body.planning_context, body.page_context, language
        )
        _, facts = planning.record(body.planning_context, body.page_context)
        prepared.log["saved_material_answer"] = True
        return (
            TurnResult(
                output=TurnOutput(
                    language=language, blocks=[TextBlock(text=material_answer)]
                ),
                facts=facts,
                grounded=True,
                failures=(),
                fallback=False,
                attempts=0,
            ),
            None,
        )
    if prepared.route.name == "person":
        return (
            TurnResult(
                output=TurnOutput(language=language, blocks=[contact.answer(language)]),
                facts=TurnFacts(),
                grounded=True,
                failures=(),
                fallback=False,
                attempts=0,
            ),
            None,
        )
    if prepared.route.name == "clarify" and prepared.route.answer:
        # The question is fixed in route.py. No tool call ran, and the model
        # does not invent one. A clarification asks which model the customer
        # means; finish does not add the application ask, because those chips
        # cannot answer it (#394). Price lookup and inquiry send are untouched.
        clarified = finish(
            TurnOutput(
                language=language,
                blocks=[TextBlock(text=prepared.route.answer)],
            ),
            TurnFacts(),
            prepared.route,
        )
        return (
            TurnResult(
                output=clarified,
                facts=TurnFacts(),
                grounded=True,
                failures=(),
                fallback=False,
                attempts=0,
            ),
            None,
        )
    if prepared.route.name == "scripted" and prepared.route.answer:
        # The sentence is fixed in template.SCRIPTED. No tool call ran, and the
        # model does not add a working-day promise, a mailbox or a size-hint.
        scripted = finish(
            TurnOutput(
                language=language,
                blocks=[TextBlock(text=prepared.route.answer)],
            ),
            TurnFacts(),
            prepared.route,
        )
        return (
            TurnResult(
                output=scripted,
                facts=TurnFacts(),
                grounded=True,
                failures=(),
                fallback=False,
                attempts=0,
            ),
            None,
        )
    if prepared.route.name == "roof" and prepared.route.answer:
        # The sentence is fixed in template.ROOF (#497). size-hint ran with the
        # route, so the action's URL is the site's; no model ran and no figure
        # can be invented. A failed size-hint is an ability failure like any
        # other route call: the degraded sentence, never a clean turn whose
        # action silently lost its URL.
        roof_failures = [
            from_log(entry) for entry in prepared.log.get("call_failures", ())
        ]
        if roof_failures:
            # A 4xx ability answer carries no fatal class; this route cannot
            # answer without its one tool, so it is an ability failure here.
            return (
                TurnResult(
                    output=fallback(
                        prepared.facts,
                        language,
                        prepared.route,
                        failure_class=fatal_class(roof_failures) or "ability",
                    ),
                    facts=prepared.facts,
                    grounded=False,
                    failures=tuple(item.text for item in roof_failures),
                    fallback=True,
                    attempts=0,
                ),
                None,
            )
        return (
            TurnResult(
                output=roof_answer(prepared.route.answer, prepared.facts, language),
                facts=prepared.facts,
                grounded=True,
                failures=(),
                fallback=False,
                attempts=0,
            ),
            None,
        )
    if prepared.parts_list is not None:
        output, block = parts.answer(prepared.parts_list, language)
        return (
            TurnResult(
                output=output,
                facts=TurnFacts(),
                grounded=True,
                failures=(),
                fallback=False,
                attempts=0,
            ),
            block.model_dump(),
        )
    # A stock status is the page's sentence (#415). The model handed the same
    # question to the team, and grounding then refused it. One shared flag is
    # that sentence. Differing flags name both. No named product asks which
    # one. Delivery in the same message is the team sentence beside the stock.
    if simple_stock(prepared.route):
        sentence = team_sentence(prepared.facts) if prepared.route.delivery else None
        missing_delivery = prepared.route.delivery and sentence is None
        failures = ("delivery not handed to the team",) if missing_delivery else ()
        product_calls = [
            call
            for call in prepared.route.calls
            if not call.ability.endswith("handoff-team")
        ]
        if prepared.route.answer and not product_calls:
            blocks: list[Block] = [TextBlock(text=prepared.route.answer)]
            if sentence is not None:
                blocks.append(HandoffBlock(summary=sentence))
            return (
                TurnResult(
                    output=TurnOutput(language=language, blocks=blocks),
                    facts=prepared.facts,
                    grounded=not missing_delivery,
                    failures=failures,
                    fallback=False,
                    attempts=0,
                ),
                None,
            )
        answered = stock_answer(prepared.facts, language, handoff=sentence)
        if answered is not None:
            filled, facts, price_failures = fill(answered, prepared.facts, commerce)
            return (
                TurnResult(
                    output=filled,
                    facts=facts,
                    grounded=not missing_delivery,
                    failures=failures,
                    fallback=False,
                    attempts=0,
                    price_failures=tuple(price_failures),
                ),
                None,
            )
        return (
            TurnResult(
                output=fallback(prepared.facts, language, prepared.route),
                facts=prepared.facts,
                grounded=False,
                failures=("stock status unavailable",),
                fallback=True,
                attempts=0,
            ),
            None,
        )
    generate = getattr(request.app.state, "generate", None) or make_generate(
        abilities,
        prepared=prepared,
        pages=page_reader().read,
        clock=clock,
        publication=publication,
    )
    catalog = prepared.page_parameter or (
        prepared_answer(
            prepared.facts,
            prepared.route,
            language,
            question=last_customer_message(body),
            page_product_id=body.page_context.product_id,
        )
        if not prepared.attachments
        and (
            len(body.messages) == 1
            or (prepared.route.name == "pairing" and prepared.route.catalog_only)
        )
        else None
    )

    def write_turn(
        message: TurnRequest, retry: str | None
    ) -> tuple[TurnOutput, TurnFacts]:
        if catalog is not None and retry is None:
            prepared.log["prepared_answer"] = True
            return catalog, TurnFacts()
        prepared.log.pop("prepared_answer", None)
        return generate(message, retry)

    # The same list the model tools append to during `generate` (inside
    # `run`). A tuple taken here would miss a search-products 500 the model
    # hit, and the later handoff would ship (#410).
    recorded = _recorded_call_failures(prepared)
    try:
        result = run(
            body,
            write_turn,
            prepared.route,
            prepared.facts,
            commerce,
            clock,
            call_failures=recorded,
        )
    finally:
        # A turn with no tool failure does not grow an empty key, including
        # when `run` raises before it returns.
        if not recorded:
            prepared.log.pop("call_failures", None)
    return result, None


def _recorded_call_failures(prepared: Prepared) -> list[object]:
    """The live `call_failures` list, created when the route recorded none.

    A note is `{text, kind?}` (`failure.note`). An older row is a string.
    Model tools append to this same list during `generate` (#410).
    """
    logged = prepared.log.get("call_failures")
    recorded: list[object] = []
    if isinstance(logged, list):
        recorded = [item for item in logged if is_row(item)]
    prepared.log["call_failures"] = recorded
    return recorded


def _sse(
    result: TurnResult,
    shipped: dict[str, object],
    turn_id: int,
    prepared: Prepared,
    clock: timing.Timing,
) -> Iterator[str]:
    # The generator's first step is the earliest the response path can mark the
    # first SSE event (#336); the meta event is built here, so it can carry it.
    clock.mark_first_event()
    meta = {
        "turn_id": turn_id,
        "accepts_previous_card_quantities": True,
        "grounded": result.grounded,
        "fallback": result.fallback,
        "attempts": result.attempts,
        "failures": list(result.failures),
        "language": result.output.language,
        # The understanding layer's decision, so a degraded turn is visible to
        # whatever reads the stream (Jev unavailable → route "model").
        "route": prepared.route.name,
        "intent": (prepared.log.get("jev") or {}).get("intent"),
        "jev_error": prepared.log.get("jev_error"),
        # The turn's passive phase timings (#336, timing.py): a deliberate
        # additive surface — the #336B baseline harness reads each question's
        # per-turn timing from here (no VPS log access needed), and the shell
        # ignores fields it does not know. `total` here is the wall clock to
        # this first event; the log's row gets its complete record at stream end.
        "timing": clock.as_log(),
    }
    try:
        yield _event("meta", meta)
        # This turn's files (#236): what the shell shows for each, and the reading
        # the proxy keeps with the conversation (and takes out of the stream it
        # stores).
        for card in prepared.cards:
            yield _event("attachment", card)
        for reading in prepared.readings:
            yield _event("reading", reading.model_dump())
        blocks = shipped.get("blocks")
        for block in blocks if isinstance(blocks, list) else []:
            yield _event("block", block)
        yield _event("done", {"ok": True})
    finally:
        # The stream ended — `done`, or the customer went away and the generator
        # is closed early: the row's timing is completed with the turn's true
        # wall clock, the wait the customer experienced (a passive second write,
        # one UPDATE of the same row; #336). Measurement never breaks the
        # stream, so a failed write is logged and let go.
        try:
            turn_log().set_timing(turn_id, clock.as_log())
        except Exception:  # noqa: BLE001 - passive by contract (timing.py)
            logger.warning("genie timing record could not be completed", exc_info=True)


def _event(name: str, payload: object) -> str:
    return f"event: {name}\ndata: {json.dumps(payload, ensure_ascii=False)}\n\n"


@app.post("/inquiries/assess")
async def assess_inquiry(body: AssessmentInput) -> dict[str, object]:
    """Authenticated shell background jobs only; never a browser submit call."""
    if os.environ.get("LINKER_GENIE_ASSESS_DETERMINISTIC") == "1":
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
