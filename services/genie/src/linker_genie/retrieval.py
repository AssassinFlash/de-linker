"""Document search: `search_documents` over the index that `services/genie/index` builds.

Document search over the built index (docs/specs/10-knowledge-index.md, Retrieval):
when product IDs are given, the search first narrows to the documents tagged with
those products' models (the whole library when none are tagged, or when the narrowed
search finds nothing). The two top-30 rankings share a single scoped permission set.
Failure to encode leaves those same rows eligible for keyword search.

This index is Genie's one document source (docs/specs/10-knowledge-index.md, "唯一检索源").

A hit is a chunk: its ID is what an answer cites, and `link` is the document URL with
the page fragment the citation opens.
"""

from __future__ import annotations

import json
import logging
import re
import sqlite3
import time
from collections.abc import Iterator, Sequence
from contextlib import AbstractContextManager
from dataclasses import dataclass, replace
from itertools import zip_longest
from pathlib import Path
from typing import TYPE_CHECKING, Any

if TYPE_CHECKING:
    from linker_genie.publication import Snapshot

import sqlite_vec

from linker_genie.citation_permit import Permit, SupportingDocument
from linker_genie.citation_permit import Qualification as Qualification
from linker_genie.embedding import (
    QUERY_TIMEOUT,
    Embedder,
    query_encoder,
)
from linker_genie.evidence_generation import is_passage as is_passage
from linker_genie.file_editions import file_scopes
from linker_genie.index_source import DEFAULT_INDEX as DEFAULT_INDEX
from linker_genie.index_source import configured_index, select_index
from linker_genie.indexed_evidence import IndexedEvidence
from linker_genie.manual_evidence import cabinet_clearance, clearance_question
from linker_genie.manual_opening import chapter
from linker_genie.preparation import RUNTIME_SERVING_REVISION
from linker_genie.query_vectors import QueryVectors

# The index layout this module reads; index/store.py writes the same number.
SCHEMA_VERSION = 3
CANDIDATES = 30
# Reciprocal rank fusion constant. 60 is the value of the method's paper (Cormack,
# Clarke and Büttcher, SIGIR 2009); LanceDB's RRF docs: "k = 60 was near-optimal, but
# ... the choice is not critical" (docs/research/2026-10-09/knowledge-audit.md B3).
RRF_K = 60
# Spec signature: search_documents(..., k=8).
DEFAULT_K = 8
LANGS = ("en", "de")
# A page's other passages come with its hits, up to this many hits in all. A table
# is chunked by rows with the header repeated, so one page can hold the answer in a
# chunk ranked below the cut: the GoodWe warranty table's 2026 row ranked 12th for
# the German trial question while two rows of the same page ranked in the top 8
# (issue #257). Twice the spec's k keeps a turn's document text near 8k tokens
# (chunks are at most 512 tokens, docs/specs/10-knowledge-index.md).
MAX_HITS = 2 * DEFAULT_K
BODY_BATCH = 32
# A short datasheet comes whole: its first page is the overview and the parameter
# table follows (the L260-OMNI datasheet's p. 1 ranked 2nd for the trial question,
# its p. 2 "Nominal Capacity (kWh) | 260 / Depth of Discharge | 98%" below the top 30
# once the 44-page Pylontech portfolio shared the scope, issue #257). 79 of the 88
# datasheets of index 20261016T072222Z have at most four pages.
SHORT_DATASHEET_PAGES = 4
# A model code in a question: letters and digits in one token (L260, H2-10K-T3,
# CB2-100.3-HV5), the way document_models writes the models a document covers.
_CODE = re.compile(r"[A-Za-z0-9](?:[A-Za-z0-9.\-/]*[A-Za-z0-9])?")

log = logging.getLogger(__name__)

# A query term: letters or digits, with the dots, hyphens and slashes inside model
# codes and numbers (GW10K-ET, 29.9K, 5.0-10, L1/L2) kept in the same term.
_TERM = re.compile(r"\w(?:[\w./-]*\w)?")


