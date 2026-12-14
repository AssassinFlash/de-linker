"""Verify a complete public answer with the service host's existing read-only probe."""

import json
import math
import subprocess

from linker_local.processes import without_research_credentials

from linker_cutover.plan import SERVICES_SSH
from linker_cutover.target import Target, remote_target

_PROBE = "python3 -B /opt/linker-engine/ops/genie_probe.py"


def _milliseconds(value: object) -> float | None:
    if (
        isinstance(value, (float, int))
        and not isinstance(value, bool)
        and math.isfinite(value)
    ):
        return float(value)
    return None


def _completed(status: bytes, diagnostic: bytes) -> str | None:
    """A transport status alone never proves that the stream completed."""
    report = json.loads(diagnostic)
    if not isinstance(report, dict) or report.get("probe") != "genie_stream":
        return None
    reason = report.get("reason")
    if (status.strip(), report.get("status"), reason) not in (
        (b"200", "200", "ok"),
        # The probe assigns this code only after checking SAJ, the public
        # product cards, finish and DONE. Keep the timing violation visible.
        (b"200/invalid", "200/invalid", "slow_first_result"),
    ):
        return None
    first = _milliseconds(report.get("first_result_ms"))
    total = _milliseconds(report.get("total_ms"))
    if first is None or total is None or not 0 <= first <= total:
        return None
    # The probe rounds to thousandths of a millisecond after applying the
    # threshold. A displayed 1500.000 can legitimately have either verdict.
    if (reason == "ok" and first > 1500) or (
        reason == "slow_first_result" and first < 1500
    ):
        return None
    return f"Genie stream completed ({reason}), first result {first:g} ms, total {total:g} ms"


def verify(target: Target) -> tuple[list[str], list[str]]:
    """Keep the capability on its owning host. Never copy bodies or SSH diagnostics."""
    production = remote_target()
    if (target.base_url, target.rsync_remote) != (
        production.base_url,
        production.rsync_remote,
    ):
        return [], []
    try:
        result = subprocess.run(
            [
                "ssh",
                "-o",
                "BatchMode=yes",
                "-o",
                "ConnectTimeout=10",
                SERVICES_SSH,
                _PROBE,
            ],
            env=without_research_credentials(),
            stdin=subprocess.DEVNULL,
            capture_output=True,
            timeout=45,
            check=True,
        )
        if result.returncode == 0 and (
            message := _completed(result.stdout, result.stderr)
        ):
            return [message], []
    except (OSError, subprocess.SubprocessError, ValueError, OverflowError):
        pass
    return [], [
        "Genie stream could not confirm a complete public SAJ answer. Check the service probe before archiving."
    ]
