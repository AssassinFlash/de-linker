"""Plan the selected checks and audit completed jobs before merging."""

import argparse
import hashlib
import json
import os
import re
import subprocess
import sys
from functools import lru_cache
from pathlib import Path

from ci_inputs import (
    DIFF_GUARDED_MODULES,
    FULL_LANES,
    FULL_MODULES,
    LANES,
    MODULE_COMMANDS,
    PLANNER_CHUNK,
    WORKFLOW,
    module_input_path,
    module_inputs,
    module_job_name,
    module_lane,
    module_matrix,
    module_project as module_project,
)

from ci_selection import (
    git,
    non_runtime_change,
    selected_modules,
)


def selection(changes, base="", head=""):
    """One classification of one change list, as (lanes, modules).

    The lane list and the module list are two views of the same set, so they
    are derived here together and never recomputed from a different input.
    """
    modules = selected_modules(changes, base, head)
    if modules is None:
        return list(FULL_LANES), list(FULL_MODULES)
    modules = [module for module in MODULE_COMMANDS if module in set(modules)]
    lanes = [lane for lane in LANES if lane in {module_lane(m) for m in modules}]
    if modules and not lanes:
        raise ValueError("a module selection produced no lane")
    return lanes, modules


def modules_for_lanes(lanes, changes, base="", head=""):
    if not lanes:
        return []
    if list(lanes) == list(FULL_LANES):
        return list(FULL_MODULES)
    expected, modules = selection(changes, base, head)
    if list(lanes) != expected:
        raise ValueError("lane selection and module selection disagree")
    return modules


def execution_plan(required, reused):
    """Split required modules into executed and proven, keeping every lane real.

    A reuse proof says one module's declared inputs are byte-identical to a
    green job's, so accepting all of them would report a changed tree as
    verified while no job ran. Every required lane therefore keeps at least one
    executing module: a lane whose whole set was reused runs that set again.
    """
    kept = dict(reused)
    for lane in LANES:
        modules = [module for module in required if module_lane(module) == lane]
        if modules and all(module in kept for module in modules):
            for module in modules:
                kept.pop(module, None)
    executed = [module for module in required if module not in kept]
    if required and not executed:
        raise ValueError("no module would execute on a changed tree")
    return executed, kept


class ProofCache:
    """Bounded, invocation-local memoization of immutable Git proof inputs."""

    def __init__(self):
        # One head and one prior candidate; the API searches at most ten runs.
        # A pair's module hashes need at most two complete module sets.
        self.tree = lru_cache(maxsize=2)(
            lambda commit: git("ls-tree", "-r", "-z", commit)
        )
        self.pair = lru_cache(maxsize=10)(proof_increment_known)
        self.fingerprint = lru_cache(maxsize=2 * len(MODULE_COMMANDS))(
            lambda commit, module: _module_fingerprint(commit, module, self)
        )


def immutable_commit(commit):
    return isinstance(commit, str) and re.fullmatch(r"[0-9a-f]{40}", commit) is not None


def module_fingerprint(commit, module, cache=None):
    if cache is not None and immutable_commit(commit):
        return cache.fingerprint(commit, module)
    return _module_fingerprint(commit, module, None)


def _module_fingerprint(commit, module, cache):
    paths = module_inputs(module)
    if cache is not None:
        tree = cache.tree(commit)
    else:
        tree = git("ls-tree", "-r", "-z", commit)
    entries = tree.split(b"\0")
    selected = []
    for entry in entries:
        if not entry:
            continue
        path = entry.split(b"\t", 1)[1].decode()
        if module_input_path(module, path, paths):
            selected.append(entry)
    return hashlib.sha256(module.encode() + b"\0" + b"\0".join(selected)).hexdigest()