@dataclass(frozen=True)
class DocumentHit:
    """One retrieved chunk and the document page it comes from."""

    chunk_id: str
    doc_sha256: str
    doc_url: str
    title: str
    doc_type: str
    page: int
    section: str
    text: str
    lang: str
    score: float
    document_id: str = ""
    document_revision: str = ""
    product_ids: tuple[int, ...] = ()
    scope_note: str = ""
    qualifications: tuple[Qualification, ...] = ()
    qualification_required: bool = False
    warranty_terms: bool = False
    warranty_procedure: bool = False
    product_models: tuple[str, ...] = ()
    supporting_documents: tuple[SupportingDocument, ...] = ()
    conditional_certificate: bool = False
    compatibility_iot: bool = False
    evidence_product_id: int | None = None

    @property
    def link(self) -> str:
        """The document URL opened at the chunk's page."""
        return f"{self.doc_url}#page={self.page}"


def fts_query(query: str) -> str:
    """An FTS5 query that matches any term of `query`, each term as a quoted phrase.

    Quoting keeps a model code together: FTS5 tokenizes "GW10K-ET" into the phrase
    `gw10k et`, which only matches the two tokens in that order.
    """
    terms = dict.fromkeys(term.lower() for term in _TERM.findall(query))
    return " OR ".join(f'"{term}"' for term in terms)


def manual_entries(
    db: sqlite3.Connection, scope: Sequence[int], ranked: Sequence[int], lang: str
) -> list[int]:
    """Keep section openings in the retrieved editions, within the current scope."""
    if not ranked or not scope:
        return []
    picked: dict[tuple[str, str], int] = {}
    for row, sha, section, text in db.execute(
        "SELECT c.rowid,c.doc_sha256,c.section,c.text FROM chunks AS c "
        "JOIN documents AS d ON d.sha256=c.doc_sha256 WHERE d.doc_type='manual' "
        "AND c.rowid IN (SELECT value FROM json_each(?)) "
        "AND c.doc_sha256 IN (SELECT doc_sha256 FROM chunks WHERE rowid IN "
        "(SELECT value FROM json_each(?))) ORDER BY c.page,c.rowid",
        (json.dumps(scope), json.dumps(ranked[:DEFAULT_K])),
    ):
        kind = chapter(section or "", lang)
        if kind and is_passage(text):
            picked.setdefault((sha, kind), row)
    return [
        row
        for kind in ("installation", "scope")
        for (_, label), row in picked.items()
        if label == kind
    ]


def rrf(rankings: Sequence[Sequence[int]], k: int = RRF_K) -> list[tuple[int, float]]:
    """Reciprocal rank fusion of ranked ID lists: (id, score), best first."""
    scores: dict[int, float] = {}
    for ranking in rankings:
        for rank, item in enumerate(ranking, start=1):
            scores[item] = scores.get(item, 0.0) + 1.0 / (k + rank)
    return sorted(scores.items(), key=lambda pair: (-pair[1], pair[0]))


class _Auto:
    """Marker: pick the query encoder from the index's recorded model."""


AUTO = _Auto()


class ServingMismatch(RuntimeError):
    """A managed generation needs rebuilding for this process's serving rules."""


