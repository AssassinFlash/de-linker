"""Checked reuse of the native Docling inputs of an active paired release.

The December corpus predates parser-specific dependency fingerprints. Its
independently reviewed intermediate bytes include physical anchors that are
not all in SQLite. Pin those bytes, not the deployed path or activation epoch.
Only the native prefix goes to the compiler. No old permission is copied.
"""

from __future__ import annotations

import hashlib
import json
import tomllib
from collections import Counter
from collections.abc import Sequence
from contextlib import closing
from dataclasses import dataclass
from pathlib import Path
from typing import Any

from index import build, corpus, inventory, parse
from index.chunking import MAX_TOKENS, Chunk
from linker_genie.embedding import GeminiEmbedder, sha256_of
from linker_genie.publication import Snapshot
from linker_genie.retrieval import DocumentIndex

# Measured on the reviewed 20261208T050500Z-626595000 inputs. The expanded
# parser dependency graph is unchanged by the chat and embedding SDK upgrades.
PARSER_REVISION = "99b81739eed21fa97f07db3a760f05ae07ef9db06ec4795dafddfc68a085b476"
PARSER_PROFILE = "1cfef5f8b6a6793d432418ed86154a555168ac58c407b404dc693e1c4f9cc7b0"
# A future reviewed parser split can publish a new profile while retaining the
# old reviewed corpus through an explicit, exact compatibility alias. Keep this
# empty until that migration is reviewed with corpus evidence.
PARSER_PROFILE_ALIASES: tuple[str, ...] = (
    "567ae91b9694c1babf72612fee9b897eff13e8d11553aaed2154b88474f63d87",
    "608b245488f6a4a98ffede0c0f4a088a1a020710e78322e0b088ba8306b37897",
    # Reviewed compatibility-preserving extraction seam: the cached Docling
    # block reader moved to index.document_blocks with extract re-exports.
    "4fd0b7e4ab19d3baa40530c6ab99a9167a45dffbf47b277a2ab15c7c42c9a574",
)
# Activation 149 removed one product association. Only its 32-page report
# was re-parsed. Pin that PDF to the actual new revision and the other 178
# to the earlier one, even when a different converter is installed locally.
REPARSED_BY_SHA = {
    "000592098663cf71f5ea583073e3b41696bb0b19670336d9cd208d5a52d0740c": "8efc88e5a51a98cfeccd93e0295eec08b2e4733d8a07c456594bb7c3fac93dda",
}
# Reviewed all 18,501 originals (including physical anchors) and 4,871 projections.
CORPUS_SEAL = "cfda4d0b3dfd1657cb372fb37ce5a0d2fc0071a2e601b2172680b71d5274642f"
# The same 18,501 physical inputs with 4,839 scoped projections. Both
# generations remain verifiable while an operator can roll back the pair.
REPROJECTED_CORPUS_SEAL = (
    "64c4fd966072249f1b2a24f8ae19b83ed9e1a8ba91ff8abd8b03d6c4399701ca"
)
# Full-width manual cells re-reviewed against the printed battery and ESA grids.
REVIEWED_MANUAL_SEAL = (
    "23ded690db23ec8c5c23efe21bb40befe89bd71e6733964811648b4585103bab"
)
PARSER_FILES = (
    "index/parse.py",
    "index/extract.py",
    "index/extract_types.py",
    "index/pdf_anchors.py",
    "index/chunking.py",
    "index/physical_evidence.py",
    "index/compatibility_physical.py",
    "index/tokenizer.py",
)
CORPUS_FILES = (
    "corpus/chunks.jsonl",
    "corpus/documents.jsonl",
    "corpus/products.jsonl",
    "coverage.json",
)


def digest(items: dict[str, Any]) -> str:
    return hashlib.sha256(json.dumps(items, sort_keys=True).encode()).hexdigest()


def parser_profile(root: Path) -> str:
    inputs: dict[str, Any] = {name: sha256_of(root / name) for name in PARSER_FILES}
    locked = tomllib.loads((root / "uv.lock").read_text())["package"]
    packages = {p["name"]: p for p in locked}
    pending = [
        "docling",
        "docling-core",
        "py3langid",
        "ocrmac",
        "pypdfium2",
        "tokenizers",
        "pillow",
        "sqlite-vec",
        "onnxruntime",
    ]
    while pending:
        key = pending.pop()
        if key not in inputs:
            package = packages[key]
            if sum(p["name"] == key for p in locked) != 1:
                raise RuntimeError("ambiguous locked parser dependency")
            inputs[key] = package
            pending.extend(d["name"] for d in package.get("dependencies", []))
    return digest(inputs)


def parser_profile_allowed(profile: str) -> bool:
    """Accept only the current profile or an explicitly reviewed alias."""
    return profile == PARSER_PROFILE or profile in PARSER_PROFILE_ALIASES


# Only the reviewed native prefix. No vectors, projected rows or old permissions.
ORIGINAL_FILES = ("documents.jsonl", "products.jsonl", "coverage.json", "chunks.jsonl")
ORIGINAL_SEAL = "29c485082ba702536c82efcdd3cf1d74252b9996284fb4f6e352289b6e2cd4b7"


