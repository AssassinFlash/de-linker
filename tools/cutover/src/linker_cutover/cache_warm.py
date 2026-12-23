"""Warm the public sitemaps after a deploy purged the host page cache."""

from __future__ import annotations

import json
import subprocess
import sys
import tempfile
from collections.abc import Sequence
from pathlib import Path

from linker_local.processes import without_research_credentials

from linker_cutover import plan
from linker_cutover.target import CutoverError, Target

PURGE_ACTION = "wp " + " ".join(plan.PAGE_CACHE_PURGE)
TIMEOUT_SECONDS = 600
DETAIL_LIMIT = 200


def _detail(text: str) -> str:
    """Collapse warmer diagnostics to one short line for the deploy log."""
    collapsed = " ".join(text.split())
    return collapsed[:DETAIL_LIMIT] or "no output"


def _installed(target: Target) -> set[str]:
    """The plugin slugs on the target, as WP-CLI's name-only listing reports them."""
    return {
        str(entry["name"])
        for entry in target.wp_json("plugin", "list", "--fields=name")
        if isinstance(entry, dict) and "name" in entry
    }


def _warmed(target: Target, report_path: Path) -> str:
    """The success line, with sitemap counts when the report was written."""
    try:
        report: object = json.loads(report_path.read_text(encoding="utf-8"))
    except (OSError, ValueError):
        return f"cache-warm: warmed {target.base_url}"
    if not isinstance(report, dict):
        return f"cache-warm: warmed {target.base_url}"
    public = report.get("public")
    documents = report.get("documents")
    if not isinstance(public, dict) or not isinstance(documents, dict):
        return f"cache-warm: warmed {target.base_url}"
    return (
        f"cache-warm: warmed {target.base_url} "
        f"({len(public)} public, {len(documents)} documents)"
    )


def warm_after_purge(
    target: Target,
    *,
    repository: Path,
    actions: Sequence[str] = (),
    check_installed: bool = False,
) -> list[str]:
    """Warm a site whose page cache this run actually purged.

    The warmer is advisory: the deployment has already switched and verified,
    so a warmer failure is reported as a warning rather than changing the exit
    code. The report lives in a temporary directory so it cannot be mistaken
    for a cutover reference record or outlive the command.
    """
    purged = PURGE_ACTION in actions
    if not purged and check_installed:
        try:
            installed = _installed(target)
        except (CutoverError, ValueError, OSError) as error:
            detail = _detail(str(error))
            return [f"cache-warm: WARN could not list plugins ({detail})"]
        purged = plan.PAGE_CACHE_PLUGIN in installed
    if not purged:
        return []
    if target.exists(".maintenance"):
        return ["cache-warm: skipped while .maintenance is active"]
    with tempfile.TemporaryDirectory(prefix="lc-cache-warm-") as folder:
        report_path = Path(folder) / "warm-report.json"
        command = [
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
            str(report_path),
        ]
        try:
            completed = subprocess.run(
                command,
                env=without_research_credentials(),
                capture_output=True,
                text=True,
                check=False,
                timeout=TIMEOUT_SECONDS,
            )
        except subprocess.TimeoutExpired:
            return [
                f"cache-warm: WARN warm-sitemaps exited timeout "
                f"(exceeded {TIMEOUT_SECONDS}s)"
            ]
        except OSError as error:
            detail = _detail(str(error))
            return [f"cache-warm: WARN warm-sitemaps exited error ({detail})"]
        if completed.returncode == 0:
            return [_warmed(target, report_path)]
        detail = _detail(completed.stderr or completed.stdout)
        return [
            f"cache-warm: WARN warm-sitemaps exited {completed.returncode} ({detail})"
        ]
