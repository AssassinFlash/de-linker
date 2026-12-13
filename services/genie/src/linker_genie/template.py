"""Deterministic fallback when structured output or grounding fails twice.

Each answer must satisfy the protocol in `docs/acceptance/protocol.md` §5.

- A guest inquiry turn (`inquiry.login_required` is a fact of this turn):
  the login sentence only. R7's unsigned-out half is "要求登录", not the
  team mailbox, so the template must not hand that turn to the handoff
  sentence even when `handoff-team` also ran.
- With this turn's tool results (products survived the failed attempts):
  the qualified cards plus one ask, cards cited by the text's refs. A
  German turn's text and ask options are German; an English turn's are
  English. The handoff mailbox sentence is not this shape.
- A sizing turn (routing.sizing): one sentence and the configurator action, never a
  stack of cards; the configurator does the sizing (trial question 14,
  docs/research/2026-10-17-knocket/TRIAL.md).
- A document turn with documents found: one sentence and the documents as links,
  before any cards.
- A product clarification (#363, #367, #364): a brand the catalog does not list
  for that model, a model code the catalog does not list, several models in one
  sentence, or a product search that ran and matched nothing. The answer names
  what the catalog says and offers the products or one question. It is not the
  team mailbox. An ability outage that is not a fatal failure (no successful
  search) stays the mailbox or the degraded sentence below.
- With nothing citable (every ability call failed - an outage or a storm -
  or the model produced no product structure twice) and the turn is not a
  fatal failure: the mailbox sentence when handoff-team ran this turn, and
  the degraded declaration only when it did not. The degraded sentence says
  the failure plainly and offers the retry and the team; a German line
  carries no English fragment. The turn's meta carries `fallback: true`
  with the failures for anything that reads the stream programmatically;
  the schema has no separate degradation block.
- A fatal failure this turn (`failure_class` is `model`, `retrieval` or
  `ability`; #410, dossier 2026-10-19 §1.15): the same degraded sentence,
  even when this turn already has cards or documents. Cards and document
  links may stay. The matching-products sentence and the document success
  sentence do not. An ability failure is not the sales mailbox. A request
  for a person is answered before this template (app._answer). Login still
  outranks this.
- A not_released pair check with no released set (`compat.verdict` is
  `not_released`): the check's own condition facts and documents, no cards.
  The service adds no sentence of its own; the conditions are tool data
  (#396).
- A document or chunk ref this turn did not return (`invented_citation`):
  the degraded sentence and no cards (#396). A product id is not this case.
- A tool whose pydantic-ai retry budget is spent (`exhausted`): the degraded
  sentence only, and no cards. The route may already hold product ids; they
  are not shown as a normal match. This is stricter than a fatal failure
  that still has qualified cards (#410). Dossier 2026-10-19 §1.15: the
  recovery path matches the failure (try again, or write to the team),
  which is this sentence.
- A products route whose search qualified nothing: no cards from
  `facts.product_ids`. A search that ran asks once; a search that did not
  run is the outage sentence above.
- A stock-status turn (`route.stock`, #415), after the clarification above
  (an empty successful search stays this turn's, never "No product matched."):
  the page's status sentence and the cards. Mixed statuses name both
  statuses, not one status for every card. No usable status is the degraded
  sentence, not a recommendation. A stock question that also asks about
  delivery adds the team sentence for that part.
"""

from __future__ import annotations

from linker_genie.facts import TurnFacts
from linker_genie.failure import FailureClass
from linker_genie.hydrate import hydrate
from linker_genie.rendering.cards import (
    ask_answer,
    catalog_cards,
    eligible_card_ids,
    search_succeeded,
)
from linker_genie.rendering.catalog import (
    NO_MATCH_DE,
    NO_MATCH_EN,
    clarify_models,
    extreme_fallback,
)
from linker_genie.rendering.documents import document_fallback
from linker_genie.rendering.pairing import checked_pair_fallback, released_pair
from linker_genie.rendering.prepared import stock_answer
from linker_genie.rendering.service import (
    degraded_answer,
    degraded_keeping_findings,
    language_of,
    login_required,
    outage_answer,
    service_fallback,
    team_sentence,
)
from linker_genie.routing.contract import Route
from linker_genie.schema import (
    ActionBlock,
    TextBlock,
    TurnOutput,
)

# The sizing sentence (#233). Functional UI text; wording:
# docs/acceptance/2026-10-17/233/copy-review.md.
SIZING = {
    "en": (
        "The Solution Configurator sizes the battery from your annual "
        "consumption and your PV system."
    ),
    "de": (
        "Der Lösungskonfigurator ermittelt die passende Speichergröße anhand "
        "Ihres Jahresverbrauchs und Ihrer PV-Leistung."
    ),
}


