"""Keep one server's startup settings across ASGI calls, streams and worker threads."""

from __future__ import annotations

import os
from collections.abc import Callable, Iterator, Mapping
from contextlib import contextmanager
from contextvars import ContextVar
from dataclasses import dataclass, field
from types import MappingProxyType

_KEYS = (
    "LINKER_GENIE_WORK_MODE",
    "LINKER_GENIE_WORK_PATH",
    "GENIE_SERVICE_TOKEN",
    "GENIE_CHAT_ORIGIN",
    "LINKER_GENIE_CHAT_SECRET",
    "LINKER_PROVIDER_BUDGET_MODE",
    "LINKER_PROVIDER_BUDGET_PATH",
    "LINKER_GENIE_ASSESS_DETERMINISTIC",
    "GENIE_MODEL",
    "GENIE_API_KEY",
    "GENIE_BASE_URL",
    "DEEPSEEK_API_KEY",
    "DEEPSEEK_BASE_URL",
    "OPENROUTER_API_KEY",
    "OPENROUTER_BASE_URL",
    "GEMINI_API_KEY",
    "GEMINI_API_KEY_FALLBACK",
)
_current: ContextVar[SiteConfig | None] = ContextVar("genie_site", default=None)


@dataclass(frozen=True)
class SiteConfig:
    values: Mapping[str, str] = field(repr=False)

    @classmethod
    def capture(cls) -> SiteConfig:
        return cls(
            MappingProxyType({k: os.environ[k] for k in _KEYS if k in os.environ})
        )

    @contextmanager
    def activate(self) -> Iterator[None]:
        token = _current.set(self)
        try:
            yield
        finally:
            _current.reset(token)


def environment() -> Mapping[str, str]:
    """Standalone commands read their process settings without an ASGI lifespan."""
    site = _current.get()
    return site.values if site is not None else os.environ


def at_site[**P, T](operation: Callable[P, T]) -> Callable[P, T]:
    """Plain worker threads do not inherit the submitting task's context."""
    site = _current.get()
    return site.activate()(operation) if site is not None else operation
