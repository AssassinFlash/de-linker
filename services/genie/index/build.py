"""Build: inventory -> parse -> chunk -> embed -> store (`just index`).

Runs on the Mac, offline except for reading the media library and products (GET),
downloading our own PDFs and, for an API model, embedding. Writes
`<INDEX_DIR>/builds/<version>/` with
- `corpus/`: the intermediate JSONL every store is made from (index.corpus);
- `index.sqlite` (index.store) and, with `--mariadb`, `index-mariadb.sql` (index.mariadb);
- `manifest.json`: what was built from what, sizes, timings, failures;
- `coverage.json`: per document, pages, pages with chunks, and why each page without
  a chunk has none.
`ops/publish_index.py` ships `index.sqlite` with its manifest.
"""

from __future__ import annotations

import argparse
import hashlib
import json
import os
import shutil
import sqlite3
import sys
import time
from collections.abc import Callable, Iterable, Sequence
from dataclasses import asdict, dataclass, replace
from pathlib import Path
from typing import TYPE_CHECKING, Any

if TYPE_CHECKING:
    from index.native_reuse import NativeCorpus

from index import corpus, extract, inventory, mariadb, parse, store
from index.chunking import (
    MAX_TOKENS,
    Chunk,
    DocumentMeta,
    Tokenizer,
    chunk_document,
    context_header,
)
from index.compatibility_physical import (
    extract_compatibility_evidence,
    needs_compatibility_evidence,
)
from index.corpus import DocumentRow
from index.paths import INDEX_DIR, INVENTORY_PATH, PARSED_DIR, PDF_DIR
from index.physical_evidence import (
    attach_physical_evidence,
    extract_diagram_evidence,
    needs_diagram_evidence,
)
from index.preparation import recipe_revision
from index.table_gate import audit as table_audit
from linker_genie.embedding import (
    BGE_M3,
    MODELS,
    OPEN_MODELS,
    Embedder,
    OnnxEmbedder,
    Passage,
    gemini_from_env,
    sha256_of,
)
from linker_genie.preparation import serving_revision
from linker_genie.publication import knowledge_progress

INDEX_FILE = "index.sqlite"
# Chunk sizes are counted in XLM-RoBERTa tokens, the tokenizer of BGE-M3 and of
# multilingual-e5, for every model: all models then embed identical chunks, which the
# bake-off needs (docs/research/2026-10-09/embedding-bakeoff.md).
CHUNK_TOKENIZER = "BAAI/bge-m3"
# The model `just index` builds with: the bake-off's choice. gemini-embedding-2 beat
# the best open model by 13.0 points of recall@5 (docs/research/2026-10-09/
# embedding-bakeoff.md), so the index ships with API vectors (location A); building
# needs a paid GEMINI_API_KEY. The open models remain one flag away
# (--model) for a VPS-only index.
DEFAULT_MODEL = "gemini-embedding-2"


@dataclass
class Coverage:
    """How much of one document reached the index."""

    sha256: str
    url: str
    status: str
    pages: int
    pages_with_chunks: int
    chunks: int
    empty_pages: dict[int, str]
    error: str = ""


def empty_page_reasons(pdf_path: Path, pages: Iterable[int]) -> dict[int, str]:
    """Why each page that yielded no chunk has none, from its text layer and images."""
    import pypdfium2

    reasons: dict[int, str] = {}
    pdf = pypdfium2.PdfDocument(str(pdf_path))
    try:
        for number in pages:
            page = pdf[number - 1]
            chars = len(page.get_textpage().get_text_range().strip())
            images = sum(
                1
                for item in page.get_objects()
                if item.type == pypdfium2.raw.FPDF_PAGEOBJ_IMAGE
            )
            if chars:
                reasons[number] = (
                    f"text layer of {chars} characters, none of it body text: Docling classed it "
                    "as page header or footer"
                )
            elif images:
                reasons[number] = (
                    f"no text layer; OCR of its {images} image(s) found no text"
                )
            else:
                reasons[number] = "blank: no text layer and no image"
    finally:
        pdf.close()
    return reasons