def new_acceptance_binaries(base, head):
    """Keep new binary evidence outside the repo while preserving archived records."""
    records = git(
        "diff", "--no-renames", "--diff-filter=A", "--numstat", "-z",
        base, head, "--", "docs/acceptance/",
    )
    result = []
    for record in records.split(b"\0"):
        if not record:
            continue
        added, _, name = record.split(b"\t", 2)
        path = os.fsdecode(name)
        if added == b"-" or Path(path).suffix.lower() in {
            ".pdf", ".png", ".jpeg", ".jpg", ".webp", ".gif", ".avif", ".svg",
        }:
            result.append(path)
    return result


def classify(changes, base="", head=""):
    return selection(changes, base, head)[0]


def diff_changes(base, head):
    def records(*options):
        raw = git(
            "diff",
            "--name-status",
            "-z",
            *options,
            base,
            *([head] if head else []),
            "--",
        )
        if not raw:
            return []
        fields = raw.decode(errors="surrogateescape").split("\0")
        if fields[-1]:
            raise ValueError("Incomplete Git name-status record")
        fields = fields[:-1]
        changes = []
        while fields:
            status = fields.pop(0)
            if not fields:
                raise ValueError("Missing path in Git name-status record")
            path = fields.pop(0)
            if status.startswith(("R", "C")):
                if not fields:
                    raise ValueError("Missing destination in Git structural record")
                destination = fields.pop(0)
                old_chunk = PLANNER_CHUNK.fullmatch(path)
                new_chunk = PLANNER_CHUNK.fullmatch(destination)
                if (
                    status.startswith("R")
                    and old_chunk
                    and new_chunk
                    and old_chunk[1] == new_chunk[1]
                ):
                    # Vite changed the content hash of this generated bundle.
                    # The no-renames diff retains both paths and Planner rebuilds them.
                    continue
            changes.append((status, path))
        return changes

    changes = records("--no-renames")
    structural = [
        (status, path)
        for status, path in records("--find-renames", "--find-copies")
        if status not in {"A", "M", "D"}
    ]
    return structural + changes


def changes_digest(changes):
    """Bind the complete name-status list without passing it in the runner environment."""
    return hashlib.sha256(json.dumps(changes, separators=(",", ":")).encode()).hexdigest()


def change_flags(changes):
    """Guards consumed by the same local and hosted recipes."""
    paths = [path for _, path in changes]
    return {
        "catalog_changed": any(
            path.startswith("plugins/linker-commerce/content/livecanvas/")
            for path in paths
        ),
        "php_test_changed": (
            "plugins/linker-commerce/tests/php/Unit/Presentation/TemplatesTest.php"
            in paths
        ),
        "planner_build_changed": any(
            path.startswith("plugins/linker-tools/build/planner/") for path in paths
        ),
    }


def api(endpoint):
    result = subprocess.run(
        ["gh", "api", endpoint],
        capture_output=True,
        text=True,
        timeout=30,
        check=True,
    )
    return json.loads(result.stdout)


def latest_run(sha, event=""):
    repo = os.environ["REPOSITORY"]
    endpoint = (
        f"repos/{repo}/actions/workflows/check.yml/runs?head_sha={sha}&per_page=100"
    )
    if event:
        endpoint += "&event=" + event
    runs = api(endpoint)["workflow_runs"]
    runs = [
        run
        for run in runs
        if run["head_sha"] == sha
        and run["path"] == WORKFLOW
        and run["event"] in {"pull_request", "push", "workflow_dispatch"}
        and (not event or run["event"] == event)
    ]
    return max(
        runs, key=lambda run: (run["run_number"], run["run_attempt"]), default=None
    )


def validated_scope(run):
    if not run or run["status"] != "completed" or run["conclusion"] != "success":
        return None
    repo = os.environ["REPOSITORY"]
    jobs = api(
        f"repos/{repo}/actions/runs/{run['id']}/attempts/{run['run_attempt']}/jobs?per_page=100"
    )["jobs"]
    for job in jobs:
        for step in job.get("steps", []):
            marker = re.fullmatch(
                r"Record (?:validation|validated) scope \((docs|full|scoped|commerce|presentation|reuse)\)",
                step["name"],
            )
            if marker and step.get("conclusion") == "success":
                return marker.group(1)
    return None


