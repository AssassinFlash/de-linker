"""Conversation deletion races with other workers' records and release checks."""

from __future__ import annotations

import base64
import json
import time
from concurrent.futures import ThreadPoolExecutor
from contextlib import closing
from pathlib import Path
from threading import Event
from typing import Any

import pytest
from conftest import SHELL
from fastapi.testclient import TestClient
from test_chat import URL, WP, ask, events, headers
from test_chat import wp as wp
from test_publication import authority, manifest

from linker_genie import retention
from linker_genie.app import app
from linker_genie.facts import TurnFacts
from linker_genie.log import TurnLog
from linker_genie.schema import AttachmentReading, TextBlock, TurnOutput, TurnRequest
from linker_genie.understand import Prepared, nothing

SECRET = "synthetic-private-reading"


def _reading(conversation: str) -> AttachmentReading:
    return AttachmentReading(
        id="att1", name="sample.csv", kind="list", text=SECRET + "-" + conversation
    )


def _prepare(body: TurnRequest) -> Prepared:
    prepared = nothing(body)
    prepared.readings = [_reading(body.conversation_id)]
    return prepared


def _generate(body: TurnRequest, retry: str | None) -> tuple[TurnOutput, TurnFacts]:
    reading = _reading(body.conversation_id)
    facts = TurnFacts()
    facts.tool_calls.extend(
        [
            {"name": "linker/read-attachment", "result": reading.model_dump()},
            {
                "name": "linker/search-products",
                "from_reading": "att1",
                "arguments": {"text": reading.text},
                "result": {"title": reading.text},
            },
            {"name": "linker/get-product", "result": {"title": "keep-product"}},
        ]
    )
    return TurnOutput(
        language="en", blocks=[TextBlock(text="Please select a model.")]
    ), facts


def _body(conversation: str) -> dict[str, Any]:
    return {
        "conversation_id": conversation,
        "messages": [{"role": "user", "content": "Show my list."}],
    }


