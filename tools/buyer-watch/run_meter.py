"""Launch only the bundled EN/DE meter check. Stdout is one fresh reading, no state."""

from __future__ import annotations

import ipaddress
import json
import socket
import subprocess
import sys
import time

ROOT = "/opt/linker-buyer-watch/meter-runtime"
SITE = "de-linker.com"


def _unit() -> list[str]:
    addresses = {
        ipaddress.ip_address(row[4][0])
        for row in socket.getaddrinfo(SITE, 443, type=socket.SOCK_STREAM)
    }
    if not addresses or any(not ip.is_global or ip.is_multicast for ip in addresses):
        raise RuntimeError("No public address for the site")
    allowed = " ".join(sorted(f"{ip}/{ip.max_prefixlen}" for ip in addresses))
    properties = (
        "DynamicUser=yes",
        "PrivateTmp=yes",
        "PrivateMounts=yes",
        "PrivateIPC=yes",
        "ProtectHome=yes",
        "ProtectSystem=strict",
        "ProtectProc=invisible",
        "ProtectKernelTunables=yes",
        "ProtectKernelModules=yes",
        "ProtectKernelLogs=yes",
        "ProtectControlGroups=yes",
        "PrivateDevices=yes",
        "RestrictSUIDSGID=yes",
        "NoNewPrivileges=yes",
        "CapabilityBoundingSet=",
        "UMask=0077",
        "InaccessiblePaths=/opt -/run/credentials -/var/lib/private",
        f"BindReadOnlyPaths={ROOT}:/mnt",
        "WorkingDirectory=/mnt",
        "Environment=HOME=/tmp",
        "Environment=PLAYWRIGHT_BROWSERS_PATH=/mnt/browsers",
        "Environment=LD_LIBRARY_PATH=/mnt/libs/usr/lib/x86_64-linux-gnu",
        "RestrictAddressFamilies=AF_UNIX AF_INET AF_INET6",
        "IPAddressDeny=any",
        f"IPAddressAllow=127.0.0.53/32 {allowed}",
        "Nice=15",
        "IOSchedulingClass=idle",
        "CPUQuota=65%",
        "TasksMax=128",
        "MemoryMax=512M",
        "MemorySwapMax=0",
        "RuntimeMaxSec=120",
        "TimeoutStopSec=5",
    )
    return [
        "/usr/bin/systemd-run",
        "--unit=linker-meter-check-live",
        "--quiet",
        "--wait",
        "--collect",
        "--pipe",
        *("--property=" + item for item in properties),
    ]


def run_meter() -> dict:
    """Keep genuine mismatch/unavailable results; refuse absent or malformed output."""
    started = int(time.time())
    # Resolve Node after systemd has mounted the dedicated read-only runtime.
    call = subprocess.run(
        [*_unit(), "/usr/bin/env", "/mnt/bin/node", "/mnt/meter.mjs"],
        check=False,
        stdin=subprocess.DEVNULL,
        capture_output=True,
        text=True,
        timeout=135,
        env={"PATH": "/usr/bin:/bin", "LANG": "C.UTF-8"},
    )
    if call.returncode not in (0, 1) or not call.stdout.strip():
        raise RuntimeError(
            f"Meter service produced no reading (exit {call.returncode})"
        )
    reading = json.loads(call.stdout)
    if not isinstance(reading, dict) or set(reading) != {"time", "result"}:
        raise ValueError("Malformed meter reading")
    stamp, result = reading["time"], reading["result"]
    if type(stamp) is not int or not started <= stamp <= int(time.time()):
        raise ValueError("Stale meter reading")
    if not isinstance(result, dict) or set(result) != {"en", "de"}:
        raise ValueError("Missing meter language")
    if not all(value in ("ok", "mismatch", "unavailable") for value in result.values()):
        raise ValueError("Unknown meter result")
    if (call.returncode == 0) != all(value == "ok" for value in result.values()):
        raise ValueError("Inconsistent meter exit")
    return reading


if __name__ == "__main__":
    try:
        reading = run_meter()
    except (OSError, ValueError, RuntimeError, subprocess.TimeoutExpired) as exc:
        print(f"Meter check unavailable ({type(exc).__name__})", file=sys.stderr)
        sys.exit(2)
    print(json.dumps(reading, separators=(",", ":")))
    sys.exit(0 if all(v == "ok" for v in reading["result"].values()) else 1)
