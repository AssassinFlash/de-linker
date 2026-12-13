"""Vocabulary for deciding when published catalog fields fully answer a question."""

from __future__ import annotations

import re

from linker_genie.lexicon import Match, product_words

# A draft's inverters and its batteries, by device class (SelectionFacts.php).
INVERTERS = ("inverters", "all-in-one-systems")
BATTERIES = ("home-storage", "battery-systems")


# A size word keeps a skipping question on sizing even without a figure: "Wie
# viel kWp kann ich auf meiner Dachfläche aufnehmen?" asks for the size, not
# about the step (#497 review). The size may sit against a digit ("12kWp"), so
# the unit needs no boundary before it; a module count is a size too ("Wie
# viele Module kann meine Dachfläche aufnehmen?").
SIZE_WORD = re.compile(
    r"(?:kwp|kwh|kw)\b|\bmodules?\b|\bmodul\w*",
    re.IGNORECASE,
)


INVERTER_WORD = re.compile(r"\b(?:inverters?|wechselrichter(?:n|s)?)\b", re.IGNORECASE)
BATTERY_WORD = re.compile(
    r"\b(?:batter(?:y|ies)|batterie(?:n)?|speicher)\b", re.IGNORECASE
)
STORAGE_WORD = re.compile(
    r"\b(?:storage|(?:gewerbe|heim|strom|energie|batterie)?speicher)\b", re.I
)


# Explicit equipment data that must be answered alongside a compatibility request.
ENGINEERING_DETAIL = re.compile(
    r"\b(?:voltage|(?:AC|DC|input|output|rated|charging|discharge) currents?|power rating|"
    r"capacit(?:y|ies)|clearances?|installation|wiring|datasheets?|manuals?|"
    r"\w*kapazit[äa]t\w*|\w*spannung|\w*strom|\w*abstand|\w*abstände|nennleistung|montage|anschluss|"
    r"datenbl[aä]tt?\w*|handb[uü]ch\w*)\b",
    re.I,
)


PAIRING_CUE = re.compile(
    r"\b(?:combin(?:e|ing)|compatib\w*|kompatib\w*|kombinier\w*|funktionier\w*|work(?:s)? with|fit(?:s)? (?:with|my)|pair(?:ed)? with)\b",
    re.I,
)


PAIRING_WORDS = frozenset(
    "which what is are the a an can does with for my this and battery batteries inverter inverters "
    "fits fit works work compatible support supported pairing pair i combine together use my "
    "welche welcher welches welchen ist sind der die das den dem ein eine mit zu zum für und "
    "batterie batterien speicher wechselrichter wechselrichtern ich kann einer einem kombinieren passt passen funktioniert funktionieren kompatibel "
    "have documented model haben dokumentiertes diesem modell".split()
)


def catalog_request(message: str, matches: list[Match], words: frozenset[str]) -> bool:
    remaining = " ".join(product_words(message.casefold()))
    for match in matches:
        if match.kind in ("brand", "model", "series"):
            remaining = re.sub(
                r"(?<!\w)"
                + re.escape(" ".join(product_words(match.words.casefold())))
                + r"(?!\w)",
                " ",
                remaining,
            )
    return set(re.findall(r"\w+", remaining)) <= words
