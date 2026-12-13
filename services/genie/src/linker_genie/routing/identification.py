"""Resolve uploaded nameplates and request clarification for ambiguous catalog phrases."""

from __future__ import annotations

import re
from dataclasses import replace

from linker_genie.lexicon import MAX_WORDS, Match, normalize, product_words
from linker_genie.nameplate import Identified
from linker_genie.routing.contract import Route, Subject
from linker_genie.routing.search import search_input, searches

# What the model is told about a nameplate turn. No internal wording: "the service
# read it" came back in a German answer as "der Dienst" (review round 1 of PR #309,
# item 10), so the hints speak of the photo and the customer only, and say not to
# describe how it was read.
_PLATE_VOICE = (
    " Write to the customer about their photo; never mention a service, a reading, "
    "a tool or an id in the text."
)
NAMEPLATE_HINTS = {
    "exact": (
        "The customer sent a photo of a nameplate ({id}); the model printed on it is "
        "one of our products, fetched by search. Show that product as a card, say in "
        "one sentence what the nameplate shows (put {id} in refs; brand and model are "
        "names, a rating only as {{fact:{id}.nK}}), and ask the customer to confirm "
        "that this is their device. The confirmation buttons are shown with the "
        "answer: add no ask block." + _PLATE_VOICE
    ),
    "partial": (
        "The customer sent a photo of a nameplate ({id}); the model printed on it "
        "matches none of our models exactly, and the products of the same family are "
        "fetched. Say what the nameplate shows (put {id} in refs), show the family's "
        "products as cards and ask which one it is, or that the customer types the "
        "model. Never claim that one of them is the device." + _PLATE_VOICE
    ),
    "none": (
        "The customer sent a photo of a nameplate ({id}); the device is not in our "
        "product range. Say what the nameplate shows (put {id} in refs) and that we "
        "do not carry this model; when the search found products of the same brand, "
        "you may offer them, never as the same device. Ask what the customer needs "
        "for it (a battery, a replacement)." + _PLATE_VOICE
    ),
    "unreadable": (
        "The customer sent a photo of a nameplate ({id}); its model cannot be made "
        "out, so it is not known whether we carry the device. Say so plainly, naming "
        "what can be made out, and ask for a sharp, straight photo of the whole label "
        "in good light, or for the model typed in. No cards." + _PLATE_VOICE
    ),
}


def nameplate(
    identified: Identified, lang: str, subject: Subject, reasons: list[str]
) -> Route:
    """A nameplate photo: the product it names, for the customer to confirm (#236).

    The grade is code's (nameplate.identify); the route fetches what the card and the
    answer show: the exact model, the family of a partial match, or the brand's
    products for a model we do not carry. An unreadable photo fetches nothing.
    """
    hint = NAMEPLATE_HINTS[identified.grade].format(id=identified.reading_id)
    reason = (*reasons, f"nameplate {identified.reading_id}: {identified.grade}")
    if identified.grade == "unreadable":
        return Route(
            "nameplate", no_cards=True, no_handoff=True, hint=hint, reasons=reason
        )
    matches = list(identified.matches)
    search = search_input(matches, lang)
    if identified.grade == "none":
        # Only the brand (and its device class) is ours: the model may offer them.
        brands = [m for m in matches if m.kind in ("brand", "category")]
        search = (
            search_input(brands, lang)
            if any(m.kind == "brand" for m in brands)
            else None
        )
    calls = searches(search, matches, subject) if search is not None else ()
    # Every search word of a nameplate route is the reading's (the model or the
    # brand it printed), so the calls are marked as its: purged with it (#236).
    calls = tuple(replace(c, from_reading=identified.reading_id) for c in calls)
    return Route(
        "nameplate",
        calls,
        show_products=identified.grade in ("exact", "partial") and bool(calls),
        no_handoff=True,
        hint=hint,
        reasons=reason,
    )


# Words that may stand beside a suffix or a short body without naming a product.
# "the S2 one", "die S2", "das G20". A brand or a question word is not in here.
_DEICTIC = frozenset(
    {
        "the",
        "a",
        "an",
        "one",
        "this",
        "that",
        "please",
        "der",
        "die",
        "das",
        "den",
        "dem",
        "des",
        "ein",
        "eine",
        "einen",
        "einem",
        "einer",
        "bitte",
        "modell",
        "model",
        "variante",
        "version",
    }
)
# A hyphenated token as the customer wrote it ("BD-8"), so the question can
# repeat their word. The matcher's own cut drops the hyphen.
_HYPHENATED = re.compile(r"[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*")


