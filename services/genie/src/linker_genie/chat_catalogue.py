"""Classify only well-defined catalogue ambiguities before the free-form chat."""

from __future__ import annotations

import re

from linker_genie import parts
from linker_genie.chat_tools import Desk
from linker_genie.routing.contract import Subject
from linker_genie.routing.identification import clarify_product
from linker_genie.routing.product_request import catalogue_correction
from linker_genie.routing.question import Question
from linker_genie.routing.search import ASKED_CODE

_CANDIDATE = re.compile(
    r"\bseries?\b|\d[ -]*kwh[ -]+(?:wechselrichter|inverters?)\b", re.I
)


def catalogue_request(desk: Desk) -> bool:
    """Return whether a pasted list needs matching. Preserve any clarification separately."""
    raw = desk.question.strip()
    multi = "\n" in raw
    if (
        not multi
        and not _CANDIDATE.search(raw)
        and not any(code.count("-") >= 3 for code in ASKED_CODE.findall(raw))
    ):
        return False
    vocabulary = desk.vocabulary.get(desk.permission)
    if multi and parts.looks_like_list(raw, vocabulary):
        return True
    matches = vocabulary.match(raw)
    if any(m.kind == "model" for m in matches):
        return False
    subject = Subject(
        (),
        vocabulary.device_class,
        vocabulary.labels,
        vocabulary.phase,
        vocabulary.series_members,
        brand_of={k: set(v) for k, v in vocabulary.brand_of.items()},
        names=dict(vocabulary.names),
    )
    question = Question(raw, matches, subject, desk.lang, None, (), ())
    desk.correction = clarify_product(
        raw, matches, subject, desk.lang, []
    ) or catalogue_correction(question)
    return False