def failure_reason(pdf_path: Path, errors: Sequence[str]) -> str:
    """Why a document could not be parsed at all."""
    tail = pdf_path.read_bytes()[-1024:]
    if b"%%EOF" not in tail:
        return (
            "hosted file is truncated: it ends without the %%EOF trailer, so PDF readers "
            f"(PDFium, Poppler) cannot open it; {'; '.join(errors)}"
        )
    return "; ".join(errors) or "Docling produced no document"


class EmbeddingCache:
    """Vectors already computed for one encoder fingerprint and a text, across builds.

    The key carries the whole fingerprint (model, revision, ONNX and tokenizer hashes,
    input format), the same identity `DocumentIndex` checks a query encoder against:
    a rebuilt model under the same name - a new revision, a re-exported ONNX file -
    never reuses the old vectors.
    """

    def __init__(self, path: Path) -> None:
        # Several builds may fill the cache at once (one per model): wait for the lock.
        self._db = sqlite3.connect(path, timeout=300)
        self._db.execute(
            "CREATE TABLE IF NOT EXISTS vectors (key TEXT PRIMARY KEY, vector BLOB NOT NULL)"
        )

    def _key(self, fingerprint: str, passage: Passage) -> str:
        return hashlib.sha256(
            f"{fingerprint}\0{passage.title}\0{passage.text}".encode()
        ).hexdigest()

    def embed(
        self, embedder: Embedder, passages: Sequence[Passage], batch: int = 256
    ) -> list[bytes]:
        fingerprint = json.dumps(embedder.fingerprint, sort_keys=True)
        keys = [self._key(fingerprint, passage) for passage in passages]
        found: dict[str, bytes] = {}
        for start in range(0, len(keys), 900):
            part = keys[start : start + 900]
            marks = ",".join("?" * len(part))
            found.update(
                self._db.execute(
                    f"SELECT key, vector FROM vectors WHERE key IN ({marks})", part
                )
            )
        missing = [index for index, key in enumerate(keys) if key not in found]
        print(
            f"embedding: {len(passages) - len(missing)} cached, {len(missing)} to compute",
            flush=True,
        )
        for start in range(0, len(missing), batch):
            indices = missing[start : start + batch]
            vectors = embedder.embed_documents([passages[index] for index in indices])
            rows = [
                (keys[index], vector)
                for index, vector in zip(indices, vectors, strict=True)
            ]
            self._db.executemany("INSERT OR REPLACE INTO vectors VALUES (?, ?)", rows)
            self._db.commit()
            found.update(rows)
            print(
                f"  embedded {min(start + batch, len(missing))}/{len(missing)}",
                flush=True,
            )
        return [found[key] for key in keys]

    def close(self) -> None:
        self._db.close()


def passage(chunk: Chunk, title: str) -> Passage:
    """What a model sees of a chunk: its document's title, its context header and text."""
    return Passage(title=title, text=f"{chunk.header}\n{chunk.text}")


def model_identity(embedder: Embedder) -> str:
    """The name the index records for `embedder`: its fingerprint's, not its wire name.

    The stable identity preserves the existing Gemini index and embedding cache
    through the migration to the official SDK.
    """
    return str(embedder.fingerprint.get("model") or embedder.model)


def _meta(document: inventory.Document) -> DocumentMeta:
    return DocumentMeta(
        sha256=document.sha256,
        title_en=document.title_en,
        title_de=document.title_de,
        brands=tuple(document.brands),
        models=tuple(document.models),
        doc_type=document.doc_type,
        lang=document.lang,
    )


def _row(
    document: inventory.Document, pages: int, status: str, error: str = ""
) -> DocumentRow:
    return DocumentRow(
        sha256=document.sha256,
        urls=tuple(document.urls),
        title_en=document.title_en,
        title_de=document.title_de,
        brands=tuple(document.brands),
        models=tuple(document.models),
        doc_type=document.doc_type,
        lang=document.lang,
        pages=pages,
        status=status,
        error=error,
    )


type Originals = dict[str, tuple[DocumentRow, Coverage, list[Chunk]]]


@dataclass
class Chunked:
    """Every document chunked, with what the manifest reports about the chunking."""

    documents: list[DocumentRow]
    products: list[tuple[int, str]]
    chunks: list[Chunk]
    coverage: list[Coverage]
    parsers: set[str]
    parse_seconds: float


