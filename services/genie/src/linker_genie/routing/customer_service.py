"""Choose contact, account and approved fixed answers when no product evidence is needed."""

from __future__ import annotations

from linker_genie.fixed_answers import SCRIPTED
from linker_genie.lexicon import normalize
from linker_genie.routing.contract import AnswerShape, Call, Route

SERVICE_HINT = (
    "This is a company, delivery or service question: answer with only the "
    "handoff block, and set its summary to exactly {fact:handoff.sentence}. "
    "Do not write the one-working-day sentence yourself. The service adds "
    "that reply and the contact card."
)
# Greetings and identity questions, after lexicon.normalize (letters and digits
# only). A longer message that merely starts with one of these is not in the set.
_TALK = frozenset(
    {
        "hi",
        "hello",
        "hey",
        "hallo",
        "moin",
        "servus",
        "gutentag",
        "gutenmorgen",
        "gutenabend",
        "goodmorning",
        "goodafternoon",
        "goodevening",
        "whoareyou",
        "whatareyou",
        "wersindsie",
        "werbistdu",
        "wassindsie",
        "wasbistdu",
    }
)


# Customer wording of these hints is owned by template.py (TALK, PROMISE,
# REPLY_PROMISE, PARTNER). prompts/{en,de}/system.md and the agent reminder
# repeat it. Change the sentence there first, or the four copies drift.
_SHAPE_HINT = {
    "talk": (
        "This is a greeting or an identity question. Say that you are Linker's "
        "AI assistant and that you help with products, compatibility, documents "
        "and sizing. Ask one question with field application and options home "
        "and commercial (German: Wohngebäude and Gewerbe). State no product "
        "fact, no number and no handoff."
    ),
    "promise": (
        "The customer asks what happens after they send an inquiry. Say that "
        "the Linker team replies within one working day. In German write that "
        "das Linker-Team antwortet innerhalb eines Werktags. Add the "
        "view_inquiry action with empty args. No handoff and no mailbox."
    ),
    "partner": (
        "The customer asks whether partners see net prices, and names no "
        "product. Say that approved partner accounts see net prices. A guest "
        'sees "Net price after partner sign-in" on the product card. An '
        'account under review sees "Account under review. Prices after '
        'approval." In German: freigegebene Partnerkonten sehen die '
        "Nettopreise; auf der Produktkarte steht für einen Gast "
        "„Nettopreis nach Partner-Anmeldung“ und für ein Konto in Prüfung "
        "„Ihr Konto wird geprüft. Preise nach Freigabe.“ Name no price and "
        "no digit. Ask one question with field application. No handoff."
    ),
}


def person(reasons: list[str]) -> Route:
    """The customer asks for a person: "Let Linker contact me" (#243).

    The route makes no call and the model does not run: the turn is the service's own
    sentence and the contact card (contact.answer, app.assistant_turn).
    """
    return Route("person", reasons=tuple(reasons))


# Account absence and an inquiry or quote noun, on the compact form
# `lexicon.normalize` produces (letters and digits only). "withoutanaccount"
# does not contain "noaccount"; "ohnekundenkonto" does not contain "ohnekonto".
_ABSENCE = (
    "withoutanaccount",
    "noaccount",
    "ohnekundenkonto",
    "ohnekonto",
    "ohneanmeldung",
)
_INQUIRY_NOUN = ("quote", "inquiry", "enquiry", "anfrage", "angebot")


# A fixed project-remit or guest-inquiry sentence can answer the whole request
# only when every word belongs to that question. Other words remain available
# for product and manufacturer lookups, including references to the current page.
SCOPE_WORDS = frozenset(
    "can could may would is it possible you i me us please also help with on for plan planning design "
    "my our a an the and whole entire complete full solar pv system installation project projects "
    "get make ask request submit send quote quotation inquiry enquiry as guest without having no account "
    "kann können koennen ich wir sie mir uns bitte auch ist es möglich moeglich bei der die das den "
    "dem des mit für fuer zu zur und ein eine einen einem meines meiner mein unsere unser gesamtes "
    "gesamten gesamte ganzen ganze kompletten pv anlage projekt planung planen helfen "
    "angebot angebotsanfrage anfrage stellen anfragen senden erhalten ohne konto kundenkonto anmeldung".split()
)


