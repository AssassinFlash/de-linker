"""The URL/SEO audit distinguishes real page-type defects from empty schema."""

from __future__ import annotations

import importlib.util
import sys
from dataclasses import replace
from pathlib import Path
from types import ModuleType
from typing import Any

CHECKS = Path(__file__).resolve().parents[2] / "checks"


def load_audit() -> ModuleType:
    sys.path.insert(0, str(CHECKS))
    spec = importlib.util.spec_from_file_location("seo_audit", CHECKS / "seo-audit.py")
    assert spec is not None and spec.loader is not None
    module = importlib.util.module_from_spec(spec)
    sys.modules[spec.name] = module
    spec.loader.exec_module(module)
    return module


audit_module = load_audit()


def page(
    url: str,
    *,
    robots: tuple[str, ...] = ("index", "follow"),
    hreflang: dict[str, str] | None = None,
    jsonld: tuple[object, ...] | None = None,
) -> Any:
    return audit_module.Page(
        url=url,
        status=200,
        final=url,
        robots=robots,
        hreflang=hreflang or {"en": url, "de": url, "x-default": url},
        canonical=(url,),
        jsonld=({"@graph": [{"@type": "WebPage", "url": url}]},)
        if jsonld is None
        else jsonld,
        internal_links=(),
    )


def test_unlisted_reference_is_not_a_dead_link_until_a_public_page_links_it() -> None:
    source = page("https://de-linker.com/guide/")
    target = "https://de-linker.com/product/engineering-reference/"
    reference = replace(page(target), status=404)
    cache = {target: reference}
    assert not audit_module.audit({source.url: source}, cache).findings

    linked = replace(
        source,
        internal_links=(target + "#specs", target, "https://de-linker.com/unknown/"),
    )
    findings = audit_module.audit({source.url: linked}, cache).findings
    assert [(item.kind, item.url, item.detail) for item in findings] == [
        ("internal-link-status", source.url, f"{target} answered 404")
    ]
    indexed = audit_module.audit({target: reference}, {})
    assert [item.kind for item in indexed.findings] == ["sitemap-status"]


def test_broken_link_belongs_to_the_page_that_served_the_html() -> None:
    current = "https://de-linker.com/guide/"
    old = "https://de-linker.com/previous/"
    target = "https://de-linker.com/guide/retired/"
    source = replace(page(current), internal_links=("retired/#one",))
    alias = replace(source, url=old)
    result = audit_module.audit(
        {old: alias, current: source}, {target: replace(page(target), status=410)}
    )
    assert [i.url for i in result.findings if i.kind == "sitemap-final"] == [old]
    assert [i.url for i in result.findings if i.kind == "internal-link-status"] == [
        current
    ]


def test_noindex_and_unclassified_pages_do_not_require_schema() -> None:
    noindex_category = page(
        "https://de-linker.com/de/kategorie/systemauslegung/",
        robots=("follow", "noindex"),
    )
    ordinary_page = page("https://de-linker.com/privacy-policy/")

    result = audit_module.audit(
        {
            noindex_category.url: noindex_category,
            ordinary_page.url: ordinary_page,
        },
        {},
    )

    assert all(item.kind != "structured-data" for item in result.findings)


def test_the_indexable_library_requires_catalog_and_faq() -> None:
    library = page("https://de-linker.com/de/faq-dokumente/")

    result = audit_module.audit({library.url: library}, {})

    assert [(item.kind, item.url, item.detail) for item in result.findings] == [
        (
            "structured-data",
            library.url,
            "missing required type(s): BreadcrumbList, CollectionPage, DataCatalog, FAQPage",
        )
    ]


def test_the_indexable_category_requires_collection_and_breadcrumb() -> None:
    category = page("https://de-linker.com/category/monitoring-energy-management/")

    result = audit_module.audit({category.url: category}, {})

    assert len(result.findings) == 1
    assert result.findings[0].detail == (
        "missing required type(s): BreadcrumbList, CollectionPage"
    )