def attach_certificate_evidence(
    chunks: list[Chunk], evidence_items: list[dict[str, object]]
) -> list[Chunk]:
    """Attach physical anchors only to the unique original body or table."""
    output = list(chunks)
    for evidence in evidence_items:
        candidates = []
        for index, chunk in enumerate(output):
            if chunk.doc_sha256 != evidence.get(
                "source_sha256"
            ) or chunk.page != evidence.get("source_page"):
                continue
            if evidence.get("kind") == "certificate_page_marker":
                if chunk.kind == "text" and "LCIE declares that" in chunk.text:
                    candidates.append(index)
            elif evidence.get("kind") == "certificate_model_wrap":
                fragments = evidence.get("fragments")
                if not isinstance(fragments, list) or len(fragments) != 2:
                    continue
                if not all(
                    isinstance(item, dict) and isinstance(item.get("text"), str)
                    for item in fragments
                ):
                    continue
                written = str(fragments[0]["text"]) + " " + str(fragments[1]["text"])
                if chunk.kind == "table" and any(
                    cell["text"] == written for cell in chunk.source_cells
                ):
                    candidates.append(index)
        if len(candidates) == 1:
            index = candidates[0]
            output[index] = replace(
                output[index],
                source_certificate_evidence=(
                    *output[index].source_certificate_evidence,
                    evidence,
                ),
            )
    return output


def chunk_all(
    inventory_path: Path,
    pdf_dir: Path,
    parsed_dir: Path,
    tokenizer: Tokenizer,
    detect_lang: Callable[[str], str],
    originals: Originals | None = None,
) -> Chunked:
    """Chunk every inventory document from its cached parse."""
    result = Chunked([], [], [], [], set(), 0.0)
    # Archived bake-off corpora can contain only Docling fixtures. Current Woo
    # publication builds always have the SHA-verified originals from inventory.
    source_geometry = "publication_manifest" in json.loads(inventory_path.read_text())
    result.products = [
        (product.id, product.model)
        for product in inventory.load_products(inventory_path)
        if product.model
    ]
    for document in inventory.load(inventory_path):
        if originals and document.sha256 in originals:
            row, covered, inputs = originals[document.sha256]
            if row != _row(document, row.pages, "indexed"):
                raise RuntimeError("document metadata changed during preparation")
            result.documents.append(row)
            result.coverage.append(covered)
            result.chunks.extend(inputs)
            result.parsers.add(parse.docling_version())
            continue
        doc_dir = parsed_dir / document.sha256
        status = (
            parse.cached_status(doc_dir)
            if source_geometry
            else parse.complete_status(doc_dir)
        )
        pdf_path = pdf_dir / f"{document.sha256}.pdf"
        if status is None or not (doc_dir / "docling.json").is_file():
            error = failure_reason(
                pdf_path, status.errors if status else ["not parsed"]
            )
            result.documents.append(
                _row(document, status.pages if status else 0, "failed", error)
            )
            result.coverage.append(
                Coverage(
                    document.sha256, document.urls[0], "failed", 0, 0, 0, {}, error
                )
            )
            continue
        result.parse_seconds += status.seconds
        result.parsers.add(status.docling)
        physical_chunks: list[Chunk] | None = None
        document_meta = _meta(document)

        def collect_physical(
            pdf: Any,
            sha: str,
            pages: list[extract.Page],
            meta: DocumentMeta = document_meta,
        ) -> None:
            nonlocal physical_chunks
            native = chunk_document(meta, pages, tokenizer, detect_lang)
            evidence: list[dict[str, object]] = []
            extractors = (
                (needs_diagram_evidence, extract_diagram_evidence),
                (needs_compatibility_evidence, extract_compatibility_evidence),
            )
            for needed, inspect in extractors:
                if not needed(sha):
                    continue
                try:
                    evidence.extend(inspect(pdf, sha, native))
                except (OSError, ValueError, IndexError, RuntimeError) as exc:
                    # Preserve the existing native chunks; optional proof is withheld.
                    print(
                        f"physical evidence unavailable ({inspect.__name__}): {exc}",
                        file=sys.stderr,
                    )
            physical_chunks = attach_physical_evidence(native, evidence)

        if source_geometry and (
            needs_diagram_evidence(document.sha256)
            or needs_compatibility_evidence(document.sha256)
        ):
            pages = extract.extract(
                doc_dir,
                status.pages,
                status.garbled_pages,
                pdf_path=pdf_path,
                on_physical=collect_physical,
            )
        else:
            pages = extract.extract(
                doc_dir,
                status.pages,
                status.garbled_pages,
                pdf_path=pdf_path if source_geometry else None,
            )
        chunks = (
            physical_chunks
            if physical_chunks is not None
            else chunk_document(_meta(document), pages, tokenizer, detect_lang)
        )
        if source_geometry and document.doc_type == "certificate":
            chunks = attach_certificate_evidence(
                chunks, extract.certificate_physical_evidence(pdf_path, document.models)
            )
        if source_geometry and document.doc_type == "datasheet":
            cover = extract.pdf_series_cover(pdf_path)
            if cover:
                title = str(cover["text"])
                digest = hashlib.sha256(("text\0" + title).encode()).hexdigest()[:8]
                cid = f"{document.sha256[:12]}-p1-pdf-cover-{digest}"
                header = context_header(_meta(document), "", 1)
                tokens = tokenizer.count(header + "\n" + title)
                if tokens <= MAX_TOKENS and not any(c.id == cid for c in chunks):
                    cover_chunk = Chunk(
                        cid,
                        document.sha256,
                        1,
                        "",
                        "text",
                        header,
                        title,
                        document.lang
                        if document.lang in {"en", "de"}
                        else detect_lang(title),
                        tokens,
                        source_pdf_cover=cover,
                    )
                    # Keep page order: the recovered page-one title must not
                    # inherit a later page's narrower authored context.
                    after_first_page = next(
                        (i for i, c in enumerate(chunks) if c.page > 1), len(chunks)
                    )
                    chunks.insert(after_first_page, cover_chunk)
        result.chunks.extend(chunks)
        with_chunks = {chunk.page for chunk in chunks}
        empty = [
            number for number in range(1, status.pages + 1) if number not in with_chunks
        ]
        result.coverage.append(
            Coverage(
                sha256=document.sha256,
                url=document.urls[0],
                status="indexed",
                pages=status.pages,
                pages_with_chunks=len(with_chunks),
                chunks=len(chunks),
                empty_pages=empty_page_reasons(pdf_path, empty) if empty else {},
            )
        )
        result.documents.append(_row(document, status.pages, "indexed"))
    return result


