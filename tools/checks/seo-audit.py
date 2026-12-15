#!/usr/bin/env python3
"""Audit cached sitemap pages without recrawling their internal-link graph.

The input is the compact JSON produced by the URL/SEO sweep, plus one or more
existing curl caches for hreflang counterparts. Checks:

* sitemap page status, final URL, canonical and indexability;
* public links whose cached targets returned 404 or 410;
* title uniqueness and length, description length and retired PDP copy;
* explicit EN/DE indexability symmetry;
* structured data required by indexable customer page type;
* page-node JSON-LD URLs that do not state their own URL;
* JSON-LD parse failures.

Generic marketing, legal, account and noindex pages are not required to carry
schema. That distinction is intentional: "no JSON-LD" alone is not a defect.

Usage:
    python3 tools/checks/seo-audit.py \
        --parsed /tmp/de-linker-seo-parsed.json \
        --cache /tmp/de-linker-internal-extra.txt=/tmp/de-linker-internal-cache.Jc8X76

Cache arguments are URL-list=directory pairs. Each directory has the sweep's
`N.body`, `N.headers` and `N.meta` files. No network request is made.
"""

from __future__ import annotations

import argparse
import json
import re
import sys
import urllib.parse
from dataclasses import dataclass
from html import unescape
from html.parser import HTMLParser
from pathlib import Path
from typing import Any

LD_JSON = re.compile(
    r"<script[^>]*type=[\"']?application/ld\+json[\"']?[^>]*>(.*?)</script>",
    re.DOTALL | re.IGNORECASE,
)

LEGAL_SLUGS = frozenset(
    {
        "privacy-policy",
        "datenschutz",
        "terms-of-sale",
        "verkaufsbedingungen",
        "imprint",
        "impressum",
        "refund-returns",
        "rueckgabe-erstattung",
    }
)

IGNORED_TEXT_TAGS = frozenset({"script", "style", "noscript", "template", "svg"})
HEADING_TAG = re.compile(r"<(\/?)h([1-6])\b[^>]*>", re.IGNORECASE)
RAW_CSS_LEAK = re.compile(
    r"(?:^|[\s>}])([.#][A-Za-z][A-Za-z0-9_-]*"
    r"[.#A-Za-z:>~+\[\]=\"0-9_(),*\-\s]*"
    r"\{[^{}]{6,600}:[^{}]{2,600}\})"
)
ALWAYS_BLACKLIST = re.compile(
    r"\b(?:Silent\s+Lazy-Load|Veo\s*3(?:\.\d+)?|Silkscreen(?:-Locked)?|"
    r"RGBA\s+cutouts?)\b",
    re.IGNORECASE,
)
_POWER_EXCHANGE_ALLOWANCE = re.compile(
    r"(?:(?:EPEX\s+Spot|SMARD|day-ahead|intraday|negative|negativen?|"
    r"half-hourly|min-to-max|spot)\b[^.!?\n]{0,45}\b"
    r"(?:wholesal\w*|gro(?:ß|ss)handel\w*)"
    r"|\b(?:wholesal\w*|gro(?:ß|ss)handel\w*)"
    r"[^.!?\n]{0,40}\b(?:day-ahead|intraday|spot|spreads?|power|electricity|"
    r"stunden|markt|märkten|strom\w*|vs\.\s*(?:retail|endkunden)))",
    re.IGNORECASE,
)
LEGAL_EXEMPT_BLACKLIST = re.compile(
    r"(?:\bwholesal\w*|gro(?:ß|ss)h(?:and|änd)\w*)",
    re.IGNORECASE,
)


@dataclass(frozen=True)
class Page:
    """The fields of one cached HTML response used by this audit."""

    url: str
    status: int
    final: str
    robots: tuple[str, ...]
    hreflang: dict[str, str]
    canonical: tuple[str, ...]
    jsonld: tuple[object, ...]
    internal_links: tuple[str, ...]
    error: str = ""
    title: str | None = None
    description: str | None = None
    retired_labels: tuple[str, ...] = ()
    heading_mismatches: tuple[str, ...] = ()
    raw_css_leaks: tuple[str, ...] = ()
    blacklist_terms: tuple[str, ...] = ()


@dataclass(frozen=True)
class Finding:
    """One actionable URL/SEO defect."""

    kind: str
    url: str
    detail: str


