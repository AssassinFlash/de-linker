"""Complete a grounded answer with its route-specific action or signed next step."""

from __future__ import annotations

from linker_genie.facts import TurnFacts, pairing_card_sets
from linker_genie.rendering.cards import ask_options
from linker_genie.rendering.pairing import name_released_partners
from linker_genie.rendering.service import (
    DEGRADED,
    PARTNER,
    PROMISE,
    REPLY_PROMISE,
    TALK,
)
from linker_genie.routing.contract import Route
from linker_genie.schema import (
    ActionBlock,
    AskBlock,
    Block,
    CardsBlock,
    CompareBlock,
    HandoffBlock,
    Locale,
    TextBlock,
    TurnOutput,
)


def finish(
    output: TurnOutput,
    facts: TurnFacts,
    route: Route | None,
    question: str = "",
) -> TurnOutput:
    """Add the next step the route owes when the model left it out (#394).

    A guest login stays the one login sentence. A degraded handoff is the
    failure sentence and is returned unchanged: the signed sentence does not
    replace it, and the reply promise is not appended to it. Cards and
    document links already on that handoff stay. A turn with no route is
    unchanged, so an outage handoff does not grow a reply promise. A company
    turn is the mailbox sentence plus the one-working-day reply. A shaped turn
    ships its signed sentence once: the model's prose is replaced, not kept
    beside it. An inquiry turn gains view_inquiry. A sizing turn gains the
    application ask even when the configurator action is already there: that
    action is not the ask the row requires, and the chips are home/commercial,
    not the phase digits. A plain model answer gains
    one application ask, whether or not its prose already asks: the ask is
    chips and carries no question sentence, so the customer still reads one
    question. A clarification keeps its question and ships no clickable block:
    it asks which model the customer means, and the application chips cannot
    answer that (goal 9's one block has no field for a model choice). The
    contact card stays contact.decide's, after this returns.
    A scripted sentence replaces the model's prose. An open inquiry gains
    send_inquiry; the remit and the weather gain the application ask.
    An ESA battery-fit sentence replaces the model's prose the same way and
    keeps a card already shown. A missing card is filled only when the tool
    results hold exactly one released set. A shown pairing partner is named from its own published
    product and sales unit. Naming runs before a compare question's cards
    become a compare block of those same ids. One card is not a comparison,
    and more than four is not a subset this function invents. Login, a degraded handoff and the team sentence are
    returned before that naming.
    The gate is one clickable block; two or three is the product target when
    the answer already has cards, a document or an action.
    """
    if route is None or "inquiry.login_required" in facts.facts:
        return output
    # The failure sentence outranks a signed next step and the reply promise.
    # Replacing it, or appending the promise, hid that the turn failed.
    if _degraded_handoff(output):
        return output
    language = output.language
    if route.name == "service":
        return _service_turn(output, facts)
    if route.name == "scripted" and route.answer:
        replaced = _replace_prose(output, route.answer)
        stepped = (
            _ensure_inquiry(replaced)
            if route.action == "send_inquiry"
            else _ensure_ask(replaced, language)
        )
        return _named(stepped, facts, question)
    if route.shape == "promise":
        return _named(
            _ensure_view(_replace_prose(output, PROMISE[language])), facts, question
        )
    if route.shape == "partner":
        return _named(
            _ensure_ask(_replace_prose(output, PARTNER[language]), language),
            facts,
            question,
        )
    if route.shape == "talk":
        return _named(
            _ensure_ask(_replace_prose(output, TALK[language]), language),
            facts,
            question,
        )
    if route.answer and "esa battery" in route.reasons:
        replaced = _replace_prose(output, route.answer)
        return _ensure_compare(_ensure_released_cards(replaced, facts, route), question)
    if route.name == "inquiry" and not _has_next_step(output):
        return _named(_ensure_view(output), facts, question)
    if route.name == "sizing":
        return _named(_ensure_ask(output, language), facts, question)
    if not _has_next_step(output) and _plain_next_step(route):
        if route.name == "clarify":
            return output
        return _named(_ensure_ask(output, language), facts, question)
    return _named(output, facts, question)


def _degraded_handoff(output: TurnOutput) -> bool:
    """True when a handoff already carries the reviewed degraded sentence.

    Cards and document links may sit beside it. The sentence is the failure;
    a signed next step or a reply promise must not replace or extend it.
    """
    degraded = set(DEGRADED.values())
    return any(
        isinstance(block, HandoffBlock) and block.summary.strip() in degraded
        for block in output.blocks
    )


def _plain_next_step(route: Route) -> bool:
    """A clarification, or a model turn with no shape of its own."""
    return route.name == "clarify" or (route.name == "model" and not route.shape)


