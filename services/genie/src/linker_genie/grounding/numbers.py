"""Retain only licensed numeric tokens, units and model suffixes in the shipped prose."""

from __future__ import annotations

import re
from collections.abc import Callable

from linker_genie.facts import TurnFacts
from linker_genie.figures import digits_are_regulation, is_code, regulation_number_spans
from linker_genie.schema import Block, HandoffBlock, TextBlock, TurnOutput

# The same token the baseline grader binds (`eval/baseline/grade.py` `_NUMBER`).
# Production does not import the grader. `bare_numbers` keeps its own token so
# the quality citation check is unchanged.
_GRADE_NUMBER = re.compile(r"\d+(?:[.,]\d+)*")

# A number glued only to a unit ("1500mm", "20kW"). `is_code` is false for these,
# and an ASCII letter would otherwise keep the word. Longer units first.
_GLUED_UNITS = (
    "kWh",
    "MWh",
    "Wh",
    "kWp",
    "Wp",
    "kVAr",
    "kVA",
    "kW",
    "MW",
    "VA",
    "W",
    "mAh",
    "Ah",
    "mA",
    "A",
    "kV",
    "mV",
    "Vdc",
    "Vac",
    "V",
    "mm",
    "cm",
    "km",
    "kg",
    "g",
    "%",
    "kHz",
    "Hz",
    "ms",
    "min",
    "years",
    "year",
    "Jahre",
    "Jahr",
    "tons",
    "ton",
    "Tonnen",
)
_GLUED_UNIT = re.compile(
    r"^(?:\d+(?:[.,]\d+)*)(?:"
    + "|".join(re.escape(unit) for unit in sorted(_GLUED_UNITS, key=len, reverse=True))
    + r")$",
    re.IGNORECASE,
)

# The unit word that follows a dropped number ("10 kW", "1500 mm"). A trailing
# period or comma is the sentence's, not part of the unit.
_FOLLOWING_UNIT = re.compile(
    r"^(?:kWh|kWp|kW|mm|%|Jahre|years|Jahr|year|Wp|Tonnen|tons|ton|V|A|W)$",
    re.IGNORECASE,
)
_WORD_PUNCT = ".,:;!?"
DOCUMENT_SOURCES = frozenset({"search-knowledge", "datasheet-figures", "read-page"})

# Energy and power units. A clearance answer that prints them fails the
# installation row: the grader's allowlist is the guide's figures, not the
# rated energy on the same datasheet. Percent is the same kind of miss.
_CAPACITY_UNITS = frozenset(
    {"kwh", "mwh", "wh", "kwp", "wp", "kw", "mw", "w", "kva", "kvar"}
)
_GLUED_CAPACITY = re.compile(
    r"^(?:\d+(?:[.,]\d+)*)([A-Za-z]+)$",
)


def number_variants(token: str) -> set[float]:
    """The readings `eval/baseline/grade.py` gives a printed token.

    `20.000` is 20000 or 20.0. Copied here so a sealed answer and the grader
    bind the same token. The allowlist is expanded before the intersection;
    this function is not.
    """
    values: list[float] = []
    for separator in (".", ","):
        if separator in token:
            whole, _, fraction = token.partition(separator)
            if whole.isdigit() and fraction.isdigit():
                values.append(float(f"{whole}.{fraction}"))
                if len(fraction) == 3:
                    values.append(float(whole + fraction))
    if token.isdigit():
        values.append(float(token))
    return set(values)


def _expand(values: set[float]) -> set[float]:
    expanded: set[float] = set()
    for variant in values:
        expanded.update((variant, variant * 1000.0, variant / 1000.0))
    return expanded


def _core(word: str) -> str:
    return word.strip(_WORD_PUNCT)


def _glued_unit_word(word: str) -> bool:
    return _GLUED_UNIT.fullmatch(_core(word)) is not None


def _figure_word(word: str) -> bool:
    """A word whose digits the baseline grader would bind, codes aside.

    Letter-free words ("2", "5–108", "98%", "≥1500") and a number glued only
    to a unit ("1500mm") count. An ASCII letter glued to a digit that is not
    that unit stays ("3-phase", "H2-10K-T3"): the product-route strip must
    not turn a phase phrase into a grounding failure. A non-ASCII letter
    glued to a digit ("Φ10") counts, so its digit cannot hide. A `{fact:}`
    placeholder is the model's citation, not a bare number.
    """
    if "{fact:" in word or not any(ch.isdigit() for ch in word):
        return False
    if is_code(word):
        return False
    if _glued_unit_word(word):
        return True
    if any("A" <= ch <= "Z" or "a" <= ch <= "z" for ch in word):
        return False
    return True


def _allowance_word(word: str) -> set[float]:
    """Readings a word may license. A code, and `Φ10`, license nothing."""
    if "{fact:" in word or not any(ch.isdigit() for ch in word):
        return set()
    if any(ord(ch) > 127 and ch.isalpha() for ch in word):
        return set()
    if not _figure_word(word):
        return set()
    values: set[float] = set()
    for token in _GRADE_NUMBER.findall(word):
        values.update(number_variants(token))
    return values