class DocumentIndex:
    """A read-only connection to one built index."""

    def __init__(self, path: Path, encoder: Embedder | None | _Auto = AUTO) -> None:
        self.path = path
        self._vectors = QueryVectors()
        self.last_ranking = "keywords"
        self._db = sqlite3.connect(
            f"file:{path}?mode=ro", uri=True, check_same_thread=False
        )
        self._db.enable_load_extension(True)
        sqlite_vec.load(self._db)
        self._db.enable_load_extension(False)
        meta = dict(self._db.execute("SELECT key, value FROM meta").fetchall())
        self._schema_version = int(meta.get("schema_version", "0"))
        if self._schema_version not in (1, 2, SCHEMA_VERSION):
            raise RuntimeError(
                f"{path}: schema {meta.get('schema_version')}, this code reads {SCHEMA_VERSION}"
            )
        # A pre-release schema-2 build may already have detached-axis anchors;
        # their presence also makes the stricter table contract mandatory.
        self._table_anchors_required = self._schema_version >= 3 or (
            "external_axis_anchors" in meta
        )
        self.version = str(meta.get("version", ""))
        self.source_revision = str(meta.get("source_revision", ""))
        self.model_identity_revision = str(meta.get("model_identity_revision", ""))
        self._recipe_revision = str(meta.get("recipe_revision", ""))
        self._expected_serving_revision = str(meta.get("serving_revision", ""))
        self.embedding_model = str(meta.get("embedding_model", ""))
        self.encoder: Embedder | None
        if int(meta.get("dimensions", "0")) == 0:
            # A keywords-only index has no vector table to search.
            self.encoder = None
        elif isinstance(encoder, _Auto):
            self.encoder = query_encoder(self.embedding_model)
        else:
            self.encoder = encoder
        recorded = json.loads(meta.get("embedding_fingerprint", "{}"))
        if (
            self.encoder is not None
            and recorded
            and self.encoder.fingerprint != recorded
        ):
            # Vectors of a different model, file, tokenizer or input format would rank
            # nonsense; the index states what built it and nothing else may query it.
            raise RuntimeError(
                f"{path}: query encoder {self.encoder.fingerprint} differs from the "
                f"encoder that built the index {recorded}"
            )

        self._evidence = IndexedEvidence(self._db, meta, self._table_anchors_required)

    def loaded(self) -> dict[str, Any]:
        tables = {
            r[0]
            for r in self._db.execute(
                "SELECT name FROM sqlite_master WHERE type='table'"
            )
        }
        ready = (
            [
                {"product_id": pid, "product_revision": revision}
                for pid, revision in self._db.execute(
                    "SELECT product_id, product_revision FROM publication_ready_products ORDER BY product_id"
                )
            ]
            if "publication_ready_products" in tables
            else []
        )
        return {
            "index_version": self.version,
            "source_revision": self.source_revision,
            "model_identity_revision": self.model_identity_revision,
            "recipe_revision": (
                self._db.execute(
                    "SELECT value FROM meta WHERE key='recipe_revision'"
                ).fetchone()
                or ("",)
            )[0],
            "expected_serving_revision": (
                self._db.execute(
                    "SELECT value FROM meta WHERE key='serving_revision'"
                ).fetchone()
                or ("",)
            )[0],
            "serving_revision": RUNTIME_SERVING_REVISION,
            "activation_epoch": int(
                (
                    self._db.execute(
                        "SELECT value FROM meta WHERE key='activation_epoch'"
                    ).fetchone()
                    or ("0",)
                )[0]
            ),
            "products": ready,
            "materialization_complete": self._db.execute(
                "SELECT value FROM meta WHERE key='materialization_complete'"
            ).fetchone()
            == ("true",),
            "preparation_complete": bool(self.model_identity_revision)
            and self._db.execute(
                "SELECT value FROM meta WHERE key='preparation_complete'"
            ).fetchone()
            == ("true",),
            "unprepared_documents": json.loads(
                (
                    self._db.execute(
                        "SELECT value FROM meta WHERE key='unprepared_documents'"
                    ).fetchone()
                    or ("[]",)
                )[0]
            ),
        }

    def close(self) -> None:
        self._db.close()
        self._vectors.retire(self.encoder)

    def _require_serving(self) -> None:
        # Imported rules can tighten what older compiler proofs established.
        # Keep loaded() available so the worker can activate their replacement.
        if (
            self._recipe_revision
            and self._expected_serving_revision != RUNTIME_SERVING_REVISION
        ):
            raise ServingMismatch(
                "managed knowledge index needs matching serving rules"
            )

    def documents_naming(self, query: str) -> list[str]:
        """The documents tagged with a model the query names by its code.

        A code token of the query (letters and digits together, two characters or
        more) names a model when, written without punctuation and in lower case, it
        is that model or its beginning, or the beginning of a word of it: "L260"
        names L260-OMNI, "H2" the H2 series, "CB2-100.3-HV5" itself, "F12.8-H" the
        LX F12.8-H. Words without digits name nothing.
        """
        codes = {
            re.sub(r"[^a-z0-9]", "", token.lower())
            for token in _CODE.findall(query)
            if re.search(r"[A-Za-z]", token) and re.search(r"\d", token)
        }
        codes.discard("")
        if not codes:
            return []
        shas: list[str] = []
        for sha, model in self._db.execute(
            "SELECT doc_sha256, model FROM document_models ORDER BY doc_sha256"
        ):
            forms = [str(model), *str(model).split()]
            written = [re.sub(r"[^a-z0-9]", "", form.lower()) for form in forms]
            if sha not in shas and any(
                form.startswith(code) for form in written for code in codes
            ):
                shas.append(sha)
        return shas

    def scope(
        self,
        product_ids: Sequence[int] | None,
        doc_types: Sequence[str] | None,
        doc_shas: Sequence[str] | None = None,
    ) -> list[int] | None:
        """Chunk rowids allowed by the filters, or None for the whole index."""
        conditions: list[str] = []
        params: list[str] = []
        if doc_shas is not None:
            conditions.append("c.doc_sha256 IN (SELECT value FROM json_each(?))")
            params.append(json.dumps(list(doc_shas)))
        if product_ids is not None:
            shas = [
                row[0]
                for row in self._db.execute(
                    "SELECT DISTINCT dm.doc_sha256 FROM document_models dm"
                    " JOIN products p ON p.model = dm.model"
                    " WHERE p.product_id IN (SELECT value FROM json_each(?))",
                    (json.dumps(list(product_ids)),),
                )
            ]
            conditions.append("c.doc_sha256 IN (SELECT value FROM json_each(?))")
            params.append(json.dumps(shas))
        if doc_types:
            conditions.append("d.doc_type IN (SELECT value FROM json_each(?))")
            params.append(json.dumps(list(doc_types)))
        if not conditions:
            return None
        sql = (
            "SELECT c.rowid FROM chunks c JOIN documents d ON d.sha256 = c.doc_sha256 WHERE "
            + " AND ".join(conditions)
        )
        return [row[0] for row in self._db.execute(sql, params)]

    def keyword_ranking(self, query: str, scope: list[int] | None) -> list[int]:
        """The best CANDIDATES chunk rowids by BM25 over header and text."""
        match = fts_query(query)
        if not match:
            return []
        sql = "SELECT rowid FROM chunks_fts WHERE chunks_fts MATCH ?"
        params: list[str | int] = [match]
        if scope is not None:
            # The unary plus keeps SQLite from pushing rowid equality into
            # FTS5, which would restart MATCH once per allowed row. The scope
            # still filters integer rowids before BM25 ordering and LIMIT.
            sql += " AND +rowid IN (SELECT value FROM json_each(?))"
            params.append(json.dumps(scope))
        sql += " ORDER BY bm25(chunks_fts) LIMIT ?"
        params.append(CANDIDATES)
        return [row[0] for row in self._db.execute(sql, params)]

    def vector_ranking(
        self, query: str, scope: list[int] | None, vector: bytes | None = None
    ) -> list[int]:
        """The best CANDIDATES chunk rowids by cosine distance to the query's vector.

        `vector` is the query already encoded; without it the index's encoder encodes
        the query, and an index without an encoder ranks nothing.
        """
        if vector is None:
            if self.encoder is None:
                return []
            vector = self.encoder.embed_query(query)
        sql = "SELECT rowid FROM chunks_vec WHERE embedding MATCH ? AND k = ?"
        params: list[bytes | str | int] = [vector, CANDIDATES]
        if scope is not None:
            sql += " AND rowid IN (SELECT value FROM json_each(?))"
            params.append(json.dumps(scope))
        sql += " ORDER BY distance"
        return [row[0] for row in self._db.execute(sql, params)]

    def hits(self, scored: Sequence[tuple[int, float]], lang: str) -> list[DocumentHit]:
        """The chunks of (rowid, score) pairs, in that order."""
        return [hit for _, hit in self._read_hits(scored, lang)]

    def _read_hits(
        self, scored: Sequence[tuple[int, float]], lang: str
    ) -> Iterator[tuple[int, DocumentHit]]:
        """Leave later batches unread when a page has enough ranked hits."""
        for offset in range(0, len(scored), BODY_BATCH):
            yield from self._body_batch(scored[offset : offset + BODY_BATCH], lang)

    def _body_batch(
        self, scored: Sequence[tuple[int, float]], lang: str
    ) -> Iterator[tuple[int, DocumentHit]]:
        rows = {
            row[0]: row[1:]
            for row in self._db.execute(
                "SELECT c.rowid, c.id, c.doc_sha256, d.url, d.title_en, d.title_de, d.doc_type,"
                " c.page, c.section, c.text, c.lang"
                " FROM chunks c JOIN documents d ON d.sha256 = c.doc_sha256"
                " WHERE c.rowid IN (SELECT value FROM json_each(?))",
                (json.dumps([rowid for rowid, _ in scored]),),
            )
        }
        for rowid, score in scored:
            (
                chunk_id,
                sha,
                url,
                title_en,
                title_de,
                doc_type,
                page,
                section,
                text,
                chunk_lang,
            ) = rows[rowid]
            yield (
                rowid,
                DocumentHit(
                    chunk_id=chunk_id,
                    doc_sha256=sha,
                    doc_url=url,
                    title=title_de if lang == "de" and title_de else title_en,
                    doc_type=doc_type,
                    page=page,
                    section=section,
                    text=text,
                    lang=chunk_lang,
                    score=score,
                ),
            )

    @property
    def ranking(self) -> str:
        return (
            "rrf"
            if self.encoder is not None and self._vectors.available()
            else "keywords"
        )

    def rag_health(
        self,
        publication: Snapshot | None = None,
        *,
        waiting: AbstractContextManager[None] | None = None,
    ) -> dict[str, Any]:
        """Exercise an authorized SAJ source page. Bare index probes stay diagnostic."""
        start = time.monotonic()
        count = int(self._db.execute("SELECT COUNT(*) FROM chunks_fts").fetchone()[0])
        ids = (
            None
            if publication is None
            else [
                pid
                for pid, product in publication.products.items()
                if str(product.get("brand", "")).casefold() == "saj"
                and str(product.get("model", "")).upper().startswith("CHS2-")
            ]
        )
        hits = self.search(
            "SAJ CHS2 backup power",
            "en",
            product_ids=ids,
            doc_types=["datasheet", "manual"] if publication is not None else None,
            k=3,
            neighbours=False,
            fresh=True,
            waiting=waiting,
            publication=publication,
        )
        if ids is not None:
            hits = [
                hit
                for hit in hits
                if hit.document_id
                and hit.document_revision
                and hit.evidence_product_id in ids
                and hit.doc_url.partition("?")[0].lower().endswith(".pdf")
                and self._db.execute(
                    "SELECT 1 FROM documents WHERE sha256=? AND status='indexed' AND ? BETWEEN 1 AND pages",
                    (hit.doc_sha256, hit.page),
                ).fetchone()
            ]
        elapsed = round((time.monotonic() - start) * 1000, 2)
        valid = publication is not None and count >= 20_000 and hits and elapsed < 2000
        return {
            "status": ("ok" if self.last_ranking == "rrf" else "degraded")
            if valid
            else "error",
            "fts5_chunks": count,
            "hits": len(hits),
            "elapsed_ms": elapsed,
            "ranking": self.last_ranking,
            "vec_circuit_state": "closed" if self.ranking == "rrf" else "open_fallback",
        }

    def search(
        self,
        query: str,
        lang: str,
        product_ids: Sequence[int] | None = None,
        doc_types: Sequence[str] | None = None,
        k: int = DEFAULT_K,
        query_vector: bytes | None = None,
        neighbours: bool = True,
        publication: Snapshot | None = None,
        *,
        fresh: bool = False,
        separate_files: bool = False,
        waiting: AbstractContextManager[None] | None = None,
    ) -> list[DocumentHit]:
        """The k best chunks for `query`; `lang` (en|de) picks the title language.

        Both rankings are restricted before fusion. A provider outage changes
        only the ranking, never the permitted source, products or neighbours.
        `query_vector` is `query` already encoded by the index's model (`index.eval`
        encodes the golden set in batched requests instead of one request per
        question). Parsing scraps (`is_passage`) are left out of the hits. With
        `neighbours` the k hits come with their neighbours (`with_page_neighbours`);
        without, the result is the ranking alone, which the golden set scores.
        """
        self._require_serving()
        if lang not in LANGS:
            raise ValueError(f"lang must be one of {LANGS}, not {lang!r}")
        # Keep the exact type values stable across the unlocked encoder wait.
        doc_types = tuple(doc_types) if doc_types else None

        def encode() -> None:
            nonlocal query_vector
            assert self.encoder is not None
            query_vector = self._vectors.encode(
                self.encoder, query, fresh=fresh, timeout=QUERY_TIMEOUT, waiting=waiting
            )

        pending = encode if query_vector is None and self.encoder is not None else None
        if publication is not None:
            with self._evidence.current(
                publication, product_ids, lang, pending, doc_types=doc_types
            ) as (
                current,
                products,
                permits,
            ):
                if not permits:
                    self.last_ranking = "keywords"
                    return []
                if (
                    separate_files
                    and products
                    and len(products) == 1
                    and doc_types
                    and all(kind in ("manual", "datasheet") for kind in doc_types)
                ):
                    hits = self._file_hits(
                        query,
                        lang,
                        products,
                        doc_types,
                        k,
                        query_vector,
                        current,
                        permits,
                    )
                    if neighbours:
                        return self.with_page_neighbours(hits, lang, permits=permits)
                    return hits
                return self._rank(
                    query,
                    lang,
                    products,
                    doc_types,
                    k,
                    query_vector,
                    neighbours,
                    current,
                    permits,
                )
        if product_ids == []:
            self.last_ranking = "keywords"
            return []
        if pending is not None:
            pending()
        return self._rank(
            query, lang, product_ids, doc_types, k, query_vector, neighbours, None, None
        )

    def _file_hits(
        self,
        query: str,
        lang: str,
        products: Sequence[int],
        kinds: Sequence[str],
        k: int,
        query_vector: bytes | None,
        current: Snapshot,
        permits: dict[int, Permit],
    ) -> list[DocumentHit]:
        """Rank each requested file type before either candidate limit.

        The caller holds one generation of citations and has encoded the
        query once. Round-robin the hits within the original result budget.
        """
        rankings = []
        for kind, preferred, rows in file_scopes(current, permits, kinds, lang):
            hits = self._rank(
                query,
                lang,
                products,
                (kind,),
                k,
                query_vector,
                False,
                current,
                preferred,
            )
            if not hits and len(preferred) < len(rows):
                hits = self._rank(
                    query,
                    lang,
                    products,
                    (kind,),
                    k,
                    query_vector,
                    False,
                    current,
                    rows,
                )
            rankings.append(hits)
        return [
            hit for batch in zip_longest(*rankings) for hit in batch if hit is not None
        ][:k]

    def _rank(
        self,
        query: str,
        lang: str,
        product_ids: Sequence[int] | None,
        doc_types: Sequence[str] | None,
        k: int,
        query_vector: bytes | None,
        neighbours: bool,
        publication: Snapshot | None,
        permits: dict[int, Permit] | None,
    ) -> list[DocumentHit]:
        self.last_ranking = "rrf" if query_vector is not None else "keywords"
        if query_vector is None and self.encoder is None:
            log.warning(
                "document search by BM25: no query encoder for %s on this host "
                "(index %s)",
                self.embedding_model or "a keywords-only index",
                self.version,
            )
        # First the products' documents - or, without products, the documents of the
        # models the question names - then, only when they hold nothing for the
        # query, the whole library (spec, Retrieval).
        named = [] if product_ids else self.documents_naming(query)
        scopes: list[tuple[Sequence[int] | None, Sequence[str] | None]] = [(None, None)]
        if product_ids:
            scopes.insert(0, (product_ids, None))
        elif named:
            scopes.insert(0, (None, named))
        for scoped_ids, scoped_shas in scopes:
            # Published searches already intersected the requested document
            # types with current permits before dispatching the encoder.
            scope = self.scope(
                scoped_ids, doc_types if permits is None else None, scoped_shas
            )
            if permits is not None:
                allowed = set(permits)
                scope = sorted(
                    allowed if scope is None else allowed.intersection(scope)
                )
            if scope == []:
                continue
            ranked = self.keyword_ranking(query, scope)
            if query_vector is not None:
                vectors = self.vector_ranking(query, scope, query_vector)
                ranked = [row for row, _ in rrf([vectors, ranked])]
            if (
                publication
                and permits
                and scoped_ids
                and len(scoped_ids) == 1
                and doc_types
                and "manual" in doc_types
                and scope
            ):
                # Reserve places for headings without crowding out a requested datasheet.
                anchors = manual_entries(self._db, scope, ranked, lang)[
                    : max(0, k // 2)
                ]
                ranked = list(dict.fromkeys([*anchors, *ranked]))
            if publication and permits and product_ids and clearance_question(query):
                # A compound question can rank inverter documents above the cabinet
                # drawing. Keep its exact, currently permitted figure with those hits.
                figures = []
                for pid in product_ids:
                    canonical = publication.canonical(pid)
                    if canonical is None:
                        continue
                    reviewed = cabinet_clearance(
                        publication.products[canonical]["model"]
                    )
                    if reviewed is None:
                        continue
                    row = self._db.execute(
                        "SELECT rowid FROM chunks WHERE id=?", (reviewed[0],)
                    ).fetchone()
                    if row and scope is not None and row[0] in scope:
                        figures.append(row[0])
                ranked = list(dict.fromkeys([*figures, *ranked]))
            hits = self._passages(
                [(rowid, float(-position)) for position, rowid in enumerate(ranked)],
                lang,
                permits,
                k,
            )
            if hits:
                if not neighbours:
                    return hits[:k]
                return self.with_page_neighbours(hits[:k], lang, permits=permits)
        return []

    def _passages(
        self,
        scored: Sequence[tuple[int, float]],
        lang: str,
        permits: dict[int, Permit] | None,
        limit: int,
        seen: set[str] | None = None,
    ) -> list[DocumentHit]:
        """Bind each passage to its ranked SQLite row in this read snapshot."""
        output: list[DocumentHit] = []
        for rowid, hit in self._read_hits(scored, lang):
            if len(output) == limit:
                break
            if seen is not None and hit.chunk_id in seen:
                continue
            if not is_passage(hit.text):
                continue
            if permits is None:
                output.append(hit)
                continue
            if rowid not in permits:
                continue
            permit = permits[rowid]
            qualifications = permit.get("qualifications", [])
            required = permit.get("qualification_required", False)
            if required != bool(qualifications):
                continue
            header = permit.get("table_header", "")
            text = permit.get("table_text", hit.text)
            if header and not text.startswith(header + "\n"):
                text = header + "\n" + text
            output.append(
                replace(
                    hit,
                    title=permit.get("title", hit.title),
                    doc_url=permit["url"],
                    document_id=permit["document_id"],
                    document_revision=permit["document_revision"],
                    product_ids=tuple(permit["product_ids"]),
                    evidence_product_id=permit["evidence_product_id"],
                    text=text,
                    scope_note=permit.get("scope_note", ""),
                    qualifications=tuple(qualifications),
                    qualification_required=required,
                    warranty_terms=permit.get("warranty_terms", False),
                    warranty_procedure=permit.get("warranty_procedure", False),
                    product_models=tuple(permit.get("product_models", [])),
                    supporting_documents=tuple(permit.get("supporting_documents", [])),
                    conditional_certificate=permit.get(
                        "conditional_certificate", False
                    ),
                    compatibility_iot=permit.get("compatibility_iot", False),
                )
            )
        return output

    def with_page_neighbours(
        self,
        hits: Sequence[DocumentHit],
        lang: str,
        limit: int = MAX_HITS,
        allowed_rows: set[int] | None = None,
        *,
        permits: dict[int, Permit] | None = None,
    ) -> list[DocumentHit]:
        """The hits with their neighbours, `limit` in all.

        A hit's neighbours are the other passages of its page and, for a short
        datasheet (SHORT_DATASHEET_PAGES), of the whole document, same page first,
        each in reading order. They follow the last hit already placed from that
        page; hits are visited in rank order. A neighbour carries its hit's score.
        """
        out = list(hits)
        seen = {hit.chunk_id for hit in hits}
        expanded: set[tuple[str, int | None]] = set()
        for hit in hits:
            if len(out) >= limit:
                break
            sha = hit.doc_sha256
            if (sha, hit.page) in expanded or (sha, None) in expanded:
                continue
            whole = self._db.execute(
                "SELECT 1 FROM documents WHERE sha256 = ? AND doc_type = 'datasheet'"
                " AND pages <= ?",
                (hit.doc_sha256, SHORT_DATASHEET_PAGES),
            ).fetchone()
            # A short datasheet is already exhausted by its first hit.
            # Longer documents may still have new passages on another page.
            expanded.add((sha, None if whole else hit.page))
            rows = self._db.execute(
                "SELECT c.rowid FROM chunks c WHERE c.doc_sha256 = ?"
                + ("" if whole else " AND c.page = ?")
                + " ORDER BY c.page != ?, c.page, c.rowid",
                (hit.doc_sha256, hit.page)
                if whole
                else (hit.doc_sha256, hit.page, hit.page),
            ).fetchall()
            neighbours = self._passages(
                [
                    (row[0], hit.score)
                    for row in rows
                    if (allowed_rows is None or row[0] in allowed_rows)
                    and (permits is None or row[0] in permits)
                ],
                lang,
                permits,
                limit - len(out),
                seen,
            )
            if not neighbours:
                continue
            seen.update(neighbour.chunk_id for neighbour in neighbours)
            position = max(
                index
                for index, placed in enumerate(out)
                if (placed.doc_sha256, placed.page) == (hit.doc_sha256, hit.page)
            )
            out[position + 1 : position + 1] = neighbours
        return out

    def permissions(
        self, snapshot: Snapshot, requested: Sequence[int] | None, lang: str = "en"
    ) -> dict[int, Permit]:
        """Return only complete, currently authorized per-passage citations."""
        self._require_serving()
        with self._evidence.current(
            snapshot, requested, lang, include_fragments=True
        ) as (_, _, permits):
            return permits

    def chunks(self, chunk_ids: Sequence[str], lang: str) -> list[DocumentHit]:
        """The chunks with these IDs, in the order given; unknown IDs are left out."""
        rowids = dict(
            self._db.execute(
                "SELECT id, rowid FROM chunks WHERE id IN (SELECT value FROM json_each(?))",
                (json.dumps(list(chunk_ids)),),
            ).fetchall()
        )
        return self.hits([(rowids[i], 0.0) for i in chunk_ids if i in rowids], lang)


_DEFAULT: DocumentIndex | None = None


def default_index() -> DocumentIndex:
    """The published index (GENIE_INDEX, else the `current` release), opened once."""
    global _DEFAULT
    _DEFAULT = select_index(configured_index(), _DEFAULT, DocumentIndex)
    return _DEFAULT


def search_documents(
    query: str,
    lang: str,
    product_ids: Sequence[int] | None = None,
    doc_types: Sequence[str] | None = None,
    k: int = DEFAULT_K,
) -> list[DocumentHit]:
    """Search the published index; see `DocumentIndex.search`."""
    return default_index().search(query, lang, product_ids, doc_types, k)
