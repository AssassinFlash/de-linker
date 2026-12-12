"""Time a read-only guest query through the same site gateway as a visitor."""

from __future__ import annotations

import base64
import hashlib
import hmac
import http.client
import json
import secrets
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


def stream_ok(lines: Iterable[bytes], started: float) -> bool:
    """Require a genuine SAJ answer, public cards and a complete SDK stream."""
    received = 0
    first: float | None = None
    finished = False
    cards = False
    tool_id = None
    text = ""
    for raw in lines:
        received += len(raw)
        elapsed = time.monotonic() - started
        if received > 512_000 or elapsed > 22:
            return False
        if not raw.startswith(b"data:"):
            continue
        frame = raw[5:].strip()
        if frame == b"[DONE]":
            return bool(
                finished
                and cards
                and first is not None
                and first < 1.5
                and "CHS2" in text.upper()
            )
        payload = json.loads(frame)
        if not isinstance(payload, dict):
            return False
        kind = payload.get("type")
        if kind in ("error", "abort"):
            return False
        if kind == "text-delta" and isinstance(payload.get("delta"), str):
            text += payload["delta"]
            if first is None and "CHS2" in text.upper():
                first = elapsed
        if (
            kind == "tool-input-available"
            and payload.get("toolName") == "search_ci_products"
        ):
            tool_id = payload.get("toolCallId")
        if (
            kind == "tool-output-available"
            and tool_id
            and payload.get("toolCallId") == tool_id
        ):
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
                return False
            cards = items[0].get("product_id") == 1961
            if cards and first is None:
                first = elapsed
        if kind == "finish":
            finished = True
    return False


def probe() -> str:
    headers = {
        "Content-Type": "application/json",
        "Accept": "text/event-stream",
        "X-Linker-Probe": "1",
        "X-Linker-Chat-Cap": ticket(secret()),
        "Origin": "https://" + SITE,
    }
    client = http.client.HTTPSConnection(SITE, timeout=10)
    try:
        started = time.monotonic()
        client.request("POST", CHAT, json.dumps(REQUEST), headers)
        with client.getresponse() as response:
            if response.status != 200:
                return str(response.status)
            if (
                response.headers.get_content_type() != "text/event-stream"
                or response.getheader("x-vercel-ai-ui-message-stream") != "v1"
            ):
                return "200/invalid"
            return "200" if stream_ok(response, started) else "200/invalid"
    finally:
        client.close()


if __name__ == "__main__":
    try:
        print(probe())
    except (OSError, ValueError, http.client.HTTPException):
        print("000")
