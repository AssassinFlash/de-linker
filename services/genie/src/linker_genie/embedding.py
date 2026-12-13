"""Embedding models of the document index.

One model encodes the chunks when the index is built and the queries when it is
searched; the index records the model's name, and `query_encoder` returns the matching
query encoder, or None when this host cannot run it. Every model embeds the same
chunks; each formats them as its model card or documentation prescribes.

- Open models (`OPEN_MODELS`) run their ONNX export through ONNX Runtime: the build
  embeds chunks on the Mac with all cores, the VPS encodes queries with one thread and
  no spinning (1 vCPU shared with the engine, no PyTorch there; owner, 2026-10-09).
- `gemini-embedding-2` uses Google's official paid Gemini API for query
  text and locally extracted passages. No raw files enter this encoder.
docs/research/2026-10-09/embedding-bakeoff.md compares the models.

Vectors travel as float32 little-endian bytes, the form sqlite-vec stores.
"""

from __future__ import annotations

import hashlib
import math
import struct
import threading
import time
from collections import OrderedDict
from collections.abc import Sequence
from concurrent.futures import ThreadPoolExecutor
from dataclasses import dataclass
from pathlib import Path
from typing import Protocol

import httpx
from google import genai
from google.genai import types

from linker_genie.open_models import (
    ARCTIC_M as ARCTIC_M,
)
from linker_genie.open_models import (
    BGE_M3 as BGE_M3,
)
from linker_genie.open_models import (
    E5_BASE as E5_BASE,
)
from linker_genie.open_models import (
    E5_SMALL as E5_SMALL,
)
from linker_genie.open_models import (
    OPEN_MODELS as OPEN_MODELS,
)
from linker_genie.open_models import (
    OpenModel as OpenModel,
)
from linker_genie.provider_budget import take
from linker_genie.site_config import at_site, environment

GEMINI = "gemini-embedding-2"


@dataclass(frozen=True)
class Passage:
    """A chunk as an embedding model sees it: its document's title and its text."""

    title: str
    text: str


class Embedder(Protocol):
    """A model that turns passages and queries into comparable vectors."""

    @property
    def model(self) -> str: ...

    @property
    def dimensions(self) -> int: ...

    @property
    def fingerprint(self) -> dict[str, str]:
        """What makes two encoders produce the same vectors; the index records it."""
        ...

    def embed_documents(self, passages: Sequence[Passage]) -> list[bytes]:
        """One vector per passage, for storing."""
        ...

    def embed_query(self, text: str) -> bytes:
        """The vector a query is searched with."""
        ...


def sha256_of(path: str | Path) -> str:
    """A file's sha256, in streaming blocks; the index build reuses it for its files."""
    digest = hashlib.sha256()
    with open(path, "rb") as handle:
        for block in iter(lambda: handle.read(1 << 20), b""):
            digest.update(block)
    return digest.hexdigest()


def pack(vector: Sequence[float]) -> bytes:
    """A vector as float32 little-endian bytes."""
    return struct.pack(f"<{len(vector)}f", *vector)


# XLM-RoBERTa position limit of e5 ("Long texts will be truncated to at most 512
# tokens", e5 model card). Chunks are cut to 512 XLM-R tokens with their header, so
# only a model prefix can push one past it; the cut then drops the last few tokens.
MAX_TOKENS = 512
# Chunks per ONNX Runtime call when the build embeds documents.
ONNX_BATCH = 16


