"""Embedding models: request formats and vector packing, without network or weights."""

import json
import pathlib
import struct
import sys
import time
import types
from pathlib import Path
from typing import Any

import httpx
import pytest

from linker_genie import embedding
from linker_genie.embedding import (
    ARCTIC_M,
    BGE_M3,
    E5_SMALL,
    GEMINI_BATCH,
    OPEN_MODELS,
    QUERY_TIMEOUT,
    EmbeddingError,
    GeminiEmbedder,
    OnnxEmbedder,
    Passage,
    pack,
    query_encoder,
)


class FakeApi:
    """Observe real SDK wire requests. No provider connection is opened."""

    def __init__(self) -> None:
        self.requests: list[dict[str, Any]] = []

    def __call__(self, request: httpx.Request) -> httpx.Response:
        assert request.url.host == "generativelanguage.googleapis.com"
        assert request.url.path.endswith(
            "/models/gemini-embedding-2:batchEmbedContents"
        )
        assert "authorization" not in request.headers
        entries = json.loads(request.content)["requests"]
        self.requests.append(
            {"key": request.headers["x-goog-api-key"], "inputs": entries}
        )
        return httpx.Response(
            200, json={"embeddings": [{"values": [3, 4] + [0] * 3070} for _ in entries]}
        )


def test_pack_writes_float32_little_endian() -> None:
    assert pack([1.0, -2.5]) == struct.pack("<2f", 1.0, -2.5)


