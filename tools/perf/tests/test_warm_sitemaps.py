"""Public pages must return a warm hit, private routes must retain their own URL and policy."""

from __future__ import annotations

import json
import runpy
import sys
from collections.abc import Mapping, Sequence
from pathlib import Path
from typing import Any
from urllib.parse import urlsplit

import pytest

SITE = "https://linker.test"
BATTERY_SYSTEMS = "/product-category/commercial-storage/battery-systems/"
BATTERY_SYSTEMS_DE = "/de/produkt-kategorie/gewerbespeicher/batteriesysteme/"
HTML_PATHS = (
    "/products/",
    "/de/produkte/",
    "/product-category/inverters/",
    BATTERY_SYSTEMS,
    BATTERY_SYSTEMS_DE,
    "/brand/goodwe/",
    "/de/marke/goodwe/",
    "/blog/",
    "/de/blog/",
    "/contact/",
    "/category/news/",
    "/de/kategorie/news/",
)
ARCHIVE_LINKS = {
    "/products/": "/products/page/2/",
    "/de/produkte/": "/de/produkte/seite/2/",
    "/de/blog/": "/de/blog/seite/2/",
    BATTERY_SYSTEMS: BATTERY_SYSTEMS + "page/2/",
    BATTERY_SYSTEMS_DE: BATTERY_SYSTEMS_DE + "seite/2/",
}


def run_warmer(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
    *,
    bad_route: str | None = None,
    discover: bool = True,
    verify_hits: bool = True,
    extra_links: Sequence[str] = (),
    pdf_limit: int = 24,
    omit_pdf_map: bool = False,
    archive_links: Mapping[str, str] | None = None,
) -> tuple[dict[str, Any], list[str]]:
    main = runpy.run_path(str(Path(__file__).parents[1] / "warm-sitemaps.py"))["main"]
    report = tmp_path / "warm.json"
    requests: list[str] = []
    private: set[str] = {
        "/contact/?intent=project",
        "/de/kontakt/?intent=project",
        *main.__globals__["DYNAMIC"],
    }
    targets: dict[str, str] = main.__globals__["RETIRED"]
    links_by_archive: dict[str, str] = dict(ARCHIVE_LINKS)
    if archive_links:
        links_by_archive.update(archive_links)

    def get(
        url: str,
        *,
        read_body: bool = False,
    ) -> tuple[dict[str, str | int], bytes]:
        requests.append(url)
        assert url.startswith(SITE + "/")
        route = url.removeprefix(SITE)
        target = targets.get(route, route)
        cached = route not in private and route not in targets
        if route == bad_route:
            if route == "/de/solution-draft/":
                target = "/cart/"
            else:
                cached = not cached
        result: dict[str, str | int] = {
            "status": 200,
            "url": SITE + target,
            "cache": "hit" if cached else "",
            "server_policy": "" if cached else "no-cache",
            "browser_policy": "" if cached else "no-cache, private",
        }
        body = ""
        if read_body and route == "/sitemaps.xml":
            names: list[str] = list(main.__globals__["SITEMAPS"])
            if not omit_pdf_map:
                names.append("pdf")
            entries: list[str] = []
            for name in names:
                loc = f"{SITE}/{name}-sitemap1.xml"
                entries.append(f"<sitemap><loc>{loc}</loc></sitemap>")
            body = "<sitemapindex>" + "".join(entries) + "</sitemapindex>"
        elif read_body and route == "/pdf-sitemap1.xml":
            paths = [
                f"/downloads/engineering-toolkit/file-{index}.pdf"
                for index in range(12)
            ]
            paths += ["/uploads/a.pdf", "/uploads/b.pdf"]
            entries = [f"<url><loc>{SITE}{path}</loc></url>" for path in paths]
            body = "<urlset>" + "".join(entries) + "</urlset>"
        elif read_body and urlsplit(url).path.endswith(".xml"):
            entries = [f"<url><loc>{SITE}{path}</loc></url>" for path in HTML_PATHS]
            body = "<urlset>" + "".join(entries) + "</urlset>"
        elif read_body and route == "/blog/":
            body = '<a href="/blog/page/2/">2</a>'
            body += "".join(f'<a href="{href}">Page</a>' for href in extra_links)
        elif read_body and route == "/blog/page/2/":
            body = '<link rel="next" href="/blog/page/3/">'
            body += '<a href="https://other.test/blog/page/4/">4</a>'
            body += '<a href="/blog/page/4/?sort=recent">Sorted archive</a>'
            body += '<a href="/arbitrary/page/2/">Other</a>'
        elif read_body and route == "/blog/page/3/":
            body = '<a href="/blog/page/10/">10</a>'
        elif read_body and route in links_by_archive:
            body = f'<a href="{links_by_archive[route]}">2</a>'
        return result, body.encode()

    args = ["warm", "--pdf-limit", str(pdf_limit), "--site", SITE]
    args += ["--workers", "1", "--output", str(report)]
    if not discover:
        args.append("--no-discover-pagination")
    if not verify_hits:
        args.append("--no-verify-hits")
    monkeypatch.setitem(main.__globals__, "get", get)
    monkeypatch.setattr(sys, "argv", args)
    if bad_route:
        with pytest.raises(SystemExit):
            main()
    else:
        main()
    parsed: dict[str, Any] = json.loads(report.read_text(encoding="utf-8"))
    return parsed, requests


