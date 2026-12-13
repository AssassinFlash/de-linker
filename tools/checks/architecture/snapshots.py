"""Read both revisions from Git. Only local preflight reads the working copy."""

import subprocess
from io import BytesIO
from pathlib import Path


def git(*args):
    return subprocess.check_output(["git", *args])


def commit(ref):
    return (
        git("rev-parse", "--verify", "--end-of-options", ref + "^{commit}")
        .decode()
        .strip()
    )


def renames(base, head, previous, candidate):
    fields = (
        git(
            "diff",
            "--find-renames",
            "--diff-filter=R",
            "--name-status",
            "-z",
            base,
            *([head] if head else []),
            "--",
        )
        .decode()
        .split("\0")
    )
    moves = dict(zip(fields[2::3], fields[1::3], strict=True))
    if not head:
        # Git diff cannot see an unstaged destination. Match exact removed
        # contents once, so copying an existing file still counts as new.
        removed = {
            previous[key]: key
            for key in sorted(previous.keys() - candidate.keys() - set(moves.values()))
        }
        for path in sorted(candidate.keys() - previous.keys() - moves.keys()):
            if original := removed.pop(candidate[path], None):
                moves[path] = original
    return moves


EXCEPTIONS = "tools/checks/architecture/exceptions.json"
SCRIPT = (".ts", ".tsx", ".js", ".jsx", ".mjs", ".mts", ".cjs", ".cts")
STYLES = (".css", ".scss", ".sass", ".less")
ROOTS = ("apps/", "plugins/", "mu-plugins/", "services/", "themes/", "tools/")


def role(name):
    if not name.startswith(ROOTS) or not (
        name.endswith(SCRIPT + (".php", ".py")) or name.lower().endswith(STYLES)
    ):
        return None
    parts = name.split("/")
    if {"node_modules", "vendor"} & set(parts):
        return "external"
    if (
        {"build", "dist"} & set(parts)
        or name.startswith("plugins/linker-commerce/assets/solution-lp/")
        or name.endswith((".d.ts", ".min.js", ".asset.php"))
        or name.lower().endswith(".min.css")
    ):
        return "generated"
    if (
        {"tests", "test", "__tests__", "fixtures", "__fixtures__"} & set(parts)
        or parts[-1].startswith("test_")
        or any(x in parts[-1] for x in (".test.", ".spec.", ".stories."))
    ):
        return "test"
    return "source"


def selected(name):
    return name == EXCEPTIONS or role(name) in ("source", "test")


def sources(revision):
    if not revision:
        paths = git("ls-files", "--cached", "--others", "--exclude-standard", "-z")
        files = {}
        for name in paths.decode().split("\0"):
            if not selected(name):
                continue
            path = Path(name)
            if path.is_symlink():
                raise ValueError(f"Cannot inspect symlink {name}")
            if path.is_file():
                files[name] = path.read_bytes().decode()
        return files

    entries = {}
    for record in git("ls-tree", "-rz", revision).split(b"\0"):
        if not record:
            continue
        meta, name = record.decode().split("\t", 1)
        mode, kind, oid = meta.split()
        if mode == "120000" and selected(name):
            raise ValueError(f"Cannot inspect symlink {name}")
        if mode.startswith("100") and selected(name):
            entries[name] = oid

    # Batch object IDs, not revision:path strings (paths can contain newlines).
    blobs = subprocess.check_output(
        ["git", "cat-file", "--batch"],
        input="".join(oid + "\n" for oid in entries.values()).encode(),
    )
    stream = BytesIO(blobs)
    files = {}
    for name, oid in entries.items():
        actual, kind, size = stream.readline().decode().split()
        if actual != oid or kind != "blob":
            raise ValueError(f"Unavailable source blob for {name}")
        files[name] = stream.read(int(size)).decode()
        if stream.read(1) != b"\n":
            raise ValueError(f"Incomplete source blob for {name}")
    return files
