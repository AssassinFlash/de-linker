"""Inventory from Woo's publication manifest; no media enumeration or draft reads.

SHA caches are processing caches only. `index.publication` keeps the document and
product permissions separate while reusing the content-addressed bytes and parses.
Credentials: --rest-config points at the existing local WP Application Password JSON.
"""

from __future__ import annotations

import argparse
import base64
import json
import re
import sys
import tempfile
import urllib.parse
import urllib.request
from collections.abc import Mapping, Sequence
from dataclasses import asdict, dataclass, field
from pathlib import Path
from typing import Any

from index.document_metadata import doc_type_of as doc_type_of
from index.document_metadata import document_kind_of as document_kind_of
from index.document_metadata import lang_of as lang_of
from index.paths import INVENTORY_PATH, PDF_DIR
from index.rest_transport import SameOriginRedirect
from linker_genie.embedding import sha256_of
from linker_genie.publication import Snapshot

DEFAULT_REST_CONFIG = Path("~/.config/terravolt-builder/rest-de.json").expanduser()
# WordPress caps per_page at 100 (WP_REST_Controller::get_collection_params).
PER_PAGE = 100


@dataclass(frozen=True)
class Product:
    """A product and the model it sells; a search narrows by product through it."""

    id: int
    status: str
    brand: str
    model: str


@dataclass(frozen=True)
class ProductLink:
    """One row of a product's documents field."""

    product_id: int
    status: str
    brand: str
    model: str
    title_en: str
    title_de: str
    doc_type: str
    lang: str


@dataclass
class Document:
    """One unique PDF (by sha256) and everything the inventory knows about it."""

    sha256: str
    bytes: int
    urls: list[str]
    media_ids: list[int]
    title_en: str
    title_de: str
    brands: list[str]
    models: list[str]
    product_ids: list[int]
    doc_type: str
    lang: str
    linked: bool = field(default=False)


class RestClient:
    """GET-only client of the WordPress REST API."""

    def __init__(self, config_path: Path) -> None:
        config = json.loads(config_path.read_text(encoding="utf-8"))
        self.base = str(config["site_url"]).rstrip("/")
        token = f"{config['username']}:{config['application_password']}".encode()
        self._auth = "Basic " + base64.b64encode(token).decode()
        self._opener = urllib.request.build_opener(SameOriginRedirect(self.base))

    def get(self, path: str, params: Mapping[str, str | int]) -> tuple[Any, int, int]:
        """One page: the decoded body, X-WP-Total and X-WP-TotalPages."""
        url = f"{self.base}/wp-json{path}?{urllib.parse.urlencode(params)}"
        headers = {"User-Agent": "linker-genie-index"}
        # Woo's publication manifest is public permission data. The existing
        # inventory credential is scoped to the two native collections and must
        # not turn this public read into a forbidden privileged request.
        if path != "/linker/v1/publication/manifest":
            headers["Authorization"] = self._auth
        request = urllib.request.Request(
            url,
            headers=headers,
        )
        with self._opener.open(request, timeout=120) as response:
            body = json.load(response)
            total = int(response.headers.get("X-WP-Total", "0"))
            pages = int(response.headers.get("X-WP-TotalPages", "0"))
        return body, total, pages

    def get_all(
        self, path: str, params: Mapping[str, str | int]
    ) -> list[dict[str, Any]]:
        """Every page of a collection; fails unless the count matches X-WP-Total."""
        rows: list[dict[str, Any]] = []
        page, pages, total = 1, 1, 0
        while page <= pages:
            body, total, pages = self.get(
                path, {**params, "per_page": PER_PAGE, "page": page}
            )
            rows.extend(body)
            page += 1
        if len(rows) != total:
            raise RuntimeError(
                f"{path}: read {len(rows)} rows, X-WP-Total says {total}"
            )
        return rows


def _meta(product: Mapping[str, Any], key: str) -> Any:
    for row in product.get("meta_data", []):
        if row.get("key") == key:
            return row.get("value")
    return None


def _attribute(product: Mapping[str, Any], name: str) -> str:
    for attribute in product.get("attributes", []):
        if attribute.get("name") == name and attribute.get("options"):
            return str(attribute["options"][0])
    return ""


def _downloads(product: Mapping[str, Any], key: str) -> list[dict[str, Any]]:
    raw = _meta(product, key)
    if not raw:
        return []
    rows = json.loads(raw).get("downloads") if isinstance(raw, str) else None
    return [row for row in rows or [] if isinstance(row, dict)]


def product_of(product: Mapping[str, Any]) -> Product:
    """Brand and model of one product: its Brand and Model attributes, else the
    `_delinker_brand` / `_delinker_model` meta and the brand taxonomy that drafts carry."""
    brand = _attribute(product, "Brand") or str(_meta(product, "_delinker_brand") or "")
    if not brand and product.get("brands"):
        brand = str(product["brands"][0].get("name", ""))
    model = _attribute(product, "Model") or str(_meta(product, "_delinker_model") or "")
    return Product(int(product["id"]), str(product.get("status", "")), brand, model)


