"""Signed service responses for login, handoff, outages and partner accounts."""

from __future__ import annotations

from linker_genie.facts import TurnFacts
from linker_genie.fixed_answers import LOGIN_REQUIRED
from linker_genie.hydrate import hydrate
from linker_genie.rendering.cards import ask_options, document_refs, eligible_card_ids
from linker_genie.routing.contract import SEARCH_LIMIT, NamedModel, Route
from linker_genie.schema import (
    ActionBlock,
    AskBlock,
    Block,
    CardsBlock,
    DocumentBlock,
    HandoffBlock,
    Locale,
    TextBlock,
    TurnOutput,
)

# The degraded sentence, EN and DE. Functional UI text (a state the turn can
# land in), owned here next to the only writer; its wording went through the
# copy review of docs/acceptance/2026-10-12/103/copy-review.md.
DEGRADED = {
    "en": (
        "I could not answer this time. Please try again in a moment, "
        "or write to our team."
    ),
    "de": (
        "Ich konnte Ihre Frage diesmal nicht beantworten. Bitte versuchen "
        "Sie es gleich noch einmal, oder wenden Sie sich an unser Team."
    ),
}
HANDOFF_PLACEHOLDER = "{fact:handoff.sentence}"

# Next-step sentences (#394). Functional UI text, owned here next to the writer.
# Wording: docs/acceptance/2026-10-20/394/copy-review.md, signed 2026-10-20.
# The same four sentences are also written into prompts/en/system.md,
# prompts/de/system.md, routing.customer_service `_SHAPE_HINT`, and the per-turn reminder in
# agent.py. Those four tell the model what to say; they are not a second
# customer string. A wording change starts here and has to be carried across,
# or the model and this check drift apart.
# Already said is the content, not only this exact sentence, where a sentence
# is appended: the service handoff's promise ("within one working day" /
# "innerhalb eines Werktags"; "einem Werktag" and the contact card's "one
# business day" do not count). A shaped turn (TALK, PARTNER, PROMISE below)
# replaces the model's prose with the signed sentence instead of appending it,
# so a paraphrase cannot stand beside the same content.
TALK = {
    "en": (
        "I am Linker's AI assistant. I can help with products, compatibility, "
        "documents and sizing. Which product category do you want to look at?"
    ),
    "de": (
        "Ich bin Genie, der KI-Assistent von Linker. Ich unterstütze Sie bei "
        "Produkten, Kompatibilität, Dokumenten und der Auslegung. Welche "
        "Produktkategorie möchten Sie ansehen?"
    ),
}
PROMISE = {
    "en": (
        "After you send an inquiry, the Linker team replies within one working day."
    ),
    "de": (
        "Nach dem Absenden Ihrer Anfrage antwortet das Linker-Team "
        "innerhalb eines Werktags."
    ),
}
REPLY_PROMISE = {
    "en": "The Linker team replies within one working day.",
    "de": "Das Linker-Team antwortet innerhalb eines Werktags.",
}
PARTNER = {
    "en": (
        "Approved partner accounts see net prices. A guest sees "
        '"Net price after partner sign-in" on the product card. An account '
        'under review sees "Account under review. Prices after approval."'
    ),
    "de": (
        "Freigegebene Partnerkonten sehen die Nettopreise. Auf der "
        "Produktkarte steht für einen Gast „Nettopreis nach "
        "Partner-Anmeldung“ und für ein Konto in Prüfung „Ihr Konto wird "
        "geprüft. Preise nach Freigabe.“"
    ),
}

# English function words that only appear in an English sentence. The e2e
# suite uses the same test (tests/e2e/specs/genie.spec.ts ENGLISH_ONLY) to
# refuse a German answer that mixes in an English fragment.
_ENGLISH_FRAGMENT = (
    " the ",
    " and ",
    " with ",
    " your ",
    " this ",
    " our ",
)


def language_of(locale: str) -> Locale:
    """`de` for a German locale, otherwise `en`."""
    return "de" if locale.startswith("de") else "en"


def login_required(locale: str) -> TurnOutput:
    """The R7 guest sentence: ask for a login, name no mailbox, leak nothing."""
    language = language_of(locale)
    return TurnOutput(
        language=language,
        blocks=[TextBlock(text=LOGIN_REQUIRED[language])],
    )


