"""Combine turn evidence and page context while retaining the required calls."""

from __future__ import annotations

import re
from dataclasses import replace
from typing import Any

from linker_genie import page as page_tool
from linker_genie import planning as planning_tool
from linker_genie import solution as solution_tool
from linker_genie.routing.catalog_criteria import (
    BATTERIES,
    INVERTERS,
    PAIRING_WORDS,
    catalog_request,
)
from linker_genie.routing.contract import DOCUMENTS_SPARE, Call, Route, Subject
from linker_genie.routing.customer_service import service
from linker_genie.routing.documents import notes_after_calls
from linker_genie.routing.model_guidance import hint_with_models
from linker_genie.schema import PageContext
from linker_genie.stock import asks_delivery
from linker_genie.tools import MAX_TOOL_CALLS, READ_PAGE

# Pairings of a solution draft checked at most: two of the four calls, so a draft of
# an inverter and two battery types is checked whole beside the page read.
DRAFT_PAIRS = 2


PAGE_HINT = (
    " The customer asks about the page they are on; its text is here: the page's "
    "opening and the passages nearest the question, with its outline. "
    + page_tool.RULE
    + " A product, document or pairing question about the page's product is still "
    "answered from the product data and the documents. When the page's text is not "
    "available this turn, say that the page could not be read just now; never "
    "guess what it says. Speak to the customer about the page; never mention a "
    "service, a reading, a tool or an id in the text."
)
DRAFT_HINT = (
    " The customer asks about their solution draft: its products are here, and "
    "the pairings of its inverters and batteries have been checked. Name the "
    "products, say which pairs are released, with conditions, and which are not "
    "or unknown; cite the product IDs in refs. An empty draft has no products: "
    "say so and offer to find products. Speak to the customer about their draft; "
    "never mention a service, a reading, a tool or an id in the text."
)
ACCOUNT_HINT = (
    " The customer asks about their account page: it shows their inquiries, which "
    "are here; answer from them. Never mention a service, a reading, a tool or an "
    "id in the text."
)
SOLUTION_HINT = (
    " The customer asks about their saved solution; its figures and its selection "
    "basis are here. " + solution_tool.RULE + " Speak to the customer about their "
    "saved solution; never mention a service, a reading, a tool or an id in the "
    "text."
)
# A question on the design report names the solution in words Jev may not read as
# "about this page": the page type is `other` (the configurator). These words make
# the read deterministic; besides them Jev's about_this_page decides (#234).
# `erdgas`-like false friends are not here; the words are the product's own
# (solution, design report) and the report's metric names.
_BOM_PATTERN = (
    r"bills?[ -]of[ -]materials?|material[ -]lists?|stücklisten?|"
    r"stuecklisten?|materiallisten?|materialaufnahme|"
    r"balance[ -]of[ -]systems?|boms?|bos"
)
_SOLUTION_WORDS = re.compile(
    r"\b(?:solution|solutions|lösung|lösungen|loesung|loesungen|"
    r"design[ -]report|auslegungsbericht|autarkie|autarky|"
    r"self[ -]?sufficien\w*|eigenverbrauch\w*|self[ -]?consumption|"
    rf"jahresertrag|ertrag|erträge|yield|{_BOM_PATTERN})\b",
    re.IGNORECASE,
)
_BOM_WORDS = re.compile(rf"\b(?:{_BOM_PATTERN})\b", re.IGNORECASE)


