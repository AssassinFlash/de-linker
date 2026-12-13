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
import os
import re
import sqlite3
import time
from collections.abc import Mapping, Sequence
from concurrent.futures import ThreadPoolExecutor
from copy import deepcopy
from dataclasses import dataclass, replace
from pathlib import Path
from typing import TYPE_CHECKING, Any, NotRequired, TypedDict

if TYPE_CHECKING:
    from linker_genie.publication import Snapshot

import sqlite_vec

from linker_genie.compatibility_physical import (
    inverter_condition,
    iot_condition,
    physical_key,
    valid_physical_evidence,
)
from linker_genie.embedding import (
    QUERY_TIMEOUT,
    Embedder,
    GeminiEmbedder,
    query_encoder,
)
from linker_genie.hs3_evidence import DATA_MODELS, MANUAL_MODEL, SOURCES, hs3_anchors
from linker_genie.manual_evidence import cabinet_clearance, clearance_question
from linker_genie.manual_opening import chapter
from linker_genie.preparation import RUNTIME_SERVING_REVISION
from linker_genie.publication_scope import (
    authorize_chunk,
    table_header,
    valid_model_scope,
)
from linker_genie.table_projection import (
    native_chunk_id_matches,
    unqualified_table_columns,
)
from linker_genie.warranty_scope import (
    CONDITIONAL_CLAIMS_NOTE,
    terms_text,
    valid_pdf_cover,
)

# The release layout of ops/publish_index.py: /opt/linker-genie/index/<version>/ and a
# `current` link. GENIE_INDEX points elsewhere (a local build, a test fixture).
DEFAULT_INDEX = Path("/opt/linker-genie/index/current/index.sqlite")
# The index layout this module reads; index/store.py writes the same number.
SCHEMA_VERSION = 3
_ENCODERS = ThreadPoolExecutor(max_workers=4, thread_name_prefix="genie-query")
CIRCUIT_SECONDS = 60
CANDIDATES = 30
# Reciprocal rank fusion constant. 60 is the value of the method's paper (Cormack,
# Clarke and Büttcher, SIGIR 2009); LanceDB's RRF docs: "k = 60 was near-optimal, but
# ... the choice is not critical" (docs/research/2026-10-09/knowledge-audit.md B3).
RRF_K = 60
# Spec signature: search_documents(..., k=8).
DEFAULT_K = 8
LANGS = ("en", "de")
# A prose chunk with fewer than three words is a parsing scrap, not a passage: icon
# labels read as text ("SAND", "SAFI", "GOODWE"), lone step numbers ("3."), drawing
# callouts. 2,266 of the 33,172 chunks of index 20261016T072222Z are such scraps and
# they took up to four of the eight hits of the trial questions (issue #257); a table
# chunk stays whatever its word count, a compatibility matrix of "●" marks is data.
MIN_WORDS = 3
_WORD = re.compile(r"[^\W\d_]{2,}")
# A page's other passages come with its hits, up to this many hits in all. A table
# is chunked by rows with the header repeated, so one page can hold the answer in a
# chunk ranked below the cut: the GoodWe warranty table's 2026 row ranked 12th for
# the German trial question while two rows of the same page ranked in the top 8
# (issue #257). Twice the spec's k keeps a turn's document text near 8k tokens
# (chunks are at most 512 tokens, docs/specs/10-knowledge-index.md).
MAX_HITS = 2 * DEFAULT_K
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


class Qualification(TypedDict):
    """A verified original condition and its own source page."""

    quote: str
    page: int
    chunk_id: str
    lang: str


class SupportingDocument(TypedDict):
    chunk_id: str
    document_id: str
    document_revision: str
    doc_url: str
    title: str
    page: int
    evidence_product_id: int


def _document_title(document: dict[str, Any], lang: str) -> str:
    """Use only the current association's reviewed display title, when present."""
    german = document.get("title_de")
    if lang == "de" and isinstance(german, str) and german.strip():
        return german
    title = document.get("title")
    return title if isinstance(title, str) else ""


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


def is_passage(text: str) -> bool:
    """Whether a chunk is worth a hit: a table, or prose of at least MIN_WORDS words."""
    return "|" in text or len(_WORD.findall(text)) >= MIN_WORDS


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