class OnnxEmbedder:
    """An open model's ONNX export through ONNX Runtime.

    `threads=1` is the VPS query encoder: one intra-op thread, no inter-op parallelism
    and no spinning, so it never holds the single vCPU the engine also needs (owner,
    2026-10-09). The build passes all of the Mac's cores. Files come from the Hugging
    Face cache at the pinned revision (HF_HOME decides where), downloaded on first use.
    """

    def __init__(self, spec: OpenModel, threads: int = 1) -> None:
        import onnxruntime
        from huggingface_hub import hf_hub_download
        from tokenizers import Tokenizer

        self.spec = spec

        def fetch(filename: str) -> str:
            return str(hf_hub_download(spec.name, filename, revision=spec.revision))

        for filename in spec.onnx_data:
            fetch(filename)
        onnx_path = fetch(spec.onnx_file)
        tokenizer_path = fetch(spec.tokenizer_file)
        self._fingerprint = {
            "model": spec.name,
            "revision": spec.revision,
            "onnx_file": spec.onnx_file,
            "onnx_sha256": sha256_of(onnx_path),
            "tokenizer_sha256": sha256_of(tokenizer_path),
            "query_prefix": spec.query_prefix,
            "passage_prefix": spec.passage_prefix,
            "pooling": spec.pooling,
            "dimensions": str(spec.dimensions),
        }
        self._tokenizer = Tokenizer.from_file(tokenizer_path)
        self._tokenizer.enable_truncation(MAX_TOKENS)
        # Batches are padded with the model's own pad token (XLM-RoBERTa's `<pad>`).
        pad = self._tokenizer.token_to_id("<pad>")
        if pad is None:
            self._tokenizer.enable_padding()
        else:
            self._tokenizer.enable_padding(pad_id=pad, pad_token="<pad>")
        options = onnxruntime.SessionOptions()
        options.intra_op_num_threads = threads
        options.inter_op_num_threads = 1
        options.execution_mode = onnxruntime.ExecutionMode.ORT_SEQUENTIAL
        options.add_session_config_entry("session.intra_op.allow_spinning", "0")
        options.add_session_config_entry("session.inter_op.allow_spinning", "0")
        self._session = onnxruntime.InferenceSession(
            onnx_path, options, providers=["CPUExecutionProvider"]
        )
        self._inputs = {item.name for item in self._session.get_inputs()}
        self._outputs = [item.name for item in self._session.get_outputs()]

    @property
    def model(self) -> str:
        return self.spec.name

    @property
    def dimensions(self) -> int:
        return self.spec.dimensions

    @property
    def fingerprint(self) -> dict[str, str]:
        return dict(self._fingerprint)

    def _vectors(self, texts: Sequence[str]) -> list[bytes]:
        import numpy as np

        encodings = self._tokenizer.encode_batch(list(texts))
        ids = np.array([encoding.ids for encoding in encodings], dtype=np.int64)
        mask = np.array(
            [encoding.attention_mask for encoding in encodings], dtype=np.int64
        )
        feed = {"input_ids": ids, "attention_mask": mask}
        if "token_type_ids" in self._inputs:
            feed["token_type_ids"] = np.zeros_like(ids)
        result = dict(zip(self._outputs, self._session.run(None, feed), strict=True))
        if self.spec.pooling == "sentence_embedding":
            vectors = result["sentence_embedding"]
        elif self.spec.pooling == "cls":
            vectors = result[self._outputs[0]][:, 0]
        else:
            hidden = result[self._outputs[0]]
            vectors = (hidden * mask[:, :, None]).sum(axis=1) / mask.sum(axis=1)[
                :, None
            ]
        vectors = vectors / np.linalg.norm(vectors, axis=1, keepdims=True)
        return [bytes(row.astype("<f4").tobytes()) for row in vectors]

    def embed_documents(self, passages: Sequence[Passage]) -> list[bytes]:
        texts = [self.spec.passage_prefix + passage.text for passage in passages]
        # Batches of similar length waste less on padding; the order is restored after.
        order = sorted(range(len(texts)), key=lambda index: len(texts[index]))
        vectors: list[bytes] = [b""] * len(texts)
        for start in range(0, len(order), ONNX_BATCH):
            batch = order[start : start + ONNX_BATCH]
            for index, vector in zip(
                batch, self._vectors([texts[index] for index in batch]), strict=True
            ):
                vectors[index] = vector
        return vectors

    def embed_query(self, text: str) -> bytes:
        return self._vectors([self.spec.query_prefix + text])[0]


