"""Run the deployed shell probe against predictable HTTP replies."""

from __future__ import annotations

import json
import os
import subprocess
from pathlib import Path

import pytest

PLANNER_OK = '{"status":"ok","service":"linker-planner-http","workspace_readable":true,"worker_alive":true}\n200'
RAG_OK = {
    "status": "ok",
    "fts5_chunks": 23006,
    "vec_circuit_state": "closed",
    "hits": 3,
    "elapsed_ms": 516.0,
    "ranking": "rrf",
}


def run_site_probe(
    tmp_path: Path,
    *,
    planner: str = PLANNER_OK,
    rag: str = json.dumps(RAG_OK),
    stream: str = "200",
    rag_code: str = "200",
    curl_exit: int = 0,
) -> subprocess.CompletedProcess[str]:
    curl = tmp_path / "curl"
    curl.write_text("""#!/bin/bash
printf c >> "$CALLS"
case "${!#}" in
https://de-linker.com/wp-json/) printf 200 ;;
http://127.0.0.1:8901/health|http://127.0.0.1:8902/health) printf '{"status":"ok"}\\n200' ;;
http://127.0.0.1:8902/genie/health/rag)
    if [[ "$RAG_EXIT" == 137 ]]; then printf '%s' "$RAG_REPLY"; exit 137; fi
    printf '%s\\n%s' "$RAG_REPLY" "$RAG_CODE"
    if [[ "$*" == *"%{time_total}"* ]]; then printf ' 2.013 2.014'; fi
    exit "$RAG_EXIT" ;;
http://127.0.0.1:8911/health) printf '%s' "$PLANNER_REPLY" ;;
*) exit 9 ;;
esac
""")
    curl.chmod(0o755)
    prior = "2026-11-10T00:00:00Z 200\n"
    log = tmp_path / "site-probe.log"
    log.write_text(prior * 2016)
    # Exercise the shell in isolation. The stream has its own signed-client tests.
    shell = tmp_path / "site-probe.sh"
    shell.write_bytes((Path(__file__).parents[1] / "ops/site-probe.sh").read_bytes())
    (tmp_path / "genie_probe.py").write_text(
        """import json, os, sys
with open(os.environ["CALLS"], "a") as calls:
    calls.write("s")
status = os.environ["STREAM_REPLY"]
print(json.dumps({"probe":"genie_stream", "status":status}), file=sys.stderr)
print(status)
"""
    )
    proc = subprocess.run(
        ["bash", str(shell), str(tmp_path)],
        env={
            **os.environ,
            "PATH": str(tmp_path) + os.pathsep + os.environ["PATH"],
            "PLANNER_REPLY": planner,
            "RAG_REPLY": rag,
            "RAG_CODE": rag_code,
            "RAG_EXIT": str(curl_exit),
            "STREAM_REPLY": stream,
            "CALLS": str(tmp_path / "calls"),
        },
        capture_output=True,
        text=True,
        check=False,
    )
    assert (tmp_path / "calls").read_text() == "cccccs"
    records = log.read_text().splitlines()
    assert len(records) == 2016
    assert (tmp_path / "site-probe.last").read_text().splitlines() == [records[-1]]
    return proc


@pytest.mark.parametrize(
    ("reply", "expected"),
    [
        (PLANNER_OK, "200"),
        ('{"status":"degraded","worker_alive":false}\n503', "503"),
        ('{"status":"ok"}\n200', "200/invalid"),
        ("not-json\n200", "200/invalid"),
    ],
)
def test_probe_collects_all_services_even_after_a_failure(
    tmp_path: Path, reply: str, expected: str
) -> None:
    proc = run_site_probe(tmp_path, planner=reply)
    assert proc.returncode == (0 if expected == "200" else 1)
    records = (tmp_path / "site-probe.log").read_text().splitlines()
    assert records[-1].split()[1:] == ["200", "200", expected, "200", "200", "200"]


