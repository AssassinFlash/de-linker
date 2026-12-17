"""Exercise both release packers against committed Git objects in a temporary repo."""

from __future__ import annotations

import io
import runpy
import subprocess
import sys
import tarfile
from pathlib import Path
from unittest.mock import patch

import pytest

OPS = Path(__file__).resolve().parents[1] / "ops"


def commit(repo: Path) -> str:
    git = ["git", "-C", str(repo)]
    subprocess.run([*git, "add", "."], check=True)
    subprocess.run(
        [
            *git,
            "-c",
            "user.name=Fixture",
            "-c",
            "user.email=fixture@example.invalid",
            "commit",
            "-qm",
            "release fixture",
        ],
        check=True,
    )
    return subprocess.check_output([*git, "rev-parse", "HEAD"], text=True).strip()


@pytest.fixture
def repository(tmp_path: Path) -> tuple[Path, str]:
    repo = tmp_path / "repository"
    source = repo / "services/engine"
    for directory in ("src", "schemas", "data/htw", "ops"):
        (source / directory).mkdir(parents=True)
    (source / "src/code.py").write_text("runtime\n")
    (source / "schemas/contract.json").write_text("{}")
    (source / "data/plz_de.csv.gz").write_bytes(b"German postcodes")
    (source / "data/htw/table.json").write_text("[1]")
    for name in (".python-version", "pyproject.toml", "uv.lock"):
        (source / name).write_text(name)
    (source / "ops/legacy_release.py").write_bytes(
        (OPS / "legacy_release.py").read_bytes()
    )
    subprocess.run(["git", "init", "-q", str(repo)], check=True)
    # The rollback target predates both the shared packer and the EU table.
    previous = commit(repo)
    for name in ("planner_source.py", "planner_release.py", "release_source.py"):
        (source / "ops" / name).write_bytes((OPS / name).read_bytes())
    (source / "data/plz_eu.csv.gz").write_bytes(b"geo")
    return repo, previous


def test_source_archive_uses_one_real_git_blob_batch(
    repository: tuple[Path, str],
) -> None:
    repo, previous = repository
    revision = commit(repo)
    engine = runpy.run_path(str(repo / "services/engine/ops/legacy_release.py"))
    with patch.object(subprocess, "Popen", wraps=subprocess.Popen) as popen:
        raw = engine["archive"](repo, revision, previous)
    calls = [call.args[0] for call in popen.call_args_list]
    assert len([args for args in calls if "cat-file" in args]) == 1
    assert any("--batch" in args for args in calls)
    with tarfile.open(fileobj=io.BytesIO(raw)) as tar:
        handle = tar.extractfile("data/plz_eu.csv.gz")
        assert handle is not None and handle.read() == b"geo"


@pytest.mark.parametrize("name", ["legacy_release.py", "planner_source.py"])
def test_packer_rejects_unreviewed_helper_before_running_it(
    repository: tuple[Path, str], name: str
) -> None:
    repo, previous = repository
    revision = commit(repo)
    entry = repo / "services/engine/ops" / name
    entry.with_name("release_source.py").write_text(
        "raise AssertionError('unreviewed helper ran')"
    )
    with pytest.raises(ValueError):
        pack = runpy.run_path(str(entry))["archive"]
        if name == "legacy_release.py":
            pack(repo, revision, previous)
        else:
            pack(repo, revision)


def test_reviewed_git_archive_is_complete_and_rejects_changed_inputs(
    repository: tuple[Path, str], tmp_path: Path
) -> None:
    repo, _ = repository
    source = repo / "services/engine"
    # The archive may contain the independent Engine operator as inert data.
    (source / "ops/legacy_release.py").write_text(
        "raise AssertionError('Engine operator executed')"
    )
    entry = source / "ops/planner_source.py"
    helper = runpy.run_path(str(entry))
    check_source = runpy.run_path(str(source / "ops/planner_release.py"))[
        "check_source"
    ]
    revision = commit(repo)
    with patch.object(subprocess, "Popen", wraps=subprocess.Popen) as popen:
        payload = helper["archive"](repo, revision)
    assert sum("ls-tree" in call.args[0] for call in popen.call_args_list) == 1
    cli = subprocess.check_output(
        [
            sys.executable,
            "-I",
            "-B",
            str(entry),
            "--repository",
            str(repo),
            "--revision",
            revision,
        ],
        cwd=tmp_path,
    )
    assert cli == payload
    candidate = tmp_path / "candidate"
    candidate.mkdir()
    with tarfile.open(fileobj=io.BytesIO(payload)) as tar:
        for item in tar:
            assert (
                item.isfile()
                and not Path(item.name).is_absolute()
                and ".." not in Path(item.name).parts
            )
            output = candidate / item.name
            output.parent.mkdir(parents=True, exist_ok=True)
            member = tar.extractfile(item)
            assert member is not None
            output.write_bytes(member.read())
    helper["check_manifest"](candidate)
    check_source(candidate)
    for name in ("data/htw/table.json", ".python-version", "ops/release_source.py"):
        path = candidate / name
        original = path.read_bytes()
        path.unlink()
        with pytest.raises(ValueError):
            helper["check_manifest"](candidate)
        path.write_bytes(original + b"changed")
        with pytest.raises(ValueError):
            helper["check_manifest"](candidate)
        path.write_bytes(original)
    # Preflight must reject an unreviewed sibling before running its module body.
    shared = candidate / "ops/release_source.py"
    reviewed = shared.read_bytes()
    shared.write_text("raise AssertionError('unreviewed helper ran')")
    with pytest.raises(ValueError, match="source helper"):
        check_source(candidate)
    shared.unlink()
    shared.symlink_to(source / "ops/release_source.py")
    with pytest.raises(ValueError, match="source helper"):
        check_source(candidate)
    shared.unlink()
    shared.write_bytes(reviewed)
    check_source(candidate)
    extra = candidate / "data/untracked"
    extra.write_text("unexpected")
    with pytest.raises(ValueError):
        helper["check_manifest"](candidate)
    extra.unlink()
    # The service runs with this directory on sys.path. Untracked top-level
    # modules or packages must not shadow reviewed installed dependencies.
    (candidate / ".venv").mkdir()
    (candidate / ".deploy").mkdir()
    helper["check_manifest"](candidate)
    untracked_module = candidate / "uvicorn.py"
    untracked_module.write_text("unreviewed module")
    with pytest.raises(ValueError, match="untracked"):
        helper["check_manifest"](candidate)
    untracked_module.unlink()
    untracked_package = candidate / "linker_engine"
    untracked_package.mkdir()
    (untracked_package / "__init__.py").write_text("unreviewed package")
    with pytest.raises(ValueError, match="untracked"):
        helper["check_manifest"](candidate)
    (untracked_package / "__init__.py").unlink()
    untracked_package.rmdir()
    (candidate / ".git-source-manifest.json").unlink()
    with pytest.raises(ValueError):
        helper["check_manifest"](candidate)
