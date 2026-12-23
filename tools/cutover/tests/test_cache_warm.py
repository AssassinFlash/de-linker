"""Warm the public cache after a verified deploy purged it, without changing exit codes."""

from __future__ import annotations

import json
import subprocess
import sys
from collections.abc import Callable, Sequence
from pathlib import Path
from types import SimpleNamespace

import pytest

from linker_cutover import atomic, cache_warm, cli, plan, probe, steps
from linker_cutover.target import CutoverError, Target

RunCall = tuple[list[str], dict[str, object]]


def _target(root: Path) -> Target:
    return Target(
        label="local:test",
        root=str(root),
        base_url="http://127.0.0.1:9999",
        prefix=("php", "wp", f"--path={root}"),
        shell_prefix=None,
        rsync_remote=None,
    )


def _warm_command_prefix(target: Target, repository: Path) -> list[str]:
    return [
        sys.executable,
        str(repository / "tools" / "perf" / "warm-sitemaps.py"),
        "--site",
        target.base_url,
        "--no-verify-hits",
        "--workers",
        "2",
        "--delay-ms",
        "200",
        "--output",
    ]


def _record_runs(
    monkeypatch: pytest.MonkeyPatch,
    *,
    returncode: int = 0,
    stderr: str = "",
    timeout: bool = False,
    error: OSError | None = None,
    on_call: Callable[[list[str]], None] | None = None,
) -> list[RunCall]:
    calls: list[RunCall] = []

    def run(command: list[str], **options: object) -> subprocess.CompletedProcess[str]:
        calls.append((command, options))
        if on_call is not None:
            on_call(command)
        if error is not None:
            raise error
        if timeout:
            raise subprocess.TimeoutExpired(command, cache_warm.TIMEOUT_SECONDS)
        return subprocess.CompletedProcess(command, returncode, "", stderr)

    fake = SimpleNamespace(run=run, TimeoutExpired=subprocess.TimeoutExpired)
    monkeypatch.setattr(cache_warm, "subprocess", fake)
    return calls


def _plugins(
    monkeypatch: pytest.MonkeyPatch,
    names: Sequence[str],
) -> list[tuple[str, ...]]:
    calls: list[tuple[str, ...]] = []
    entries = [{"name": name} for name in names]

    def wp_json(target: Target, *args: str) -> list[dict[str, str]]:
        del target
        calls.append(args)
        return entries

    monkeypatch.setattr(Target, "wp_json", wp_json)
    return calls


def _install_cli(
    monkeypatch: pytest.MonkeyPatch,
    target: Target,
    *,
    data_home: Path,
    repository: Path,
) -> None:
    monkeypatch.setattr(cli, "DATA_HOME", data_home)
    monkeypatch.setattr(cli, "_target", lambda _: target)
    monkeypatch.setattr(cli, "repository_root", lambda: repository)


def _install_step(
    monkeypatch: pytest.MonkeyPatch,
    name: str,
    *,
    step: str,
    actions: Sequence[str] = (),
    notes: Sequence[str] = (),
) -> None:
    def fake(*args: object, **options: object) -> steps.Result:
        del args, options
        return steps.Result(step, list(actions), list(notes))

    monkeypatch.setattr(steps, name, fake)


def _install_deploy_fakes(
    monkeypatch: pytest.MonkeyPatch,
    *,
    notes: Sequence[str],
) -> list[RunCall]:
    calls = _record_runs(monkeypatch)
    _install_step(
        monkeypatch,
        "finish_deploy",
        step="deploy-verify",
        actions=("verify ok",),
        notes=notes,
    )

    def deploy(*args: object, **options: object) -> steps.Result:
        del args, options
        return steps.Result(
            "deploy",
            [cache_warm.PURGE_ACTION],
            [],
            publication=atomic.Receipt("fixture", 0.1, "/tmp/backup", ()),
        )

    monkeypatch.setattr(steps, "deploy", deploy)
    return calls


