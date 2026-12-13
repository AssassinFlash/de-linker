"""Distinguish technical figures from model names and verify each claimed quantity."""

from __future__ import annotations

import re
from collections.abc import Sequence
from typing import Any

from linker_genie.facts import Fact, TurnFacts
from linker_genie.figures import chunk_of, is_code
from linker_genie.grounding.citations import (
    PLACEHOLDER,
    Citation,
    fact_known,
    model_texts,
)
from linker_genie.grounding.numbers import droppable_tokens
from linker_genie.hydrate import leftover_placeholders
from linker_genie.schema import AskBlock, HandoffBlock, TextBlock, TurnOutput

# A token of letters+digits (GW10K, H2, ETA-G20) is a model code, not a
# number; a pure numeric token (48, 5.0, 700) is one.
_TOKEN = re.compile(r"[A-Za-z0-9]+(?:[.,][0-9]+)?")
_NUMERIC_TOKEN = re.compile(r"\d+(?:[.,]\d+)?")

# A model code written whole: upper-case letters and digits joined by hyphens or
# slashes, with at least one letter ("CB2-100.3-HV5", "HS3-5K-T2-W/G-PX"). Its
# numeric segments are part of the name, not numbers: "CB2-100.3-HV5" was refused
# as the number "100.3" again and again (trial question 10, 2026-10-17), although
# the prompt asks for model names as plain codes. "3-phase" (lower case) and
# "10-20" (no letter) are not codes and stay caught.
MODEL_CODE = re.compile(
    r"(?<![\w.])(?=[A-Z0-9.,/-]*[A-Z])[A-Z0-9]+(?:[.,][0-9]+)?"
    r"(?:[-/][A-Z0-9]+(?:[.,][0-9]+)?)+(?![\w])"
)

# A series designator written with a space, in the title head before the
# parenthesis: "OCEAN 2" of "EcoFlow OCEAN 2 HD-P1-3K-S2 (3 kW …)" (#395).
# One letter-word, then 1 or 2 digits. The feed's series slugs
# (services/engine/tests/fixtures/feed.json, 106 products) put 1 digit there
# (ocean-2, esa-3, esa-5, hv-5) or 2 (et-80, sts-30). sts-125k glues 125 to
# the unit, so a third digit is not one of those marks and "100" stays a
# number. The lookahead rejects a decimal ("2.0"). The parenthesis is where
# this catalogue writes the power ("10 kW", "3 kW").
_SERIES_DESIGNATOR = re.compile(r"\b[A-Za-z][A-Za-z]*[ \u00a0]+\d{1,2}\b(?![.,]\d)")
_NAME_HEAD = re.compile(r"[(\uFF08]")


def catalogue_name_phrases(tool_calls: list[dict[str, Any]]) -> tuple[str, ...]:
    """Series designators in the titles this turn's tools actually returned.

    The name head is the title before the first parenthesis. "OCEAN 2" from
    "EcoFlow OCEAN 2 HD-P1-3K-S2 (3 kW single-phase power module)" is a name,
    the same way "CB2-100.3-HV5" is. "10 kW" inside the parenthesis is not.
    Longest phrase first, so "AB 12" is removed before "AB 1".
    """
    found: set[str] = set()
    for call in tool_calls:
        if not isinstance(call, dict):
            continue
        for title in _catalogue_titles(call.get("result")):
            head = _NAME_HEAD.split(title, maxsplit=1)[0]
            for match in _SERIES_DESIGNATOR.finditer(head):
                found.add(re.sub(r"[ \u00a0]+", " ", match.group(0)))
    return tuple(sorted(found, key=lambda phrase: (-len(phrase), phrase.casefold())))


def _catalogue_titles(node: Any, *, in_documents: bool = False) -> list[str]:
    """Product, document and knowledge-hit titles. Not FAQ text, not a page body."""
    found: list[str] = []
    if isinstance(node, dict):
        title = node.get("title")
        if (
            isinstance(title, str)
            and title.strip()
            and (
                in_documents
                or "product_id" in node
                or "chunk_id" in node
                or "doc_url" in node
            )
        ):
            found.append(title)
        for key, value in node.items():
            found.extend(_catalogue_titles(value, in_documents=key == "documents"))
    elif isinstance(node, list):
        for item in node:
            found.extend(_catalogue_titles(item, in_documents=in_documents))
    return found