def product_links(
    products: Sequence[Mapping[str, Any]],
) -> dict[int, list[ProductLink]]:
    """Attachment ID -> the documents-field rows that link it."""
    links: dict[int, list[ProductLink]] = {}
    for product in products:
        identity = product_of(product)
        titles_de = {
            row.get("download_file"): str(row.get("download_title") or "")
            for row in _downloads(product, "_linker_de_acf_json")
        }
        for row in _downloads(product, "_tv_legacy_acf_json"):
            attachment = row.get("download_file")
            if not isinstance(attachment, int):
                continue
            links.setdefault(attachment, []).append(
                ProductLink(
                    product_id=identity.id,
                    status=identity.status,
                    brand=identity.brand,
                    model=identity.model,
                    title_en=str(row.get("download_title") or ""),
                    title_de=titles_de.get(attachment, ""),
                    doc_type=doc_type_of(
                        str(row.get("download_type") or ""),
                        str(row.get("download_role") or ""),
                    ),
                    lang=lang_of(str(row.get("download_language") or "")),
                )
            )
    return links


def _verify_pdf(sha: str, url: str, pdf_dir: Path) -> None:
    """Publish cached bytes only after checking the manifest digest."""
    target = pdf_dir / f"{sha}.pdf"
    # Never trust a same URL or cache filename without verifying its bytes.
    if not target.is_file() or sha256_of(target) != sha:
        with tempfile.NamedTemporaryFile(
            dir=pdf_dir, suffix=".part", delete=False
        ) as handle:
            part = Path(handle.name)
            try:
                request = urllib.request.Request(
                    url,
                    headers={
                        "User-Agent": "linker-genie-index",
                        "Cache-Control": "no-cache",
                    },
                )
                with urllib.request.urlopen(request, timeout=300) as response:
                    for block in iter(lambda: response.read(1 << 20), b""):
                        handle.write(block)
                handle.flush()
                if sha256_of(part) != sha:
                    raise ValueError(
                        "downloaded document no longer matches Woo content revision"
                    )
                part.replace(target)
            finally:
                part.unlink(missing_ok=True)


def inventory(
    client: Any, out: Path, pdf_dir: Path, manifest: dict[str, Any] | None = None
) -> list[Document]:
    """Persist the complete publication manifest and one build record per PDF."""

    raw = manifest
    if raw is None:
        raw, _, _ = client.get("/linker/v1/publication/manifest", {})
    current = Snapshot.read(raw)
    products = [
        Product(pid, "publish", str(p.get("brand", "")), str(p.get("model", "")))
        for pid, p in current.products.items()
    ]
    by_sha: dict[str, list[dict[str, Any]]] = {}
    pdf_dir.mkdir(parents=True, exist_ok=True)
    for document in current.documents.values():
        # Preserve the original metadata in publication_manifest; only the build
        # metadata is normalized. Reject unknown vocabulary before any download.
        doc_type_of(str(document["type"]), str(document.get("role", "")))
        lang_of(str(document["lang"]))
        sha = document["blob_sha256"]
        if not re.fullmatch(r"[a-f0-9]{64}", sha):
            raise ValueError("Woo document has no verified content SHA")
        by_sha.setdefault(sha, []).append(document)
    # Different publication IDs can refer to one file. Preserve every relation,
    # but verify or fetch the bytes only once per content digest.
    for sha, relations in by_sha.items():
        _verify_pdf(sha, relations[0]["url"], pdf_dir)
    documents = []
    for sha, relations in sorted(by_sha.items()):
        pids = sorted(
            {
                pid
                for d in relations
                for pid in d["product_ids"]
                if pid in current.products
            }
        )
        if not pids:
            continue
        documents.append(
            Document(
                sha256=sha,
                bytes=(pdf_dir / f"{sha}.pdf").stat().st_size,
                urls=sorted(
                    {
                        url
                        for d in relations
                        for url in [d["url"], *d.get("aliases", [])]
                    }
                ),
                media_ids=[],
                title_en=str(relations[0]["title"]),
                title_de="",
                brands=sorted(
                    {str(current.products[pid].get("brand", "")) for pid in pids}
                ),
                models=sorted(
                    {str(current.products[pid].get("model", "")) for pid in pids}
                ),
                product_ids=pids,
                doc_type=doc_type_of(
                    str(relations[0]["type"]), str(relations[0].get("role", ""))
                ),
                lang=lang_of(str(relations[0]["lang"])),
                linked=True,
            )
        )
    out.parent.mkdir(parents=True, exist_ok=True)
    out.write_text(
        json.dumps(
            {
                "source": client.base,
                "publication_manifest": raw,
                "products": [asdict(p) for p in products],
                "documents": [asdict(d) for d in documents],
            },
            ensure_ascii=False,
            indent=1,
        )
    )
    return documents


def _iter_args(argv: Sequence[str] | None) -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description=__doc__.splitlines()[0] if __doc__ else None
    )
    parser.add_argument("--rest-config", type=Path, default=DEFAULT_REST_CONFIG)
    parser.add_argument("--out", type=Path, default=INVENTORY_PATH)
    parser.add_argument("--pdf-dir", type=Path, default=PDF_DIR)
    return parser.parse_args(argv)


def run(rest_config: Path, out: Path, pdf_dir: Path) -> list[Document]:
    """Read the live lists, download the bytes and write the inventory JSON."""
    return inventory(RestClient(rest_config), out, pdf_dir)


def load(path: Path = INVENTORY_PATH) -> list[Document]:
    """The documents of an inventory written by `run`."""
    payload = json.loads(path.read_text(encoding="utf-8"))
    return [Document(**row) for row in payload["documents"]]


def load_products(path: Path = INVENTORY_PATH) -> list[Product]:
    """The products of an inventory written by `run`."""
    payload = json.loads(path.read_text(encoding="utf-8"))
    return [Product(**row) for row in payload["products"]]


def main(argv: Sequence[str] | None = None) -> int:
    args = _iter_args(argv)
    run(args.rest_config, args.out, args.pdf_dir)
    return 0


if __name__ == "__main__":
    sys.exit(main())
