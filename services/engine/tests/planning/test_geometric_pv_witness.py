"""Large-witness projection preserves legacy bytes and validates each row."""

from pathlib import Path

import pytest

from linker_engine.planning.canonical import Object, encode
from linker_engine.planning.errors import LeaseLost, VersionUnavailable
from linker_engine.planning.frozen_documents import FrozenDocuments
from linker_engine.planning.geometric_pv_witness import project_witness
from linker_engine.planning.records import Actor, Context, Lease
from linker_engine.planning.storage import Blobs
from linker_engine.planning.worker import Control
from linker_engine.planning.workspace import Workspace


def test_projection_preserves_summary_selected_fields_and_blob_integrity(
    tmp_path: Path,
) -> None:
    blobs = Blobs(tmp_path / "blobs")
    witness: Object = {
        "kind": "fixture",
        "inputs": {"note": 'nested "modules": [ remains data'},
        "modules": [
            {"module_id": "α", "values": [1.0, 2.0], "other": {"x": [3]}},
            {"module_id": "β", "values": [4.0, 5.0], "other": "text"},
        ],
        "schema_version": 1,
    }
    raw = encode(witness)
    sha = blobs.put(raw)
    assert project_witness(blobs, sha) == {**witness, "modules": []}
    selected: Object = {
        **witness,
        "modules": [
            {"module_id": "α", "values": [1.0, 2.0]},
            {"module_id": "β", "values": [4.0, 5.0]},
        ],
    }
    assert (
        project_witness(blobs, sha, module_fields=("module_id", "values")) == selected
    )
    assert blobs.object(sha) == witness
    reader = FrozenDocuments(blobs)
    assert reader.geometric_witness(blobs, sha)["modules"] == []
    assert reader.object(sha) == witness  # Full and projected caches never alias.
    assert reader.geometric_witness(blobs, sha)["modules"] == []

    def cancelled() -> None:
        raise LeaseLost("fixture cancellation")

    with pytest.raises(LeaseLost):
        project_witness(blobs, sha, checkpoint=cancelled)
    assert blobs.read(sha) == raw
    with pytest.raises(VersionUnavailable):
        project_witness(blobs, sha, module_fields=("missing",))
    blobs._path(sha).write_bytes(raw + b" ")
    with pytest.raises(VersionUnavailable, match="hash mismatch"):
        project_witness(blobs, sha)


def test_projection_rejects_malformed_module_rows(tmp_path: Path) -> None:
    blobs = Blobs(tmp_path / "blobs")
    for raw in (
        b'{"modules":[{"x":1},],"schema_version":1}',
        b'{"modules":[{"x":NaN}],"schema_version":1}',
        b'{"modules":[1],"schema_version":1}',
        b'{"modules":[{"x":1}],"schema_version":1',
    ):
        with pytest.raises(VersionUnavailable):
            project_witness(blobs, blobs.put(raw))


def test_repeated_modules_preserve_identity_and_independent_projections(
    tmp_path: Path,
) -> None:
    blobs = Blobs(tmp_path / "blobs")
    ids = ["a", '屋顶"\\\n', "b", "c", "d"]
    rows: list[Object] = [
        {
            "beam": [0.1234567890123456],
            "module_id": name,
            "module_ids": [name],
            "values": [1, {"x": [3]}],
        }
        for name in ids
    ]
    rows[3]["values"] = [2]  # Same geometry, different diagnostic.
    rows[4]["module_ids"] = ["other"]  # Legacy non-uniform row.
    raw = encode({"modules": [*rows]})
    sha = blobs.put(raw)
    fields = ("module_id", "module_ids", "values")
    selected = project_witness(blobs, sha, module_fields=fields)["modules"]
    assert selected == [{key: row[key] for key in fields} for row in rows]
    assert isinstance(selected, list)
    first, second, third = selected[:3]
    assert (
        isinstance(first, dict) and isinstance(second, dict) and isinstance(third, dict)
    )
    assert (
        first["values"] is not second["values"]
        and second["values"] is not third["values"]
    )
    assert project_witness(blobs, sha) == {"modules": []}
    calls = 0

    def cancel_second() -> None:
        nonlocal calls
        calls += 1
        if calls == 2:
            raise LeaseLost("cancel during repeat")

    with pytest.raises(LeaseLost):
        project_witness(blobs, sha, checkpoint=cancel_second)
    assert blobs.read(sha) == raw
    malformed = raw.replace(encode(ids[1]), rb'"\ud800"')
    calls = 0
    with pytest.raises(LeaseLost):
        project_witness(blobs, blobs.put(malformed), checkpoint=cancel_second)
    for bad in (
        malformed,
        raw.replace(b'"b"', rb'"\ud800"'),
        raw.replace(b'"b"', b'"b\xff"'),
        raw.replace(b'"values":[2]', b'"values":[NaN]'),
        raw.replace(b'},{"beam"', b'},,{"beam"'),
    ):
        with pytest.raises(VersionUnavailable):
            project_witness(blobs, blobs.put(bad))

    calls = 0

    def alter_during_read() -> None:
        nonlocal calls
        calls += 1
        if calls == 2:
            with blobs._path(sha).open("r+b") as stream:
                stream.seek(raw.index(b'"a"'))
                stream.write(b'"z"')

    with pytest.raises(VersionUnavailable, match="hash mismatch"):
        project_witness(blobs, sha, checkpoint=alter_during_read)


def test_cancelled_projection_releases_reader_without_publishing(
    workspace: Workspace, owner: Actor, context: Context
) -> None:
    from linker_engine.planning.jobs import Jobs
    from linker_engine.planning.worker import Worker

    raw = encode({"modules": [{"module_id": "one", "values": [1.0]}]})
    sha = workspace.blobs.put(raw)
    project = workspace.create(owner, "Synthetic cancellation", {}, key="create")
    run = workspace.evaluate(owner, project.id, 1, context, key="run", max_attempts=1)

    def execute(_lease: Lease, control: Control) -> Object:
        def cancel() -> None:
            workspace.cancel(owner, run.id)
            control.revoke()
            control.checkpoint()

        project_witness(workspace.blobs, sha, checkpoint=cancel)
        return {"unexpected": True}

    worker = Worker(
        Jobs(workspace),
        "projection-cancel",
        {"evaluate": execute},
        lease_seconds=30,
        heartbeat_seconds=5,
        retry_seconds=1,
    )
    assert worker.run_once()
    cancelled = workspace.run(owner, run.id)
    assert cancelled.state == "cancelled" and cancelled.result is None
    assert workspace.blobs.read(sha) == raw
    assert not worker.run_once()