def _blank_name_phrases(text: str, phrases: Sequence[str]) -> str:
    """Remove each catalogue phrase, case-insensitively, on a word boundary.

    `phrases` is the tuple `catalogue_name_phrases` already returned: one
    space, longest first. This does not strip or sort again. "OCEAN 2" does
    not swallow "OCEAN 20" or "OCEAN 2.0": the digits must end the token. A
    bare "2" elsewhere in the sentence is left for the scan.
    """
    for phrase in phrases:
        parts = phrase.split(" ")
        if len(parts) < 2:
            continue
        pattern = (
            r"(?<!\w)"
            + r"[ \u00a0]+".join(re.escape(part) for part in parts)
            + r"(?!\w|[.,]\d)"
        )
        text = re.sub(pattern, " ", text, flags=re.IGNORECASE)
    return text


def bare_numbers(text: str, phrases: Sequence[str] = ()) -> list[str]:
    """Digit tokens that stand outside alphanumeric model codes.

    A model code keeps its numeric segments: "CB2-100.3-HV5" is a name, written
    plainly (`MODEL_CODE`, #233; and a whole word that `figures.is_code` reads as
    a name, #257, which also covers codes written in lower case). A caller that
    passes `phrases` (`catalogue_name_phrases`, #395) blanks a series name such
    as "OCEAN 2" before the scan. The grounding check does not pass phrases:
    the baseline grader counts that digit, so a title cannot license it (#439).
    The quality citation check still passes the phrases (`quality/citations.py`).
    "10 kW", "2.0" and a bare "2" that is not a passed phrase stay numbers.
    """
    text = _blank_name_phrases(text, phrases)
    text = MODEL_CODE.sub(" ", text)
    return [
        token
        for word in text.split()
        if not is_code(word)
        for token in _TOKEN.findall(word)
        if _NUMERIC_TOKEN.fullmatch(token)
    ]


# A second scope assertion can contradict the sourced sentence even in another
# paragraph or block. Other facts about the ports (count, voltage, protection)
# can still be answered alongside it.
_COMBINED_INPUTS = re.compile(
    r"\b(?:shared|split|divided|total|combined)\b[^.!?\n]*\b(?:ports?|inputs?)\b"
    r"|\b(?:both|all) (?:battery )?(?:inputs|ports)\b[^.!?\n]*\b(?:share|combined|together)\b"
    r"|\b(?:beide[nr]?|alle[nr]?) (?:batterie)?eingänge[n]?\b[^.!?\n]*\b(?:zusammen|gemeinsam|geteilt)\b"
    r"|\b(?:geteilt|verteilt|insgesamt|gemeinsam)\b[^.!?\n]*\b(?:batterie)?eingänge[n]?\b",
    re.I,
)