def test_a_doubled_language_jsonld_url_is_a_self_url_defect() -> None:
    blog = page(
        "https://de-linker.com/de/blog/",
        jsonld=(
            {
                "@context": "https://schema.org",
                "@type": ["CollectionPage", "WebPage"],
                "url": "https://de-linker.com/de/de/blog/",
            },
        ),
    )

    result = audit_module.audit({blog.url: blog}, {})

    assert [
        (item.kind, item.detail)
        for item in result.findings
        if item.kind == "jsonld-self-url"
    ] == [
        (
            "jsonld-self-url",
            "['CollectionPage', 'WebPage'] claims https://de-linker.com/de/de/blog/",
        )
    ]


def test_a_retired_alias_is_not_judged_by_the_canonical_page_schema() -> None:
    alias_url = (
        "https://de-linker.com/product-category/residential-storage/res-accessories/"
    )
    final_url = "https://de-linker.com/product-category/accessories/"
    alias = audit_module.Page(
        url=alias_url,
        status=200,
        final=final_url,
        robots=("index", "follow"),
        hreflang={"en": final_url},
        canonical=(final_url,),
        jsonld=(
            {
                "@type": "CollectionPage",
                "url": final_url,
            },
        ),
        internal_links=(),
    )

    result = audit_module.audit({}, {alias_url: alias})

    assert result.findings == ()


def test_hreflang_indexability_is_symmetric() -> None:
    german = page(
        "https://de-linker.com/de/danke/",
        hreflang={
            "en": "https://de-linker.com/thank-you/",
            "de": "https://de-linker.com/de/danke/",
            "x-default": "https://de-linker.com/thank-you/",
        },
    )
    english = page(
        "https://de-linker.com/thank-you/",
        robots=("follow", "noindex"),
        hreflang={
            "en": "https://de-linker.com/thank-you/",
            "de": "https://de-linker.com/de/danke/",
            "x-default": "https://de-linker.com/thank-you/",
        },
    )

    result = audit_module.audit({german.url: german}, {english.url: english})

    assert [
        (item.kind, item.url, item.detail)
        for item in result.findings
        if item.kind == "indexability-asymmetry"
    ] == [
        (
            "indexability-asymmetry",
            german.url,
            "en alternate https://de-linker.com/thank-you/ is noindex",
        )
    ]


def test_rendered_metadata_duplicates_and_bounds() -> None:
    from dataclasses import replace

    url = "https://de-linker.com/product/example/"
    fields = audit_module.parse_html(
        url,
        "<title>A &amp; B</title><meta name='description' content='Check the manufacturer’s documents'>",
    )
    assert fields["title"] == "A & B"
    graph = (
        {"@graph": [{"@type": ["ItemPage", "WebPage"]}, {"@type": "BreadcrumbList"}]},
    )
    product = replace(
        page(url, jsonld=graph), title="x" * 66, description=fields["description"]
    )
    other = replace(
        page(url + "other/", jsonld=graph), title=product.title, description="x" * 158
    )
    result = audit_module.audit({url: product, other.url: other}, {})
    kinds = [item.kind for item in result.findings]
    assert kinds.count("duplicate-title") == 1
    assert kinds.count("title-length") == 2
    assert kinds.count("description-length") == 1
    assert kinds.count("description-boilerplate") == 1


def test_product_pages_require_item_page_and_breadcrumbs() -> None:
    for path in ("/product/model/", "/de/produkt/modell/"):
        assert audit_module.required_types("https://de-linker.com" + path) == {
            "ItemPage",
            "BreadcrumbList",
        }


