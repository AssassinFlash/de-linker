"""Bind an output-voltage statement to one complete, cited certificate row."""

from __future__ import annotations

import re
from collections import Counter
from dataclasses import dataclass
from typing import Literal

from linker_genie.facts import TurnFacts
from linker_genie.schema import Locale

_Mode = Literal["unspecified", "backup", "grid"]
_FIELD = re.compile(
    r"\b(?:rated\s+(?:ac\s+)?output\s+volt(?:ages?\b|\.)|nennausgangsspannung(?:en)?\b|ausgangsnennspannung(?:en)?\b)",
    re.I,
)
_BACKUP = re.compile(
    r"(?:in\s+)?back-?up(?:[ -]mode)?|(?:im\s+)?ersatzstrom(?:betrieb)?", re.I
)
_GRID = re.compile(
    r"(?:in\s+)?(?:on[ -])?grid(?:[ -]mode)?|(?:im\s+)?netzbetrieb", re.I
)
_CERTIFICATE = re.compile(
    r"\((?:(?:per|from|according to)\s+)?(?:the\s+)?(?:iec\s+)?certificate"
    r"(?:\s+for\s+(?:this|the)\s+series)?\)",
    re.I,
)
_CLAIM = re.compile(r"([^:·\n]+?)(?:[:·]|\s+(?:is|beträgt)\s+)(.+)", re.I)
_VALUE_WORDS = frozenset({"l", "n", "pe", "v", "vac", "and", "or", "und", "oder"})
# Detect every candidate including a wrong unit or a unit shared by several pairs.
_PAIR = re.compile(r"(?<!\d)(\d+)\s*(?:V(?:ac)?\s*)?/\s*(\d+)", re.I)
_WIRING = r"[13]L/N/PE"
_VALUE = r"\d+\s*/\s*\d+"
_TRANSCRIPTION = re.compile(
    rf"(?P<wiring>{_WIRING})\s*,\s*"
    rf"(?:{_VALUE}\s*(?:V(?:ac)?)?\s*(?:,|and|und)\s*)*{_VALUE}\s*V(?:ac)?\.?",
    re.I,
)
_FIGURE = r"\[n[1-9]\d*=\d+(?:\s*V(?:ac)?)?\]"
_PRINTED_PAIR = rf"{_FIGURE}\s*/\s*{_FIGURE}"
_SOURCE = re.compile(
    rf"(?P<field>[^\[\]:]+)\[(?:Vac|V|Va\.c\.)\]\s*:\s*"
    rf"(?P<wiring>{_WIRING})\s*,\s*(?P<pairs>{_PRINTED_PAIR}(?:\s*,\s*{_PRINTED_PAIR})*)",
    re.I,
)
_TAG = re.compile(r"\[(n[1-9]\d*)=((\d+)(?:\s*V(?:ac)?)?)\]", re.I)


def _mode(label: str) -> _Mode | None:
    """Keep the operating condition, whether it precedes or follows the field."""
    label = label.strip(" \t-*•").casefold().removeprefix("the ")
    field = _FIELD.search(label)
    if field is None:
        return None
    qualifier = (label[: field.start()] + " " + label[field.end() :]).strip(" -")
    if not qualifier or _CERTIFICATE.fullmatch(qualifier):
        return "unspecified"
    if qualifier.startswith("(") and qualifier.endswith(")"):
        qualifier = qualifier[1:-1].strip()
    if _BACKUP.fullmatch(qualifier):
        return "backup"
    if _GRID.fullmatch(qualifier):
        return "grid"
    return None


@dataclass(frozen=True)
class _Rating:
    wiring: str
    mode: _Mode
    pairs: tuple[tuple[str, str], ...]

    def transcribed(self, body: str) -> bool:
        printed = _TRANSCRIPTION.fullmatch(body)
        return (
            printed is not None
            and printed["wiring"].upper() == self.wiring
            and tuple(_PAIR.findall(body)) == self.pairs
        )

    def describe(self, language: Locale) -> str:
        if language == "de":
            name = (
                "Nennausgangsspannung"
                + {
                    "backup": " im Ersatzstrombetrieb",
                    "grid": " im Netzbetrieb",
                    "unspecified": "",
                }[self.mode]
            )
        else:
            name = {
                "backup": "Backup rated output voltage",
                "grid": "On-grid rated output voltage",
                "unspecified": "Rated output voltage",
            }[self.mode]
        return f"{name} · {self.wiring}, " + ", ".join(
            f"{a}/{b} V" for a, b in self.pairs
        )


