"""Genie v2 public wire, private callbacks and real SDK without paid requests."""

from __future__ import annotations

import base64
import hmac
import json
import sqlite3
import time
from collections.abc import Iterator, MutableMapping
from pathlib import Path
from typing import Any

import httpx
import httpx2
import pytest
from fastapi.testclient import TestClient
from test_publication import authority, manifest
from test_publication import path as path

import linker_genie.app as service
from linker_genie.abilities import AbilityClient
from linker_genie.log import TurnLog

URL = "/api/genie/chat"
ORIGIN = "https://de-linker.com"
SECRET = "chat-test-secret" * 2
Json = dict[str, Any]


def b64(data: bytes) -> str:
    return base64.urlsafe_b64encode(data).decode().rstrip("=")


def headers(**changes: Any) -> dict[str, str]:
    now = int(time.time())
    signed = {
        "conv_id": 42,
        "uid": 0,
        "sees_prices": False,
        "locale": "en",
        "scope": "genie:chat",
        "iat": now,
        "exp": now + 600,
        "subject": "a" * 64,
        "jti": "b" * 32,
        **changes,
    }
    body = b64(json.dumps(signed).encode())
    sig = b64(hmac.digest(SECRET.encode(), body.encode(), "sha256"))
    return {
        "Origin": ORIGIN,
        "X-Linker-Chat-Cap": f"{body}.{sig}",
        "X-Linker-Service-Token": "shell-test-token",
    }


def ask(text: str, identifier: str = "abc") -> Json:
    return {
        "id": "42",
        "trigger": "submit-message",
        "messages": [
            {
                "id": identifier,
                "role": "user",
                "parts": [{"type": "text", "text": text}],
            }
        ],
    }


def events(response: httpx2.Response) -> list[Json]:
    assert response.status_code == 200
    assert response.headers["content-type"].startswith("text/event-stream")
    assert response.headers["x-vercel-ai-ui-message-stream"] == "v1"
    assert response.headers["x-accel-buffering"] == "no"
    assert "no-store" in response.headers["cache-control"]
    lines = response.text.rstrip().split("\n\n")
    assert lines[-1] == "data: [DONE]"
    return [json.loads(line.removeprefix("data: ")) for line in lines[:-1]]


class WP:
    def __init__(self) -> None:
        self.manifest = manifest()
        self.manifest["documents"][0]["url"] = ORIGIN + "/saj.pdf"
        self.calls: list[str] = []
        self.history: list[Json] = []
        self.commits: list[Json] = []
        self.context: Json = {
            "user_context": "",
            "draft": [],
            "page_context": {},
            "readings": [],
        }
        self.rows: list[Json] = []
        for pid in [1, 2]:
            self.rows.append(
                {
                    "product_id": pid,
                    "sku": f"sku-{pid}",
                    "title": f"SAJ MODEL-{pid}",
                    "brand": "SAJ",
                    "model": f"MODEL-{pid}",
                    "url": f"{ORIGIN}/product/{pid}/",
                    "image_url": f"{ORIGIN}/i-{pid}.png",
                    "datasheet_url": f"{ORIGIN}/saj.pdf",
                    "facts": {"ac_power_kw": 50, "usable_kwh": 215},
                    "commerce": {
                        "price_visible": True,
                        "price": "1234.56",
                        "price_line": "1234.56 EUR",
                        "in_stock": True,
                        "rfq_only": False,
                    },
                }
            )

    def __call__(self, request: httpx.Request) -> httpx.Response:
        path = request.url.path
        self.calls.append(path)
        if path.startswith("/wp-json/linker/v1/genie/"):
            assert request.headers["X-Linker-Service-Token"] == "shell-test-token"
            assert "X-Linker-Chat-Cap" in request.headers
            assert "X-Linker-User-Context" not in request.headers
            if path.endswith("/context"):
                return httpx.Response(
                    200,
                    json={
                        **self.context,
                        "messages": self.history,
                        "publication": self.manifest,
                    },
                )
            assert path.endswith("/commit")
            body = json.loads(request.content)
            assert body["source_revision"] == self.manifest["source_revision"]
            self.commits.append(body)
            self.history.extend((body["user"], body["assistant"]))
            return httpx.Response(200, json={"ok": True})
        assert "X-Linker-Service-Token" not in request.headers
        assert "X-Linker-Chat-Cap" not in request.headers
        if path.endswith("/inquiry-status/run"):
            assert (
                not request.url.params
                and request.headers["X-Linker-User-Context"] == "private-user"
            )
            return httpx.Response(
                200,
                json={
                    "inquiries": [
                        {"number": "A-987", "status_label": "Inquiry received"},
                        {
                            "number": "A-988",
                            "status": "quotation-issued",
                            "status_label": "Quotation in preparation",
                        },
                        {
                            "number": "A-989",
                            "status": "quotation-issued",
                            "status_label": "Quotation issued",
                            "quotation_number": "DLK-QT-2026-0001-R2",
                            "total": "238.00",
                        },
                        {
                            "number": "A-990",
                            "status": "quotation-issued",
                            "status_label": "Quotation expired",
                            "quotation_number": "DLK-QT-2026-0002",
                            "quotation_expired": True,
                        },
                    ]
                },
            )
        if path.endswith("/search-products/run"):
            assert request.url.params["input[brand]"] == "saj"
            return httpx.Response(200, json={"qualified": self.rows})
        if path.endswith("/compare-products/run"):
            assert request.url.params["input[product_ids][0]"] == "1"
            assert "X-Linker-User-Context" not in request.headers
            return httpx.Response(
                200,
                json={
                    "products": self.rows,
                    "rows": [
                        {
                            "field": "ac_power_kw",
                            "label": "AC",
                            "values": {"1": "50 kW", "2": "50 kW"},
                        }
                    ],
                },
            )
        if path.endswith("/check-compatibility/run"):
            return httpx.Response(
                200, json={"verdict": "unknown", "conditions": [], "documents": []}
            )
        if path.endswith("/get-product/run"):
            return httpx.Response(
                200, json=self.rows[int(request.url.params["input[product_id]"]) - 1]
            )
        raise AssertionError(path)


