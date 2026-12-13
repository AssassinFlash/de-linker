"""Classify the changed Git objects and validate their build manifests."""

import hashlib
import json
import re
import subprocess
from pathlib import Path

from ci_inputs import (
    CABLE_ADOPTION,
    COMMERCE_COMPATIBILITY,
    COMMERCE_PROTECTION_CLIENT,
    CONTENT_TESTS,
    CONTROL_INPUTS,
    GENIE_COMMERCE_INPUTS,
    LOCAL_ENGINE_INPUTS,
    LOCAL_FIXTURE_INPUTS,
    LOCAL_PREFLIGHT_INPUTS,
    MODULE_COMMANDS,
    NATIVE_GROUPS,
    acceptance_record,
    commerce_migration_input,
    document,
    engine_planner_input,
    fixture_consumers,
    local_test_module,
    non_runtime_path,
    plugin_js_test_owner,
    under,
)


def selected_modules(changes, base="", head=""):
    """Known package/dependency union; None means shared/structural fallback."""
    if not changes or any(status not in {"A", "M", "D"} for status, _ in changes):
        return None
    if any(
        not (
            non_runtime_change(status, path, base, head)
            if document(path) or acceptance_record(path)
            else regular_change(status, path, base, head)
        )
        for status, path in changes
    ):
        return None
    runtime = [(status, path) for status, path in changes if not non_runtime_path(path)]
    if not runtime:
        return []
    if all(status == "M" and presentation(path) for status, path in runtime):
        return ["presentation"]
    selected = set()
    native = {"native:" + name for name in NATIVE_GROUPS}
    planner_changed = any(
        path.startswith(("apps/planner/", "plugins/linker-tools/build/planner/"))
        for _, path in runtime
    )
    for _status, path in runtime:
        consumers = fixture_consumers(path)
        selected.update(consumers)
        if consumers and path.startswith("docs/"):
            continue
        if path in CONTROL_INPUTS or path.startswith(".github/"):
            return None
        # ci-content runs these scanner tests through its recipes. Changes to a
        # test can change which source files a proof reads.
        if path in CONTENT_TESTS:
            selected.add("content")
            continue
        test_owner = plugin_js_test_owner(path)
        if test_owner is not None:
            selected.add("js:" + test_owner)
            continue
        if path.startswith(("apps/solution-lp/", "plugins/linker-commerce/assets/solution-lp/")):
            selected.update(("js:commerce", "build:commerce"))
        elif path.startswith(("apps/planner/", "plugins/linker-tools/build/planner/")):
            selected.add("planner")
            # Native Engine contracts read browser schemas and shared fixtures
            # directly, beyond the solar preparation-flow fixture family.
            if engine_planner_input(path):
                selected.add("engine")
        elif path == "plugins/linker-tools/build/manifest.json":
            if planner_changed and planner_manifest_isolated(base, head):
                if not tools_manifest_matches_changes(changes, base, head):
                    return None
                continue
            if not tools_manifest_matches_changes(changes, base, head):
                return None
            # The Tools build lane independently checks and reproduces its
            # committed manifest. Keep the same consumers as other Tools builds.
            selected.update(("js:tools", "build:tools", "php:tools"))
            selected.update(native)
        elif path.startswith("services/engine/"):
            selected.add("engine")
            if under(path, LOCAL_ENGINE_INPUTS):
                selected.add("python:local")
            if path.startswith("services/engine/tests/fixtures/"):
                selected.update(("genie", "php:commerce", "php:tools"))
            if path.startswith("services/engine/schemas/"):
                selected.add("planner")
            if path.endswith("/assistant_context.py"):
                selected.add("genie")
        elif path.startswith("services/genie/"):
            selected.add("genie")
            if path.startswith("services/genie/tests/fixtures/"):
                selected.update(("php:commerce", "php:tools"))
            if path == "services/genie/tests/page_cache_probe.py":
                selected.add("native:inquiry")
        elif path.startswith("fixtures/planning/") or path.startswith(
            (
                "docs/research/2026-10-23-pv-inputs/raw/",
                "docs/research/2026-10-24-pv-generation/raw/",
            )
        ):
            selected.update(("engine", "planner"))
        elif path.startswith("tools/local/"):
            selected.add("python:local")
            if not local_test_module(path):
                selected.update(("python:pull", "python:cutover"))
                selected.update(native)
                if path in LOCAL_PREFLIGHT_INPUTS:
                    selected.add("content")
            if path.endswith(".php") or path.split("/")[-1].startswith(
                ("composer", "phpstan", "phpcs")
            ):
                selected.add("php:local")
                selected.update(native)
        elif path.startswith(("tools/migrate/", "tools/pull/", "tools/cutover/")):
            selected.add("python:" + path.split("/")[1])
            if commerce_migration_input(path):
                selected.add("php:commerce")
        elif path.startswith("tools/windpress-node-compile"):
            # The headless WindPress compile is deploy-flow tooling; its test
            # runs from the cutover package (tools/cutover/tests).
            selected.add("python:cutover")
        elif path.startswith("tools/faq/") or re.match(
            r"docs/research/2026-10-20-campaign-\d+/harness/", path
        ):
            selected.add("python:harnesses")
        elif path.startswith("tests/e2e/"):
            selected.add("js:e2e")
        elif path.startswith("mu-plugins/"):
            selected.add("php:mu")
            selected.update(native)
        elif path == CABLE_ADOPTION:
            # The CLI reads this once for adoption. Engine/Genie consume Woo
            # publications, never this input file as a runtime data source.
            selected.update(("php:commerce", "content"))
        elif path.startswith("plugins/"):
            parts = path.split("/")
            package = parts[1]
            if package not in {"linker-commerce", "linker-tools", "linker-i18n"}:
                return None
            name = package.removeprefix("linker-")
            relative = "/".join(parts[2:])
            if (
                relative.startswith(
                    ("src/", "assets/", "build/", "tests/js/", "tests/e2e/")
                )
                or path.endswith((".ts", ".tsx", ".mjs", ".cjs", ".mts"))
                or parts[-1] in {"package.json", "package-lock.json", "tsconfig.json"}
            ):
                if name == "i18n":
                    return None
                selected.update(("js:" + name, "build:" + name, "php:" + name))
                if path == COMMERCE_PROTECTION_CLIENT:
                    selected.add("js:tools")
                selected.update(native)
                if name == "tools" and relative.startswith("src/genie/"):
                    selected.add("genie")
            elif (
                path.endswith(".php")
                or path == COMMERCE_COMPATIBILITY
                or relative.startswith(("content/", "languages/", "tests/php/"))
                or parts[-1].startswith(("composer.", "phpunit", "phpstan", "phpcs"))
            ):
                selected.add("php:" + name)
                selected.update(native)
                if name in {"commerce", "i18n"}:
                    selected.add("php:tools")
                if name == "i18n":
                    selected.add("php:commerce")
                if not relative.startswith("tests/"):
                    selected.add("content")
                if path == COMMERCE_COMPATIBILITY:
                    selected.update(("engine", "python:migrate"))
                if name == "commerce" and relative.startswith(
                    "includes/Products/Publication"
                ):
                    selected.update(("engine", "genie"))
                if name == "commerce" and under(path, GENIE_COMMERCE_INPUTS):
                    selected.add("genie")
                if path in LOCAL_FIXTURE_INPUTS:
                    selected.add("python:local")
                # Planner PHP is exercised by Tools and native consumers.
                # Engine/Planner recipes do not load these PHP sources; their
                # cross-language protocols are represented by the schemas and
                # fixtures selected independently above.
                if name == "tools" and relative.startswith(
                    ("includes/Genie/", "includes/Protection/")
                ):
                    selected.add("genie")
            else:
                return None
        else:
            return None
    return [module for module in MODULE_COMMANDS if module in selected]


