"""The `linker/search-knowledge` tool: Genie's document search, run in this process.

The index is the SQLite build published to the VPS (`retrieval.default_index`), Genie's
one document source (docs/specs/10-knowledge-index.md, "唯一检索源"); the WordPress copy
and its ability are retired. The tool keeps the ability's name and input so the model
and the code routing that calls it see the same tool as before.

What the model reads differs from what the turn keeps. The model reads each hit's text
with its figures tagged (`figures.tag`) and without the document URL: it cites a figure
as `{fact:CHUNK_ID.nK}` and a passage by its chunk ID, and hydration writes the value
and the "title, page" citation. The full result, URL and figure table included, goes to
`facts.collect`.

A provider outage leaves scoped FTS5 available. Unavailable permission or
an unreadable index still stops the search. The result records its ranking.
"""

from __future__ import annotations

import logging
import re
import sqlite3
import threading
from collections.abc import Callable, Iterator
from concurrent.futures import ThreadPoolExecutor
from contextlib import contextmanager
from typing import Any

from linker_genie import timing
from linker_genie.embedding import EmbeddingError
from linker_genie.facts import TurnFacts, collect, knowledge_qualifications
from linker_genie.figures import tag
from linker_genie.hs3_evidence import conditional_answers
from linker_genie.publication import (
    PublicationChanged,
    PublicationClient,
    Snapshot,
    current,
)
from linker_genie.retrieval import LANGS, DocumentIndex, ServingMismatch, default_index
from linker_genie.warranty_answer import answers as warranty_answers

NAME = "linker/search-knowledge"
# The input the model is told about (agent.INPUT_DOCS); `validate` reads the same shape.
INPUT_DOC = "{query: string, lang: 'en'|'de', product_ids?: [int]}"

log = logging.getLogger(__name__)


class KnowledgeUnavailable(RuntimeError):
    """The document index could not be opened or read.

    `failure_kind` is the class the turn records (#410).
    """

    failure_kind = "retrieval"


# The sentence `KnowledgeSearch` raises. `is_index_failure` reads the same
# words, for a probe that kept the message and lost the exception.
INDEX_UNAVAILABLE = "document index unavailable"


def is_index_failure(text: str) -> bool:
    """True when `text` is this module's index sentence."""
    return INDEX_UNAVAILABLE in text


# The external probe allows 15 s. Give each read-only Woo round trip its
# own wall-clock deadline without changing the shared customer's HTTP client.
PROBE_WOO_SECONDS = 5.0
_PROBE_READS = ThreadPoolExecutor(
    max_workers=2, thread_name_prefix="genie-rag-permission"
)


def _probe_read[T](read: Callable[[], T]) -> T:
    future = _PROBE_READS.submit(read)
    try:
        return future.result(timeout=PROBE_WOO_SECONDS)
    except TimeoutError:
        future.cancel()
        raise KnowledgeUnavailable("Woo probe deadline exceeded") from None