@pytest.fixture
def wp(monkeypatch: pytest.MonkeyPatch, tmp_path: Path) -> Iterator[WP]:
    server = WP()
    monkeypatch.setenv("LINKER_GENIE_CHAT_SECRET", SECRET)
    monkeypatch.setenv("GENIE_CHAT_ORIGIN", ORIGIN)
    monkeypatch.setattr(service.app.state, "chat_jev", None, raising=False)

    def unavailable_model() -> None:
        pytest.fail("test attempted a real provider call")

    monkeypatch.setattr("linker_genie.chat.build_model", unavailable_model)
    log = TurnLog(tmp_path / "turns.sqlite")
    auth = authority(server.manifest)
    transport = httpx.MockTransport(server)
    callbacks = httpx.Client(base_url=ORIGIN, transport=transport)
    client = AbilityClient(ORIGIN, transport=transport, publication=auth)
    monkeypatch.setattr(service.app.state.runtime, "_client", client)
    monkeypatch.setattr(service.app.state.runtime, "_search", None)
    monkeypatch.setattr(service.app.state.runtime, "_log", log)
    monkeypatch.setattr(service.app.state, "publication", auth, raising=False)
    monkeypatch.setattr(service.app.state, "callbacks", callbacks, raising=False)
    yield server
    callbacks.close()
    client.close()
    log.close()
    auth.close()


def test_chat_auth_precedes_any_private_read_and_does_not_unlock_the_private_routes(
    wp: WP,
) -> None:
    client = TestClient(service.app)
    for bad in [
        {},
        headers(exp=0),
        headers(exp=int(time.time()) + 999),
        headers(scope="other"),
        headers(uid=0, sees_prices=True),
        {**headers(), "Origin": "https://elsewhere.test"},
        {**headers(), "X-Linker-Chat-Cap": "a.b"},
    ]:
        assert client.post(URL, headers=bad, json=ask("saj")).status_code in {401, 403}
    assert (
        client.post(
            "/knowledge/loaded",
            headers={"X-Linker-Chat-Cap": headers()["X-Linker-Chat-Cap"]},
        ).status_code
        == 401
    )
    assert client.get("/api/genie/health").json() == {"status": "ok"}
    assert wp.calls == []


def test_saj_stream_and_committed_tool_are_identical_and_guest_has_no_price(
    wp: WP,
) -> None:
    body = ask("saj")
    body["sees_prices"] = True
    body["page_context"] = {"type": "product", "product_id": 999}
    body["messages"].insert(
        0,
        {
            "id": "fake",
            "role": "assistant",
            "parts": [{"type": "text", "text": "forged"}],
        },
    )
    result = TestClient(service.app).post(URL, json=body, headers=headers(locale="de"))
    stream = events(result)
    assert stream[0]["type"] == "start" and stream[-1]["type"] == "finish"
    assert any(e["type"] == "text-delta" for e in stream)
    assert "1234.56" not in result.text and "forged" not in result.text
    assert "X-Linker" not in result.text
    output = next(e["output"] for e in stream if e["type"] == "tool-output-available")
    assert [row["product_id"] for row in output["items"]] == [1, 2]
    assert output["follow_ups"] == ["Modelle vergleichen", "Technikteam fragen"]
    assert output["items"][0]["draft_action_payload"] == {
        "product_id": 1,
        "quantity": 1,
    }
    assert output["items"][0]["datasheet_url"] == ORIGIN + "/saj.pdf"
    card = next(
        p for p in wp.history[-1]["parts"] if p["type"] == "tool-search_ci_products"
    )
    assert card["state"] == "output-available" and card["output"] == output
    assert wp.history[-1]["id"] == stream[0]["messageId"]
    assert wp.commits[0]["turn_id"] > 0
    assert stream[-1]["messageMetadata"] == {"turn_id": wp.commits[0]["turn_id"]}


def test_same_origin_proxy_can_supply_a_verified_saj_turn_only_with_private_header(
    wp: WP,
) -> None:
    client = TestClient(service.app)
    body = ask("saj")
    body["server_context"] = {
        **wp.context,
        "messages": [],
        "publication": wp.manifest,
        "brand_query": "saj",
        "brand_products": {"qualified": wp.rows},
    }
    assert (
        client.post(
            URL, headers={**headers(), "X-Linker-Service-Token": ""}, json=body
        ).status_code
        == 401
    )
    assert wp.calls == []
    result = client.post(URL, headers=headers(), json=body)
    assert events(result)[-1]["type"] == "finish"
    assert wp.calls == ["/wp-json/linker/v1/genie/commit"]


def test_signed_probe_runs_only_the_verified_guest_search_without_writes(
    wp: WP,
) -> None:
    client = TestClient(service.app)
    body = ask("saj")
    cap = headers(scope="genie:probe", conv_id=0, exp=int(time.time()) + 45)
    body["server_context"] = {
        **wp.context,
        "messages": [],
        "publication": wp.manifest,
        "brand_query": "saj",
        "brand_products": {"qualified": wp.rows},
    }
    assert events(client.post(URL, json=body, headers=cap))[-1]["type"] == "finish"
    assert wp.calls == [] and wp.commits == []
    assert client.post(URL, json=ask("other"), headers=cap).status_code == 403
    body["messages"].insert(0, {"role": "assistant", "id": "wrong", "parts": []})
    assert client.post(URL, json=body, headers=cap).status_code == 403


