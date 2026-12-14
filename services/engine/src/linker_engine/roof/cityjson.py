"""Read CityJSON surface boundaries and their semantic labels together."""

from __future__ import annotations

from collections.abc import Iterator
from typing import Any


def _is_ring(value: Any) -> bool:
    return (
        isinstance(value, list) and bool(value) and all(type(i) is int for i in value)
    )


def surface_rings(geometry: dict[str, Any], kind: str) -> Iterator[list[int]]:
    """Select faces from exterior shells, including older unlabelled surveys."""
    allowed: set[int] | None = None
    values = None
    if "semantics" in geometry:
        semantics = geometry["semantics"]
        if not isinstance(semantics, dict) or not isinstance(
            semantics.get("surfaces"), list
        ):
            return
        allowed = {
            i
            for i, label in enumerate(semantics["surfaces"])
            if isinstance(label, dict) and label.get("type") == kind
        }
        values = semantics.get("values")

    # CityJSON 2.0 §3.2. Only the first shell of each solid is outside.
    shell_depth = {"Solid": 0, "MultiSolid": 1, "CompositeSolid": 1}.get(
        str(geometry.get("type"))
    )

    def visit(node: Any, labels: Any, depth: int) -> Iterator[list[int]]:
        if not isinstance(node, list) or not node:
            return
        if _is_ring(node[0]):
            if allowed is not None and (
                type(labels) is not int or labels not in allowed
            ):
                return
            # Geometry adoption accepts one exterior ring. A courtyard cannot
            # be filled in or offered as a separate roof.
            if len(node) == 1:
                yield node[0]
            return
        # Each surface has one index at the same path in semantics.values.
        if allowed is not None and (
            not isinstance(labels, list) or len(labels) != len(node)
        ):
            return
        for index, child in enumerate(node):
            if depth == shell_depth and index:
                break
            yield from visit(
                child, labels[index] if allowed is not None else None, depth + 1
            )

    yield from visit(geometry.get("boundaries"), values, 0)
