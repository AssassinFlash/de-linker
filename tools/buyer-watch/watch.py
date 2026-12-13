"""Correlate saved buyer requests, receipt evidence and actual service outcomes."""

import datetime as dt
import hashlib
import importlib.util
import json
import os
import re
import sqlite3
import subprocess
import sys
import tempfile
from contextlib import closing
from dataclasses import replace
from pathlib import Path

STATE = Path("/opt/linker-buyer-watch/state")
TURNS = Path.home() / ".cache/linker-genie/turns.sqlite"
MAILER = Path("/opt/linker-engine/ops/site-alert.py")
INBOX = {
    "woo_missing",
    "landing_missing",
    "woo_invalidated",
    "woo_not_started",
    "woo_review",
    "wrong_mailbox",
    "wp_unavailable",
    "inbox_unavailable",
}
RETRIEVAL = {"genie_retrieval", "genie_answer"}
STEPS = {
    "step_" + name
    for name in ("candidate", "products", "inputs", "selection", "revision", "run")
}
UI = {"meter_en", "meter_de", "meter_check_unavailable"}
KINDS = (
    STEPS
    | UI
    | INBOX
    | RETRIEVAL
    | {
        "collector_stale",
        "turns_unavailable",
        "catalog_en",
        "catalog_de",
        "planner_gateway",
        "planner_logs_unavailable",
    }
)
GUIDE = {
    **{
        stage: "Selection did not finish this step. Review anonymous planner events and retry that operation."
        for stage in STEPS
    },
    "meter_en": "The live English estimator did not preserve a known import or attached demand.",
    "meter_de": "The live German estimator did not preserve a known import or attached demand.",
    "meter_check_unavailable": "Could not complete the independent browser check of the live meter templates.",
    "woo_missing": "Team mail absent from the expected inbox. Verify the Woo inquiry and mail queue.",
    "woo_not_started": "No team notification was recorded. Inspect the request before any resend.",
    "woo_invalidated": "Notification stopped before delivery. Review the source and staff disposition.",
    "woo_review": "A request is waiting for manual review. Check its hold reason.",
    "landing_missing": "Landing request saved without matching team inbox mail. Check the landing inquiry list.",
    "collector_stale": "The mailbox and WordPress check is overdue. Check the operations Mac and SSH connections.",
    "wrong_mailbox": "The configured team mailbox changed. Reconcile the expected recipient before relying on checks.",
    "wp_unavailable": "The WordPress order and landing records could not be checked.",
    "inbox_unavailable": "The read-only team mailbox check could not finish.",
    "genie_retrieval": "Live document retrieval failed. Verify the provider and repeat a grounded document query.",
    "genie_answer": "A live conversation ended in fallback with an upstream error. Inspect the service trace.",
    "turns_unavailable": "The conversation quality log could not be read.",
    "catalog_en": "English catalog lookup did not return the expected SKU and product link.",
    "catalog_de": "German catalog lookup did not return the expected SKU and product link.",
    "planner_gateway": "Planner returned a server error. Inspect the service log and retest selection.",
    "planner_logs_unavailable": "Could not inspect planner service logs.",
}


def validate(value, allowed=KINDS):
    if not isinstance(value, dict) or not value.keys() <= allowed:
        raise ValueError("invalid category")
    checked = {}
    for key, ids in value.items():
        if (
            not isinstance(ids, list)
            or not 0 < len(ids) <= 500
            or any(type(i) is not int or not 0 < i < 2**63 for i in ids)
        ):
            raise ValueError("invalid incident")
        checked[key] = sorted(set(ids))
    return checked


