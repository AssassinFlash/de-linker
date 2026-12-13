"""Customer context shared by the product decisions within a single request."""

from __future__ import annotations

from collections.abc import Sequence
from dataclasses import dataclass

from linker_genie.lexicon import Match
from linker_genie.routing.contract import Subject


@dataclass(frozen=True)
class Question:
    message: str
    matches: list[Match]
    subject: Subject
    lang: str
    intent: str | None
    earlier: Sequence[str]
    reasons: tuple[str, ...]
