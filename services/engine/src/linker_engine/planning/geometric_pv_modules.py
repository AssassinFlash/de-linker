"""Canonical fragments shared by adjacent modules with identical diagnostics."""

from __future__ import annotations

import mmap
import re
from dataclasses import dataclass

from .canonical import Object, decode_object, encode
from .errors import InvalidInput

_IDENTIFIER = re.compile(rb'"(?:[^"\\]|\\.)*"')
_IDS = b',"module_ids":['


def _around(row: Object, key: str, last: str) -> tuple[bytes, bytes]:
    """Encode both sides of a contiguous range of top-level sorted keys."""
    before = {k: v for k, v in row.items() if k < key}
    after = {k: v for k, v in row.items() if k > last}
    return (
        encode(before)[:-1] + (b"," if before else b"") + encode(key) + b":",
        (b"," if after else b"") + encode(after)[1:],
    )


@dataclass(frozen=True, slots=True)
class ModuleFrame:
    before: bytes
    after: bytes

    @classmethod
    def from_row(cls, row: Object) -> ModuleFrame | None:
        identifier = row.get("module_id")
        if (
            not isinstance(identifier, str)
            or row.get("module_ids") != [identifier]
            or any("module_id" < key < "module_ids" for key in row)
        ):
            return None
        before, after = _around(row, "module_id", "module_ids")
        return cls(before, b"]" + after)

    def match(self, data: mmap.mmap, start: int) -> tuple[int, str] | None:
        """Accept only an exact byte match around two identical, valid JSON IDs."""
        offset = start + len(self.before)
        if data[start:offset] != self.before:
            return None
        literal = _IDENTIFIER.match(data, offset)
        if not literal:
            return None
        second = _IDS + literal.group()
        offset = literal.end() + len(second)
        end = offset + len(self.after)
        if data[literal.end() : offset] != second or data[offset:end] != self.after:
            return None
        identifier = decode_object(b'{"id":' + literal.group() + b"}")["id"]
        assert isinstance(identifier, str)
        return end, identifier


def encode_with_modules(
    document: Object, modules: list[tuple[str, ModuleFrame]]
) -> bytes:
    """Insert finished modules in canonical key order without expanding their arrays."""
    if "modules" in document:
        raise InvalidInput("duplicate module witness")
    before, after = _around(document, "modules", "modules")
    pieces = [before, b"["]
    for index, (identifier, frame) in enumerate(modules):
        if index:
            pieces.append(b",")
        literal = encode(identifier)
        pieces.extend((frame.before, literal, _IDS, literal, frame.after))
    pieces.extend((b"]", after))
    return b"".join(pieces)
