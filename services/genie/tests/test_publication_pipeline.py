"""One publication revision feeds native passages and derived table evidence."""

from unittest.mock import patch

from test_chunking import Words
from test_publication import authority
from test_publication import manifest as shared_manifest
from test_publication_compiler import chunks, manifest

from index import table_compiler
from index.chunking import Chunk
from index.publication import compile_publication, scope_proofs
from linker_genie.publication import Snapshot


def test_shared_source_is_resolved_once_for_every_stage() -> None:
    original = chunks("0f0e75ad3f31")
    raw = manifest()
    client = authority(raw)
    try:
        with (
            patch.object(Snapshot, "read", wraps=Snapshot.read) as read,
            patch.object(
                client, "identify_texts", wraps=client.identify_texts
            ) as identify,
            patch.object(
                table_compiler,
                "external_axis_anchors",
                wraps=table_compiler.external_axis_anchors,
            ) as anchors,
        ):
            selected, proofs = compile_publication(original, raw, client, Words(), 120)
    finally:
        client.close()

    assert selected[: len(original)] == original
    projected = [
        c
        for c in selected
        if c.id in proofs and proofs[c.id]["basis"] == "table_projection"
    ]
    assert any("| Rated AC Power [W] | 25000 |" in c.text for c in projected)
    assert all(
        p["model_identity_revision"] == raw["model_identity_revision"]
        for p in proofs.values()
    )
    assert (read.call_count, identify.call_count, anchors.call_count) == (1, 1, 1)


def test_identical_model_labels_keep_all_product_bindings_or_none() -> None:
    raw = shared_manifest()
    raw["products"][1]["model"] = "model-1"
    doc = raw["documents"][0]
    chunk = Chunk("A", doc["blob_sha256"], 1, "", "text", "", "MODEL-1", "en", 1)
    client = authority(raw)
    try:
        proof = scope_proofs([chunk], raw, client)["A"]
        assert proof["product_ids"] == [1, 2]
        assert [item["product_id"] for item in proof["associations"]] == [1, 2]
        doc["product_ids"] = [1]
        assert not scope_proofs([chunk], raw, client)
    finally:
        client.close()