def test_graph_and_organization_scope() -> None:
    for path, expected in (
        ("/", []),
        ("/de/", []),
        ("/privacy-policy/", ["jsonld-duplicate-org"]),
    ):
        url = "https://de-linker.com" + path
        document = page(url, jsonld=({"@graph": [{"@type": ["Organization"]}]},))
        assert [
            f.kind for f in audit_module.audit({url: document}, {}).findings
        ] == expected
    invalid: tuple[tuple[object, ...], ...] = (
        (),
        ({"@type": "WebPage"},),
        ({"@graph": []}, {"@graph": []}),
    )
    for blocks in invalid:
        document = page(url, jsonld=blocks)
        assert [f.kind for f in audit_module.audit({url: document}, {}).findings] == [
            "jsonld-graph"
        ]


def test_localized_journal_and_faq_hubs_require_breadcrumbs() -> None:
    for path in ("/blog/", "/de/blog/", "/faq-download/", "/de/faq-dokumente/"):
        url = "https://de-linker.com" + path
        nodes = [{"@type": "CollectionPage", "url": url}]
        if "faq" in path:
            nodes.extend([{"@type": "FAQPage"}, {"@type": "DataCatalog"}])
        hub = page(url, jsonld=({"@graph": nodes},))
        assert [
            item.detail for item in audit_module.audit({url: hub}, {}).findings
        ] == ["missing required type(s): BreadcrumbList"]
        nodes.append({"@type": "BreadcrumbList"})
        assert audit_module.audit({url: hub}, {}).findings == ()


def test_archive_and_compare_require_current_items_and_only_first_page_faq() -> None:
    types = audit_module.required_types
    base = "https://de-linker.com"
    assert types(base + "/de/marke/goodwe/") == {
        "CollectionPage",
        "BreadcrumbList",
        "ItemList",
        "FAQPage",
    }
    assert types(base + "/brand/goodwe/page/2/") == {
        "CollectionPage",
        "BreadcrumbList",
        "ItemList",
    }
    assert types(base + "/compare-products/") == {
        "WebPage",
        "BreadcrumbList",
        "ItemList",
    }
    assert types(base + "/de/loesung/grossspeicher/") == {
        "WebPage",
        "Service",
        "BreadcrumbList",
        "FAQPage",
    }


def test_rendered_labels_preserve_the_legacy_redirect_address() -> None:
    fields = audit_module.parse_html(
        "https://de-linker.com/", '<a href="/design-canvas/">Design&nbsp;Canvas</a>'
    )
    assert fields["retired_labels"] == ["Design\xa0Canvas"]


def test_engineering_hubs_require_the_visible_page_graph() -> None:
    base = "https://de-linker.com"
    types = audit_module.required_types
    for path in ("/solution-configurator/", "/de/loesungskonfigurator/"):
        assert types(base + path) == {"WebPage", "Service", "BreadcrumbList"}
    for root in ("/eu-grid-compliance/", "/de/eu-netzkonformitaet/"):
        assert types(base + root) == {
            "CollectionPage",
            "ItemList",
            "FAQPage",
            "BreadcrumbList",
        }
        url = base + root + "zerez-id-nelev/"
        assert types(url) == {"TechArticle", "FAQPage", "BreadcrumbList"}
        node = {"@type": "TechArticle", "url": url}
        assert audit_module.page_nodes({"@graph": [node]}) == [node]
    for root in (
        "/inverter-battery-compatibility/",
        "/de/wechselrichter-speicher-kompatibilitaet/",
    ):
        for brand in ("goodwe", "saj", "pylontech"):
            assert types(base + root + brand + "/") == {
                "WebPage",
                "ItemList",
                "FAQPage",
                "BreadcrumbList",
            }


def test_bilingual_expert_profile_schema() -> None:
    for path in ("/about/chester-john/", "/de/ueber-uns/chester-john/"):
        url = "https://de-linker.com" + path
        node = {"@type": "ProfilePage", "url": url}
        assert audit_module.required_types(url) == {
            "ProfilePage",
            "Person",
            "BreadcrumbList",
        }
        assert audit_module.page_nodes(node) == [node]


