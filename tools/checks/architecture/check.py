"""Check a candidate tree against its integration base."""

import argparse
import json
import subprocess
import sys

from dependencies import references, regressions
from entries import entry_findings
from inventory import inventory
from size import check_size
from snapshots import commit, renames, role, sources


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--base", default="origin/main")
    action = parser.add_mutually_exclusive_group()
    action.add_argument(
        "--inventory", metavar="REV", help="print debt at a commit as JSON"
    )
    action.add_argument("--head", help="candidate commit (default: working tree)")
    args = parser.parse_args()
    if args.inventory:
        print(json.dumps(inventory(commit(args.inventory)), indent=2, sort_keys=True))
        return 0
    base = commit(args.base)
    head = commit(args.head) if args.head else None
    print(f"Architecture {base} -> {head or 'working tree'}")
    previous = sources(base)
    candidate = sources(head)
    moved = renames(base, head, previous, candidate)
    before, after = references(previous), references(candidate)
    errors = list(regressions(before, after, moved))
    for critical, message in entry_findings(previous, candidate, before, after, moved):
        if critical:
            errors.append(message)
        else:
            print("REVIEW", message)
    errors.extend(check_size(base, previous, candidate, moved))
    for error in errors:
        print(f"FAIL {error}")
    count = sum(role(path) == "source" for path in candidate)
    print(
        f"{count} sources, {len(after.runtime)} static edges, {len(errors)} regressions"
    )
    return int(bool(errors))


if __name__ == "__main__":
    try:
        sys.exit(main())
    except (ValueError, SyntaxError, OSError, subprocess.CalledProcessError) as exc:
        print(f"Architecture check incomplete: {exc}", file=sys.stderr)
        sys.exit(2)