def reviewed_originals(
    root: Path, pdfs: Path, documents: Sequence[inventory.Document]
) -> build.Originals:
    """An ordinary Woo refresh may replace part or all of the PDF inventory."""
    if (
        not root.is_dir()
        or root.is_symlink()
        or not parser_profile_allowed(
            parser_profile(Path(__file__).resolve().parents[1])
        )
    ):
        return {}
    if any(not (root / k).is_file() or (root / k).is_symlink() for k in ORIGINAL_FILES):
        return {}
    if digest({k: sha256_of(root / k) for k in ORIGINAL_FILES}) != ORIGINAL_SEAL:
        return {}
    stored = {d.sha256: d for d in corpus.read_documents(root)}
    rows = {
        c.sha256: c
        for c in (
            build.Coverage(**item)
            for item in json.loads((root / "coverage.json").read_text())
        )
    }
    accepted: build.Originals = {}
    for doc in documents:
        sha = doc.sha256
        prior = stored.get(sha)
        if (
            prior
            and prior.status == "indexed"
            and prior == build._row(doc, prior.pages, "indexed")
            and sha256_of(pdfs / (sha + ".pdf")) == sha
        ):
            accepted[sha] = (prior, rows[sha], [])
    if accepted:
        for chunk, vec in corpus.read_chunks(root):
            if vec is not None:
                raise RuntimeError("native source cache may not contain vectors")
            if chunk.doc_sha256 in accepted:
                accepted[chunk.doc_sha256][2].append(chunk)
        if any(
            len(chunks) != coverage.chunks for _, coverage, chunks in accepted.values()
        ):
            raise RuntimeError("incomplete native source cache")
    return accepted


def _text_hash(chunk: Chunk) -> bytes:
    return hashlib.sha256((chunk.header + "\n" + chunk.text).encode()).digest()


@dataclass
class NativeCorpus:
    origin: str
    source_revision: str
    model_identity_revision: str
    epoch: int
    chunked: build.Chunked
    vectors: dict[str, tuple[bytes, bytes]]

    # The paired operator still requires its independently computed digest
    # of the complete uploaded candidate before activation in this mode.
    projection_digest: str | None = None

    def verify_projections(
        self, chunks: Sequence[Chunk], vectors: Sequence[bytes]
    ) -> None:
        """Preserve native passages and every byte of unchanged embedding inputs."""
        originals = self.chunked.chunks
        if list(chunks[: len(originals)]) != list(originals):
            raise RuntimeError("recompiled native prefix changed")
        if len({c.id for c in chunks}) != len(chunks) or len(chunks) != len(vectors):
            raise RuntimeError("invalid recompiled projection inventory")
        for chunk, vector in zip(chunks, vectors, strict=True):
            if len(vector) != 4 * GeminiEmbedder.dimensions:
                raise RuntimeError("invalid projection vector")
            prior = self.vectors.get(chunk.id)
            if prior and _text_hash(chunk) == prior[0] and vector != prior[1]:
                raise RuntimeError("retained input has changed vector bytes")

    def authorize(
        self, origin: str, manifest: dict[str, Any], lease: dict[str, Any]
    ) -> None:
        for data in (manifest, lease):
            if (
                data.get("source_revision") != self.source_revision
                or data.get("model_identity_revision") != self.model_identity_revision
            ):
                raise RuntimeError("Woo content changed since the active corpus")
        if (
            origin.rstrip("/") != self.origin.rstrip("/")
            or type(lease.get("epoch")) is not int
            or lease["epoch"] <= self.epoch
        ):
            raise RuntimeError("native reuse requires the same site and a newer lease")

    def reattach(self, chunks: Sequence[Chunk]) -> list[bytes]:
        if len({c.id for c in chunks}) != len(chunks) or len(chunks) != len(
            self.vectors
        ):
            raise RuntimeError("recompiled corpus membership changed")
        result = []
        for chunk in chunks:
            pair = self.vectors.get(chunk.id)
            if pair is None or pair[0] != _text_hash(chunk):
                raise RuntimeError("recompiled embedding input changed")
            result.append(pair[1])
        return result


def verify_active(
    path: Path, loaded: dict[str, Any], remote: dict[str, Any]
) -> dict[str, Any]:
    """Require current selected bytes and their durable native activation."""
    root = path.parent
    manifest = json.loads((root / "manifest.json").read_text())
    checksum = sha256_of(path)
    name = loaded["index_version"]
    epoch = loaded["activation_epoch"]
    if (
        path.name != "index.sqlite"
        or root.name != name
        or manifest["file"]
        != {"name": path.name, "bytes": path.stat().st_size, "sha256": checksum}
        or type(epoch) is not int
        or epoch <= 0
        or remote.get("current") != name
        or remote.get("index_version") != name
        or remote.get("sha256") != checksum
        or remote.get("sha256_ok") is not True
    ):
        raise RuntimeError("selected and local index bytes differ")
    fence = remote.get("activation") or {}
    if (
        fence.get("index_version") != name
        or fence.get("sha256") != checksum
        or fence.get("epoch") != epoch
        or manifest["version"] != name
        or manifest["activation_epoch"] != epoch
        or fence.get("consumer") != "knowledge"
        or loaded["expected_serving_revision"] != loaded["serving_revision"]
        or any(
            not loaded.get(key)
            or loaded[key] != manifest[key]
            or loaded[key] != fence.get(key)
            for key in (
                "source_revision",
                "model_identity_revision",
                "recipe_revision",
                "serving_revision",
            )
        )
    ):
        raise RuntimeError("active release identity differs from its receipt")
    with closing(DocumentIndex(path, encoder=None)) as index:
        actual = index.loaded()
        # The candidate's imported runtime is expected to differ. The old
        # process must independently match the SQLite expectation above.
        if (
            any(actual[k] != loaded.get(k) for k in actual if k != "serving_revision")
            or not actual["materialization_complete"]
        ):
            raise RuntimeError("old index and active loaded receipt differ")
    return dict(manifest)