def unfinished_voltage_field(line: str) -> bool:
    """A heading or the first half of a rating can wrap over a line break."""
    return bool(_FIELD.search(line) and not has_voltage_pair(line))


def numeric_continuation(line: str) -> bool:
    """A new bullet or sentence does not give a second value its own citation."""
    pair = _PAIR.search(line)
    if pair is None or _FIELD.search(line):
        return False
    # A separate property such as input voltage has its own label and
    # reference. Only suppress a bare continuation of the prior field.
    words = re.findall(r"[^\W\d_]+", line[: pair.start()].casefold())
    return _VALUE_WORDS.issuperset(words)


def has_voltage_pair(line: str) -> bool:
    field = _FIELD.search(line)
    return field is not None and _PAIR.search(line, field.end()) is not None


def _legacy_transcription(cited: set[str], facts: TurnFacts) -> bool:
    """Old one-product transcripts contain text tags but no individual figure facts."""
    if (
        len(cited) != 1
        or facts.knowledge_products
        or len(facts.product_ids | facts.qualified_ids) != 1
    ):
        return False
    ref = next(iter(cited))
    return ref in facts.documents and not any(
        key.startswith(f"{ref}.n") for key in facts.facts
    )


def _read_rating(
    cited: set[str],
    facts: TurnFacts,
    authorized: TurnFacts,
    requested: _Mode,
    legacy: bool,
) -> _Rating | None:
    """Read one distinct field, never joining figures from separate source rows."""
    ratings = set()
    owners = {pid for ref in cited for pid in facts.knowledge_products.get(ref, ())}
    if not legacy and len(owners) != 1:
        return None
    for ref in cited:
        key = f"{ref}.text"
        text = facts.facts.get(key)
        if (
            ref not in facts.chunk_ids
            or ref in facts.qualifications
            or text is None
            or text.id != key
            or text.source != "search-knowledge"
            or text.qualifier
        ):
            return None
        if not legacy and (
            len(facts.knowledge_products.get(ref, ())) != 1
            or authorized.facts.get(key) != text
        ):
            return None
        occurrences = Counter(re.findall(r"\[(n[1-9]\d*)=", text.value))
        for row in text.value.splitlines():
            if not _FIELD.search(row):
                continue
            parsed = _SOURCE.fullmatch(row.strip())
            if parsed is None or (mode := _mode(parsed["field"])) is None:
                return None
            if requested != "unspecified" and requested != mode:
                continue
            numbers = []
            for tag, value, number in _TAG.findall(parsed["pairs"]):
                fid = f"{ref}.{tag}"
                figure = facts.facts.get(fid)
                if occurrences[tag] != 1:
                    return None
                if not legacy and (
                    figure is None
                    or figure.id != fid
                    or figure.source != "search-knowledge"
                    or figure.value != value
                    or figure.qualifier
                    or authorized.facts.get(fid) != figure
                ):
                    return None
                numbers.append(number)
            pairs = tuple(zip(numbers[::2], numbers[1::2], strict=True))
            ratings.add(_Rating(parsed["wiring"].upper(), mode, pairs))
    return ratings.pop() if len(ratings) == 1 else None


def checked_line(
    line: str,
    cited: set[str],
    facts: TurnFacts,
    authorized: TurnFacts,
    language: Locale,
) -> str:
    """Only a current, scoped field may replace incorrect or missing figures."""
    if not has_voltage_pair(line):
        return line
    unknown = (
        "Die angegebene Nennausgangsspannung lässt sich anhand dieser Stelle nicht bestätigen."
        if language == "de"
        else "I can’t verify that rated output voltage from the cited passage."
    )
    claim = _CLAIM.fullmatch(line.replace("**", "").strip())
    if claim is None or (requested := _mode(claim[1])) is None:
        return unknown
    body = claim[2].strip()
    # Replacing a partial numeric list is safe only if it carries no other
    # model, operating condition or additional property of its own.
    if not _VALUE_WORDS.issuperset(re.findall(r"[^\W\d_]+", body.casefold())):
        return unknown
    legacy = _legacy_transcription(cited, facts)
    rating = _read_rating(cited, facts, authorized, requested, legacy)
    if rating is None:
        return unknown
    complete = rating.transcribed(body)
    if complete and requested == rating.mode:
        return line
    if legacy and not complete:
        return unknown
    return rating.describe(language)