def git(*args):
    return subprocess.check_output(["git", *args], stderr=subprocess.DEVNULL)


def regular_file(commit, path):
    if not commit:
        file = Path(path)
        return (
            file.is_file() and not file.is_symlink() and not file.stat().st_mode & 0o111
        )
    entries = git("ls-tree", commit, "--", path).split()
    return bool(entries) and entries[0] == b"100644"


def file_content(commit, path):
    return git("show", f"{commit}:{path}") if commit else Path(path).read_bytes()


def non_runtime_file(commit, path):
    if not regular_file(commit, path):
        return False
    content = file_content(commit, path)
    if acceptance_record(path):
        if path.endswith(".png"):
            return content.startswith(b"\x89PNG\r\n\x1a\n")
        if path.endswith((".jpg", ".jpeg")):
            return content.startswith(b"\xff\xd8\xff")
        if path.endswith(".pdf"):
            return content.startswith(b"%PDF-")
        json.loads(content)
        return True
    if b"\0" in content:
        return False
    content.decode("utf-8")
    return True


def regular_change(status, path, base, head):
    revisions = {"M": (base, head), "A": (head,), "D": (base,)}.get(status, ())
    return bool(revisions) and all(regular_file(rev, path) for rev in revisions)


def non_runtime_change(status, path, base, head):
    revisions = {"M": (base, head), "A": (head,), "D": (base,)}.get(status, ())
    return bool(revisions) and all(non_runtime_file(rev, path) for rev in revisions)


