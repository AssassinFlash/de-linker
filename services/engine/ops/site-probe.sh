#!/bin/bash
# One complete, bounded reading per cycle for the independent VPS notifier.
set -eu
STATE=${1:-/opt/linker-engine/state}
LOG="$STATE/site-probe.log"
LAST="$STATE/site-probe.last"
PROBE_LOG_MAX=2016

health() {
    local url=$1 service=$2 reply code body first total rc=0
    reply=$(curl -sS --max-time 15 -w $'\n%{http_code} %{time_starttransfer} %{time_total}' "$url" 2>/dev/null) || rc=$?
    read -r code first total <<< "${reply##*$'\n'}"
    if [[ "$rc" != 0 || ! "$code" =~ ^[0-9]{3}$ ]]; then
        code=000
    fi
    # An interrupted curl may leave a body fragment in place of the timing line.
    if [[ ! "$first $total" =~ ^[0-9]+\.[0-9]+[[:space:]][0-9]+\.[0-9]+$ ]]; then
        first=
        total=
    fi
    body=${reply%$'\n'*}
    if [[ "$code" == 200 || "$service" == rag ]] && ! python3 -c '
import json, math, sys
service, code, first, total, rc = sys.argv[1:]
detail = {}

def check():
    if rc != "0":
        return "timeout" if rc == "28" else "connection_error"
    if code != "200":
        return "http_status"
    try:
        data = json.load(sys.stdin)
    except ValueError:
        return "invalid_json"
    if not isinstance(data, dict):
        return "invalid_json"
    if service == "planner" and (
        data.get("service") != "linker-planner-http"
        or data.get("worker_alive") is not True
        or data.get("workspace_readable") is not True
    ):
        return "planner"
    if service == "rag":
        elapsed = data.get("elapsed_ms")
        if type(elapsed) not in (int, float) or not math.isfinite(elapsed) or elapsed < 0:
            return "invalid_elapsed"
        detail["elapsed_ms"] = elapsed
        if type(data.get("fts5_chunks")) is not int or data["fts5_chunks"] < 20000:
            return "index_too_small"
        if data.get("vec_circuit_state") != "closed":
            return "vector_circuit"
        if data.get("ranking") != "rrf":
            return "ranking"
        if type(data.get("hits")) is not int or data["hits"] <= 0:
            return "missing_hits"
        if elapsed >= 2000:
            return "slow_retrieval"
    return "ok" if data.get("status") == "ok" else "status"

reason = check()
invalid = code == "200" and reason != "ok"
if service == "rag":
    if first and total:
        detail["first_byte_ms"] = round(float(first) * 1000, 3)
        detail["total_ms"] = round(float(total) * 1000, 3)
    detail.update(probe="genie_rag", status="200/invalid" if invalid else code, reason=reason)
    print(json.dumps(detail), file=sys.stderr)
sys.exit(1 if invalid else 0)
' "$service" "$code" "$first" "$total" "$rc" <<< "$body"; then
        code=200/invalid
    fi
    echo "$code"
}

wordpress=$(curl -sS -o /dev/null -w '%{http_code}' --max-time 15 https://de-linker.com/wp-json/ 2>/dev/null) || wordpress=000
engine=$(health http://127.0.0.1:8901/health engine)
planner=$(health http://127.0.0.1:8911/health planner)
genie=$(health http://127.0.0.1:8902/health genie)
retrieval=$(health http://127.0.0.1:8902/genie/health/rag rag)
stream=$(python3 "$(dirname "$0")/genie_probe.py") || stream=000
[[ "$stream" =~ ^([0-9]{3}|200/invalid)$ ]] || stream=000
line="$(date -u +%Y-%m-%dT%H:%M:%SZ) $wordpress $engine $planner $genie $retrieval $stream"
printf '%s\n' "$line" >> "$LOG"
printf '%s\n' "$line" > "$LAST"
tail -n "$PROBE_LOG_MAX" "$LOG" > "$LOG.tmp" && mv "$LOG.tmp" "$LOG"
[[ "$wordpress $engine $planner $genie $retrieval $stream" == "200 200 200 200 200 200" ]]
