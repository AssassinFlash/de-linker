"""Published catalogue selection through the guest chat wire and the saved answer."""

from __future__ import annotations

import json
from types import SimpleNamespace

import httpx
import pytest
from fastapi.testclient import TestClient
from test_chat import ORIGIN, URL, WP, Json, ask, events, headers
from test_chat import wp as wp

import linker_genie.app as service
from linker_genie.lexicon import Vocabulary


@pytest.fixture
def products(wp: WP, vocabulary: Vocabulary, monkeypatch: pytest.MonkeyPatch) -> WP:
    # Public models from the Store API capture. GW120K-HT is from the restored
    # brand response, with a synthetic ID. The mixed results are in Woo order.
    models = {
        1961: ("SAJ", "CHS2-50K-T6-X"),
        4106: ("SAJ", "CB2-100.3-HV5"),
        1960: ("SAJ", "CHS2-30K-T4-X"),
        6321: ("GoodWe", "GW125/261-ESA-LCN-G10"),
        99901: ("GoodWe", "GW120K-HT"),
        1948: ("GoodWe", "GW100K-ET-G10"),
    }
    wp.rows = [
        {
            **wp.rows[0],
            "product_id": pid,
            "title": brand + " " + model,
            "model": model,
            "brand": brand,
            "url": f"{ORIGIN}/product/{pid}/",
            "sku": "DLK-"
            + brand.upper()
            + "-"
            + model.replace("-", "").replace("/", "").replace(".", ""),
        }
        for pid, (brand, model) in models.items()
    ]
    for product in wp.rows[-2:]:
        product["facts"] = {"device_class": "inverters"}
    wp.manifest["products"] = [
        {
            **wp.manifest["products"][0],
            "product_id": pid,
            "product_revision": str(pid),
            "model": model,
            "brand": brand,
            "published_locale_ids": [pid],
            "locale_product_ids": {"en": pid, "de": pid},
        }
        for pid, (brand, model) in models.items()
    ]
    wp.manifest["documents"][0]["product_ids"] = list(models)
    monkeypatch.setattr(
        service.app.state.runtime,
        "_vocabulary",
        SimpleNamespace(get=lambda _: vocabulary),
    )
    original = WP.__call__

    def handle(server: WP, request: httpx.Request) -> httpx.Response:
        path = request.url.path
        params = request.url.params
        if path.endswith("/get-product/run"):
            server.calls.append(path)
            pid = int(params["input[product_id]"])
            return httpx.Response(
                200, json=next(p for p in server.rows if p["product_id"] == pid)
            )
        if path.endswith("/search-products/run"):
            server.calls.append(path)
            if "input[device_class]" in params:
                assert params["input[device_class]"] == "inverters"
                assert params["input[brand]"] == "goodwe"
                return httpx.Response(
                    200, json={"qualified": [server.rows[4], server.rows[5]]}
                )
            text = params["input[text]"].upper()
            rows = [
                r for r in server.rows if text in r["title"].upper() or text == r["sku"]
            ]
            return httpx.Response(200, json={"qualified": rows})
        return original(server, request)

    monkeypatch.setattr(WP, "__call__", handle)
    return wp


def send(
    wp: WP, query: str, lang: str = "en", *, proxy: bool = False
) -> tuple[str, list[Json]]:
    body = ask(query, str(len(wp.commits)))
    if proxy:
        body["server_context"] = {
            **wp.context,
            "messages": wp.history,
            "publication": wp.manifest,
            "brand_query": query.casefold(),
            "brand_products": {
                "qualified": [
                    r for r in wp.rows if r["brand"].casefold() == query.casefold()
                ]
            },
        }
    result = TestClient(service.app).post(URL, json=body, headers=headers(locale=lang))
    assert "1234.56" not in result.text
    wire = events(result)
    assert wire[-1]["type"] == "finish"
    answer = "".join(e["delta"] for e in wire if e["type"] == "text-delta")
    outputs = [e["output"] for e in wire if e["type"] == "tool-output-available"]
    saved = wp.commits[-1]["assistant"]["parts"]
    assert answer or any(e.get("models") and e.get("rows") for e in outputs)
    assert answer == "".join(p["text"] for p in saved if p["type"] == "text")
    assert outputs == [p["output"] for p in saved if "output" in p]
    return answer, outputs


