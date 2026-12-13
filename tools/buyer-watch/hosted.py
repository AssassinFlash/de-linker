"""Read-only site check and independent service-side buyer observation."""

import json
import os
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
if __name__ == "__main__":
    # Both service commands use Python isolated mode and a private code directory.
    sys.path.insert(0, str(HERE))

import collect
import watch

SITE = Path.home() / "domains/de-linker.com/public_html"
PROFILE = Path.home() / ".config/terravolt-builder/customer-smtp.env"
TRANSPORT = Path("/opt/linker-buyer-watch/reader/ssh_config")
METER = watch.STATE / "meter.json"
CHECK = "buyer-status-v1"


def site_records():
    """Reuse the operator's exact WordPress query, with no client input."""
    raw = subprocess.run(
        ["/usr/local/bin/wp", "--path=" + str(SITE), "eval-file", "-"],
        cwd=SITE,
        input=(HERE / "collect.php").read_bytes(),
        capture_output=True,
        check=True,
        timeout=70,
    ).stdout
    return collect.extract(raw)


def site_headers(path=PROFILE):
    """Use only the site's existing private Chester profile on this same host."""
    if (
        not path.is_file()
        or path.resolve() != path
        or path.stat().st_uid != os.getuid()
        or path.stat().st_mode & 0o077
    ):
        raise ValueError("unsafe profile")
    cfg = dict(
        row.split("=", 1)
        for row in path.read_text().splitlines()
        if row and not row.startswith("#") and "=" in row
    )
    if (
        cfg.get("LINKER_SMTP_USER") != "chester@de-linker.com"
        or cfg.get("LINKER_SMTP_HOST") != "smtp.exmail.qq.com"
        or not cfg.get("LINKER_SMTP_PASS")
    ):
        raise ValueError("different profile")
    return collect.read_headers(
        {
            "imap_user": "chester@de-linker.com",
            "imap_host": "imap.exmail.qq.com",
            "imap_port": 993,
        },
        cfg["LINKER_SMTP_PASS"],
    )


def site_result():
    _, issues, good = collect.observe(site_records, site_headers)
    return {"issues": issues, "verified": sorted(good)}


def serve(request):
    if request != CHECK:
        raise ValueError("unsupported check")
    print(json.dumps(site_result()))


def decode(raw):
    if len(raw) > 65536:
        raise ValueError("oversize response")
    packet = json.loads(raw)
    if (
        not isinstance(packet, dict)
        or set(packet) != {"issues", "verified"}
        or not isinstance(packet["verified"], list)
    ):
        raise ValueError("unexpected response")
    issues = watch.validate(packet["issues"], watch.INBOX | watch.STEPS)
    good = set(packet["verified"])
    if not good <= watch.STEPS or good & issues.keys():
        raise ValueError("invalid stage")
    return issues, good


def fetch():
    return decode(
        subprocess.run(
            ["/usr/bin/ssh", "-F", str(TRANSPORT), "-T", "buyer-receipts", CHECK],
            stdin=subprocess.DEVNULL,
            capture_output=True,
            check=True,
            timeout=140,
        ).stdout
    )


def service_result(meter=METER):
    try:
        issues, good = fetch()
    except (OSError, subprocess.SubprocessError, TypeError, ValueError):
        issues, good = {"wp_unavailable": [1]}, set()
    failures, passed = collect.meter_check(meter)
    issues.update(failures)
    good.update(passed)
    return {"issues": issues, "verified": sorted(good)}


def main():
    os.umask(0o077)
    if sys.argv[1:] == ["--site"]:
        serve(os.environ.get("SSH_ORIGINAL_COMMAND", ""))
    elif sys.argv[1:] in (["--receive"], ["--check"]):
        outcome = service_result()
        if sys.argv[1:] == ["--receive"]:
            watch.receive(json.dumps(outcome).encode())
        print(json.dumps({k: len(v) for k, v in outcome["issues"].items()}))
        if set(outcome["issues"]) & {
            "wp_unavailable",
            "inbox_unavailable",
            "meter_check_unavailable",
        }:
            return 1
    else:
        raise ValueError("unknown mode")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