# Passages per encode call: sentence-transformers' default batch size.
LOCAL_BATCH = 32


class LocalEmbedder:
    """BGE-M3 uses sentence-transformers for both sides of the local bake-off.

    The fp32 ONNX export took 1.5 GB RSS and 254 ms p95 in the original trial.
    Its 1.1 GB int8 variant also exceeded the VPS budget. Keep PyTorch optional
    and use the build Mac's GPU (docs/research/2026-10-09/embedding-bakeoff.md).
    """

    def __init__(self, spec: OpenModel) -> None:
        from sentence_transformers import SentenceTransformer

        self.spec = spec
        self._model = SentenceTransformer(spec.name, revision=spec.revision)

    @property
    def model(self) -> str:
        return self.spec.name

    @property
    def dimensions(self) -> int:
        return self.spec.dimensions

    @property
    def fingerprint(self) -> dict[str, str]:
        return {
            "model": self.spec.name,
            "revision": self.spec.revision,
            "backend": "sentence-transformers",
            "dimensions": str(self.spec.dimensions),
        }

    def _encode(self, texts: Sequence[str]) -> list[bytes]:
        vectors = self._model.encode(
            list(texts),
            batch_size=LOCAL_BATCH,
            normalize_embeddings=True,
            convert_to_numpy=True,
        )
        return [bytes(row.astype("<f4").tobytes()) for row in vectors]

    def embed_documents(self, passages: Sequence[Passage]) -> list[bytes]:
        return self._encode(
            [self.spec.passage_prefix + passage.text for passage in passages]
        )

    def embed_query(self, text: str) -> bytes:
        return self._encode([self.spec.query_prefix + text])[0]


class EmbeddingError(RuntimeError):
    """A provider failed to return a complete, usable batch. Contains no input."""

    failure_kind = "retrieval"


# Fragments of the sentences `GeminiEmbedder._embed` raises. The raises
# below include them, and `sentence_is_encoder_failure` reads them, so a
# probe that only kept the message still names an encoder failure. The
# turn does not need this when it still has the exception.
_UNEXPECTED = "unexpected response ("
_COUNT_FOR = " embeddings for "
_HTTP_ON_ATTEMPT = "HTTP "
_ON_ATTEMPT = " on attempt "
_AFTER_ATTEMPTS = " after "
_ATTEMPTS = " attempts"


def sentence_is_encoder_failure(text: str) -> bool:
    """True when `text` is a sentence `_embed` raises.

    Used only after the exception type has been lost (#410). An
    `EmbeddingError` is retrieval with any message.
    """
    if _UNEXPECTED in text or _COUNT_FOR in text:
        return True
    if _HTTP_ON_ATTEMPT in text and _ON_ATTEMPT in text:
        return True
    return (
        _AFTER_ATTEMPTS in text
        and _ATTEMPTS in text
        and any(
            name in text for name in ("URLError", "TimeoutError", "ConnectionError")
        )
    )


GEMINI_DIMENSIONS = 3072
GEMINI_BATCH = 100
QUERY_TIMEOUT = 1.2
QUERY_CACHE_SECONDS = 120.0
QUERY_CACHE_SIZE = 128
BUILD_TIMEOUT = 300.0
GEMINI_WORKERS = 4
GEMINI_FILE = Path("~/.config/de-linker/gemini.env").expanduser()


def _normalized(values: list[float] | None) -> bytes:
    if not values or len(values) != GEMINI_DIMENSIONS:
        raise EmbeddingError("unexpected response (embedding dimensions)")
    norm = math.hypot(*values)
    if not math.isfinite(norm) or not norm:
        raise EmbeddingError("unexpected response (invalid embedding)")
    return pack([v / norm for v in values])


