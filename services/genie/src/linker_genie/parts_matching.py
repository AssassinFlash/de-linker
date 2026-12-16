"""Match approved catalogue rows and apply the customer’s line-by-line decisions."""

from __future__ import annotations

import re
from dataclasses import dataclass, replace
from typing import Any, Literal

from linker_genie.lexicon import Match, Vocabulary
from linker_genie.parts_input import Parsed, _column_count
from linker_genie.schema import (
    PartsAdd,
    PartsCandidate,
    PartsItem,
    PartsStatus,
    TurnMessage,
)

# Products a row's confirmation offers: search-products shows six cards
# (routing.contract.SEARCH_LIMIT), and six labels fit the card at 390 px in two columns
# (docs/acceptance/2026-10-19/251).
MAX_OPTIONS = 6


SourceKind = Literal["text", "table", "photo"]


@dataclass(frozen=True)
class Source:
    """The list a turn works on: its rows, where they came from, and since when."""

    kind: SourceKind
    parsed: tuple[Parsed, ...]
    # The user-message index the list was pasted at (text), or the index of the
    # message that carried the file; answers before it are not about this list.
    since: int
    reading_id: str | None = None
    truncated: bool = False
    phase_question: bool = False
    unreadable: bool = False


def _model_ids(text: str, vocabulary: Vocabulary) -> set[int]:
    return {
        product_id
        for match in vocabulary.match(text)
        if match.kind == "model"
        for product_id in match.product_ids
    }


def _fits(row: Row, product_id: int, vocabulary: Vocabulary) -> bool:
    """Whether a typed model is an answer to this row: an option, or its family."""
    if any(option.product_id == product_id for option in row.options):
        return True
    series = {match.value for match in row.matches if match.kind == "series"}
    if series and vocabulary.series_of.get(product_id, set()) & series:
        return True
    brands = {match.value for match in row.matches if match.kind == "brand"}
    if brands and vocabulary.brand_of.get(product_id, set()) & brands:
        return True
    devices = {match.value for match in row.matches if match.kind == "category"}
    return bool(devices and vocabulary.device_class.get(product_id) in devices)


@dataclass(frozen=True)
class Row:
    """One list row and what code decided about it."""

    line: int
    text: str
    quantity: int
    status: PartsStatus
    product_id: int | None = None
    label: str | None = None
    options: tuple[PartsCandidate, ...] = ()
    matches: tuple[Match, ...] = ()

    @property
    def needs_quantity(self) -> bool:
        return self.status == "uncertain" and self.quantity < 1


_SINGLE = re.compile(r"\b(?:single[- ]phase|einphasig\w*)\b", re.I)
_THREE = re.compile(r"\b(?:three[- ]phase|dreiphasig\w*)\b", re.I)


def asks_phase(line: str) -> bool:
    return bool(
        line.endswith("?")
        and re.search(r"\b(?:inverters?|wechselrichter(?:n|s)?)\b", line, re.I)
        and (_SINGLE.search(line) or _THREE.search(line))
    )


def _phases(rows: list[Row], vocabulary: Vocabulary) -> tuple[tuple[int, str], ...]:
    """Use a published phase or an explicit product title, never infer from a code."""
    found: dict[int, tuple[int, str]] = {}
    for row in rows:
        pid = row.product_id
        if row.status != "matched" or pid is None or pid in found:
            continue
        if vocabulary.device_class.get(pid) != "inverters" or not vocabulary.labels.get(
            pid
        ):
            continue
        title = vocabulary.names.get(pid, "")
        evidence = {
            phase
            for phase, marker in ((1, _SINGLE), (3, _THREE))
            if marker.search(title)
        }
        if pid in vocabulary.phase:
            evidence.add(vocabulary.phase[pid])
        phase = evidence.pop() if len(evidence) == 1 else 0
        found[pid] = (phase if phase in (1, 3) else 0, vocabulary.labels[pid])
    return tuple(found.values())