def clarify_product(
    message: str,
    matches: list[Match],
    subject: Subject,
    lang: str,
    reasons: list[str],
) -> Route | None:
    """A fixed question when a short body or a lone suffix cannot be matched.

    A model word wins: the customer named something the catalog lists. An
    unresolved body asks even when a brand or a series also matches, so the
    turn does not search that family. A suffix asks only when the message has
    no product word and the other words are pointers ("the S2 one").
    """
    if any(match.kind == "model" for match in matches):
        return None
    body = _customer_phrase(message, subject.unresolved_bodies)
    if body is not None:
        return _clarify_route(body, lang, "body", reasons)
    if matches:
        return _series_question(message, matches, subject, lang, reasons)
    suffix = _suffix_only(message, subject.shared_suffixes)
    if suffix is None:
        return None
    return _clarify_route(suffix, lang, "suffix", reasons)


def _series_question(
    message: str, matches: list[Match], subject: Subject, lang: str, reasons: list[str]
) -> Route | None:
    """Suggest a single published family only when the customer explicitly names a series."""
    brands = {m.value: m.label for m in matches if m.kind == "brand"}
    if len(brands) != 1 or any(m.kind == "series" for m in matches):
        return None
    brand, name = next(iter(brands.items()))
    written = re.findall(
        r"(?i:\bseries?\s+)([A-Z]{3,})(?![\w/-])|\b([A-Z]{3,})(?i:[ -]series?\b)",
        message,
    )
    if len(written) != 1:
        return None
    token = "".join(written[0])
    candidates = set()
    for slug, members in subject.series_members.items():
        if not slug.startswith(brand + "-"):
            continue
        family = slug[len(brand) + 1 :].partition("-")[0].upper()
        if len(family) != len(token) or not family.isalpha():
            continue
        if sum(a != b for a, b in zip(token, family, strict=True)) != 1:
            continue
        if any(family in product_words(subject.names.get(pid, "")) for pid in members):
            candidates.add(family)
    if len(candidates) != 1:
        return None
    suggestion = candidates.pop()
    answer = (
        f"Meinen Sie die Serie {suggestion} von {name}?"
        if lang.startswith("de")
        else f"Do you mean the {name} {suggestion} series?"
    )
    return Route(
        "clarify",
        no_cards=True,
        no_handoff=True,
        answer=answer,
        reasons=(*reasons, "clarify: possible series spelling"),
    )


def _clarify_route(phrase: str, lang: str, kind: str, reasons: list[str]) -> Route:
    """The service's sentence. German is Sie and carries no English fragment."""
    if lang.startswith("de"):
        if kind == "suffix":
            text = (
                f"{phrase} ist eine Endung mehrerer Modelle. Welches Modell meinen Sie?"
            )
        else:
            text = (
                f"{phrase} passt zu mehr als einem Produkt. Welches Modell meinen Sie?"
            )
    elif kind == "suffix":
        text = f"{phrase} is a suffix on more than one model. Which model do you mean?"
    else:
        text = f"{phrase} matches more than one product. Which model do you mean?"
    reasons.append(f"clarify: {kind} {phrase}")
    return Route(
        "clarify",
        no_cards=True,
        no_handoff=True,
        answer=text,
        reasons=tuple(reasons),
    )


def _suffix_only(message: str, suffixes: frozenset[str]) -> str | None:
    """The one shared suffix, when every other word is a pointer."""
    words = product_words(message)
    hits = [word for word in words if normalize(word) in suffixes]
    if len(hits) != 1:
        return None
    rest = [word for word in words if normalize(word) not in suffixes]
    if any(normalize(word) not in _DEICTIC for word in rest):
        return None
    return hits[0]


def _customer_phrase(message: str, keys: frozenset[str]) -> str | None:
    """The customer's own token for one of `keys`, hyphen kept when they wrote one."""
    if not keys:
        return None
    for token in _HYPHENATED.findall(message):
        written = str(token)
        if normalize(written) in keys:
            return written
    words = product_words(message)
    limit = min(MAX_WORDS, len(words))
    for size in range(limit, 0, -1):
        for start in range(len(words) - size + 1):
            piece = words[start : start + size]
            if "".join(normalize(word) for word in piece) in keys:
                return " ".join(piece)
    return None
