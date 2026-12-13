"""Exercise the actual architecture baseline and aggregate shell from check.yml."""

import os
import subprocess
import textwrap
import unittest
from pathlib import Path
from tempfile import TemporaryDirectory

WORKFLOW = (
    Path(__file__).resolve().parents[2] / ".github/workflows/check.yml"
).read_text()


class ArchitectureWorkflowTest(unittest.TestCase):
    def test_aggregate_requires_success_even_on_docs_and_reuse(self):
        self.assertIn("\n  architecture:\n", WORKFLOW)
        job = WORKFLOW.split("\n  architecture:\n")[1].split("\n  secrets:\n")[0]
        self.assertNotIn("needs:", job)
        self.assertNotIn("if:", job)
        self.assertNotIn("continue-on-error:", job)
        for extension in ("css", "scss", "sass", "less"):
            self.assertIn(f"**/*.{extension}\n", job)
        self.assertIn(
            'just architecture-test architecture --base "$BASE_SHA" --head "$HEAD_SHA"',
            job,
        )
        gate = WORKFLOW.split("\n  check:\n")[1]
        self.assertIn("architecture,", gate.split("steps:")[0])
        self.assertIn(
            "ARCHITECTURE_RESULT: $" + "{{ needs.architecture.result }}", gate
        )
        command = next(
            line.split("run: ", 1)[1]
            for line in gate.splitlines()
            if "run: " in line and "$ARCHITECTURE_RESULT" in line
        )
        for value in ("success", "failure", "skipped", "cancelled", ""):
            result = subprocess.run(
                ["bash", "-ec", command],
                check=False,
                env={**os.environ, "ARCHITECTURE_RESULT": value},
            )
            self.assertEqual(result.returncode == 0, value == "success")

    def test_merge_uses_actual_main_parent_and_push_covers_the_whole_push(self):
        self.assertIn("id: architecture-base", WORKFLOW)
        body = (
            WORKFLOW.split("id: architecture-base")[1]
            .split("        run: |\n")[1]
            .split("\n      - ")[0]
        )
        with TemporaryDirectory(prefix="linker-arch-ci-") as directory:

            def git(*args):
                return subprocess.check_output(
                    ["git", *args], cwd=directory, text=True
                ).strip()

            def run(event, head, base="", source=""):
                out = Path(directory, "output")
                out.write_text("")
                result = subprocess.run(
                    ["bash", "-eo", "pipefail", "-c", textwrap.dedent(body)],
                    cwd=directory,
                    capture_output=True,
                    check=False,
                    text=True,
                    env={
                        **os.environ,
                        "GITHUB_OUTPUT": str(out),
                        "EVENT_NAME": event,
                        "HEAD_SHA": head,
                        "BASE_SHA": base,
                        "SOURCE_SHA": source,
                    },
                )
                return out.read_text().strip() if result.returncode == 0 else "rejected"

            git("init", "-q", "-b", "main")
            git("config", "user.name", "Fixture")
            git("config", "user.email", "fixture@example.org")
            git("commit", "--allow-empty", "-qm", "recorded main")
            original = git("rev-parse", "HEAD")
            git("checkout", "-qb", "source")
            git("commit", "--allow-empty", "-qm", "candidate")
            source = git("rev-parse", "HEAD")
            git("checkout", "-q", "main")
            git("commit", "--allow-empty", "-qm", "advanced main")
            advanced = git("rev-parse", "HEAD")
            git("merge", "--no-ff", "-qm", "merge", source)
            head = git("rev-parse", "HEAD")
            self.assertEqual(
                run("pull_request", head, original, source), "base=" + advanced
            )
            self.assertEqual(run("pull_request", head, original, advanced), "rejected")
            self.assertEqual(run("push", head, original), "base=" + original)
            self.assertEqual(run("push", source, original), "rejected")
            self.assertEqual(run("push", head), "rejected")
            self.assertEqual(run("schedule", head), "base=" + advanced)
            self.assertEqual(run("workflow_dispatch", head), "base=" + advanced)

    def test_changing_the_policy_does_not_discard_the_base_rules(self):
        self.assertIn("id: replay-policy", WORKFLOW)
        body = (
            WORKFLOW.split("id: replay-policy")[1]
            .split("        run: |\n")[1]
            .split("\n      - ")[0]
        )
        with TemporaryDirectory(prefix="linker-arch-policy-") as directory:

            def git(*args):
                return subprocess.check_output(
                    ["git", *args], cwd=directory, text=True
                ).strip()

            git("init", "-q")
            git("config", "user.name", "Fixture")
            git("config", "user.email", "fixture@example.org")
            policy = Path(directory, "tools/checks/architecture")
            policy.mkdir(parents=True)
            (policy / "package.json").write_text('{"name":"fixture","private":true}')
            (policy / "package-lock.json").write_text(
                '{"name":"fixture","lockfileVersion":3,"packages":{"":{}}}'
            )
            checker = policy / "check.py"
            checker.write_text("import sys\nprint(*sys.argv[1:])\nsys.exit(7)\n")
            git("add", ".")
            git("commit", "-qm", "original rule")
            base = git("rev-parse", "HEAD")
            checker.write_text("raise SystemExit(0)\n")
            git("commit", "-qam", "misleading candidate")
            head = git("rev-parse", "HEAD")
            scratch = Path(directory, "runner")
            scratch.mkdir()
            result = subprocess.run(
                ["bash", "-eo", "pipefail", "-c", textwrap.dedent(body)],
                cwd=directory,
                capture_output=True,
                check=False,
                text=True,
                env={
                    **os.environ,
                    "HEAD_SHA": head,
                    "BASE_SHA": base,
                    "RUNNER_TEMP": str(scratch),
                },
            )
            self.assertEqual(result.returncode, 7, result.stderr)
            self.assertIn(f"--base {base} --head {head}", result.stdout)
            self.assertFalse(list(scratch.iterdir()))
