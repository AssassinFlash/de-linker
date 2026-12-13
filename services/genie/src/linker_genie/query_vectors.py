"""Bound encoder work independently from serialized index reads."""

from __future__ import annotations

import logging
import threading
import time
from concurrent.futures import Future, ThreadPoolExecutor
from contextlib import AbstractContextManager, nullcontext

from linker_genie.embedding import Embedder, GeminiEmbedder

_WORKERS = ThreadPoolExecutor(max_workers=4, thread_name_prefix="genie-query")
_SLOTS = threading.BoundedSemaphore(4)
CIRCUIT_SECONDS = 60
log = logging.getLogger(__name__)


class QueryVectors:
    """One index generation. Only the encoding may be shared, never permissions or hits."""

    def __init__(self) -> None:
        self._guard = threading.Lock()
        self._pending: dict[object, Future[bytes]] = {}
        self._retiring: GeminiEmbedder | None = None
        self._retry_at = 0.0

    def available(self) -> bool:
        with self._guard:
            return time.monotonic() >= self._retry_at

    def retire(self, encoder: Embedder | None) -> None:
        if isinstance(encoder, GeminiEmbedder):
            with self._guard:
                if self._pending:
                    self._retiring = encoder
                    return
            encoder.close()

    def _done(self, key: object) -> None:
        _SLOTS.release()
        with self._guard:
            del self._pending[key]
            if self._pending or not self._retiring:
                return
            retiring, self._retiring = self._retiring, None
        retiring.close()

    def encode(
        self,
        encoder: Embedder,
        query: str,
        *,
        fresh: bool,
        timeout: float,
        waiting: AbstractContextManager[None] | None,
    ) -> bytes | None:
        key = object() if fresh else query
        with self._guard:
            if time.monotonic() < self._retry_at:
                return None
            task = self._pending.get(key)
            submitted = task is None
            if task is None:
                if not _SLOTS.acquire(blocking=False):
                    log.warning("genie.retrieval.embed_busy_fallback_fts5")
                    return None
                try:
                    task = (
                        _WORKERS.submit(encoder.embed_query, query, fresh=True)
                        if fresh and isinstance(encoder, GeminiEmbedder)
                        else _WORKERS.submit(encoder.embed_query, query)
                    )
                except BaseException:
                    _SLOTS.release()
                    raise
                self._pending[key] = task
        if submitted:
            # A callback can run immediately. Never attach it under the guard.
            task.add_done_callback(lambda _: self._done(key))
        with waiting if waiting is not None else nullcontext():
            try:
                return task.result(timeout=timeout)
            except Exception as error:
                with self._guard:
                    self._retry_at = time.monotonic() + CIRCUIT_SECONDS
                log.warning(
                    "genie.retrieval.embed_fallback_fts5 cause=%s cooldown=%ds",
                    type(error).__name__,
                    CIRCUIT_SECONDS,
                )
                return None