@dataclass(frozen=True)
class Audit:
    """The findings plus the bounded inventory."""

    findings: tuple[Finding, ...]
    sitemap_urls: int
    parsed_pages: int
    internal_targets: int


class PageParser(HTMLParser):
    """Extract only the head/link/JSON-LD facts this audit needs."""

    def __init__(self) -> None:
        super().__init__(convert_charrefs=True)
        self.title = ""
        self.in_title = False
        self.links: list[dict[str, str]] = []
        self.metas: list[dict[str, str]] = []
        self.anchors: set[str] = set()
        self.scripts: list[str] = []
        self.visible_chunks: list[str] = []
        self.labels: list[str] = []
        self._script: list[str] | None = None
        self._ignored: list[str] = []

    def handle_starttag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
        values = {key: value or "" for key, value in attrs}
        name = tag.lower()
        if name in IGNORED_TEXT_TAGS:
            self._ignored.append(name)
        elif not self._ignored:
            for key in ("alt", "aria-label", "title", "placeholder"):
                if values.get(key):
                    self.labels.append(values[key])
        if name == "title" and not self._ignored:
            self.in_title = True
        elif name == "link":
            self.links.append(values)
        elif name == "meta":
            self.metas.append(values)
        elif name == "a" and values.get("href"):
            self.anchors.add(values["href"])
        elif name == "script" and "ld+json" in values.get("type", "").lower():
            self._script = []

    def handle_data(self, data: str) -> None:
        if self.in_title:
            self.title += data
        if self._script is not None:
            self._script.append(data)
        if not self._ignored:
            self.visible_chunks.append(data)

    def handle_endtag(self, tag: str) -> None:
        name = tag.lower()
        if name in IGNORED_TEXT_TAGS and self._ignored:
            if self._ignored[-1] == name:
                self._ignored.pop()
            elif name in self._ignored:
                while self._ignored and self._ignored[-1] != name:
                    self._ignored.pop()
                if self._ignored:
                    self._ignored.pop()
        if name == "title":
            self.in_title = False
        elif name == "script" and self._script is not None:
            self.scripts.append("".join(self._script))
            self._script = None


def _trimmed(text: str, limit: int = 120) -> str:
    """One whitespace-collapsed, bounded snippet for a finding."""
    return " ".join(text.split())[:limit]


def _heading_mismatches(html: str) -> list[str]:
    """Mismatched heading open/close levels outside scripts and styles."""
    cleaned = re.sub(r"<!--.*?-->", "", html, flags=re.DOTALL)
    cleaned = re.sub(
        r"<(script|style|template)\b[^>]*>.*?</\1\s*>",
        "",
        cleaned,
        flags=re.IGNORECASE | re.DOTALL,
    )
    stack: list[str] = []
    found: set[str] = set()
    for match in HEADING_TAG.finditer(cleaned):
        level = str(match.group(2))
        if match.group(1) == "":
            stack.append(level)
        elif stack:
            opened = stack.pop()
            if opened != level:
                found.add(f"<h{opened}>...</h{level}>")
        else:
            found.add(f"</h{level}>")
    for level in stack:
        found.add(f"<h{level}> unclosed")
    return sorted(found)


def _raw_css_leaks(text: str) -> list[str]:
    """CSS selector blocks rendered as visible prose."""
    return sorted({_trimmed(match.group(1)) for match in RAW_CSS_LEAK.finditer(text)})


def _last_segment(url: str) -> str:
    parts = [part for part in urllib.parse.urlsplit(url).path.split("/") if part]
    return parts[-1].lower() if parts else ""


def _blacklist_terms(url: str, text: str) -> list[str]:
    found: set[str] = set()
    for match in ALWAYS_BLACKLIST.finditer(text):
        found.add(_trimmed(match.group(0)))
    if _last_segment(url) not in LEGAL_SLUGS:
        allowance_free = _POWER_EXCHANGE_ALLOWANCE.sub(" ", text)
        for match in LEGAL_EXEMPT_BLACKLIST.finditer(allowance_free):
            found.add(_trimmed(match.group(0)))
    return sorted(found)