def checked_run(run, commit, *, full=False, docs_only=False):
    if not run or run["status"] != "completed" or run["conclusion"] != "success":
        return False
    if git("rev-parse", f"{commit}:{WORKFLOW}") != git("rev-parse", f"HEAD:{WORKFLOW}"):
        return False
    marker = re.fullmatch(
        r"check #[^\n]+ [|] tree-ref=([0-9a-f]{40})",
        run.get("display_title", ""),
    )
    if not marker:
        return False
    tested = marker.group(1)
    try:
        tree = git("rev-parse", tested + "^{tree}").decode().strip()
    except subprocess.CalledProcessError:
        repo = os.environ["REPOSITORY"]
        tree = api(f"repos/{repo}/git/commits/{tested}")["tree"]["sha"]
    if tree != git("rev-parse", commit + "^{tree}").decode().strip():
        return False
    scope = validated_scope(run)
    if full:
        return scope == "full"
    if docs_only:
        return scope == "docs"
    return scope in {"docs", "full", "scoped", "commerce", "presentation", "reuse"}


def checked_pr_tree(commit, *, full=False):
    parents = git("rev-list", "--parents", "-n", "1", commit).decode().split()
    if len(parents) >= 3:
        source = parents[2]
    else:
        repo = os.environ["REPOSITORY"]
        pulls = api(f"repos/{repo}/commits/{commit}/pulls")
        merged = [pull for pull in pulls if pull.get("merge_commit_sha") == commit]
        if not merged:
            return None
        source = merged[0]["head"]["sha"]
    run = latest_run(source, "pull_request")
    return run if checked_run(run, commit, full=full) else None


def checked_base(commit):
    seen = set()
    while commit not in seen:
        seen.add(commit)
        run = latest_run(commit)
        if checked_run(run, commit, full=True):
            return True
        if checked_run(run, commit, docs_only=True):
            try:
                parent = git("rev-parse", commit + "^1").decode().strip()
            except subprocess.CalledProcessError:
                git("fetch", "--deepen=1", "origin", commit)
                parent = git("rev-parse", commit + "^1").decode().strip()
            changes = diff_changes(parent, commit)
            if classify(changes, parent, commit) or not all(
                non_runtime_change(status, path, parent, commit)
                for status, path in changes
            ):
                return False
            commit = parent
            continue
        if (
            run
            and run["status"] == "completed"
            and run["conclusion"] == "success"
            and validated_scope(run) == "reuse"
        ):
            original = checked_pr_tree(commit)
            return validated_scope(original) in {"full", "scoped"}
        # A main push can still be running after its identical PR tree passed.
        # Keep completed failures authoritative; pending work is not a failure.
        if (
            run
            and (run["status"] != "completed" or run["conclusion"] != "cancelled")
            and not (
                run.get("event") == "push"
                and run["status"] in {"queued", "in_progress"}
            )
        ):
            return False
        original = checked_pr_tree(commit)
        return validated_scope(original) in {"full", "scoped"}
    return False


def tested_commit(run):
    marker = re.fullmatch(
        r"check #[^\n]+ [|] tree-ref=([0-9a-f]{40})", run.get("display_title", "")
    )
    return marker.group(1) if marker else None


def run_module_jobs(run):
    value = api(
        f"repos/{os.environ['REPOSITORY']}/actions/runs/{run['id']}/attempts/{run['run_attempt']}/jobs?per_page=100"
    )
    jobs = value.get("jobs", [])
    if value.get("total_count", len(jobs)) > len(jobs):
        raise ValueError("module job proof is incomplete")
    return jobs


MODULE_PHASE_STEPS = {
    "engine": ("Planner dependencies", "Check", "Test"),
    "genie": ("Check", "Test"),
    "planner": (
        "Verify Planner invocation",
        "Planner dependencies",
        "Check",
        "Test",
        "Build",
    ),
}


