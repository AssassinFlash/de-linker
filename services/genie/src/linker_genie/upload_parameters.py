"""One turn's citations from a partially excluded, verified document.

Work on the original attachment tool's numbered output. Dropping a line before
tagging could reassign its number to an unrelated measurement.
"""

from __future__ import annotations

import re
from typing import Any

_PARAMETER = re.compile(
    r"\b(?:(?:battery|input|output|rated|nominal|ac|dc)[ -]|batterie|eingangs|ausgangs|nenn)*"
    r"(?:(?P<power>power|leistung)|(?P<voltage>voltage|spannung)|(?P<current>current|strom)"
    r"|(?P<capacity>capacity|kapazität)|(?P<frequency>frequency|frequenz)"
    r"|(?P<efficiency>efficiency|wirkungsgrad)|(?P<weight>weight|gewicht)"
    r"|(?P<temperature>temperature|temperatur))\b",
    re.IGNORECASE,
)
_UNITS = {
    "power": {"W", "kW", "Wp", "kWp", "MW"},
    "voltage": {"V", "Vdc", "Vac", "kV"},
    "current": {"A", "mA"},
    "capacity": {"Wh", "kWh", "Ah"},
    "frequency": {"Hz", "kHz"},
    "efficiency": {"%"},
    "weight": {"kg", "g"},
    "temperature": {"°C", "℃"},
}
_PAGE = re.compile(r"--- page \[(n\d+)=(\d+)\] ---")
_MODEL = re.compile(r"\|?\s*(?:model|modell)\s*[:|]?\s+[\w./-]+\s*\|?", re.IGNORECASE)
_ROW = re.compile(
    r"\|?\s*(?P<label>[\w -]+?)\s*(?:\[(?P<unit>[\w%°℃]+)\])?\s*[:|]?\s*"
    r"\[(?P<key>n\d+)=(?P<value>[+\-−]?\d[\d.,]*\s*(?P<measure>[\w%°℃]+))\]\s*\|?"
)


def quantity(label: str) -> str | None:
    found = _PARAMETER.fullmatch(label.strip())
    return found.lastgroup if found else None


def requested(message: str) -> frozenset[str]:
    return frozenset(m.lastgroup for m in _PARAMETER.finditer(message) if m.lastgroup)


def matches_unit(kind: str, value: str) -> bool:
    """A single printed value with a unit appropriate to the requested quantity."""
    scalar = re.fullmatch(r"[+−-]?\d+(?:[.,]\d+)? ([\w%°℃]+)", value)
    return bool(scalar and kind in _UNITS and scalar[1] in _UNITS[kind])


def view(payload: dict[str, Any], allowed: frozenset[str]) -> dict[str, Any] | None:
    """Only complete rows with matching printed units and original figure IDs."""
    text = payload.get("text")
    figures = payload.get("figures")
    if (
        not allowed
        or payload.get("kind") != "document"
        or not isinstance(payload.get("id"), str)
        or not isinstance(payload.get("name"), str)
        or not isinstance(text, str)
        or not isinstance(figures, dict)
        or payload.get("failed")
        or payload.get("purged")
    ):
        return None
    kept: dict[str, str] = {}
    lines: list[str] = []
    headers: list[str] = []
    marker: tuple[str, str] | None = None
    found = False
    for raw in text.splitlines():
        line = raw.strip()
        if page := _PAGE.fullmatch(line):
            marker = (f"{payload['id']}.{page[1]}", page[2])
            headers = [raw]
            continue
        if _MODEL.fullmatch(line):
            headers.append(raw)
            continue
        if len(line) <= 512 and (row := _ROW.fullmatch(line)):
            kind = quantity(row["label"])
            if (
                not kind
                or kind not in allowed
                or row["measure"] not in _UNITS[kind]
                or (row["unit"] and row["unit"] != row["measure"])
            ):
                continue
            key, value = row["key"], row["value"]
            # A table has one page citation. Never let a later heading move
            # that citation or assign the same page to two different rows.
            if marker is not None:
                ref, page_number = marker
                if (
                    (found and payload.get("model"))
                    or figures.get(ref) != page_number
                    or ref in kept
                ):
                    return None
                kept[ref] = page_number
                marker = None
            lines.extend(headers)
            headers = []
            found = True
        else:
            continue
        ref = f"{payload['id']}.{key}"
        if figures.get(ref) != value or ref in kept:
            return None
        kept[ref] = value
        lines.append(raw)
    if not found:
        return None
    return {
        **payload,
        # The file fact itself is citable. A scoped view never quotes a
        # customer-supplied title, while the receipt keeps its original name.
        "name": "PDF" if payload.get("pages") is not None else "Document",
        "text": "\n".join(lines),
        "figures": kept,
        "ratings": [],
        "brand": None,
        "product_type": None,
    }


def scoped_call(
    call: dict[str, Any], allowed: frozenset[str], payload: dict[str, Any] | None
) -> dict[str, Any]:
    return {
        **call,
        "parameter_scope": True,
        "arguments": {
            **call["arguments"],
            "parameters": sorted(allowed),
            "figure_ids": sorted(payload["figures"]) if payload else [],
        },
    }


def for_review(call: dict[str, Any]) -> dict[str, Any] | None:
    """Reapply this turn's permission only after restoring its original file."""
    args = call.get("arguments")
    if "parameter_scope" not in call and not (
        isinstance(args, dict) and ("parameters" in args or "figure_ids" in args)
    ):
        return call  # Legacy or unrestricted call.
    raw = call.get("result")
    if (
        call.get("parameter_scope") is not True
        or call.get("ok") is not True
        or not isinstance(raw, dict)
        or raw.get("earlier")
        or raw.get("purged")
        or not isinstance(args, dict)
        or set(args) != {"id", "parameters", "figure_ids"}
        or not isinstance(args["id"], str)
        or raw.get("id") != args["id"]
    ):
        return None
    parameters = args["parameters"]
    refs = args["figure_ids"]
    if (
        not isinstance(parameters, list)
        or not parameters
        or not all(isinstance(name, str) and name in _UNITS for name in parameters)
        or parameters != sorted(set(parameters))
        or not isinstance(refs, list)
        or not refs
    ):
        return None
    visible = view(raw, frozenset(parameters))
    if not visible or sorted(visible["figures"]) != refs:
        return None
    return {**call, "result": visible}