def test_backup_uses_committed_products_persists_old_cards_and_cites_a_real_page(
    wp: WP, path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    from linker_genie.knowledge import KnowledgeSearch
    from linker_genie.retrieval import DocumentIndex

    client = TestClient(service.app)
    assert (
        events(client.post(URL, json=ask("saj"), headers=headers()))[-1]["type"]
        == "finish"
    )
    original = json.dumps(wp.history)
    index = DocumentIndex(path, encoder=None)
    search = KnowledgeSearch(lambda: index, service.app.state.publication)
    monkeypatch.setattr(service.app.state, "chat_search", search, raising=False)
    try:
        follow = ask("Built-in backup", "follow")
        stream = events(client.post(URL, json=follow, headers=headers()))
        assert stream[-1]["type"] == "finish"
        compare, docs = [
            e["output"] for e in stream if e["type"] == "tool-output-available"
        ]
        assert [m["product_id"] for m in compare["models"]] == [1, 2]
        assert compare["rows"][0]["values"] == {"MODEL-1": "50 kW", "MODEL-2": "50 kW"}
        assert docs["citations"][0]["page_url"].startswith(ORIGIN + "/saj.pdf#page=")
        assert json.dumps(wp.history[:2]) == original
    finally:
        index.close()


def test_model_stream_gets_trusted_tool_history_and_filters_hidden_outputs(
    wp: WP, monkeypatch: pytest.MonkeyPatch
) -> None:
    from collections.abc import AsyncIterator

    from pydantic_ai.messages import ModelMessage, ToolReturnPart
    from pydantic_ai.models.function import AgentInfo, DeltaThinkingPart, FunctionModel

    client = TestClient(service.app)
    wp.context["user_context"] = "private-user-context"
    signed = headers(uid=7, sees_prices=True)
    first = client.post(URL, json=ask("saj"), headers=signed)
    assert "1234.56" in first.text
    observed = []

    async def respond(
        messages: list[ModelMessage], info: AgentInfo
    ) -> AsyncIterator[Any]:
        assert len(info.function_tools) == 6
        assert "1234.56" not in repr(messages) and "private-user-context" not in repr(
            messages
        )
        assert any(
            isinstance(p, ToolReturnPart) and "MODEL-1" in str(p.content)
            for m in messages
            for p in m.parts
        )
        observed.append(1)
        yield {0: DeltaThinkingPart(content="hidden reasoning")}
        yield "First sentence. "
        yield "Second sentence."

    monkeypatch.setattr(
        service.app.state,
        "chat_model",
        FunctionModel(stream_function=respond),
        raising=False,
    )
    next_turn = client.post(
        URL, json=ask("Why these options?", "follow"), headers=signed
    )
    stream = events(next_turn)
    assert stream[-1]["type"] == "finish" and observed == [1]
    assert "hidden reasoning" not in next_turn.text
    assert (
        "".join(e["delta"] for e in stream if e["type"] == "text-delta")
        == "First sentence. Second sentence."
    )


def test_model_tool_results_use_sdk7_and_never_send_private_prices_back_to_the_model(
    wp: WP, monkeypatch: pytest.MonkeyPatch
) -> None:
    from collections.abc import AsyncIterator

    from pydantic_ai.messages import ModelMessage, ToolReturnPart
    from pydantic_ai.models.function import AgentInfo, DeltaToolCall, FunctionModel

    wp.context["user_context"] = "server-only"
    replies = []

    async def respond(
        messages: list[ModelMessage], info: AgentInfo
    ) -> AsyncIterator[Any]:
        tools = [p for m in messages for p in m.parts if isinstance(p, ToolReturnPart)]
        if not tools:
            yield {
                0: DeltaToolCall(
                    name="search_ci_products",
                    json_args='{"query":"saj"}',
                    tool_call_id="call-abc",
                )
            }
            return
        assert "1234.56" not in repr(tools)
        replies.append(1)
        yield "The listed models are suitable for comparison. "
        yield "I have sent your inquiry. "
        yield "The price is 1234.56 EUR. "
        yield "[More](https://de-linker.com/commercial-energy-storage/) "
        yield "[More](https://foreign.test/ad)"

    monkeypatch.setattr(
        service.app.state,
        "chat_model",
        FunctionModel(stream_function=respond),
        raising=False,
    )
    response = TestClient(service.app).post(
        URL,
        json=ask("What systems might work?"),
        headers=headers(uid=7, sees_prices=True),
    )
    stream = events(response)
    assert stream[-1]["type"] == "finish" and replies == [1]
    card = next(e["output"] for e in stream if e["type"] == "tool-output-available")
    assert card["items"][0]["price"] == "1234.56"
    answer = "".join(e["delta"] for e in stream if e["type"] == "text-delta")
    assert "listed models" in answer
    assert all(
        token not in answer
        for token in ("1234.56", "foreign.test", "sent", "commercial-energy-storage")
    )


def test_commit_failure_never_streams_a_success_or_the_private_error(
    wp: WP,
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
    caplog: pytest.LogCaptureFixture,
) -> None:
    wp.context["user_context"] = "private"

    def fail(request: httpx.Request) -> httpx.Response:
        return (
            httpx.Response(
                503, json={"message": "private-error", "code": "private-error"}
            )
            if request.url.path.endswith("/commit")
            else wp(request)
        )

    with httpx.Client(base_url=ORIGIN, transport=httpx.MockTransport(fail)) as callback:
        monkeypatch.setattr(service.app.state, "callbacks", callback)
        result = TestClient(service.app).post(URL, json=ask("saj"), headers=headers())
    assert events(result)[-1]["type"] == "error"
    assert (
        "route=commit status=503 code=other" in caplog.text
        and "private-error" not in caplog.text
    )
    assert "private-error" not in result.text and 'finish"' not in result.text
    with sqlite3.connect(tmp_path / "turns.sqlite") as db:
        assert db.execute("SELECT COUNT(*) FROM turn_starts").fetchone() == (0,)
        times = json.loads(db.execute("SELECT timing FROM turns").fetchone()[0])
        assert "context" in times and "total" not in times


def test_inquiry_status_is_a_read_only_signed_ability_not_a_handoff(wp: WP) -> None:
    wp.context["user_context"] = "private-user"
    result = TestClient(service.app).post(
        URL, json=ask("Where is my inquiry?"), headers=headers(uid=15)
    )
    assert any(
        e["type"] == "text-delta" and "A-987" in e["delta"] for e in events(result)
    )
    assert (
        "private-user" not in result.text and "tool-output-available" not in result.text
    )


@pytest.mark.parametrize(
    ("locale", "issued", "pending"),
    [
        ("en", "Quotation issued", "Quotation in preparation"),
        ("de", "Angebot ausgestellt", "Angebot in Vorbereitung"),
    ],
)
def test_inquiry_status_follows_the_issued_number_without_disclosing_amounts(
    wp: WP, locale: str, issued: str, pending: str
) -> None:
    wp.context["user_context"] = "private-user"
    response = TestClient(service.app).post(
        URL,
        json=ask(
            "Wo steht meine Anfrage?" if locale == "de" else "Where is my inquiry?"
        ),
        headers=headers(uid=15, locale=locale),
    )
    answer = "".join(e["delta"] for e in events(response) if e["type"] == "text-delta")
    assert f"#A-988 · {pending}" in answer
    assert f"#A-989 · {issued}" in answer
    expired = "Angebot abgelaufen" if locale == "de" else "Quotation expired"
    assert f"#A-990 · {expired}" in answer
    assert "238.00" not in response.text


def test_csv_stays_local_and_confirmed_quantity_survives_the_stream(
    wp: WP, monkeypatch: pytest.MonkeyPatch
) -> None:
    from linker_genie.lexicon import Entry, Vocabulary, normalize

    words = Vocabulary()
    words.add(
        normalize("MODEL-1"), Entry("model", "MODEL-1", "MODEL-1", frozenset([1]))
    )

    class Catalog:
        def get(self, permission: Any) -> Vocabulary:
            return words

    monkeypatch.setattr(service.app.state.runtime, "_vocabulary", Catalog())
    monkeypatch.setattr(service.app.state.runtime, "vision", lambda: None)
    body = ask("Check these parts")
    raw = base64.b64encode(b"Model,Quantity\nMODEL-1,3\n").decode()
    body["messages"][0]["parts"].append(
        {
            "type": "file",
            "mediaType": "text/csv",
            "filename": "list.csv",
            "url": "data:text/csv;base64," + raw,
        }
    )
    reply = TestClient(service.app).post(URL, headers=headers(), json=body)
    stream = events(reply)
    output = next(e["output"] for e in stream if e["type"] == "tool-output-available")
    assert output["items"][0]["quantity"] == 3
    assert output["items"][0]["draft_action_payload"] == {
        "product_id": 1,
        "quantity": 3,
    }
    assert raw not in reply.text and raw not in json.dumps(wp.commits)
    assert wp.commits[0]["readings"][0]["kind"] == "list"
    assert "list.csv" in wp.history[0]["parts"][0]["text"]


def test_authorized_contact_is_an_offer_only_and_draft_request_keeps_its_type(
    wp: WP,
) -> None:
    client = TestClient(service.app)
    wp.context["draft"] = [{"product_id": 1, "quantity": 2}]
    for i, (question, kind) in enumerate(
        [("Ask an engineer", "handoff"), ("Submit my inquiry", "inquiry")]
    ):
        result = client.post(URL, json=ask(question, str(i)), headers=headers())
        stream = events(result)
        assert any(
            e["type"] == "tool-output-available" and e["output"]["kind"] == kind
            for e in stream
        )
        assert all(call.endswith(("/context", "/commit")) for call in wp.calls)


def test_rejects_remote_file_urls_before_private_lookup(wp: WP) -> None:
    body = ask("check")
    body["messages"][0]["parts"].append(
        {
            "type": "file",
            "mediaType": "image/jpeg",
            "url": "https://foreign.test/image.jpg",
        }
    )
    assert (
        TestClient(service.app).post(URL, json=body, headers=headers()).status_code
        == 422
    )
    assert wp.calls == []


def test_probe_endpoint_fails_closed_without_an_index(
    wp: WP, monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    monkeypatch.setattr(service.app.state.runtime, "_link", tmp_path / "missing.sqlite")
    result = TestClient(service.app).get("/genie/health/rag")
    assert result.status_code == 503
    assert str(tmp_path) not in result.text


def test_exact_model_resolves_its_published_id_without_a_brand_guess(wp: WP) -> None:
    body = ask("MODEL-2")
    stream = events(TestClient(service.app).post(URL, headers=headers(), json=body))
    card = next(e["output"] for e in stream if e["type"] == "tool-output-available")
    assert [row["product_id"] for row in card["items"]] == [2]
    assert any(path.endswith("/get-product/run") for path in wp.calls)


@pytest.mark.parametrize("change", ["revoked", "catalogue", "unavailable"])
def test_inline_price_is_reauthorized_before_it_reaches_the_stream(
    wp: WP, monkeypatch: pytest.MonkeyPatch, tmp_path: Path, change: str
) -> None:
    body = ask("saj")
    body["server_context"] = {
        **wp.context,
        "user_context": "verified",
        "publication": wp.manifest,
        "brand_query": "saj",
        "brand_products": {"qualified": wp.rows},
    }

    def expire(request: httpx.Request) -> httpx.Response:
        if request.url.path.endswith("/commit"):
            return httpx.Response(403)
        if change == "revoked":
            return httpx.Response(403)
        if change == "unavailable":
            return httpx.Response(503)
        return httpx.Response(
            200, json={"publication": {**wp.manifest, "source_revision": "a" * 64}}
        )

    with httpx.Client(base_url=ORIGIN, transport=httpx.MockTransport(expire)) as client:
        monkeypatch.setattr(service.app.state, "callbacks", client)
        reply = TestClient(service.app).post(
            URL, headers=headers(uid=7, sees_prices=True), json=body
        )
    assert events(reply)[-1]["type"] == "error"
    assert "1234.56" not in reply.text
    assert not any(e["type"] == "tool-output-available" for e in events(reply))
    with sqlite3.connect(tmp_path / "turns.sqlite") as db:
        assert db.execute("select count(*) from turns").fetchone() == (0,)


def test_current_approval_is_required_even_if_a_tool_returns_old_price_fields(
    wp: WP,
) -> None:
    wp.context["user_context"] = "verified"
    wp.rows[0]["commerce"]["price_reason"] = "restricted"
    stream = events(
        TestClient(service.app).post(
            URL, headers=headers(uid=3, sees_prices=True), json=ask("saj")
        )
    )
    card = next(e["output"] for e in stream if e["type"] == "tool-output-available")
    assert not card["items"][0]["price_visible"] and "price" not in card["items"][0]
    assert (
        card["items"][1]["price_visible"]
        and card["items"][1]["price_line"] == "1234.56 EUR"
    )


@pytest.mark.parametrize("prefilled", [False, True])
def test_publication_revocation_stops_the_tool_before_any_guest_receipt(
    wp: WP, monkeypatch: pytest.MonkeyPatch, tmp_path: Path, prefilled: bool
) -> None:
    body = ask("saj")
    if prefilled:
        body["server_context"] = {
            **wp.context,
            "messages": [],
            "publication": wp.manifest,
            "brand_query": "saj",
            "brand_products": {"qualified": wp.rows},
        }
    revoked = authority(wp.manifest, valid=False)
    monkeypatch.setattr(service.app.state, "publication", revoked)
    try:
        result = TestClient(service.app).post(URL, headers=headers(), json=body)
        assert "MODEL-1" not in result.text
        assert "/product/1/" not in result.text and "/saj.pdf" not in result.text
        assert events(result)[-1]["type"] == "error"
        assert wp.commits == []
    finally:
        revoked.close()
    with sqlite3.connect(tmp_path / "turns.sqlite") as db:
        assert db.execute("SELECT COUNT(*) FROM turn_starts").fetchone() == (1,)


def test_stream_releases_a_real_link_before_waiting_for_the_private_commit(
    wp: WP,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    import asyncio
    from threading import Event

    delivered = Event()
    committed = Event()
    body = ask("saj")
    body["server_context"] = {
        **wp.context,
        "messages": [],
        "publication": wp.manifest,
        "brand_query": "saj",
        "brand_products": {"qualified": wp.rows},
    }

    async def receive() -> Json:
        return {
            "type": "http.request",
            "body": json.dumps(body).encode(),
            "more_body": False,
        }

    async def send(event: MutableMapping[str, Any]) -> None:
        for line in event.get("body", b"").decode().splitlines():
            if not line.startswith("data: {"):
                continue
            data = json.loads(line.removeprefix("data: "))
            if data["type"] == "text-delta" and "/product/1/" in data["delta"]:
                assert not committed.is_set()
                delivered.set()
            if data["type"] == "finish":
                assert committed.is_set()

    def wait_for_text(request: httpx.Request) -> httpx.Response:
        assert delivered.wait(1.0)
        result = wp(request)
        committed.set()
        return result

    with httpx.Client(
        base_url=ORIGIN, transport=httpx.MockTransport(wait_for_text)
    ) as callback:
        monkeypatch.setattr(service.app.state, "callbacks", callback)
        signed = {**headers(), "Content-Type": "application/json"}
        scope: Json = {
            "type": "http",
            "asgi": {"spec_version": "2.4"},
            "method": "POST",
            "path": URL,
            "query_string": b"",
            "headers": [(k.lower().encode(), v.encode()) for k, v in signed.items()],
        }
        asyncio.run(service.app(scope, receive, send))
        assert committed.is_set() and delivered.is_set()


def test_unavailable_index_keeps_verified_comparison_and_explicitly_reports_no_citations(
    wp: WP, tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    from linker_genie.knowledge import KnowledgeSearch
    from linker_genie.retrieval import DocumentIndex

    client = TestClient(service.app)
    client.post(URL, json=ask("saj"), headers=headers())
    search = KnowledgeSearch(
        lambda: DocumentIndex(tmp_path / "missing.sqlite"),
        service.app.state.publication,
    )
    monkeypatch.setattr(service.app.state, "chat_search", search, raising=False)
    response = client.post(
        URL, json=ask("Built-in backup", "follow"), headers=headers()
    )
    stream = events(response)
    assert stream[-1]["type"] == "finish"
    comparison, docs = [
        event["output"] for event in stream if event["type"] == "tool-output-available"
    ]
    assert comparison["rows"] and docs["citations"] == []
    assert "documents" in docs["summary"] and "#page=" not in response.text
    assert len(wp.commits) == 2 and wp.history[-1]["parts"][-1]["output"] == docs


@pytest.mark.parametrize(
    ("lang", "question", "page"),
    [
        ("en", "How long does shipping take?", {"type": "product", "product_id": 1}),
        ("de", "Welche Lieferzeit gilt?", {"type": "draft", "draft_ids": [1]}),
    ],
)
def test_shipping_uses_team_contact_even_with_product_context(
    wp: WP, lang: str, question: str, page: Json
) -> None:
    wp.context["page_context"] = page
    frames = events(
        TestClient(service.app).post(
            URL, json=ask(question), headers=headers(locale=lang)
        )
    )
    assert not any(f["type"] == "tool-output-available" for f in frames)
    text = "".join(f["delta"] for f in frames if f["type"] == "text-delta")
    assert text == (
        "Bitte wenden Sie sich an unser Team unter sales@de-linker.com."
        if lang == "de"
        else "Please contact our team at sales@de-linker.com."
    )


@pytest.mark.parametrize("page", ["EN, p. 2", "DE, S. 2", "page no. 2"])
def test_rejected_source_never_leaves_a_partial_reference_in_the_reply(
    wp: WP, monkeypatch: pytest.MonkeyPatch, page: str
) -> None:
    from collections.abc import AsyncIterator

    from pydantic_ai.models.function import FunctionModel

    async def respond(*args: Any) -> AsyncIterator[str]:
        yield "The comparison is ready. "
        yield "I used ([" + page[:-1]
        yield page[-1] + "](https://unverified.example/doc.pdf)). "
        yield "Please confirm the intended load."

    monkeypatch.setattr(
        service.app.state,
        "chat_model",
        FunctionModel(stream_function=respond),
        raising=False,
    )
    reply = TestClient(service.app).post(
        URL, json=ask("Why these models?"), headers=headers()
    )
    stream = events(reply)
    text = "".join(e["delta"] for e in stream if e["type"] == "text-delta")
    assert text == "The comparison is ready. Please confirm the intended load."
    assert "unverified.example" not in reply.text
    assert "I used" not in json.dumps(wp.history[-1])


@pytest.mark.parametrize("lang", ["en", "de"])
def test_backup_answers_the_selected_requirement_and_why_uses_the_same_source(
    wp: WP, monkeypatch: pytest.MonkeyPatch, lang: str
) -> None:
    """The manufacturer's first page documents the family STS, not a project approval."""
    selected = "CHS2-50K-T6-X"
    wp.rows[0]["model"] = selected
    wp.manifest["products"][0]["model"] = selected
    document = wp.manifest["documents"][0]
    document["blob_sha256"] = (
        "2e4e566cf46d3ed094a59335386827348bec79ae10d71116fde8d1deb8b3c9d3"
    )
    anchor = {
        "document_id": "doc",
        "document_revision": "doc-1",
        "chunk_id": "2e4e566cf46d-p1-0a4c169b",
        "product_ids": [1],
        "page": 1,
        "text": "CHS2-29.9K-T4-X | CHS2-30K-T4-X | CHS2-50K-T6-X",
        "doc_url": ORIGIN + "/saj.pdf",
        "doc_type": "datasheet",
        "title": "CHS2 datasheet",
    }

    # Both public editions are eligible. Return the other language first
    # during English retrieval, as observed in the production search.
    german_doc = {
        **document,
        "document_id": "german",
        "url": ORIGIN + "/saj-de.pdf",
        "lang": "de",
        "blob_sha256": "6f3b2db569ccaadccad5dc4c2aef5801213f1586c3aee50db507bf4b04744c25",
    }
    wp.manifest["documents"].append(german_doc)
    german = {
        **anchor,
        "document_id": "german",
        "doc_url": german_doc["url"],
        "chunk_id": "6f3b2db569cc-p1-bff850b9",
    }

    class Search:
        def search(self, arguments: Json, **kwargs: Any) -> Json:
            assert arguments["product_ids"] == [1, 2]
            return {
                "hits": [
                    {
                        **anchor,
                        "chunk_id": f"standard-{page}",
                        "page": page,
                        "text": "General data",
                    }
                    for page in [2, 3, 4]
                ]
                + [german, anchor]
            }

    monkeypatch.setattr(service.app.state, "chat_search", Search(), raising=False)
    client = TestClient(service.app)

    def send(question: str, turn: str) -> tuple[str, Json]:
        result = events(
            client.post(URL, json=ask(question, turn), headers=headers(locale=lang))
        )
        assert result[-1]["type"] == "finish"
        return (
            "".join(e["delta"] for e in result if e["type"] == "text-delta"),
            [e["output"] for e in result if e["type"] == "tool-output-available"][-1],
        )

    de = lang == "de"
    send("saj", "brand")
    compare, _ = send(
        "Diese Systeme vergleichen" if de else "Compare these systems", "compare"
    )
    assert "four-pole" not in compare and "vierpolig" not in compare
    question = "Integrierter Ersatzstrom (4-Pol-STS)" if de else "Built-in backup"
    text, docs = send(question, "backup")
    assert text != compare and ("Ersatzstrom" if de else "backup") in text
    assert docs["citations"][0]["page_url"] == ORIGIN + (
        "/saj-de.pdf#page=1" if de else "/saj.pdf#page=1"
    )
    assert "STS" in docs["summary"] and selected in docs["summary"]
    assert ("nicht bestätigen" if de else "could not verify") in docs["summary"]
    assert ("Technikteam fragen" if de else "Ask an engineer") in docs["follow_ups"]
    why, details = send("Warum?" if de else "why?", "why")
    assert ("Lasten" if de else "loads") in why
    assert ("Polzahl" if de else "pole count") in why
    assert ("Gerätekombination" if de else "pairing") in why
    assert details["citations"][0] == docs["citations"][0]
    assert "STS" in details["summary"]
    quick = "Integrierter Ersatzstrom?" if de else "Built-in backup?"
    _, direct = send(quick, "typed")
    assert "STS" in direct["summary"]
    again, _ = send("Wieso?" if de else "Why?", "again")
    assert ("Polzahl" if de else "pole count") in again
    # The same title, URL, and model with a replaced PDF cannot inherit this statement.
    document["blob_sha256"] = "e" * 64
    german_doc["blob_sha256"] = "d" * 64
    _, changed = send(question, "changed")
    assert "STS" not in changed["summary"]
    assert ("nicht belegen" if de else "could not confirm") in changed["summary"]


@pytest.mark.parametrize(
    "suffix",
    [
        "See page no. 2 [p. 2](https://unverified.example/doc.pdf).",
        "For details, e.g. [p. 2](https://unverified.example/doc.pdf).",
        "Siehe z. B. [S. 2](https://unverified.example/doc.pdf).",
        "I used ([EN, p. 2]",
        "See p. 2 [page](https://unverified.example/doc.pdf).",
        "Ich habe [DE, S. 2](",
        "I used ([EN, p. ",
    ],
)
def test_stream_does_not_persist_truncated_or_unapproved_page_references(
    wp: WP, monkeypatch: pytest.MonkeyPatch, suffix: str
) -> None:
    from collections.abc import AsyncIterator

    from pydantic_ai.models.function import FunctionModel

    async def respond(*args: Any) -> AsyncIterator[str]:
        yield "Verified first sentence. "
        yield suffix

    monkeypatch.setattr(
        service.app.state,
        "chat_model",
        FunctionModel(stream_function=respond),
        raising=False,
    )
    reply = TestClient(service.app).post(
        URL, json=ask("Which page?"), headers=headers()
    )
    stream = events(reply)
    assert (
        "".join(e["delta"] for e in stream if e["type"] == "text-delta").strip()
        == "Verified first sentence."
    )


@pytest.mark.parametrize(
    ("lang", "question"),
    [
        (
            "en",
            "I need the user manual with installation instructions for SAJ MODEL-1. Please link the manual PDF, not the datasheet.",
        ),
        (
            "de",
            "Ich suche das Benutzerhandbuch mit den Installationsanweisungen für SAJ MODEL-1. Bitte verlinken Sie das Handbuch als PDF, kein Datenblatt.",
        ),
        ("en", "MODEL-1 manual only"),
        ("en", "Please link to the manual for MODEL-1, not the data sheet."),
        ("en", "Where do I find the user manual for SAJ MODEL-1?"),
        ("de", "Wo finde ich das Benutzerhandbuch für SAJ MODEL-1?"),
        ("de", "Bitte nur die Bedienungsanleitung für MODEL-1."),
    ],
)
def test_manual_request_selects_a_single_current_document_and_times_the_turn(
    wp: WP, monkeypatch: pytest.MonkeyPatch, tmp_path: Path, lang: str, question: str
) -> None:
    wp.manifest["products"][0]["brand"] = "SAJ"
    doc = wp.manifest["documents"][0]
    wp.manifest["documents"].append(
        {
            **doc,
            "type": "manual",
            "document_id": "guide",
            "title": "Operating instructions",
            "product_ids": [1],
            "url": ORIGIN + "/guide.pdf",
            "aliases": [],
        }
    )
    wp.manifest["products"][0]["documents"].append("guide")
    guide = {
        "doc_type": "manual",
        "title": "Operating instructions",
        "document_id": "guide",
        "document_revision": "doc-1",
        "chunk_id": "good",
        "page": 4,
        "product_ids": [1],
        "evidence_product_id": 1,
        "doc_url": ORIGIN + "/guide.pdf",
        "text": "MODEL-1 | MODEL-2",
    }

    class Search:
        def search(self, arguments: Json, **kwargs: Any) -> Json:
            assert arguments["product_ids"] == [1]
            return {
                "ranking": "rrf",
                "hits": [
                    {
                        **guide,
                        "doc_type": "datasheet",
                        "doc_url": ORIGIN + "/saj.pdf",
                        "document_id": "doc",
                        "chunk_id": "sheet",
                    },
                    {
                        **guide,
                        "page": 2,
                        "chunk_id": "revision",
                        "document_revision": "old",
                    },
                    {
                        **guide,
                        "page": 3,
                        "chunk_id": "other",
                        "product_ids": [2],
                        "evidence_product_id": 2,
                    },
                    {
                        **guide,
                        "page": 8,
                        "chunk_id": "alias",
                        "doc_url": ORIGIN + "/saj.pdf",
                    },
                    {**guide, "page": 7, "chunk_id": "indirect", "text": "Monitoring"},
                    guide,
                ],
            }

    monkeypatch.setattr(service.app.state, "chat_search", Search(), raising=False)
    response = events(
        TestClient(service.app).post(
            URL, headers=headers(locale=lang), json=ask(question)
        )
    )
    assert response[-1]["type"] == "finish"
    outputs = [x["output"] for x in response if x["type"] == "tool-output-available"]
    assert len(outputs) == 1 and "items" not in outputs[0]
    assert [x["page_url"] for x in outputs[0]["citations"]] == [
        ORIGIN + "/guide.pdf#page=4"
    ]
    assert "MODEL-1" in "".join(
        x["delta"] for x in response if x["type"] == "text-delta"
    )
    assert "saj.pdf" not in json.dumps(wp.history[-1])
    with sqlite3.connect(tmp_path / "turns.sqlite") as db:
        raw, provider = db.execute(
            "SELECT timing,provider FROM turns WHERE id=?", (wp.commits[-1]["turn_id"],)
        ).fetchone()
    assert provider == "service" and raw
    times = json.loads(raw)
    assert {
        "context",
        "first_event",
        "first_text",
        "first_card",
        "knowledge",
        "commit",
        "total",
    } <= times.keys()
    assert 0 <= times["first_event"] <= times["first_text"] <= times["total"]
    assert all(type(n) in (int, float) and n >= 0 for n in times.values())


def test_library_chip_asks_for_the_exact_model_without_guessing_products(
    wp: WP,
) -> None:
    response = events(
        TestClient(service.app).post(
            URL,
            headers=headers(),
            json=ask(
                "Find the datasheet and installation manual for an inverter or battery model"
            ),
        )
    )
    assert response[-1]["type"] == "finish"
    assert not any(e["type"] == "tool-output-available" for e in response)
    assert "model" in "".join(x["delta"] for x in response if x["type"] == "text-delta")


@pytest.mark.parametrize(
    ("question", "wanted"),
    [
        ("Bitte zeigen Sie mir das Datenblatt des SAJ MODEL-1.", ("datasheet",)),
        ("Nur das Handbuch, nicht das Datenblatt.", ("manual",)),
        ("Just the manual please.", ("manual",)),
        ("MODEL-1 and MODEL-2 manual", None),
        ("MODEL-1-US manual", None),
        ("Can I use the MODEL-1 manual to set 80 A?", None),
        ("Do not show the MODEL-1 datasheet", None),
        ("I need the manual and datasheet for MODEL-2", ("datasheet", "manual")),
    ],
)
def test_focused_file_requests_respect_the_last_model_and_exclusions(
    wp: WP, question: str, wanted: tuple[str, ...] | None
) -> None:
    from linker_genie.chat_documents import request_for
    from linker_genie.publication import Snapshot

    wp.manifest["products"][0]["brand"] = "SAJ"
    item = request_for(question, Snapshot.read(wp.manifest), previous_pid=1)
    assert (item.kinds if item else None) == wanted


def test_timing_write_cannot_turn_a_successful_commit_into_a_retry(
    wp: WP, monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    def unavailable(*_: Any) -> None:
        raise OSError("fixture cannot write diagnostics")

    monkeypatch.setattr(TurnLog, "set_timing", unavailable)
    response = events(
        TestClient(service.app).post(URL, headers=headers(), json=ask("saj"))
    )
    assert response[-1]["type"] == "finish" and len(wp.commits) == 1
    with sqlite3.connect(tmp_path / "turns.sqlite") as db:
        assert db.execute("SELECT COUNT(*) FROM turn_starts").fetchone() == (0,)
        times = json.loads(db.execute("SELECT timing FROM turns").fetchone()[0])
        assert "context" in times and "total" not in times


def test_document_request_resolves_exact_woo_sku_outside_the_permission_fields(
    wp: WP, monkeypatch: pytest.MonkeyPatch
) -> None:
    from linker_genie.chat_tools import Desk

    sku = "DLK-SAJ-H210KT3"
    wp.rows[0]["sku"] = sku
    wp.manifest["documents"][0]["type"] = "manual"

    def search(self: Desk, name: str, **args: Any) -> Json:
        assert name == "search-products" and args["text"] == sku
        return {"qualified": [wp.rows[0], {**wp.rows[1], "sku": sku + "-BE"}]}

    monkeypatch.setattr(Desk, "read", search)

    class Search:
        def search(self, arguments: Json, **kwargs: Any) -> Json:
            assert arguments["product_ids"] == [1]
            return {
                "hits": [
                    {
                        "doc_type": "manual",
                        "title": "Guide",
                        "document_id": "doc",
                        "document_revision": "doc-1",
                        "chunk_id": "page",
                        "product_ids": [1],
                        "evidence_product_id": 1,
                        "page": 4,
                        "text": "MODEL-1",
                        "doc_url": ORIGIN + "/saj.pdf",
                    }
                ]
            }

    monkeypatch.setattr(service.app.state, "chat_search", Search(), raising=False)
    client = TestClient(service.app)
    for i, q in enumerate(
        [
            "Link to the user manual for " + sku + ", no data sheets.",
            "Just the installation guide please.",
        ]
    ):
        r = events(client.post(URL, headers=headers(), json=ask(q, "sku" + str(i))))
        assert r[-1]["type"] == "finish"
        outputs = [e["output"] for e in r if e["type"] == "tool-output-available"]
        assert len(outputs) == 1 and outputs[0]["citations"][0]["page"] == 4


@pytest.mark.parametrize(
    ("lang", "question"),
    [
        (
            "en",
            "Can you link me to the UN 38.3 test report specifically for MODEL-1? Only this exact model.",
        ),
        (
            "de",
            "Gibt es einen UN 38.3 Prüfbericht speziell für den MODEL-1? Bitte nur den Bericht für dieses genaue Modell.",
        ),
    ],
)
@pytest.mark.parametrize("present", [True, False])
def test_exact_transport_report_never_offers_another_standard(
    wp: WP,
    monkeypatch: pytest.MonkeyPatch,
    lang: str,
    question: str,
    present: bool,
    tmp_path: Path,
) -> None:
    docs = wp.manifest["documents"]
    hits = []
    for did, heading in [
        ("safety", "MODEL-1 IEC 62477-1 Certificate"),
        ("transport", "MODEL-1 UN38.3 Test Report"),
    ]:
        if did == "transport" and not present:
            continue
        row = {
            **docs[0],
            "type": "certificate",
            "role": "certificate",
            "document_id": did,
            "title": heading,
            "product_ids": [1],
            "url": ORIGIN + "/" + did + ".pdf",
            "aliases": [],
        }
        docs.append(row)
        wp.manifest["products"][0]["documents"].append(did)
        hits.append(
            {
                "doc_type": "certificate",
                "document_id": did,
                "doc_url": row["url"],
                "title": heading,
                "product_ids": [1],
                "evidence_product_id": 1,
                "document_revision": row["document_revision"],
                "page": 1,
                "text": "MODEL-1 | approved",
                "chunk_id": did + "-1",
            }
        )
    hits.insert(
        0,
        {
            **hits[0],
            "title": "UN 38.3 Test Report",
            "document_revision": "stale",
            "doc_url": ORIGIN + "/wrong.pdf",
        },
    )

    class Search:
        def search(self, arguments: Json, **kwargs: Any) -> Json:
            assert kwargs["doc_types"] == ("certificate",)
            assert arguments["product_ids"] == [1]
            assert "38.3" in arguments["query"]
            return {"ranking": "rrf", "hits": hits}

    monkeypatch.setattr(service.app.state, "chat_search", Search(), raising=False)
    frames = events(
        TestClient(service.app).post(
            URL, headers=headers(locale=lang), json=ask(question)
        )
    )
    assert frames[-1]["type"] == "finish"
    (result,) = [x["output"] for x in frames if x["type"] == "tool-output-available"]
    assert "items" not in result
    assert [d["page_url"] for d in result["citations"]] == (
        [ORIGIN + "/transport.pdf#page=1"] if present else []
    )
    reply = (
        "".join(x["delta"] for x in frames if x["type"] == "text-delta")
        + " "
        + result.get("summary", "")
    )
    assert ("Prüfbericht" if lang == "de" else "test report") in reply
    with sqlite3.connect(tmp_path / "turns.sqlite") as db:
        elapsed = json.loads(db.execute("SELECT timing FROM turns").fetchone()[0])
        assert elapsed["first_text"] <= elapsed["first_card"] <= elapsed["total"]
    if present:
        assert "MODEL-1" in reply and "38.3" in reply
    else:
        assert "38.3" not in reply
        assert "MODEL-1" not in reply
        assert result["follow_ups"]
        assert ".pdf" not in json.dumps(wp.history[-1])


def test_incomplete_condition_result_is_explained_and_timed_at_the_card(
    wp: WP, monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    wp.manifest["products"][0]["model"] = "LX C101-10"

    class Search:
        def search(self, arguments: Json, **kwargs: Any) -> Json:
            assert kwargs["doc_types"] == ("compatibility",)
            return {"ranking": "rrf", "hits": []}

    monkeypatch.setattr(service.app.state, "chat_search", Search(), raising=False)
    frames = events(
        TestClient(service.app).post(
            URL, headers=headers(), json=ask("Conditions for LX C101-10 and ET 50 kW?")
        )
    )
    assert frames[-1]["type"] == "finish"
    (result,) = [x["output"] for x in frames if x["type"] == "tool-output-available"]
    assert not result["citations"] and result["follow_ups"]
    assert "couldn’t confirm" in result["summary"]
    with sqlite3.connect(tmp_path / "turns.sqlite") as db:
        elapsed = json.loads(db.execute("SELECT timing FROM turns").fetchone()[0])
    assert (
        elapsed["first_event"]
        <= elapsed["first_text"]
        <= elapsed["first_card"]
        <= elapsed["total"]
    )