def successful_module_job(job, module, *, planner_build_changed=None):
    if job.get("name") != module_job_name(module) or job.get("conclusion") != "success":
        return False
    steps = job.get("steps", [])
    required = MODULE_PHASE_STEPS.get(module, ("Validate module",))
    if not all(
        any(step.get("name") == name for step in steps)
        and all(
            step.get("conclusion") == "success"
            for step in steps
            if step.get("name") == name
        )
        for name in required
    ):
        return False
    if module == "planner":
        if planner_build_changed is None:
            return False
        # Native merge evidence determines whether this conditional phase ran.
        expected = "success" if planner_build_changed else "skipped"
        php_steps = [step for step in steps if step.get("name") == "Planner PHP"]
        return bool(php_steps) and all(
            step.get("conclusion") == expected for step in php_steps
        )
    return True


def proof_increment_known(before, head):
    try:
        git("cat-file", "-e", before + "^{commit}")
    except subprocess.CalledProcessError:
        git("fetch", "--depth=1", "origin", before)
    changes = diff_changes(before, head)
    # A module fingerprint covers declared inputs, not an unknown new root or
    # structural change. Classify the proof-to-head increment independently of
    # the cumulative PR diff, which can remain full after an earlier workflow.
    if changes and selected_modules(changes, before, head) is None:
        return False
    return True


def same_module_inputs(before, head, module, cache=None):
    if cache is not None and immutable_commit(before) and immutable_commit(head):
        known = cache.pair(before, head)
    else:
        known = proof_increment_known(before, head)
    if not known:
        return False
    return module_fingerprint(before, module, cache) == module_fingerprint(
        head, module, cache
    )


def github_advanced_base(parent, base):
    """Whether a merge's first parent is the recorded base or its descendant.

    The pull_request payload pins BASE_SHA at push time, but GitHub rebuilds
    refs/pull/N/merge against the current base tip, so the merge's first
    parent can move forward while the event (and every re-run of it) keeps
    the older value. A first parent descending from the recorded base is
    that movement; any other tip is a base this event never claimed.
    """
    if parent == base:
        return True
    try:
        git("cat-file", "-e", base + "^{commit}")
    except subprocess.CalledProcessError:
        git("fetch", "--depth=1", "origin", base)
    for deepen in (None, "250", "2000"):
        if deepen is not None:
            # Shallow history can hide the commits connecting two present
            # objects; deepen along the parent tip before believing a "no".
            git("fetch", f"--deepen={deepen}", "origin", parent)
        verdict = subprocess.run(
            ["git", "merge-base", "--is-ancestor", base, parent],
            stderr=subprocess.DEVNULL,
        )
        if verdict.returncode == 0:
            return True
        if verdict.returncode != 1 or (
            git("rev-parse", "--is-shallow-repository").strip() != b"true"
        ):
            return False
    return False


def planner_build_flag(commit, *, source=None, base=None):
    """Reconstruct a CI merge's flag only from available native Git evidence.

    `plan` publishes this flag from `change_flags(diff(BASE_SHA, HEAD_SHA))`:
    everything the tested merge carries that the recorded base does not, which
    includes whatever main landed on `apps/planner` after the event was
    published. Verification recomputes that same diff when a base is supplied,
    so the flag the recipe acts on and the flag this proves are one quantity.
    Comparing instead the merge's own contribution (first parent to merge)
    contradicts `plan` on an innocent PR whenever main advanced in between.
    """
    try:
        try:
            git("cat-file", "-e", commit + "^{commit}")
        except subprocess.CalledProcessError:
            git("fetch", "--depth=1", "origin", commit)
        headers = git("cat-file", "commit", commit).split(b"\n\n", 1)[0]
        parents = [
            line.removeprefix(b"parent ").decode("ascii")
            for line in headers.splitlines()
            if line.startswith(b"parent ")
        ]
        if (
            len(parents) != 2
            or parents[0] == parents[1]
            or any(re.fullmatch(r"[0-9a-f]{40}", parent) is None for parent in parents)
            or (source is not None and parents[1] != source)
            or (base is not None and not github_advanced_base(parents[0], base))
        ):
            return None
        # cat-file reads actual parent headers even at a shallow boundary;
        # rev-list can silently present that same merge as a root commit.
        for parent in parents:
            git("cat-file", "-e", parent + "^{commit}")
        # A supplied base is already present: github_advanced_base() either
        # matched it exactly or fetched it to prove the ancestry above.
        tested = parents[0] if base is None else base
        return change_flags(diff_changes(tested, commit))["planner_build_changed"]
    except (OSError, subprocess.SubprocessError, UnicodeError, ValueError):
        return None