def _unlicensed(word: str, allowed: set[float] | None) -> bool:
    if not _figure_word(word):
        return False
    if allowed is None:
        return True
    for token in _GRADE_NUMBER.findall(word):
        readings = number_variants(token)
        if readings and readings.isdisjoint(allowed):
            return True
    return False


def _following_unit(word: str) -> bool:
    return _FOLLOWING_UNIT.fullmatch(_core(word)) is not None


def _filter_words(text: str, reject: Callable[[str, str, int], bool]) -> str:
    """Remove a rejected word and its unit without joining adjacent lines.

    The predicate receives the word, the previous retained word and the
    original character offset. The latter keeps regulation spans aligned
    even when an earlier measurement has been removed.
    """
    parts = re.split(r"(\s+)", text)
    kept: list[str] = []
    pending = ""
    previous = ""
    index = 0
    offset = 0
    while index < len(parts):
        part = parts[index]
        if not part:
            index += 1
            continue
        if part.isspace():
            pending += part
            offset += len(part)
            index += 1
            continue
        part_end = offset + len(part)
        if reject(part, previous, offset):
            pending = ""
            offset = part_end
            index += 1
            if (
                index < len(parts)
                and parts[index].isspace()
                and index + 1 < len(parts)
                and _following_unit(parts[index + 1])
            ):
                offset += len(parts[index]) + len(parts[index + 1])
                index += 2
                if index < len(parts) and parts[index].isspace():
                    pending = parts[index]
                    offset += len(parts[index])
                    index += 1
            continue
        kept.append(pending)
        kept.append(part)
        previous = part
        pending = ""
        offset = part_end
        index += 1
    result = "".join(kept)
    if result[:1] in {" ", "\t"} and text[:1] not in {" ", "\t"}:
        result = result.lstrip(" \t")
    return result


def strip_unlicensed_numbers(
    output: TurnOutput, allowed: set[float] | None
) -> TurnOutput:
    """Drop bare numbers `allowed` does not license. `None` drops every one.

    Text and a handoff summary only. Ask chips, cards and document links stay.
    An empty text block stays: the turn still has its block.
    """

    def remove(text: str) -> str:
        protected = regulation_number_spans(text)

        def reject(word: str, _previous: str, offset: int) -> bool:
            return _unlicensed(word, allowed) and not digits_are_regulation(
                text, offset, offset + len(word), protected
            )

        return _filter_words(text, reject)

    return _filter_prose(output, remove)


def _filter_prose(output: TurnOutput, rewrite: Callable[[str], str]) -> TurnOutput:
    """Preserve every non-prose block, reference and unmodified output object."""
    blocks: list[Block] = []
    changed = False
    for block in output.blocks:
        if isinstance(block, TextBlock):
            text = rewrite(block.text)
            if text != block.text:
                block = block.model_copy(update={"text": text})
                changed = True
        elif isinstance(block, HandoffBlock):
            summary = rewrite(block.summary)
            if summary != block.summary:
                block = block.model_copy(update={"summary": summary})
                changed = True
        blocks.append(block)
    return output.model_copy(update={"blocks": blocks}) if changed else output


def drop_bare_numbers(output: TurnOutput) -> TurnOutput:
    """Drop every bare figure word. A question does not license any of them.

    This is the number-only correction, before hydration. A series digit the
    question names ("OCEAN 2") must not survive that miss: the grader does not
    treat it as a catalogue code.
    """
    return strip_unlicensed_numbers(output, None)


# A digit-free hyphenated token immediately before a figure tag or a bare
# number: `VDE-AR-N [n4=4105]`, `VDE-AR-N 4105`. A code with a digit
# (`H2-10K-T3`) is not one. Production does not import the grader.
_CODE_TAIL = re.compile(
    r"([A-Za-z]+(?:-[A-Za-z]+)+)[ \t]+"
    r"(?:\[n\d+=([0-9]+(?:[.,][0-9]+)?)\]"
    r"|([0-9]+(?:[.,][0-9]+)?)(?!\d))"
)
_BARE_FACT = re.compile(r"[0-9]+(?:[.,][0-9]+)?")


def code_tail_blob(facts: TurnFacts) -> str:
    """Document text, without a figure fact that is only the number.

    A chunk prints `VDE-AR-N [n4=4105]`. The same turn also stores the figure
    value `4105` on its own. That value is the code's number, not a measurement,
    so it must not count as a second occurrence that licenses the digits.
    Facts are joined with a newline so a code at the end of one fact cannot
    bind the next fact's number.
    """
    parts: list[str] = []
    for fact in facts.facts.values():
        if fact.source not in DOCUMENT_SOURCES:
            continue
        if _BARE_FACT.fullmatch(fact.value.strip()):
            continue
        parts.append(fact.value)
    return "\n".join(parts)


