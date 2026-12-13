"""Keep npm ci and its parser consumers together within one checkout."""

import fcntl
from pathlib import Path
import subprocess
import sys

HERE = Path(__file__).resolve().parent


def run(action, *args):
    if action == "check":
        command = [str(HERE / "check.py"), *args]
    elif action == "test" and not args:
        command = ["-m", "unittest", "discover", "-s", str(HERE), "-v"]
    else:
        raise ValueError("Expected check [arguments] or test")

    # npm ci replaces node_modules. Lock its input outside that directory.
    # Separate checkouts have separate lockfiles, including in CI.
    with (HERE / "package-lock.json").open("rb") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        install = subprocess.run(
            [
                "npm", "ci", "--loglevel", "error", "--no-progress",
                "--prefix", str(HERE), "--ignore-scripts", "--include=dev",
                "--no-audit", "--no-fund",
            ],
            stdout=sys.stderr,
        )
        if install.returncode:
            return install.returncode
        return subprocess.run([sys.executable, "-B", *command]).returncode


if __name__ == "__main__":
    sys.exit(run(*sys.argv[1:]))