def test_local_build_and_query_share_vectors_without_the_index_package(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    """A model host needs the backend, never a second copy of the index builder."""
    from index.build import document_embedder

    requests: list[list[str]] = []

    class Vector:
        def astype(self, dtype: str) -> "Vector":
            assert dtype == "<f4"
            return self

        def tobytes(self) -> bytes:
            return pack([1.0, -2.5])

    class Backend:
        def __init__(self, name: str, *, revision: str) -> None:
            assert name == BGE_M3
            assert revision == OPEN_MODELS[BGE_M3].revision

        def encode(self, texts: list[str], **kwargs: Any) -> list[Vector]:
            assert kwargs == {
                "batch_size": 32,
                "normalize_embeddings": True,
                "convert_to_numpy": True,
            }
            requests.append(texts)
            return [Vector() for _ in texts]

    backend = types.ModuleType("sentence_transformers")
    monkeypatch.setattr(backend, "SentenceTransformer", Backend, raising=False)
    monkeypatch.setitem(sys.modules, "sentence_transformers", backend)
    builder = document_embedder(BGE_M3)
    monkeypatch.setitem(
        sys.modules, "index.local_model", types.ModuleType("index.local_model")
    )
    query = query_encoder(BGE_M3)
    assert query is not None
    assert (
        builder.fingerprint
        == query.fingerprint
        == {
            "model": BGE_M3,
            "revision": OPEN_MODELS[BGE_M3].revision,
            "backend": "sentence-transformers",
            "dimensions": "1024",
        }
    )
    assert builder.embed_documents([Passage("title", "passage")]) == [
        query.embed_query("query")
    ]
    assert requests == [["passage"], ["query"]]
    monkeypatch.setitem(
        sys.modules, "sentence_transformers", types.ModuleType("sentence_transformers")
    )
    assert query_encoder(BGE_M3) is None


def test_sdk_batches_distinct_contents_preserving_prefix_and_fingerprint() -> None:
    api = FakeApi()
    encoder = GeminiEmbedder("fixture", transport=httpx.MockTransport(api))
    passages = [Passage(title="ET", text=f"chunk {i}") for i in range(GEMINI_BATCH)] + [
        Passage(title="", text="last")
    ]
    vectors = encoder.embed_documents(passages)
    assert len(vectors) == 101
    assert vectors[0] == pack([0.6, 0.8] + [0] * 3070)
    assert sorted(len(row["inputs"]) for row in api.requests) == [1, 100]
    entries = [item for row in api.requests for item in row["inputs"]]
    assert all(
        entry["outputDimensionality"] == 3072 and "taskType" not in entry
        for entry in entries
    )
    assert {item["content"]["parts"][0]["text"] for item in entries} == {
        f"title: ET | text: chunk {i}" for i in range(100)
    } | {"title: none | text: last"}
    assert encoder.fingerprint["model"] == "gemini-embedding-2"
    assert encoder.embed_queries(["A", "B"]) == vectors[:2]
    assert [
        item["content"]["parts"][0]["text"] for item in api.requests[-1]["inputs"]
    ] == ["task: question answering | query: A", "task: question answering | query: B"]


@pytest.mark.parametrize("code", [401, 403, 429, 502, 503])
def test_only_the_other_paid_key_can_retry_in_the_same_query_budget(
    code: int, monkeypatch: pytest.MonkeyPatch
) -> None:
    api = FakeApi()
    debits: list[str] = []
    monkeypatch.setattr(embedding, "take", debits.append)

    def handle(r: httpx.Request) -> httpx.Response:
        assert r.extensions["timeout"]["read"] <= QUERY_TIMEOUT
        if r.headers["x-goog-api-key"] == "fixture":
            return httpx.Response(
                code, json={"error": {"code": code, "message": "sensitive"}}
            )
        return api(r)

    encoder = GeminiEmbedder(
        "fixture", "standby", transport=httpx.MockTransport(handle)
    )
    assert encoder.embed_query("CHS2") == pack([0.6, 0.8] + [0] * 3070)
    assert api.requests[0]["key"] == "standby"
    assert (
        api.requests[0]["inputs"][0]["content"]["parts"][0]["text"]
        == "task: question answering | query: CHS2"
    )
    assert debits == ["embedding", "embedding"]


def test_expired_query_does_not_debit_the_unused_fallback_key(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    now = [1.0]
    debits: list[str] = []
    requests: list[str] = []
    monkeypatch.setattr(time, "monotonic", lambda: now[0])
    monkeypatch.setattr(embedding, "take", debits.append)

    def timeout(request: httpx.Request) -> httpx.Response:
        requests.append(request.headers["x-goog-api-key"])
        now[0] += QUERY_TIMEOUT
        raise httpx.ReadTimeout("primary deadline reached")

    encoder = GeminiEmbedder(
        "fixture", "standby", transport=httpx.MockTransport(timeout)
    )
    try:
        with pytest.raises(EmbeddingError, match="query deadline exceeded"):
            encoder.embed_query("CHS2")
    finally:
        encoder.close()
    assert requests == ["fixture"]
    assert debits == ["embedding"]


def test_budget_wait_expiring_the_query_cannot_dispatch(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    now = [1.0]

    def take(provider: str) -> None:
        now[0] += QUERY_TIMEOUT

    monkeypatch.setattr(time, "monotonic", lambda: now[0])
    monkeypatch.setattr(embedding, "take", take)
    api = FakeApi()
    encoder = GeminiEmbedder("fixture", transport=httpx.MockTransport(api))
    try:
        with pytest.raises(EmbeddingError, match="query deadline exceeded"):
            encoder.embed_query("CHS2")
    finally:
        encoder.close()
    assert not api.requests


@pytest.mark.parametrize(
    "values", [[1.0], [0.0] * 3072, ["nan"] * 3072], ids=["wrong_dim", "zero", "nan"]
)
def test_bad_vectors_and_missing_batch_rows_do_not_enter_the_index(
    values: list[Any],
) -> None:
    transport = httpx.MockTransport(
        lambda _: httpx.Response(200, json={"embeddings": [{"values": values}]})
    )
    encoder = GeminiEmbedder("fixture", transport=transport)
    with pytest.raises(EmbeddingError):
        encoder.embed_query("q")
    with pytest.raises(EmbeddingError, match="1 embeddings for 2"):
        encoder.embed_queries(["a", "b"])


def test_provider_exception_does_not_leak_payload_or_key() -> None:
    def fail(r: httpx.Request) -> httpx.Response:
        raise httpx.ConnectError("sensitive")

    encoder = GeminiEmbedder("fixture", transport=httpx.MockTransport(fail))
    with pytest.raises(EmbeddingError) as exc:
        encoder.embed_query("sensitive")
    assert "sensitive" not in str(exc.value)
    assert "fixture" not in str(exc.value)


class FakeSession:
    """Stands in for onnxruntime.InferenceSession: hidden states from the token count."""

    outputs = ("last_hidden_state",)

    def __init__(self, path: str, options: Any, providers: list[str]) -> None:
        self.options = options

    def get_inputs(self) -> list[Any]:
        return [
            types.SimpleNamespace(name=name) for name in ("input_ids", "attention_mask")
        ]

    def get_outputs(self) -> list[Any]:
        return [types.SimpleNamespace(name=name) for name in self.outputs]

    def run(self, names: object, feed: dict[str, Any]) -> list[Any]:
        import numpy as np

        batch, length = feed["input_ids"].shape
        # Token i of every row is the vector (i + 1, 1): CLS = (1, 1); the mean depends
        # on how many tokens the mask keeps.
        hidden = np.stack([np.arange(1, length + 1), np.ones(length)], axis=1)
        return [np.repeat(hidden[None, :, :], batch, axis=0).astype("float32")]


@pytest.fixture
def onnx_model(monkeypatch: pytest.MonkeyPatch, tmp_path: Any) -> list[Any]:
    from tokenizers import Tokenizer
    from tokenizers.models import WordLevel
    from tokenizers.pre_tokenizers import Whitespace

    words = [
        "[PAD]",
        "[UNK]",
        "query",
        ":",
        "passage",
        "how",
        "heavy",
        "is",
        "it",
        "a",
        "b",
    ]
    tokenizer = Tokenizer(
        WordLevel({word: i for i, word in enumerate(words)}, unk_token="[UNK]")
    )
    tokenizer.pre_tokenizer = Whitespace()
    tokenizer.save(str(tmp_path / "tokenizer.json"))
    sessions: list[Any] = []

    class Options:
        def __init__(self) -> None:
            self.entries: dict[str, str] = {}

        def add_session_config_entry(self, key: str, value: str) -> None:
            self.entries[key] = value

    def session(path: str, options: Any, providers: list[str]) -> FakeSession:
        created = FakeSession(path, options, providers)
        sessions.append(created)
        return created

    module = types.ModuleType("onnxruntime")
    module.__dict__.update(
        SessionOptions=Options,
        ExecutionMode=types.SimpleNamespace(ORT_SEQUENTIAL="sequential"),
        InferenceSession=session,
    )
    monkeypatch.setitem(sys.modules, "onnxruntime", module)
    monkeypatch.setattr(
        "huggingface_hub.hf_hub_download",
        lambda repo, filename, revision: str(tmp_path / "tokenizer.json"),
    )
    return sessions


def test_the_vps_query_encoder_runs_one_thread_without_spinning(
    onnx_model: list[Any],
) -> None:
    OnnxEmbedder(OPEN_MODELS[E5_SMALL])

    options = onnx_model[0].options
    assert (options.intra_op_num_threads, options.inter_op_num_threads) == (1, 1)
    assert options.entries == {
        "session.intra_op.allow_spinning": "0",
        "session.inter_op.allow_spinning": "0",
    }


def test_cls_pooling_takes_the_first_token_and_normalizes(
    onnx_model: list[Any],
) -> None:
    import numpy as np

    vector = np.frombuffer(
        OnnxEmbedder(OPEN_MODELS[ARCTIC_M]).embed_query("how heavy is it"), "<f4"
    )

    assert vector == pytest.approx(np.array([1, 1]) / np.sqrt(2))


def test_mean_pooling_averages_the_tokens_the_mask_keeps(onnx_model: list[Any]) -> None:
    import numpy as np

    e5 = OnnxEmbedder(OPEN_MODELS[E5_SMALL])
    # "query : a" -> 3 tokens: mean of (1,1), (2,1), (3,1) = (2, 1); in a batch with a
    # longer passage the padding must not count.
    short, longer = e5.embed_documents([Passage("t", "a"), Passage("t", "a b a b")])

    assert np.frombuffer(short, "<f4") == pytest.approx(np.array([2, 1]) / np.sqrt(5))
    assert np.frombuffer(longer, "<f4") == pytest.approx(
        np.array([3.5, 1]) / np.sqrt(13.25)
    )


def test_only_dedicated_paid_credentials_enable_the_encoder(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    for name in ("GEMINI_API_KEY", "GEMINI_API_KEY_FALLBACK"):
        monkeypatch.delenv(name, raising=False)
    for name in (
        "GOOGLE_API_KEY",
        "GEMINI_API_KEY_FREE",
        "OPENROUTER_API_KEY",
        "AIHUBMIX_API_KEY",
    ):
        monkeypatch.setenv(name, "unrelated")
    env = tmp_path / "gemini.env"
    monkeypatch.setattr(embedding, "GEMINI_FILE", env)
    assert query_encoder("gemini-embedding-2") is None
    env.write_text("GEMINI_API_KEY=fixture\n")
    assert isinstance(query_encoder("gemini-embedding-2"), GeminiEmbedder)


def test_an_unknown_model_has_no_query_encoder() -> None:
    assert query_encoder("voyage-4") is None


def _write_env(path: pathlib.Path, *lines: str) -> pathlib.Path:
    path.write_text("\n".join(lines) + "\n")
    return path


def test_credentials_read_the_owner_file_when_the_env_has_none(
    monkeypatch: pytest.MonkeyPatch, tmp_path: pathlib.Path
) -> None:
    # index.eval.rerank reads the DeepSeek escalation key through this helper:
    # the environment first, the owner's file second (the 401 the file fixes).
    monkeypatch.delenv("DEEPSEEK_API_KEY", raising=False)

    found = embedding.credentials(
        "DEEPSEEK_API_KEY",
        "DEEPSEEK_BASE_URL",
        "https://api.deepseek.com",
        _write_env(tmp_path / "deepseek.env", "DEEPSEEK_API_KEY=file-key"),
    )

    assert found == ("https://api.deepseek.com", "file-key")


def test_repeated_queries_reuse_only_successful_vectors_until_expiry(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    now = [1.0]
    monkeypatch.setattr(time, "monotonic", lambda: now[0])
    api = FakeApi()
    encoder = GeminiEmbedder(
        "key",
        transport=httpx.MockTransport(api),
    )
    first = encoder.embed_query("same question")
    assert encoder.embed_query("same question") == first
    assert len(api.requests) == 1
    now[0] += embedding.QUERY_CACHE_SECONDS + 1
    assert encoder.embed_query("same question") == first
    assert len(api.requests) == 2
