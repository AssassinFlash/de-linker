#!/usr/bin/env python3
"""Check the unified product page graph, equipment identity and quotation-only fields.

Discovery uses the public Store API, so the script runs against any instance
of this snapshot family without a fixture: the default page is the first
in-stock product. `--product` repeats and overrides discovery; pass it twice
to check two pages. `--site-name` overrides the name read from the homepage's
`WebSite` node, which is where this site publishes it.

Usage:
    python3 tools/checks/product-schema.py [--base http://127.0.0.1:8975]
    python3 tools/checks/product-schema.py --product /product/<slug>/ --product /product/<other>/

Exit code: 0 = every checked page is clean, 1 = a page failed an assertion,
2 = the instance did not answer or no product page could be found.
"""

from __future__ import annotations

import argparse
import json
import re
import sys
import urllib.error
import urllib.parse
import urllib.request
from collections.abc import Iterator

# WordPress writes the type attribute quoted and in either style, and not
# always first, so neither is assumed here.
LD_JSON = re.compile(
    r"<script[^>]*type=[\"']?application/ld\+json[\"']?[^>]*>(.*?)</script>",
    re.DOTALL | re.IGNORECASE,
)

COMMERCIAL_KEYS = {
    "offers",
    "price",
    "priceCurrency",
    "lowPrice",
    "highPrice",
    "priceSpecification",
}
TIMEOUT = 30


def fetch(url: str) -> tuple[int | None, str]:
    """Return (status, body). status is None when the request itself failed."""
    request = urllib.request.Request(
        url,
        headers={
            "User-Agent": "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36",
        },
    )
    try:
        with urllib.request.urlopen(request, timeout=TIMEOUT) as response:
            return response.status, response.read().decode("utf-8", errors="replace")
    except urllib.error.HTTPError as error:
        body = error.read().decode("utf-8", errors="replace") if error.fp else ""
        return error.code, body
    except (urllib.error.URLError, TimeoutError, OSError):
        return None, ""


def fetch_json(url: str) -> object | None:
    status, body = fetch(url)
    if status != 200:
        return None
    try:
        parsed: object = json.loads(body)
    except json.JSONDecodeError:
        return None
    return parsed


def objects(value: object) -> Iterator[dict[str, object]]:
    """Walk all objects, including nodes embedded in graph properties."""
    if isinstance(value, dict):
        yield value
        for item in value.values():
            yield from objects(item)
    elif isinstance(value, list):
        for item in value:
            yield from objects(item)


def has_type(node: dict[str, object], kind: str) -> bool:
    types = node.get("@type")
    return types == kind or (isinstance(types, list) and kind in types)


def graph_nodes(value: object) -> list[dict[str, object]]:
    """Direct entities of a graph or a standalone JSON-LD document."""
    if isinstance(value, list):
        return [node for item in value for node in graph_nodes(item)]
    if not isinstance(value, dict):
        return []
    graph = value.get("@graph")
    return graph_nodes(graph) if isinstance(graph, list) else [value]


def site_name(base: str) -> str | None:
    """The site name, from the homepage's WebSite node. None if it is not there."""
    status, html = fetch(base + "/?cbq=product-schema-site")
    if status != 200:
        return None
    for block in LD_JSON.findall(html):
        try:
            parsed = json.loads(block)
        except json.JSONDecodeError:
            continue
        for node in graph_nodes(parsed):
            types = node.get("@type")
            if types == "WebSite" or (isinstance(types, list) and "WebSite" in types):
                name = node.get("name")
                if isinstance(name, str) and name.strip():
                    return name.strip()
    return None


def discover(base: str) -> str | None:
    """The path of the first in-stock product, or the first product there is."""
    products = fetch_json(f"{base}/wp-json/wc/store/v1/products?per_page=20")
    if not isinstance(products, list) or not products:
        return None
    in_stock = [
        item
        for item in products
        if isinstance(item, dict) and item.get("is_in_stock") and item.get("permalink")
    ]
    chosen = (
        in_stock[0]
        if in_stock
        else next(
            (
                item
                for item in products
                if isinstance(item, dict) and item.get("permalink")
            ),
            None,
        )
    )
    if not isinstance(chosen, dict):
        return None
    permalink = str(chosen["permalink"])
    path = urllib.parse.urlparse(permalink).path
    return path or None