def embed_corpus(
    source: Path, out_root: Path, embedder: Embedder, mariadb_prefix: str | None = None
) -> Path:
    """A new build from an earlier build's chunks, embedded with `embedder`.

    The bake-off builds every model from one chunking, so all models see identical chunks.
    `--mariadb` exports the same SQL the full build writes.
    """
    meta = corpus.read_meta(source)
    documents = corpus.read_documents(source)
    titles = {document.sha256: document.title_en for document in documents}
    chunks = [chunk for chunk, _ in corpus.read_chunks(source)]
    started = time.monotonic()
    out_root.mkdir(parents=True, exist_ok=True)
    cache = EmbeddingCache(out_root / "embedding-cache.sqlite")
    try:
        vectors = cache.embed(
            embedder, [passage(chunk, titles[chunk.doc_sha256]) for chunk in chunks]
        )
    finally:
        cache.close()
    embedded = time.monotonic()
    version = (
        time.strftime("%Y%m%dT%H%M%SZ", time.gmtime())
        + f"-{time.time_ns() % 1_000_000_000:09d}"
    )
    build_dir = out_root / "builds" / version
    corpus_dir = build_dir / "corpus"
    new_meta = corpus.Meta(
        version,
        model_identity(embedder),
        embedder.dimensions,
        meta.parser,
        meta.max_tokens,
        embedding=embedder.fingerprint,
        publication=meta.publication,
        recipe_revision=meta.recipe_revision,
        # Serving rules are the runtime's, not the source corpus's: this build
        # will be served by whatever code is deployed when it activates. Reusing
        # the source's value made a re-embed silently bind the index to a
        # runtime that no longer exists, and every knowledge read then failed
        # with "managed knowledge index needs matching serving rules"
        # (production, 2026-11-13).
        serving_revision=serving_revision(),
        model_identity_revision=meta.model_identity_revision,
        activation_epoch=meta.activation_epoch,
    )
    products = corpus.read_products(source)
    corpus.write(corpus_dir, new_meta, documents, products, chunks, vectors)
    index_path = build_dir / INDEX_FILE
    store.export(corpus_dir, index_path)
    if mariadb_prefix is not None:
        mariadb.export(corpus_dir, build_dir / "index-mariadb.sql", mariadb_prefix)
    manifest = json.loads((source.parent / "manifest.json").read_text(encoding="utf-8"))
    manifest.update(
        version=version,
        embedding_model=model_identity(embedder),
        dimensions=embedder.dimensions,
        embedded_from=meta.version,
        # Serving rules are the runtime's, not the source corpus's: this build
        # is served by whatever code is deployed when it activates. Copying the
        # source's value bound a re-embed to a runtime that no longer existed,
        # and every knowledge read then failed with "managed knowledge index
        # needs matching serving rules" (production, 2026-11-13).
        serving_revision=new_meta.serving_revision,
        file={
            "name": INDEX_FILE,
            "bytes": index_path.stat().st_size,
            "sha256": sha256_of(index_path),
        },
    )
    manifest["seconds"] = {**manifest["seconds"], "embed": round(embedded - started, 1)}
    (build_dir / "manifest.json").write_text(
        json.dumps(manifest, indent=1, ensure_ascii=False), encoding="utf-8"
    )
    shutil.copy(source.parent / "coverage.json", build_dir / "coverage.json")
    summary = ("version", "file", "chunks", "seconds")
    print(json.dumps({key: manifest[key] for key in summary}, indent=1))
    return build_dir


