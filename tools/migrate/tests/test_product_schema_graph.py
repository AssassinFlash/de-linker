"""The product audit reads equipment and site identity from a single graph."""

from __future__ import annotations

import importlib.util
import json
from pathlib import Path
from unittest.mock import patch

SCRIPT = Path(__file__).resolve().parents[2] / "checks" / "product-schema.py"
spec = importlib.util.spec_from_file_location("product_schema", SCRIPT)
assert spec is not None and spec.loader is not None
checker = importlib.util.module_from_spec(spec)
spec.loader.exec_module(checker)


def html(*blocks: object) -> str:
    return "".join(
        f'<script type="application/ld+json">{json.dumps(block)}</script>'
        for block in blocks
    )


def test_reads_website_name_from_graph() -> None:
    with patch.object(
        checker,
        "fetch",
        return_value=(200, html({"@graph": [{"@type": "WebSite", "name": "Linker"}]})),
    ):
        assert checker.site_name("https://example.org") == "Linker"


def test_equipment_graph_contract() -> None:
    url = "https://example.org/product/test/"
    page = {"@type": ["ItemPage", "WebPage"], "mainEntity": {"@id": url + "#product"}}
    brand = {"@type": "PropertyValue", "propertyID": "brand", "value": "Manufacturer"}
    sku = {"@type": "PropertyValue", "propertyID": "sku", "value": "S"}
    thing = {
        "@type": "Thing",
        "@id": url + "#product",
        "mainEntityOfPage": url,
        "identifier": [brand, sku],
    }
    crumb = {"@type": "BreadcrumbList"}

    def graph(*nodes: object) -> str:
        return html({"@graph": [page, crumb, *nodes]})

    for body, valid in (
        (graph(thing), True),
        (html(page, thing, crumb), False),
        (graph(thing) + '<script type="application/ld+json">{</script>', False),
        (graph(thing, {"@type": "Product", "brand": "Linker"}), False),
        (graph({**thing, "subjectOf": {"@type": ["ProductGroup"]}}), False),
        (graph(thing, {"@type": "Organization"}), False),
        (graph(thing, {"offers": {"price": 0}}), False),
        (graph({**thing, "identifier": [{**brand, "value": "lInKeR"}, sku]}), False),
        (graph({**thing, "identifier": [brand]}), False),
        (graph({**thing, "mainEntityOfPage": {"@id": url + "#webpage"}}), False),
        (graph(thing, thing), False),
        (graph(thing, page), False),
        (html({"@graph": [{**page, "mainEntity": url}, thing]}), False),
    ):
        with patch.object(checker, "fetch", return_value=(200, body)):
            passed, message = checker.check(
                "https://example.org", "/product/test/", "Linker"
            )
        assert passed == valid, message
