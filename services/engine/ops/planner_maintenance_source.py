"""Native source-side maintenance payload, launched under the selected release."""

from __future__ import annotations

import hashlib
import inspect
import json
import math
import os
import pathlib
import pwd
import re
import runpy
import shutil
import signal
import sqlite3
import struct
import sys
import time
from typing import Any


def main() -> None:
    def interrupted(*args: object) -> None:
        raise KeyboardInterrupt()

    signal.signal(signal.SIGHUP, interrupted)
    signal.signal(signal.SIGTERM, interrupted)
    p = json.loads(sys.stdin.buffer.readline())
    root = pathlib.Path(p["root"])
    work_budget = float(p["budget"])
    if not math.isfinite(work_budget) or work_budget <= 0:
        raise ValueError("invalid_maintenance_budget")
    work_deadline = time.monotonic() + work_budget

    def expired(*args: object) -> None:
        raise TimeoutError("maintenance_budget_expired")

    signal.signal(signal.SIGALRM, expired)
    # The native mutator already bounds its command groups and owns finally.
    # A second alarm must never interrupt that recovery. The caller reserves
    # additional time derived from these existing process budgets for apply/cleanup.
    if p["action"] != "apply":
        signal.alarm(max(1, int(p["budget"])))
    selected = json.loads((root / "selection.json").read_text())["current"]
    if p.get("selected") and selected != p["selected"]:
        raise RuntimeError("selection_changed")
    m = runpy.run_path(
        str(pathlib.Path(selected).parents[1] / "ops/planner_release.py")
    )
    r = m["Release"](pathlib.Path(selected))
    assert r.root == root
    if "when_idle" not in inspect.signature(m["maintain"]).parameters:
        raise RuntimeError("maintenance_operator_upgrade_required")
    source = pathlib.Path(r.runtime["directory"])
    recovery = root / "state" / ("retention-recovery-" + p["owner"][:8])
    sys.path[:0] = [str(r.path / "src"), str(r.path / "ops")]
    from planner_maintenance import (
        recovery_marker,
        recovery_owner_file,
        remove_recovery,
    )

    from linker_engine.planning.canonical import encode
    from linker_engine.planning.dependencies import cas_lock

    def marker() -> dict[str, Any] | None:
        return recovery_marker(
            recovery, p["owner"], pwd.getpwnam(r.spec["user"]).pw_uid
        )

    def ready() -> dict[str, Any]:
        identity: dict[str, Any] = r.probe()
        if not r.ready(identity):
            raise RuntimeError("pair_not_ready")
        return identity

    def service_uid() -> None:
        account = pwd.getpwnam(r.spec["user"])
        os.setgroups([])
        os.setgid(account.pw_gid)
        os.setuid(account.pw_uid)

    action = p["action"]
    if action == "plan":
        identity = ready()
        control = r.operator("control", "status")
        result: dict[str, Any] = {
            "selected": selected,
            "runtime": identity["runtime_sha256"],
            "recovery": marker(),
            "recovery_seconds": 12 * r.spec["start_seconds"]
            + r.spec["stop_seconds"]
            + r.policy["drain_timeout_seconds"]
            + 10,
        }
        result["bounded_collection"] = (
            "collect_seconds" in inspect.signature(m["maintain"]).parameters
        )
        if control["draining"] or control["pending"]:
            result.update(status="busy")
        else:
            # The retention scan shares this invocation's alarm-bounded budget; the
            # operator subprocess timeout must follow the same deadline instead of
            # the 30-second service-start budget, which a grown CAS outlives cold.
            scan_budget = max(1.0, work_deadline - time.monotonic() - 5)
            os.nice(10)
            plan = r.operator("retention", timeout=scan_budget)
            result.update(
                status="idle",
                plan={
                    k: plan[k]
                    for k in ["candidate_count", "candidate_bytes", "temporary_count"]
                },
            )
    elif action == "snapshot":
        ready()
        control = r.operator("control", "status")
        if control["draining"] or control["pending"]:
            raise RuntimeError("busy_before_snapshot")
        service_uid()
        with cas_lock(source / "blobs", exclusive=False):
            c = sqlite3.connect(
                (source / "workspace.sqlite").as_uri() + "?mode=ro", uri=True
            )
            target = sqlite3.connect(":memory:")
            try:
                c.backup(target)
                database = target.serialize()
            finally:
                target.close()
                c.close()
            sizes = {}
            for prefix in sorted((source / "blobs").iterdir()):
                if re.fullmatch("[a-f0-9]{2}", prefix.name):
                    assert prefix.is_dir() and prefix.resolve() == prefix
                    for item in sorted(prefix.iterdir()):
                        if re.fullmatch("[a-f0-9]{64}", item.name):
                            assert (
                                item.is_file()
                                and item.resolve() == item
                                and item.name[:2] == prefix.name
                            )
                            sizes[item.name] = item.stat().st_size
            manifest = encode(
                {
                    "schema": 1,
                    "database_sha256": hashlib.sha256(database).hexdigest(),
                    "blobs": [sha for sha in sorted(sizes)],
                }
            )
            missing = sorted(set(sizes) - set(p["known"]))
            header = json.dumps(
                {
                    "database_bytes": len(database),
                    "manifest_bytes": len(manifest),
                    "sizes": sizes,
                    "missing": missing,
                }
            ).encode()
            out = sys.stdout.buffer
            out.write(struct.pack(">I", len(header)) + header + database + manifest)
            for sha in missing:
                with (source / "blobs" / sha[:2] / sha).open("rb") as blob_stream:
                    shutil.copyfileobj(blob_stream, out, 1024 * 1024)
            out.flush()
            if sys.stdin.buffer.readline() != b"verified\n":
                raise RuntimeError("snapshot_not_acknowledged")
            out.write(b"ACKED\n")
            out.flush()
        sys.exit(0)
    elif action == "stage":
        with m["locked"](root):
            if marker() is not None:
                raise RuntimeError("previous_recovery_requires_cleanup")
            service_uid()
            created = False
            owned = False
            owner_file = recovery_owner_file(recovery, p["owner"])
            try:
                with cas_lock(source / "blobs", exclusive=False):
                    note = {
                        "owner": p["owner"],
                        "database_sha256": p["database_sha256"],
                        "manifest_sha256": p["manifest_sha256"],
                    }
                    # Publish ownership before any directory/data; a partial marker
                    # with no directory is reconstructable and never grants tree deletion.
                    with owner_file.open("x") as f:
                        owned = True
                        os.chmod(owner_file, 0o600)
                        f.write(json.dumps(note))
                        f.flush()
                        os.fsync(f.fileno())
                    recovery.mkdir(mode=0o700)
                    created = True
                    seen = set()
                    with __import__("tarfile").open(
                        fileobj=sys.stdin.buffer, mode="r|"
                    ) as tar:
                        for item in tar:
                            assert (
                                item.isfile()
                                and item.name in {"workspace.sqlite", "backup.json"}
                                and item.name not in seen
                            )
                            seen.add(item.name)
                            entry = recovery / item.name
                            with entry.open("xb") as f:
                                os.chmod(entry, 0o600)
                                f.write(tar.extractfile(item).read())
                                f.flush()
                                os.fsync(f.fileno())
                    assert seen == {"workspace.sqlite", "backup.json"}
                    assert (
                        hashlib.sha256(
                            (recovery / "workspace.sqlite").read_bytes()
                        ).hexdigest()
                        == p["database_sha256"]
                    )
                    assert (
                        hashlib.sha256(
                            (recovery / "backup.json").read_bytes()
                        ).hexdigest()
                        == p["manifest_sha256"]
                    )
                    manifest = json.loads((recovery / "backup.json").read_text())
                    (recovery / "blobs").mkdir(mode=0o700)
                    for sha in manifest["blobs"]:
                        assert re.fullmatch("[a-f0-9]{64}", sha)
                        old = source / "blobs" / sha[:2] / sha
                        dest = recovery / "blobs" / sha[:2] / sha
                        # Archives can retain bytes already swept from the live CAS.
                        # This invocation's snapshot is fresh, so every declared byte
                        # must still exist; otherwise refuse rather than weaken recovery.
                        assert old.is_file() and old.resolve() == old
                        dest.parent.mkdir(mode=0o700, exist_ok=True)
                        os.link(old, dest)
                    result = {"staged": True}
            except BaseException as error:
                try:
                    if created:
                        shutil.rmtree(recovery)
                    if owned:
                        owner_file.unlink(missing_ok=True)
                except BaseException as cleanup_error:
                    error.add_note(
                        "stage cleanup pending: " + type(cleanup_error).__name__
                    )
                raise
    elif action == "apply":
        pending = marker()
        assert pending and pending["database_sha256"] == p["database_sha256"]
        if "collect_seconds" not in inspect.signature(m["maintain"]).parameters:
            raise RuntimeError("maintenance_operator_upgrade_required")
        seconds = p["collect_seconds"]
        if type(seconds) is not int or seconds <= 0:
            raise ValueError("invalid_collection_budget")
        result = m["maintain"](
            r,
            apply=True,
            recovery=recovery,
            when_idle=True,
            work_deadline=work_deadline,
            collect_seconds=seconds,
        )
        ready()
        control = r.operator("control", "status")
        result["restored"] = not control["draining"]
    elif action == "cleanup":
        with m["locked"](root):
            ready()
            result = remove_recovery(
                recovery, p["owner"], p, pwd.getpwnam(r.spec["user"]).pw_uid
            )
    else:
        raise RuntimeError("unknown_maintenance_action")
    print(json.dumps(result))


if __name__ == "__main__":
    main()
