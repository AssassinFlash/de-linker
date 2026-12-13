"""Resolve a short quantity reply against only the product cards already shown."""

from __future__ import annotations

import re

from linker_genie.lexicon import Match, Vocabulary
from linker_genie.parts_input import _QTY_UNIT, MAX_QUANTITY

# Customer quantity words used by both product actions and conversation summaries.
COUNT_WORDS = {
    "one": 1, "two": 2, "three": 3, "four": 4, "five": 5, "six": 6, "seven": 7,
    "eight": 8, "nine": 9, "ten": 10, "eleven": 11, "twelve": 12, "dozen": 12,
    "ein": 1, "eine": 1, "einen": 1, "einem": 1, "einer": 1, "eins": 1,
    "zwei": 2, "drei": 3, "vier": 4, "fünf": 5, "sechs": 6, "sieben": 7,
    "acht": 8, "neun": 9, "zehn": 10, "elf": 11, "zwölf": 12,
}  # fmt: skip
_COUNT_TOKEN = rf"(?:[0-9]+|{'|'.join(COUNT_WORDS)})"
_RANGE = r"(?:\s+(?:or|oder|to|bis)\s+|\s*[-–—]\s*)"
_CARD_COUNT = rf"({_COUNT_TOKEN})(?:{_RANGE}({_COUNT_TOKEN}))?"
_CARD_COUNT_AFTER = re.compile(
    rf"\s*(?:,\s*)?(?:[×x*]\s*{_CARD_COUNT}(?![\w-]|[.,]\d)|{_CARD_COUNT}\s*{_QTY_UNIT}\b)",
    re.I,
)
_CARD_COUNT_BEFORE = re.compile(
    rf"(?<![\w.,+/-]){_CARD_COUNT}"
    rf"(?:\s*{_QTY_UNIT}\.?)?(?:\s+(?:of(?:\s+the)?|vom|von\s+(?:der|dem|den)))?\s+$",
    re.I,
)


def _card_count(token: str, alternative: str | None = None) -> int:
    if alternative is not None and _card_count(token) != _card_count(alternative):
        return 0
    if token.casefold() in COUNT_WORDS:
        return COUNT_WORDS[token.casefold()]
    digits = token.lstrip("0")
    count = int(digits) if 0 < len(digits) <= len(str(MAX_QUANTITY)) else 0
    return count if count <= MAX_QUANTITY else 0


# A standalone selection or quantity reply can reuse only the cards actually shown.
_CARD_REPLY = re.compile(
    rf"(?:(?:please|bitte)\s+)?(?:(?:save|add|take|I(?:'d like| want| need)|ich möchte)\s+)?"
    rf"(?:(?P<count>{_COUNT_TOKEN})(?:{_RANGE}(?P<other>{_COUNT_TOKEN}))?"
    rf"(?:\s+{_QTY_UNIT})?\s+(?:of\s+(?:those|these|them|that one|this one)|davon)"
    r"|that one|this one|den hier|diesen|das hier)"
    r"(?:\s+(?:speichern|hinzufügen))?(?:,?\s+(?:please|bitte))?[.!]?",
    re.I,
)


def previous_card_selection(
    message: str, options: dict[int, int], vocabulary: Vocabulary | None
) -> dict[int, int]:
    message = message.strip()
    classes = (
        {vocabulary.device_class.get(pid) for pid in options} if vocabulary else set()
    )
    alternatives = len(options) == 1 or (len(classes) == 1 and None not in classes)
    if 0 in options.values():
        count_reply = re.fullmatch(
            rf"{_CARD_COUNT}(?:\s+{_QTY_UNIT})?[.!]?", message, re.I
        )
        if count_reply:
            return dict.fromkeys(
                options, _card_count(*count_reply.groups()) if alternatives else 0
            )
    reply = _CARD_REPLY.fullmatch(message)
    if not options or not reply:
        return {}
    if reply["count"] is None:
        return options
    count = _card_count(reply["count"], reply["other"])
    return dict.fromkeys(options, count if alternatives else 0)


def card_quantities(
    message: str, matches: list[Match], vocabulary: Vocabulary
) -> dict[int, int]:
    """Use the adjacent count for each model named this turn, defaulting to one."""
    named_ids: set[int] = set()
    counts: dict[int, int] = {}
    for match in matches:
        if match.kind != "model" or len(match.product_ids) != 1:
            continue
        product_id = next(iter(match.product_ids))
        named_ids.add(product_id)
        words = re.findall(r"[\w.]+", match.words)
        if not words:
            continue
        model = r"[\s-]+".join(re.escape(word) for word in words)
        series = {
            re.escape(entry.words)
            for entry in matches
            if entry.kind == "series"
            and entry.value in vocabulary.series_of.get(product_id, ())
        }
        if series:
            model = rf"(?:(?:{'|'.join(sorted(series))})\s+)?{model}"
        brands = [
            vocabulary.brand_names.get(slug, slug)
            for slug in vocabulary.brand_of.get(product_id, ())
        ]
        if brands:
            brand = "|".join(re.escape(name) for name in brands)
            model = rf"(?:(?:{brand})\s+)?{model}"
        nouns = {
            re.escape(entry.words)
            for entry in matches
            if entry.kind == "category"
            and entry.value == vocabulary.device_class.get(product_id)
        }
        if nouns:
            model = rf"(?:(?:{'|'.join(sorted(nouns))})\s+)?{model}"
        for named in re.finditer(rf"(?<![\w-]){model}(?![\w-])", message, re.I):
            before = _CARD_COUNT_BEFORE.search(message[: named.start()])
            after = _CARD_COUNT_AFTER.match(message[named.end() :])
            for adjacent in (before, after):
                if adjacent:
                    stated = [token for token in adjacent.groups() if token is not None]
                    count = _card_count(*stated)
                    # Zero keeps a conflicting or out-of-range request unsigned.
                    counts[product_id] = (
                        count
                        if count <= MAX_QUANTITY
                        and counts.get(product_id, count) == count
                        else 0
                    )
    if named_ids:
        return {pid: counts.get(pid, 1) for pid in named_ids}

    # Each matching candidate offers the requested count as a separate choice.
    category_counts: dict[str, int] = {}
    category_message = message
    for phrase in {m.words for m in matches if m.kind in ("brand", "series")}:
        name = r"[\s-]+".join(re.escape(word) for word in phrase.split())
        category_message = re.sub(rf"\b{name}\b", " ", category_message, flags=re.I)
    for match in matches:
        if match.kind != "category":
            continue
        noun = re.escape(match.words)
        for mention in re.finditer(
            rf"\b(?:hybrid[ -]?)?{noun}\b", category_message, re.I
        ):
            before = _CARD_COUNT_BEFORE.search(category_message[: mention.start()])
            if before:
                count = _card_count(*before.groups())
                category_counts[match.value] = (
                    count if category_counts.get(match.value, count) == count else 0
                )
    return {
        pid: category_counts[device]
        for pid, device in vocabulary.device_class.items()
        if device in category_counts
    }
