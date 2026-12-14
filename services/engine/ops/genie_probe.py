"""Time a read-only guest query through the same site gateway as a visitor."""

from __future__ import annotations

import base64
import hashlib
import hmac
import http.client
import json
import secrets
import sys
import time
from collections.abc import Iterable
from pathlib import Path

SITE = "de-linker.com"
CHAT = "/wp-json/linker/v1/genie/chat"
REQUEST = {
    "id": "probe",
    "trigger": "submit-message",
    "locale": "en",
    "messages": [
        {
            "id": "genie-probe",
            "role": "user",
            "parts": [{"type": "text", "text": "saj"}],
        }
    ],
}


def secret(path: Path = Path("/etc/linker-genie.env")) -> bytes:
    """Read just the capability key. Do not export keys to shell children."""
    for line in path.read_text().splitlines():
        key, sep, value = line.partition("=")
        if key == "LINKER_GENIE_CHAT_SECRET" and sep:
            raw = value.strip().strip("'\"").encode()
            if len(raw) >= 32:
                return raw
    raise ValueError("probe credential not configured")


def encode(data: bytes) -> str:
    return base64.urlsafe_b64encode(data).decode().rstrip("=")


def ticket(key: bytes) -> str:
    now = int(time.time())
    payload = {
        "scope": "genie:probe",
        "uid": 0,
        "conv_id": 0,
        "sees_prices": False,
        "locale": "en",
        "subject": secrets.token_hex(32),
        "jti": secrets.token_hex(16),
        "iat": now,
        "exp": now + 45,
    }
    body = encode(json.dumps(payload, separators=(",", ":")).encode())
    return body + "." + encode(hmac.digest(key, body.encode(), hashlib.sha256))


def stream_ok(
    lines: Iterable[bytes], started: float, detail: dict[str, str | float] | None = None
) -> bool:
    """Require a genuine SAJ answer, public cards and a complete SDK stream."""
    if detail is None:
        detail = {}

    def result(reason: str) -> bool:
        detail["reason"] = reason
        return reason == "ok"

    received = 0
    first: float | None = None
    finished = False
    cards: bool | None = None
    started_tool: str | None = None
    tool_id: str | None = None
    text = ""
    for raw in lines:
        received += len(raw)
        elapsed = time.monotonic() - started
        if received > 512_000:
            return result("size_limit")
        if elapsed > 22:
            return result("duration_limit")
        if not raw.startswith(b"data:"):
            continue
        detail.setdefault("first_event_ms", round(elapsed * 1000, 3))
        frame = raw[5:].strip()
        if frame == b"[DONE]":
            if not finished:
                return result("missing_finish")
            if cards is None:
                return result("missing_cards")
            if not cards:
                return result("wrong_product")
            if "CHS2" not in text.upper():
                return result("missing_chs2")
            return result(
                "ok" if first is not None and first < 1.5 else "slow_first_result"
            )
        payload = json.loads(frame)
        if finished:
            return result("event_after_finish")
        if not isinstance(payload, dict):
            return result("invalid_event")
        kind = payload.get("type")
        if kind in ("tool-input-error", "tool-output-error", "tool-output-denied"):
            return result("tool_error")
        if kind == "error":
            return result("error")
        if kind == "abort":
            return result("abort")
        if kind == "text-delta" and isinstance(payload.get("delta"), str):
            text += payload["delta"]
            if first is None and "CHS2" in text.upper():
                first = elapsed
        if kind in ("tool-input-start", "tool-input-available"):
            # This signed guest query has exactly one catalogue search.
            call = payload.get("toolCallId")
            if (
                tool_id is not None
                or payload.get("toolName") != "search_ci_products"
                or not isinstance(call, str)
                or not call.strip()
                or (
                    started_tool is not None
                    and (kind == "tool-input-start" or call != started_tool)
                )
            ):
                return result("unexpected_tool")
            if kind == "tool-input-start":
                started_tool = call
            else:
                tool_id = call
        if kind == "tool-input-delta" and (
            started_tool is None
            or tool_id is not None
            or payload.get("toolCallId") != started_tool
            or not isinstance(payload.get("inputTextDelta"), str)
        ):
            return result("unexpected_tool")
        if kind == "tool-output-available":
            if tool_id is None:
                return result("missing_cards")
            if payload.get("toolCallId") != tool_id:
                return result("unexpected_tool")
            if cards is not None:
                return result("duplicate_result")
            if payload.get("preliminary"):
                continue
            output = payload.get("output")
            items = output.get("items") if isinstance(output, dict) else None
            if (
                not isinstance(items, list)
                or len(items) < 3
                or not all(
                    isinstance(item, dict)
                    and item.get("price_visible") is False
                    and "price" not in item
                    and "price_line" not in item
                    for item in items
                )
            ):
                return result("invalid_cards")
            cards = items[0].get("product_id") == 1961
            if cards and first is None:
                first = elapsed
        if kind == "finish":
            if payload.get("finishReason") not in (None, "stop"):
                return result("incomplete_generation")
            finished = True
        if first is not None:
            detail.setdefault("first_result_ms", round(first * 1000, 3))
    return result("missing_done")


def probe() -> str:
    started = time.monotonic()
    try:
        capability = ticket(secret())
    except (OSError, ValueError):
        print(
            json.dumps(
                {
                    "probe": "genie_stream",
                    "status": "000",
                    "reason": "credential_unavailable",
                    "total_ms": round((time.monotonic() - started) * 1000, 3),
                }
            ),
            file=sys.stderr,
        )
        return "000"
    headers = {
        "Content-Type": "application/json",
        "Accept": "text/event-stream",
        "X-Linker-Probe": "1",
        "X-Linker-Chat-Cap": capability,
        "Origin": "https://" + SITE,
    }
    client = http.client.HTTPSConnection(SITE, timeout=10)
    started = time.monotonic()
    detail: dict[str, str | float] = {"probe": "genie_stream"}
    code = "000"
    try:
        client.request("POST", CHAT, json.dumps(REQUEST), headers)
        detail["request_sent_ms"] = round((time.monotonic() - started) * 1000, 3)
        with client.getresponse() as response:
            detail["headers_ms"] = round((time.monotonic() - started) * 1000, 3)
            if response.status != 200:
                code = str(response.status)
                detail["reason"] = "http_status"
            elif response.headers.get_content_type() != "text/event-stream":
                code = "200/invalid"
                detail["reason"] = "content_type"
            elif response.getheader("x-vercel-ai-ui-message-stream") != "v1":
                code = "200/invalid"
                detail["reason"] = "stream_version"
            else:
                code = "200" if stream_ok(response, started, detail) else "200/invalid"
    except TimeoutError:
        detail["reason"] = "timeout"
    except (OSError, http.client.HTTPException):
        detail["reason"] = "connection_error"
    except ValueError:
        detail["reason"] = "invalid_json"
    finally:
        client.close()
    detail["status"] = code
    detail["total_ms"] = round((time.monotonic() - started) * 1000, 3)
    print(json.dumps(detail), file=sys.stderr)
    return code


if __name__ == "__main__":
    try:
        print(probe())
    except (OSError, ValueError, http.client.HTTPException):
        print("000")
