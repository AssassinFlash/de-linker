"""Run only the online backup with the planner's currently selected environment."""

from __future__ import annotations

import argparse
import json
import os
import re
from pathlib import Path
from uuid import uuid4

PLANNER = Path("/opt/linker-planner")
ARCHIVES = Path("/opt/linker-planner-backup/archives")
SOURCE = "linker-services"


def initialize(directory: Path) -> None:
    """Only explicit first installation can create an empty registry."""
    directory.mkdir(mode=0o700)
    with (directory / "RECOVERY-POINTS.json").open("x") as stream:
        json.dump(
            {
                "source": {"host": SOURCE, "root": str(PLANNER)},
                "maintenance_owner": uuid4().hex,
                "entries": [],
            },
            stream,
        )
        stream.flush()
        os.fsync(stream.fileno())


def command(root: Path, directory: Path) -> list[str]:
    spec = Path(json.loads((root / "selection.json").read_bytes())["current"])
    if (
        spec.name != "spec.json"
        or spec.parent.name != ".deploy"
        or spec.parents[1].parent != root / "releases"
        or not re.fullmatch(r"[a-f0-9]{64}", spec.parents[1].name)
        or spec.resolve(strict=True) != spec
    ):
        raise ValueError("invalid planner selection")
    registry = json.loads((directory / "RECOVERY-POINTS.json").read_bytes())
    return [
        str(spec.parents[1] / ".venv/bin/python"),
        "-I",
        "-B",
        str(Path(__file__).with_name("planner_maintenance.py")),
        "--on-host",
        "--host",
        SOURCE,
        "--root",
        str(root),
        "--archives",
        str(directory),
        "--owner",
        registry["maintenance_owner"],
        "--budget-seconds",
        "1800",
    ]


if __name__ == "__main__":
    os.umask(0o077)
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--initialize", action="store_true")
    if parser.parse_args().initialize:
        initialize(ARCHIVES)
    else:
        args = command(PLANNER, ARCHIVES)
        os.execv(args[0], args)