@dataclass(frozen=True)
class PartsList:
    """A parsed and matched list: its rows and the one cart write they allow."""

    rows: tuple[Row, ...]
    truncated: bool = False
    phases: tuple[tuple[int, str], ...] | None = None
    unreadable: bool = False

    def without_products(self, excluded: set[int], vocabulary: Vocabulary) -> PartsList:
        """Keep the buyer's individual input lines, without disclosing catalogue facts."""
        if not excluded:
            return self
        rows = [
            Row(row.line, f"{row.text} ×\u00a0{row.quantity}", row.quantity, "missing")
            if row.status == "matched" and row.product_id in excluded
            else row
            for row in self.rows
        ]
        return replace(
            self,
            rows=tuple(rows),
            phases=_phases(rows, vocabulary) if self.phases is not None else None,
        )

    @property
    def ask_line(self) -> int | None:
        return next((row.line for row in self.rows if row.status == "uncertain"), None)

    @property
    def add(self) -> PartsAdd | None:
        """The confirmed rows as one WooCommerce write, merged by product.

        While a row still needs the customer's answer there is no add: the list
        is settled first ("有疑问的行逐条问；确认后一次加入"), so one click never
        writes a half-answered list.
        """
        return None if self.truncated or self.unreadable else self.preview

    @property
    def preview(self) -> PartsAdd | None:
        """Show checked quantities even if the rest of a file was not read."""
        if any(
            row.status == "uncertain" or (row.status == "matched" and row.quantity < 1)
            for row in self.rows
        ):
            return None
        items: dict[int, int] = {}
        rows = 0
        for row in self.rows:
            if row.status != "matched" or row.product_id is None:
                continue
            items[row.product_id] = items.get(row.product_id, 0) + row.quantity
            rows += 1
        if not items:
            return None
        return PartsAdd(
            items=[
                PartsItem(product_id=product_id, quantity=quantity)
                for product_id, quantity in items.items()
            ],
            products=len(items),
            rows=rows,
        )


def build(
    source: Source,
    messages: list[TurnMessage],
    vocabulary: Vocabulary,
    *,
    unavailable_rows: set[str] | None = None,
) -> PartsList:
    """The list's rows with the customer's answers applied (module docstring)."""
    rows = [
        Row(number, parsed.text, parsed.quantity, "missing")
        if unavailable_rows and parsed.text in unavailable_rows
        else _row(number, parsed, vocabulary)
        for number, parsed in enumerate(source.parsed, start=1)
    ]
    for message in messages[source.since + 1 :]:
        if message.role != "user":
            continue
        rows = _answer(rows, message.content, vocabulary)
    phases = _phases(rows, vocabulary) if source.phase_question else None
    return PartsList(tuple(rows), source.truncated, phases, source.unreadable)


def _row(number: int, parsed: Parsed, vocabulary: Vocabulary) -> Row:
    matches = tuple(vocabulary.match(parsed.text))
    models = [match for match in matches if match.kind == "model"]
    ids = sorted({pid for match in models for pid in match.product_ids})
    if parsed.quantity < 1 or (ids and asks_phase(parsed.text)):
        return _uncertain(number, parsed, set(ids), vocabulary, matches)
    if len(ids) == 1:
        return _matched(number, parsed, ids[0], vocabulary, matches)
    if len(ids) > 1:
        return _uncertain(number, parsed, set(ids), vocabulary, matches)
    brands = [match for match in matches if match.kind == "brand"]
    series = [match for match in matches if match.kind == "series"]
    categories = [match for match in matches if match.kind == "category"]
    candidates: set[int] = set()
    if series:
        for match in series:
            candidates |= vocabulary.series_members.get(match.value, set())
        if brands:
            slugs = {match.value for match in brands}
            filtered = {
                pid for pid in candidates if vocabulary.brand_of.get(pid, set()) & slugs
            }
            # A brand that does not belong to the family is more likely a typo in
            # the brand than a reason to drop the family: the family stays.
            candidates = filtered or candidates
    elif brands:
        for match in brands:
            candidates |= vocabulary.brand_members.get(match.value, set())
    if categories and not series:
        # A category word narrows a brand ("SAJ inverter") or stands alone.
        devices = {
            pid
            for match in categories
            for pid, device in vocabulary.device_class.items()
            if device == match.value
        }
        candidates = (candidates & devices) or candidates or devices
    if len(candidates) == 1:
        return _matched(number, parsed, candidates.pop(), vocabulary, matches)
    if candidates:
        return _uncertain(number, parsed, candidates, vocabulary, matches)
    return Row(number, parsed.text, parsed.quantity, "missing", None, None, (), matches)


