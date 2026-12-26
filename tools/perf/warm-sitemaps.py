"""Warm the HTML and public document sitemaps and verify LiteSpeed cache hits."""

from __future__ import annotations

import argparse
import json
import os
import re
import tempfile
import time
from collections.abc import Iterable
from concurrent.futures import ThreadPoolExecutor
from functools import partial
from html.parser import HTMLParser
from pathlib import Path
from urllib.error import HTTPError
from urllib.parse import urljoin, urlsplit
from urllib.request import Request, urlopen
from xml.etree.ElementTree import fromstring

SITEMAPS = ("page", "product", "product_cat", "product_brand", "category", "post")
PDF_SITEMAP = "pdf"
TOOLKIT_PATH = "/downloads/engineering-toolkit/"
TOOLKIT_CSVS = (
    TOOLKIT_PATH + "linker-load-profile-template-15min-en.csv",
    TOOLKIT_PATH + "linker-vorlage-lastgang-15min-de.csv",
)
CONTACT = ("/contact/", "/de/kontakt/")
DYNAMIC_QUERIES = tuple(path + "?intent=project" for path in CONTACT)
DYNAMIC = (
    "/proforma-request/",
    "/de/proforma-anfrage/",
    "/cart/",
    "/de/loesungsentwurf/",
)
RETIRED = {"/solution-draft/": "/cart/", "/de/solution-draft/": "/de/loesungsentwurf/"}
TAXONOMY_PATH = r"(?!(?:page|seite)(?:/|$))[^/?]+(?:/(?!(?:page|seite)(?:/|$))[^/?]+)*"
ARCHIVE = (
    rf"/(?:products|de/produkte|product-category/{TAXONOMY_PATH}"
    rf"|de/produkt-kategorie/{TAXONOMY_PATH}"
    r"|brand/[^/?]+|de/marke/[^/?]+|blog|de/blog"
    rf"|category/{TAXONOMY_PATH}|de/kategorie/{TAXONOMY_PATH})"
)
ARCHIVE_PAGE = re.compile(ARCHIVE + r"/(?:page|seite)/(?:[2-9]|[1-9][0-9]+)/")
MAX_DISCOVERED = 30


class Pagination(HTMLParser):
    def __init__(self, url: str) -> None:
        super().__init__()
        self.url = url
        self.links: set[str] = set()

    def handle_starttag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
        values = dict(attrs)
        if tag != "a" and not (
            tag == "link" and "next" in (values.get("rel") or "").lower().split()
        ):
            return
        href = values.get("href")
        if not href:
            return
        url = urljoin(self.url, href)
        target = urlsplit(url)
        if (
            urlsplit(self.url)[:2] == target[:2]
            and not target.query
            and not target.fragment
            and ARCHIVE_PAGE.fullmatch(target.path)
        ):
            self.links.add(url)


def get(url: str, *, read_body: bool = False) -> tuple[dict[str, str | int], bytes]:
    request = Request(
        url,
        headers={
            "User-Agent": (
                "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 "
                "(KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36"
            )
        },
    )
    try:
        response = urlopen(request, timeout=45)
    except HTTPError as error:
        response = error
    with response:
        body: bytes
        if read_body:
            body = response.read()
        else:
            while response.read(64 * 1024):
                pass
            body = b""
        return {
            "url": response.geturl(),
            "status": response.status,
            "cache": response.headers.get("X-LiteSpeed-Cache", ""),
            "server_policy": response.headers.get("X-LiteSpeed-Cache-Control", ""),
            "browser_policy": response.headers.get("Cache-Control", ""),
        }, body


def sitemap_links(url: str, kind: str) -> list[str]:
    result, body = get(url, read_body=True)
    if result["status"] != 200 or result["url"] != url:
        raise ValueError(f"Invalid sitemap response for {url}: {result}")
    links: list[str] = []
    for node in fromstring(body).findall(f"{{*}}{kind}/{{*}}loc"):
        text = node.text
        if text:
            links.append(text.strip())
    return links


def _is_archive(path: str) -> bool:
    return (
        re.fullmatch(ARCHIVE + "/", path) is not None
        or ARCHIVE_PAGE.fullmatch(path) is not None
    )