def verify_planner_invocation():
    """Reject a PR job whose actual recipe flag differs from its Git diff."""
    if os.environ.get("EVENT_NAME") != "pull_request":
        print("Planner invocation verification is only required for PR reuse.")
        return
    base = os.environ.get("BASE_SHA", "")
    head = os.environ.get("HEAD_SHA", "")
    declared = os.environ.get("PLANNER_BUILD_CHANGED", "")
    if any(
        re.fullmatch(r"[0-9a-f]{40}", value) is None for value in (base, head)
    ) or declared not in {"true", "false"}:
        raise SystemExit("Planner invocation condition evidence is incomplete.")
    actual = planner_build_flag(head, base=base)
    if actual is None or declared != str(actual).lower():
        raise SystemExit(
            "Planner invocation flag does not match the verified PR merge."
        )
    print(f"Verified Planner invocation: planner_build_changed={declared}.")


def same_module_conditions(run, commit, head, module):
    if module != "planner":
        return True
    source = run.get("head_sha", "")
    base = os.environ.get("BASE_SHA", "")
    if any(
        not isinstance(value, str) or re.fullmatch(r"[0-9a-f]{40}", value) is None
        for value in (source, base)
    ):
        return False
    before = planner_build_flag(commit, source=source)
    current = planner_build_flag(head, base=base)
    return before is not None and current is not None and before == current


def reusable_modules(modules, head):
    """Only completed successful module jobs on identical declared inputs.

    A failed overall run can contain a green independent module. Search only
    this PR's recent runs; cancellation/failure/skipped work is never a proof.
    The final gate independently reads the same immutable attempt and inputs.
    """
    number = os.environ.get("PR_NUMBER", "")
    if os.environ.get("EVENT_NAME") != "pull_request" or not number.isdecimal():
        return {}
    runs = api(
        f"repos/{os.environ['REPOSITORY']}/actions/workflows/check.yml/runs?event=pull_request&per_page=10"
    )["workflow_runs"]
    proofs = {}
    cache = ProofCache()
    for run in runs:
        if (
            run.get("status") != "completed"
            or run.get("event") != "pull_request"
            or run.get("path") != WORKFLOW
            or run.get("head_sha") == os.environ.get("HEAD_SHA")
            or not any(
                str(pull.get("number")) == number
                for pull in run.get("pull_requests", [])
            )
        ):
            continue
        commit = tested_commit(run)
        if commit is None:
            continue
        jobs = run_module_jobs(run)
        for module in modules:
            if module in proofs or module in DIFF_GUARDED_MODULES:
                continue
            planner_flag = (
                planner_build_flag(commit, source=run.get("head_sha"))
                if module == "planner"
                else None
            )
            job = next(
                (
                    job
                    for job in jobs
                    if successful_module_job(
                        job, module, planner_build_changed=planner_flag
                    )
                ),
                None,
            )
            if (
                job is not None
                and same_module_conditions(run, commit, head, module)
                and same_module_inputs(commit, head, module, cache)
            ):
                proofs[module] = {
                    "run": run["id"],
                    "attempt": run["run_attempt"],
                    "job": job["id"],
                    "commit": commit,
                    "inputs": module_fingerprint(head, module, cache),
                }
        if len(proofs) == len(modules):
            break
    return proofs