def parse_html(url: str, html: str) -> dict[str, Any]:
    """The Page fields derivable from one HTML body."""
    parser = PageParser()
    parser.feed(html)
    hreflang: dict[str, str] = {}
    canonical: list[str] = []
    for link in parser.links:
        if "alternate" in link.get("rel", "").lower().split():
            language = link.get("hreflang", "")
            if language and link.get("href"):
                hreflang[language] = urllib.parse.urljoin(url, link["href"])
        if "canonical" in link.get("rel", "").lower().split() and link.get("href"):
            canonical.append(urllib.parse.urljoin(url, link["href"]))
    robots = tuple(
        directive.strip().lower()
        for meta in parser.metas
        if meta.get("name", "").lower() == "robots"
        for directive in meta.get("content", "").split(",")
        if directive.strip()
    )
    jsonld: list[object] = []
    for raw in parser.scripts:
        try:
            jsonld.append(json.loads(raw))
        except json.JSONDecodeError as error:
            jsonld.append({"__parse_error__": str(error), "__raw__": raw[:300]})
    links = {
        urllib.parse.urljoin(url, href)
        for href in parser.anchors
        if urllib.parse.urlsplit(urllib.parse.urljoin(url, href)).hostname
        == urllib.parse.urlsplit(url).hostname
    }
    visible = " ".join(parser.visible_chunks)
    accessible = " ".join(parser.labels)
    return {
        "title": parser.title.strip(),
        "retired_labels": sorted(
            set(
                re.findall(
                    r"\b(?:design\s+canvas|zeichenfläche|entwurfsfläche)\b",
                    unescape(html),
                    re.I,
                )
            )
        ),
        "heading_mismatches": _heading_mismatches(html),
        "raw_css_leaks": _raw_css_leaks(visible),
        "blacklist_terms": _blacklist_terms(url, f"{visible} {accessible}"),
        "description": next(
            (
                m.get("content", "")
                for m in parser.metas
                if m.get("name", "").lower() == "description"
            ),
            "",
        ),
        "robots": robots,
        "hreflang": hreflang,
        "canonical": tuple(canonical),
        "jsonld": tuple(jsonld),
        "internal_links": tuple(sorted(links)),
    }


def load_parsed(path: Path) -> dict[str, Page]:
    """Read the sweep's JSON object."""
    data: object = json.loads(path.read_text(encoding="utf-8"))
    if not isinstance(data, dict):
        raise ValueError(f"{path}: expected an object keyed by URL")
    pages: dict[str, Page] = {}
    for url, raw in data.items():
        if not isinstance(url, str) or not isinstance(raw, dict):
            continue
        pages[url] = Page(
            url=url,
            status=_integer(raw.get("status")),
            final=_string(raw.get("final")),
            robots=tuple(_strings(raw.get("robots"))),
            hreflang=_mapping(raw.get("hreflang")),
            canonical=tuple(_strings(raw.get("canonical"))),
            jsonld=tuple(
                raw.get("jsonld", []) if isinstance(raw.get("jsonld"), list) else []
            ),
            internal_links=tuple(_strings(raw.get("internal_links"))),
            error=_string(raw.get("error")),
            title=_string(raw["title"]) if "title" in raw else None,
            description=_string(raw["description"]) if "description" in raw else None,
            retired_labels=tuple(_strings(raw.get("retired_labels"))),
            heading_mismatches=tuple(_strings(raw.get("heading_mismatches"))),
            raw_css_leaks=tuple(_strings(raw.get("raw_css_leaks"))),
            blacklist_terms=tuple(_strings(raw.get("blacklist_terms"))),
        )
    return pages


def load_cache(url_list: Path, directory: Path) -> dict[str, Page]:
    """Read page responses already cached by the sweep."""
    pages: dict[str, Page] = {}
    for index, url in enumerate(url_list.read_text(encoding="utf-8").splitlines()):
        body = directory / f"{index}.body"
        meta = directory / f"{index}.meta"
        if not body.exists() or not meta.exists():
            continue
        fields = meta.read_text(encoding="utf-8").strip().split("\t")
        fields += [""] * (4 - len(fields))
        parsed = parse_html(url, body.read_text(encoding="utf-8", errors="replace"))
        pages[url] = Page(
            url=url,
            status=int(fields[0]) if fields[0].isdigit() else 0,
            final=fields[1] or url,
            robots=tuple(parsed["robots"]),
            hreflang=parsed["hreflang"],
            canonical=tuple(parsed["canonical"]),
            jsonld=tuple(parsed["jsonld"]),
            internal_links=tuple(parsed["internal_links"]),
            error=fields[3],
            title=parsed["title"],
            description=parsed["description"],
            retired_labels=tuple(parsed["retired_labels"]),
            heading_mismatches=tuple(parsed["heading_mismatches"]),
            raw_css_leaks=tuple(parsed["raw_css_leaks"]),
            blacklist_terms=tuple(parsed["blacklist_terms"]),
        )
    return pages


