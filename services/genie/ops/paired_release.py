"""Publish a prepared Genie runtime with one native knowledge generation.

No staging, dependency installation, Engine action or scheduler management occurs.
Run from the final immutable Mac source, with the existing scheduler paused.
A private journal retains only the exact lease for ACK recovery, never account keys.
"""

from __future__ import annotations

import argparse
import fcntl
import json
import os
import re
import runpy
import shlex
import subprocess
import sys
import time
from collections.abc import Callable, Sequence
from pathlib import Path
from typing import TYPE_CHECKING, Any, Protocol
from urllib.request import urlopen

if TYPE_CHECKING:
    from linker_genie.embedding import Embedder, Passage

if __package__ in {None, ""} and "__file__" in globals():
    sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

UNITS = ("linker-genie.service", "linker-genie-judge.service")
HEALTH_URL = "http://127.0.0.1:8902/health"
# gate.py documents the loopback port. The application itself took about 7 s to
# finish startup during the 2026-11-05 activation (journal 03:14:21 -> 03:14:28);
# 20 s bounds connection refusals at roughly twice that measured startup.
HEALTH_STARTUP_TIMEOUT_SECONDS = 20.0
HEALTH_ATTEMPT_TIMEOUT_SECONDS = 1.0
HEALTH_RETRY_DELAY_SECONDS = 0.25
# A local interpreter import needs no network. 10 s bounds a broken candidate
# without leaving the pre-stop check hanging on the release lock.
IMPORT_TIMEOUT_SECONDS = 10
# ops/activate.sh uses 3 s because the judge validates its settings at start
# and exits within about a second when they are missing; recheck after that.
POST_START_SETTLE_SECONDS = 3.0


class CachedEmbedder:
    """The complete native encoder interface, refusing every computed vector."""

    def __init__(self, underlying: Embedder | None = None) -> None:
        from linker_genie.embedding import GeminiEmbedder

        encoder = underlying or GeminiEmbedder
        self.fingerprint = encoder.fingerprint
        self.model = encoder.model
        self.dimensions = encoder.dimensions

    def embed_documents(self, passages: Sequence[Passage]) -> list[bytes]:
        raise RuntimeError("paired cached-only release refused missing embeddings")

    def embed_query(self, text: str) -> bytes:
        raise RuntimeError("paired cached-only release refused query embedding")


def running(root: Path, version: str) -> dict[str, int]:
    """Prove both actual processes run from the selected immutable release."""
    result = {}
    for unit in UNITS:
        observed = subprocess.run(
            ["systemctl", "show", unit, "--property=MainPID,ActiveState,SubState"],
            check=True,
            capture_output=True,
            text=True,
            timeout=10,
        )
        fields = dict(
            line.split("=", 1) for line in observed.stdout.splitlines() if "=" in line
        )
        pid = int(fields.get("MainPID", "0"))
        if (
            fields.get("ActiveState") != "active"
            or fields.get("SubState") != "running"
            or pid < 1
        ):
            raise RuntimeError("Genie process is not running")
        if Path(f"/proc/{pid}/cwd").resolve(strict=True) != (root / version).resolve():
            raise RuntimeError("Genie process cwd differs from the selected runtime")
        result[unit] = pid
    return result


def identity(source: Path) -> dict[str, str]:
    """Measure source bytes, independent of deployment metadata or a live index."""
    return {
        "recipe": runpy.run_path(str(source / "index/preparation.py"))[
            "recipe_revision"
        ](source),
        "serving": runpy.run_path(str(source / "src/linker_genie/preparation.py"))[
            "serving_revision"
        ](source),
    }


def application_health(expected_serving: str) -> None:
    """Require the running API process and its actual immutable release identity."""
    deadline = time.monotonic() + HEALTH_STARTUP_TIMEOUT_SECONDS
    last_startup_error: BaseException | None = None
    while True:
        remaining = deadline - time.monotonic()
        if remaining <= 0:
            raise RuntimeError(
                "Genie API health did not complete startup within its bounded window"
            ) from last_startup_error
        try:
            with urlopen(
                HEALTH_URL,
                timeout=min(HEALTH_ATTEMPT_TIMEOUT_SECONDS, remaining),
            ) as response:
                value = json.load(response)
        except (OSError, TimeoutError) as error:
            # Connection refusal and transient HTTP errors are startup behavior;
            # a response with the wrong identity is checked below and never retried.
            last_startup_error = error
            delay = min(HEALTH_RETRY_DELAY_SECONDS, remaining)
            if delay > 0:
                time.sleep(delay)
            continue
        if value != {"status": "ok", "serving_revision": expected_serving}:
            raise RuntimeError("Genie API health or serving identity differs")
        return


