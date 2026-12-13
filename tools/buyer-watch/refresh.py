"""Limit browser work, keep failures visible, and never accept a stale success."""

import json
import os
import subprocess
import sys
import time
from pathlib import Path

if __name__ == "__main__":
    sys.path.insert(0, str(Path(__file__).resolve().parent))

import watch


def check(path, run_meter, now):
    try:
        previous = json.loads(path.read_bytes())
        fresh = 0 <= now - previous["time"] < 3300
        if (
            fresh
            and set(previous["result"]) == {"en", "de"}
            and all(
                value in ("ok", "mismatch") for value in previous["result"].values()
            )
        ):
            return True
    except (OSError, ValueError, TypeError, KeyError, AttributeError):
        pass
    try:
        result = run_meter()
    except (OSError, ValueError, RuntimeError, subprocess.SubprocessError):
        watch.store(path, {"time": now, "result": {}})
        return False
    watch.store(path, result)
    return True


if __name__ == "__main__":
    from run_meter import run_meter

    os.umask(0o077)
    raise SystemExit(
        0 if check(watch.STATE / "meter.json", run_meter, int(time.time())) else 1
    )