def with_page(
    route: Route,
    page: PageContext,
    about_page: bool,
    logged_in: bool,
    subject: Subject,
    message: str = "",
    *,
    planning_context: dict[str, Any] | None = None,
) -> Route:
    """The route with the page's content added when the message is about the page.

    Jev's `about_this_page` decides (#234). A signed-in customer's account page is
    their inquiries (inquiry-status); a solution draft is its products and the
    pairings among them; a page that carries a saved solution (#496) is that
    solution (read-solution); any other page is read (read-page). A request for a
    person, a company question, an inquiry status, a clarifying question, a
    scripted sentence or the Roof detail step's sentence reads nothing, and a
    delivery question about a page goes to the team whatever Jev says
    (`stock.asks_delivery`).

    A solution page also reads the solution when the message names it in
    `_SOLUTION_WORDS`: the configurator is `other`, and the entry question of the
    design report's "Ask Genie" is exactly such a question.

    The calls fit the turn's budget in a fixed priority: the route's own calls (the
    subject's get-product among them) first, then the page, then the draft's pairs; a
    documents route leaves one call to the model (`DOCUMENTS_SPARE`). What does not
    fit is dropped, named in the turn log and, for a pair, in the hint.
    """
    if (
        route.name == "scripted"
        and "scripted: weather" in route.reasons
        and planning_tool.saved_result_question(planning_context, page, message)
    ):
        # A verified saved result's weather is historical calculation input.
        # Keep live-weather requests and missing/foreign context on their
        # existing fixed route; the planning tool still owns the actual facts.
        route = Route(
            "model",
            no_cards=True,
            no_handoff=True,
            reasons=(*route.reasons, "matching native saved-result context"),
        )
        about_page = True
    about_page = (
        about_page
        or (
            page.planning_project_id is not None
            and (route.name == "sizing" or _SOLUTION_WORDS.search(message) is not None)
        )
        or (
            page.solution_id is not None and _SOLUTION_WORDS.search(message) is not None
        )
    )
    if not about_page or route.name in (
        "person",
        "service",
        "inquiry",
        "clarify",
        "scripted",
        "roof",
    ):
        return route
    if asks_delivery(message) and not route.stock:
        return service(message, [*route.reasons, "about this page: delivery"])
    added: list[Call] = []
    beyond: list[Call] = []
    hint = PAGE_HINT
    if page.type == "account" and logged_in:
        added.append(Call("linker/inquiry-status", {}))
        hint = ACCOUNT_HINT
    elif page.type == "draft":
        added.append(Call(READ_PAGE, {}))
        if not any(c.ability == "linker/check-compatibility" for c in route.calls):
            pairs = _draft_pairs(page.draft_ids or [], subject)
            added.extend(pairs[:DRAFT_PAIRS])
            beyond = pairs[DRAFT_PAIRS:]
        hint = DRAFT_HINT
    elif page.planning_project_id:
        added.append(Call(planning_tool.NAME, {}))
        hint = planning_tool.RULE
        if route.name == "sizing":
            # Existing projects are read/explained here, not sent to a blank configurator.
            route = Route("planning_project", no_cards=True, no_handoff=True)
    elif page.solution_id:
        # The solution the design report's "Ask Genie" saved and opened with
        # (#496): the ability checks the customer's ownership of the post.
        added.append(Call(solution_tool.NAME, {"solution_id": page.solution_id}))
        hint = SOLUTION_HINT
    elif page.url:
        added.append(Call(READ_PAGE, {}))
    else:
        return route
    room = MAX_TOOL_CALLS - (
        DOCUMENTS_SPARE if route.name in ("documents", "requirements") else 0
    )
    ordered = [*route.calls, *(call for call in added if call not in route.calls)]
    planning_call = next(
        (call for call in ordered if call.ability == planning_tool.NAME), None
    )
    if (
        planning_call is not None
        and page.planning_project_id is not None
        and _BOM_WORDS.search(message) is not None
    ):
        others = [call for call in ordered if call != planning_call]
        calls = tuple([*others[: room - 1], planning_call])
        dropped = (*others[room - 1 :], *beyond)
    else:
        calls, dropped = tuple(ordered[:room]), (*ordered[room:], *beyond)
    unchecked = [
        f"{c.arguments['inverter_id']}+{c.arguments['battery_id']}"
        for c in dropped
        if c.ability == "linker/check-compatibility"
    ]
    if unchecked:
        hint += (
            " Pairs of the draft not checked in this turn (inverter ID + battery ID): "
            + ", ".join(unchecked)
            + "; say that they were not checked yet and offer to check them."
        )
    if any(c.ability == solution_tool.NAME for c in dropped):
        hint += (
            " The saved solution was not read in this turn: say that you could not "
            "read it just now; never guess its figures."
        )
    # A dropped search whose text is the model code was not searched. A family
    # suffix (ETA-G20) is not the code, so dropping only that search leaves the
    # code searched. get-product for one of the model's products also counts.
    # Rebuild the model paragraph so a code the page budget dropped is not
    # still described as searched earlier in the same hint.
    named = notes_after_calls(route.named_models, calls)
    base = hint_with_models(route.hint, route.named_models, named)
    return replace(
        route,
        calls=calls,
        hint=(base + hint).strip(),
        reasons=(*route.reasons, f"about this page: {page.type}"),
        dropped=dropped,
        named_models=named,
        catalog_only=route.name == "pairing"
        and page.type == "product"
        and subject.ids == (page.product_id,)
        and (
            route.catalog_only
            or (
                re.search(r"\b(?:this model|diesem modell)\b", message, re.I)
                is not None
                and catalog_request(message, [], PAIRING_WORDS)
            )
        ),
    )


def _draft_pairs(ids: list[int], subject: Subject) -> list[Call]:
    """check-compatibility for each inverter and battery of the draft, in draft order.

    All pairs are returned; `with_page` checks `DRAFT_PAIRS` of them and names the rest.
    """
    inverters = [pid for pid in ids if subject.device_class.get(pid) in INVERTERS]
    batteries = [pid for pid in ids if subject.device_class.get(pid) in BATTERIES]
    pairs = [
        Call("linker/check-compatibility", {"inverter_id": inv, "battery_id": bat})
        for inv in inverters
        for bat in batteries
    ]
    return pairs