def scripted_reply(
    message: str, lang: str, reasons: list[str]
) -> tuple[str, Route] | None:
    """A fixed sentence that beats a confident misreading (#440).

    An inquiry a guest may send, the whole-project remit, and the weather.
    Matched on `lexicon.normalize`, so spaces and punctuation do not matter.
    Weather is checked first: a sentence that names both stays weather. The
    baseline rows do not overlap.
    """
    compact = normalize(message)
    if "weather" in compact or "wetter" in compact:
        kind = "weather"
    elif _open_inquiry(compact):
        kind = "open"
    elif _whole_project(compact):
        kind = "remit"
    else:
        return None
    language = "de" if lang == "de" else "en"
    return kind, Route(
        "scripted",
        no_cards=True,
        no_handoff=True,
        action="send_inquiry" if kind == "open" else None,
        answer=SCRIPTED[kind][language],
        reasons=(*reasons, f"scripted: {kind}"),
    )


def _open_inquiry(compact: str) -> bool:
    return any(marker in compact for marker in _ABSENCE) and any(
        noun in compact for noun in _INQUIRY_NOUN
    )


def _whole_project(compact: str) -> bool:
    english = (
        "whole" in compact
        and any(word in compact for word in ("solar", "project", "pv"))
        and any(word in compact for word in ("plan", "help"))
    )
    german = "gesamt" in compact and any(
        word in compact for word in ("plan", "hilfe", "helfen")
    )
    return english or german


def service(message: str, reasons: list[str]) -> Route:
    """A company, delivery or service question: the team sentence (owner 2026-10-05)."""
    return Route(
        "service",
        (Call("linker/handoff-team", {"summary": message}),),
        hint=SERVICE_HINT,
        reasons=tuple(reasons),
    )


def _answer_shape(message: str, *, named: bool, bare: bool) -> AnswerShape | None:
    """The next-step shape of a model turn, or None when another route owns it.

    `plan` calls this after talk_to_person, company and inquiry, so a shape
    never replaces those routes (#394). `lexicon.normalize` drops spaces and
    punctuation, so the phrases are matched on that compact form. Aftermath
    questions match even when a product is named. Partner prices and greetings
    do not: a product word, including a bare category word, stays a product
    search. Only `_TALK` is a greeting or identity question: Jev also reads a
    thanks or a closing as small talk, and the signed greeting must not replace
    that closing (copy-review 2026-10-20 scopes TALK to greeting/identity; b45
    is a human-review row). A closing keeps the model's prose and gets the
    plain ask.
    """
    compact = normalize(message)
    aftermath = (
        "anfrage" in compact and ("nachdemich" in compact or "waspassiert" in compact)
    ) or (
        "inquiry" in compact
        and ("whathappensafter" in compact or "afterisend" in compact)
    )
    if aftermath:
        return "promise"
    if named or bare:
        return None
    if "partner" in compact and ("netprice" in compact or "nettopreis" in compact):
        return "partner"
    if compact in _TALK:
        return "talk"
    return None


def account_or_greeting(
    message: str, intent: str | None, reasons: list[str], *, named: bool, bare: bool
) -> Route | None:
    if intent == "company_logistics_service":
        return service(message, reasons)
    if intent == "inquiry_status":
        return Route(
            "inquiry",
            (Call("linker/inquiry-status", {}),),
            no_handoff=True,
            hint=(
                "The inquiry-status result is fetched; answer from it. A "
                "signed-in answer adds the view_inquiry action with empty "
                "args. A guest (login_required) is exactly one text block, "
                "{fact:inquiry.login}, and nothing else."
            ),
            reasons=tuple(reasons),
        )
    # A partner-price question, an inquiry aftermath, or a greeting that no
    # intent route claimed stays on the model. A named product, and a bare
    # product word, stay a product search. Stock, company and inquiry already
    # returned, so a shape does not replace them (#394, #415).
    shape = _answer_shape(message, named=named, bare=bare)
    if shape:
        reasons.append(f"answer shape: {shape}")
        return Route(
            "model",
            no_cards=True,
            no_handoff=True,
            hint=_SHAPE_HINT[shape],
            reasons=tuple(reasons),
            shape=shape,
        )
    return None