@pytest.mark.parametrize(
    ("brand", "expected"),
    [("SAJ", [1961, 4106, 1960]), ("goodwe", [6321, 99901, 1948])],
)
@pytest.mark.parametrize("lang", ["de", "en"])
def test_brand_preserves_all_authorized_choices_without_suggesting_a_winner(
    products: WP,
    brand: str,
    expected: list[int],
    lang: str,
) -> None:
    answer, [cards] = send(products, brand, lang, proxy=True)
    assert products.calls == ["/wp-json/linker/v1/genie/commit"]
    assert [r["product_id"] for r in cards["items"]] == expected
    assert all(not r["price_visible"] and r["model"] in answer for r in cards["items"])
    rendered = (answer + json.dumps(cards["follow_ups"])).casefold()
    assert not any(
        term in rendered
        for term in ("start with", "zuerst", "backup", "ersatzstrom", "sts")
    )
    assert ("Welches Modell" if lang == "de" else "Which model") in answer
    assert ("Modelle vergleichen" if lang == "de" else "Compare models") in cards[
        "follow_ups"
    ]


@pytest.mark.parametrize(
    ("query", "pid"),
    [
        ("SAJ chs2-50k-t6-x", 1961),
        ("chs2 30k t4 x", 1960),
        ("sAj CHS2‑50k‑t6‑X?", 1961),
        ("GW125/261-ESA-LCN-G10", 6321),
        ("GoodWe gw100ketg10", 1948),
        ("CB2-100,3-HV5", 4106),
        ("dlk-saj-chs250kt6x", 1961),
    ],
)
def test_bare_identifiers_are_exact_and_override_an_unrelated_product_page(
    products: WP, query: str, pid: int
) -> None:
    products.context["page_context"] = {"type": "product", "product_id": 99901}
    text, [result] = send(products, query)
    assert [r["product_id"] for r in result["items"]] == [pid]
    assert result["items"][0]["model"] in text


@pytest.mark.parametrize("query", ["saj CHS2", "chs2", "SAJ CHS2-Serie"])
def test_exact_family_only_lists_current_members(products: WP, query: str) -> None:
    text, [cards] = send(products, query, "de")
    assert [r["product_id"] for r in cards["items"]] == [1961, 1960]
    assert "CHS2" in text and "CB2" not in text


@pytest.mark.parametrize(
    "query",
    ["SAJ GW100K-ET-G10", "GoodWe CHS2-50K-T6-X", "CHS2-50K-T6-X-BE", "CB2-1003.0-HV5"],
)
def test_a_conflicting_brand_or_variant_never_falls_back_to_the_page(
    products: WP, query: str
) -> None:
    products.context["page_context"] = {"type": "product", "product_id": 99901}
    text, outputs = send(products, query)
    assert not outputs and "model" in text.casefold()
    assert not any(p.endswith("/get-product/run") for p in products.calls)


def test_compact_collision_is_not_won_by_the_first_published_item(products: WP) -> None:
    products.manifest["products"][1]["model"] = "CHS2-50-KT6X"
    text, outputs = send(products, "chs250kt6x")
    assert not outputs and "model" in text.casefold()


@pytest.mark.parametrize("query", ["the second one", "das zweite Modell", "2"])
def test_short_choice_uses_saved_cards_and_not_catalogue_position(
    products: WP, query: str
) -> None:
    send(products, "saj", proxy=True)
    products.rows.reverse()
    _, [selected] = send(products, query)
    assert [item["product_id"] for item in selected["items"]] == [4106]


@pytest.mark.parametrize(
    ("lang", "question"),
    [
        ("en", "Which inverter brands can I compare?"),
        ("de", "Welche Wechselrichtermarken kann ich vergleichen?"),
        ("de", "Welche Marken für Wechselrichter haben Sie?"),
        ("en", "Which inverter brands do you offer?"),
    ],
)
def test_inverter_brand_directory_uses_the_current_visible_scope_only(
    products: WP, monkeypatch: pytest.MonkeyPatch, lang: str, question: str
) -> None:
    vocabulary = Vocabulary(
        device_class={
            1961: "inverters",
            4106: "battery-systems",
            6321: "inverters",
            1948: "inverters",
            1960: "inverters",
            99901: "inverters",
            77: "inverters",
        }
    )
    monkeypatch.setattr(
        service.app.state.runtime,
        "_vocabulary",
        SimpleNamespace(get=lambda _: vocabulary),
    )
    vocabulary.brand_names["ghost"] = "Withdrawn"
    for row, brand in zip(
        products.manifest["products"],
        ["SAJ", "OnlyBattery", "NewBrand", "GoodWe", "NoTranslation", "GoodWe"],
        strict=True,
    ):
        row["brand"] = brand
        if brand == "NoTranslation":
            row["locale_product_ids"].pop(lang)
    answer, tools = send(products, question, lang)
    assert not tools
    assert all(answer.count(s) == 1 for s in ("SAJ", "GoodWe", "NewBrand"))
    assert all(s not in answer for s in ("OnlyBattery", "Withdrawn", "NoTranslation"))
    assert ("Wechselrichter" if lang == "de" else "inverter") in answer
    assert "vs" in answer
    assert not any(p.endswith("/run") for p in products.calls)