def _remaining(deadline: float) -> float:
    timeout = deadline - time.monotonic()
    if timeout <= 0:
        raise EmbeddingError("gemini-embedding-2: query deadline exceeded")
    return timeout


class GeminiEmbedder:
    """Same encoder and fingerprint for the Mac builder, evaluations and VPS."""

    model = GEMINI
    dimensions = GEMINI_DIMENSIONS
    fingerprint = {
        "model": GEMINI,
        "dimensions": str(GEMINI_DIMENSIONS),
        "query_format": "task: question answering | query: {text}",
        "document_format": "title: {title} | text: {text}",
    }

    def __init__(
        self,
        api_key: str,
        fallback: str = "",
        *,
        transport: httpx.BaseTransport | None = None,
    ) -> None:
        if not api_key:
            raise EmbeddingError("Missing paid Gemini API key")
        self._lock = threading.Lock()
        self._queries: OrderedDict[str, tuple[float, bytes]] = OrderedDict()
        self.tokens = 0
        self._take = at_site(take)
        self._clients = [
            genai.Client(
                vertexai=False,
                api_key=key,
                http_options=types.HttpOptions(
                    base_url="https://generativelanguage.googleapis.com",
                    api_version="v1beta",
                    client_args={"follow_redirects": False, "transport": transport},
                    retry_options=types.HttpRetryOptions(attempts=1),
                ),
            )
            for key in dict.fromkeys((api_key, fallback))
            if key
        ]

    def close(self) -> None:
        for client in self._clients:
            client.close()

    def _embed(
        self, texts: Sequence[str], *, deadline: float | None = None
    ) -> list[bytes]:
        # A list of plain strings is a *single* multimodal input for Embedding 2.
        # Content boundaries cause one ordered batchEmbedContents entry per text.
        contents = [
            types.Content(parts=[types.Part.from_text(text=text)]) for text in texts
        ]
        for attempt, client in enumerate(self._clients, start=1):
            timeout = BUILD_TIMEOUT
            if deadline is not None:
                # A slow primary can consume the whole window. Never reserve a
                # second attempt after expiry. A ledger wait also counts.
                _remaining(deadline)
                self._take("embedding")
                timeout = _remaining(deadline)
            try:
                response = client.models.embed_content(
                    model=GEMINI,
                    contents=contents,
                    config=types.EmbedContentConfig(
                        output_dimensionality=GEMINI_DIMENSIONS,
                        http_options=types.HttpOptions(
                            timeout=max(1, int(timeout * 1000))
                        ),
                    ),
                )
            except Exception as exc:
                status = getattr(exc, "code", None)
                if attempt < len(self._clients) and (
                    status is None
                    or status in (401, 403, 429)
                    or isinstance(status, int)
                    and status >= 500
                ):
                    continue
                reason = (
                    f"HTTP {status} on attempt {attempt}"
                    if isinstance(status, int)
                    else f"ConnectionError after {attempt} attempts"
                )
                raise EmbeddingError(f"{GEMINI}: {reason}") from None
            if response.embeddings is None or response.truncated:
                raise EmbeddingError(
                    "unexpected response (missing or truncated embeddings)"
                )
            if len(response.embeddings) != len(texts):
                raise EmbeddingError(
                    f"{GEMINI} returned {len(response.embeddings)} embeddings for {len(texts)} texts"
                )
            if response.usage_metadata:
                with self._lock:
                    self.tokens += response.usage_metadata.total_token_count or 0
            return [_normalized(row.values) for row in response.embeddings]
        raise EmbeddingError(f"{GEMINI}: no attempt was made")

    def _embed_all(self, texts: Sequence[str]) -> list[bytes]:
        batches = [
            texts[start : start + GEMINI_BATCH]
            for start in range(0, len(texts), GEMINI_BATCH)
        ]
        with ThreadPoolExecutor(max_workers=GEMINI_WORKERS) as pool:
            return [
                vector
                for vectors in pool.map(self._embed, batches)
                for vector in vectors
            ]

    def embed_documents(self, passages: Sequence[Passage]) -> list[bytes]:
        return self._embed_all(
            [
                f"title: {passage.title or 'none'} | text: {passage.text}"
                for passage in passages
            ]
        )

    def embed_queries(self, texts: Sequence[str]) -> list[bytes]:
        """Many queries in batched requests (the bake-off encodes its golden set)."""
        return self._embed_all(
            [f"task: question answering | query: {text}" for text in texts]
        )

    def embed_query(self, text: str, *, fresh: bool = False) -> bytes:
        """A 1.2 s shared deadline for both paid credentials."""
        with self._lock:
            cached = self._queries.get(text)
            if not fresh and cached is not None and time.monotonic() < cached[0]:
                self._queries.move_to_end(text)
                return cached[1]
        value = self._embed(
            [f"task: question answering | query: {text}"],
            deadline=time.monotonic() + QUERY_TIMEOUT,
        )[0]
        with self._lock:
            self._queries[text] = (time.monotonic() + QUERY_CACHE_SECONDS, value)
            self._queries.move_to_end(text)
            if len(self._queries) > QUERY_CACHE_SIZE:
                self._queries.popitem(last=False)
        return value