def check_import(source: Path) -> None:
    """Import both real entry modules and verify their files in this release."""
    # The child only reports module paths; this parent performs every comparison,
    # so inherited PYTHON* flags or a stripped child assert cannot weaken it.
    probe = (
        "import json\n"
        "import linker_genie, linker_genie.app, linker_genie.quality.worker\n"
        "print(json.dumps({"
        "'package': linker_genie.__file__, "
        "'api': linker_genie.app.__file__, "
        "'judge': linker_genie.quality.worker.__file__}))\n"
    )
    result = subprocess.run(
        [
            str(source / ".venv/bin/python"),
            "-c",
            probe,
        ],
        check=False,
        capture_output=True,
        text=True,
        timeout=IMPORT_TIMEOUT_SECONDS,
        env={"PATH": os.defpath, "PYTHONDONTWRITEBYTECODE": "1"},
    )
    if result.returncode != 0:
        raise RuntimeError("candidate runtime cannot import both Genie entry modules")
    try:
        observed = json.loads(result.stdout)
    except ValueError as error:
        raise RuntimeError(
            "candidate import probe returned no module identity"
        ) from error
    expected = {
        "package": source / "src/linker_genie/__init__.py",
        "api": source / "src/linker_genie/app.py",
        "judge": source / "src/linker_genie/quality/worker.py",
    }
    for name, relative in expected.items():
        actual = Path(str(observed.get(name, ""))).resolve(strict=False)
        if actual != relative.resolve(strict=False):
            raise RuntimeError(
                "candidate import resolves a module from another release"
            )