def validate_module_reuse(proofs, required, head):
    if (
        not isinstance(proofs, dict)
        or set(proofs) - set(required)
        or set(proofs) & DIFF_GUARDED_MODULES
    ):
        return False
    runs = {}
    cache = ProofCache()
    for module, proof in proofs.items():
        if not isinstance(proof, dict) or set(proof) != {
            "run",
            "attempt",
            "job",
            "commit",
            "inputs",
        }:
            return False
        key = proof["run"]
        if key not in runs:
            run = api(f"repos/{os.environ['REPOSITORY']}/actions/runs/{key}")
            if (
                run.get("status") != "completed"
                or run.get("path") != WORKFLOW
                or run.get("event") != "pull_request"
                or run.get("run_attempt") != proof["attempt"]
                or tested_commit(run) != proof["commit"]
            ):
                return False
            if not any(
                str(pull.get("number")) == os.environ.get("PR_NUMBER")
                for pull in run.get("pull_requests", [])
            ):
                return False
            runs[key] = run, run_module_jobs(run)
        run, jobs = runs[key]
        if proof["attempt"] != run["run_attempt"] or proof["commit"] != tested_commit(
            run
        ):
            return False
        planner_flag = (
            planner_build_flag(proof["commit"], source=run.get("head_sha"))
            if module == "planner"
            else None
        )
        if not any(
            job.get("id") == proof["job"]
            and successful_module_job(job, module, planner_build_changed=planner_flag)
            for job in jobs
        ):
            return False
        if (
            not same_module_conditions(run, proof["commit"], head, module)
            or proof["inputs"] != module_fingerprint(head, module, cache)
            or not same_module_inputs(proof["commit"], head, module, cache)
        ):
            return False
    return True


def write_output(name, value):
    with Path(os.environ["GITHUB_OUTPUT"]).open("a") as output:
        output.write(f"{name}={value}\n")


