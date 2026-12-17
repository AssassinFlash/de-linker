"""Keep independently published guide links when replacing the Commerce plugin."""

from __future__ import annotations

import hashlib
import json
import os
import shlex
import subprocess
from pathlib import Path

from linker_cutover.target import Target

PLUGIN = "wp-content/plugins/linker-commerce"
MESH = "data/guide-equipment-mesh.json"
SOURCE = f"plugins/linker-commerce/{MESH}"


def _history(repository: Path) -> dict[str, object]:
    """Bind an intentional revision to the deployed checkout's first-parent history."""

    def git(*args: str) -> bytes:
        return subprocess.check_output(
            ["git", *args],
            cwd=repository,
            env={**os.environ, "GIT_NO_LAZY_FETCH": "1"},
            stderr=subprocess.DEVNULL,
        )

    try:
        head = git("rev-parse", "--verify", "HEAD").decode().strip()
        candidate = git("cat-file", "blob", f"{head}:{SOURCE}")
        changes = git("log", "--first-parent", "--format=%H", head, "--", SOURCE)
        previous = [
            hashlib.sha256(git("cat-file", "blob", f"{revision}:{SOURCE}")).hexdigest()
            for revision in changes.decode().split()[1:]
        ]
    except subprocess.CalledProcessError:
        # An unversioned drill or incomplete checkout can still add mappings.
        return {}
    return {"candidate": hashlib.sha256(candidate).hexdigest(), "previous": previous}


# Run inside the final rename shell. Directory identity cannot detect an edit
# after upload or between an interrupted deployment and resume-deploy.
_CHECK = """
import hashlib, json, sys
from pathlib import Path
live, staged = map(Path, sys.argv[1:3])
history = json.loads(sys.argv[3])

def read(path):
    if path.is_symlink():
        raise SystemExit("unexpected symlink at " + str(path))
    if not path.exists():
        return {}, None
    raw = path.read_bytes()
    data = json.loads(raw)
    if not isinstance(data, dict):
        raise SystemExit("invalid guide map at " + str(path))
    return data, hashlib.sha256(raw).hexdigest()

before, old = read(live)
after, new = read(staged)
revision = new and new == history.get("candidate") and old in history["previous"]
if not revision:
    changed = [k for k in before if k not in after or before[k] != after[k]]
    if changed:
        raise SystemExit(f"{live.name}: reconcile live guide mappings before deploy: " + ", ".join(changed))
"""


def check_script(target: Target, staged_plugin: str, repository: Path | None) -> str:
    """Compare the physical incoming tree with the mappings still serving buyers."""
    live = Path(target.path_of(PLUGIN)) / MESH
    staged = Path(target.path_of(staged_plugin)) / MESH
    proof = _history(repository) if repository else {}
    return shlex.join(
        ["python3", "-c", _CHECK, str(live), str(staged), json.dumps(proof)]
    )