def _service_turn(output: TurnOutput, facts: TurnFacts) -> TurnOutput:
    """One handoff block: the mailbox sentence, then the one-working-day reply."""
    language = output.language
    fact_id = "handoff.sentence_de" if language == "de" else "handoff.sentence_en"
    fact = facts.facts.get(fact_id)
    existing = next(
        (
            block.summary.strip()
            for block in output.blocks
            if isinstance(block, HandoffBlock) and block.summary.strip()
        ),
        "",
    )
    if fact is not None:
        summary = fact.value.strip()
    elif existing and existing not in DEGRADED.values():
        summary = existing
    else:
        summary = DEGRADED[language]
    promise = REPLY_PROMISE[language]
    if not _has_promise(summary, language):
        summary = f"{summary.rstrip()} {promise}"
    return output.model_copy(update={"blocks": [HandoffBlock(summary=summary)]})


def _ensure_released_cards(
    output: TurnOutput, facts: TurnFacts, route: Route
) -> TurnOutput:
    """Keep a card the model showed; fill one only from a single released set.

    The ESA battery sentence names codes, not product ids. Two pairing sets
    are two answers and are not merged. A route that owes no cards is left
    as it is. The ids are the tool's, never a hardcoded list.
    """
    if route.no_cards or any(isinstance(block, CardsBlock) for block in output.blocks):
        return output
    sets = pairing_card_sets(facts)
    if len(sets) != 1 or not sets[0]:
        return output
    blocks = list(output.blocks)
    insert_at = 1 if blocks and isinstance(blocks[0], TextBlock) else 0
    blocks.insert(insert_at, CardsBlock(product_ids=sets[0]))
    return output.model_copy(update={"blocks": blocks})


def _replace_prose(output: TurnOutput, sentence: str) -> TurnOutput:
    """The model's words give way to the signed sentence (#394).

    A shaped turn has one approved answer. Keeping the prose beside the signed
    sentence made the customer read the same content twice; replacing it means
    the signed sentence ships once, whatever the model paraphrased. The blocks
    the shape owns (ask, action) stay and are completed below.
    """
    blocks: list[Block] = [
        block
        for block in output.blocks
        if not isinstance(block, (TextBlock, HandoffBlock))
    ]
    blocks.insert(0, TextBlock(text=sentence))
    return output.model_copy(update={"blocks": blocks})


def _ensure_ask(output: TurnOutput, language: Locale) -> TurnOutput:
    """Add the clickable ask when the answer has none.

    The block is chips and a group label, not a question sentence, so a prose
    question already in the answer stays the one question the customer reads.
    """
    if any(block.type == "ask" for block in output.blocks):
        return output
    blocks = [
        *output.blocks,
        AskBlock(field="application", options=ask_options("application", language)),
    ]
    return output.model_copy(update={"blocks": blocks})


def _ensure_view(output: TurnOutput) -> TurnOutput:
    if any(
        isinstance(block, ActionBlock) and block.name == "view_inquiry"
        for block in output.blocks
    ):
        return output
    blocks = [*output.blocks, ActionBlock(name="view_inquiry", args={})]
    return output.model_copy(update={"blocks": blocks})


def _ensure_inquiry(output: TurnOutput) -> TurnOutput:
    """The open-inquiry next step. The name is inquiry.ACTION."""
    if any(
        isinstance(block, ActionBlock) and block.name == "send_inquiry"
        for block in output.blocks
    ):
        return output
    blocks = [*output.blocks, ActionBlock(name="send_inquiry", args={})]
    return output.model_copy(update={"blocks": blocks})


def _ensure_compare(output: TurnOutput, question: str) -> TurnOutput:
    """A compare question owes a compare block, not only cards.

    The ids stay the ones the model showed. One card cannot be a comparison,
    and more than four is not a subset this function invents. A block that is
    already a comparison stays. Partner naming has already run.
    """
    folded = question.casefold()
    if "compare" not in folded and "vergleich" not in folded:
        return output
    if any(isinstance(block, CompareBlock) for block in output.blocks):
        return output
    blocks = list(output.blocks)
    for index, block in enumerate(blocks):
        if isinstance(block, CardsBlock) and 2 <= len(block.product_ids) <= 4:
            blocks[index] = CompareBlock(product_ids=list(block.product_ids))
            return output.model_copy(update={"blocks": blocks})
    return output


def _named(output: TurnOutput, facts: TurnFacts, question: str) -> TurnOutput:
    """Name released partners while the cards are still cards, then compare."""
    return _ensure_compare(name_released_partners(output, facts), question)


def _has_next_step(output: TurnOutput) -> bool:
    return any(
        block.type in {"ask", "cards", "compare", "action", "document", "handoff"}
        for block in output.blocks
    )


def _has_promise(text: str, language: Locale) -> bool:
    """The canonical reply promise. "einem Werktag" and "one business day" do not count."""
    folded = text.casefold()
    if language == "de":
        return "innerhalb eines werktags" in folded
    return "within one working day" in folded