def presentation(path):
    return (
        bool(
            re.fullmatch(
                r"plugins/linker-commerce/content/(livecanvas/(de/)?[a-z0-9_-]+[.]html|windpress/[a-z0-9_-]+[.]css)",
                path,
            )
        )
        or path
        == "plugins/linker-commerce/tests/php/Unit/Presentation/TemplatesTest.php"
    )


def manifest_entries(commit):
    def unique_pairs(pairs):
        result = {}
        for key, value in pairs:
            if key in result:
                raise ValueError("Duplicate Tools manifest entry")
            result[key] = value
        return result

    value = json.loads(
        file_content(commit, "plugins/linker-tools/build/manifest.json"),
        object_pairs_hook=unique_pairs,
    )
    if not isinstance(value, dict) or set(value) != {"sources", "build"}:
        raise ValueError("Unexpected Tools manifest")
    for section in value.values():
        if not isinstance(section, dict) or not all(
            isinstance(path, str)
            and isinstance(digest, str)
            and re.fullmatch(r"[0-9a-f]{64}", digest)
            for path, digest in section.items()
        ):
            raise ValueError("Invalid Tools manifest entries")
    return value


def planner_manifest_isolated(base, head):
    if not base:
        return False
    try:
        before = manifest_entries(base)
        after = manifest_entries(head)
    except (OSError, subprocess.SubprocessError, TypeError, ValueError):
        return False
    if before["sources"] != after["sources"]:
        return False
    for entries in (before["build"], after["build"]):
        if not any(path.startswith("build/planner/") for path in entries):
            return False
    before_other = {
        path: digest
        for path, digest in before["build"].items()
        if not path.startswith("build/planner/")
    }
    after_other = {
        path: digest
        for path, digest in after["build"].items()
        if not path.startswith("build/planner/")
    }
    return before_other == after_other


def tools_manifest_matches_changes(changes, base, head):
    """Prove each manifest digest change belongs to an actual Tools file change."""
    if not base:
        return False
    try:
        before, after = manifest_entries(base), manifest_entries(head)
        required = {
            "package.json",
            "package-lock.json",
            "webpack.config.js",
            "project-input-contracts.json",
        }
        for manifest in (before, after):
            if not required <= manifest["sources"].keys() or not manifest["build"]:
                return False
            for section, entries in manifest.items():
                for path in entries:
                    if (
                        "\\" in path
                        or any(part in {"", ".", ".."} for part in path.split("/"))
                        or (
                            section == "sources"
                            and path not in required
                            and path != "bin/build.cjs"
                            and (
                                not path.startswith("src/")
                                or re.search(r"\.(?:test|stories)\.[jt]sx?$", path)
                            )
                        )
                        or (
                            section == "build"
                            and (
                                not path.startswith("build/")
                                or path == "build/manifest.json"
                            )
                        )
                    ):
                        return False
        statuses = {path: status for status, path in changes}
        prefix = "plugins/linker-tools/"
        for path, status in statuses.items():
            if not path.startswith(prefix):
                continue
            name = path.removeprefix(prefix)
            if name in required or (
                name.startswith("src/")
                and not re.search(r"\.(?:test|stories)\.[jt]sx?$", name)
            ):
                section = "sources"
            elif name.startswith("build/") and name != "build/manifest.json":
                section = "build"
            else:
                continue
            left, right = before[section], after[section]
            expected = (
                "M"
                if name in left and name in right
                else "D"
                if name in left
                else "A"
                if name in right
                else ""
            )
            if status != expected or left.get(name) == right.get(name):
                return False
        modified = False
        for section in ("sources", "build"):
            left, right = before[section], after[section]
            for name in left.keys() | right.keys():
                if left.get(name) == right.get(name):
                    continue
                modified = True
                path = prefix + name
                expected = (
                    "M"
                    if name in left and name in right
                    else "D"
                    if name in left
                    else "A"
                )
                if statuses.get(path) != expected:
                    return False
                for revision, entries in ((base, left), (head, right)):
                    if (
                        name in entries
                        and hashlib.sha256(file_content(revision, path)).hexdigest()
                        != entries[name]
                    ):
                        return False
        return modified
    except (OSError, subprocess.SubprocessError, TypeError, ValueError):
        return False
