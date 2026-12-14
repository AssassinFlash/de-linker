"""Verify the real stream outcome, independent of the page and HTTP success."""

import json
import subprocess
from dataclasses import replace
from unittest.mock import patch

import pytest

from linker_cutover import steps
from linker_cutover.target import remote_target


def verify(
    result: subprocess.CompletedProcess[bytes] | Exception,
    *,
    local: bool = False,
    preview: bool = False,
) -> steps.Result:
    target = remote_target()
    if local:
        target = replace(target, rsync_remote=None, base_url="http://127.0.0.1:8888")
    elif preview:
        target = replace(target, base_url="http://127.0.0.1:8888")
    empty = steps.Result("fixture", ["checked"], [])
    with (
        patch.object(steps, "verify", return_value=empty),
        patch.object(steps, "search_console", return_value=empty),
        patch.object(steps, "consent", return_value=empty),
        patch("subprocess.run") as command,
    ):
        if isinstance(result, Exception):
            command.side_effect = result
        else:
            command.return_value = result
        receipt = steps.verify_site(target, cache_buster="fixture")
        if local or preview:
            command.assert_not_called()
        else:
            command.assert_called_once()
            assert (
                command.call_args.args[0][-1]
                == "python3 -B /opt/linker-engine/ops/genie_probe.py"
            )
        return receipt


def sample(
    reason: str, status: str, first: float | None, code: int = 0
) -> subprocess.CompletedProcess[bytes]:
    data = dict(
        probe="genie_stream",
        reason=reason,
        status=status,
        first_result_ms=first,
        total_ms=2301.0,
    )
    return subprocess.CompletedProcess(
        ["ssh"], code, status.encode(), json.dumps(data).encode()
    )


def test_local_verification_never_contacts_production() -> None:
    assert not verify(RuntimeError(), local=True).notes
    assert not verify(RuntimeError(), preview=True).notes


@pytest.mark.parametrize(
    ("reason", "status", "ms"),
    [("ok", "200", 820), ("slow_first_result", "200/invalid", 2165)],
)
def test_records_functionality_and_the_original_speed_verdict(
    reason: str, status: str, ms: int
) -> None:
    result = verify(sample(reason, status, ms))
    assert not result.notes
    assert result.actions[:3] == ["checked"] * 3
    assert f"{ms}" in result.actions[-1] and reason in result.actions[-1]


@pytest.mark.parametrize(
    "result",
    [
        sample("error", "200/invalid", None),
        sample("missing_done", "200/invalid", 1110),
        sample("wrong_product", "200/invalid", 2000),
        sample("ok", "200/invalid", 800),
        sample("slow_first_result", "200/invalid", None),
        sample("ok", "200", 700, code=1),
        sample("ok", "200", 2100),
        sample("slow_first_result", "200/invalid", 250),
        sample("ok", "200", float("nan")),
        subprocess.CompletedProcess(["ssh"], 0, b"200", b"private-marker"),
        subprocess.CompletedProcess(["ssh"], 0, b"200", b"{}"),
        subprocess.TimeoutExpired("private-marker", 30),
        OSError("private-marker"),
    ],
)
def test_failure_blocks_verification_without_forwarding_output(
    result: subprocess.CompletedProcess[bytes] | Exception,
) -> None:
    checked = verify(result)
    assert checked.notes and "Genie" in checked.notes[0]
    assert "private-marker" not in checked.describe()
