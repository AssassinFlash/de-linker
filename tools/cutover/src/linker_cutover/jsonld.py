"""Small JSON-LD readers used by the cutover verification step.

Keeping this parser separate from the deployment steps gives the read-only
schema check a narrow dependency surface.  ``steps`` re-exports the helpers so
existing operators and tests that imported them from the original module keep
working during the migration.
"""

from __future__ import annotations

import json
import re
from collections import Counter
from collections.abc import Iterator


# WordPress writes the ``type`` attribute quoted and in either style, and not
# always first, so neither is assumed here.
_LD_JSON = re.compile(
    r"<script[^>]*type=[\"']?application/ld\+json[\"']?[^>]*>(.*?)</script>",
    re.DOTALL | re.IGNORECASE,
)


def product_nodes(html: str) -> tuple[Counter[str], int]:
    """Count declared types and unreadable JSON-LD blocks on a product page."""
    counts: Counter[str] = Counter()
    unreadable = 0
    for block in _LD_JSON.findall(html):
        try:
            parsed = json.loads(block)
        except json.JSONDecodeError:
            unreadable += 1
            continue
        counts.update(_node_types(parsed))
    return counts, unreadable


def _node_types(value: object) -> Iterator[str]:
    if isinstance(value, dict):
        declared = value.get("@type")
        if isinstance(declared, str):
            yield declared
        elif isinstance(declared, list):
            yield from (item for item in declared if isinstance(item, str))
        for item in value.values():
            yield from _node_types(item)
    elif isinstance(value, list):
        for item in value:
            yield from _node_types(item)