def test_heading_tag_mismatch_is_reported() -> None:
    url = "https://de-linker.com/guide/"
    fields = audit_module.parse_html(
        url, "<script><h2>ignored</h3></script><h2 class='x'>Title</h3>"
    )
    assert fields["heading_mismatches"] == ["<h2>...</h3>"]
    unclosed = audit_module.parse_html(url, "<h2>Title<p>body</p>")
    assert unclosed["heading_mismatches"] == ["<h2> unclosed"]
    stray = audit_module.parse_html(url, "<p>body</p></h3>")
    assert stray["heading_mismatches"] == ["</h3>"]
    result = audit_module.audit(
        {url: replace(page(url), heading_mismatches=("<h2>...</h3>",))}, {}
    )
    assert [
        (item.kind, item.url, item.detail)
        for item in result.findings
        if item.kind == "heading-tag-mismatch"
    ] == [("heading-tag-mismatch", url, "<h2>...</h3>")]


def test_raw_css_leak_is_reported() -> None:
    url = "https://de-linker.com/guide/"
    fields = audit_module.parse_html(url, "<p>.card { color: red; }</p>")
    assert fields["raw_css_leaks"] == [".card { color: red; }"]
    multiline = audit_module.parse_html(
        url,
        "<p>.grid:has(.card) {\n  display: grid;\n  gap: 12px;\n}</p>",
    )
    leak = ".grid:has(.card) { display: grid; gap: 12px; }"
    assert multiline["raw_css_leaks"] == [leak]
    result = audit_module.audit(
        {url: replace(page(url), raw_css_leaks=tuple(fields["raw_css_leaks"]))}, {}
    )
    assert [
        (item.kind, item.url, item.detail)
        for item in result.findings
        if item.kind == "raw-css-leak"
    ] == [("raw-css-leak", url, ".card { color: red; }")]


def test_rendered_blacklist_terms_and_legal_exemption() -> None:
    url = "https://de-linker.com/guide/"
    fields = audit_module.parse_html(
        url,
        "<p>Silent Lazy-Load · Veo 3.1 · Silkscreen-Locked</p>"
        "<img alt='RGBA cutout wholesale Großhändler'>",
    )
    assert fields["blacklist_terms"] == [
        "Großhändler",
        "RGBA cutout",
        "Silent Lazy-Load",
        "Silkscreen-Locked",
        "Veo 3.1",
        "wholesale",
    ]
    terms = tuple(fields["blacklist_terms"])
    result = audit_module.audit({url: replace(page(url), blacklist_terms=terms)}, {})
    assert [
        (item.kind, item.url, item.detail)
        for item in result.findings
        if item.kind == "rendered-blacklist-term"
    ] == [("rendered-blacklist-term", url, ", ".join(terms))]
    for slug in sorted(audit_module.LEGAL_SLUGS):
        legal = audit_module.parse_html(
            f"https://de-linker.com/{slug}/", "<p>wholesale Großhandel</p>"
        )
        assert legal["blacklist_terms"] == []
    banned_legal = audit_module.parse_html(
        "https://de-linker.com/imprint/", "<p>Silent Lazy-Load</p>"
    )
    assert banned_legal["blacklist_terms"] == ["Silent Lazy-Load"]


def test_closed_wholesale_compounds_and_exchange_phrases() -> None:
    url = "https://de-linker.com/guide/"
    compound = audit_module.parse_html(url, "<p>Nettogroßhandelspreise</p>")
    assert compound["blacklist_terms"] == ["großhandelspreise"]
    for text in (
        "SMARD recorded 573 hours with negative wholesale prices",
        "SMARD zählte 573 Stunden mit negativen Großhandelspreisen",
        "EPEX Spot day-ahead wholesale spreads",
    ):
        fields = audit_module.parse_html(url, f"<p>{text}</p>")
        assert fields["blacklist_terms"] == []