def compare(data, inbox, references):
    if not isinstance(data, dict) or not all(
        isinstance(data.get(k), list) for k in ("orders", "landing")
    ):
        raise ValueError("incomplete snapshot")
    issues = {}
    if data.get("wrong_mailbox"):
        return {"wrong_mailbox": [1]}
    for row in data["orders"]:
        if row["team"] and row["team"] in inbox:
            continue
        if row["status"] == "invalidated":
            key = "woo_invalidated"
        elif row["status"] in ("manual", "held", "quarantined"):
            key = "woo_review"
        elif not row["team"]:
            key = "woo_not_started"
        else:
            key = "woo_missing"
        issues.setdefault(key, []).append(row["id"])
    for row in data["landing"]:
        if row["reference"] not in references:
            issues.setdefault("landing_missing", []).append(row["id"])
    return validate(issues, INBOX)


def knowledge_status_sql(db):
    """Project a lookup status in SQL. A failure scores -1 and a hit scores 1."""
    columns = {r[1] for r in db.execute("PRAGMA table_info(turns)")}
    if "tool_calls" not in columns:
        if "understanding" in columns:
            return "json_extract(understanding, '$.route') IN ('documents', 'model')"
        return "NULL"
    # Keep tool payloads in SQLite. A failure wins over any hits in the same turn.
    return """(
        SELECT min(CASE
            WHEN json_extract(call.value, '$.result.ranking') = 'keywords'
            THEN -1
            WHEN json_type(call.value, '$.ok') = 'false'
             AND json_extract(call.value, '$.result.error') = 'index_unavailable'
            THEN -1
            WHEN json_type(call.value, '$.ok') = 'true'
             AND json_extract(call.value, '$.result.ranking') = 'rrf'
             AND json_type(call.value, '$.result.error') IS NULL
             AND json_type(call.value, '$.result.hits[0].chunk_id') = 'text'
             AND length(json_extract(call.value, '$.result.hits[0].chunk_id')) > 0
            THEN 1 END)
        FROM json_each(turns.tool_calls) AS call
        WHERE call.type = 'object'
          AND json_extract(call.value, '$.name') = 'linker/search-knowledge'
    )"""


def turns(path, now):
    low = (now - dt.timedelta(minutes=25)).strftime("%Y-%m-%d %H:%M:%S")
    with closing(
        sqlite3.connect(path.as_uri() + "?mode=ro", uri=True, timeout=3)
    ) as db:
        rows = db.execute(
            f"""SELECT id, failures, fallback, grounded, {knowledge_status_sql(db)}
                FROM turns WHERE created_at >= ? ORDER BY id DESC LIMIT 500""",
            (low,),
        )
        found = {}
        for ident, errors, fallback, grounded, knowledge in rows:
            errors = (errors or "").strip()
            if knowledge == -1 or (
                "embedding" in errors.lower() and (fallback or not grounded)
            ):
                found.setdefault("genie_retrieval", []).append(ident)
            elif fallback and not grounded and errors not in ("[]", "{}", "", "null"):
                found.setdefault("genie_answer", []).append(ident)
        return validate(found)


def retrieval_ok(path, after):
    with closing(
        sqlite3.connect(path.as_uri() + "?mode=ro", uri=True, timeout=3)
    ) as db:
        return bool(
            db.execute(
                f"""SELECT 1 FROM turns WHERE id>? AND grounded=1 AND fallback=0
                    AND COALESCE(failures,'') IN ('','[]','{{}}','null')
                    AND ({knowledge_status_sql(db)})=1 LIMIT 1""",
                (after,),
            ).fetchone()
        )


def checked_delivery(delivery):
    if "wp_unavailable" in delivery:
        return {"wp_unavailable"}
    if "inbox_unavailable" in delivery:
        return {"inbox_unavailable", "wp_unavailable"}
    if "wrong_mailbox" in delivery:
        return {"wp_unavailable", "wrong_mailbox"}
    return INBOX


def stages(signals):
    failed = {}
    checked = set()
    for name, row in signals.items():
        key = "step_" + name
        if key not in STEPS:
            raise ValueError("invalid planner event")
        stamp = row.get("failed", {}).get("at", 0)
        passed = max(
            row.get(outcome, {}).get("at", 0) for outcome in ("ok", "recovered")
        )
        if stamp > passed:
            failed[key] = [stamp]
        elif passed:
            checked.add(key)
    return failed, checked