def remote(request: dict[str, Any]) -> dict[str, Any]:
    """Stdlib-only VPS operation; current is changed only under selector CAS."""
    root = Path(request["runtime_root"])
    candidate, previous = request["candidate"], request["previous"]
    for name in (candidate, previous):
        if not isinstance(name, str) or not re.fullmatch(
            r"[0-9]{8}T[0-9]{12}Z(?:-[0-9a-f]{8,40})?", name
        ):
            raise ValueError("invalid prepared runtime version")
    if not root.is_absolute() or root.is_symlink():
        raise ValueError("invalid runtime root or pair")
    index_only = candidate == previous
    for name in (candidate, previous):
        source = root / name
        if source.is_symlink() or not source.is_dir():
            raise ValueError("prepared runtime must be an existing real directory")
        if not (source / ".venv/bin/python").is_file():
            raise ValueError("prepared runtime has no installed interpreter")
    if request["action"] == "restore":
        # A damaged candidate must never prevent rollback. The restore target is
        # measured instead and rechecked after the switch below.
        measured = identity(root / previous)
    else:
        measured = identity(root / candidate)
        if (index_only and measured["serving"] != request["identity"]["serving"]) or (
            not index_only and measured != request["identity"]
        ):
            raise ValueError("prepared VPS runtime differs from the final Mac source")
    selector = root / "current"
    if not selector.is_symlink():
        raise ValueError("runtime selector must be a symlink")

    def selected() -> str:
        target = selector.resolve(strict=True)
        if target.parent != root.resolve() or target.name not in (previous, candidate):
            raise RuntimeError("runtime selector changed outside the expected pair")
        return target.name

    if request["action"] == "status":
        receipt: dict[str, Any] = {"current": selected(), **measured}
        if index_only:
            receipt["pids"] = running(root, selected())
        return receipt
    if request["action"] not in {"activate", "restore"}:
        raise ValueError("unknown runtime action")
    if index_only:
        pids = running(root, selected())
        if request["action"] == "activate":
            check_import(root / candidate)
            application_health(measured["serving"])
        return {"current": selected(), "pids": pids, **measured}
    with (root / ".paired-release.lock").open("a") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        live = selected()
        target = candidate if request["action"] == "activate" else previous
        if live == target and request["action"] == "activate":
            check_import(root / target)
            pids = running(root, live)
            application_health(measured["serving"])
            return {"current": live, "pids": pids, **measured}
        target_identity = measured
        previous_identity = identity(root / previous)
        if request["action"] == "activate":
            if identity(root / candidate) != measured:
                raise RuntimeError(
                    "prepared candidate changed before runtime selection"
                )
            check_import(root / candidate)
        else:
            target_identity = previous_identity
        # The prepared unit definitions must continue to execute the selector,
        # not an old absolute release or an unrelated service.
        for unit in UNITS:
            result = subprocess.run(
                ["systemctl", "show", unit, "--property=ExecStart", "--value"],
                check=True,
                capture_output=True,
                text=True,
                timeout=10,
            )
            if str(root / "current") + "/.venv/bin/" not in result.stdout:
                raise RuntimeError("Genie unit does not execute this runtime selector")
            if request["action"] == "activate":
                subprocess.run(
                    ["systemctl", "is-active", "--quiet", unit], check=True, timeout=10
                )

        def select(version: str) -> None:
            temporary = root / f".paired-current-{os.getpid()}"
            try:
                temporary.symlink_to(version)
                os.replace(temporary, selector)
            finally:
                temporary.unlink(missing_ok=True)

        service_touched = False
        try:
            service_touched = True
            subprocess.run(["systemctl", "stop", *UNITS], check=True, timeout=45)
            select(target)
            subprocess.run(["systemctl", "start", *UNITS], check=True, timeout=45)
            time.sleep(POST_START_SETTLE_SECONDS)
            for unit in UNITS:
                subprocess.run(
                    ["systemctl", "is-active", "--quiet", unit], check=True, timeout=10
                )
            if (
                request["action"] == "activate"
                and identity(root / candidate) != measured
            ):
                raise RuntimeError("prepared source changed during runtime selection")
            if identity(root / target) != target_identity:
                raise RuntimeError("selected runtime changed during runtime selection")
            pids = running(root, target)
            application_health(target_identity["serving"])
            return {"current": selected(), "pids": pids, **measured}
        except BaseException as failure:
            if request["action"] != "activate" or not service_touched:
                raise
            try:
                try:
                    subprocess.run(
                        ["systemctl", "stop", *UNITS], check=False, timeout=45
                    )
                except subprocess.TimeoutExpired:
                    pass
                select(previous)
                subprocess.run(["systemctl", "start", *UNITS], check=True, timeout=45)
                time.sleep(POST_START_SETTLE_SECONDS)
                running(root, previous)
                if identity(root / previous) != previous_identity:
                    raise RuntimeError("previous runtime changed during restore")
                application_health(previous_identity["serving"])
            except BaseException as restore_failure:
                raise RuntimeError(
                    f"activation failed ({type(failure).__name__}); "
                    f"automatic restore also failed ({type(restore_failure).__name__})"
                ) from failure
            raise


class Runtime:
    def __init__(self, host: str, request: dict[str, Any]) -> None:
        self.host, self.request = host, request

    def call(self, action: str) -> dict[str, Any]:
        # Ship this reviewed stdlib helper in memory. No remote file, credential
        # argument, persistent tunnel or dependency installation is introduced.
        program = Path(__file__).read_text()
        command = "python3 -c " + shlex.quote(program) + " --remote"
        result = subprocess.run(
            ["ssh", "-o", "BatchMode=yes", "--", self.host, command],
            input=json.dumps({**self.request, "action": action}),
            capture_output=True,
            text=True,
            check=False,
            timeout=150,
        )
        if result.returncode:
            raise RuntimeError(
                f"runtime.{action} failed; inspect exact selector and Genie unit state"
            )
        value: dict[str, Any] = json.loads(result.stdout)
        if value.get("current") not in {
            self.request["candidate"],
            self.request["previous"],
        }:
            raise RuntimeError("invalid remote runtime receipt")
        return value