def _matched(
    number: int,
    parsed: Parsed,
    product_id: int,
    vocabulary: Vocabulary,
    matches: tuple[Match, ...],
) -> Row:
    return Row(
        number,
        parsed.text,
        parsed.quantity,
        "matched",
        product_id,
        vocabulary.labels.get(product_id, str(product_id)),
        (),
        matches,
    )


def _uncertain(
    number: int,
    parsed: Parsed,
    candidates: set[int],
    vocabulary: Vocabulary,
    matches: tuple[Match, ...],
) -> Row:
    ordered = sorted(candidates, key=lambda pid: (vocabulary.labels.get(pid, ""), pid))
    return Row(
        number,
        parsed.text,
        parsed.quantity,
        "uncertain",
        None,
        None,
        tuple(_candidate(pid, vocabulary) for pid in ordered[:MAX_OPTIONS]),
        matches,
    )


def _candidate(product_id: int, vocabulary: Vocabulary) -> PartsCandidate:
    return PartsCandidate(
        product_id=product_id,
        label=vocabulary.labels.get(product_id, str(product_id)),
        name=vocabulary.names.get(product_id, ""),
    )


def _answer(rows: list[Row], text: str, vocabulary: Vocabulary) -> list[Row]:
    """The customer's message applied to the first open row it answers."""
    line = _row_number(text)
    target = next(
        (
            index
            for index, row in enumerate(rows)
            if line is not None and row.line == line
        ),
        None,
    )
    if target is None and line is None:
        target = next(
            (index for index, row in enumerate(rows) if row.status == "uncertain"),
            None,
        )
    if target is None:
        return rows
    row = rows[target]
    if line is not None and row.status != "uncertain":
        # A line number that names a settled row is not an answer to it.
        return rows
    rest = _ROW_ANSWER.sub("", text) if line is not None else text
    if skip(rest):
        return [*rows[:target], _replace(row, status="skipped"), *rows[target + 1 :]]
    if row.quantity < 1:
        # A model confirmation cannot silently turn a missing count into one.
        count = _column_count(rest) if line is not None else 0
        if not count:
            return rows
        confirmed = _row(row.line, Parsed(row.text, count), vocabulary)
        return [*rows[:target], confirmed, *rows[target + 1 :]]
    ids = _model_ids(rest, vocabulary)
    if len(ids) != 1:
        return rows
    product_id = ids.pop()
    if line is None and not _fits(row, product_id, vocabulary):
        # An unnumbered short message that names another product is not an
        # answer to the open row (it is a normal turn).
        return rows
    return [
        *rows[:target],
        _matched(
            row.line,
            Parsed(row.text, row.quantity),
            product_id,
            vocabulary,
            row.matches,
        ),
        *rows[target + 1 :],
    ]


def _replace(row: Row, **changes: Any) -> Row:
    return replace(row, **changes)


_ROW_ANSWER = re.compile(
    r"^\s*(?:row|line|zeile|position|pos\.?)\s*\d+\s*[:：-]\s*", re.IGNORECASE
)
_SKIP = re.compile(
    r"^\s*(?:skip(?: this)?|not now|leave (?:this|it) out|"
    r"(?:diese zeile )?(?:überspringen|ueberspringen)|später|spaeter|nicht jetzt)\b",
    re.IGNORECASE,
)


def skip(text: str) -> bool:
    """Whether the message sets the open row aside."""
    return bool(_SKIP.match(text))


def _row_number(text: str) -> int | None:
    found = _ROW_ANSWER.match(text)
    if not found:
        return None
    digits = re.search(r"\d+", found.group(0))
    return int(digits.group(0)) if digits else None