def build(
    inventory_path: Path,
    pdf_dir: Path,
    parsed_dir: Path,
    out_root: Path,
    embedder: Embedder | None,
    tokenizer: Tokenizer,
    detect_lang: Callable[[str], str],
    mariadb_prefix: str | None = None,
    on_created: Callable[[Path], None] | None = None,
    activation_epoch: int = 0,
    publication_deadline: int | None = None,
    publication_lease: dict[str, Any] | None = None,
    native_input: tuple[NativeCorpus, str, dict[str, Any]] | None = None,
    originals: Originals | None = None,
) -> Path:
    """Chunk, embed and store; report the newly created generation before writing it."""
    started = time.monotonic()
    recipe = recipe_revision()
    serving = serving_revision()
    source: dict[str, Any]
    if native_input is not None:
        native, origin, leased_manifest = native_input
        if (
            not publication_lease
            or not publication_deadline
            or publication_lease.get("epoch") != activation_epoch
            or embedder is None
        ):
            raise RuntimeError("native reuse requires a leased build")
        native.authorize(origin, leased_manifest, publication_lease)
        # The old proof never enters the new build. Only the current job can
        # grant document associations and recognize supplied model labels.
        source = {"source": origin, "publication_manifest": leased_manifest}
    else:
        source = json.loads(inventory_path.read_text(encoding="utf-8"))
    if "publication_manifest" in source and not source["publication_manifest"].get(
        "model_identity_revision"
    ):
        raise RuntimeError(
            "knowledge compilation requires current model identity; refresh inventory"
        )
    knowledge_progress("chunk", "start")
    if native_input is not None:
        chunked = native_input[0].chunked
    else:
        chunked = chunk_all(
            inventory_path, pdf_dir, parsed_dir, tokenizer, detect_lang, originals
        )
    after_chunking = time.monotonic()
    knowledge_progress(
        "chunk", "done", seconds=after_chunking - started, chunks=len(chunked.chunks)
    )
    knowledge_progress("compile", "start")
    chunks = chunked.chunks
    proof: dict[str, Any] = {}
    identification: dict[str, int | float] = {}
    if "publication_manifest" in source:
        from index.publication import compile_publication
        from linker_genie.publication import PublicationClient

        authority = (
            PublicationClient(str(source["source"]))
            if publication_deadline is None
            else PublicationClient(
                str(source["source"]),
                identify_deadline=publication_deadline,
                identify_lease=publication_lease,
            )
        )
        try:
            chunks, scopes = compile_publication(
                chunks, source["publication_manifest"], authority, tokenizer
            )
            identification = dict(authority.identification)
            proof = {
                "manifest": source["publication_manifest"],
                "chunk_products": {
                    cid: scope["product_ids"] for cid, scope in scopes.items()
                },
                "chunk_scopes": scopes,
            }
        finally:
            authority.close()
    after_compilation = time.monotonic()
    knowledge_progress(
        "compile",
        "done",
        seconds=after_compilation - after_chunking,
        chunks=len(chunks),
    )
    print(
        f"{len(chunks)} chunks from {len(chunked.documents)} documents "
        f"({len(chunks) - len(chunked.chunks)} model projections)",
        flush=True,
    )
    vectors: list[bytes] | None = None
    knowledge_progress("embed", "start")
    if native_input is not None and native_input[0].projection_digest is None:
        vectors = native_input[0].reattach(chunks)
    elif embedder is not None:
        titles = {document.sha256: document.title_en for document in chunked.documents}
        out_root.mkdir(parents=True, exist_ok=True)
        cache = EmbeddingCache(out_root / "embedding-cache.sqlite")
        try:
            vectors = cache.embed(
                embedder,
                [passage(chunk, titles[chunk.doc_sha256]) for chunk in chunks],
            )
        finally:
            cache.close()
        if native_input is not None:
            native_input[0].verify_projections(chunks, vectors)
    after_embedding = time.monotonic()
    knowledge_progress("embed", "done", seconds=after_embedding - after_compilation)
    knowledge_progress("store", "start")

    version = (
        time.strftime("%Y%m%dT%H%M%SZ", time.gmtime())
        + f"-{time.time_ns() % 1_000_000_000:09d}"
    )
    build_dir = out_root / "builds" / version
    build_dir.mkdir(parents=True)
    if on_created is not None:
        on_created(build_dir)
    meta = corpus.Meta(
        version=version,
        embedding_model=model_identity(embedder) if embedder else None,
        dimensions=embedder.dimensions if embedder else None,
        parser=", ".join(sorted(chunked.parsers)),
        max_tokens=MAX_TOKENS,
        embedding=embedder.fingerprint if embedder else None,
        publication=proof,
        recipe_revision=recipe,
        serving_revision=serving,
        activation_epoch=activation_epoch,
        model_identity_revision=str(
            source.get("publication_manifest", {}).get("model_identity_revision", "")
        ),
    )
    corpus_dir = build_dir / "corpus"
    corpus.write(corpus_dir, meta, chunked.documents, chunked.products, chunks, vectors)
    index_path = build_dir / INDEX_FILE
    store.export(corpus_dir, index_path)
    if mariadb_prefix is not None:
        mariadb.export(corpus_dir, build_dir / "index-mariadb.sql", mariadb_prefix)
    if recipe_revision() != recipe:
        raise RuntimeError("knowledge preparation code changed during this build")
    finished = time.monotonic()
    knowledge_progress("store", "done", seconds=finished - after_embedding)

    coverage = chunked.coverage
    failed = [asdict(item) for item in coverage if item.status == "failed"]
    manifest = {
        "version": version,
        "source_revision": str(
            source.get("publication_manifest", {}).get("source_revision", "")
        ),
        "model_identity_revision": meta.model_identity_revision,
        "identification": identification,
        "recipe_revision": recipe,
        "serving_revision": serving,
        "activation_epoch": activation_epoch,
        "permission_coverage": {
            "proven_chunks": len(proof.get("chunk_products", {})),
            "total_chunks": len(chunks),
            "projected_chunks": len(chunks) - len(chunked.chunks),
        },
        "table_coverage": table_audit(
            chunks,
            proof.get("chunk_products", {}),
            proof.get("chunk_scopes", {}),
            {document.sha256: document.doc_type for document in chunked.documents},
            {
                p["product_id"]: p
                for p in source.get("publication_manifest", {}).get("products", [])
            },
            {
                d["blob_sha256"]: set(d["product_ids"])
                for d in source.get("publication_manifest", {}).get("documents", [])
            },
        ).coverage,
        "file": {
            "name": INDEX_FILE,
            "bytes": index_path.stat().st_size,
            "sha256": sha256_of(index_path),
        },
        "embedding_model": meta.embedding_model,
        "dimensions": meta.dimensions,
        "parser": meta.parser,
        "max_tokens": MAX_TOKENS,
        "source": source.get("source", ""),
        "documents": {
            "total": len(chunked.documents),
            "indexed": len(chunked.documents) - len(failed),
            "failed": len(failed),
        },
        "pages": {
            "total": sum(item.pages for item in coverage),
            "with_chunks": sum(item.pages_with_chunks for item in coverage),
        },
        "chunks": len(chunks),
        "seconds": {
            "parse_per_document_sum": round(chunked.parse_seconds, 1),
            "chunk": round(after_chunking - started, 1),
            "compile": round(after_compilation - after_chunking, 1),
            "embed": round(after_embedding - after_compilation, 1),
            "store": round(finished - after_embedding, 1),
        },
        "failures": failed,
    }
    (build_dir / "manifest.json").write_text(
        json.dumps(manifest, indent=1, ensure_ascii=False), encoding="utf-8"
    )
    (build_dir / "coverage.json").write_text(
        json.dumps([asdict(item) for item in coverage], indent=1, ensure_ascii=False),
        encoding="utf-8",
    )
    summary = ("version", "file", "documents", "pages", "chunks", "seconds")
    print(json.dumps({key: manifest[key] for key in summary}, indent=1))
    return build_dir


