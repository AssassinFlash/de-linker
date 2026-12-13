"""No stock, availability or causal conclusions from a compatibility listing."""

from copy import deepcopy
from typing import Any, cast

import pytest

from linker_genie import chat_conditions
from linker_genie.publication import Snapshot

type Json = dict[str, Any]


@pytest.fixture
def granted() -> tuple[Snapshot, Json]:
    docs = {
        key: {
            "type": role,
            "document_revision": "edition",
            "blob_sha256": letter * 64,
            "url": f"https://de-linker.com/{key}.pdf",
            "product_ids": [3],
            "lang": "en",
        }
        for key, role, letter in [
            ("guide", "manual", "a"),
            ("matrix", "compatibility", "b"),
        ]
    }
    products = {
        3: {"brand": "GoodWe", "model": "LX C101-10", "documents": ["guide", "matrix"]}
    }
    from types import SimpleNamespace

    auth = cast(Snapshot, SimpleNamespace(documents=docs, products=products))
    first = {
        "chunk_id": "aaaaaaaaaaaa-p3-reference",
        "page": 3,
        "quote": "*1: Use the specified BMS version.",
        "lang": "en",
    }
    second = {
        "chunk_id": "bbbbbbbbbbbb-p6-reference",
        "page": 6,
        "quote": "*2: Output is limited.",
        "lang": "en",
    }
    guide = {
        "doc_url": docs["guide"]["url"],
        "document_id": "guide",
        "document_revision": "edition",
        "title": "Manual",
        "page": 3,
        "evidence_product_id": 3,
        "chunk_id": first["chunk_id"],
    }
    matrix = {
        "doc_type": "compatibility",
        "doc_url": docs["matrix"]["url"],
        "document_id": "matrix",
        "document_revision": "edition",
        "title": "Compatibility overview",
        "page": 6,
        "chunk_id": "bbbbbbbbbbbb-p6-matrix-ref-row",
        "product_ids": [3],
        "evidence_product_id": 3,
        "qualification_required": True,
        "qualifications": [first, second],
        "supporting_documents": [guide],
        "text": "Lynx C · LX C101-10 · ET (40-50kW)\n*1: Use the specified BMS version. (p. 3)\n*2: Output is limited. (p. 6)",
    }
    return auth, matrix


@pytest.mark.parametrize(
    "q",
    [
        "What conditions does GoodWe give for pairing the Lynx C LX C101-10 with an ET 50 kW inverter? Please include the source.",
        "Welche Bedingungen gelten laut GoodWe für die Kombination aus Lynx C LX C101-10 und ET 50 kW? Bitte mit Quelle.",
    ],
)
def test_specific_conditions(granted: tuple[Snapshot, Json], q: str) -> None:
    auth, hit = granted
    req = chat_conditions.request(q, auth)
    assert req and req.pid == 3
    value = req.answer([hit], auth, "en")
    assert value
    summary, main, extra = value
    assert main is hit and extra["page"] == 3 and extra["doc_url"].endswith("guide.pdf")
    assert "specified BMS" in summary and "Output is limited" in summary
    assert "stock" not in summary
    assert req.answer([hit], auth, "de") is None
    assert not chat_conditions.request(q + " Is this in stock?", auth)
    assert not chat_conditions.request(q.replace("50 kW", "60 kW"), auth)


def test_condition_changes_fail_closed(granted: tuple[Snapshot, Json]) -> None:
    auth, hit = granted
    req = chat_conditions.request("Conditions for LX C101-10 and ET 50 kW?", auth)
    assert req
    for key, val in [
        ("document_revision", "changed"),
        ("page", 4),
        ("evidence_product_id", 9),
        ("chunk_id", "a-false-chunk"),
        ("doc_url", "https://other.invalid/a.pdf"),
    ]:
        bad = deepcopy(hit)
        bad["supporting_documents"][0][key] = val
        assert req.answer([bad], auth, "en") is None
    auth.products[3]["documents"].remove("guide")
    assert req.answer([hit], auth, "en") is None