def save(path: Path, value: dict[str, Any]) -> None:
    """One bounded private lease journal; never overwrite another task's file."""
    temporary = path.with_suffix(path.suffix + ".next")
    fd = os.open(temporary, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
    try:
        with os.fdopen(fd, "w") as stream:
            json.dump(value, stream)
            stream.flush()
            os.fsync(stream.fileno())
        os.replace(temporary, path)
    finally:
        temporary.unlink(missing_ok=True)


def read_native_ready(host: str, wp_root: str) -> dict[str, Any]:
    """Privileged existing SSH/WP-CLI read, projecting no lease capability."""
    php = r"""<?php
$state = get_option(\Linker\Commerce\Products\Publication\PreparationJobs::OPTION, array());
$job = $state['knowledge'] ?? array();
$keys = array('job_id','worker_id','status','source_revision','model_identity_revision',
 'recipe_revision','loaded_revision','loaded_model_identity_revision','loaded_recipe_revision',
 'index_version','activation_epoch','loaded_activation_epoch','expected_serving_revision',
 'serving_revision','lease_expires_at','loaded_products','materialization_complete',
 'preparation_complete','unprepared_documents');
$manifest = \Linker\Commerce\Products\Publication::manifest();
echo wp_json_encode(array('job'=>array_intersect_key($job,array_flip($keys)),
 'lease_token_present'=>isset($job['lease_token']),
 'current_source'=>$manifest['source_revision'],
 'current_model_identity'=>$manifest['model_identity_revision']));
"""
    command = shlex.join(["/usr/local/bin/wp", "--path=" + wp_root, "eval-file", "-"])
    result = subprocess.run(
        ["ssh", "-o", "BatchMode=yes", "--", host, command],
        input=php,
        capture_output=True,
        text=True,
        check=False,
        timeout=90,
    )
    if result.returncode:
        raise RuntimeError("native_ready SSH/WP readback failed")
    value: dict[str, Any] = json.loads(result.stdout)
    return value


def validate_ready(
    state: dict[str, Any], proof: dict[str, Any], loaded: dict[str, Any]
) -> None:
    """An expired capability/409 is never evidence; compare durable native ACK."""
    job, acknowledged = state["job"], proof.get("job", {})
    identities = state["request"]["identity"]
    expected = {
        "job_id": job["job_id"],
        "worker_id": state["worker_id"],
        "status": "ready",
        "source_revision": job["source_revision"],
        "loaded_revision": job["source_revision"],
        "model_identity_revision": job["model_identity_revision"],
        "loaded_model_identity_revision": job["model_identity_revision"],
        "recipe_revision": identities["recipe"],
        "loaded_recipe_revision": identities["recipe"],
        "expected_serving_revision": identities["serving"],
        "serving_revision": identities["serving"],
        "activation_epoch": job["activation_epoch"],
        "loaded_activation_epoch": job["activation_epoch"],
        "index_version": state["index"]["version"],
        "lease_expires_at": 0,
    }
    actual_expected = {
        key: expected[key]
        for key in (
            "source_revision",
            "model_identity_revision",
            "recipe_revision",
            "expected_serving_revision",
            "serving_revision",
            "activation_epoch",
            "index_version",
        )
    }
    if (
        proof.get("lease_token_present") is not False
        or proof.get("current_source") != job["source_revision"]
        or proof.get("current_model_identity") != job["model_identity_revision"]
        or any(acknowledged.get(key) != value for key, value in expected.items())
        or any(loaded.get(key) != value for key, value in actual_expected.items())
    ):
        raise RuntimeError(
            "durable native ready identity differs from this exact release"
        )
    products = {
        str(row["product_id"]): row["product_revision"] for row in loaded["products"]
    }
    native_products = acknowledged.get("loaded_products")
    if native_products == []:
        native_products = {}
    if products != native_products:
        raise RuntimeError(
            "durable native ready products differ from actual loaded products"
        )
    for key in (
        "materialization_complete",
        "preparation_complete",
        "unprepared_documents",
    ):
        if acknowledged.get(key) != loaded.get(key):
            raise RuntimeError(
                "durable native ready coverage differs from actual loaded coverage"
            )
    if loaded.get("materialization_complete") is not True:
        raise RuntimeError("actual loaded generation is not materialized")


class RuntimeControl(Protocol):
    def call(self, action: str) -> dict[str, Any]: ...


class GuardRejected(RuntimeError):
    """The explicitly supplied pre-activation guard refused this candidate."""


class PairedPublisher:
    def __init__(
        self,
        runtime: RuntimeControl,
        journal: Path,
        state: dict[str, Any],
        loaded: Any,
        guard: Callable[[Path, dict[str, Any], int], None] | None = None,
    ) -> None:
        self.runtime, self.journal, self.state = runtime, journal, state
        self.loaded = loaded
        self.guard = guard

    def __call__(self, *args: Any, **kwargs: Any) -> dict[str, Any]:
        from publish_index import (
            ActivationOutcomeUnconfirmed,
            NativeVerificationRejected,
            PreActivationDeferred,
            publish,
        )

        hook_returned = False
        hook_started = False
        manifest = json.loads((Path(args[0]) / "manifest.json").read_text())
        self.state["index"] = {
            "version": manifest["version"],
            "sha256": manifest["file"]["sha256"],
        }
        save(self.journal, self.state)

        def switch() -> None:
            nonlocal hook_returned, hook_started
            hook_started = True
            self.state["phase"] = "runtime_switch"
            save(self.journal, self.state)
            if self.guard is not None:
                if self.loaded() != self.state["before_loaded"]:
                    raise RuntimeError("the original loaded pair changed before review")
                try:
                    self.guard(
                        Path(args[0]),
                        self.state["before_loaded"],
                        self.state["job"]["activation_epoch"],
                    )
                except (Exception, SystemExit) as error:
                    trace = error.__traceback__
                    while trace is not None and trace.tb_next is not None:
                        trace = trace.tb_next
                    location = "unknown"
                    if trace is not None:
                        filename = Path(trace.tb_frame.f_code.co_filename).name
                        if re.fullmatch(r"[A-Za-z0-9_.-]{1,97}\.py", filename):
                            location = f"{filename}:{trace.tb_lineno}"
                    print(
                        f"pre-activation guard refused: {type(error).__name__} at {location}",
                        file=sys.stderr,
                        flush=True,
                    )
                    raise GuardRejected("pre-activation guard refused") from error
            self.runtime.call("activate")
            # Persist before publish can send any activation request. An
            # interrupted/lost response is now conservative, never rolled back.
            self.state["phase"] = "activation_possible"
            save(self.journal, self.state)
            hook_returned = True

        try:
            result: dict[str, Any] = publish(*args, **kwargs, before_activate=switch)
        except BaseException as error:
            if not hook_returned or isinstance(error, NativeVerificationRejected):
                self.runtime.call("restore")
                if self.loaded() != self.state["before_loaded"]:
                    raise RuntimeError(
                        "old runtime restored but old loaded pair is unconfirmed"
                    ) from error
                self.state["phase"] = "restored_before_activation"
                save(self.journal, self.state)
                expiry = self.state.get("job", {}).get("lease_expires_at")
                if (
                    hook_started
                    and not hook_returned
                    and isinstance(error, GuardRejected)
                    and type(expiry) is int
                    and expiry > time.time() + 1
                ):
                    raise PreActivationDeferred(expiry) from error
            raise
        self.state["phase"] = "activated"
        try:
            save(self.journal, self.state)
        except OSError as error:
            raise ActivationOutcomeUnconfirmed(
                "activation confirmed; lease journal update failed"
            ) from error
        return result


def reuse_digest(path: Path, version: str, epoch: int) -> tuple[int, str]:
    """Compare existing chunk and vector bytes independently of lease metadata."""
    import hashlib
    import sqlite3
    from contextlib import closing

    import sqlite_vec

    from linker_genie.embedding import GeminiEmbedder

    with closing(
        sqlite3.connect(f"{path.resolve(strict=True).as_uri()}?mode=ro", uri=True)
    ) as db:
        db.enable_load_extension(True)
        sqlite_vec.load(db)
        db.enable_load_extension(False)
        meta = dict(db.execute("SELECT key,value FROM meta"))
        if (
            meta["version"] != version
            or int(meta["activation_epoch"]) != epoch
            or json.loads(meta["embedding_fingerprint"]) != GeminiEmbedder.fingerprint
        ):
            raise RuntimeError("reuse requires the exact Gemini generation")
        chunks = dict(
            db.execute("SELECT rowid, json_array(id,header,text) FROM chunks")
        )
        rows = []
        for row, vector in db.execute("SELECT rowid,embedding FROM chunks_vec"):
            if row not in chunks or len(vector) != 4 * GeminiEmbedder.dimensions:
                raise RuntimeError("invalid vector in Gemini generation")
            rows.append(hashlib.sha256(chunks.pop(row).encode() + vector).digest())
        if chunks or not rows:
            raise RuntimeError("incomplete Gemini generation")
        return len(rows), hashlib.sha256(b"".join(sorted(rows))).hexdigest()


def verify_projections(
    expected: str, directory: Path, before: dict[str, Any], epoch: int
) -> None:
    """Verify every candidate chunk and vector against the offline review."""
    count, digest = reuse_digest(directory / "index.sqlite", directory.name, epoch)
    if digest != expected or epoch <= before["activation_epoch"]:
        raise RuntimeError("paired projection digest or epoch differs from review")
    print(
        json.dumps({"reviewed_vectors": count, "chunk_vector_sha256": digest}),
        flush=True,
    )


def verify_reuse(
    original: Path, directory: Path, before: dict[str, Any], epoch: int
) -> None:
    old = reuse_digest(original, before["index_version"], before["activation_epoch"])
    new = reuse_digest(directory / "index.sqlite", directory.name, epoch)
    if old != new or epoch <= before["activation_epoch"]:
        raise RuntimeError("paired generation did not retain existing vectors")
    print(
        json.dumps({"reused_vectors": new[0], "chunk_vector_sha256": new[1]}),
        flush=True,
    )


def main(
    argv: list[str] | None = None,
    *,
    guard: Callable[[Path, dict[str, Any], int], None] | None = None,
) -> int:
    from install_publication_worker import load_private_environment

    env_parser = argparse.ArgumentParser(add_help=False)
    env_parser.add_argument("--env-file", type=Path)
    env_args, _ = env_parser.parse_known_args(argv)
    if env_args.env_file is not None:
        load_private_environment(env_args.env_file)
    import publication_worker as worker_module
    from index import build, inventory
    from linker_genie.preparation import RUNTIME_SERVING_REVISION

    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--env-file",
        type=Path,
        help="Existing mode-0600 worker environment; never printed",
    )
    parser.add_argument(
        "command",
        choices=[
            "preflight",
            "publish",
            "resume-ack",
            "resume-candidate",
            "confirm-ready",
        ],
    )
    parser.add_argument(
        "--wp-host", help="Existing privileged WordPress SSH alias; confirm-ready only"
    )
    parser.add_argument(
        "--wp-root", help="Verified existing WordPress root; confirm-ready only"
    )
    cached = parser.add_mutually_exclusive_group()
    cached.add_argument(
        "--recompile-from",
        type=Path,
        help="Recompile reviewed projections from the sealed active native inputs",
    )
    parser.add_argument(
        "--projection-sha256",
        help="Offline digest of the complete reviewed chunk and vector set",
    )
    cached.add_argument(
        "--verify-reuse",
        type=Path,
        help="Require byte-identical chunks and vectors from the current local index",
    )
    parser.add_argument("--host", required=True)
    parser.add_argument("--runtime-root", default="/opt/linker-genie")
    parser.add_argument("--candidate", required=True)
    parser.add_argument("--previous", required=True)
    parser.add_argument("--journal", type=Path, required=True)
    parser.add_argument("--loaded-url", required=True)
    parser.add_argument("--worker-id", required=True)
    parser.add_argument("--lease-seconds", type=int, default=7200)
    parser.add_argument(
        "--rest-config", type=Path, default=inventory.DEFAULT_REST_CONFIG
    )
    args = parser.parse_args(argv)
    if (args.recompile_from is None) != (args.projection_sha256 is None) or (
        args.projection_sha256 is not None
        and not re.fullmatch(r"[0-9a-f]{64}", args.projection_sha256)
    ):
        parser.error(
            "--recompile-from and a valid --projection-sha256 must be supplied together"
        )
    original = args.verify_reuse or args.recompile_from
    if original is not None:
        from functools import partial

        if guard is not None:
            raise ValueError("cannot replace an existing publication guard")
        if args.recompile_from is not None:
            guard = partial(verify_projections, args.projection_sha256)
        else:
            guard = partial(verify_reuse, original.resolve(strict=True))
    index_only = args.candidate == args.previous
    if index_only and args.command == "publish" and guard is None:
        raise ValueError("index-only publication requires a pre-activation guard")
    if args.command == "resume-candidate" and guard is None:
        raise ValueError(
            "candidate recovery requires the operator's pre-activation guard"
        )
    source = Path(__file__).resolve().parents[1]
    measured = identity(source)
    if measured["serving"] != RUNTIME_SERVING_REVISION:
        raise RuntimeError("imported runtime does not belong to this Mac source")
    request = {
        "runtime_root": args.runtime_root,
        "candidate": args.candidate,
        "previous": args.previous,
        "identity": measured,
    }
    runtime = Runtime(args.host, request)
    selected = runtime.call("status")
    native = None
    before = None
    if original is not None and args.command in (
        "preflight",
        "publish",
        "resume-candidate",
    ):
        from index.native_reuse import read_native
        from index.paths import PARSED_DIR, PDF_DIR
        from publish_index import release

        before = worker_module.read_loaded(
            args.loaded_url, os.environ["GENIE_SERVICE_TOKEN"], args.host
        )
        root = str(Path(args.runtime_root) / "index")
        active = release(args.host, "status", root, "--locked", timeout=30)
        native = read_native(
            original,
            before,
            active,
            PDF_DIR,
            PARSED_DIR,
        )
        native.projection_digest = args.projection_sha256
        if native.origin.rstrip("/") != inventory.RestClient(
            args.rest_config
        ).base.rstrip("/"):
            raise RuntimeError("original corpus belongs to another site")
    if args.command == "preflight":
        if native is not None and before is not None:
            count, digest = reuse_digest(
                original, before["index_version"], before["activation_epoch"]
            )
            selected.update(
                original_vectors=count,
                chunk_vector_sha256=digest,
                native_chunks=len(native.chunked.chunks),
                original_documents=len(native.chunked.documents),
            )
        print(json.dumps(selected))
        return 0
    if not args.journal.is_absolute() or not args.journal.parent.is_dir():
        raise ValueError("lease journal needs an existing private absolute parent")
    if args.journal.parent.stat().st_mode & 0o077:
        raise ValueError("lease journal parent must be private")
    state: dict[str, Any] = {
        "request": request,
        "host": args.host,
        "worker_id": args.worker_id,
        "phase": "prepared",
    }
    if original is not None:
        state["reuse"] = str(original.resolve(strict=True))
    if args.projection_sha256 is not None:
        state["projection_sha256"] = args.projection_sha256
    if args.command == "publish":
        if args.journal.exists() or selected["current"] != args.previous:
            raise RuntimeError(
                "publish requires a new journal and the original selector"
            )
    else:
        if args.journal.is_symlink() or args.journal.stat().st_mode & 0o077:
            raise ValueError("lease journal must be a private regular file")
        expected_reuse = state.get("reuse")
        state = json.loads(args.journal.read_text())
        if (
            state.get("reuse") != expected_reuse
            or state.get("projection_sha256") != args.projection_sha256
        ):
            raise RuntimeError("recovery must preserve the original corpus guard")
        if any(
            state.get(k) != v
            for k, v in (
                ("request", request),
                ("host", args.host),
                ("worker_id", args.worker_id),
            )
        ):
            raise RuntimeError("recovery belongs to a different release")
        expected_current = (
            args.previous if args.command == "resume-candidate" else args.candidate
        )
        expected_phases = (
            {"restored_before_activation"}
            if args.command == "resume-candidate"
            else {"activation_possible", "activated", "ready"}
        )
        if (
            selected["current"] != expected_current
            or state.get("phase") not in expected_phases
        ):
            raise RuntimeError(
                "recovery requires the expected runtime selector and journal phase"
            )
        if args.command == "resume-candidate" and (
            not isinstance(state.get("index"), dict)
            or not isinstance(state["index"].get("version"), str)
            or not re.fullmatch(r"[a-f0-9]{64}", str(state["index"].get("sha256", "")))
        ):
            raise RuntimeError("deferred generation identity is missing")

    if args.command == "confirm-ready":
        from publish_index import _inspect_activation

        if not args.wp_host or not args.wp_root or not Path(args.wp_root).is_absolute():
            raise ValueError(
                "confirm-ready requires the privileged WP SSH alias and absolute root"
            )
        jobs = os.environ["LINKER_PUBLICATION_JOBS_URL"].rstrip("/")
        activation = {
            "verify_url": jobs + "/claim",
            "epoch": state["job"]["activation_epoch"],
            "job_id": state["job"]["job_id"],
            "source_revision": state["job"]["source_revision"],
            "model_identity_revision": state["job"]["model_identity_revision"],
            "recipe_revision": measured["recipe"],
            "serving_revision": measured["serving"],
        }
        proof = read_native_ready(args.wp_host, args.wp_root)
        loaded = worker_module.read_loaded(
            args.loaded_url, os.environ["GENIE_SERVICE_TOKEN"], args.host
        )
        _inspect_activation(
            args.host,
            str(Path(args.runtime_root) / "index"),
            state["index"]["version"],
            state["index"]["sha256"],
            activation,
        )
        validate_ready(state, proof, loaded)
        if (
            read_native_ready(args.wp_host, args.wp_root) != proof
            or runtime.call("status")["current"] != args.candidate
        ):
            raise RuntimeError(
                "native ready proof or runtime selector changed during confirmation"
            )
        args.journal.unlink()
        print("paired_release native_ready_confirmed=true")
        return 0

    class ReleaseWorker(worker_module.Worker):
        def claim(
            self,
            loaded_receipt: dict[str, Any] | None = None,
            loaded_unavailable: bool = False,
        ) -> dict[str, Any] | None:
            if args.command in {"resume-ack", "resume-candidate"}:
                # Verify the recorded exact lease; never call ordinary claim,
                # which could mint a replacement job after expiry/source change.
                job: dict[str, Any] = state["job"]
                self._active_job = job
                activation = self.activation()
                response = self.client.post(
                    self.jobs + "/claim", json=activation["verify_body"]
                )
                response.raise_for_status()
                if response.json().get("verified") is not True:
                    raise RuntimeError("same native lease is no longer available")
                if args.command == "resume-candidate":
                    if loaded_unavailable or loaded_receipt != state.get(
                        "before_loaded"
                    ):
                        raise RuntimeError(
                            "the original loaded pair changed during review"
                        )
                    return job
                from publish_index import _inspect_activation

                activation.update(
                    loaded_url=args.loaded_url,
                    service_token=os.environ["GENIE_SERVICE_TOKEN"],
                )
                _inspect_activation(
                    args.host,
                    str(Path(args.runtime_root) / "index"),
                    state["index"]["version"],
                    state["index"]["sha256"],
                    activation,
                )
                return {**job, "ack_only": True}
            if loaded_unavailable or loaded_receipt is None:
                raise RuntimeError(
                    "paired release requires the actual original loaded pair"
                )
            if before is not None and loaded_receipt != before:
                raise RuntimeError("active release changed before the native claim")
            next_job = super().claim(loaded_receipt, loaded_unavailable)
            if next_job is not None:
                state["before_loaded"] = loaded_receipt
                state["job"] = next_job
                save(args.journal, state)
            return next_job

        def ack(
            self, job: dict[str, Any], loaded: str, *values: Any, **fields: Any
        ) -> None:
            super().ack(
                job,
                loaded,
                *values,
                require_complete=bool(loaded) and not index_only,
                **fields,
            )
            if loaded:
                state["phase"] = "ready"
                save(args.journal, state)

    def cached_embedder(model: str) -> Embedder:
        if native is not None:
            return CachedEmbedder()
        return CachedEmbedder(build.document_embedder(model))

    worker_args = [
        "--host",
        args.host,
        "--root",
        str(Path(args.runtime_root) / "index"),
        "--loaded-url",
        args.loaded_url,
        "--worker-id",
        args.worker_id,
        "--lease-seconds",
        str(args.lease_seconds),
        "--rest-config",
        str(args.rest_config),
    ]
    if args.command == "publish":
        save(args.journal, state)
    result = worker_module.main(
        worker_args,
        publisher=PairedPublisher(
            runtime,
            args.journal,
            state,
            lambda: worker_module.read_loaded(
                args.loaded_url, os.environ["GENIE_SERVICE_TOKEN"], args.host
            ),
            guard=guard,
        ),
        worker_factory=ReleaseWorker,
        embedding_factory=cached_embedder,
        native=native,
        busy_exit=1,
        resume_index=state.get("index") if args.command == "resume-candidate" else None,
    )
    if (
        result == 0
        and state.get("phase") == "ready"
        and runtime.call("status")["current"] == args.candidate
    ):
        args.journal.unlink(missing_ok=True)
    else:
        result = 1
        print(
            "Paired release incomplete: retain journal; inspect activation before recovery.",
            file=sys.stderr,
        )
    return result


if __name__ == "__main__":
    if sys.argv[1:] == ["--remote"]:
        try:
            print(json.dumps(remote(json.load(sys.stdin))))
        except Exception:
            # No subprocess output, environment or secret capability is emitted.
            sys.exit(1)
    else:
        try:
            sys.exit(main())
        except Exception as error:
            from publication_worker import report_failure

            report_failure("paired_release", error)
            print(
                f"paired_release error={type(error).__name__}; inspect private journal and native selector",
                file=sys.stderr,
            )
            sys.exit(1)
