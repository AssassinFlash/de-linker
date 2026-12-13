"""Multiple ASGI lifespans must not move jobs, credentials or charges across sites."""

from pathlib import Path
from uuid import uuid4

import httpx
import pytest
from conftest import SHELL
from fastapi.testclient import TestClient
from test_chat import SECRET, URL, WP, ask, events, headers

from linker_genie.app import app
from linker_genie.jobs import Jobs
from linker_genie.storeapi import StoreVocabulary
from linker_genie.work import Slots

SUBJECT = "a" * 64
OWNER = {**SHELL, "X-Linker-Resource-Subject": SUBJECT}
TURN = {
    "conversation_id": "same",
    "messages": [{"role": "user", "content": "synthetic"}],
}


@pytest.fixture(autouse=True)
def synthetic_sites(monkeypatch: pytest.MonkeyPatch, tmp_path: Path) -> None:
    monkeypatch.setenv("GENIE_LOG", str(tmp_path / "turns.sqlite"))
    monkeypatch.setenv("GENIE_WP_URL", "https://one.test")
    monkeypatch.setenv("LINKER_GENIE_CHAT_SECRET", SECRET)
    monkeypatch.setenv("GENIE_CHAT_ORIGIN", "https://de-linker.com")
    monkeypatch.setattr(StoreVocabulary, "refresh", lambda self: None)
    monkeypatch.setattr(
        httpx.HTTPTransport, "handle_request", lambda *_: httpx.Response(503)
    )


@pytest.mark.parametrize("operation", ["poll", "forget", "sync", "stream"])
def test_first_site_keeps_its_jobs_and_admission_policy(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch, operation: str
) -> None:
    a, b = Slots(tmp_path / "a.sqlite"), Slots(tmp_path / "b.sqlite")
    monkeypatch.setenv("LINKER_GENIE_WORK_PATH", str(a.path))
    monkeypatch.setenv("LINKER_GENIE_WORK_MODE", "enforce")
    assert a.acquire(SUBJECT)
    with TestClient(app, headers=OWNER) as first:
        start = first.post("/turn/start", json=TURN)
        assert start.status_code == 202
        job = start.json()["job_id"]
        monkeypatch.setenv("LINKER_GENIE_WORK_PATH", str(b.path))
        monkeypatch.setenv("LINKER_GENIE_WORK_MODE", "off")
        with TestClient(app, headers=OWNER) as second:
            Jobs(b).begin("second", "same", SUBJECT, "waiting")
            assert second.get("/turn/" + job).status_code == 404
            if operation == "poll":
                result = first.get("/assistant/turn/" + job)
                assert result.status_code == 200 and result.json()["stage"] == "waiting"
            elif operation == "forget":
                assert (
                    first.post("/assistant/conversation/same/forget").status_code == 200
                )
                assert Jobs(a).read(job, SUBJECT) is None
                assert second.get("/turn/second").status_code == 200
            elif operation == "sync":
                assert first.post("/turn", json=TURN).status_code == 429
            else:
                assert (
                    first.post(URL, headers=headers(), json=ask("saj")).status_code
                    == 429
                )
        if operation != "forget":
            assert first.get("/turn/" + job).status_code == 200


@pytest.mark.parametrize(
    ("variable", "replacement", "denied"),
    [
        ("GENIE_SERVICE_TOKEN", "token-two", 401),
        ("GENIE_CHAT_ORIGIN", "https://two.test", 403),
        ("LINKER_GENIE_CHAT_SECRET", "second-site-secret" * 2, 401),
    ],
)
def test_signed_chat_retains_its_site_identity_for_links_and_callbacks(
    monkeypatch: pytest.MonkeyPatch, variable: str, replacement: str, denied: int
) -> None:
    server = WP()
    for row in server.rows:
        row["url"] = f"https://one.test/product/{row['product_id']}/"

    def respond(_transport: object, request: httpx.Request) -> httpx.Response:
        assert request.url.host == "one.test"
        if request.url.path.endswith("/validate"):
            return httpx.Response(200, json={"valid": True})
        return server(request)

    monkeypatch.setattr(httpx.HTTPTransport, "handle_request", respond)
    monkeypatch.setenv("GENIE_CHAT_ORIGIN", "https://one.test")
    signed = {**headers(), "Origin": "https://one.test"}
    with TestClient(app) as first:
        monkeypatch.setenv(variable, replacement)
        monkeypatch.setenv("GENIE_WP_URL", "https://two.test")
        with TestClient(app) as second:
            assert (
                second.post(URL, headers=signed, json=ask("saj")).status_code == denied
            )
            assert not server.calls
            reply = first.post(URL, headers=signed, json=ask("saj"))
            assert reply.status_code == 200
            assert events(reply)[-1]["type"] == "finish"
            assert "https://one.test/product/1/" in reply.text
            assert len(server.commits) == 1