def figure_placement_failures(output: TurnOutput, facts: TurnFacts) -> list[str]:
    """The service writes the entire claim for a qualified input current."""
    failures = []
    qualified: dict[int, list[Fact]] = {}
    for candidate in facts.facts.values():
        if candidate.per_input_current_direction is not None:
            pid = int(candidate.id.split(".", 1)[0].removeprefix("p"))
            qualified.setdefault(pid, []).append(candidate)
    has_qualified_current = False
    for block in output.blocks:
        if isinstance(block, TextBlock):
            lines = block.text.splitlines()
        elif isinstance(block, HandoffBlock):
            lines = [block.summary]
        elif isinstance(block, AskBlock):
            lines = block.options
        else:
            continue
        for line in lines:
            for fact_id in leftover_placeholders(line):
                fact = fact_known(facts, fact_id)
                if fact is None:
                    continue
                if fact.per_input_current_direction is None:
                    chunk = chunk_of(fact.id)
                    owners = facts.knowledge_products.get(chunk or "", ())
                    if len(owners) != 1 or owners[0] not in qualified:
                        continue
                    original = facts.facts.get(f"{chunk}.text")
                    if original is None:
                        continue
                    token = f"[{fact.id.rsplit('.', 1)[-1]}="
                    for row in original.value.splitlines():
                        label, _, cells = row.lstrip("| ").partition("|")
                        if token not in cells or not re.search(
                            r"\b(?:(?:charg(?:e|ing)|discharg(?:e|ing)).*current|(?:ent)?ladestrom)\b",
                            label,
                            re.I,
                        ):
                            continue
                        placeholders = " and ".join(
                            f"{{fact:{candidate.id}}}"
                            for candidate in qualified[owners[0]]
                        )
                        failures.append(
                            f"Use the verified per-input current facts {placeholders}, "
                            "each alone on a text line, instead of the indexed battery current digits."
                        )
                        break
                    continue
                has_qualified_current = True
                if (
                    not isinstance(block, TextBlock)
                    or line.strip() != f"{{fact:{fact_id}}}"
                ):
                    failures.append(
                        f"Place {{fact:{fact_id}}} alone on a text line. "
                        "The service writes the complete per-input current sentence."
                    )
    if has_qualified_current:
        for text in model_texts(output):
            for prose in re.split(r"[,;\n]|[.!?](?=\s|$)", PLACEHOLDER.sub("", text)):
                if not re.search(
                    r"\b(?:limit|current|grenzwert|(?:lade|entlade)?strom)\b"
                    r"|^\s*(?:it|er|dieser|dieses)\b|\bshare it\b",
                    prose,
                    re.I,
                ):
                    continue
                # Each assertion has its own polarity, even when two of them
                # end at the same “both inputs”.
                start = 0
                while scope := _COMBINED_INPUTS.search(prose, start):
                    if not (
                        re.search(
                            r"\b(?:not\s+(?:use\s+)?(?:a\s+)?|nicht\s+(?:für\s+)?|kein(?:e[nmrs]?)?\s+)$",
                            prose[: scope.start()],
                            re.I,
                        )
                        or re.search(
                            r"\b(?:not|nicht)\s+(?:share|gemeinsam|zusammen|geteil)",
                            scope.group(),
                            re.I,
                        )
                    ):
                        failures.append(
                            "Keep the service-written per-input limit without a second scope assertion."
                        )
                        return failures
                    start = scope.start() + 1
    return failures


def check_numbers(
    output: TurnOutput, facts: TurnFacts
) -> tuple[list[str], list[Citation], list[str]]:
    """Bare figure words, plus a search-knowledge digit that no cited chunk holds.

    A title does not license a series digit. `catalogue_name_phrases` still
    blanks that name for the quality citation check; this check does not call
    it. The scan is the same figure word `drop_bare_numbers` removes, so a
    number-only correction passes the re-check. A regulation's own number is
    not one of those words (#443). An ASCII letter glued to a digit ("3-phase")
    is not one of those words: the product-route strip keeps
    it, and flagging it here would send that turn to the template.
    """
    failures: list[str] = []
    citations: list[Citation] = []
    chunk_failures: list[str] = []
    cited_chunk_text = " ".join(
        fact.value
        for fact in facts.facts.values()
        if fact.source == "search-knowledge" and fact.id.endswith(".text")
    )
    for block in output.blocks:
        if isinstance(block, TextBlock):
            texts = [block.text]
        elif isinstance(block, HandoffBlock):
            texts = [block.summary]
        else:
            continue
        for text in texts:
            stripped = PLACEHOLDER.sub(" ", text)
            numbers = droppable_tokens(stripped)
            if numbers:
                failures.append(f"model text contains numbers {numbers!r}")
                citations.extend(
                    Citation(kind="number", ref=token) for token in numbers
                )
                continue
            if not cited_chunk_text:
                continue
            for fact_id in leftover_placeholders(text):
                fact = facts.facts.get(fact_id)
                if fact is None:
                    fact = fact_known(facts, fact_id)
                if fact is None or fact.source != "search-knowledge":
                    continue
                if fact.id.endswith(".text") or fact.id in facts.chunk_ids:
                    continue
                digits = bare_numbers(fact.value)
                if digits and not any(digit in cited_chunk_text for digit in digits):
                    chunk_failures.append(
                        f"number in {fact_id!r} does not appear in a cited chunk"
                    )
    return failures, citations, chunk_failures