def fallback(
    facts: TurnFacts,
    locale: str,
    route: Route | None = None,
    *,
    exhausted: bool = False,
    failure_class: FailureClass | None = None,
    raised: bool = False,
    invented_citation: bool = False,
    question: str = "",
    page_product_id: int | None = None,
) -> TurnOutput:
    """A protocol-set answer for a turn grounding refused twice, in `locale`.

    `exhausted` is a tool call that spent pydantic-ai's tool retries
    (`cycle._tool_retries_exhausted`). The answer is the degraded sentence,
    not the product template, and the route's ids are not shown.

    `failure_class` is a fatal failure of this turn (`cycle.fatal_class`):
    the model returned 5xx/429/an empty stream, the document index or the
    encoder failed, or an ability returned 5xx or timed out. The customer
    sentence is the degraded sentence even when cards or documents exist.

    `raised` is the last attempt threw (`cycle.run`). `kind_of` may still be
    None. That is not a grounding miss: on a shaped route the answer is the
    degraded sentence, findings kept, not the signed shape. A grounding miss
    leaves `raised` false and still owes the shape.

    `invented_citation` is a document or chunk ref this turn's tools did not
    return (#396). A product id keeps the card fallback. The degraded
    sentence and no cards follow, except a not_released pair: its answer is
    the check's own conditions and documents, built here from the tool
    facts, so no invented ref can reach it.
    """
    language = language_of(locale)
    # The login fact outranks every other shape. A guest Proforma question
    # that also called handoff-team must still ask for a login (R7), not
    # ship the mailbox sentence the handoff tool returned.
    if "inquiry.login_required" in facts.facts:
        return login_required(language)
    # The tool never returned. Product ids the route already collected are
    # not a match, and the matching-products sentence would hide the failure.
    # This stays stricter than a fatal failure that still has qualified cards.
    if exhausted:
        return degraded_answer(language)
    if failure_class is not None:
        # A products search that died must not be printed as a sales
        # handoff (#410). A request for a person never reaches here.
        return degraded_keeping_findings(facts, language, route)
    # A grounding miss on a shaped turn still owes that shape (#394). An
    # exception does not, even when it has no fatal class: the signed sentence
    # would hide that the turn failed. Findings already collected stay, under
    # the degraded sentence, the same way a classified failure keeps them.
    # The login sentence above stays the one block a guest inquiry may carry.
    # A fatal failure was answered above.
    if raised and route is not None and route.shape:
        return degraded_keeping_findings(facts, language, route)
    if route is not None:
        shaped = service_fallback(route, language)
        if shaped is not None:
            return shaped
    checked = checked_pair_fallback(facts, language, route)
    if checked is not None:
        return checked
    # A released pair the model could not phrase still has its own evidence:
    # the conditions search-products returned for that pairing. The generic
    # catalogue sentence below names the products and drops every condition,
    # which is the shape a customer reads as "no compatibility information"
    # even though the turn holds it (production EN, 2026-11-13).
    released = released_pair(facts, language)
    if released is not None:
        return hydrate(released, facts, language)
    # The model cited a document or chunk that this turn did not return.
    # Product ids the route already collected are not a match, and the
    # matching-products sentence would hide the failure.
    if invented_citation:
        return degraded_answer(language)
    # The applied winner is the whole fallback. The named-model clarification
    # would add the other cards (#363, #364), which an extreme answer refuses.
    # An applied extreme shows that one card. Codes named in the same question
    # are written beside it (#384). A hidden price names no cheapest product;
    # when the question also named codes, those codes are still named.
    extreme = extreme_fallback(facts, language, route)
    if extreme is not None:
        return extreme
    url = facts.facts.get("size.configurator_url")
    if route is not None and route.name == "sizing" and url is not None:
        return TurnOutput(
            language=language,
            blocks=[
                TextBlock(text=SIZING[language]),
                ActionBlock(name="open_configurator", args={"url": url.value}),
            ],
        )
    if route is not None and route.name == "documents" and facts.documents:
        return document_fallback(facts, language, route, question, page_product_id)
    clarified = clarify_models(facts, language, route)
    if clarified is not None:
        return clarified
    # Stock status only after a clarification: a conflict, an unknown code,
    # or several models still name the catalog. No usable flag is the
    # degraded sentence (#410's shape, #366), not a generic recommendation.
    # A stock question that names no product is route.answer, written in
    # app._answer before the model runs. This fallback never sees it.
    if route is not None and route.stock:
        handoff = team_sentence(facts) if route.delivery else None
        answered = stock_answer(facts, language, handoff=handoff)
        if answered is None:
            return degraded_answer(language)
        return answered
    # Which ids may be shown lives in `eligible_card_ids` (#366). This branch only
    # chooses the sentence when a products search qualified nothing.
    if route is not None and route.name == "products" and not facts.qualified_ids:
        if search_succeeded(facts):
            line = NO_MATCH_DE if language == "de" else NO_MATCH_EN
            return ask_answer(language, [line])
        return outage_answer(facts, language)
    ids = eligible_card_ids(facts, route)
    if not ids:
        return outage_answer(facts, language)
    return catalog_cards(facts, language, ids, [f"p{pid}" for pid in ids])