def test_gateway_keeps_its_ledger_but_reads_current_external_debits(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    from linker_judges.budget import CAPACITIES, Ledger

    path = tmp_path / "first-ledger.sqlite"
    monkeypatch.setitem(CAPACITIES, "deepseek", 2)
    monkeypatch.setenv("LINKER_PROVIDER_BUDGET_MODE", "enforce")
    monkeypatch.setenv("LINKER_PROVIDER_BUDGET_PATH", str(path))
    sent = {"provider": "deepseek", "attempt": str(uuid4())}
    with TestClient(app, headers=SHELL) as first:
        assert first.post("/budget/take", json=sent).json() == {"remaining": 1}
        monkeypatch.setenv("LINKER_PROVIDER_BUDGET_MODE", "off")
        monkeypatch.delenv("LINKER_PROVIDER_BUDGET_PATH")
        with TestClient(app, headers=SHELL) as second:
            assert second.post("/budget/take", json=sent).json() == {"remaining": None}
            assert first.post("/budget/take", json=sent).status_code == 409
            assert Ledger(path).take("deepseek", str(uuid4())) == 0
            new = {**sent, "attempt": str(uuid4())}
            assert first.post("/budget/take", json=new).status_code == 429


def test_background_assessment_keeps_site_mode_and_transport_quota(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    from linker_judges.budget import CAPACITIES
    from test_inquiry_assessment import binding

    monkeypatch.setenv("LINKER_PROVIDER_BUDGET_MODE", "enforce")
    monkeypatch.setenv("LINKER_PROVIDER_BUDGET_PATH", str(tmp_path / "ledger.sqlite"))
    monkeypatch.setenv("LINKER_GENIE_ASSESS_DETERMINISTIC", "1")
    monkeypatch.setitem(CAPACITIES, "jev", 0)
    body = {"binding": binding().model_dump(), "state": {}, "remaining_seconds": 1.0}
    with TestClient(app, headers=SHELL) as first:
        monkeypatch.setenv("LINKER_PROVIDER_BUDGET_MODE", "off")
        monkeypatch.delenv("LINKER_GENIE_ASSESS_DETERMINISTIC")
        result = first.post("/inquiries/assess", json=body).json()
        assert result["reason"] == "provider_budget_quota"
        assert result["usage"]["primary"]["attempts"] == 0


def test_queued_private_generation_uses_the_original_site_and_shared_ledger(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    from time import monotonic, sleep
    from typing import Any

    from linker_judges.budget import CAPACITIES
    from test_publication import manifest

    from linker_genie.agent import deepseek_access, model_name
    from linker_genie.cycle import Generate
    from linker_genie.facts import TurnFacts
    from linker_genie.provider_budget import take
    from linker_genie.schema import TextBlock, TurnOutput
    from linker_genie.understand import Understander, nothing

    seen: list[tuple[str, str, int | None]] = []

    def fixture_generator(*args: Any, **kwargs: Any) -> Generate:
        def generate(*_: object) -> tuple[TurnOutput, TurnFacts]:
            seen.append((model_name(), deepseek_access().key, take("deepseek")))
            return TurnOutput(
                language="en", blocks=[TextBlock(text="A sample.")]
            ), TurnFacts()

        return generate

    def respond(_transport: object, request: httpx.Request) -> httpx.Response:
        assert request.url.host == "one.test"
        assert request.url.path.endswith(("/manifest", "/validate"))
        return httpx.Response(
            200, json=manifest() if request.method == "GET" else {"valid": True}
        )

    monkeypatch.setattr(httpx.HTTPTransport, "handle_request", respond)
    monkeypatch.setattr(
        Understander, "prepare", lambda _self, body, *args, **kwargs: nothing(body)
    )
    monkeypatch.setattr("linker_genie.turn_execution.make_generate", fixture_generator)
    monkeypatch.setitem(CAPACITIES, "deepseek", 1)
    monkeypatch.setenv("LINKER_PROVIDER_BUDGET_MODE", "enforce")
    monkeypatch.setenv(
        "LINKER_PROVIDER_BUDGET_PATH", str(tmp_path / "first-ledger.sqlite")
    )
    monkeypatch.setenv("GENIE_MODEL", "first-model")
    monkeypatch.setenv("GENIE_API_KEY", "synthetic-first")
    slots = Slots(tmp_path / "first-work.sqlite")
    monkeypatch.setenv("LINKER_GENIE_WORK_PATH", str(slots.path))
    occupied = slots.acquire(SUBJECT)
    assert occupied
    with TestClient(app, headers=OWNER) as first:
        result = first.post("/turn/start", json=TURN)
        assert result.status_code == 202 and result.json()["stage"] == "waiting"
        monkeypatch.setenv("GENIE_MODEL", "other-model")
        monkeypatch.setenv("GENIE_API_KEY", "synthetic-other")
        monkeypatch.setenv("LINKER_PROVIDER_BUDGET_MODE", "off")
        slots.release(occupied)
        deadline = monotonic() + 5
        job = "/turn/" + result.json()["job_id"]
        while (data := first.get(job).json())["status"] == "running":
            assert monotonic() < deadline
            sleep(0.02)
        assert data["status"] == "completed"
        assert seen == [("first-model", "synthetic-first", 0)]


def test_detached_query_and_classification_threads_keep_their_original_ledger(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    from concurrent.futures import ThreadPoolExecutor
    from contextlib import closing

    from linker_judges.budget import CAPACITIES, BudgetError
    from test_embedding import FakeApi

    from linker_genie.embedding import GeminiEmbedder
    from linker_genie.provider_budget import Transport
    from linker_genie.site_config import SiteConfig

    monkeypatch.setitem(CAPACITIES, "embedding", 0)
    monkeypatch.setitem(CAPACITIES, "jev", 0)
    monkeypatch.setenv("LINKER_PROVIDER_BUDGET_MODE", "enforce")
    monkeypatch.setenv("LINKER_PROVIDER_BUDGET_PATH", str(tmp_path / "quota.sqlite"))
    wire = FakeApi()
    with SiteConfig.capture().activate():
        encoder = GeminiEmbedder("fixture", transport=httpx.MockTransport(wire))
        reader = Transport(
            "jev", httpx.MockTransport(lambda _: pytest.fail("unexpected dispatch"))
        )
    monkeypatch.setenv("LINKER_PROVIDER_BUDGET_MODE", "off")
    with closing(encoder), closing(reader), ThreadPoolExecutor(max_workers=1) as pool:
        with pytest.raises(BudgetError, match="quota"):
            pool.submit(
                reader.handle_request, httpx.Request("POST", "https://one.test")
            ).result(3)
        with pytest.raises(BudgetError, match="quota"):
            pool.submit(encoder.embed_query, "synthetic").result(3)
    assert wire.requests == []


@pytest.mark.anyio
@pytest.mark.parametrize("sdk", [False, True])
async def test_async_dispatch_keeps_its_owning_sites_ledger(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch, sdk: bool
) -> None:
    import httpx2
    from linker_judges.budget import CAPACITIES, BudgetError

    from linker_genie.provider_budget import AsyncTransport, OpenAITransport
    from linker_genie.site_config import SiteConfig

    monkeypatch.setitem(CAPACITIES, "deepseek", 0)
    monkeypatch.setenv("LINKER_PROVIDER_BUDGET_MODE", "enforce")
    monkeypatch.setenv("LINKER_PROVIDER_BUDGET_PATH", str(tmp_path / "quota.sqlite"))
    with SiteConfig.capture().activate():
        client = (
            httpx2.AsyncClient(
                transport=OpenAITransport(
                    httpx2.MockTransport(lambda _: httpx2.Response(200))
                )
            )
            if sdk
            else httpx.AsyncClient(
                transport=AsyncTransport(
                    "deepseek", httpx.MockTransport(lambda _: httpx.Response(200))
                )
            )
        )
    monkeypatch.setenv("LINKER_PROVIDER_BUDGET_MODE", "off")
    async with client:
        with pytest.raises(BudgetError, match="quota"):
            await client.post("https://one.test")