def read_native(
    path: Path,
    loaded: dict[str, Any],
    remote: dict[str, Any],
    pdf_dir: Path,
    parsed_dir: Path,
) -> NativeCorpus:
    manifest = verify_active(path, loaded, remote)
    root = path.parent
    directory = root / "corpus"
    if not parser_profile_allowed(parser_profile(Path(__file__).resolve().parents[1])):
        raise RuntimeError("parser implementation or dependencies changed")
    seal = digest({name: sha256_of(root / name) for name in CORPUS_FILES})
    if seal not in (CORPUS_SEAL, REPROJECTED_CORPUS_SEAL, REVIEWED_MANUAL_SEAL):
        raise RuntimeError("native corpus differs from the reviewed bytes")
    meta = corpus.read_meta(directory)
    old = Snapshot.read(meta.publication["manifest"])
    if (
        meta.version != manifest["version"]
        or meta.activation_epoch != loaded["activation_epoch"]
        or meta.serving_revision != loaded["serving_revision"]
        or meta.recipe_revision != loaded["recipe_revision"]
        or old.source_revision != loaded["source_revision"]
        or old.model_identity_revision != loaded["model_identity_revision"]
        or meta.model_identity_revision != old.model_identity_revision
        or meta.embedding != GeminiEmbedder.fingerprint
        or meta.dimensions != GeminiEmbedder.dimensions
        or meta.embedding_model != GeminiEmbedder.model
        or meta.max_tokens != MAX_TOKENS
        or meta.parser != manifest["parser"]
        or meta.parser != "docling 2.136.0"
    ):
        raise RuntimeError("native corpus metadata mismatch")
    docs = corpus.read_documents(directory)
    products = corpus.read_products(directory)
    if {d.sha256 for d in docs} != {
        d["blob_sha256"] for d in old.documents.values()
    } or dict(products) != {
        pid: p["model"] for pid, p in old.products.items() if p.get("model")
    }:
        raise RuntimeError("original inventory changed")
    for doc in docs:
        stamp = parse.read_status(parsed_dir / doc.sha256)
        if (
            doc.status != "indexed"
            or stamp is None
            or stamp.status != "success"
            or stamp.errors != []
            or stamp.sha256 != doc.sha256
            or type(stamp.pages) is not int
            or stamp.pages != doc.pages
            or stamp.docling != meta.parser
            or stamp.parser_revision != REPARSED_BY_SHA.get(doc.sha256, PARSER_REVISION)
            or sha256_of(pdf_dir / f"{doc.sha256}.pdf") != doc.sha256
        ):
            raise RuntimeError("original PDF or parser identity mismatch")
    coverage = [
        build.Coverage(**row)
        for row in json.loads((root / "coverage.json").read_text())
    ]
    count = sum(row.chunks for row in coverage)
    totals = manifest["permission_coverage"]
    if (
        not count
        or count != totals["total_chunks"] - totals["projected_chunks"]
        or totals["total_chunks"] != manifest["chunks"]
    ):
        raise RuntimeError("invalid native and projected chunk split")
    source = []
    vectors = {}
    for position, (chunk, vec) in enumerate(corpus.read_chunks(directory)):
        if (
            vec is None
            or len(vec) != 4 * GeminiEmbedder.dimensions
            or chunk.id in vectors
        ):
            raise RuntimeError("incomplete original vector set")
        if position < count:
            source.append(chunk)
        vectors[chunk.id] = (_text_hash(chunk), vec)
    if len(vectors) != manifest["chunks"]:
        raise RuntimeError("original corpus size mismatch")
    per_document = Counter(chunk.doc_sha256 for chunk in source)
    if len(coverage) != len(docs) or any(
        row.sha256 != doc.sha256
        or row.pages != doc.pages
        or row.status != doc.status
        or row.chunks != per_document[doc.sha256]
        for doc, row in zip(docs, coverage, strict=True)
    ):
        raise RuntimeError("native source coverage mismatch")
    return NativeCorpus(
        manifest["source"],
        old.source_revision,
        old.model_identity_revision,
        meta.activation_epoch,
        build.Chunked(docs, products, source, coverage, {meta.parser}, 0.0),
        vectors,
    )
