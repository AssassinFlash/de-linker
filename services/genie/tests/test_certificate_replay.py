"""Replay modified certificates at the public authorization entry."""

from __future__ import annotations

import gzip
import json
from copy import deepcopy
from pathlib import Path
from typing import Any

import pytest
from test_certificate_batch import _authorized, _target
from test_certificate_batch import prepared as prepared
from test_chunking import Words
from test_publication import authority

from index.chunking import Chunk
from index.publication import compile_publication
from index.publication_proof import ScopeProof
from linker_genie.publication import Snapshot
from linker_genie.publication_scope import authorize_chunk

type Batch = tuple[dict[str, Any], list[Chunk], dict[str, ScopeProof]]


@pytest.mark.parametrize("malformed", ["missing", "joined", "mixed"])
def test_certificate_sources_require_an_explicit_list_of_chunk_ids(
    prepared: Batch, malformed: str
) -> None:
    source = Snapshot.read(prepared[0]["manifest"])
    chunk, scope = _target(prepared, "6820813acbec", "GW99.99K-ETR-G10")
    assert _authorized(chunk, scope, source)
    ids = scope["source_chunk_ids"]
    candidates: dict[str, Any] = {
        "missing": None,
        "joined": " ".join(ids),
        "mixed": [*ids, False],
    }
    changed = deepcopy(scope)
    changed["source_chunk_ids"] = candidates[malformed]
    assert not _authorized(chunk, changed, source)


@pytest.mark.parametrize(
    ("sha", "model", "path", "invalid"),
    [
        (
            "f43c5fe00fda",
            "GW7K-HCA-20",
            ("statement_table", "source_rows"),
            [False, True],
        ),
        (
            "8158c2cc2ff1",
            "GW7K-HCA-20",
            ("red_anchors", "table", "source_rows"),
            [0, 1.0],
        ),
        (
            "8158c2cc2ff1",
            "GW7K-HCA-20",
            ("red_anchors", "page_marker", "page_count"),
            2.0,
        ),
        (
            "d80f9722131d",
            "GW125/261-ESA-LCN-G10",
            ("unit_table", "model_wrap", "source_page"),
            True,
        ),
        (
            "d80f9722131d",
            "GW125/261-ESA-LCN-G10",
            ("unit_table", "fragments", 2, "source_rows"),
            [12.0],
        ),
        (
            "000592098663",
            "GW112.6-BAT-AC-G10",
            ("report_table", "fragments", 2, "source_rows"),
            [0, 13.0],
        ),
    ],
)
def test_only_integer_coordinates_can_witness_a_certificate(
    prepared: Batch,
    sha: str,
    model: str,
    path: tuple[str | int, ...],
    invalid: Any,
) -> None:
    source = Snapshot.read(prepared[0]["manifest"])
    chunk, scope = _target(prepared, sha, model)
    assert _authorized(chunk, scope, source)
    changed = deepcopy(scope)
    anchor: Any = changed["certificate_scope"]
    for key in path[:-1]:
        anchor = anchor[key]
    anchor[path[-1]] = invalid
    assert not _authorized(chunk, changed, source)


@pytest.mark.parametrize(
    ("sha", "model", "extra"),
    [
        ("000592098663", "GW112.6-BAT-AC-G10", {"unit_table": {}}),
        ("000592098663", "GW112.6-BAT-AC-G10", {"statement_anchor": {}}),
        ("6820813acbec", "GW99.99K-ETR-G10", {"source_kind": "table"}),
        ("6820813acbec", "GW99.99K-ETR-G10", {"statement_table": {}}),
    ],
)
def test_only_one_kind_of_subject_evidence_can_support_a_passage(
    prepared: Batch, sha: str, model: str, extra: dict[str, Any]
) -> None:
    source = Snapshot.read(prepared[0]["manifest"])
    chunk, scope = _target(prepared, sha, model)
    assert _authorized(chunk, scope, source)
    changed = deepcopy(scope)
    changed["certificate_scope"].update(extra)
    assert not _authorized(chunk, changed, source)


@pytest.mark.parametrize("malformed", ["product", "mixed", "missing_model"])
def test_a_certificate_requires_one_unambiguous_product_and_proof(
    prepared: Batch,
    malformed: str,
) -> None:
    source = Snapshot.read(deepcopy(prepared[0]["manifest"]))
    chunk, scope = _target(prepared, "6820813acbec", "GW99.99K-ETR-G10")
    assert _authorized(chunk, scope, source)
    changed = deepcopy(scope)
    pid = changed["product_ids"][0]
    if malformed == "product":
        invalid: Any = [float(pid)]
        changed["product_ids"] = invalid
    elif malformed == "mixed":
        changed["certificate_fragment"] = {}
    else:
        del source.products[pid]["model"]
        del changed["certificate_scope"]["model"]
    assert not _authorized(chunk, changed, source)


def test_fragment_rejects_unexpected_limitation_evidence() -> None:
    path = (
        Path(__file__).parent
        / "fixtures/publication-compiler/legacy-certificates.json.gz"
    )
    fixture = json.loads(gzip.decompress(path.read_bytes()))
    raw = fixture["manifest"]
    raw["model_identity_revision"] = "fixture-identity-1"
    selected, scopes = compile_publication(
        [Chunk(**row) for row in fixture["chunks"]], raw, authority(raw), Words()
    )
    snapshot = Snapshot.read(raw)

    def allowed(chunk: Chunk, proof: ScopeProof) -> bool:
        return bool(
            authorize_chunk(
                chunk.doc_sha256,
                proof["product_ids"],
                proof["certificate_fragment"]["origin_scope"]["associations"],
                proof,
                products=snapshot.products,
                documents=snapshot.documents,
                chunk_id=chunk.id,
                text=chunk.text,
            )
        )

    checked = 0
    for chunk in selected:
        scope = scopes.get(chunk.id)
        if not scope or scope["basis"] != "certificate_fragment":
            continue
        witness = scope["certificate_fragment"]

        assert allowed(chunk, scope)
        if witness["limitation_anchor"] is not None:
            continue
        checked += 1
        variants: tuple[object, ...] = ({}, 1, witness["subject_anchor"])
        for invalid in variants:
            changed = deepcopy(scope)
            changed["certificate_fragment"]["limitation_anchor"] = invalid
            assert not allowed(chunk, changed)
    assert checked > 0