def test_warm_archive_and_contact_policy(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    report, requests = run_warmer(tmp_path, monkeypatch)
    for path in (
        "/products/page/2/",
        "/de/produkte/seite/2/",
        "/blog/page/2/",
        "/de/blog/seite/2/",
        "/blog/page/3/",
        "/blog/page/10/",
        "/contact/",
        "/de/kontakt/",
    ):
        assert report["public"][SITE + path]["second"]["cache"] == "hit"
        assert requests.count(SITE + path) == 2
    for path in (
        "/brand/goodwe/page/2/",
        "/de/marke/goodwe/seite/2/",
        "/product-category/inverters/page/2/",
        "/products/page/3/",
        "/category/news/page/2/",
        "/de/kategorie/news/seite/2/",
    ):
        assert SITE + path not in requests
        assert SITE + path not in report["public"]
    for path in ("/contact/?intent=project", "/de/kontakt/?intent=project"):
        assert report["dynamic"][SITE + path]["second"]["server_policy"] == "no-cache"
    assert SITE + "/arbitrary/page/2/" not in requests
    assert SITE + "/blog/page/4/?sort=recent" not in requests
    assert "https://other.test/blog/page/4/" not in requests
    assert report["failed"] == []

    archive_links = {
        "/product-category/inverters/": "/product-category/inverters/page/2/",
        "/brand/goodwe/": "/brand/goodwe/page/2/",
        "/de/marke/goodwe/": "/de/marke/goodwe/seite/2/",
        "/category/news/": "/category/news/page/2/",
        "/de/kategorie/news/": "/de/kategorie/news/seite/2/",
    }
    dynamic_dir = tmp_path / "dynamic"
    dynamic_dir.mkdir()
    dynamic_report, dynamic_requests = run_warmer(
        dynamic_dir, monkeypatch, archive_links=archive_links
    )
    for path in archive_links.values():
        assert dynamic_report["public"][SITE + path]["second"]["cache"] == "hit"
        assert dynamic_requests.count(SITE + path) == 2
    assert dynamic_report["failed"] == []


def test_nested_taxonomy_pagination(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    report, requests = run_warmer(tmp_path, monkeypatch)
    for path in (BATTERY_SYSTEMS, BATTERY_SYSTEMS_DE):
        assert report["public"][SITE + path]["second"]["cache"] == "hit"
    for path in (BATTERY_SYSTEMS + "page/2/", BATTERY_SYSTEMS_DE + "seite/2/"):
        assert report["public"][SITE + path]["second"]["cache"] == "hit"
        assert requests.count(SITE + path) == 2
    assert report["failed"] == []


@pytest.mark.parametrize("discover,expected", [(True, 30), (False, 0)])
def test_discovery_limit_and_opt_out(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
    discover: bool,
    expected: int,
) -> None:
    links = [f"/blog/page/{i}/" for i in range(3, 50)]
    report, _ = run_warmer(tmp_path, monkeypatch, discover=discover, extra_links=links)
    seeded = {
        url
        for name, urls in report["sitemaps"].items()
        if name != "pdf"
        for url in urls
    }
    seeded |= {SITE + "/contact/", SITE + "/de/kontakt/"}
    discovered = set(report["public"]) - seeded
    assert len(discovered) == expected


def test_no_verify_hits_warms_in_a_single_pass(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    report, requests = run_warmer(tmp_path, monkeypatch, verify_hits=False)
    for url in report["public"]:
        assert requests.count(url) == 1
    for url in report["documents"]:
        assert requests.count(url) == 1
    products = report["public"][SITE + "/products/"]
    assert products["first"] == products["second"]
    assert report["failed"] == []


@pytest.mark.parametrize(
    "route",
    ["/de/solution-draft/", "/contact/", "/de/kontakt/?intent=project"],
)
def test_reports_a_wrong_destination_or_cache_policy(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
    route: str,
) -> None:
    report, _ = run_warmer(tmp_path, monkeypatch, bad_route=route)
    assert report["failed"] == [SITE + route]


@pytest.mark.parametrize(
    "route",
    ["/de/solution-draft/", "/contact/?intent=project"],
)
def test_no_verify_hits_still_reports_a_wrong_destination_or_policy(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
    route: str,
) -> None:
    report, _ = run_warmer(tmp_path, monkeypatch, bad_route=route, verify_hits=False)
    assert report["failed"] == [SITE + route]


@pytest.mark.parametrize("limit,expected", [(1, 15), (0, 16)])
def test_document_cache_covers_both_editions_and_oem_sample(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
    limit: int,
    expected: int,
) -> None:
    report, requests = run_warmer(tmp_path, monkeypatch, pdf_limit=limit)
    assert len(report["sitemaps"]) == 7
    assert len(report["documents"]) == expected
    assert all(row["second"]["cache"] == "hit" for row in report["documents"].values())
    assert len([url for url in report["documents"] if url.endswith(".csv")]) == 2
    assert requests.count(SITE + "/uploads/a.pdf") == 2
    assert report["pdf_sitemap"]["second"]["cache"] == "hit"


def test_index_must_include_pdf_sitemap(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    with pytest.raises(ValueError, match="public PDF sitemap"):
        run_warmer(tmp_path, monkeypatch, omit_pdf_map=True)
