"""The launchd definition must survive release rotation and be the one loaded.

The 2026-11-11 instance repair found `com.linker.knowledge-publication` naming
`knowledge-worker/releases/<pruned>/.venv/bin/python`: every 900-second wakeup
exited 78 (EX_CONFIG) before the worker started, so no knowledge generation was
prepared or acknowledged. The renderer wrote whatever interpreter it was given,
the schedule named its runner inside the same release directory, and nothing read
back which definition launchctl had actually loaded.
"""

from __future__ import annotations

import importlib.util
import plistlib
import subprocess
import sys
from pathlib import Path
from typing import Any

import pytest

OPS = Path(__file__).resolve().parents[1] / "ops"


def load() -> Any:
    spec = importlib.util.spec_from_file_location(
        "install_publication_worker", OPS / "install_publication_worker.py"
    )
    assert spec is not None and spec.loader is not None
    module = importlib.util.module_from_spec(spec)
    sys.modules["install_publication_worker"] = module
    spec.loader.exec_module(module)
    return module


installer = load()

SETTINGS: dict[str, object] = {
    "interval_seconds": 900,
    "lease_seconds": 7200,
    "worker_id": "publication-618-mac",
    "loaded_url": "http://127.0.0.1:8902/knowledge/loaded",
    "host": "linker-services",
}


def source_at(root: Path) -> Path:
    (root / "ops").mkdir(parents=True)
    (root / "ops/install_publication_worker.py").write_text("")
    return root


def environment(tmp_path: Path) -> Path:
    path = tmp_path / "worker.env"
    path.write_text("LINKER_PUBLICATION_JOBS_URL=https://site.test/jobs\n")
    path.chmod(0o600)
    return path


def test_scheduled_interpreter_must_outlive_release_rotation(tmp_path: Path) -> None:
    reaped = tmp_path / "knowledge-worker/releases/1418dc26e14c/.venv/bin/python"
    reaped.parent.mkdir(parents=True)
    reaped.write_bytes(b"#!/bin/sh\n")
    with pytest.raises(ValueError, match="interpreter must outlive release rotation"):
        installer.rendered(
            environment(tmp_path), SETTINGS, reaped, source_at(tmp_path / "source")
        )
    stable = tmp_path / "knowledge-publication/venv/bin/python"
    assert installer.stable_interpreter(stable) == stable


def test_interpreter_symlink_is_kept_so_the_environment_keeps_its_packages(
    tmp_path: Path,
) -> None:
    # A virtual environment's bin/python is a symlink to the base interpreter.
    # Resolving it selects that base interpreter, which cannot import the
    # environment's own dependencies.
    base = tmp_path / "base/bin/python3.12"
    base.parent.mkdir(parents=True)
    base.write_bytes(b"")
    dedicated = tmp_path / "knowledge-publication/venv/bin/python"
    dedicated.parent.mkdir(parents=True)
    dedicated.symlink_to(base)
    assert installer.stable_interpreter(dedicated) == dedicated
    escape = tmp_path / "linked/venv/bin/python"
    escape.parent.mkdir(parents=True)
    escape.symlink_to(
        tmp_path / "knowledge-worker/releases/1418dc26e14c/.venv/bin/python"
    )
    with pytest.raises(ValueError, match="interpreter must outlive release rotation"):
        installer.stable_interpreter(escape)


def test_scheduled_source_must_outlive_release_rotation(tmp_path: Path) -> None:
    # The interpreter alone is not enough: the runner script, the worker and the
    # working directory all come from the same release root.
    reaped = source_at(tmp_path / "knowledge-worker/releases/db0fddffa-main")
    with pytest.raises(ValueError, match="worker source must outlive release rotation"):
        installer.rendered(
            environment(tmp_path), SETTINGS, Path(sys.executable), reaped
        )
    stable = source_at(tmp_path / "knowledge-publication/source")
    assert installer.stable_source(stable) == stable


