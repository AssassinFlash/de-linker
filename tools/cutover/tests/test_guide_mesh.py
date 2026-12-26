"""Exercise the final switch with real files, including edits made during upload."""

import json
from pathlib import Path

import pytest
from test_atomic import target_at

from linker_cutover import atomic
from linker_cutover.target import CutoverError

PLUGIN = "wp-content/plugins/linker-commerce"
MESH = "data/guide-equipment-mesh.json"


def guides(plugin: Path, count: int) -> Path:
    path = plugin / MESH
    path.parent.mkdir(parents=True, exist_ok=True)
    records = {f"guide-{n}": {"skus": [f"SKU-{n}"]} for n in range(count)}
    path.write_text(json.dumps(records))
    return path


def test_new_guides_during_upload_block_the_entire_switch(tmp_path: Path) -> None:
    target = target_at(tmp_path / "site")
    live = Path(target.path_of(PLUGIN))
    guides(live, 27)
    inode = live.stat().st_ino
    staged = tmp_path / "candidate"
    guides(staged, 27)
    sibling = tmp_path / "theme.php"
    sibling.write_text("new")
    theme = Path(target.path_of("theme.php"))
    theme.write_text("old")

    def edit() -> None:
        guides(live, 29)

    with pytest.raises(CutoverError, match="guide-27, guide-28"):
        atomic.publish(
            target,
            [atomic.Artifact(sibling, "theme.php"), atomic.Artifact(staged, PLUGIN)],
            deploy_id="test-guides",
            on_switch=edit,
        )
    assert live.stat().st_ino == inode
    assert len(json.loads((live / MESH).read_text())) == 29
    assert theme.read_text() == "old"


@pytest.mark.parametrize("drift", [None, "live", "candidate"])
def test_committed_revision_and_rollback(tmp_path: Path, drift: str | None) -> None:
    """Allow a reviewed SKU correction only between two known revisions."""
    import subprocess

    target = target_at(tmp_path / "site")
    live = guides(Path(target.path_of(PLUGIN)), 29)
    repo = tmp_path / "repo"
    source = repo / "plugins/linker-commerce"
    candidate = guides(source, 29)

    def git(*args: str) -> None:
        subprocess.run(
            [
                "git",
                "-c",
                "user.name=Fixture",
                "-c",
                "user.email=test@example.test",
                "-c",
                "core.hooksPath=/dev/null",
                "-c",
                "commit.gpgsign=false",
                *args,
            ],
            cwd=repo,
            check=True,
            capture_output=True,
        )

    git("init", "-q")
    git("add", ".")
    git("commit", "-qm", "original mappings")
    previous = live.read_bytes()
    records = json.loads(candidate.read_text())
    records["guide-1"]["skus"] = ["corrected"]
    candidate.write_text(json.dumps(records))
    git("commit", "-qam", "correct the equipment link")

    def deploy() -> None:
        atomic.publish(
            target,
            [atomic.Artifact(source, PLUGIN)],
            deploy_id="test-revision",
            repository=repo,
        )

    if drift:
        records["guide-1"]["skus"] = ["uncommitted"]
        (live if drift == "live" else candidate).write_text(json.dumps(records))
        current = live.read_bytes()
        with pytest.raises(CutoverError, match="before deploy: guide-1"):
            deploy()
        assert live.read_bytes() == current
        return

    deploy()
    assert live.read_bytes() == candidate.read_bytes()
    atomic.rollback(target, [PLUGIN])
    assert live.read_bytes() == previous


@pytest.mark.parametrize("initial", [0, 27])
def test_first_install_or_only_new_links(tmp_path: Path, initial: int) -> None:
    target = target_at(tmp_path / "site")
    live = Path(target.path_of(PLUGIN))
    if initial:
        guides(live, initial)
    source = tmp_path / "candidate"
    expected = guides(source, 29).read_bytes()
    atomic.publish(target, [atomic.Artifact(source, PLUGIN)], deploy_id="install")
    assert (live / MESH).read_bytes() == expected


def test_resume_rechecks_an_edited_sku_after_the_last_upload(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    import gzip

    from test_steps import FilesystemTarget, _repository

    from linker_cutover import backup, steps

    def dump(_site: object, path: Path, **_kwargs: object) -> None:
        path.write_bytes(gzip.compress(b"SELECT 1;"))

    monkeypatch.setattr(backup, "DATA_HOME", tmp_path / "backups")
    monkeypatch.setattr(backup, "dump_to", dump)
    monkeypatch.setattr(steps, "opcache_reset_script", lambda site: "")
    target = FilesystemTarget(tmp_path / "site")
    repo = _repository(tmp_path)
    guides(repo / "plugins/linker-commerce", 29)
    live = guides(Path(target.path_of(PLUGIN)), 29)
    staging = tmp_path / "staging"

    def disconnect() -> None:
        raise CutoverError("interrupted after upload")

    with pytest.raises(CutoverError, match="interrupted after upload"):
        steps.deploy(
            target,
            repository=repo,
            staging=staging,
            deploy_id="guide-resume",
            on_switch=disconnect,
        )

    records = json.loads(live.read_text())
    records["guide-9"]["skus"] = ["updated-by-editor"]
    live.write_text(json.dumps(records))
    with pytest.raises(CutoverError, match="guide-9"):
        steps.resume_deploy(
            target, repository=repo, staging=staging, cache_buster="fixture"
        )
    assert json.loads(live.read_text()) == records
    assert (staging / ".deploy.json").is_file()
