"""Inventory: hosted PDFs deduplicated by sha256, described by the products' documents field."""

import hashlib
import io
import json
from pathlib import Path
from types import SimpleNamespace
from typing import Any
from unittest.mock import patch

import pytest

from index.inventory import (
    doc_type_of,
    document_kind_of,
    lang_of,
    load,
    product_links,
    product_of,
)
from index.publication import inventory as publication_inventory


def test_publication_verifies_shared_bytes_once_but_keeps_independent_permissions(
    tmp_path: Path,
) -> None:
    pdf = b"%PDF-1.7 shared inventory fixture"
    sha = hashlib.sha256(pdf).hexdigest()
    cached = tmp_path / f"{sha}.pdf"
    cached.write_bytes(pdf)
    products = [
        {"product_id": pid, "product_revision": f"p{pid}", "model": f"MODEL-{pid}"}
        for pid in [2, 1]
    ]
    links = [
        {
            "document_id": f"doc-{pid}",
            "document_revision": f"rev-{pid}",
            "product_ids": [pid],
            "url": f"https://site.test/{pid}.pdf",
            "aliases": ["https://site.test/alias.pdf"],
            "blob_sha256": sha,
            "type": "Datenblatt",
            "title": "Shared sheet",
            "lang": "DE",
        }
        for pid in [2, 1, 3]
    ]
    raw = {
        "schema_version": 1,
        "source_revision": "revision",
        "products": products,
        "documents": links,
    }
    out = tmp_path / "inventory.json"
    with patch("builtins.open", wraps=open) as opened:
        documents = publication_inventory(
            SimpleNamespace(base="https://site.test"), out, tmp_path, raw
        )
    assert documents == load(out)
    (document,) = documents
    assert document.sha256 == sha and document.bytes == len(pdf)
    assert document.product_ids == [1, 2]
    assert document.models == ["MODEL-1", "MODEL-2"]
    assert document.doc_type == "datasheet" and document.lang == "de"
    assert document.urls == [
        "https://site.test/1.pdf",
        "https://site.test/2.pdf",
        "https://site.test/alias.pdf",
    ]
    assert json.loads(out.read_text())["publication_manifest"] == raw
    assert [c.args for c in opened.call_args_list if c.args[0] == cached] == [
        (cached, "rb")
    ]


def test_wrong_cached_bytes_and_stale_download_cannot_replace_inventory(
    tmp_path: Path,
) -> None:
    sha = hashlib.sha256(b"valid").hexdigest()
    cached = tmp_path / f"{sha}.pdf"
    cached.write_bytes(b"wrong")
    raw = {
        "schema_version": 1,
        "source_revision": "new",
        "products": [{"product_id": 1, "product_revision": "p1"}],
        "documents": [
            {
                "document_id": "current",
                "document_revision": "new",
                "product_ids": [1],
                "blob_sha256": sha,
                "url": "https://site.test/document.pdf",
                "type": "manual",
                "title": "Manual",
                "lang": "EN",
            }
        ],
    }
    out = tmp_path / "inventory.json"
    out.write_text("previous")
    with (
        patch("urllib.request.urlopen", return_value=io.BytesIO(b"stale")),
        pytest.raises(ValueError, match="content revision"),
    ):
        publication_inventory(
            SimpleNamespace(base="https://site.test"), out, tmp_path, raw
        )
    assert out.read_text() == "previous"
    assert cached.read_bytes() == b"wrong"
    assert not list(tmp_path.glob("*.part"))


def product(
    product_id: int,
    model: str,
    downloads: list[dict[str, Any]],
    de_titles: dict[int, str],
) -> dict[str, Any]:
    acf = {"downloads": downloads}
    acf_de = {
        "downloads": [
            {"download_file": file, "download_title": title}
            for file, title in de_titles.items()
        ]
    }
    return {
        "id": product_id,
        "status": "publish",
        "brands": [],
        "attributes": [
            {"name": "Brand", "options": ["GoodWe"]},
            {"name": "Model", "options": [model]},
        ],
        "meta_data": [
            {"key": "_tv_legacy_acf_json", "value": json.dumps(acf)},
            {"key": "_linker_de_acf_json", "value": json.dumps(acf_de)},
        ],
    }


def download(
    file: int, title: str, kind: str, role: str | None, lang: str
) -> dict[str, Any]:
    return {
        "download_file": file,
        "download_title": title,
        "download_type": kind,
        "download_role": role,
        "download_language": lang,
    }


def test_types_follow_the_documents_field_vocabulary() -> None:
    assert doc_type_of("Datasheet", "") == "datasheet"
    assert doc_type_of("Installation Manual", "") == "manual"
    assert doc_type_of("document", "compatibility_list") == "compatibility"
    assert doc_type_of("certificate", "certificate") == "certificate"
    assert doc_type_of("brochure", "brochure") == "other"
    assert doc_type_of("warranty", "") == "other"
    assert doc_type_of("Handbuch", "") == "manual"
    assert doc_type_of("Datenblatt", "") == "datasheet"
    assert doc_type_of("Kompatibilität", "") == "compatibility"
    assert doc_type_of("Dokument", "quick_guide") == "other"
    assert doc_type_of("Datenblatt", "user_manual") == "manual"
    assert document_kind_of("Garantie", "") == "warranty"
    assert document_kind_of("Zertifikat", "") == "certificate"


def test_languages_follow_the_documents_field_vocabulary() -> None:
    assert [
        lang_of(label)
        for label in ("EN", "DE", "ES", "MUL", "MULTI", "EN/DE", "DE/EN", "")
    ] == [
        "en",
        "de",
        "es",
        "mul",
        "mul",
        "mul",
        "mul",
        "und",
    ]


def test_unknown_woo_metadata_is_explicit_instead_of_inferred() -> None:
    with pytest.raises(ValueError, match="unknown Woo document language"):
        lang_of("not-a-language")
    with pytest.raises(ValueError, match="unknown Woo document purpose"):
        doc_type_of("not-a-document-purpose", "unknown-role")


def test_a_draft_without_attributes_takes_brand_and_model_from_its_meta() -> None:
    draft = {
        "id": 7,
        "status": "draft",
        "brands": [{"name": "Pylontech"}],
        "attributes": [],
        "meta_data": [{"key": "_delinker_model", "value": "Powercube-H1"}],
    }

    assert product_of(draft).brand == "Pylontech"
    assert product_of(draft).model == "Powercube-H1"


def test_access_probe_keeps_localized_product_attachment_metadata() -> None:
    products = [
        product(
            1,
            "GW10K-ET",
            [download(10, "GoodWe ET datasheet", "Datasheet", None, "EN")],
            {10: "GoodWe ET Datenblatt"},
        ),
        product(
            2,
            "GW8K-ET",
            [download(11, "GoodWe ET datasheet", "datasheet", "datasheet", "EN")],
            {},
        ),
    ]

    links = product_links(products)
    assert set(links) == {10, 11}
    (en_de,) = links[10]
    assert (en_de.product_id, en_de.model, en_de.brand) == (1, "GW10K-ET", "GoodWe")
    assert (en_de.title_en, en_de.title_de) == (
        "GoodWe ET datasheet",
        "GoodWe ET Datenblatt",
    )
    assert (en_de.doc_type, en_de.lang) == ("datasheet", "en")
    (english,) = links[11]
    assert (english.product_id, english.model, english.title_de) == (2, "GW8K-ET", "")