def json_types(value: object) -> set[str]:
    """Every @type below one JSON-LD value."""
    found: set[str] = set()
    if isinstance(value, list):
        for item in value:
            found.update(json_types(item))
    elif isinstance(value, dict):
        declared = value.get("@type")
        if isinstance(declared, str):
            found.add(declared)
        elif isinstance(declared, list):
            found.update(item for item in declared if isinstance(item, str))
        for key, item in value.items():
            if key != "@type":
                found.update(json_types(item))
    return found


def declared_types(value: object) -> set[str]:
    """The @type values declared by one node."""
    if not isinstance(value, dict):
        return set()
    declared = value.get("@type")
    if isinstance(declared, str):
        return {declared}
    if isinstance(declared, list):
        return {item for item in declared if isinstance(item, str)}
    return set()


def page_nodes(value: object) -> list[dict[str, Any]]:
    """Page-like JSON-LD nodes that can state a canonical URL."""
    node_types = {
        "BlogPosting",
        "CollectionPage",
        "ItemPage",
        "Product",
        "ProfilePage",
        "TechArticle",
        "WebPage",
    }
    found: list[dict[str, Any]] = []
    if isinstance(value, list):
        for item in value:
            found.extend(page_nodes(item))
    elif isinstance(value, dict):
        if declared_types(value) & node_types:
            found.append(value)
        graph = value.get("@graph")
        if isinstance(graph, list):
            for item in graph:
                found.extend(page_nodes(item))
    return found


def required_types(url: str) -> frozenset[str]:
    """Structured data required for this indexable customer page type."""
    path = urllib.parse.urlsplit(url).path
    if path in {"/about/chester-john/", "/de/ueber-uns/chester-john/"}:
        return frozenset({"ProfilePage", "Person", "BreadcrumbList"})
    if path in {"/faq-download/", "/de/faq-dokumente/"}:
        return frozenset({"CollectionPage", "FAQPage", "BreadcrumbList", "DataCatalog"})
    if path in {"/solution-configurator/", "/de/loesungskonfigurator/"}:
        return frozenset({"WebPage", "Service", "BreadcrumbList"})
    compliance_roots = ("/eu-grid-compliance/", "/de/eu-netzkonformitaet/")
    if path in compliance_roots:
        return frozenset({"CollectionPage", "BreadcrumbList", "ItemList", "FAQPage"})
    if path.startswith(compliance_roots):
        return frozenset({"TechArticle", "BreadcrumbList", "FAQPage"})
    if re.fullmatch(
        r"/(?:inverter-battery-compatibility|de/wechselrichter-speicher-kompatibilitaet)/(?:goodwe|saj|pylontech)/",
        path,
    ):
        return frozenset({"WebPage", "BreadcrumbList", "ItemList", "FAQPage"})
    if path in {"/blog/", "/de/blog/"}:
        return frozenset({"CollectionPage", "BreadcrumbList"})
    if path.startswith(("/category/", "/de/kategorie/")):
        return frozenset({"CollectionPage", "BreadcrumbList"})
    if path.startswith(
        ("/product-category/", "/de/produkt-kategorie/", "/brand/", "/de/marke/")
    ):
        types = {"CollectionPage", "BreadcrumbList", "ItemList"}
        if (
            not re.search(r"/(?:page|seite)/[0-9]+/$", path)
            and not urllib.parse.urlsplit(url).query
        ):
            types.add("FAQPage")
        return frozenset(types)
    if path in {"/products/", "/de/produkte/"} or re.fullmatch(
        r"/(?:products/page|de/produkte/seite)/[0-9]+/", path
    ):
        return frozenset({"CollectionPage", "BreadcrumbList", "ItemList"})
    if (
        path in {"/compare-products/", "/de/produkte-vergleichen/"}
        and not urllib.parse.urlsplit(url).query
    ):
        return frozenset({"WebPage", "BreadcrumbList", "ItemList"})
    if path in {
        "/solution/",
        "/solution/residential-storage/",
        "/solution/commercial-storage/",
        "/solution/utility-storage/",
        "/de/loesung/",
        "/de/loesung/heimspeicher/",
        "/de/loesung/gewerbespeicher/",
        "/de/loesung/grossspeicher/",
    }:
        return frozenset({"WebPage", "Service", "BreadcrumbList", "FAQPage"})
    if path.startswith(("/product/", "/de/produkt/")):
        return frozenset({"ItemPage", "BreadcrumbList"})
    return frozenset()