def test_definition_names_the_stable_source_and_imports_it(tmp_path: Path) -> None:
    stable = source_at(tmp_path / "knowledge-publication/source")
    content = installer.rendered(
        environment(tmp_path), SETTINGS, Path(sys.executable), stable
    )
    definition = plistlib.loads(content)
    arguments = definition["ProgramArguments"]
    assert arguments[1:3] == ["-B", str(stable / "ops/install_publication_worker.py")]
    assert definition["WorkingDirectory"] == str(stable)
    # The dedicated environment is not an editable release install, so the
    # worker's own package has to be named explicitly.
    assert definition["EnvironmentVariables"]["PYTHONPATH"] == str(stable / "src")
    # Nothing the definition names may sit under a release root.
    named = [*arguments, definition["WorkingDirectory"]]
    named += list(definition["EnvironmentVariables"].values())
    assert not [value for value in named if "/releases/" in value]
    assert "--host" in arguments and "linker-services" in arguments


def test_installer_refuses_an_interpreter_that_cannot_run_the_worker(
    tmp_path: Path,
) -> None:
    broken = tmp_path / "broken-python"
    broken.write_text("#!/bin/sh\necho 'No module named docling' >&2\nexit 1\n")
    broken.chmod(0o755)
    with pytest.raises(RuntimeError, match="cannot run the publication worker"):
        installer.verify_interpreter(broken, source_at(tmp_path / "source"))
    source = source_at(tmp_path / "working")
    (source / "ops/publication_worker.py").write_text(
        "import sys\nprint('--loaded-url')\nsys.exit(0)\n"
    )
    installer.verify_interpreter(Path(sys.executable), source)


@pytest.mark.parametrize("prior_exists", [False, True])
def test_installer_keeps_only_one_launchable_definition(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch, prior_exists: bool
) -> None:
    home = tmp_path / "home"
    monkeypatch.setattr(installer.Path, "home", lambda: home)
    target = home / "Library/LaunchAgents" / (installer.LABEL + ".plist")
    target.parent.mkdir(parents=True)
    legacy = target.with_suffix(".previous.plist")

    def content(arg: str) -> bytes:
        return plistlib.dumps({"Label": installer.LABEL, "ProgramArguments": [arg]})

    legacy.write_bytes(content("legacy"))
    if prior_exists:
        target.write_bytes(content("prior"))
    loaded = False

    def fake(call: list[str], **kwargs: Any) -> subprocess.CompletedProcess[str]:
        nonlocal loaded
        if call[1] == "bootstrap":
            assert list(target.parent.glob("*.plist")) == [target]
            loaded = True
        if call[1] == "print":
            if not loaded:
                return subprocess.CompletedProcess(
                    call, 113, "", f'Could not find service "{installer.LABEL}"'
                )
            return subprocess.CompletedProcess(
                call, 0, f"path = {target}\narguments = {{\nactive\n}}\n", ""
            )
        return subprocess.CompletedProcess(call, 0, "", "")

    monkeypatch.setattr(installer.subprocess, "run", fake)
    installer.install_definition(content("active"))
    assert target.read_bytes() == content("active")
    saved = home / "de-linker-ops/launchagent-backups"
    assert (saved / (installer.LABEL + ".legacy.plist")).read_bytes() == content(
        "legacy"
    )
    if prior_exists:
        assert (saved / (installer.LABEL + ".previous.plist")).read_bytes() == content(
            "prior"
        )


@pytest.mark.parametrize("foreign", [False, True])
def test_installer_refuses_unowned_legacy_file(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch, foreign: bool
) -> None:
    home = tmp_path / "home"
    monkeypatch.setattr(installer.Path, "home", lambda: home)
    target = home / "Library/LaunchAgents" / (installer.LABEL + ".plist")
    target.parent.mkdir(parents=True)
    old = target.with_suffix(".previous.plist")
    other = home / "peer.plist"
    peer = plistlib.dumps({"Label": "other.app", "ProgramArguments": ["peer"]})
    other.write_bytes(peer)
    if foreign:
        old.write_bytes(peer)
    else:
        old.symlink_to(other)

    def fake(call: list[str], **kwargs: Any) -> subprocess.CompletedProcess[str]:
        assert call[1] == "print"
        return subprocess.CompletedProcess(
            call, 113, "", f'Could not find service "{installer.LABEL}"'
        )

    monkeypatch.setattr(installer.subprocess, "run", fake)
    with pytest.raises(RuntimeError, match="unowned_schedule"):
        installer.install_definition(
            plistlib.dumps({"Label": installer.LABEL, "ProgramArguments": ["active"]})
        )
    assert old.read_bytes() == other.read_bytes() == peer and not target.exists()