def roof_answer(text: str, facts: TurnFacts, language: Locale) -> TurnOutput:
    """The Roof detail step's turn (#497): the signed sentence and the action.

    `text` is `ROOF` for this turn's language. hydrate fills the configurator
    URL from size-hint's fact, so the link is the site's and not one the answer
    wrote. The action is drawn only when that fact is here, the same gate the
    sizing fallback uses: a failed call is the caller's degraded turn, never a
    clickable step with no URL. No cards and no handoff: the route's shape.
    """
    blocks: list[Block] = [TextBlock(text=text)]
    if "size.configurator_url" in facts.facts:
        blocks.append(ActionBlock(name="open_configurator", args={}))
    return hydrate(TurnOutput(language=language, blocks=blocks), facts)


def german_is_clean(text: str) -> bool:
    """A German line carries none of the English function-word fragments."""
    padded = f" {text.lower()} "
    return not any(fragment in padded for fragment in _ENGLISH_FRAGMENT)


def outage_line(notes: list[NamedModel], facts: TurnFacts, language: Locale) -> str:
    """The mailbox or degraded sentence for models whose search failed.

    The degraded wording stays the reviewed sentence. The codes sit in front
    of it so the customer can see which lookup failed.
    """
    if not notes:
        return ""
    shown = ", ".join(note.code for note in notes)
    return f"{shown}. {_mailbox(facts, language)}"


def degraded_answer(language: Locale) -> TurnOutput:
    """The reviewed degraded sentence, and no cards."""
    return TurnOutput(
        language=language,
        blocks=[HandoffBlock(summary=DEGRADED[language])],
    )


def degraded_keeping_findings(
    facts: TurnFacts, language: Locale, route: Route | None
) -> TurnOutput:
    """The degraded sentence, then whatever this turn already found.

    `degraded_answer` is that sentence and nothing else (the tool never returned,
    or nothing qualified). This one may add the qualified cards or the
    document links. The sentence is never the matching-products line or
    the document success line (#410). Which cards and which documents is
    `eligible_card_ids` / `document_refs`.
    """
    if route is not None and route.name == "documents" and facts.documents:
        blocks: list[Block] = [HandoffBlock(summary=DEGRADED[language])]
        blocks.extend(DocumentBlock(ref=ref) for ref in document_refs(facts))
        ids = eligible_card_ids(facts, route)[:SEARCH_LIMIT]
        if ids:
            blocks.append(CardsBlock(product_ids=ids))
        return hydrate(TurnOutput(language=language, blocks=blocks), facts, language)
    ids = eligible_card_ids(facts, route)[:SEARCH_LIMIT]
    if not ids:
        return degraded_answer(language)
    return TurnOutput(
        language=language,
        blocks=[
            HandoffBlock(summary=DEGRADED[language]),
            CardsBlock(product_ids=ids),
        ],
    )


def outage_answer(facts: TurnFacts, language: Locale) -> TurnOutput:
    """Nothing citable: the handoff sentence when that tool ran, else degraded.

    Pretending to hand off when handoff-team did not run would hide the outage.
    """
    sentence_id = "handoff.sentence_de" if language == "de" else "handoff.sentence_en"
    sentence = facts.facts.get(sentence_id)
    summary = sentence.value if sentence is not None else DEGRADED[language]
    return TurnOutput(
        language=language,
        blocks=[HandoffBlock(summary=summary)],
    )


def team_sentence(facts: TurnFacts) -> str | None:
    """The handoff-team sentence for this turn, when that call returned one."""
    sentence = facts.facts.get("handoff.sentence")
    if sentence is None or not sentence.value:
        return None
    return sentence.value


def _mailbox(facts: TurnFacts, language: Locale) -> str:
    sentence_id = "handoff.sentence_de" if language == "de" else "handoff.sentence_en"
    sentence = facts.facts.get(sentence_id)
    if sentence is not None:
        return sentence.value
    return DEGRADED[language]


def service_fallback(route: Route, language: Locale) -> TurnOutput | None:
    """The canonical next-step answer for a shaped model turn, or None."""
    if route.shape == "talk":
        return _shaped(language, TALK[language], ask=True)
    if route.shape == "promise":
        return _shaped(language, PROMISE[language], view=True)
    if route.shape == "partner":
        return _shaped(language, PARTNER[language], ask=True)
    return None


def _shaped(
    language: Locale, text: str, *, ask: bool = False, view: bool = False
) -> TurnOutput:
    blocks: list[Block] = [TextBlock(text=text)]
    if view:
        blocks.append(ActionBlock(name="view_inquiry", args={}))
    if ask:
        blocks.append(
            AskBlock(field="application", options=ask_options("application", language))
        )
    return TurnOutput(language=language, blocks=blocks)