def noindex(page: Page) -> bool:
    """Whether the page's meta robots excludes indexing."""
    return "noindex" in page.robots


def audit(parsed: dict[str, Page], cache_pages: dict[str, Page]) -> Audit:
    """Run the rules over the cached evidence."""
    pages = dict(cache_pages)
    pages.update(parsed)
    sitemap = set(parsed)
    findings: list[Finding] = []

    titles: dict[str, str] = {}
    for url, page in sorted(parsed.items()):
        if page.status != 200:
            findings.append(Finding("sitemap-status", url, f"answered {page.status}"))
            continue
        if page.final != url:
            findings.append(Finding("sitemap-final", url, f"finished at {page.final}"))
        if tuple(page.canonical) != (url,):
            findings.append(
                Finding("canonical", url, f"canonical is {list(page.canonical)!r}")
            )
        if noindex(page):
            findings.append(Finding("sitemap-noindex", url, "sitemap URL is noindex"))
            continue
        if page.title is not None:
            if len(page.title) > 65 or not page.title:
                findings.append(
                    Finding("title-length", url, f"{len(page.title)} characters")
                )
            if page.title in titles:
                findings.append(Finding("duplicate-title", url, titles[page.title]))
            titles[page.title] = url
        if page.description is not None:
            is_product = urllib.parse.urlsplit(url).path.startswith(
                ("/product/", "/de/produkt/")
            )
            low, high = (120, 158) if is_product else (0, 160)
            if not low <= len(page.description) <= high:
                findings.append(
                    Finding(
                        "description-length", url, f"{len(page.description)} characters"
                    )
                )
            if is_product and re.search(
                r"check the manufacturer[’']s documents|prüfen sie die herstellerunterlagen",
                page.description,
                re.I,
            ):
                findings.append(
                    Finding("description-boilerplate", url, page.description)
                )
        if (
            len(page.jsonld) != 1
            or not isinstance(page.jsonld[0], dict)
            or not isinstance(page.jsonld[0].get("@graph"), list)
        ):
            findings.append(
                Finding("jsonld-graph", url, "expected 1 unified @graph JSON-LD block")
            )
        elif urllib.parse.urlsplit(url).path not in {"/", "/de/"} and any(
            "Organization" in declared_types(node) for node in page.jsonld[0]["@graph"]
        ):
            findings.append(
                Finding(
                    "jsonld-duplicate-org",
                    url,
                    "duplicate Organization node on inner page",
                )
            )
        present = set().union(*(json_types(item) for item in page.jsonld))
        missing = sorted(required_types(url) - present)
        if missing:
            findings.append(
                Finding(
                    "structured-data",
                    url,
                    "missing required type(s): " + ", ".join(missing),
                )
            )

    for url, page in sorted(pages.items()):
        # An internal link may legitimately be a retired alias whose final URL
        # is the canonical page. Only inspect the page that actually answered
        # at this URL; an alias's own schema is not evidence about the alias.
        if page.status != 200 or (url not in sitemap and page.final != url):
            continue
        # An unpublished reference may intentionally answer 404. Report the
        # referring page only when a cached response proves its link is broken.
        for href in page.internal_links:
            target = urllib.parse.urldefrag(urllib.parse.urljoin(page.final, href)).url
            response = pages.get(target)
            if response and response.status in (404, 410):
                findings.append(
                    Finding(
                        "internal-link-status",
                        page.final,
                        f"{target} answered {response.status}",
                    )
                )
        if page.retired_labels:
            findings.append(
                Finding("retired-label", url, ", ".join(page.retired_labels))
            )
        if page.heading_mismatches:
            findings.append(
                Finding(
                    "heading-tag-mismatch",
                    url,
                    ", ".join(page.heading_mismatches),
                )
            )
        if page.raw_css_leaks:
            findings.append(
                Finding("raw-css-leak", url, ", ".join(page.raw_css_leaks))
            )
        if page.blacklist_terms:
            findings.append(
                Finding(
                    "rendered-blacklist-term",
                    url,
                    ", ".join(page.blacklist_terms),
                )
            )
        for item in page.jsonld:
            if isinstance(item, dict) and "__parse_error__" in item:
                findings.append(
                    Finding("jsonld-parse", url, _string(item["__parse_error__"]))
                )
        for node in page_nodes(list(page.jsonld)):
            claim = node.get("url")
            if not isinstance(claim, str) or not claim:
                continue
            if _without_trailing_slash(claim) != _without_trailing_slash(url):
                findings.append(
                    Finding(
                        "jsonld-self-url",
                        url,
                        f"{node.get('@type')!r} claims {claim}",
                    )
                )
                break

    for url in sorted(sitemap):
        page = parsed[url]
        if noindex(page):
            continue
        for language in ("en", "de"):
            target_url = page.hreflang.get(language)
            if target_url in (None, url):
                continue
            target = pages.get(target_url)
            if target is not None and noindex(target):
                findings.append(
                    Finding(
                        "indexability-asymmetry",
                        url,
                        f"{language} alternate {target_url} is noindex",
                    )
                )
                break

    targets = {
        urllib.parse.urlunsplit(
            (
                urllib.parse.urlsplit(target).scheme,
                urllib.parse.urlsplit(target).netloc,
                urllib.parse.urlsplit(target).path,
                "",
                "",
            )
        )
        for page in parsed.values()
        for target in page.internal_links
    }
    return Audit(
        findings=tuple(dict.fromkeys(findings)),
        sitemap_urls=len(parsed),
        parsed_pages=len(pages),
        internal_targets=len(targets),
    )


