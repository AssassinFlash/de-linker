"""Build one reviewable parts source from the files in a single customer turn."""

from __future__ import annotations

from linker_genie.lexicon import Vocabulary
from linker_genie.parts_input import MAX_ROWS, SHEET_BREAK, Parsed, parse_table
from linker_genie.parts_matching import Source
from linker_genie.schema import AttachmentReading, TurnMessage


def rows_of_reading(reading: AttachmentReading) -> list[list[str]]:
    """A CSV/Excel reading's table: its text is tab-separated rows (attachments.py)."""
    rows: list[list[str]] = []
    for line in reading.text.splitlines():
        if line != SHEET_BREAK and line.startswith("[") and line.endswith("]"):
            continue
        rows.append(line.split("\t"))
    return rows


def _carried_at(messages: list[TurnMessage], reading: AttachmentReading) -> int:
    """The index of the message that carried a file ("Attached: <name>"), else 0."""
    for index in range(len(messages) - 1, -1, -1):
        if messages[index].role == "user" and reading.name in messages[index].content:
            return index
    return 0


def tables_from(batch: list[AttachmentReading], since: int) -> Source:
    """Parse each sheet with its own headers, then apply one shared row limit."""
    rows: list[Parsed] = []
    truncated = False
    unreadable = False
    for reading in batch:
        parsed = (
            []
            if reading.failed
            else parse_table(
                rows_of_reading(reading), MAX_ROWS, truncated=reading.truncated
            )
        )
        unreadable |= not parsed
        truncated |= reading.truncated or len(rows) + len(parsed) > MAX_ROWS
        rows.extend(parsed[: MAX_ROWS - len(rows)])
    return Source(
        "table", tuple(rows), since, batch[-1].id, truncated, unreadable=unreadable
    )


def previous_tables(
    messages: list[TurnMessage], readings: list[AttachmentReading]
) -> Source | None:
    """Restore only the files from the last list turn, even on repeated filenames."""
    tables = [r for r in readings if r.kind == "list"]
    if not tables:
        return None
    last = tables[-1]
    since = _carried_at(messages, last)
    # The proxy preserves each attachment as a separate [filename] line.
    # Legacy single-file messages used a free-text description instead.
    lines = messages[since].content.splitlines() if messages else []
    names = [
        s[1:-1]
        for s in lines
        if s.startswith("[")
        and s.endswith("]")
        and s.lower().endswith((".xlsx]", ".csv]"))
    ]
    if not names or names[-1] != last.name:
        return tables_from([last], since)
    batch = tables[-len(names) :]
    if [item.name for item in batch] != names:
        return Source("table", (), since, last.id, unreadable=True)
    return tables_from(batch, since)


def photo_source(
    readings: list[AttachmentReading], vocabulary: Vocabulary, since: int
) -> Source:
    """Use identified models or readable product lines for an individual nameplate."""
    lines = [Parsed(r.model, 1) for r in readings if r.model and not r.failed]
    if not lines:
        lines = [
            Parsed(line.strip(), 1)
            for r in readings
            if not r.failed
            for line in r.text.splitlines()
            if vocabulary.match(line)
        ][:MAX_ROWS]
    return Source("photo", tuple(lines), since)
