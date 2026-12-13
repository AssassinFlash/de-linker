"""Bind line-to-line voltage pairs to the cited rated-output field."""

from __future__ import annotations

import re
from dataclasses import dataclass

from linker_genie.facts import TurnFacts
from linker_genie.schema import Locale

_BACKUP = re.compile(r"\b(?:back-?up|ersatzstrom(?:betrieb)?)\b", re.I)
_FIELD = (
    rf"(?:{_BACKUP.pattern}[ -]+)?"
    r"(?:rated\s+(?:ac\s+)?output\s+volt(?:age|\.)|nennausgangsspannung|ausgangsnennspannung)"
)
_LABEL = re.compile(rf"^\s*(?:[-•*]\s*)?{_FIELD}(?:\s*\([^\n()]*\))?\s*:", re.I)
_PAIR = re.compile(r"(?<![\d.])(\d+)\s*/\s*(\d+)\s*V(?:ac)?\b", re.I)
_FIGURE = r"\[n[1-9]\d*=\d+\]"
_PRINTED_PAIR = rf"{_FIGURE}\s*/\s*{_FIGURE}"
_SOURCE_FIELD = re.compile(rf"(?P<field>{_FIELD})\s*\[(?:Vac|V|Va\.c\.)\]\s*:\s*", re.I)
_SOURCE = re.compile(
    _SOURCE_FIELD.pattern
    + rf"(?P<wiring>\d+L/N/PE)\s*,\s*(?P<pairs>{_PRINTED_PAIR}(?:\s*,\s*{_PRINTED_PAIR})*)",
    re.I,
)
_TAG = re.compile(r"\[(n[1-9]\d*)=(\d+)\]")


@dataclass(frozen=True)
class _Rating:
    wiring: str
    backup: bool
    pairs: tuple[tuple[str, str], ...]

    def describe(self, language: Locale) -> str:
        if language == "de":
            name = (
                "Nennausgangsspannung im Ersatzstrombetrieb"
                if self.backup
                else "Nennausgangsspannung"
            )
        else:
            name = (
                "Backup rated output voltage" if self.backup else "Rated output voltage"
            )
        return f"{name} · {self.wiring}, " + ", ".join(
            f"{a}/{b} V" for a, b in self.pairs
        )


def has_voltage_pair(line: str) -> bool:
    return bool(_PAIR.search(line) and _LABEL.match(line.replace("**", "")))


def checked_line(
    line: str,
    cited: set[str],
    facts: TurnFacts,
    authorized: TurnFacts,
    language: Locale,
) -> str:
    """A historical chunk can contradict a claim but cannot introduce new figures."""
    ratings = set()
    licensed = set()
    incomplete = False
    for ref in cited:
        key = ref + ".text"
        text = facts.facts.get(key)
        if text is None or text.source != "search-knowledge":
            continue
        for row in text.value.splitlines():
            parsed = _SOURCE.fullmatch(row.strip())
            if parsed is None:
                if _SOURCE_FIELD.match(row.strip()):
                    incomplete = True
                continue
            tags = _TAG.findall(parsed["pairs"])
            numbers = [value for _, value in tags]
            rating = _Rating(
                parsed["wiring"],
                bool(_BACKUP.search(parsed["field"])),
                tuple(zip(numbers[::2], numbers[1::2], strict=True)),
            )
            ratings.add(rating)
            if key in authorized.facts and all(
                (figure := authorized.facts.get(f"{ref}.{tag}")) is not None
                and figure.source == "search-knowledge"
                and figure.value == value
                for tag, value in tags
            ):
                licensed.add(rating)
    if not ratings and not incomplete:
        return line
    if len(ratings) == 1 and not incomplete:
        rating = ratings.pop()
        asks_backup = bool(_BACKUP.search(line))
        present = set(_PAIR.findall(line))
        if rating.backup or not asks_backup:
            if rating in licensed:
                if asks_backup == rating.backup and present.issubset(rating.pairs):
                    return line
                return rating.describe(language)
            # Legacy documents without a model scope can only keep an
            # already cited, complete transcription. Never add a figure.
            if (
                not cited.intersection(facts.knowledge_products)
                and present == set(rating.pairs)
                and rating.wiring in line
            ):
                return line
    return (
        "Die angegebene Nennausgangsspannung lässt sich anhand dieser Stelle nicht bestätigen."
        if language == "de"
        else "I can’t verify that rated output voltage from the cited passage."
    )