def plan():
    event = os.environ["EVENT_NAME"]
    head = os.environ["HEAD_SHA"]
    base = os.environ.get("BASE_SHA", "")
    changes = []
    candidate = list(FULL_LANES)
    mode = "full"
    reason = "The complete package and native integration checks are required."
    error = ""
    if base and set(base) != {"0"}:
        try:
            try:
                git("cat-file", "-e", base + "^{commit}")
            except subprocess.CalledProcessError:
                git("fetch", "--depth=1", "origin", base)
            formatting = subprocess.run(["git", "diff", "--check", base, head])
            if formatting.returncode:
                raise SystemExit(formatting.returncode)
            assets = new_acceptance_binaries(base, head)
            if assets:
                raise SystemExit(
                    "Store new acceptance media in ~/de-linker-data/acceptance/: "
                    + ", ".join(assets)
                )
            changes = diff_changes(base, head)
            candidate = classify(changes, base, head)
            if event == "pull_request":
                if not candidate:
                    mode = "docs"
                    reason = "Documentation and acceptance records only."
                elif candidate != list(FULL_LANES):
                    try:
                        proven = checked_base(base)
                    except (OSError, subprocess.SubprocessError, KeyError, ValueError):
                        proven = False
                    if proven:
                        mode = "scoped"
                        reason = "Only declared package inputs changed on a fully checked base."
                    else:
                        reason = (
                            "No fully checked base; narrow selection is not allowed."
                        )
        except (
            OSError,
            subprocess.SubprocessError,
            UnicodeError,
            KeyError,
            ValueError,
            IndexError,
        ) as exception:
            error = f"{type(exception).__name__}: {exception}"
            candidate = list(FULL_LANES)
            mode = "full"
            reason = "The complete diff could not be proven; the final gate will reject an incomplete ledger."
    if event == "push":
        if not candidate and changes and not error:
            mode = "docs"
            reason = "Documentation and acceptance records only."
        else:
            mode = "full"
            try:
                run = checked_pr_tree(head)
                if run:
                    mode = "reuse"
                    reason = f"Identical Git tree already checked by pull-request run {run['id']}."
            except (OSError, subprocess.SubprocessError, KeyError, ValueError):
                reason = "No proven successful check for this tree; complete checks required."
    selected = (
        []
        if mode in {"docs", "reuse"}
        else list(FULL_LANES)
        if mode == "full"
        else candidate
    )
    required_modules = modules_for_lanes(selected, changes, base, head)
    reused = {}
    if mode in {"scoped", "full"}:
        try:
            reused = reusable_modules(required_modules, head)
        except (OSError, subprocess.SubprocessError, KeyError, ValueError):
            # No proof means execute, never silently skip the affected module.
            reused = {}
    try:
        executed_modules, reused = execution_plan(required_modules, reused)
    except ValueError as exception:
        error = error or f"{type(exception).__name__}: {exception}"
        executed_modules, reused = list(required_modules), {}
    selected = [
        lane
        for lane in LANES
        if any(module_lane(module) == lane for module in executed_modules)
    ]
    ledger = {
        "base": base,
        "head": head,
        "mode": mode,
        "candidate": candidate,
        "lanes": selected,
        "modules": required_modules,
        "reused": reused,
        "changes_sha256": changes_digest(changes),
    }
    if error:
        ledger["error"] = error
    write_output("mode", mode)
    write_output("ledger", json.dumps(ledger, separators=(",", ":")))
    for lane in LANES:
        write_output(lane, str(lane in selected).lower())
    for lane in ("php", "js", "python", "build", "native"):
        write_output(
            lane + "_matrix",
            json.dumps(module_matrix(executed_modules, lane), separators=(",", ":")),
        )
    for name, changed in change_flags(changes).items():
        write_output(name, str(changed).lower())
    lines = [
        f"### Validation scope: {mode}",
        "",
        reason,
        "",
        "| Status | Path | Package lane |",
        "| --- | --- | --- |",
    ]
    for status, path in changes:
        isolated = classify([(status, path)], base, head) if base else FULL_LANES
        lanes = ", ".join(isolated) if isolated != FULL_LANES else "full"
        lines.append(f"| {status} | `{path.replace('|', chr(92) + '|')}` | {lanes} |")
    lines.extend(
        ["", "| Module | Actual command / proven prior job |", "| --- | --- |"]
    )
    for module in required_modules:
        proof = reused.get(module)
        detail = " ".join(MODULE_COMMANDS[module])
        if proof:
            detail = f"reuse run {proof['run']} attempt {proof['attempt']} job {proof['job']}; same inputs {proof['inputs']}"
        lines.append(f"| {module} | `{detail}` |")
    if error:
        lines.extend(["", f"Ledger error: `{error}`"])
    with Path(os.environ["GITHUB_STEP_SUMMARY"]).open("a") as summary:
        summary.write("\n".join(lines) + "\n")
    print("\n".join(lines))


