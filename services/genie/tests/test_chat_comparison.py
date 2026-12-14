"""Real chat comparisons must represent the selected columns without inferring a pairing."""

from __future__ import annotations

import json

import httpx
import pytest
from test_chat import WP, Json
from test_chat import wp as wp
from test_chat_selection import products as products
from test_chat_selection import send


@pytest.fixture
def comparison(products: WP, monkeypatch: pytest.MonkeyPatch) -> Json:
    # Woo sends titles and IDs, in contrast to get-product with its model field.
    table: Json = {
        "products": [
            {k: row[k] for k in ("product_id", "title", "url")} for row in products.rows
        ],
        "rows": [
            {
                "field": "application",
                "label": "Anwendung",
                "values": {"1961": "commercial", "4106": "commercial", "1960": "home"},
            },
            {
                "field": "ac_power_kw",
                "label": "AC",
                "values": {"1961": 50, "4106": "unknown", "1960": 30},
            },
            {"field": "usable_kwh", "label": "Energie", "values": {"4106": 90.2}},
            {
                "field": "kwh_range",
                "label": "Bereich",
                "values": {"1960": {"min": 57.3, "max": 100.3}},
            },
            {
                "field": "device_class",
                "label": "Kategorie",
                "values": {"4106": "battery-systems", "1960": "inverters"},
            },
        ],
    }
    original = WP.__call__

    def handle(server: WP, request: httpx.Request) -> httpx.Response:
        if request.url.path.endswith("/compare-products/run"):
            ids = [
                int(v)
                for k, v in request.url.params.items()
                if k.startswith("input[product_ids]")
            ]
            server.calls.append("compare " + ",".join(map(str, ids)))
            columns = [p for p in reversed(table["products"]) if p["product_id"] in ids]
            return httpx.Response(200, json={**table, "products": columns})
        return original(server, request)

    monkeypatch.setattr(WP, "__call__", handle)
    return table


@pytest.mark.parametrize(
    "question", ["Diese Systeme vergleichen", "Modelle vergleichen"]
)
def test_only_the_selected_columns_keep_woo_values_localized(
    products: WP,
    comparison: Json,
    question: str,
) -> None:
    send(products, "saj", "de", proxy=True)
    text, [table] = send(products, question, "de")
    names = [m["model"] for m in table["models"]]
    assert names == [p["model"] for p in products.rows[:3]]
    # The table already supplies the linked headings in this exact order.
    assert text == ""
    assert all(m["canonical_url"] for m in table["models"])
    rows = {
        row["parameter"]: [row["values"][c] for c in names] for row in table["rows"]
    }
    assert rows["Anwendung"] == ["Gewerbe", "Gewerbe", "Wohngebäude"]
    assert rows["AC"] == ["50", "—", "30"]
    assert rows["Energie"] == ["—", "90,2", "—"]
    assert rows["Bereich"] == ["—", "—", "57,3–100,3"]
    assert rows["Kategorie"] == ["—", "Batteriesysteme", "Wechselrichter"]
    assert not any(p.endswith("/check-compatibility/run") for p in products.calls)


@pytest.mark.parametrize(
    "failure", ["none", "partial", "no_rows", "unknown", "link", "duplicate"]
)
def test_unusable_comparison_gives_an_action_instead_of_empty_headers(
    products: WP,
    comparison: Json,
    failure: str,
) -> None:
    send(products, "SAJ", proxy=True)
    if failure == "none":
        comparison["products"] = []
    elif failure == "partial":
        comparison["products"].pop(0)
    elif failure == "no_rows":
        comparison["rows"] = []
    elif failure == "unknown":
        comparison["rows"] = [
            {
                "field": "application",
                "label": "Application",
                "values": {"1961": "unknown"},
            }
        ]
    elif failure == "link":
        comparison["products"][0]["url"] = "https://elsewhere.test/invalid/"
    else:
        comparison["products"].append(comparison["products"][0])
    text, results = send(products, "Compare these systems")
    assert "for ." not in text and "model" in text.casefold()
    assert not any(row.get("models") or row.get("rows") for row in results)
    assert "elsewhere" not in json.dumps(results) and "elsewhere" not in text
    assert not any(p.endswith("/check-compatibility/run") for p in products.calls)


@pytest.mark.parametrize(
    ("question", "lang"),
    [
        ("Compare CHS2-30K-T4-X and SAJ chs2-50k-t6-x", "en"),
        ("SAJ CHS2-30K-T4-X vs. CHS2-50K-T6-X", "de"),
    ],
)
def test_named_models_precede_a_previous_mixed_list(
    products: WP, comparison: Json, question: str, lang: str
) -> None:
    send(products, "goodwe", lang, proxy=True)
    _, [result] = send(products, question, lang)
    assert [p["product_id"] for p in result["models"]] == [1960, 1961]
    assert "compare 1960,1961" in products.calls


def test_comparison_without_a_pair_asks_for_model_numbers(products: WP) -> None:
    text, tools = send(products, "Compare models")
    assert "two" in text and not tools
