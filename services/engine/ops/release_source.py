"""Standard-library release primitives shared by the Engine and Planner.

No service entrypoint, configuration, state, or shell actions run on import.
The Engine controller also transports this module to its fileless SSH worker.
"""

from __future__ import annotations

import hashlib
import io
import json
import os
import re
import signal
import subprocess
import tarfile
from collections.abc import Callable
from pathlib import Path
from typing import Any

MANIFEST = ".git-source-manifest.json"
ROOTS = {
    "src",
    "schemas",
    "data",
    "ops",
    "pyproject.toml",
    "uv.lock",
    ".python-version",
}


def runtime_environment(values: dict[str, str]) -> dict[str, str]:
    """Apify belongs to assistant investigation, never automatic/runtime tools."""
    return {
        key: value
        for key, value in values.items()
        if not key.upper().startswith("APIFY_")
    }


class OperatorError(RuntimeError):
    def __init__(
        self, args: list[str], stderr: bytes, code: int | None, phase: str
    ) -> None:
        self.stderr = stderr  # private in-memory diagnostic; never printed verbatim
        text = stderr.decode(errors="replace")
        categories = [
            name
            for name, pattern in {
                "ssh_banner_timeout": "banner exchange",
                "connection_refused": "Connection refused",
                "permission_denied": "Permission denied",
                "module_missing": "ModuleNotFoundError",
                "syntax_error": "SyntaxError",
                "lock_mismatch": "lockfile needs to be updated",
            }.items()
            if pattern in text
        ]
        self.diagnostic: dict[str, Any] = {
            "phase": phase,
            "command": Path(args[0]).name,
            "exit_code": code,
            "categories": categories,
            "stderr_bytes": len(stderr),
            "stderr_sha256": hashlib.sha256(stderr).hexdigest(),
            "timeout": code is None,
        }
        if Path(args[0]).name == "systemctl" and args[-1] in {
            "linker-engine.service",
            "linker-engine-feed-sync.service",
            "linker-engine-feed-sync.timer",
        }:
            self.diagnostic["unit"] = args[-1]
        frames = re.findall(
            r'File "[^"\n]*?([A-Za-z0-9_.-]+\.py|<string>)", line ([0-9]+)', text
        )
        if frames:
            self.diagnostic["location"] = frames[-1][0] + ":" + frames[-1][1]
        if Path(args[0]).name == "ssh":
            try:
                remote = json.loads(text)
                keys = {
                    "phase",
                    "error",
                    "command",
                    "exit_code",
                    "categories",
                    "stderr_bytes",
                    "stderr_sha256",
                    "reason",
                    "unit",
                    "location",
                    "timeout",
                }
                if isinstance(remote, dict) and set(remote).issubset(keys):
                    self.diagnostic["remote"] = remote
            except ValueError:
                pass
        super().__init__("bounded release operation failed")


def command(
    args: list[str],
    *,
    env: dict[str, str] | None = None,
    body: bytes | None = None,
    timeout: float = 30,
    phase: str = "release.command",
) -> bytes:
    if phase == "release.command" and Path(args[0]).name == "systemctl":
        phase = "systemd." + args[1]
    # Reap the whole owned group, including uv's interpreter, before cleanup.
    with subprocess.Popen(
        args,
        stdin=subprocess.PIPE if body is not None else None,
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
        env=runtime_environment(dict(os.environ) if env is None else env),
        start_new_session=True,
    ) as child:
        try:
            output, stderr = child.communicate(body, timeout=timeout)
        except subprocess.TimeoutExpired:
            os.killpg(child.pid, signal.SIGKILL)
            _, stderr = child.communicate()
            raise OperatorError(args, stderr, None, phase) from None
        except BaseException:
            os.killpg(child.pid, signal.SIGKILL)
            child.communicate()
            raise
        if child.returncode:
            raise OperatorError(args, stderr, child.returncode, phase)
        return output


def blob_id(data: bytes) -> str:
    return hashlib.sha1(b"blob " + str(len(data)).encode() + b"\0" + data).hexdigest()