class KnowledgeSearch:
    """Serialize SQLite access, without retaining the reader during network waits."""

    def __init__(
        self,
        index: Callable[[], DocumentIndex] = default_index,
        publication: PublicationClient | None = None,
    ) -> None:
        self._index = index
        self._publication = publication
        self._lock = threading.Lock()

    def loaded(self) -> dict[str, Any]:
        with self._lock:
            return self._index().loaded()

    @contextmanager
    def _waiting(self, index: DocumentIndex) -> Iterator[None]:
        self._lock.release()
        try:
            yield
        finally:
            self._lock.acquire()
        if self._index() is not index:
            raise KnowledgeUnavailable("published index changed during encoding")

    def rag_health(self) -> dict[str, Any]:
        """Check both sides of the same read permission used for a real turn."""
        authority = self._publication or current()
        permission = _probe_read(authority.snapshot)
        if not self._lock.acquire(timeout=2.0):
            raise KnowledgeUnavailable("index busy during health check")
        try:
            index = self._index()
            result = index.rag_health(
                publication=permission, waiting=self._waiting(index)
            )
        finally:
            self._lock.release()
        _probe_read(lambda: authority.validate(permission))
        return result

    def __call__(self, arguments: dict[str, Any] | None) -> dict[str, Any]:
        return self.search(arguments)

    def search(
        self,
        arguments: dict[str, Any] | None,
        snapshot: Snapshot | None = None,
        *,
        doc_types: tuple[str, ...] | None = None,
        clock: timing.Timing | None = None,
    ) -> dict[str, Any]:
        """The tool result for `arguments`, or `{"error": …}` for an invalid input."""
        try:
            query, lang, product_ids = validate(arguments or {})
        except ValueError as error:
            return {"error": str(error)}
        try:
            authority = self._publication or current()
            if snapshot is None:
                snapshot = authority.snapshot()
            with timing.phase(clock, "knowledge.identify"):
                if "unavailable" in authority.identify_text(query).values():
                    raise PublicationChanged("supplied model is no longer published")
            if product_ids:
                snapshot.require_products(product_ids)
            with timing.phase(clock, "knowledge.lookup"), self._lock:
                index = self._index()
                options: dict[str, Any] = {"doc_types": doc_types} if doc_types else {}
                if isinstance(index, DocumentIndex):
                    options["waiting"] = self._waiting(index)
                with timing.phase(clock, "knowledge.rank"):
                    hits = index.search(
                        query,
                        lang,
                        product_ids if product_ids else None,
                        publication=snapshot,
                        **options,
                    )
                ranking = getattr(index, "last_ranking", index.ranking)
            with timing.phase(clock, "knowledge.validate"):
                authority.validate(snapshot)
        except PublicationChanged:
            raise
        except EmbeddingError as error:
            log.error("document search failed: %s", error)
            raise
        except (sqlite3.Error, OSError, ServingMismatch) as error:
            log.error("document index unavailable: %s", error)
            raise KnowledgeUnavailable(f"{INDEX_UNAVAILABLE}: {error}") from error
        encoder = index.encoder.model if index.encoder is not None else None
        log.info(
            "document search ranking=%s encoder=%s index=%s hits=%d",
            ranking,
            encoder,
            index.version,
            len(hits),
        )
        payload_hits = []
        for hit in hits:
            if bool(hit.qualifications) != hit.qualification_required:
                continue
            entry: dict[str, Any] = {
                "chunk_id": hit.chunk_id,
                "document_id": hit.document_id,
                "document_revision": hit.document_revision,
                "product_ids": list(hit.product_ids),
                "evidence_product_id": hit.evidence_product_id,
                "doc_url": hit.doc_url,
                "title": hit.title,
                "doc_type": hit.doc_type,
                "page": hit.page,
                "section": hit.section,
                "text": hit.text,
                **({"warranty_terms": True} if hit.warranty_terms else {}),
                **({"warranty_procedure": True} if hit.warranty_procedure else {}),
                **(
                    {"product_models": list(hit.product_models)}
                    if hit.warranty_terms
                    or hit.warranty_procedure
                    or hit.conditional_certificate
                    else {}
                ),
                **({"scope_note": hit.scope_note} if hit.scope_note else {}),
                **({"compatibility_iot": True} if hit.compatibility_iot else {}),
                **(
                    {"supporting_documents": list(hit.supporting_documents)}
                    if hit.supporting_documents
                    else {}
                ),
                **(
                    {
                        "qualification_required": True,
                        "qualifications": list(hit.qualifications),
                    }
                    if hit.qualification_required
                    else {}
                ),
            }
            notes = knowledge_qualifications(entry)
            if notes is None or bool(notes) != hit.qualification_required:
                continue
            protected: list[tuple[int, int]] = []
            for note in notes:
                annotation = f"{note.quote} (p. {note.page})"
                start = hit.text.index(annotation)
                # The condition itself can contain the customer's requested
                # date or duration. Only its marker and page label are not facts.
                protected.append((start + len(note.quote), start + len(annotation)))
                marker = note.quote.split(":", 1)[0]
                protected.extend(
                    match.span()
                    for match in re.finditer(re.escape(marker) + r"(?!\d)", hit.text)
                )
                # An original ordered-list marker is not a duration.
                for match in re.finditer(
                    r"(?<!\w)\d{1,2}\.(?=\s+\d+\s+(?:months?|Monate\w*)\b)",
                    note.quote,
                    re.I,
                ):
                    protected.append((start + match.start(), start + match.end()))
            tagged = tag(hit.chunk_id, hit.text, excluded_spans=tuple(protected))
            entry["text"] = tagged.text
            entry["figures"] = tagged.figures
            if hit.conditional_certificate:
                if len(hit.product_models) != 1 or tagged.figures != {
                    f"{hit.chunk_id}.n{i}": str(i) for i in range(1, 9)
                }:
                    continue
                answers = conditional_answers(hit.chunk_id, hit.product_models[0])
                if not answers:
                    continue
                entry["conditional_certificate"] = True
                entry["conditional_certificate_answers"] = answers
            if hit.warranty_terms:
                # The policy remains quoted in its original language; the
                # reviewed explicit-model summary follows the requested UI.
                entry["answer_language"] = lang
                checked = knowledge_qualifications(entry)
                rendered = warranty_answers(entry, checked) if checked else {}
                if not rendered:
                    continue
                entry["warranty_answers"] = rendered
            payload_hits.append(entry)
        return {
            "ranking": ranking,
            "encoder": encoder,
            "index_version": index.version,
            "source_revision": index.source_revision,
            "hits": payload_hits,
        }


Search = Callable[[dict[str, Any] | None], dict[str, Any]]