def planner_paths(log):
    # The same path must succeed. Health checks and unrelated writes cannot resolve an error.
    failed = set()
    passed = set()
    for path, code in re.findall(
        rb'POST ([^\s?"]+)(?:\?[^\s"]+)? HTTP/[\d.]+" ([1-5]\d\d)', log
    ):
        ident = int.from_bytes(hashlib.sha256(path).digest()[:7], "big") or 1
        if code.startswith(b"5"):
            failed.add(ident)
        elif code.startswith(b"2"):
            passed.add(ident)
    return failed, passed - failed


def transition(prior, observed, checked):
    return validate(
        {**{k: v for k, v in prior.items() if k not in checked}, **observed}
    )


def store(path, value):
    path.parent.mkdir(parents=True, mode=0o700, exist_ok=True)
    with tempfile.NamedTemporaryFile("w", dir=path.parent, delete=False) as f:
        json.dump(value, f, sort_keys=True)
    os.replace(f.name, path)


def previous(path):
    return (
        json.loads(path.read_bytes()) if path.exists() else {"active": {}, "queue": []}
    )


def publish(path, active, send):
    # Commit transitions before SMTP. Queue attempts survive a restart or a
    # recovered check while the independent delivery channel is unavailable.
    state = previous(path)
    old = validate(state["active"])
    active = validate(active)
    added = {
        k: v
        for k, v in active.items()
        if k not in old or (k in INBOX and set(v) - set(old[k]))
    }
    cleared = sorted(set(old) - set(active))
    pending = state["queue"]
    if added or cleared:
        # Coalesce unsent transitions instead of dropping old active requests.
        # Keep a notice of a failure even if the transport returns after it cleared.
        first = next((n for n in pending if n["added"]), None)
        timestamp = dt.datetime.now(dt.UTC).isoformat()
        outstanding = dict(first["added"] if first else {})
        outstanding.update(added)
        outstanding.update({k: v for k, v in active.items() if k in outstanding})
        recovered = (
            set(cleared) | {k for n in pending for k in n["cleared"]}
        ) - active.keys()
        pending = []
        if outstanding:
            pending.append(
                {
                    "added": outstanding,
                    "cleared": [],
                    "date": first["date"] if first else timestamp,
                }
            )
        if recovered:
            pending.append(
                {"added": {}, "cleared": sorted(recovered), "date": timestamp}
            )
    state = {"active": active, "queue": pending}
    store(path, state)
    while state["queue"]:
        notice = state["queue"][0]
        lines = [notice["date"]]
        for key, values in validate(notice["added"]).items():
            lines.append(f"{key}   {GUIDE[key]}")
            if key.startswith(("woo_", "landing_", "genie_")):
                lines.append("Records  " + ", ".join(map(str, values)))
        if notice["cleared"]:
            lines.append(
                "No longer detected in the current checks  "
                + ", ".join(notice["cleared"])
            )
        status = "needs review" if notice["added"] else "cleared"
        send(f"[de-linker] Buyer journey check {status}", "\n\n".join(lines))
        state["queue"].pop(0)
        store(path, state)


def deliver(subject, body):
    spec = importlib.util.spec_from_file_location("linker_site_alert", MAILER)
    module = importlib.util.module_from_spec(spec)
    sys.modules[spec.name] = module
    spec.loader.exec_module(module)
    cfg = module.read_config(module.CONFIG_PATH)
    if cfg is None or not cfg.secure:
        raise RuntimeError("missing secure notification route")
    # Same monitored operations inbox as the site, with independent VPS transport.
    module.deliver_smtp(replace(cfg, recipient="chester@de-linker.com"), subject, body)


def matches_catalog(items, lang):
    return any(
        row.get("sku") == "DLK-SAJ-HS25KT2X"
        and "/saj-hs2-5k-t2-x/" in row.get("url", "")
        and ("/de/" in row["url"]) == (lang == "de")
        for row in items
    )


