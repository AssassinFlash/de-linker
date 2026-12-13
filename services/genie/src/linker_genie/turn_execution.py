"""Validate, compute, log and stream one private turn, inline or on a worker."""

from __future__ import annotations

import json
import logging
import time
from collections.abc import Callable, Iterator
from contextlib import contextmanager
from functools import partial
from typing import Any

from fastapi import HTTPException

from linker_genie import contact, ground, inquiry, planning, timing
from linker_genie.agent import make_generate, model_name, provider_name
from linker_genie.conversation import last_customer_message, without_upload_footer
from linker_genie.cycle import Generate, TurnResult
from linker_genie.facts import TurnFacts
from linker_genie.jobs import TurnForgotten
from linker_genie.log import TurnLog
from linker_genie.prices import LOOKUP_DEADLINE, commerce_lookup
from linker_genie.publication import (
    PublicationChanged,
    PublicationUnavailable,
    Snapshot,
    document_urls,
    product_ids,
)
from linker_genie.runtime import Runtime
from linker_genie.schema import TurnOutput, TurnRequest
from linker_genie.turn_answers import answer
from linker_genie.understand import Prepared

logger = logging.getLogger(__name__)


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


def execute(
    body: TurnRequest,
    runtime: Runtime,
    on_stage: timing.Stage | None = None,
    renew: Callable[[str], str] | None = None,
) -> Iterator[str]:
    """Read permission after admission, then recheck the same snapshot before release."""
    authority = runtime.current()
    with _publication_errors():
        snapshot = authority.snapshot()
        snapshot.require_products(list(product_ids(body.page_context.model_dump())))
        clean = body.model_copy(
            update={"messages": [m for m in body.messages if m.role == "user"]}
        )
        events = _compute_turn(clean, runtime, snapshot, renew, on_stage)
        authority.validate(snapshot)
        # No attachment events may repopulate a deleted WordPress thread.
        if runtime.turn_log().forgotten(body.conversation_id):
            raise TurnForgotten()
    return events