def record(
    search: Search, arguments: dict[str, Any] | None, locale: str = "en"
) -> tuple[dict[str, Any], TurnFacts]:
    """Run a search and collect its facts, the tool call logged with its result.

    The one way a turn runs this tool, whether the route calls it before the model
    (understand.py) or the model calls it (agent.py). The logged result is whole,
    figure table and URLs included: the quality check rebuilds the turn's facts
    from the log (quality.citations).
    """
    payload = _qualified_hits(search(arguments))
    gathered = collect(NAME, payload, locale)
    gathered.tool_calls.append(
        {
            "name": NAME,
            "arguments": arguments or {},
            "ok": "error" not in payload,
            "ranking": payload.get("ranking"),
            "encoder": payload.get("encoder"),
            "index_version": payload.get("index_version"),
            "result": payload,
        }
    )
    return payload, gathered


def _qualified_hits(payload: dict[str, Any]) -> dict[str, Any]:
    """Reject incomplete projections while preserving retrieval order.

    Equal values and footnote markers do not establish that two language
    variants describe the same parameter. An other-language source remains
    usable with an explicitly labelled original quote.
    """
    if not isinstance(payload.get("hits"), list):
        return payload
    hits = [
        hit
        for hit in payload["hits"]
        if isinstance(hit, dict) and knowledge_qualifications(hit) is not None
    ]
    return {**payload, "hits": hits}


def validate(arguments: dict[str, Any]) -> tuple[str, str, list[int]]:
    """(query, lang, product_ids) of a tool input, or ValueError naming the mistake."""
    query = arguments.get("query")
    if not isinstance(query, str) or not query.strip():
        raise ValueError("query must be a non-empty string")
    lang = arguments.get("lang", "en")
    if lang not in LANGS:
        raise ValueError(f"lang must be one of {LANGS}")
    raw_ids = arguments.get("product_ids") or []
    if not isinstance(raw_ids, list) or not all(
        isinstance(item, int) and not isinstance(item, bool) and item >= 1
        for item in raw_ids
    ):
        raise ValueError("product_ids must be a list of integers >= 1")
    return query.strip(), str(lang), list(dict.fromkeys(raw_ids))


def model_view(
    payload: dict[str, Any], *, compact_warranty: bool = False
) -> dict[str, Any]:
    """The result as the model reads it; URLs and raw proof stay server-side.

    Under the route-prompt limit a warranty hit normally includes the full
    tagged text. In a compact view the complete source-derived answers remain,
    with their source figures listed once under the hit's short figure IDs.
    """
    if "hits" not in payload:
        return payload
    return {
        "hits": [
            {
                key: hit[key]
                for key in ("chunk_id", "title", "page", "section", "text", "doc_type")
                if key in hit
                and not (
                    compact_warranty
                    and hit.get("warranty_terms") is True
                    and key == "text"
                )
            }
            | (
                {
                    "product_ids": hit.get("product_ids", []),
                    "product_models": hit.get("product_models", []),
                    "warranty_terms": True,
                    "warranty_answers": hit.get("warranty_answers", {}),
                }
                if hit.get("warranty_terms") is True
                else {}
            )
            | (
                {
                    "warranty_figures": {
                        key.removeprefix(str(hit.get("chunk_id")) + "."): value
                        for key, value in hit.get("figures", {}).items()
                        if isinstance(key, str)
                        and key.startswith(str(hit.get("chunk_id")) + ".n")
                    }
                }
                if compact_warranty
                and hit.get("warranty_terms") is True
                and isinstance(hit.get("figures"), dict)
                else {}
            )
            | (
                {
                    "product_ids": hit.get("product_ids", []),
                    "product_models": hit.get("product_models", []),
                    "warranty_procedure": True,
                    "scope_note": hit.get("scope_note", ""),
                }
                if hit.get("warranty_procedure") is True
                else {}
            )
            | (
                {
                    "conditional_certificate": True,
                    "product_models": hit.get("product_models", []),
                    "conditional_certificate_answers": hit.get(
                        "conditional_certificate_answers", {}
                    ),
                    "conditional_instruction": (
                        "If citing this hit, copy the complete conditional_certificate_answers "
                        "value for the answer language into its own text block and cite its "
                        "chunk_id; do not infer an unconditional certificate."
                    ),
                }
                if hit.get("conditional_certificate") is True
                else {}
            )
            | (
                {
                    "compatibility_instruction": (
                        "Page 7 describes single-unit anti-reflux. The page 9 global "
                        "statement concerns parallel operation; do not turn it into a "
                        "prohibition of single-unit operation."
                    )
                }
                if hit.get("compatibility_iot") is True
                else {}
            )
            | (
                {
                    "supporting_sources": [
                        {key: source[key] for key in ("chunk_id", "title", "page")}
                        for source in hit["supporting_documents"]
                    ]
                }
                if hit.get("supporting_documents")
                else {}
            )
            for hit in payload["hits"]
            if isinstance(hit, dict)
        ]
    }


# The service's search: one index connection and one lock for every turn, shared by
# the route and the model's tool. The index opens on the first search.
SEARCH = KnowledgeSearch()
