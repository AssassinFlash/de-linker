"""Shared queue limits, lifetime and shutdown for private turn jobs."""

from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from threading import Event

import pytest
from conftest import SHELL
from fastapi.testclient import TestClient

from linker_genie.app import app
from linker_genie.jobs import Jobs, TurnWorkers
from linker_genie.work import Slots


def test_waiting_is_bounded_across_process_queues_and_forgetting_frees_it(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    path = tmp_path / "private.sqlite"
    monkeypatch.setenv("LINKER_GENIE_WORK_PATH", str(path))
    monkeypatch.setenv("LINKER_GENIE_WORK_MODE", "enforce")
    slots = Slots(path)
    assert slots.acquire("a" * 64) and slots.acquire("b" * 64)
    # A separate worker already accepted a follow-up from the first visitor.
    prior = Jobs(Slots(path))
    prior.begin("first", "original", "a" * 64, "waiting")
    workers = TurnWorkers()
    monkeypatch.setattr(app.state.runtime, "workers", workers)
    client = TestClient(app, headers=SHELL)

    accepted: dict[str, str] = {}

    def post(subject: str) -> int:
        response = client.post(
            "/assistant/turn/start",
            headers={"X-Linker-Resource-Subject": subject * 64},
            json={
                "conversation_id": f"queued-{subject}",
                "messages": [{"role": "user", "content": "synthetic"}],
            },
        )
        if response.status_code == 202:
            accepted[subject] = response.json()["job_id"]
        else:
            assert response.json() == {"code": "genie_resource_busy"}
        return response.status_code

    try:
        assert post("a") == 429
        assert post("c") == 202
        assert post("d") == 429
        prior.forget("original")
        assert post("d") == 202
    finally:
        workers.close()
    for subject, job in accepted.items():
        result = client.get(
            "/turn/" + job, headers={"X-Linker-Resource-Subject": subject * 64}
        ).json()
        assert result["status"] == "failed" and result["code"] == "genie_worker_stopped"


def test_close_waits_for_started_work_and_rejects_later_submissions(
    tmp_path: Path,
) -> None:
    workers = TurnWorkers()
    jobs = Jobs(Slots(tmp_path / "private.sqlite"))
    jobs.begin("one", "conversation", "a" * 64, "waiting")
    entered, release, closing = Event(), Event(), Event()

    def execute() -> None:
        entered.set()
        assert release.wait(5)
        jobs.finish("one", "checked")

    def shutdown() -> None:
        closing.set()
        workers.close()

    workers.submit(jobs, "one", "a" * 64, "understanding", execute)
    with ThreadPoolExecutor(max_workers=1) as pool:
        try:
            assert entered.wait(3)
            closed = pool.submit(shutdown)
            assert closing.wait(3)
            with pytest.raises(TimeoutError):
                closed.result(timeout=0.1)
        finally:
            release.set()
        closed.result(timeout=3)
    state = jobs.read("one", "a" * 64)
    assert state and state["status"] == "completed" and state["stream"] == "checked"
    with pytest.raises(RuntimeError):
        workers.submit(jobs, "two", "b" * 64, "understanding", execute)


def test_deleted_conversation_cannot_start_a_later_model_phase(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    from contextlib import closing

    from test_publication import authority, manifest

    from linker_genie.log import TurnLog
    from linker_genie.schema import TurnRequest
    from linker_genie.understand import Prepared, nothing

    path = tmp_path / "private.sqlite"
    monkeypatch.setenv("LINKER_GENIE_WORK_PATH", str(path))
    monkeypatch.setenv("LINKER_GENIE_WORK_MODE", "enforce")
    workers = TurnWorkers()
    entered, release, generated = Event(), Event(), Event()

    def prepare(body: TurnRequest) -> Prepared:
        entered.set()
        assert release.wait(5)
        return nothing(body)

    def generate(*_: object) -> None:
        generated.set()
        raise AssertionError("the conversation has been deleted")

    monkeypatch.setattr(app.state.runtime, "workers", workers)
    monkeypatch.setattr(app.state, "prepare", prepare, raising=False)
    monkeypatch.setattr(app.state, "generate", generate, raising=False)
    subject = "e" * 64
    client = TestClient(app, headers={**SHELL, "X-Linker-Resource-Subject": subject})
    with (
        closing(authority(manifest())) as permission,
        closing(TurnLog(tmp_path / "turns.sqlite")) as log,
    ):
        monkeypatch.setattr(app.state, "publication", permission, raising=False)
        monkeypatch.setattr(app.state.runtime, "_log", log)
        try:
            pending = client.post(
                "/turn/start",
                json={
                    "conversation_id": "deleted",
                    "messages": [{"role": "user", "content": "synthetic"}],
                },
            )
            assert pending.status_code == 202 and entered.wait(3)
            job = pending.json()["job_id"]
            assert (
                client.post("/assistant/conversation/deleted/forget").status_code == 200
            )
            assert client.get("/turn/" + job).status_code == 404
            assert Slots(path).acquire(subject) is None
        finally:
            release.set()
            workers.close()
        assert not generated.is_set()
        assert Slots(path).acquire(subject)
        assert log._db.execute("SELECT COUNT(*) FROM turns").fetchone() == (0,)
        assert log._db.execute("SELECT COUNT(*) FROM turn_starts").fetchone() == (0,)


@pytest.mark.parametrize("allowed", [True, False])
def test_forget_during_record_purges_late_reading_even_if_release_fails(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch, allowed: bool
) -> None:
    import json
    import sqlite3
    from contextlib import closing
    from typing import Any

    from test_publication import authority, manifest

    from linker_genie.facts import TurnFacts
    from linker_genie.log import TurnLog
    from linker_genie.schema import TextBlock, TurnOutput
    from linker_genie.understand import nothing

    entered, release = Event(), Event()
    secret = "synthetic-private-reading"

    class PausedLog(TurnLog):
        def record(self, *args: Any, **kwargs: Any) -> int:
            entered.set()
            assert release.wait(5)
            return super().record(*args, **kwargs)

    def generate(*_: object) -> tuple[TurnOutput, TurnFacts]:
        facts = TurnFacts()
        facts.tool_calls.extend(
            [
                {
                    "name": "linker/read-attachment",
                    "result": {"id": "att1", "kind": "photo", "text": secret},
                },
                {
                    "name": "linker/search-products",
                    "from_reading": "att1",
                    "arguments": {"text": secret},
                    "result": {"title": secret},
                },
            ]
        )
        return TurnOutput(
            language="en", blocks=[TextBlock(text="Please select a model.")]
        ), facts

    path = tmp_path / "private.sqlite"
    monkeypatch.setenv("LINKER_GENIE_WORK_PATH", str(path))
    monkeypatch.setenv("LINKER_GENIE_WORK_MODE", "enforce")
    workers = TurnWorkers()

    def locked_release(_slots: Slots, _job: str) -> None:
        raise sqlite3.OperationalError("no second slot write after a terminal commit")

    monkeypatch.setattr(Slots, "release", locked_release)
    monkeypatch.setattr(app.state.runtime, "workers", workers)
    monkeypatch.setattr(app.state, "prepare", nothing, raising=False)
    monkeypatch.setattr(app.state, "generate", generate, raising=False)
    subject = "e" * 64
    client = TestClient(app, headers={**SHELL, "X-Linker-Resource-Subject": subject})
    with (
        closing(authority(manifest(), valid=allowed)) as permission,
        closing(PausedLog(tmp_path / "turns.sqlite")) as log,
    ):
        monkeypatch.setattr(app.state, "publication", permission, raising=False)
        monkeypatch.setattr(app.state.runtime, "_log", log)
        try:
            pending = client.post(
                "/turn/start",
                json={
                    "conversation_id": "deleted",
                    "messages": [{"role": "user", "content": "synthetic"}],
                },
            )
            assert pending.status_code == 202 and entered.wait(3)
            job = pending.json()["job_id"]
            purge = client.post("/assistant/conversation/deleted/forget")
            assert purge.status_code == 200 and purge.json() == {"purged": 0}
            assert Slots(path).acquire(subject) is None
        finally:
            release.set()
            workers.close()
        assert client.get("/turn/" + job).status_code == 404
        raw = log._db.execute("SELECT tool_calls FROM turns").fetchone()[0]
        assert secret not in raw
        assert all(call["result"]["purged"] for call in json.loads(raw))
        assert Slots(path).acquire(subject)


@pytest.mark.parametrize("legacy", [True, False])
def test_late_derived_values_are_purged_even_when_source_already_gone(
    tmp_path: Path,
    legacy: bool,
) -> None:
    from contextlib import closing

    from linker_genie.log import TurnLog

    with closing(TurnLog(tmp_path / "log.sqlite")) as log:
        log.record(
            "old",
            "en",
            True,
            (),
            False,
            "service",
            "none",
            [
                {
                    "name": "linker/read-attachment",
                    "result": {"id": "att1", "purged": True}
                    if legacy
                    else {"id": "att1", "text": "private"},
                }
            ],
            {},
        )
        # Older stores retained a redacted source without a deletion marker.
        if not legacy:
            assert log.forget("old") == 1
        # Late failure rows retain the route without storing another full reading.
        log.record(
            "old",
            "en",
            False,
            (),
            True,
            "service",
            "none",
            [],
            {},
            understanding={
                "calls": [
                    {
                        "name": "linker/search-products",
                        "arguments": {"text": "private"},
                        "from_reading": "att1",
                    }
                ],
                "call_failures": ["linker/search-products: private", "other: retain"],
            },
        )
        log.record(
            "old",
            "en",
            True,
            (),
            False,
            "service",
            "none",
            [
                {
                    "name": "linker/search-products",
                    "arguments": {"text": "private"},
                    "from_reading": "att1",
                    "result": {"match": "private"},
                }
            ],
            {
                "blocks": [
                    {"type": "parts", "rows": [{"text": "private", "quantity": 2}]}
                ]
            },
            understanding={"parts": {"reading": "att1"}},
        )
        if legacy:
            assert log.forget("old") == 2
        # New stores must be clean before any follow-up purge.
        values = str(
            log._db.execute(
                "SELECT tool_calls,understanding,output FROM turns"
            ).fetchall()
        )
        assert "private" not in values and "other: retain" in values
        assert log.forget("old") == 0