@pytest.mark.parametrize("endpoint", ["/assistant/turn", "/turn"])
@pytest.mark.parametrize("allowed", [True, False])
def test_sync_forget_blocks_late_attachment_and_preserves_other_conversations(
    endpoint: str, allowed: bool, tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    entered, release = Event(), Event()

    class PausedLog(TurnLog):
        def record(self, *args: Any, **kwargs: Any) -> int:
            if kwargs.get("conversation_id") == "51":
                entered.set()
                assert release.wait(5)
            return super().record(*args, **kwargs)

    path = tmp_path / "turns.sqlite"
    with (
        closing(PausedLog(path)) as log,
        closing(TurnLog(path)) as deletion,
        closing(authority(manifest(), valid=allowed)) as permit,
        ThreadPoolExecutor(max_workers=1) as pool,
    ):
        monkeypatch.setattr(app.state, "publication", permit, raising=False)
        monkeypatch.setattr(app.state, "prepare", _prepare, raising=False)
        monkeypatch.setattr(app.state, "generate", _generate, raising=False)
        monkeypatch.setattr(app.state.runtime, "_log", log)
        client = TestClient(app, headers=SHELL)
        pending = pool.submit(client.post, endpoint, json=_body("51"))
        try:
            assert entered.wait(3)
            # Another service process has its own connection to this file.
            with monkeypatch.context() as worker:
                worker.setattr(app.state.runtime, "_log", deletion)
                forgotten = client.post("/assistant/conversation/51/forget")
                assert forgotten.status_code == 200
                assert forgotten.json() == {"purged": 0}
                if allowed:
                    other = client.post(endpoint, json=_body("52"))
                    assert other.status_code == 200 and SECRET + "-52" in other.text
        finally:
            release.set()
        response = pending.result(timeout=4)
        row = deletion._db.execute(
            "SELECT tool_calls,output,question FROM turns WHERE conversation_id='51'"
        ).fetchone()
        assert row and SECRET not in str(row)
        calls = json.loads(row[0])
        assert calls[0]["result"]["purged"] and calls[1]["result"]["purged"]
        assert calls[2]["result"]["title"] == "keep-product"
        assert "Please select a model." in row[1] and row[2] == "Show my list."
        assert SECRET not in response.text
        assert response.status_code == (404 if allowed else 409)
        assert not deletion._db.execute("SELECT * FROM turn_starts").fetchall()
        if allowed:
            kept = deletion._db.execute(
                "SELECT tool_calls FROM turns WHERE conversation_id='52'"
            ).fetchone()
            assert SECRET + "-52" in kept[0]


def test_forget_survives_restart_until_existing_retention_limit(tmp_path: Path) -> None:
    path = tmp_path / "turns.sqlite"
    with closing(TurnLog(path)) as log:
        assert log.forget("51") == 0
        assert log.forget("51") == 0
        assert log._db.execute(
            "SELECT length(conversation_digest) FROM turn_deletions"
        ).fetchall() == [(32,)]

    now = time.time()
    with closing(TurnLog(path)) as reopened:
        assert retention.sweep(path, tmp_path / "missing.sqlite", now)
        assert reopened.forgotten("51") and not reopened.forgotten("52")
        later = now + (retention.RETENTION_DAYS + 1) * 86400
        assert retention.sweep(path, tmp_path / "missing.sqlite", later)
        assert not reopened.forgotten("51")


def test_job_store_failure_does_not_skip_log_cleanup(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    path = tmp_path / "jobs.sqlite"
    path.write_bytes(b"invalid database")
    path.chmod(0o600)
    monkeypatch.setenv("LINKER_GENIE_WORK_PATH", str(path))
    with closing(TurnLog(tmp_path / "turns.sqlite")) as log:
        monkeypatch.setattr(app.state.runtime, "_log", log)
        log.record(
            "51",
            "en",
            True,
            (),
            False,
            "service",
            "none",
            [{"name": "linker/read-attachment", "result": _reading("51").model_dump()}],
            {},
        )
        client = TestClient(app, headers=SHELL, raise_server_exceptions=False)
        failed = client.post("/assistant/conversation/51/forget")
        assert log.forgotten("51")
        assert SECRET not in str(
            log._db.execute("SELECT tool_calls FROM turns").fetchall()
        )
        assert failed.status_code == 503 and failed.json() == {
            "code": "genie_resource_storage"
        }


def test_deleted_public_thread_keeps_sent_events_without_resending_readings_to_wp(
    wp: WP, tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    from linker_genie.lexicon import Entry, Vocabulary, normalize

    words = Vocabulary()
    words.add(
        normalize("MODEL-1"), Entry("model", "MODEL-1", "MODEL-1", frozenset([1]))
    )

    class Catalog:
        def get(self, permission: Any) -> Vocabulary:
            return words

    class DeletedAtRecord(TurnLog):
        def record(self, *args: Any, **kwargs: Any) -> int:
            with closing(TurnLog(self.path)) as worker:
                worker.forget("42")
            return super().record(*args, **kwargs)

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
    with closing(DeletedAtRecord(tmp_path / "turns.sqlite")) as log:
        monkeypatch.setattr(app.state.runtime, "_log", log)
        monkeypatch.setattr(app.state.runtime, "_vocabulary", Catalog())
        monkeypatch.setattr(app.state.runtime, "vision", lambda: None)
        stream = events(TestClient(app).post(URL, headers=headers(), json=body))
        assert log.forgotten("42")
        output = next(
            e["output"] for e in stream if e["type"] == "tool-output-available"
        )
        assert output["items"][0]["quantity"] == 3
        assert not wp.commits and stream[-1]["type"] == "error"


def test_forget_after_first_event_stops_unsent_private_readings(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    from linker_genie.turn_execution import execute

    with (
        closing(TurnLog(tmp_path / "turns.sqlite")) as log,
        closing(authority(manifest())) as permission,
    ):
        monkeypatch.setattr(app.state, "publication", permission, raising=False)
        monkeypatch.setattr(app.state, "prepare", _prepare, raising=False)
        monkeypatch.setattr(app.state, "generate", _generate, raising=False)
        monkeypatch.setattr(app.state.runtime, "_log", log)
        stream = execute(TurnRequest.model_validate(_body("51")), app.state.runtime)
        assert next(stream).startswith("event: meta")
        assert log.forget("51") == 1
        assert list(stream) == []
        assert SECRET not in str(
            log._db.execute("SELECT tool_calls FROM turns").fetchall()
        )