def check(base: str, path: str, name: str) -> tuple[bool, str]:
    """One page. The string is the report line; False is a failed assertion."""
    url = base.rstrip("/") + path
    separator = "&" if "?" in url else "?"
    status, html = fetch(url + separator + "cbq=product-schema")
    if status is None:
        return False, f"{path}: the instance did not answer"
    if status != 200:
        return False, f"{path}: answered {status}"
    try:
        blocks = [json.loads(block) for block in LD_JSON.findall(html)]
    except json.JSONDecodeError as exc:
        return False, f"{path}: JSON-LD did not parse: {exc}"
    if (
        len(blocks) != 1
        or not isinstance(blocks[0], dict)
        or not isinstance(blocks[0].get("@graph"), list)
    ):
        return False, f"{path}: expected 1 unified @graph JSON-LD block"
    nodes = list(objects(blocks[0]))
    for item in nodes:
        for kind in ("Product", "ProductGroup", "Organization"):
            if has_type(item, kind):
                return False, f"{path}: unexpected {kind} node"
        commercial = COMMERCIAL_KEYS.intersection(item)
        if commercial:
            return False, f"{path}: commercial fields: {', '.join(sorted(commercial))}"
    pages = [item for item in nodes if has_type(item, "ItemPage")]
    entity_id = url + "#product"
    if len(pages) != 1 or pages[0].get("mainEntity") != {"@id": entity_id}:
        return False, f"{path}: expected one ItemPage pointing to {entity_id}"
    equipment = [
        item
        for item in nodes
        if item.get("@type") == "Thing" and item.get("@id") == entity_id
    ]
    if len(equipment) != 1 or equipment[0].get("mainEntityOfPage") != url:
        return False, f"{path}: expected one equipment Thing pointing to the page URL"
    identifiers = equipment[0].get("identifier")
    values = {
        prop.get("propertyID"): prop["value"].strip()
        for prop in (identifiers if isinstance(identifiers, list) else [])
        if isinstance(prop, dict)
        and prop.get("@type") == "PropertyValue"
        and isinstance(prop.get("propertyID"), str)
        and isinstance(prop.get("value"), str)
    }
    brand, sku = values.get("brand", ""), values.get("sku", "")
    if not brand or brand.casefold() == name.casefold() or not sku:
        return (
            False,
            f"{path}: invalid equipment identifiers: brand={brand!r}, sku={sku!r}",
        )
    return True, f"{path}: 1 ItemPage, 1 equipment Thing, brand={brand}, sku={sku}"


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__.split("\n")[0])
    parser.add_argument(
        "--base",
        default="http://127.0.0.1:8975",
        help="instance address (default: the reference instance, t110)",
    )
    parser.add_argument(
        "--product",
        action="append",
        default=[],
        help="product path to check; repeat for several. Default: the first in-stock product",
    )
    parser.add_argument(
        "--site-name",
        default=None,
        help="the site name a product brand must not equal (default: the homepage WebSite name)",
    )
    args = parser.parse_args()
    base = args.base.rstrip("/")

    paths = list(args.product)
    if not paths:
        found = discover(base)
        if found is None:
            print(f"{base}: no product page found", flush=True)
            return 2
        paths = [found]

    name = args.site_name if args.site_name else site_name(base)
    if not name:
        print(f"{base}: the site name could not be read", flush=True)
        return 2
    print(f"site name: {name}", flush=True)

    ok = True
    answered = True
    for path in paths:
        if not path.startswith("/"):
            path = "/" + path
        passed, line = check(base, path, name)
        print(line, flush=True)
        ok = ok and passed
        if "did not answer" in line:
            answered = False
    if not answered and not ok:
        return 2
    return 0 if ok else 1


if __name__ == "__main__":
    sys.exit(main())