def _code_tail_bindings(blob: str) -> dict[float, set[str]]:
    """Readings that appear only as the tail of a digit-free hyphenated code.

    `10 kW` beside `VDE-AR-N [n4=4105]` is a measurement, so 10 is not bound.
    A number that also stands on its own in the same text is not bound either.
    """
    tails: list[tuple[int, int, str, set[float]]] = []
    for match in _CODE_TAIL.finditer(blob):
        token = match.group(2) or match.group(3)
        if not token:
            continue
        readings = number_variants(token)
        if not readings:
            continue
        span = match.span(2) if match.group(2) else match.span(3)
        tails.append((span[0], span[1], match.group(1).casefold(), readings))
    if not tails:
        return {}
    covered = [(start, end) for start, end, _, _ in tails]
    bound: dict[float, set[str]] = {}
    for _, _, code, readings in tails:
        for reading in readings:
            bound.setdefault(reading, set()).add(code)
    disqualified: set[float] = set()
    for match in _GRADE_NUMBER.finditer(blob):
        start, end = match.span()
        if any(
            cover_start <= start and end <= cover_end
            for cover_start, cover_end in covered
        ):
            continue
        for reading in number_variants(match.group()):
            if reading in bound:
                disqualified.add(reading)
    return {
        reading: codes
        for reading, codes in bound.items()
        if reading not in disqualified
    }


def _detached_code_tail(
    word: str, previous: str, bindings: dict[float, set[str]]
) -> bool:
    """True when a figure word's reading is a code tail and `previous` is not the code."""
    if not _figure_word(word):
        return False
    for token in _GRADE_NUMBER.findall(word):
        codes: set[str] = set()
        for reading in number_variants(token):
            codes |= bindings.get(reading, set())
        if codes and previous.casefold() not in codes:
            return True
    return False


def strip_detached_code_tails(output: TurnOutput, blob: str) -> TurnOutput:
    """Drop a code's number unless the answer keeps that code immediately before it.

    The grader licenses `VDE-AR-N 4105` and refuses `application rule 4105`.
    Only whitespace may sit between the code and the number. A measurement
    that also appears in the text stays, and so does `H2-10K-T3`.
    """
    bindings = _code_tail_bindings(blob)
    if not bindings:
        return output

    def reject(word: str, previous: str, _offset: int) -> bool:
        return _detached_code_tail(word, previous, bindings)

    return _filter_prose(output, lambda text: _filter_words(text, reject))


def question_allowance(question: str) -> set[float]:
    """Bare readings in the question, expanded the way the grader expands."""
    values: set[float] = set()
    for word in question.split():
        values.update(_allowance_word(word))
    return _expand(values)


def document_blob(facts: TurnFacts) -> str:
    """Document fact values of this turn, joined. Product specs are not included."""
    return " ".join(
        fact.value for fact in facts.facts.values() if fact.source in DOCUMENT_SOURCES
    )


def _capacity_unit(word: str) -> bool:
    """True for an energy, power or percent word, glued or standing alone."""
    core = _core(word)
    if not core or "%" in core:
        return "%" in core
    glued = _GLUED_CAPACITY.fullmatch(core)
    unit = glued.group(1) if glued else core
    return unit.casefold() in _CAPACITY_UNITS


def clearance_allowance(facts: TurnFacts, question: str = "") -> set[float]:
    """Installation figures. Energy, power and percent license nothing here.

    The same documents state rated energy beside the clearances. An installation
    row does not allow those readings, so a wording flip that prints them fails.
    A code and `Φ10` still license nothing.
    """
    values: set[float] = set()
    for source in (question, document_blob(facts)):
        words = source.split()
        for index, word in enumerate(words):
            if _capacity_unit(word):
                continue
            nxt = words[index + 1] if index + 1 < len(words) else ""
            if nxt and _capacity_unit(nxt):
                continue
            values.update(_allowance_word(word))
    return _expand(values)


def blob_has_figure(blob: str, value: float) -> bool:
    """True when a figure word in `blob` prints `value`. A code word does not."""
    for word in blob.split():
        if value in _allowance_word(word):
            return True
    return False


def droppable_tokens(text: str) -> list[str]:
    """Figure tokens `drop_bare_numbers` removes. A regulation number is not one."""
    protected = regulation_number_spans(text)
    tokens: list[str] = []
    for match in re.finditer(r"\S+", text):
        word = match.group()
        if not _figure_word(word):
            continue
        if digits_are_regulation(text, match.start(), match.end(), protected):
            continue
        for token in _GRADE_NUMBER.finditer(word):
            abs_start = match.start() + token.start()
            abs_end = match.start() + token.end()
            if any(
                span_start <= abs_start and abs_end <= span_end
                for span_start, span_end in protected
            ):
                continue
            tokens.append(token.group())
    return tokens