def write_report(path: Path, report: dict[str, object]) -> None:
    """Write the report atomically so a failed run never leaves half-written JSON."""
    path.parent.mkdir(parents=True, exist_ok=True)
    handle = tempfile.NamedTemporaryFile(
        "w", dir=path.parent, delete=False, encoding="utf-8"
    )
    temp = Path(handle.name)
    try:
        with handle:
            handle.write(json.dumps(report, indent=2))
        os.replace(temp, path)
    except BaseException:
        temp.unlink(missing_ok=True)
        raise


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--site", default="https://de-linker.com")
    parser.add_argument("--output", type=Path, required=True)
    parser.add_argument(
        "--discover-pagination", action=argparse.BooleanOptionalAction, default=True
    )
    parser.add_argument(
        "--verify-hits", action=argparse.BooleanOptionalAction, default=True
    )
    parser.add_argument("--workers", type=int, default=4)
    parser.add_argument("--delay-ms", type=int, default=0)
    parser.add_argument(
        "--pdf-limit",
        type=int,
        default=24,
        help="OEM PDF sample size; 0 warms all PDFs",
    )
    args = parser.parse_args()
    if args.workers < 1 or args.delay_ms < 0:
        parser.error("--workers must be positive and --delay-ms must be nonnegative")
    site = args.site.rstrip("/")
    if args.pdf_limit < 0:
        parser.error("--pdf-limit must be nonnegative")
    index = sitemap_links(f"{site}/sitemaps.xml", "sitemap")
    expected = {f"{site}/{name}-sitemap1.xml" for name in (*SITEMAPS, PDF_SITEMAP)}
    if set(index) != expected or len(index) != len(expected):
        raise ValueError("Expected the six HTML sitemaps and the public PDF sitemap")
    maps: dict[str, list[str]] = {}
    for name in SITEMAPS:
        maps[name] = sitemap_links(f"{site}/{name}-sitemap1.xml", "url")
    if not all(maps.values()):
        raise ValueError("Empty HTML sitemap")
    pdf_map = f"{site}/{PDF_SITEMAP}-sitemap1.xml"
    pdfs = sitemap_links(pdf_map, "url")
    for url in pdfs:
        parsed = urlsplit(url)
        if (
            parsed[:2] != urlsplit(site)[:2]
            or not parsed.path.lower().endswith(".pdf")
            or parsed.query
            or parsed.fragment
        ):
            raise ValueError(f"Invalid PDF sitemap location: {url}")
    toolkit = [url for url in pdfs if url.startswith(site + TOOLKIT_PATH)]
    if len(set(toolkit)) != 12 or len(pdfs) != len(set(pdfs)):
        raise ValueError("Expected twelve toolkit PDFs and unique PDF locations")
    oem = [url for url in pdfs if not url.startswith(site + TOOLKIT_PATH)]
    pdf_limit: int = args.pdf_limit
    oem_sample = oem[:pdf_limit] if pdf_limit else oem
    documents = toolkit + [site + path for path in TOOLKIT_CSVS] + oem_sample
    public = dict.fromkeys(url for urls in maps.values() for url in urls)
    public.update(dict.fromkeys(site + path for path in CONTACT))
    if any(urlsplit(url)[:2] != urlsplit(site)[:2] for url in public):
        raise ValueError("Sitemap contains a URL outside the target site")
    private = [site + path for path in (*DYNAMIC, *DYNAMIC_QUERIES)]
    redirects = {site + path: site + target for path, target in RETIRED.items()}
    for url in (*private, *redirects):
        public.pop(url, None)
    urls = list(public) + list(private) + list(redirects) + [pdf_map] + documents

    def request(
        url: str,
        *,
        discover: bool = False,
    ) -> tuple[dict[str, str | int], set[str]]:
        path = urlsplit(url).path
        archive = False
        if discover and args.discover_pagination:
            archive = _is_archive(path)
        if args.delay_ms:
            time.sleep(args.delay_ms / 1000)
        result, body = get(url, read_body=archive)
        links: set[str] = set()
        if archive and result["status"] == 200 and result["url"] == url:
            pagination = Pagination(url)
            pagination.feed(body.decode("utf-8"))
            links = pagination.links
        return result, links

    first: dict[str, dict[str, str | int]] = {}
    with ThreadPoolExecutor(max_workers=args.workers) as pool:
        batch = urls.copy()
        remaining = MAX_DISCOVERED
        while batch:
            discovered: set[str] = set()
            warm = pool.map(partial(request, discover=True), batch)
            for url, (result, links) in zip(batch, warm, strict=True):
                first[url] = result
                discovered.update(links)
            batch = sorted(discovered.difference(public))[:remaining]
            public.update(dict.fromkeys(batch))
            urls.extend(batch)
            remaining -= len(batch)
        if args.verify_hits:
            second = {
                url: result
                for url, (result, _) in zip(urls, pool.map(request, urls), strict=True)
            }
        else:
            second = first

    failed: list[str] = []
    for url, result in second.items():
        destination = redirects.get(url, url)
        attempts = (first[url], result)
        ok = all(
            read["status"] == 200 and read["url"] == destination for read in attempts
        )
        if url in public or url in documents or url == pdf_map:
            if args.verify_hits:
                ok = ok and result["cache"] == "hit"
        elif args.verify_hits or url in private:
            ok = ok and all(
                read["cache"] != "hit"
                and "no-cache" in str(read["server_policy"])
                and "no-cache" in str(read["browser_policy"])
                for read in attempts
            )
        if not ok:
            failed.append(url)

    def reads(group: Iterable[str]) -> dict[str, dict[str, dict[str, str | int]]]:
        return {url: {"first": first[url], "second": second[url]} for url in group}

    public_reads = reads(public)
    dynamic_reads = reads(private)
    retired_reads = reads(redirects)
    report: dict[str, object] = {
        "sitemaps": {**maps, PDF_SITEMAP: pdfs},
        "pdf_sitemap": reads([pdf_map])[pdf_map],
        "documents": reads(documents),
        "public": public_reads,
        "dynamic": dynamic_reads,
        "retired": retired_reads,
        "failed": failed,
    }
    write_report(args.output, report)
    for name, entries in maps.items():
        print(f"{name}: {len(entries)} URLs")
    print(
        f"{len(public_reads)} public cache reads; {len(dynamic_reads)} dynamic routes; {len(retired_reads)} retired drafts; {len(failed)} failures"
    )
    print(f"{len(documents)} public PDF/CSV cache reads")
    if failed:
        raise SystemExit(1)


if __name__ == "__main__":
    main()
