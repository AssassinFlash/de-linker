#!/bin/bash
# One complete, bounded reading per cycle for the independent VPS notifier.
set -eu
STATE=${1:-/opt/linker-engine/state}
LOG="$STATE/site-probe.log"
LAST="$STATE/site-probe.last"
PROBE_LOG_MAX=2016

health() {
    local url=$1 service=$2 reply code body
    if ! reply=$(curl -sS --max-time 15 -w $'\n%{http_code}' "$url" 2>/dev/null); then
        echo 000
        return
    fi
    code=${reply##*$'\n'}
    body=${reply%$'\n'*}
    if [[ "$code" == 200 ]] && ! python3 -c '
import json,sys
try:
    data=json.load(sys.stdin)
    ok=isinstance(data,dict) and data.get("status")=="ok"
    if sys.argv[1]=="planner":
        ok=ok and data.get("service")=="linker-planner-http" and data.get("worker_alive") is True and data.get("workspace_readable") is True
    if sys.argv[1]=="rag":
        ok=(ok and isinstance(data.get("fts5_chunks"),int) and data["fts5_chunks"]>=20000
            and data.get("vec_circuit_state")=="closed" and data.get("ranking")=="rrf"
            and type(data.get("hits")) is int and data["hits"]>0
            and type(data.get("elapsed_ms")) in (int,float) and 0<=data["elapsed_ms"]<2000)
except ValueError:
    ok=False
sys.exit(0 if ok else 1)
' "$service" <<< "$body"; then
        code=200/invalid
    fi
    echo "$code"
}

wordpress=$(curl -sS -o /dev/null -w '%{http_code}' --max-time 15 https://de-linker.com/wp-json/ 2>/dev/null) || wordpress=000
engine=$(health http://127.0.0.1:8901/health engine)
planner=$(health http://127.0.0.1:8911/health planner)
genie=$(health http://127.0.0.1:8902/health genie)
retrieval=$(health http://127.0.0.1:8902/genie/health/rag rag)
stream=$(python3 "$(dirname "$0")/genie_probe.py" 2>/dev/null) || stream=000
[[ "$stream" =~ ^([0-9]{3}|200/invalid)$ ]] || stream=000
line="$(date -u +%Y-%m-%dT%H:%M:%SZ) $wordpress $engine $planner $genie $retrieval $stream"
printf '%s\n' "$line" >> "$LOG"
printf '%s\n' "$line" > "$LAST"
tail -n "$PROBE_LOG_MAX" "$LOG" > "$LOG.tmp" && mv "$LOG.tmp" "$LOG"
[[ "$wordpress $engine $planner $genie $retrieval $stream" == "200 200 200 200 200 200" ]]