def _compute_turn(
    body: TurnRequest,
    runtime: Runtime,
    original_permission: Snapshot,
    renew: Callable[[str], str] | None,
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
    ledger = runtime.turn_log()
    if ledger.forgotten(body.conversation_id):
        raise TurnForgotten()
    start_token = ledger.start(body.conversation_id, body.locale)
    prepared: Prepared | None = None
    used_model = False
    abilities = runtime.ability_client().for_turn(original_permission, renew)
    prepare = getattr(runtime.state, "prepare", None)
    try:
        with timing.phase(clock, timing.UNDERSTAND):
            prepared = (
                prepare(body)
                if prepare is not None
                else runtime.understander().prepare(
                    body,
                    abilities,
                    get_vocabulary=lambda: runtime.store_vocabulary().get(
                        original_permission
                    ),
                    permission=original_permission,
                    on_stage=on_stage,
                )
            )
        body = without_upload_footer(body)
        if prepared.timing is not None:
            clock.adopt(prepared.timing)
        # Which earlier turns of this conversation offered the team's contact, newest
        # first: one per customer message is all the repeat rule can look back on.
        offers = ledger.offers(
            body.conversation_id, sum(1 for m in body.messages if m.role == "user")
        )
        # The cards' price lookups end LOOKUP_DEADLINE s after the turn began, so the
        # turn stays inside the shell's timeout (prices.py).
        commerce = getattr(runtime.state, "commerce", None) or commerce_lookup(
            abilities, body, started + LOOKUP_DEADLINE
        )
        generate: Generate | None = getattr(runtime.state, "generate", None)

        def write(
            message: TurnRequest, retry: str | None
        ) -> tuple[TurnOutput, TurnFacts]:
            nonlocal generate, used_model
            used_model = True
            if generate is None:
                generate = make_generate(
                    abilities,
                    prepared=prepared,
                    pages=runtime.page_reader().read,
                    search=partial(
                        runtime.search().search, snapshot=original_permission
                    ),
                    clock=clock,
                    publication=original_permission,
                )
            return generate(message, retry)

        result, service_block = answer(body, prepared, write, commerce, clock)
        shipped, offer = _ship(body, prepared, result, service_block, offers)
        if on_stage is not None:
            on_stage("verifying_answer")
        check_shipped_publication(shipped, result.facts, original_permission)
    except TurnForgotten:
        # Never recreate a record with the discarded conversation's readings.
        ledger.finish(start_token)
        raise
    except Exception as error:
        kind = (
            "publication" if isinstance(error, PublicationUnavailable) else "internal"
        )
        _record_incomplete_turn(
            ledger, body, prepared, clock, start_token, f"{kind}: {error}", used_model
        )
        raise
    with timing.phase(clock, timing.LOG):
        turn_id = ledger.record(
            conversation_id=body.conversation_id,
            locale=body.locale,
            grounded=result.grounded,
            failures=result.failures,
            fallback=result.fallback,
            # A catalog answer can pass through grounding without dispatching a model.
            provider=provider_name() if used_model else "service",
            model=model_name() if used_model else "none",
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
        ledger.finish(start_token)
    files = bool(prepared.cards or prepared.readings or body.readings)
    return _sse(
        ledger,
        result,
        shipped,
        turn_id,
        prepared,
        clock,
        body.conversation_id if files else None,
    )


def _ship(
    body: TurnRequest,
    prepared: Prepared,
    result: TurnResult,
    service_block: dict[str, object] | None,
    offers: list[bool],
) -> tuple[dict[str, Any], contact.Offer | None]:
    """Add service-owned quantities, sources and confirmation cards exactly once."""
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
    return shipped, offer


def check_shipped_publication(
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
    ledger: TurnLog,
    body: TurnRequest,
    prepared: Prepared | None,
    clock: timing.Timing,
    start_token: int,
    failure: str,
    used_model: bool,
) -> None:
    with timing.phase(clock, timing.LOG):
        ledger.record(
            conversation_id=body.conversation_id,
            locale=body.locale,
            grounded=False,
            failures=(failure,),
            fallback=True,
            provider=provider_name() if used_model else "service",
            model=model_name() if used_model else "none",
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
        ledger.finish(start_token)


def _answer_events(
    prepared: Prepared, shipped: dict[str, object]
) -> Iterator[tuple[str, object]]:
    # The shell displays the cards. Its proxy keeps readings with the
    # conversation and strips those events from the archived stream.
    for card in prepared.cards:
        yield "attachment", card
    for reading in prepared.readings:
        yield "reading", reading.model_dump()
    blocks = shipped.get("blocks")
    for block in blocks if isinstance(blocks, list) else []:
        yield "block", block
    yield "done", {"ok": True}


def _sse(
    ledger: TurnLog,
    result: TurnResult,
    shipped: dict[str, object],
    turn_id: int,
    prepared: Prepared,
    clock: timing.Timing,
    attachment_conversation: str | None,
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
        for event, payload in _answer_events(prepared, shipped):
            # A slow reader may pause between frames while the customer
            # deletes the conversation. Do not emit any further file data.
            if attachment_conversation is not None and ledger.forgotten(
                attachment_conversation
            ):
                return
            yield _event(event, payload)
    finally:
        # The stream ended — `done`, or the customer went away and the generator
        # is closed early: the row's timing is completed with the turn's true
        # wall clock, the wait the customer experienced (a passive second write,
        # one UPDATE of the same row; #336). Measurement never breaks the
        # stream, so a failed write is logged and let go.
        try:
            ledger.set_timing(turn_id, clock.as_log())
        except Exception:  # noqa: BLE001 - passive by contract (timing.py)
            logger.warning("genie timing record could not be completed", exc_info=True)


def _event(name: str, payload: object) -> str:
    return f"event: {name}\ndata: {json.dumps(payload, ensure_ascii=False)}\n\n"