def document_embedder(model: str) -> Embedder:
    """The embedder that builds an index with `model` on this machine."""
    if model == BGE_M3:
        from index.local_model import LocalEmbedder

        return LocalEmbedder(OPEN_MODELS[BGE_M3])
    if model in OPEN_MODELS:
        return OnnxEmbedder(OPEN_MODELS[model], threads=os.cpu_count() or 1)
    found = gemini_from_env()
    if found is None:
        raise SystemExit(
            "gemini-embedding-2 needs a paid GEMINI_API_KEY "
            "(environment or ~/.config/de-linker/gemini.env)"
        )
    return found


def main(argv: Sequence[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Build the document index.")
    parser.add_argument(
        "--rest-config", type=Path, default=inventory.DEFAULT_REST_CONFIG
    )
    parser.add_argument(
        "--skip-fetch", action="store_true", help="use the inventory and PDFs on disk"
    )
    parser.add_argument("--workers", type=int, default=parse.WORKERS)
    parser.add_argument(
        "--model",
        choices=[*MODELS, "none"],
        default=DEFAULT_MODEL,
        help="none: keywords only",
    )
    parser.add_argument(
        "--mariadb",
        metavar="PREFIX",
        help="also write index-mariadb.sql for WordPress tables PREFIX",
    )
    parser.add_argument(
        "--from-corpus",
        type=Path,
        metavar="DIR",
        help="embed the chunks of an earlier build's corpus instead of chunking again",
    )
    args = parser.parse_args(argv)
    os.environ.setdefault("TOKENIZERS_PARALLELISM", "false")
    if args.from_corpus:
        if args.model == "none":
            parser.error("--from-corpus needs a model")
        embed_corpus(
            args.from_corpus,
            INDEX_DIR,
            document_embedder(args.model),
            mariadb_prefix=args.mariadb,
        )
        return 0
    if not args.skip_fetch:
        inventory.run(args.rest_config, INVENTORY_PATH, PDF_DIR)
    parse.run(INVENTORY_PATH, PDF_DIR, PARSED_DIR, args.workers)

    import py3langid

    from index.tokenizer import HFTokenizer

    embedder = None if args.model == "none" else document_embedder(args.model)

    def detect_lang(text: str) -> str:
        return str(py3langid.classify(text)[0])

    build(
        INVENTORY_PATH,
        PDF_DIR,
        PARSED_DIR,
        INDEX_DIR,
        embedder,
        HFTokenizer.from_pretrained(CHUNK_TOKENIZER),
        detect_lang,
        mariadb_prefix=args.mariadb,
    )
    return 0


if __name__ == "__main__":
    sys.exit(main())