def test_rag_deadline_and_stream_failure_keep_six_columns_and_emit_private_safe_details(
    tmp_path: Path,
) -> None:
    rag = json.dumps(
        {**RAG_OK, "status": "error", "elapsed_ms": 2000, "extra": "PRIVATE_MARKER"}
    )
    proc = run_site_probe(tmp_path, rag=rag, stream="200/invalid")
    assert proc.returncode == 1 and not proc.stdout
    record = (tmp_path / "site-probe.last").read_text()
    assert record.split()[1:] == ["200"] * 4 + ["200/invalid"] * 2
    assert "PRIVATE_MARKER" not in proc.stderr + record
    assert [json.loads(line) for line in proc.stderr.splitlines()] == [
        {
            "probe": "genie_rag",
            "status": "200/invalid",
            "reason": "slow_retrieval",
            "elapsed_ms": 2000,
            "first_byte_ms": 2013,
            "total_ms": 2014,
        },
        {"probe": "genie_stream", "status": "200/invalid"},
    ]


@pytest.mark.parametrize(
    ("change", "reason"),
    [
        ({"elapsed_ms": 1999.99}, "ok"),
        ({"status": "error", "hits": 0}, "missing_hits"),
        ({"status": "error", "fts5_chunks": 19999}, "index_too_small"),
        (
            {"status": "degraded", "vec_circuit_state": "open_fallback"},
            "vector_circuit",
        ),
        ({"ranking": "PRIVATE_MARKER"}, "ranking"),
        ({"elapsed_ms": True}, "invalid_elapsed"),
        ({"status": "error"}, "status"),
        (None, "invalid_json"),
    ],
)
def test_rag_failure_distinguishes_content_from_latency(
    tmp_path: Path, change: dict[str, object] | None, reason: str
) -> None:
    body = json.dumps({**RAG_OK, **change}) if change else "PRIVATE_MARKER"
    proc = run_site_probe(tmp_path, rag=body)
    expected = "200" if reason == "ok" else "200/invalid"
    assert proc.returncode == (0 if expected == "200" else 1)
    assert (tmp_path / "site-probe.last").read_text().split()[5] == expected
    assert "PRIVATE_MARKER" not in proc.stderr
    detail = json.loads(proc.stderr.splitlines()[0])
    assert detail["status"] == expected and detail["reason"] == reason


@pytest.mark.parametrize(
    ("code", "curl_exit", "reason"),
    [("503", 0, "http_status"), ("000", 28, "timeout"), ("000", 7, "connection_error")],
)
def test_rag_http_error_records_timing_without_body(
    tmp_path: Path, code: str, curl_exit: int, reason: str
) -> None:
    proc = run_site_probe(
        tmp_path, rag="PRIVATE_MARKER", rag_code=code, curl_exit=curl_exit
    )
    assert proc.returncode == 1
    assert (tmp_path / "site-probe.last").read_text().split()[5] == code
    assert "PRIVATE_MARKER" not in proc.stderr
    detail = json.loads(proc.stderr.splitlines()[0])
    assert detail["status"] == code and detail["reason"] == reason
    assert detail["total_ms"] == 2014 and "elapsed_ms" not in detail


def test_truncated_curl_output_does_not_treat_body_as_timing(
    tmp_path: Path,
) -> None:
    proc = run_site_probe(tmp_path, rag="partial PRIVATE_MARKER data", curl_exit=137)
    assert "PRIVATE_MARKER" not in proc.stderr
    assert (tmp_path / "site-probe.last").read_text().split()[5] == "000"
    assert json.loads(proc.stderr.splitlines()[0]) == {
        "probe": "genie_rag",
        "status": "000",
        "reason": "connection_error",
    }


def test_chat_stream_cannot_be_buffered_or_expose_private_engine_routes() -> None:
    text = (Path(__file__).parents[1] / "ops/nginx.conf").read_text()
    route = text.split("location = /genie/api/genie/chat {", 1)[1].split("}", 1)[0]
    assert "proxy_buffering off;" in route
    assert "proxy_pass http://127.0.0.1:8902/api/genie/chat;" in route
    assert "proxy_cache off;" in route and "gzip off;" in route
    assert "listen 8443 ssl;" in text and "listen 443 " not in text
