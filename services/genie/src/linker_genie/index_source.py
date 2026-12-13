"""Select the published database for one process or server lifespan."""

from __future__ import annotations

import os
from collections.abc import Callable
from pathlib import Path
from typing import TYPE_CHECKING

if TYPE_CHECKING:
    from linker_genie.retrieval import DocumentIndex


DEFAULT_INDEX = Path("/opt/linker-genie/index/current/index.sqlite")


def configured_index() -> Path:
    # Pin the site's link, never the link target. Each read observes activation.
    return Path(os.environ.get("GENIE_INDEX", str(DEFAULT_INDEX)))


def select_index(
    link: Path,
    previous: DocumentIndex | None,
    opener: Callable[[Path], DocumentIndex],
) -> DocumentIndex:
    """Reopen on switch while the caller holds the knowledge search lock."""
    path = link.resolve(strict=True)
    if previous is not None and previous.path == path:
        return previous
    replacement = opener(path)
    if previous is not None:
        previous.close()
    return replacement
