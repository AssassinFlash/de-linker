"""Run on the operations Mac. No credentials, customer details or message headers go to the VPS."""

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

import tomllib
from watch import compare, store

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
    lines = [line for line in raw.splitlines() if line.startswith(b"BUYER-READ ")]
    if len(lines) != 1:
        raise ValueError("incomplete order read")
    return json.loads(lines[0].removeprefix(b"BUYER-READ "))


def scan():
    cfg = tomllib.loads(CONFIG.read_text())["mailbox"]
    if cfg["imap_user"] != "chester@de-linker.com":
        raise ValueError("wrong mailbox")
    path = Path(cfg["imap_password_file"]).expanduser()
    if not path.is_absolute():
        path = CONFIG.parent / path
    ids = set()
    refs = set()
    since = (dt.datetime.now(dt.UTC) - dt.timedelta(days=8)).date()
    date = f"{since.day:02d}-{['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][since.month - 1]}-{since.year}"
    with imaplib.IMAP4_SSL(
        cfg["imap_host"],
        int(cfg["imap_port"]),
        ssl_context=ssl.create_default_context(),
        timeout=35,
    ) as box:
        box.login(cfg["imap_user"], path.read_text().strip())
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


def run(push):
    checked = {"time": dt.datetime.now(dt.UTC).isoformat()}
    try:
        records = source()
        checked.update(woo=len(records["orders"]), landing=len(records["landing"]))
    except (OSError, ValueError, TypeError, KeyError, subprocess.SubprocessError) as e:
        issues = {"wp_unavailable": [1]}
        checked["failure"] = type(e).__name__
    else:
        try:
            ids, refs = scan()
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
    checked["issues"] = issues
    if push:
        try:
            ssh("linker-services", RECEIVE, json.dumps(issues).encode())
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
