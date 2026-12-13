"""One ASGI server owns the WordPress clients, index, workers and turn ledger."""

from __future__ import annotations

import asyncio
import logging
import os
from collections.abc import AsyncIterator, Iterator
from contextlib import ExitStack, asynccontextmanager, closing, contextmanager
from pathlib import Path
from threading import Condition, RLock

import httpx
from fastapi import FastAPI, Request
from starlette.datastructures import State

from linker_genie import jev, page, retention
from linker_genie.abilities import AbilityClient
from linker_genie.agent import deepseek_access, model_name
from linker_genie.index_source import configured_index, select_index
from linker_genie.jobs import TurnWorkers, check_storage, expire_results
from linker_genie.knowledge import KnowledgeSearch
from linker_genie.log import TurnLog
from linker_genie.publication import PublicationClient
from linker_genie.retrieval import DocumentIndex
from linker_genie.site_config import SiteConfig, at_site
from linker_genie.storeapi import TTL_SECONDS, StoreVocabulary, VocabularyError
from linker_genie.understand import Understander
from linker_genie.vision import Vision
from linker_genie.work import WorkError, blocking

logger = logging.getLogger(__name__)


class Runtime:
    """Keep site identity stable across HTTP calls and accepted background jobs."""

    def __init__(self, state: State) -> None:
        self.state = state
        self.url = os.environ.get("GENIE_WP_URL", "http://127.0.0.1")
        self.path = Path(
            os.environ.get(
                "GENIE_LOG",
                str(Path.home() / ".cache" / "linker-genie" / "turns.sqlite"),
            )
        )
        self.judgments = retention.judgments_path(self.path)
        self.workers = TurnWorkers()
        self._resources = ExitStack()
        self._lock = RLock()
        self._idle = Condition()
        self._closing = False
        self._active = 0
        self._publication: PublicationClient | None = None
        self._log: TurnLog | None = None
        self._client: AbilityClient | None = None
        self._understander: Understander | None = None
        self._vocabulary: StoreVocabulary | None = None
        self._pages: page.PageReader | None = None
        self._vision: Vision | None = None
        self._search: KnowledgeSearch | None = None
        self._link = configured_index()
        self._index: DocumentIndex | None = None

    def open(self) -> None:
        check_storage()
        reader = jev.from_env()
        self.state.chat_jev = reader
        if reader is not None:
            self._resources.callback(reader.close)
        self.state.callbacks = self._resources.enter_context(
            httpx.Client(base_url=self.url, timeout=15.0)
        )
        # Build the shared clients before accepting concurrent requests.
        self.ability_client()
        self.store_vocabulary()
        self.understander()

    @contextmanager
    def use(self) -> Iterator[Runtime]:
        # Take the reference in the worker itself. A cancelled ASGI task can
        # exit while its synchronous handler is still reading the index.
        with self._idle:
            if self._closing:
                raise WorkError("unavailable")
            self._active += 1
        try:
            yield self
        finally:
            with self._idle:
                self._active -= 1
                if not self._active:
                    self._idle.notify_all()

    def close(self) -> None:
        with self._idle:
            self._closing = True
            self._idle.wait_for(lambda: not self._active)
        self.workers.close()
        with self._resources:
            if self._index is not None:
                self._index.close()

    def current(self) -> PublicationClient:
        provided: PublicationClient | None = getattr(self.state, "publication", None)
        if provided is not None:
            return provided
        with self._lock:
            if self._publication is None:
                self._publication = self._resources.enter_context(
                    closing(PublicationClient(self.url))
                )
            return self._publication

    def index(self) -> DocumentIndex:
        self._index = select_index(self._link, self._index, DocumentIndex)
        return self._index

    def search(self) -> KnowledgeSearch:
        with self._lock:
            if self._search is None:
                self._search = KnowledgeSearch(at_site(self.index), self.current())
            return self._search

    def turn_log(self) -> TurnLog:
        with self._lock:
            if self._log is None:
                self._log = self._resources.enter_context(closing(TurnLog(self.path)))
            return self._log

    def ability_client(self) -> AbilityClient:
        with self._lock:
            if self._client is None:
                # Customer tokens are supplied per call, never by this shared client.
                self._client = self._resources.enter_context(
                    closing(AbilityClient(self.url, publication=self.current()))
                )
            return self._client

    def page_reader(self) -> page.PageReader:
        with self._lock:
            if self._pages is None:
                self._pages = self._resources.enter_context(
                    closing(page.PageReader(self.url, publication=self.current()))
                )
            return self._pages

    def vision(self) -> Vision | None:
        with self._lock:
            if self._vision is None:
                access = deepseek_access()
                if access.key:
                    self._vision = self._resources.enter_context(
                        closing(Vision(access.key, access.base_url, model_name()))
                    )
            return self._vision

    def store_vocabulary(self) -> StoreVocabulary:
        with self._lock:
            if self._vocabulary is None:
                self._vocabulary = self._resources.enter_context(
                    closing(StoreVocabulary(self.url, publication=self.current()))
                )
            return self._vocabulary

    def understander(self) -> Understander:
        with self._lock:
            if self._understander is None:
                self._understander = Understander(
                    self.store_vocabulary().get,
                    getattr(self.state, "chat_jev", None),
                    pages=self.page_reader().read,
                    see=self.vision(),
                    search=self.search(),
                    publication=self.current(),
                )
            return self._understander

    async def refresh_vocabulary(self, stop: asyncio.Event) -> None:
        while not stop.is_set():
            try:
                await blocking(self.store_vocabulary().refresh)
            except VocabularyError as error:
                logger.warning("genie vocabulary refresh failed: %s", error)
            try:
                await asyncio.wait_for(stop.wait(), timeout=TTL_SECONDS / 2)
            except TimeoutError:
                pass


def runtime_for(request: Request) -> Runtime:
    """ASGI copies lifespan state into requests. Embedded clients may omit lifespan."""
    runtime: Runtime = (
        getattr(request.state, "runtime", None) or request.app.state.runtime
    )
    return runtime


@asynccontextmanager
async def lifespan(application: FastAPI) -> AsyncIterator[dict[str, object]]:
    site = SiteConfig.capture()
    with site.activate():
        async with _server() as runtime:
            yield {"runtime": runtime, "genie_site": site}


@asynccontextmanager
async def _server() -> AsyncIterator[Runtime]:
    runtime = Runtime(State())
    stop = asyncio.Event()
    try:
        await blocking(runtime.open)
        async with asyncio.TaskGroup() as tasks:
            tasks.create_task(
                retention.run(runtime.path, runtime.judgments, stop),
                name="genie-log-retention",
            )
            tasks.create_task(runtime.refresh_vocabulary(stop), name="genie-vocabulary")
            tasks.create_task(expire_results(stop), name="genie-result-retention")
            try:
                yield runtime
            finally:
                stop.set()
    finally:
        await asyncio.to_thread(runtime.close)