def catalog(lang):
    product = "DLK-SAJ-HS25KT2X"
    result = subprocess.run(
        [
            "curl",
            "-fsS",
            "--max-time",
            "18",
            "--max-filesize",
            "1048576",
            "-H",
            "X-Linker-Probe: 1",
            f"https://de-linker.com/wp-json/linker/v1/catalog-search?lang={lang}&q={product}",
        ],
        capture_output=True,
        timeout=22,
        check=True,
    )
    items = json.loads(result.stdout)["items"]
    return matches_catalog(items, lang)


def service(now):
    state = STATE / "status.json"
    prior = validate(previous(state)["active"])
    checked = set()
    observed = {}
    try:
        snapshot = json.loads((STATE / "delivery.json").read_bytes())
        if not -90 <= now.timestamp() - snapshot["time"] <= 3600:
            raise ValueError("outdated")
        delivery = validate(snapshot["issues"], INBOX | STEPS | UI)
        good = set(snapshot["verified"])
        if not good <= STEPS | UI:
            raise ValueError("invalid status")
    except (OSError, KeyError, ValueError, TypeError):
        observed["collector_stale"] = [1]
    else:
        checked.add("collector_stale")
        checked.update(checked_delivery(delivery))
        checked.update(good)
        observed.update(delivery)
    try:
        recent = turns(TURNS, now)
        observed.update(recent)
        for key in RETRIEVAL:
            if (
                key in prior
                and key not in recent
                and retrieval_ok(TURNS, max(prior[key]))
            ):
                checked.add(key)
        checked.add("turns_unavailable")
    except (sqlite3.Error, OSError, ValueError):
        observed["turns_unavailable"] = [1]
    for lang in ("en", "de"):
        key = "catalog_" + lang
        try:
            valid = catalog(lang)
        except (
            OSError,
            subprocess.SubprocessError,
            ValueError,
            TypeError,
            KeyError,
            AttributeError,
        ):
            valid = False
        if valid:
            checked.add(key)
        else:
            observed[key] = [1]
    try:
        proc = subprocess.run(
            [
                "journalctl",
                "-u",
                "linker-planner-http.service",
                "--since",
                "15 minutes ago",
                "-n",
                "1500",
                "-o",
                "cat",
                "--no-pager",
            ],
            capture_output=True,
            timeout=12,
            check=True,
        )
        checked.add("planner_logs_unavailable")
        failed, passed = planner_paths(proc.stdout)
        active_paths = failed | (set(prior.get("planner_gateway", [])) - passed)
        if active_paths:
            observed["planner_gateway"] = sorted(active_paths)
        elif passed:
            checked.add("planner_gateway")
        planner_count = len(failed | passed)
    except (OSError, subprocess.SubprocessError):
        observed["planner_logs_unavailable"] = [1]
        planner_count = None
    active = transition(prior, observed, checked)
    print(
        json.dumps(
            {
                "at": now.isoformat(),
                "active": {key: len(ids) for key, ids in active.items()},
                "planner_responses": planner_count,
            }
        ),
        flush=True,
    )
    publish(state, active, deliver)


def receive(raw):
    if len(raw) > 65536:
        raise ValueError("oversize observation")
    data = json.loads(raw)
    if (
        not isinstance(data, dict)
        or set(data) != {"issues", "verified"}
        or not isinstance(data["verified"], list)
    ):
        raise ValueError("invalid status")
    result = validate(data["issues"], INBOX | STEPS | UI)
    verified = set(data["verified"])
    if not verified <= STEPS | UI or verified & result.keys():
        raise ValueError("invalid verification")
    store(
        STATE / "delivery.json",
        {
            "time": dt.datetime.now(dt.UTC).timestamp(),
            "issues": result,
            "verified": sorted(verified),
        },
    )


if __name__ == "__main__":
    os.umask(0o077)
    if sys.argv[1:] == ["--receive"]:
        receive(sys.stdin.buffer.read(65537))
    elif sys.argv[1:] == ["--timer"]:
        service(dt.datetime.now(dt.UTC))
    else:
        raise SystemExit("choose --receive or --timer")
