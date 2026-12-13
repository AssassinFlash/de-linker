"""Verify on the web host, with the original Mac command available for recovery. No credentials, customer details or message headers go to the VPS."""

import datetime as dt
import hashlib
import imaplib
import json
import os
import re
import ssl
import subprocess
import sys
from email import message_from_bytes, policy
from pathlib import Path

from watch import UI, compare, stages, store

HERE = Path(__file__).resolve().parent
CONFIG = Path.home() / ".config/de-linker-playbook/config.toml"
CLI = "/usr/local/bin/wp --path=$HOME/domains/de-linker.com/public_html eval-file -"
RECEIVE = "/usr/bin/python3 -B /opt/linker-buyer-watch/watch.py --receive"


def ssh(host, command, body):
    return subprocess.run(
        [
            "/usr/bin/ssh",
            "-o",
            "BatchMode=yes",
            "-o",
            "ConnectTimeout=10",
            host,
            command,
        ],
        input=body,
        capture_output=True,
        timeout=70,
        check=True,
    ).stdout


def source():
    raw = ssh("hostinger-de-linker", CLI, (HERE / "collect.php").read_bytes())
    return extract(raw)


def extract(raw):
    lines = [line for line in raw.splitlines() if line.startswith(b"BUYER-READ ")]
    if len(lines) != 1:
        raise ValueError("incomplete order read")
    return json.loads(lines[0].removeprefix(b"BUYER-READ "))


def scan():
    import tomllib

    cfg = tomllib.loads(CONFIG.read_text())["mailbox"]
    if cfg["imap_user"] != "chester@de-linker.com":
        raise ValueError("wrong mailbox")
    path = Path(cfg["imap_password_file"]).expanduser()
    if not path.is_absolute():
        path = CONFIG.parent / path
    return read_headers(cfg, path.read_text().strip())


def read_headers(cfg, password):
    ids = set()
    refs = set()
    since = (dt.datetime.now(dt.timezone.utc) - dt.timedelta(days=8)).date()
    date = f"{since.day:02d}-{['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][since.month - 1]}-{since.year}"
    with imaplib.IMAP4_SSL(
        cfg["imap_host"],
        int(cfg["imap_port"]),
        ssl_context=ssl.create_default_context(),
        timeout=35,
    ) as box:
        box.login(cfg["imap_user"], password)
        if box.select("INBOX", readonly=True)[0] != "OK":
            raise ValueError("inbox unavailable")
        status, rows = box.uid("SEARCH", None, "SINCE", date)
        if status != "OK" or not rows:
            raise ValueError("no mailbox read")
        keys = rows[0].split()
        if len(keys) > 3000:
            raise ValueError("mail window too large")
        for pos in range(0, len(keys), 100):
            batch = keys[pos : pos + 100]
            status, raw = box.uid(
                "FETCH",
                b",".join(batch),
                "(BODY.PEEK[HEADER.FIELDS (MESSAGE-ID SUBJECT)])",
            )
            replies = [row for row in raw if isinstance(row, tuple)]
            if status != "OK" or len(replies) != len(batch):
                raise ValueError("partial inbox scan")
            for _, buf in replies:
                msg = message_from_bytes(buf, policy=policy.default)
                mid = str(msg.get("Message-ID", "")).strip(" <>\r\n\t")
                if mid:
                    ids.add(hashlib.sha256(mid.encode()).hexdigest())
                refs.update(
                    re.findall(
                        r"\bDLK-LP-\d{8}-[A-Z0-9]{4}\b", str(msg.get("Subject", ""))
                    )
                )
    return ids, refs


def meter_check(path=HERE / "meter.json"):
    if not path.exists():
        return {"meter_check_unavailable": [1]}, set()
    try:
        data = json.loads(path.read_bytes())
        if (
            not -90
            <= dt.datetime.now(dt.timezone.utc).timestamp() - data["time"]
            < 5400
        ):
            raise ValueError("stale")
        if len(data["result"]) != 2 or any(
            data["result"][lang] not in ("ok", "mismatch") for lang in ("en", "de")
        ):
            raise ValueError("unknown")
        bad = {
            "meter_" + lang: [1]
            for lang in ("en", "de")
            if data["result"][lang] == "mismatch"
        }
        return bad, UI - bad.keys()
    except (ValueError, OSError, KeyError, TypeError):
        return {"meter_check_unavailable": [1]}, set()


def refresh_meter():
    path = HERE / "meter.json"
    if (
        path.exists()
        and 0
        <= dt.datetime.now(dt.timezone.utc).timestamp() - path.stat().st_mtime
        < 3300
    ):
        return
    try:
        subprocess.run(
            ["/opt/homebrew/opt/node@24/bin/node", str(HERE / "meter.mjs"), "--record"],
            capture_output=True,
            check=False,
            timeout=240,
        )
    except (OSError, subprocess.SubprocessError):
        store(
            path, {"time": dt.datetime.now(dt.timezone.utc).timestamp(), "result": {}}
        )


def observe(get_records, get_headers):
    checked = {"time": dt.datetime.now(dt.timezone.utc).isoformat()}
    signals = {}
    good = set()
    try:
        records = get_records()
        signals, good = stages(records["signals"] or {})
        checked.update(woo=len(records["orders"]), landing=len(records["landing"]))
    except (OSError, ValueError, TypeError, KeyError, subprocess.SubprocessError) as e:
        issues = {"wp_unavailable": [1]}
        checked["failure"] = type(e).__name__
    else:
        try:
            ids, refs = get_headers()
            issues = compare(records, ids, refs)
            checked.update(messages=len(ids), references=len(refs))
        except (
            OSError,
            ValueError,
            TypeError,
            KeyError,
            imaplib.IMAP4.error,
            EOFError,
        ) as e:
            issues = {"inbox_unavailable": [1]}
            checked["failure"] = type(e).__name__
    issues.update(signals)
    return checked, issues, good


def run(push):
    checked, issues, good = observe(source, scan)
    if push:
        refresh_meter()
        extra, passed = meter_check()
        issues.update(extra)
        good.update(passed)
    checked["issues"] = issues
    checked["verified"] = sorted(good)
    if push:
        try:
            ssh(
                "linker-services",
                RECEIVE,
                json.dumps({"issues": issues, "verified": sorted(good)}).encode(),
            )
        except (OSError, subprocess.SubprocessError) as e:
            checked["upload_error"] = type(e).__name__
        store(HERE / "last.json", checked)
    print(json.dumps(checked))
    return int("upload_error" in checked or "failure" in checked)


if __name__ == "__main__":
    os.umask(0o077)
    if sys.argv[1:] not in ([], ["--push"]):
        raise SystemExit("use --push for live status")
    raise SystemExit(run(sys.argv[1:] == ["--push"]))
