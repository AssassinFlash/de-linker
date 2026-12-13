"""Keep the existing limit after a rename, shrink, or emergency repair."""

import hashlib
import json
from datetime import UTC, date, datetime, timedelta

from snapshots import EXCEPTIONS, role

LIMIT = 1000
FIELDS = {
    "rule",
    "path",
    "base",
    "ceiling",
    "sha256",
    "owner",
    "reason",
    "expires",
    "repair",
    "verification",
}


def records(files):
    entries = json.loads(files.get(EXCEPTIONS, "[]"))
    if not isinstance(entries, list):
        raise TypeError("Expected an array of structural exceptions")
    result = {}
    for item in entries:
        if (
            not isinstance(item, dict)
            or set(item) != FIELDS
            or not all(
                isinstance(item[k], str) and item[k].strip()
                for k in FIELDS - {"ceiling"}
            )
            or item["rule"] != "oversize"
            or date.fromisoformat(item["expires"]).isoformat() != item["expires"]
            or type(item["ceiling"]) is not int
            or item["path"] in result
        ):
            raise ValueError("Invalid or duplicate oversize exception")
        result[item["path"]] = item
    return result


def check_size(base, previous, candidate, moved):
    try:
        old_records, new_records = records(previous), records(candidate)
    except (ValueError, TypeError) as exc:
        yield f"exception {exc}"
        return
    today = datetime.now(UTC).date()
    names = {old: new for new, old in moved.items()}
    for path, old_path in moved.items():
        if (
            role(old_path) == "source"
            and role(path) != "source"
            and len(previous[old_path].splitlines()) > LIMIT
        ):
            yield f"scope-change {old_path} -> {path} moves historical debt outside the source check"
    for old_path, record in old_records.items():
        path = names.get(old_path, old_path)
        if (
            new_records.get(path) != record
            and len(candidate.get(path, "").splitlines()) > record["ceiling"]
        ):
            yield f"exception {old_path} must be repaired before removal or replacement"

    for name, text in candidate.items():
        if role(name) != "source":
            continue
        old_name = moved.get(name, name)
        prior = previous.get(old_name, "") if role(old_name) == "source" else ""
        old, new = len(prior.splitlines()), len(text.splitlines())
        ceiling = max(LIMIT, old)
        record = new_records.pop(name, None)
        if record:
            existing = old_records.get(name)
            if (
                not (str(today) < record["expires"] <= str(today + timedelta(days=7)))
                or record["sha256"] != hashlib.sha256(text.encode()).hexdigest()
                or new <= record["ceiling"]
                or (existing and record != existing)
                or (
                    not existing
                    and (record["base"] != base or record["ceiling"] != ceiling)
                )
            ):
                yield f"exception {name} expired, changed, resolved or bound to another version"
            else:
                print(
                    f"EXCEPTION oversize {name} owner={record['owner']} expires={record['expires']}"
                )
        elif new > ceiling:
            yield f"oversize {name} {old} -> {new}"
        elif new > 500 and prior != text:
            print(f"REVIEW review-size {name} {old} -> {new}")
    for unused in new_records:
        yield f"exception {unused} has no corresponding source"
