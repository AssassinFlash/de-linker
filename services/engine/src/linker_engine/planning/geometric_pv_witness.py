"""Bounded projection of an existing canonical geometric-PV witness.

The original CAS bytes and hashes do not change. Module rows are validated
individually, so readers can discard the large diagnostic arrays they do not
use instead of materializing the entire annual document.
"""

from __future__ import annotations

import mmap
import re
from collections.abc import Callable
from copy import deepcopy

from .canonical import Json, Object, decode_object
from .errors import VersionUnavailable
from .geometric_pv_modules import ModuleFrame
from .storage import Blobs

_TOKEN = re.compile(rb'"(?:[^"\\]|\\.)*"|[\[\]{}]')


def _repeats(
    data: mmap.mmap,
    start: int,
    end: int,
    row: Object,
    fields: tuple[str, ...],
    rows: list[Json],
    checkpoint: Callable[[], None],
) -> int:
    # Heterogeneous annual rows often differ immediately. Avoid building a
    # large comparison frame when even their first block does not match.
    if data[end : end + 1] != b"," or (
        end - start > 4096 and data[start : start + 4096] != data[end + 1 : end + 4097]
    ):
        return end
    frame = ModuleFrame.from_row(row)
    if frame is None:
        return end
    # Copy each scalar series as a list. Nested JSON must also receive
    # independent mutable children, including for older witness schemas.
    series: dict[str, list[Json]] = {}
    common: Object = {}
    for key in fields:
        if key in ("module_id", "module_ids"):
            continue
        value = row[key]
        if isinstance(value, list) and all(
            not isinstance(item, (dict, list)) for item in value
        ):
            series[key] = value
        else:
            common[key] = value
    while data[end : end + 1] == b",":
        matched = frame.match(data, end + 1)
        if not matched:
            break
        # Both paths honor cancellation before decoding this row's data.
        checkpoint()
        end, literal = matched
        identifier = decode_object(b'{"id":' + literal + b"}")["id"]
        assert isinstance(identifier, str)
        if fields:
            selected = deepcopy(common)
            selected.update((key, values.copy()) for key, values in series.items())
            if "module_id" in fields:
                selected["module_id"] = identifier
            if "module_ids" in fields:
                selected["module_ids"] = [identifier]
            rows.append(selected)
    return end


def project_witness(
    blobs: Blobs,
    sha256: str,
    *,
    module_fields: tuple[str, ...] = (),
    checkpoint: Callable[[], None] = lambda: None,
) -> Object:
    """Verify the whole original blob and retain only requested module fields."""
    with blobs.mapped(sha256) as data:
        stack: list[bytes] = []
        start: int | None = None
        end: int | None = None
        row_start: int | None = None
        previous: int | None = None
        rows: list[Json] = []
        position = 0
        while match := _TOKEN.search(data, position):
            position = match.end()
            token = match.group()
            if token.startswith(b'"'):
                if (
                    len(stack) == 1
                    and token == b'"modules"'
                    and data[match.end() : match.end() + 1] == b":"
                ):
                    if (
                        start is not None
                        or data[match.end() + 1 : match.end() + 2] != b"["
                    ):
                        raise VersionUnavailable("invalid geometric PV module array")
                    start = match.end() + 1
                continue
            if token in (b"{", b"["):
                if start is not None and end is None and len(stack) == 2:
                    if token != b"{" or row_start is not None:
                        raise VersionUnavailable("invalid geometric PV module row")
                    separator = data[
                        (
                            previous if previous is not None else start + 1
                        ) : match.start()
                    ]
                    if separator != (b"," if previous is not None else b""):
                        raise VersionUnavailable(
                            "invalid geometric PV module separator"
                        )
                    row_start = match.start()
                stack.append(token)
                continue
            if (
                not stack
                or (token == b"}" and stack[-1] != b"{")
                or (token == b"]" and stack[-1] != b"[")
            ):
                raise VersionUnavailable("invalid geometric PV witness structure")
            if row_start is not None and len(stack) == 3 and token == b"}":
                checkpoint()
                row = decode_object(data[row_start : match.end()])
                if module_fields:
                    if any(key not in row for key in module_fields):
                        raise VersionUnavailable("incomplete frozen series witness")
                    rows.append({key: row[key] for key in module_fields})
                position = _repeats(
                    data, row_start, position, row, module_fields, rows, checkpoint
                )
                previous, row_start = position, None
            if start is not None and end is None and len(stack) == 2 and token == b"]":
                if (
                    row_start is not None
                    or data[
                        (
                            previous if previous is not None else start + 1
                        ) : match.start()
                    ]
                    != b""
                ):
                    raise VersionUnavailable("invalid geometric PV module array")
                end = match.end()
            stack.pop()
        if start is None or end is None or stack:
            raise VersionUnavailable("incomplete geometric PV witness")
        summary = decode_object(data[:start] + b"[]" + data[end:])
        summary["modules"] = rows
        return summary