def verify_source(path: Path, blobs: dict[str, str]) -> None:
    for name, oid in blobs.items():
        relative = Path(name)
        if relative.is_absolute() or ".." in relative.parts:
            raise ValueError("unsafe source path")
        source = path / relative
        if source.is_symlink() or not source.is_file():
            raise ValueError("source file missing or linked")
        data = source.read_bytes()
        if blob_id(data) != oid:
            raise ValueError("runtime source differs from reviewed Git blobs")
    for name in ROOTS:
        tree = path / name
        if tree.is_symlink():
            raise ValueError("runtime input directory is linked")
        for source in tree.rglob("*") if tree.is_dir() else [tree]:
            if source.is_symlink():
                raise ValueError("runtime input is linked")
            if source.is_file() and str(source.relative_to(path)) not in blobs:
                if "__pycache__" in source.parts and source.suffix == ".pyc":
                    continue
                raise ValueError("untracked runtime input")


def git_blobs(
    repository: Path,
    revision: str,
    *,
    run: Callable[..., bytes],
    predecessor: bool = False,
) -> dict[str, str]:
    if not re.fullmatch("[0-9a-f]{40}", revision):
        raise ValueError("exact reviewed commit required")
    result = {}
    for record in run(
        [
            "git",
            "-C",
            str(repository),
            "ls-tree",
            "-rz",
            revision,
            "--",
            "services/engine",
        ]
    ).split(b"\0"):
        if not record:
            continue
        header, raw = record.split(b"\t", 1)
        mode, kind, oid = header.decode().split()
        name = raw.decode().removeprefix("services/engine/")
        if Path(name).parts[0] not in ROOTS:
            continue
        if kind != "blob" or mode not in {"100644", "100755"}:
            raise ValueError("linked runtime source is forbidden")
        result[name] = oid
    postcodes = "data/plz_eu.csv.gz" in result or (
        predecessor and "data/plz_de.csv.gz" in result
    )
    if not postcodes or not {"pyproject.toml", "uv.lock"}.issubset(result):
        raise ValueError("incomplete runtime including geo data")
    return result


def archive(
    repository: Path,
    revision: str,
    previous_revision: str,
    *,
    operators: dict[str, bytes],
    required: set[str] | None = None,
    directories: set[str] | None = None,
    run: Callable[..., bytes] = command,
) -> bytes:
    """Pack only reviewed bytes. Planner uses the current tree for its baseline."""
    blobs = git_blobs(repository, revision, run=run)
    if (required and not required.issubset(blobs)) or (
        directories
        and not directories.issubset({Path(name).parts[0] for name in blobs})
    ):
        raise ValueError("required release files missing")
    for name, content in operators.items():
        if blob_id(content) != blobs.get("ops/" + name):
            raise ValueError("operator is not the reviewed Git entrypoint")
    prior = (
        blobs
        if revision == previous_revision
        else git_blobs(repository, previous_revision, run=run, predecessor=True)
    )
    manifest = {
        "revision": revision,
        "blobs": blobs,
        "baseline": {"revision": previous_revision, "blobs": prior},
    }
    batch = run(
        ["git", "-C", str(repository), "cat-file", "--batch"],
        body="".join(oid + "\n" for oid in blobs.values()).encode(),
        phase="prepare.git_blob_batch",
    )
    offset = 0
    output = io.BytesIO()
    with tarfile.open(fileobj=output, mode="w", format=tarfile.USTAR_FORMAT) as tar:
        for name, oid in blobs.items():
            end = batch.index(b"\n", offset)
            header = batch[offset:end].decode().split()
            if header[:2] != [oid, "blob"]:
                raise ValueError("Git batch returned a different source object")
            size = int(header[2])
            data = batch[end + 1 : end + 1 + size]
            offset = end + size + 2
            if len(data) != size or blob_id(data) != oid:
                raise ValueError("Git batch source checksum mismatch")
            item = tarfile.TarInfo(name)
            item.size = len(data)
            item.mode = 0o444
            tar.addfile(item, io.BytesIO(data))
        if offset != len(batch):
            raise ValueError("unexpected trailing Git batch output")
        data = json.dumps(manifest).encode()
        item = tarfile.TarInfo(MANIFEST)
        item.size = len(data)
        tar.addfile(item, io.BytesIO(data))
    return output.getvalue()