@pytest.mark.parametrize(
    "query", ["GoodWe inverters", "GoodWe Wechselrichter", "GoodWe-Wechselrichter"]
)
def test_brand_and_category_are_applied_to_the_same_search(
    products: WP, query: str
) -> None:
    answer, [result] = send(products, query)
    assert [r["product_id"] for r in result["items"]] == [99901, 1948]
    assert "GW125" not in answer


@pytest.mark.parametrize(
    "query",
    [
        "CHS2-50K",
        "saj gw100ketg10",
        "DLK-SAJ-UNKNOWN",
        "SAJ CHS2-50K-T6-X vs GW120K-HT-UNKNOWN",
    ],
)
def test_unknown_or_incomplete_model_is_never_a_page_or_exact_choice(
    products: WP, query: str
) -> None:
    products.context["page_context"] = {"type": "product", "product_id": 99901}
    text, outputs = send(products, query)
    assert not outputs and "model" in text.casefold()


def test_series_alias_uses_the_store_and_the_permitted_subset(products: WP) -> None:
    text, [result] = send(products, "GoodWe ESA series")
    assert [r["product_id"] for r in result["items"]] == [6321]
    assert "GW125/261-ESA-LCN-G10" in text


def test_category_drops_unknown_or_conflicting_candidates(products: WP) -> None:
    products.rows[4]["facts"] = {"device_class": "unknown"}
    products.rows[5]["facts"] = {"device_class": "inverters"}
    _, [result] = send(products, "GoodWe inverters")
    assert [r["product_id"] for r in result["items"]] == [1948]


def test_a_directory_answer_does_not_leave_an_older_comparison_selected(
    products: WP,
) -> None:
    send(products, "saj", proxy=True)
    send(products, "Which inverter brands can I compare?")
    text, outputs = send(products, "Compare models")
    assert not outputs and "two" in text


def test_no_directory_claim_when_the_word_list_is_offline(
    products: WP, monkeypatch: pytest.MonkeyPatch
) -> None:
    from linker_genie.storeapi import VocabularyError

    def unavailable(_permission: object) -> None:
        raise VocabularyError("offline")

    monkeypatch.setattr(
        service.app.state.runtime, "_vocabulary", SimpleNamespace(get=unavailable)
    )
    answer, outputs = send(products, "Which inverter brands can I compare?")
    assert "couldn’t verify" in answer and "SAJ" not in answer and not outputs


@pytest.mark.parametrize(
    "query,expected",
    [
        ("What is the AC output of GoodWe GW120K-HT?", 99901),
        ("Wie hoch ist die Nennleistung von GW125/261-ESA-LCN-G10?", 6321),
        ("What is the capacity of CB2-100.3-HV5?", 4106),
        ("What is the AC output of GoodWe GW120K-HT+?", None),
        ("What is the AC output of GW120K-HT-XX?", None),
        ("Welche Nennleistung hat SAJ GW120K-HT?", None),
        ("What is the AC output of the GoodWe inverter?", None),
        ("Welche Nennleistung hat der GoodWe Wechselrichter?", None),
        ("Welche Nennleistung hat der GoodWe-Wechselrichter?", None),
        ("Welche Nennleistung hat der GOODWE‑Wechselrichter?", None),
        ("Welche Nennleistung hat der GoodWeWechselrichter?", None),
        ("What is the AC output of the GoodWe/inverter?", None),
        ("What is the AC output of the GoodWe–inverter?", None),
        ("What is the AC output of the GoodWe inverter on this page?", None),
        ("What is the AC output of the SAJ-inverter?", 1960),
        ("What is the AC output of GoodWe GW120K-HT-PRO?", None),
        ("What is the AC output of the Huawei inverter?", None),
        ("What is the AC output of this SAJ model?", 1960),
        ("What is the AC output of GW120K-HT and CHS2-50K-T6-X?", None),
    ],
)
def test_named_question_uses_the_public_identity_for_both_reads(
    products: WP, query: str, expected: int | None
) -> None:
    products.context["page_context"] = {"type": "product", "product_id": 1960}
    answer, tools = send(products, query)
    if expected is None:
        assert not tools and "model" in answer.casefold()
        assert not any(path.endswith("/get-product/run") for path in products.calls)
        return
    assert tools[0]["items"][0]["product_id"] == expected
    parts = products.commits[-1]["assistant"]["parts"]
    assert parts[-1]["input"]["product_ids"] == [expected]
