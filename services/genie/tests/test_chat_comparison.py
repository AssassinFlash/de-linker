"""Real chat comparisons must represent the selected columns without inferring a pairing."""

from __future__ import annotations

import json

import httpx
import pytest
from fastapi.testclient import TestClient
from test_chat import URL, WP, Json, ask, events, headers
from test_chat import wp as wp
from test_chat_selection import products as products
from test_chat_selection import send

import linker_genie.app as service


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


@pytest.mark.parametrize(
    "lang,question",
    [
        ("en", "Compare these two models."),
        ("en", "Can you compare the selected products?"),
        ("de", "Bitte diese beiden Modelle vergleichen."),
        ("de", "Vergleichen Sie diese beiden Modelle."),
        ("en", "What's the difference between these two?"),
        ("de", "Was ist der Unterschied zwischen den beiden Geräten?"),
    ],
)
def test_current_columns_drive_the_comparison_and_next_choice(
    products: WP, comparison: Json, lang: str, question: str
) -> None:
    products.context["comparison_ids"] = [1960, 1961]
    text, [table] = send(products, question, lang)
    assert text == ""
    assert "compare 1960,1961" in products.calls
    assert [p["product_id"] for p in table["models"]] == [1960, 1961]
    assert products.commits[-1]["user"]["parts"][0]["text"] == question
    assert table["follow_ups"] == [
        "Technikteam fragen" if lang == "de" else "Ask an engineer"
    ]
    _, [choice] = send(
        products, "das zweite Modell" if lang == "de" else "the second one", lang
    )
    assert [p["product_id"] for p in choice["items"]] == [1961]


def test_new_selection_overrides_an_earlier_brand_but_not_explicit_models(
    products: WP, comparison: Json
) -> None:
    send(products, "goodwe", proxy=True)
    products.context["comparison_ids"] = [1960, 1961, 4106]
    _, [table] = send(products, "Compare these systems")
    assert [p["product_id"] for p in table["models"]] == [1960, 1961, 4106]
    products.context["comparison_ids"] = [1961, 1960]
    _, [table] = send(products, "Compare models")
    assert [p["product_id"] for p in table["models"]] == [1961, 1960]
    _, [table] = send(products, "Compare CHS2-30K-T4-X and CHS2-50K-T6-X")
    assert [p["product_id"] for p in table["models"]] == [1960, 1961]


@pytest.mark.parametrize(
    "ids",
    [
        [],
        [1960],
        [1960, 1960],
        [1960, 888],
        ["1960", 1961],
        [1961, 1960, 4106, 6321, 1948],
    ],
)
def test_cleared_or_invalid_columns_never_reuse_previous_products(
    products: WP, comparison: Json, ids: list[object]
) -> None:
    send(products, "goodwe", proxy=True)
    products.context["comparison_ids"] = ids
    text, tools = send(products, "Compare models")
    assert "two" in text and not tools
    assert not any(c.startswith("compare ") for c in products.calls)


def test_two_requested_from_three_does_not_guess_a_subset(
    products: WP, comparison: Json
) -> None:
    products.context["comparison_ids"] = [1960, 1961, 4106]
    text, tools = send(products, "Vergleichen Sie diese beiden Modelle.", "de")
    assert "Modelle" in text and not tools
    assert not any(c.startswith("compare ") for c in products.calls)


def test_comparison_requires_every_column_to_be_published_in_the_answer_language(
    products: WP, comparison: Json
) -> None:
    products.context["comparison_ids"] = [1960, 1961]
    products.manifest["products"][0]["locale_product_ids"]["de"] = 888
    text, tools = send(products, "Modelle vergleichen", "de")
    assert "Modelle" in text and not tools
    assert not any(c.startswith("compare ") for c in products.calls)


def test_private_comparison_keeps_all_four_columns_in_order(
    products: WP, comparison: Json
) -> None:
    body = ask("Compare these four products")
    ids = [1960, 1961, 4106, 6321]
    body["server_context"] = {
        "page_context": {"type": "other", "title": "Compare products"},
        "comparison_ids": ids,
        "messages": [],
        "publication": products.manifest,
    }
    frames = events(TestClient(service.app).post(URL, headers=headers(), json=body))
    assert frames[-1]["type"] == "finish"
    assert "compare 1960,1961,4106,6321" in products.calls
    assert not any(path.endswith("/context") for path in products.calls)
    [table] = [e["output"] for e in frames if e["type"] == "tool-output-available"]
    assert [p["product_id"] for p in table["models"]] == ids