class Permit(TypedDict):
    document_id: str
    document_revision: str
    url: str
    product_ids: list[int]
    evidence_product_id: int
    table_header: NotRequired[str]
    table_text: NotRequired[str]
    scope_note: NotRequired[str]
    qualifications: NotRequired[list[Qualification]]
    qualification_required: NotRequired[bool]
    warranty_terms: NotRequired[bool]
    warranty_procedure: NotRequired[bool]
    product_models: NotRequired[list[str]]
    supporting_documents: NotRequired[list[SupportingDocument]]
    conditional_certificate: NotRequired[bool]
    compatibility_iot: NotRequired[bool]
    title: NotRequired[str]


class _Auto:
    """Marker: pick the query encoder from the index's recorded model."""


AUTO = _Auto()


class ServingMismatch(RuntimeError):
    """A managed generation needs rebuilding for this process's serving rules."""


class DocumentIndex:
    """A read-only connection to one built index."""

    def __init__(self, path: Path, encoder: Embedder | None | _Auto = AUTO) -> None:
        self.path = path
        self._retry_at = 0.0
        self._proof_products: dict[int, dict[str, Any]] = {}
        self._model_proofs: dict[str, bool] = {}
        self._table_headers: dict[str, str | None] = {}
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

        self._column_texts = self._prepare_table_texts()

    def _prepare_table_texts(self) -> dict[str, str]:
        """Reconstruct source conditions once per opened immutable generation.

        Native table fragments without grants and notes in other passages can
        constrain a row. Keep the complete source order, independent of the
        first requested products. No Woo permission is decided at load time.
        """
        if (
            not self.model_identity_revision
            or not self._db.execute(
                "SELECT 1 FROM sqlite_master WHERE type='table' AND name='chunk_scopes'"
            ).fetchone()
        ):
            return {}
        scopes = {
            cid: json.loads(proof)
            for cid, proof in self._db.execute(
                # Qualified projections are excluded by their presence alone.
                # Keep the complete proof for all other native/single tables.
                "SELECT s.chunk_id, CASE WHEN json_type(s.proof,'$.table_projection') "
                """IS NOT NULL THEN '{"basis":"table_projection"}' ELSE s.proof END """
                "FROM chunk_scopes s JOIN chunks c ON c.id=s.chunk_id WHERE c.kind='table'"
            )
        }
        chunks = self._db.execute(
            "SELECT doc_sha256,page,kind,id,text FROM chunks ORDER BY rowid"
        ).fetchall()
        return unqualified_table_columns(chunks, scopes)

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
        if isinstance(self.encoder, GeminiEmbedder):
            self.encoder.close()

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
        if not scored:
            return []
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
        hits = []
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
            hits.append(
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
                )
            )
        return hits

    @property
    def ranking(self) -> str:
        return (
            "rrf"
            if self.encoder is not None and time.monotonic() >= self._retry_at
            else "keywords"
        )

    def _query_vector(self, query: str, *, fresh: bool) -> bytes | None:
        encoder = self.encoder
        if encoder is None or time.monotonic() < self._retry_at:
            return None
        # The SDK's socket timeout applies per operation. Bound total wall time,
        # including local budget admission, DNS, handshakes and the hot spare.
        future = (
            _ENCODERS.submit(encoder.embed_query, query, fresh=True)
            if fresh and isinstance(encoder, GeminiEmbedder)
            else _ENCODERS.submit(encoder.embed_query, query)
        )
        try:
            return future.result(timeout=QUERY_TIMEOUT)
        except Exception as error:
            future.cancel()
            self._retry_at = time.monotonic() + CIRCUIT_SECONDS
            log.warning(
                "genie.retrieval.embed_fallback_fts5 cause=%s cooldown=%ds",
                type(error).__name__,
                CIRCUIT_SECONDS,
            )
            return None

    def rag_health(self, publication: Snapshot | None = None) -> dict[str, Any]:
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
            "status": ("ok" if self.ranking == "rrf" else "degraded")
            if valid
            else "error",
            "fts5_chunks": count,
            "hits": len(hits),
            "elapsed_ms": elapsed,
            "ranking": self.ranking,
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
        permits = (
            self.permissions(publication, product_ids, lang)
            if publication is not None
            else None
        )
        if permits == {} or product_ids == []:
            return []
        if query_vector is None:
            query_vector = self._query_vector(query, fresh=fresh)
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
            scope = self.scope(scoped_ids, doc_types, scoped_shas)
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
            hits = [
                hit
                for hit in self.hits(
                    [
                        (rowid, float(-position))
                        for position, rowid in enumerate(ranked)
                    ],
                    lang,
                )
                if is_passage(hit.text)
            ]
            hits = self._permitted_hits(hits, permits)
            if hits:
                if not neighbours:
                    return hits[:k]
                expanded = self.with_page_neighbours(
                    hits[:k],
                    lang,
                    allowed_rows=set(permits) if permits is not None else None,
                )
                return self._permitted_hits(expanded, permits)
        return []

    def _permitted_hits(
        self, hits: Sequence[DocumentHit], permits: dict[int, Permit] | None
    ) -> list[DocumentHit]:
        """Apply the same current association to ranked hits and neighbours."""
        if permits is None:
            return list(hits)
        output = []
        for hit in hits:
            row = self._db.execute(
                "SELECT rowid FROM chunks WHERE id=?", (hit.chunk_id,)
            ).fetchone()
            if row is None or row[0] not in permits:
                continue
            permit = permits[row[0]]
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
    ) -> list[DocumentHit]:
        """The hits with their neighbours, `limit` in all.

        A hit's neighbours are the other passages of its page and, for a short
        datasheet (SHORT_DATASHEET_PAGES), of the whole document, same page first,
        each in reading order. They follow the last hit already placed from that
        page; hits are visited in rank order. A neighbour carries its hit's score.
        """
        out = list(hits)
        seen = {hit.chunk_id for hit in hits}
        for hit in hits:
            if len(out) >= limit:
                break
            whole = self._db.execute(
                "SELECT 1 FROM documents WHERE sha256 = ? AND doc_type = 'datasheet'"
                " AND pages <= ?",
                (hit.doc_sha256, SHORT_DATASHEET_PAGES),
            ).fetchone()
            rows = self._db.execute(
                "SELECT c.rowid FROM chunks c WHERE c.doc_sha256 = ?"
                + ("" if whole else " AND c.page = ?")
                + " ORDER BY c.page != ?, c.page, c.rowid",
                (hit.doc_sha256, hit.page)
                if whole
                else (hit.doc_sha256, hit.page, hit.page),
            ).fetchall()
            neighbours = [
                neighbour
                for neighbour in self.hits(
                    [
                        (row[0], hit.score)
                        for row in rows
                        if allowed_rows is None or row[0] in allowed_rows
                    ],
                    lang,
                )
                if neighbour.chunk_id not in seen and is_passage(neighbour.text)
            ][: limit - len(out)]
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
        """Intersect loaded per-chunk applicability with current Woo associations.

        SHA only reuses parsing. An active association must match its own identity,
        content revision and product revision; another same-SHA URL grants nothing.
        A mixed-model chunk is released only while every model it contains is allowed.
        Old indexes have no proof tables and therefore authorize no chunks.
        """
        self._require_serving()
        # Missing identity is an observable legacy generation, never a grant.
        if (
            not self.model_identity_revision
            or self.model_identity_revision != snapshot.model_identity_revision
        ):
            return {}
        tables = {
            r[0]
            for r in self._db.execute(
                "SELECT name FROM sqlite_master WHERE type='table'"
            )
        }
        if "publication_documents" not in tables or "chunk_scopes" not in tables:
            return {}
        loaded_products = dict(
            self._db.execute(
                "SELECT product_id, product_revision FROM publication_products"
            )
        )
        allowed = {
            pid
            for pid, revision in loaded_products.items()
            if pid in snapshot.products
            and snapshot.products[pid]["product_revision"] == revision
        }
        wanted = (
            allowed
            if requested is None
            else {snapshot.canonical(pid) for pid in requested}.intersection(allowed)
        )
        if not wanted:
            return {}
        associations: dict[str, list[dict[str, Any]]] = {}
        for did, revision, sha, pid in self._db.execute(
            "SELECT document_id, document_revision, blob_sha256, product_id FROM publication_documents"
        ):
            current = snapshot.documents.get(did)
            if (
                pid not in allowed
                or current is None
                or current["document_revision"] != revision
                or current["blob_sha256"] != sha
                or pid not in current["product_ids"]
            ):
                continue
            associations.setdefault(sha, []).append(
                {
                    "document_id": did,
                    "document_revision": revision,
                    "blob_sha256": sha,
                    "url": current["url"],
                    "product_id": pid,
                    "product_revision": loaded_products[pid],
                }
            )
        output: dict[int, Permit] = {}
        if requested is not None:
            proof_rows = self._db.execute(
                "SELECT s.chunk_id,s.proof FROM chunk_products c "
                "JOIN chunk_scopes s ON s.chunk_id=c.chunk_id "
                "WHERE EXISTS (SELECT 1 FROM json_each(c.product_ids) "
                "WHERE value IN (SELECT value FROM json_each(?)))",
                (json.dumps(list(wanted)),),
            )
        else:
            proof_rows = self._db.execute("SELECT chunk_id,proof FROM chunk_scopes")
        scopes = {cid: json.loads(proof) for cid, proof in proof_rows}
        # Source text is immutable for this index. Model-dependent proofs
        # use every current Woo product, while document grants below are read and
        # checked independently on every search.
        if self._proof_products != snapshot.products:
            self._proof_products = deepcopy(snapshot.products)
            self._model_proofs.clear()
            self._table_headers.clear()

        def checked_model_scope(
            proof: Mapping[str, Any],
            ids: Sequence[int],
            products: Mapping[int, Mapping[str, Any]],
            *,
            sha: str,
            chunk_id: str,
            text: str,
        ) -> bool:
            # Nested certificate origins carry their own proof, even if they
            # refer to the same source chunk as an indexed row.
            if proof is not scopes.get(chunk_id):
                return valid_model_scope(
                    proof, ids, products, sha=sha, chunk_id=chunk_id, text=text
                )
            if chunk_id not in self._model_proofs:
                self._model_proofs[chunk_id] = valid_model_scope(
                    proof, ids, products, sha=sha, chunk_id=chunk_id, text=text
                )
            return self._model_proofs[chunk_id]

        axis_anchors = self._external_axis_anchors()
        column_texts = self._column_texts
        for row, sha, raw_ids, cid, text in self._db.execute(
            "SELECT c.rowid, c.doc_sha256, cp.product_ids, c.id, c.text FROM chunks c JOIN chunk_products cp ON cp.chunk_id=c.id"
        ):
            if (
                scopes.get(cid, {}).get("model_identity_revision")
                != self.model_identity_revision
            ):
                continue
            ids = set(json.loads(raw_ids))
            if not ids or not ids.issubset(allowed) or not ids.intersection(wanted):
                continue
            authorized = authorize_chunk(
                sha,
                sorted(ids),
                associations.get(sha, []),
                scopes.get(cid),
                products=snapshot.products,
                documents=snapshot.documents,
                chunk_id=cid,
                text=text,
                external_axis_anchors=axis_anchors,
                require_table_anchor=self._table_anchors_required,
                model_scope_check=checked_model_scope,
            )
            if authorized:
                if cid not in self._table_headers:
                    self._table_headers[cid] = table_header(
                        scopes.get(cid),
                        sorted(ids),
                        snapshot.products,
                        chunk_id=cid,
                        text=text,
                        projection_check=checked_model_scope,
                    )
                header = self._table_headers[cid]
                if header is None:
                    continue
                if cid in column_texts and not column_texts[cid]:
                    continue
                association = authorized[0]
                output[row] = {
                    "document_id": str(association["document_id"]),
                    "document_revision": str(association["document_revision"]),
                    "url": str(association["url"]),
                    "product_ids": sorted(ids),
                    "evidence_product_id": association["product_id"],
                    "table_header": header,
                }
                current_document = snapshot.documents[str(association["document_id"])]
                title = _document_title(current_document, lang)
                if title:
                    output[row]["title"] = title
                if scopes.get(cid, {}).get("basis") == "matrix_reference":
                    from linker_genie.matrix_reference import lynx_conditions

                    matrix_ref = scopes[cid]["matrix_reference"]
                    matrix_sheet = matrix_ref.get("sheet")
                    if "manual" in matrix_ref:
                        manual_ref = matrix_ref["manual"]
                        active_manual = snapshot.documents[manual_ref["document_id"]]
                        output[row]["supporting_documents"] = [
                            {
                                "chunk_id": manual_ref["chunk"],
                                "document_id": manual_ref["document_id"],
                                "document_revision": manual_ref["document_revision"],
                                "doc_url": active_manual["url"],
                                "title": _document_title(active_manual, lang),
                                "page": manual_ref["page"],
                                "evidence_product_id": association["product_id"],
                            }
                        ]
                        output[row]["qualifications"] = [
                            {
                                "quote": condition.quote,
                                "page": condition.page,
                                "chunk_id": condition.chunk_id,
                                "lang": condition.lang,
                            }
                            for condition in lynx_conditions(matrix_ref)
                        ]
                        output[row]["qualification_required"] = True
                    if matrix_sheet:
                        source_doc = snapshot.documents[matrix_sheet["document_id"]]
                        output[row]["supporting_documents"] = [
                            {
                                "chunk_id": matrix_sheet[key],
                                "document_id": source_doc["document_id"],
                                "document_revision": source_doc["document_revision"],
                                "doc_url": source_doc["url"],
                                "title": _document_title(source_doc, lang),
                                "page": num,
                                "evidence_product_id": association["product_id"],
                            }
                            for num, key in (
                                (1, "cover_chunk_id"),
                                (2, "model_chunk_id"),
                            )
                        ]
                if scopes.get(cid, {}).get("basis") == "compatibility_inverter":
                    relation = scopes[cid]["compatibility_inverter"]
                    support = relation["support_document"]
                    support_doc = snapshot.documents[support["document_id"]]
                    output[row]["supporting_documents"] = [
                        {
                            "chunk_id": relation["axis_chunk_id"],
                            "document_id": support["document_id"],
                            "document_revision": support["document_revision"],
                            "doc_url": support_doc["url"],
                            "title": _document_title(support_doc, lang),
                            "page": 2,
                            "evidence_product_id": relation["inverter_id"],
                        }
                    ]
                    note = inverter_condition(relation["base_text"])
                    if note:
                        base_proof = relation["base_scope"]["compatibility_series"]
                        anchor = axis_anchors[base_proof["table_chunk_id"]]
                        original = next(
                            (
                                source
                                for source in anchor["axis_source"]
                                if " ".join(source["text"].splitlines())
                                == " ".join(relation["base_text"].splitlines()[2:])
                            ),
                            None,
                        )
                        if original is None:
                            output.pop(row, None)
                            continue
                        output[row]["qualifications"] = [
                            {
                                "quote": note,
                                "page": relation["source_page"],
                                "chunk_id": original["chunk_id"],
                                "lang": relation["lang"],
                            }
                        ]
                        output[row]["qualification_required"] = True
                if scopes.get(cid, {}).get("basis") == "compatibility_iot":
                    relation = scopes[cid]["compatibility_iot"]
                    output[row]["qualifications"] = [
                        {
                            "quote": iot_condition(
                                axis_anchors[physical_key(relation[key])]["row_text"],
                                page_number,
                            ),
                            "page": page_number,
                            "chunk_id": relation[key],
                            "lang": "en",
                        }
                        for key, page_number in (
                            ("first_chunk_id", 7),
                            ("second_chunk_id", 9),
                        )
                    ]
                    output[row]["qualification_required"] = True
                    output[row]["compatibility_iot"] = True
                    document = snapshot.documents[str(association["document_id"])]
                    output[row]["supporting_documents"] = [
                        {
                            "chunk_id": relation["second_chunk_id"],
                            "document_id": str(association["document_id"]),
                            "document_revision": str(association["document_revision"]),
                            "doc_url": str(association["url"]),
                            "title": _document_title(document, lang),
                            "page": 9,
                            "evidence_product_id": association["product_id"],
                        }
                    ]
                if scopes.get(cid, {}).get("basis") == "compatibility_esa":
                    from linker_genie.compatibility_esa import (
                        AXIS,
                        IOT_9,
                        IOT_13,
                        MANUAL_METER,
                        METER_CT,
                        METER_PARALLEL,
                        P9,
                        P13,
                    )

                    relation = scopes[cid]["compatibility_esa"]
                    support = relation["support_document"]
                    manual = snapshot.documents[support["document_id"]]
                    output[row]["supporting_documents"] = [
                        {
                            "chunk_id": AXIS,
                            "document_id": support["document_id"],
                            "document_revision": support["document_revision"],
                            "doc_url": manual["url"],
                            "title": _document_title(manual, lang),
                            "page": 4,
                            "evidence_product_id": relation["inverter_id"],
                        }
                    ]
                    if snapshot.products[relation["device_id"]]["model"] == "GMK330":
                        output[row]["qualifications"] = [
                            {
                                "quote": METER_CT,
                                "page": 35,
                                "chunk_id": MANUAL_METER,
                                "lang": "en",
                            },
                            {
                                "quote": METER_PARALLEL,
                                "page": 35,
                                "chunk_id": MANUAL_METER,
                                "lang": "en",
                            },
                        ]
                        output[row]["supporting_documents"].append(
                            {
                                "chunk_id": MANUAL_METER,
                                "document_id": support["document_id"],
                                "document_revision": support["document_revision"],
                                "doc_url": manual["url"],
                                "title": _document_title(manual, lang),
                                "page": 35,
                                "evidence_product_id": relation["inverter_id"],
                            }
                        )
                    else:
                        output[row]["qualifications"] = [
                            {"quote": IOT_9, "page": 9, "chunk_id": P9, "lang": "en"},
                            {
                                "quote": IOT_13,
                                "page": 13,
                                "chunk_id": P13,
                                "lang": "en",
                            },
                        ]
                        document = snapshot.documents[str(association["document_id"])]
                        output[row]["supporting_documents"].append(
                            {
                                "chunk_id": P13,
                                "document_id": str(association["document_id"]),
                                "document_revision": str(
                                    association["document_revision"]
                                ),
                                "doc_url": str(association["url"]),
                                "title": _document_title(document, lang),
                                "page": 13,
                                "evidence_product_id": association["product_id"],
                            }
                        )
                    output[row]["qualification_required"] = True
                if scopes.get(cid, {}).get("basis") == "hs3_conditional_certificate":
                    relation = scopes[cid]["hs3_conditional_certificate"]
                    source_docs = relation["source_documents"]
                    output[row]["conditional_certificate"] = True
                    output[row]["product_models"] = [relation["model"]]
                    output[row]["supporting_documents"] = []
                    for role, source_id, page_number in (
                        ("datasheet", DATA_MODELS, 2),
                        ("manual", MANUAL_MODEL, 18),
                    ):
                        reference = source_docs[role]
                        document = snapshot.documents[reference["document_id"]]
                        output[row]["supporting_documents"].append(
                            {
                                "chunk_id": source_id,
                                "document_id": reference["document_id"],
                                "document_revision": reference["document_revision"],
                                "doc_url": document["url"],
                                "title": _document_title(document, lang),
                                "page": page_number,
                                "evidence_product_id": relation["product_id"],
                            }
                        )
                if cid in column_texts:
                    output[row]["table_text"] = column_texts[cid]
                if scopes.get(cid, {}).get("basis") == "warranty_procedure":
                    output[row]["scope_note"] = CONDITIONAL_CLAIMS_NOTE
                    output[row]["warranty_procedure"] = True
                    output[row]["product_models"] = [
                        str(snapshot.products[pid].get("model", ""))
                        for pid in sorted(ids)
                    ]
                if scopes.get(cid, {}).get("basis") == "warranty_terms":
                    proof = scopes[cid]
                    rendered = terms_text(
                        proof["warranty_scope"], proof["source_chunk_ids"]
                    )
                    if rendered is None or rendered[0] != text:
                        output.pop(row, None)
                        continue
                    output[row]["qualifications"] = [
                        Qualification(
                            quote=source["quote"],
                            page=source["page"],
                            chunk_id=source["chunk_id"],
                            lang=source["lang"],
                        )
                        for source in rendered[1]
                    ]
                    output[row]["qualification_required"] = True
                    output[row]["warranty_terms"] = True
                    output[row]["product_models"] = [
                        str(snapshot.products[pid].get("model", ""))
                        for pid in sorted(ids)
                    ]
                    value = proof["warranty_scope"]
                    if value.get("policy", {}).get(
                        "format"
                    ) == "hs3_series_standard_warranty" and {
                        "datasheet",
                        "manual",
                    }.issubset(value.get("source_documents", {})):
                        refs = value["source_documents"]
                        output[row]["supporting_documents"] = []
                        for role, source_id, page_number in (
                            ("datasheet", DATA_MODELS, 2),
                            ("manual", MANUAL_MODEL, 18),
                        ):
                            ref = refs[role]
                            document = snapshot.documents[ref["document_id"]]
                            output[row]["supporting_documents"].append(
                                {
                                    "chunk_id": source_id,
                                    "document_id": ref["document_id"],
                                    "document_revision": ref["document_revision"],
                                    "doc_url": document["url"],
                                    "title": _document_title(document, lang),
                                    "page": page_number,
                                    "evidence_product_id": value["product_id"],
                                }
                            )
                projection = scopes.get(cid, {}).get("table_projection", {})
                if isinstance(projection, dict) and projection.get("footnote_sources"):
                    output[row]["qualifications"] = [
                        Qualification(
                            quote=source["quote"],
                            page=source["page"],
                            chunk_id=source["chunk_id"],
                            lang=source["lang"],
                        )
                        for source in projection["footnote_sources"]
                    ]
                    output[row]["qualification_required"] = True
        return output

    def _external_axis_anchors(self) -> dict[str, Any]:
        """Read table digests and recheck HS3 source text under separate keys."""
        row = self._db.execute(
            "SELECT value FROM meta WHERE key = 'external_axis_anchors'"
        ).fetchone()
        source_rows = self._db.execute(
            "SELECT id,doc_sha256,page,kind,text FROM chunks WHERE id IN "
            "(SELECT value FROM json_each(?))",
            (json.dumps(list(SOURCES)),),
        ).fetchall()
        source_anchors = hs3_anchors(source_rows)
        from linker_genie.hs3_warranty_terms import ALL_SOURCES as HS3_WARRANTY_SOURCES
        from linker_genie.hs3_warranty_terms import anchors as hs3_warranty_anchors

        warranty_rows = self._db.execute(
            "SELECT id,doc_sha256,page,kind,text FROM chunks WHERE id IN "
            "(SELECT value FROM json_each(?))",
            (json.dumps(list(HS3_WARRANTY_SOURCES)),),
        ).fetchall()
        source_anchors.update(hs3_warranty_anchors(warranty_rows))
        from linker_genie.compatibility_esa import SOURCES as ESA_SOURCES
        from linker_genie.compatibility_esa import source_anchors as esa_source_anchors

        esa_rows = self._db.execute(
            "SELECT id,doc_sha256,page,kind,text FROM chunks WHERE id IN "
            "(SELECT value FROM json_each(?))",
            (json.dumps(list(ESA_SOURCES)),),
        ).fetchall()
        source_anchors.update(esa_source_anchors(esa_rows))
        if row is None:
            return source_anchors
        try:
            anchors = json.loads(row[0])
        except (TypeError, ValueError):
            return {}
        if not isinstance(anchors, dict):
            return {}
        verified: dict[str, Any] = {}
        for table_id, anchor in anchors.items():
            if not isinstance(table_id, str) or not isinstance(anchor, dict):
                continue
            if anchor.get("kind") == "esa_iot_row":
                from linker_genie.compatibility_esa import row_key as esa_row_key
                from linker_genie.compatibility_esa import valid_row as valid_esa_row

                sha, page, cid, text = (
                    anchor.get("source_sha256"),
                    anchor.get("source_page"),
                    anchor.get("target_chunk_id"),
                    anchor.get("source_text"),
                )
                if (
                    isinstance(sha, str)
                    and type(page) is int
                    and isinstance(cid, str)
                    and isinstance(text, str)
                    and table_id == esa_row_key(cid)
                    and self._db.execute(
                        "SELECT doc_sha256,page,kind,text FROM chunks WHERE id = ?",
                        (cid,),
                    ).fetchone()
                    == (sha, page, "table", text)
                    and native_chunk_id_matches(sha, page, "table", text, cid)
                    and valid_esa_row(anchor, sha, cid, text)
                ):
                    verified[table_id] = anchor
                continue
            if anchor.get("kind") in {"series_axis", "iot_matrix"}:
                sha = anchor.get("source_sha256")
                page = anchor.get("source_page")
                cid = anchor.get("target_chunk_id")
                text = anchor.get("source_text")
                kind = "text" if anchor["kind"] == "series_axis" else "table"
                if (
                    isinstance(sha, str)
                    and type(page) is int
                    and isinstance(cid, str)
                    and isinstance(text, str)
                    and table_id == physical_key(cid)
                    and self._db.execute(
                        "SELECT doc_sha256,page,kind,text FROM chunks WHERE id = ?",
                        (cid,),
                    ).fetchone()
                    == (sha, page, kind, text)
                    and native_chunk_id_matches(sha, page, kind, text, cid)
                    and valid_physical_evidence(anchor, sha, cid, text)
                ):
                    verified[table_id] = anchor
                continue
            if anchor.get("kind") == "policy_text":
                sha, page, text, lang, section = (
                    anchor.get("source_sha256"),
                    anchor.get("source_page"),
                    anchor.get("text"),
                    anchor.get("lang"),
                    anchor.get("section"),
                )
                if (
                    isinstance(sha, str)
                    and type(page) is int
                    and isinstance(text, str)
                    and self._db.execute(
                        "SELECT doc_sha256,page,kind,text,lang,section FROM chunks WHERE id = ?",
                        (table_id,),
                    ).fetchone()
                    == (sha, page, "text", text, lang, section)
                    and native_chunk_id_matches(sha, page, "text", text, table_id)
                ):
                    verified[table_id] = anchor
                continue
            if anchor.get("kind") == "pdf_cover":
                sha, page, cover_text = (
                    anchor.get("source_sha256"),
                    anchor.get("source_page"),
                    anchor.get("text"),
                )
                if (
                    isinstance(sha, str)
                    and isinstance(cover_text, str)
                    and self._db.execute(
                        "SELECT doc_sha256,page,kind,text FROM chunks WHERE id = ?",
                        (table_id,),
                    ).fetchone()
                    == (sha, page, "text", cover_text)
                    and valid_pdf_cover(anchor, sha, table_id, cover_text)
                ):
                    verified[table_id] = anchor
                continue
            origins = anchor.get("axis_source")
            sha, page = anchor.get("source_sha256"), anchor.get("source_page")
            if (
                not isinstance(sha, str)
                or type(page) is not int
                or not isinstance(origins, list)
                or any(
                    not isinstance(origin, dict)
                    or not isinstance(origin.get("chunk_id"), str)
                    or not isinstance(origin.get("text"), str)
                    for origin in origins
                )
            ):
                continue
            table = self._db.execute(
                "SELECT doc_sha256,page,kind,text FROM chunks WHERE id = ?", (table_id,)
            ).fetchone()
            if (
                table is None
                or table[:3] != (sha, page, "table")
                or not native_chunk_id_matches(sha, page, "table", table[3], table_id)
            ):
                continue
            if "compatibility_section" in anchor:
                if (
                    self._db.execute(
                        "SELECT section FROM chunks WHERE id = ?", (table_id,)
                    ).fetchone()
                    != (anchor["compatibility_section"],)
                    or anchor.get("compatibility_table_text") != table[3]
                ):
                    continue
            if "overview_section" in anchor and self._db.execute(
                "SELECT section FROM chunks WHERE id = ?", (table_id,)
            ).fetchone() != (anchor["overview_section"],):
                continue
            if anchor.get("kind") == "policy_table" or "overview_fragments" in anchor:
                fragments = (
                    anchor.get("fragments")
                    if anchor.get("kind") == "policy_table"
                    else anchor.get("overview_fragments")
                )
                if (
                    not isinstance(fragments, list)
                    or not fragments
                    or any(
                        not isinstance(fragment, dict)
                        or not isinstance(fragment.get("chunk_id"), str)
                        or not isinstance(fragment.get("text"), str)
                        or not isinstance(fragment.get("rows"), list)
                        or not native_chunk_id_matches(
                            sha, page, "table", fragment["text"], fragment["chunk_id"]
                        )
                        or self._db.execute(
                            "SELECT doc_sha256,page,kind,text FROM chunks WHERE id = ?",
                            (fragment["chunk_id"],),
                        ).fetchone()
                        != (sha, page, "table", fragment["text"])
                        for fragment in fragments
                    )
                ):
                    continue
            if any(
                self._db.execute(
                    "SELECT doc_sha256,page,kind,text FROM chunks WHERE id = ?",
                    (origin["chunk_id"],),
                ).fetchone()
                != (sha, page, "text", origin["text"])
                or not native_chunk_id_matches(
                    sha, page, "text", origin["text"], origin["chunk_id"]
                )
                for origin in origins
            ):
                continue
            notes = anchor.get("footnote_sources", [])
            if not isinstance(notes, list):
                notes = []
            verified_notes = []
            for note in notes:
                if (
                    not isinstance(note, dict)
                    or type(note.get("page")) is not int
                    or not isinstance(note.get("chunk_id"), str)
                    or not isinstance(note.get("text"), str)
                    or not isinstance(note.get("quote"), str)
                    or note.get("lang") not in ("en", "de")
                    or note["text"].splitlines().count(note["quote"]) != 1
                    or not native_chunk_id_matches(
                        sha, note["page"], "text", note["text"], note["chunk_id"]
                    )
                    or self._db.execute(
                        "SELECT doc_sha256,page,kind,text,lang FROM chunks WHERE id = ?",
                        (note["chunk_id"],),
                    ).fetchone()
                    != (sha, note["page"], "text", note["text"], note["lang"])
                ):
                    continue
                verified_notes.append(note)
            verified[table_id] = {**anchor, "footnote_sources": verified_notes}
        verified.update(source_anchors)
        return verified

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
    path = Path(os.environ.get("GENIE_INDEX", str(DEFAULT_INDEX))).resolve(strict=True)
    # Resolve before comparing: switching `current` must reopen the actual file.
    if _DEFAULT is None or _DEFAULT.path != path:
        replacement = DocumentIndex(path)
        previous = _DEFAULT
        _DEFAULT = replacement
        if previous is not None:
            previous.close()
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