def audit_gate(ledger, results, changes):
    errors = []
    if results.get("plan", {}).get("result") != "success":
        return ["plan did not succeed"]
    if ledger.get("error"):
        errors.append(f"plan could not prove the complete diff: {ledger['error']}")
    if ledger.get("base") != os.environ.get("BASE_SHA", "") or ledger.get(
        "head"
    ) != os.environ.get("HEAD_SHA"):
        errors.append("plan and gate use different commits")
    if ledger.get("changes_sha256") != changes_digest(changes):
        errors.append("the changed-path ledger is incomplete or different")
    candidate = classify(changes, ledger.get("base", ""), ledger.get("head", ""))
    if ledger.get("candidate") != candidate:
        errors.append("the independently recomputed package selection differs")
    mode = ledger.get("mode")
    event = os.environ.get("EVENT_NAME", "")
    selected = ledger.get("lanes")
    if mode not in {"docs", "full", "scoped", "reuse"}:
        errors.append("unrecognized validation mode")
    if (
        not isinstance(selected, list)
        or set(selected) - set(LANES)
        or len(selected) != len(set(selected))
    ):
        errors.append("invalid lane list")
        selected = []
    if mode in {"docs", "reuse"} and selected:
        errors.append("a documentation or reused run cannot execute package jobs")
    if mode == "docs" and (candidate or event not in {"pull_request", "push"}):
        errors.append("documentation scope requires only non-runtime changes")
    if mode == "reuse" and event != "push":
        errors.append("identical-tree reuse is only valid for a main push")
    required_lanes = (
        candidate if mode == "scoped" else list(FULL_LANES) if mode == "full" else []
    )
    try:
        required = modules_for_lanes(
            required_lanes, changes, ledger.get("base", ""), ledger.get("head", "")
        )
    except ValueError as exception:
        errors.append(f"the lane and module selections disagree: {exception}")
        required = []
    if ledger.get("modules") != required:
        errors.append("the independently recomputed module selection differs")
    reused = ledger.get("reused", {})
    if (
        not isinstance(reused, dict)
        or set(reused) - set(required)
        or (reused and mode not in {"scoped", "full"})
    ):
        errors.append("invalid module reuse ledger")
        reused = {}
    try:
        executed, _kept = execution_plan(required, reused)
    except ValueError as exception:
        errors.append(f"module execution floor: {exception}")
        executed = list(required)
    expected_lanes = [
        lane
        for lane in LANES
        if any(module_lane(module) == lane for module in executed)
    ]
    if selected != expected_lanes:
        errors.append("executed lanes differ from required modules and explicit reuse")
    if mode in {"scoped", "full"} and required and not executed:
        errors.append("a changed tree cannot report success with no executing module")
    if mode == "scoped" and (
        not candidate or candidate == list(FULL_LANES) or event != "pull_request"
    ):
        errors.append("invalid scoped validation mode")
    for lane in LANES:
        actual = results.get(lane, {}).get("result")
        expected = "success" if lane in selected else "skipped"
        if actual != expected:
            errors.append(f"{lane}: expected {expected}, got {actual}")
    return errors


def gate():
    ledger = json.loads(os.environ["EXPECTED_LEDGER"])
    results = json.loads(os.environ["JOB_RESULTS"])
    if git("rev-parse", "HEAD").decode().strip() != os.environ["HEAD_SHA"]:
        raise ValueError("The gate checked out a different commit")
    base = os.environ["BASE_SHA"]
    if base and set(base) != {"0"}:
        try:
            git("cat-file", "-e", base + "^{commit}")
        except subprocess.CalledProcessError:
            git("fetch", "--depth=1", "origin", base)
        changes = diff_changes(base, os.environ["HEAD_SHA"])
    else:
        changes = []
    errors = audit_gate(ledger, results, changes)
    if not errors and ledger["mode"] in {"scoped", "reuse"}:
        try:
            proven = (
                checked_base(base)
                if ledger["mode"] == "scoped"
                else bool(checked_pr_tree(os.environ["HEAD_SHA"]))
            )
        except (OSError, subprocess.SubprocessError, KeyError, ValueError):
            proven = False
        if not proven:
            errors.append(f"the {ledger['mode']} proof could not be reproduced")
    if not errors and ledger.get("reused"):
        try:
            if not validate_module_reuse(
                ledger["reused"], ledger["modules"], os.environ["HEAD_SHA"]
            ):
                errors.append(
                    "module success/input reuse proof could not be reproduced"
                )
        except (OSError, subprocess.SubprocessError, KeyError, ValueError):
            errors.append("module success/input reuse proof unavailable")
    for lane in LANES:
        print(f"{lane}: {results.get(lane, {}).get('result')}")
    if errors:
        for error in errors:
            print(f"GATE FAILURE: {error}", file=sys.stderr)
        raise SystemExit(1)
    print(
        f"Validated {ledger['mode']}: every selected job succeeded; every other job was skipped."
    )


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "command", choices=("plan", "classify", "gate", "verify-planner")
    )
    parser.add_argument("--base", default="")
    parser.add_argument("--head", default="HEAD")
    args = parser.parse_args()
    if args.command == "plan":
        plan()
    elif args.command == "gate":
        gate()
    elif args.command == "verify-planner":
        verify_planner_invocation()
    else:
        changes = diff_changes(args.base, args.head)
        print(
            json.dumps(
                {"changes": changes, "lanes": classify(changes, args.base, args.head)},
                indent=2,
            )
        )


if __name__ == "__main__":
    main()