def test_skips_when_the_page_cache_was_not_purged(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    calls = _record_runs(monkeypatch)
    lines = cache_warm.warm_after_purge(
        _target(tmp_path),
        repository=tmp_path / "repo",
        actions=["page cache excludes query strings"],
    )
    assert lines == []
    assert calls == []


def test_skips_while_maintenance_is_active(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    calls = _record_runs(monkeypatch)
    (tmp_path / ".maintenance").write_text("<?php return true;\n", encoding="utf-8")
    lines = cache_warm.warm_after_purge(
        _target(tmp_path),
        repository=tmp_path / "repo",
        actions=[cache_warm.PURGE_ACTION],
    )
    assert lines == ["cache-warm: skipped while .maintenance is active"]
    assert calls == []


def test_runs_the_warmer_with_gentle_pacing_when_purge_ran(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    target = _target(tmp_path / "site")
    repository = tmp_path / "repo"
    reports: list[Path] = []

    def write_report(command: list[str]) -> None:
        report = Path(command[-1])
        reports.append(report)
        report.write_text(
            json.dumps({"public": {"a": {}, "b": {}}, "documents": {"c": {}}}),
            encoding="utf-8",
        )

    calls = _record_runs(monkeypatch, on_call=write_report)
    monkeypatch.setenv("APIFY_TOKEN", "must-not-leak")
    lines = cache_warm.warm_after_purge(
        target,
        repository=repository,
        actions=[cache_warm.PURGE_ACTION],
    )
    assert lines == [f"cache-warm: warmed {target.base_url} (2 public, 1 documents)"]
    assert len(reports) == 1
    report = reports[0]
    assert report.name == "warm-report.json"
    assert not report.exists()
    command, options = calls[0]
    assert command == [*_warm_command_prefix(target, repository), str(report)]
    env = options["env"]
    assert isinstance(env, dict)
    assert "APIFY_TOKEN" not in env
    assert options["capture_output"] is True
    assert options["text"] is True
    assert options["check"] is False
    assert options["timeout"] == 600


def test_missing_report_still_reports_success(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    target = _target(tmp_path / "site")
    _record_runs(monkeypatch)
    lines = cache_warm.warm_after_purge(
        target,
        repository=tmp_path / "repo",
        actions=[cache_warm.PURGE_ACTION],
    )
    assert lines == [f"cache-warm: warmed {target.base_url}"]


def test_nonzero_warmer_exit_is_a_single_warning_line(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    _record_runs(monkeypatch, returncode=7, stderr="first line\nsecond line")
    lines = cache_warm.warm_after_purge(
        _target(tmp_path),
        repository=tmp_path / "repo",
        actions=[cache_warm.PURGE_ACTION],
    )
    expected = "cache-warm: WARN warm-sitemaps exited 7 (first line second line)"
    assert lines == [expected]
    assert "\n" not in lines[0]


def test_warmer_timeout_is_a_single_warning_line(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    _record_runs(monkeypatch, timeout=True)
    lines = cache_warm.warm_after_purge(
        _target(tmp_path),
        repository=tmp_path / "repo",
        actions=[cache_warm.PURGE_ACTION],
    )
    expected = "cache-warm: WARN warm-sitemaps exited timeout (exceeded 600s)"
    assert lines == [expected]


def test_oserror_is_a_single_warning_line(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    _record_runs(monkeypatch, error=OSError("permission denied"))
    lines = cache_warm.warm_after_purge(
        _target(tmp_path),
        repository=tmp_path / "repo",
        actions=[cache_warm.PURGE_ACTION],
    )
    expected = "cache-warm: WARN warm-sitemaps exited error (permission denied)"
    assert lines == [expected]


def test_plugin_list_error_is_a_single_warning_line(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    calls = _record_runs(monkeypatch)

    def wp_json(target: Target, *args: str) -> list[dict[str, str]]:
        del target, args
        raise CutoverError("wp unavailable")

    monkeypatch.setattr(Target, "wp_json", wp_json)
    lines = cache_warm.warm_after_purge(
        _target(tmp_path),
        repository=tmp_path / "repo",
        check_installed=True,
    )
    expected = "cache-warm: WARN could not list plugins (wp unavailable)"
    assert lines == [expected]
    assert "\n" not in lines[0]
    assert calls == []


def test_purge_action_matches_steps_purge_page_cache(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    def wp(target: Target, *args: str, check: bool = True) -> str:
        del target, check
        if args == ("option", "get", plan.PAGE_CACHE_EXCLUSION_OPTION):
            return '["?"]'
        return ""

    monkeypatch.setattr(Target, "wp", wp)
    actions = steps.purge_page_cache(_target(tmp_path), {plan.PAGE_CACHE_PLUGIN})
    assert cache_warm.PURGE_ACTION in actions


@pytest.mark.parametrize(
    "actions,plugins,expected_warm,checks_plugins",
    [
        ((cache_warm.PURGE_ACTION,), (), True, False),
        ((), (plan.PAGE_CACHE_PLUGIN,), True, True),
        ((), ("linker-i18n",), False, True),
    ],
)
def test_resume_deploy_command_warms_after_purge_or_installed_cache(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
    capsys: pytest.CaptureFixture[str],
    actions: tuple[str, ...],
    plugins: tuple[str, ...],
    expected_warm: bool,
    checks_plugins: bool,
) -> None:
    target = _target(tmp_path / "site")
    data_home = tmp_path / "data"
    calls = _record_runs(monkeypatch)
    plugin_checks = _plugins(monkeypatch, plugins)
    _install_step(monkeypatch, "resume_deploy", step="resume-deploy", actions=actions)
    _install_cli(
        monkeypatch,
        target,
        data_home=data_home,
        repository=tmp_path / "repo",
    )

    assert cli.main(["resume-deploy", "--write"]) == 0
    expected_checks = [("plugin", "list", "--fields=name")] if checks_plugins else []
    assert plugin_checks == expected_checks
    assert len(calls) == (1 if expected_warm else 0)
    output = capsys.readouterr().out
    assert ("cache-warm: warmed" in output) is expected_warm
    assert not list((data_home / "cutover-workspace").glob("*.json"))


def test_rollback_deploy_command_warms_after_purge_without_workspace_files(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
    capsys: pytest.CaptureFixture[str],
) -> None:
    target = _target(tmp_path / "site")
    data_home = tmp_path / "data"
    repository = tmp_path / "repo"
    calls = _record_runs(monkeypatch)
    _install_step(
        monkeypatch,
        "rollback_deploy",
        step="rollback-deploy",
        actions=(cache_warm.PURGE_ACTION,),
    )
    _install_cli(monkeypatch, target, data_home=data_home, repository=repository)

    assert cli.main(["rollback-deploy", "--write"]) == 0
    assert len(calls) == 1
    command = calls[0][0]
    assert command[:10] == _warm_command_prefix(target, repository)
    report = Path(command[10])
    assert report.name == "warm-report.json"
    assert not report.exists()
    assert not (data_home / "cutover-workspace").exists()
    assert f"cache-warm: warmed {target.base_url}" in capsys.readouterr().out


def test_deploy_command_warms_after_a_verified_deploy(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
    capsys: pytest.CaptureFixture[str],
) -> None:
    target = _target(tmp_path / "site")
    repository = tmp_path / "repo"
    data_home = tmp_path / "data"
    calls = _install_deploy_fakes(monkeypatch, notes=[])
    _install_cli(monkeypatch, target, data_home=data_home, repository=repository)

    assert cli.main(["deploy", "--write"]) == 0
    output = capsys.readouterr().out
    assert len(calls) == 1
    command = calls[0][0]
    assert command[:10] == _warm_command_prefix(target, repository)
    report = Path(command[10])
    assert report.name == "warm-report.json"
    assert not report.exists()
    workspace = data_home / "cutover-workspace"
    created = [path.name for path in workspace.rglob("*") if path.is_file()]
    assert created == [".deploy.lock"]
    assert f"cache-warm: warmed {target.base_url}" in output


def test_deploy_with_verification_notes_does_not_warm(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
    capsys: pytest.CaptureFixture[str],
) -> None:
    target = _target(tmp_path / "site")
    calls = _install_deploy_fakes(monkeypatch, notes=["verification failed"])
    _install_cli(
        monkeypatch,
        target,
        data_home=tmp_path / "data",
        repository=tmp_path / "repo",
    )

    assert cli.main(["deploy", "--write"]) == 1
    assert calls == []
    assert "cache-warm" not in capsys.readouterr().out


def test_deploy_skip_cache_warm_defers_the_warm(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
    capsys: pytest.CaptureFixture[str],
) -> None:
    target = _target(tmp_path / "site")
    calls = _install_deploy_fakes(monkeypatch, notes=[])
    _install_cli(
        monkeypatch,
        target,
        data_home=tmp_path / "data",
        repository=tmp_path / "repo",
    )

    assert cli.main(["deploy", "--write", "--skip-cache-warm"]) == 0
    assert calls == []
    assert "cache-warm" not in capsys.readouterr().out


@pytest.mark.parametrize("successful", [True, False])
def test_probe_defers_the_warm_until_observe_succeeds(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
    successful: bool,
) -> None:
    target = _target(tmp_path / "site")
    data_home = tmp_path / "data"
    repository = tmp_path / "repo"
    events: list[str] = []
    deploy_commands: list[list[str]] = []

    def record_warm(_: list[str]) -> None:
        events.append("warm")

    calls = _record_runs(monkeypatch, on_call=record_warm)
    _plugins(monkeypatch, (plan.PAGE_CACHE_PLUGIN,))

    def run_deployment(
        command: list[str],
        *,
        repository: Path,
        log: Path,
        on_switch: Callable[[], None],
    ) -> int:
        del repository, log, on_switch
        deploy_commands.append(command)
        return 0

    def observe(
        target: Target,
        deploy: Callable[[Callable[[], None]], int],
        *,
        evidence: Path,
    ) -> probe.Proof:
        del target, evidence
        assert deploy(lambda: None) == 0
        assert calls == []
        events.append("observe")
        return probe.Proof(
            deploy_exit=0,
            samples=(),
            fatal_logs_unchanged=True,
            directory_rename_proved=True,
            before_logs={},
            after_logs={},
            notes=() if successful else ("probe failed",),
        )

    monkeypatch.setattr(probe, "run_deployment", run_deployment)
    monkeypatch.setattr(probe, "observe", observe)
    _install_cli(monkeypatch, target, data_home=data_home, repository=repository)

    assert cli.main(["probe", "--write"]) == (0 if successful else 1)
    assert len(deploy_commands) == 1
    assert deploy_commands[0] == [
        sys.executable,
        "-m",
        "linker_cutover.cli",
        "deploy",
        "--write",
        "--skip-cache-warm",
    ]
    assert len(calls) == (1 if successful else 0)
    assert events == (["observe", "warm"] if successful else ["observe"])
    assert not (data_home / "cutover-workspace").exists()


def test_warm_sitemaps_contract() -> None:
    tests = Path(__file__).resolve().parents[2] / "perf" / "tests"
    subprocess.run(
        [
            sys.executable,
            "-m",
            "pytest",
            "-q",
            str(tests / "test_warm_sitemaps.py"),
        ],
        check=True,
        capture_output=True,
        text=True,
    )