# The escalation endpoint's key file, same rule as the file above; read by
# whoever calls DeepSeek (index.eval.rerank) through `credentials` below.
DEEPSEEK_FILE = Path("~/.config/terravolt-builder/deepseek.env").expanduser()


def credentials(
    env_key: str, env_base: str, default_base: str, file: Path
) -> tuple[str, str] | None:
    """(base URL, key) from the environment, else from the owner's file; None when
    neither has a key."""
    values = dict(environment())
    if env_key not in values and file.exists():
        for line in file.read_text().splitlines():
            line = line.strip()
            if line and not line.startswith("#") and "=" in line:
                name, value = line.split("=", 1)
                name = name.strip().removeprefix("export ").strip()
                values.setdefault(name, value.strip().strip("'\""))
    key = values.get(env_key, "")
    if not key:
        return None
    return values.get(env_base, default_base).rstrip("/"), key


def gemini_from_env() -> GeminiEmbedder | None:
    """Only dedicated paid keys. Never let the SDK infer generic Google credentials."""
    keys = {"GEMINI_API_KEY", "GEMINI_API_KEY_FALLBACK"}
    env = environment()
    values = {name: env[name] for name in keys if name in env}
    if "GEMINI_API_KEY" not in values and GEMINI_FILE.is_file():
        for line in GEMINI_FILE.read_text().splitlines():
            key, _, value = line.strip().removeprefix("export ").partition("=")
            if key.strip() in keys:
                values.setdefault(key.strip(), value.strip().strip("'\""))
    primary = values.get("GEMINI_API_KEY", "").strip()
    return (
        GeminiEmbedder(primary, values.get("GEMINI_API_KEY_FALLBACK", "").strip())
        if primary
        else None
    )


MODELS = (*OPEN_MODELS, GEMINI)


def query_encoder(model: str) -> Embedder | None:
    """The query encoder for an index built with `model`, if this host can run it.

    BGE-M3's build encoder is sentence-transformers (`LocalEmbedder`,
    the bake-off's control): the same class must encode its queries, or the index's
    fingerprint check rejects the session. It needs PyTorch, so a host without the
    `index` dependency group - the VPS - has no BGE-M3 encoder and searches it by
    keywords only.
    """
    try:
        if model == BGE_M3:
            return LocalEmbedder(OPEN_MODELS[BGE_M3])
        if model in OPEN_MODELS:
            return OnnxEmbedder(OPEN_MODELS[model])
        if model == GEMINI:
            return gemini_from_env()
    except ImportError:
        return None
    return None