def test_installer_refuses_a_label_that_owns_the_retained_definition(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    home = tmp_path / "home"
    target = home / "Library/LaunchAgents" / (installer.LABEL + ".plist")
    target.parent.mkdir(parents=True)
    prior = plistlib.dumps({"Label": installer.LABEL, "ProgramArguments": ["previous"]})
    target.write_bytes(prior)
    retained = (
        home
        / "de-linker-ops/launchagent-backups"
        / (installer.LABEL + ".previous.plist")
    )
    monkeypatch.setattr(installer.Path, "home", lambda: home)
    stable = source_at(tmp_path / "knowledge-publication/source")
    # A manual bootstrap loaded the backup rather than the canonical path.
    state = {"loaded": False}
    calls: list[list[str]] = []

    def launchctl(
        arguments: list[str], **_kwargs: Any
    ) -> subprocess.CompletedProcess[str]:
        calls.append(arguments)
        if arguments[1] == "bootstrap":
            assert retained.exists()
            state["loaded"] = True
            return subprocess.CompletedProcess(arguments, 0, "", "")
        if arguments[1] == "bootout":
            state["loaded"] = False
            return subprocess.CompletedProcess(arguments, 0, "", "")
        if not state["loaded"]:
            return subprocess.CompletedProcess(
                arguments, 113, "", f'Could not find service "{installer.LABEL}"'
            )
        return subprocess.CompletedProcess(
            arguments, 0, f"path = {retained}\narguments = {{\nprevious\n}}\n", ""
        )

    monkeypatch.setattr(installer.subprocess, "run", launchctl)
    content = installer.rendered(
        environment(tmp_path), SETTINGS, Path(sys.executable), stable
    )
    with pytest.raises(RuntimeError, match="owns_a_different_definition"):
        installer.install_definition(content)
    # The failed install restores the original on disk for inspection but never
    # reloads it. This installer exists because that definition is wrong, and on
    # this host the wrong one was a release path that exits 78 on every wakeup;
    # reloading it would re-arm the failure the install was repairing.
    assert target.read_bytes() == prior
    assert [call[1] for call in calls].count("bootstrap") == 1
    assert calls[-1][1] == "print"


def test_installer_confirms_the_written_definition_is_loaded(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    home = tmp_path / "home"
    target = home / "Library/LaunchAgents" / (installer.LABEL + ".plist")
    target.parent.mkdir(parents=True)
    monkeypatch.setattr(installer.Path, "home", lambda: home)
    stable = source_at(tmp_path / "knowledge-publication/source")
    content = installer.rendered(
        environment(tmp_path), SETTINGS, Path(sys.executable), stable
    )
    arguments = plistlib.loads(content)["ProgramArguments"]
    rendered_arguments = "\n".join(
        f"\t\t{index} = {value}" for index, value in enumerate(arguments, start=1)
    )

    def launchctl(call: list[str], **_kwargs: Any) -> subprocess.CompletedProcess[str]:
        if call[1] == "print":
            return subprocess.CompletedProcess(
                call,
                0,
                f"\tpath = {target}\n\targuments = {{\n{rendered_arguments}\n\t}}\n",
                "",
            )
        return subprocess.CompletedProcess(call, 0, "", "")

    monkeypatch.setattr(installer.subprocess, "run", launchctl)
    installer.install_definition(content)
    assert plistlib.loads(target.read_bytes())["ProgramArguments"] == arguments
