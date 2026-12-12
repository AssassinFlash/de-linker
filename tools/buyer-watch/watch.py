"""Correlate saved buyer requests, receipt evidence and actual service outcomes."""

import datetime as dt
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
KINDS = (
    INBOX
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


def turns(path, now):
    low = (now - dt.timedelta(minutes=25)).strftime("%Y-%m-%d %H:%M:%S")
    with closing(
        sqlite3.connect(path.as_uri() + "?mode=ro", uri=True, timeout=3)
    ) as db:
        rows = db.execute(
            "SELECT id, failures, fallback, grounded FROM turns WHERE created_at >= ? ORDER BY id DESC LIMIT 500",
            (low,),
        )
        found = {}
        for ident, errors, fallback, grounded in rows:
            errors = (errors or "").strip()
            if errors in ("[]", "{}", "", "null"):
                continue
            if "embedding" in errors.lower() and (fallback or not grounded):
                found.setdefault("genie_retrieval", []).append(ident)
            elif fallback and not grounded:
                found.setdefault("genie_answer", []).append(ident)
        return validate(found)


def retrieval_ok(path, after):
    with closing(
        sqlite3.connect(path.as_uri() + "?mode=ro", uri=True, timeout=3)
    ) as db:
        return bool(
            db.execute(
                """SELECT 1 FROM turns WHERE id>? AND grounded=1 AND fallback=0
          AND json_extract(understanding,'$.route') IN ('documents','model')
          AND COALESCE(failures,'') IN ('','[]','{}','null') LIMIT 1""",
                (after,),
            ).fetchone()
        )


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
        pending.append(
            {
                "added": added,
                "cleared": cleared,
                "date": dt.datetime.now(dt.UTC).isoformat(),
            }
        )
    state = {"active": active, "queue": pending[-12:]}
    store(path, state)
    while state["queue"]:
        notice = state["queue"][0]
        lines = [notice["date"]]
        for key, values in validate(notice["added"]).items():
            lines.append(f"{key}   {GUIDE[key]}")
            if key.startswith(("woo_", "landing_", "genie_")):
                lines.append("Records  " + ", ".join(map(str, values[-12:])))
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
        delivery = validate(snapshot["issues"], INBOX)
    except (OSError, KeyError, ValueError, TypeError):
        observed["collector_stale"] = [1]
    else:
        checked.update(
            {"collector_stale", "wp_unavailable", "inbox_unavailable", "wrong_mailbox"}
        )
        if not (
            {"wp_unavailable", "inbox_unavailable", "wrong_mailbox"} & delivery.keys()
        ):
            checked.update(INBOX)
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
        replies = re.findall(
            rb'(?:POST|GET) [^\r\n]*?HTTP/[\d.]+" ([1-5]\d\d)', proc.stdout
        )
        if any(code.startswith(b"5") for code in replies):
            observed["planner_gateway"] = [1]
        elif re.search(rb'POST [^\r\n]*?HTTP/[\d.]+" 200', proc.stdout):
            checked.add("planner_gateway")
        planner_count = len(replies)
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
    result = validate(json.loads(raw), INBOX)
    store(
        STATE / "delivery.json",
        {"time": dt.datetime.now(dt.UTC).timestamp(), "issues": result},
    )


if __name__ == "__main__":
    os.umask(0o077)
    if sys.argv[1:] == ["--receive"]:
        receive(sys.stdin.buffer.read(65537))
    elif sys.argv[1:] == ["--timer"]:
        service(dt.datetime.now(dt.UTC))
    else:
        raise SystemExit("choose --receive or --timer")