def _without_trailing_slash(url: str) -> str:
    parts = urllib.parse.urlsplit(url)
    return urllib.parse.urlunsplit(
        (parts.scheme, parts.netloc, parts.path.rstrip("/"), parts.query, "")
    )


def _integer(value: object) -> int:
    return value if isinstance(value, int) else 0


def _string(value: object) -> str:
    return value if isinstance(value, str) else ""


def _strings(value: object) -> list[str]:
    return (
        [item for item in value if isinstance(item, str)]
        if isinstance(value, list)
        else []
    )


def _mapping(value: object) -> dict[str, str]:
    return (
        {
            key: item
            for key, item in value.items()
            if isinstance(key, str) and isinstance(item, str)
        }
        if isinstance(value, dict)
        else {}
    )


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--parsed", required=True, type=Path)
    parser.add_argument(
        "--cache",
        action="append",
        default=[],
        metavar="URL_LIST=CACHE_DIR",
        help="read cached counterpart pages without making requests",
    )
    parser.add_argument(
        "--json", action="store_true", help="print machine-readable output"
    )
    args = parser.parse_args()

    parsed = load_parsed(args.parsed)
    cached: dict[str, Page] = {}
    for value in args.cache:
        url_list, separator, directory = value.partition("=")
        if not separator:
            parser.error("--cache expects URL_LIST=CACHE_DIR")
        cached.update(load_cache(Path(url_list), Path(directory)))
    result = audit(parsed, cached)

    if args.json:
        print(
            json.dumps(
                {
                    "findings": [
                        {
                            "kind": finding.kind,
                            "url": finding.url,
                            "detail": finding.detail,
                        }
                        for finding in result.findings
                    ],
                    "sitemap_urls": result.sitemap_urls,
                    "parsed_pages": result.parsed_pages,
                    "internal_targets": result.internal_targets,
                },
                ensure_ascii=False,
                indent=2,
            )
        )
    else:
        for finding in result.findings:
            print(f"{finding.kind}: {finding.url}: {finding.detail}")
        print(
            f"seo-audit: {len(result.findings)} finding(s); "
            f"{result.sitemap_urls} sitemap URLs, {result.parsed_pages} parsed pages, "
            f"{result.internal_targets} unique internal path targets"
        )
    return 1 if result.findings else 0


if __name__ == "__main__":
    sys.exit(main())
