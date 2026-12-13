"""Pinned open-weight model revisions, input prefixes and ONNX artifacts."""

from __future__ import annotations

from dataclasses import dataclass

ARCTIC_M = "Snowflake/snowflake-arctic-embed-m-v2.0"
E5_SMALL = "intfloat/multilingual-e5-small"
E5_BASE = "intfloat/multilingual-e5-base"
BGE_M3 = "BAAI/bge-m3"


@dataclass(frozen=True)
class OpenModel:
    """An open-weight model: its input format, its int8 ONNX export and pooling."""

    name: str
    revision: str
    dimensions: int
    query_prefix: str
    passage_prefix: str
    onnx_file: str
    tokenizer_file: str
    # How the ONNX graph's output becomes the sentence vector: `cls` (first token),
    # `mean` (mask-weighted mean), or `sentence_embedding` (an output already pooled).
    pooling: str
    # Files the ONNX graph loads from beside itself (external weights).
    onnx_data: tuple[str, ...] = ()


# Facts from each model card and Hugging Face file list, read 2026-10-09 (Apify):
# arctic-embed-m-v2.0: 768 dimensions, CLS pooling, "query: " on queries only, official
#   int8 ONNX `onnx/model_int8.onnx`.
# multilingual-e5-small / -base: 384 / 768 dimensions, mean pooling, every input starts
#   with "query: " or "passage: ", official `onnx/model_qint8_avx512_vnni.onnx`.
# BGE-M3: 1024 dimensions, "no longer requires adding instructions to the queries";
#   its official ONNX export is fp32 only and already pools (`sentence_embedding`).
# Revisions are the repositories' commits on that date, so a rebuild reads the same files.
OPEN_MODELS = {
    ARCTIC_M: OpenModel(
        ARCTIC_M,
        "95c2741480856aa9666782eb4afe11959938017f",
        768,
        "query: ",
        "",
        "onnx/model_int8.onnx",
        "tokenizer.json",
        "cls",
    ),
    E5_SMALL: OpenModel(
        E5_SMALL,
        "614241f622f53c4eeff9890bdc4f31cfecc418b3",
        384,
        "query: ",
        "passage: ",
        "onnx/model_qint8_avx512_vnni.onnx",
        "onnx/tokenizer.json",
        "mean",
    ),
    E5_BASE: OpenModel(
        E5_BASE,
        "d128750597153bb5987e10b1c3493a34e5a4502a",
        768,
        "query: ",
        "passage: ",
        "onnx/model_qint8_avx512_vnni.onnx",
        "onnx/tokenizer.json",
        "mean",
    ),
    BGE_M3: OpenModel(
        BGE_M3,
        "5617a9f61b028005a4858fdac845db406aefb181",
        1024,
        "",
        "",
        "onnx/model.onnx",
        "onnx/tokenizer.json",
        "sentence_embedding",
        onnx_data=("onnx/model.onnx_data", "onnx/Constant_7_attr__value"),
    ),
}
