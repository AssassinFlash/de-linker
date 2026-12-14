"""Authenticate a signed chat, accept its input and check the WordPress owner at release."""

from __future__ import annotations

import base64
import hmac
import logging
import re
import time
from typing import Any, Literal

import httpx
from fastapi import HTTPException, Request
from pydantic import BaseModel, ConfigDict, Field

from linker_genie.chat_tools import ORIGIN, Json
from linker_genie.publication import (
    Snapshot,
)
from linker_genie.schema import (
    MAX_FILES,
    Locale,
    Upload,
    base64_chars,
)
from linker_genie.site_config import environment

log = logging.getLogger(__name__)
MAX_FILE_BYTES = 14 * 1024 * 1024


class Capability(BaseModel):
    model_config = ConfigDict(strict=True)
    conv_id: int = Field(ge=0)
    uid: int = Field(ge=0)
    sees_prices: bool
    locale: Locale
    scope: Literal["genie:chat", "genie:probe"]
    jti: str = Field(pattern="^[0-9a-f]{32}$")
    subject: str = Field(pattern="^[0-9a-f]{64}$")
    iat: int
    exp: int


def authenticate(request: Request) -> Capability:
    if request.headers.get("origin") != environment().get("GENIE_CHAT_ORIGIN", ORIGIN):
        raise HTTPException(403, "origin")
    secret = environment().get("LINKER_GENIE_CHAT_SECRET")
    if not secret or len(secret.encode()) < 32:
        raise HTTPException(503, "chat_unavailable")
    token = request.headers.get("x-linker-chat-cap", "")
    try:
        payload, signature = token.split(".")
        expected = base64.urlsafe_b64encode(
            hmac.digest(secret.encode(), payload.encode("ascii"), "sha256")
        ).rstrip(b"=")
        if not hmac.compare_digest(signature.encode("ascii"), expected):
            raise ValueError
        claims = Capability.model_validate_json(
            base64.urlsafe_b64decode(payload + "=" * (-len(payload) % 4))
        )
        if not (claims.iat <= time.time() < claims.exp <= claims.iat + 600):
            raise ValueError
        if claims.sees_prices and not claims.uid:
            raise ValueError
        if claims.scope == "genie:probe":
            if claims.uid or claims.conv_id:
                raise ValueError
        elif not claims.conv_id:
            raise ValueError
        return claims
    except ValueError:
        raise HTTPException(401, "invalid_capability") from None


async def incoming(
    request: Request, *, probe: bool
) -> tuple[Json, str, list[Upload], Json]:
    """Accept new user text/data URLs only. Browser-supplied history is untrusted."""
    if (
        request.headers.get("content-type", "").split(";")[0].lower()
        != "application/json"
    ):
        raise HTTPException(415, "json_required")
    # Gate enforces the private token and full wire limit, including WP's manifest.
    try:
        data = await request.json()
        server = data.get("server_context", {})
        if not isinstance(server, dict):
            raise ValueError
        messages = data["messages"]
        if not isinstance(messages, list) or not 1 <= len(messages) <= 40:
            raise ValueError
        if probe and (
            len(messages) != 1
            or server.get("messages")
            or server.get("user_context")
            or server.get("draft")
            or server.get("readings")
        ):
            raise HTTPException(403, "invalid_probe")
        message = messages[-1]
        if message["role"] != "user" or not re.fullmatch(
            r"[a-zA-Z0-9_.:-]{1,128}", message["id"]
        ):
            raise ValueError
        # A lost finish can send the same question back after WordPress has
        # committed it. Recover via the authorized thread instead of generating
        # another answer or attachment ID. Browser history is never evidence.
        if any(
            isinstance(prior, dict) and prior.get("id") == message["id"]
            for prior in server.get("messages", [])
        ):
            raise HTTPException(409, "refresh_session")
        texts = []
        files = []
        for part in message["parts"]:
            if part["type"] == "text":
                texts.append(part["text"])
            elif part["type"] == "file":
                media = part["mediaType"]
                prefix = f"data:{media};base64,"
                if not part["url"].startswith(prefix):
                    raise ValueError
                files.append(
                    Upload.model_validate(
                        {
                            "name": part.get("filename") or "file",
                            "type": media,
                            "data": part["url"][len(prefix) :],
                        }
                    )
                )
            else:
                raise ValueError
        text = "\n".join(texts).strip()
        if (
            len(files) > MAX_FILES
            or sum(len(f.data) for f in files) > base64_chars(MAX_FILE_BYTES) + 8
        ):
            raise HTTPException(413, "files_too_large")
        if not (text or files) or len(text) > 8000:
            raise ValueError
        saved = "\n".join(filter(None, [text, *[f"[{f.name}]" for f in files]]))
        return (
            {
                "role": "user",
                "id": message["id"],
                "parts": [{"type": "text", "text": saved}],
            },
            text,
            files,
            server,
        )
    except (TypeError, ValueError, KeyError, AttributeError, RecursionError):
        raise HTTPException(422, "invalid_user_message") from None


def callback(client: httpx.Client, token: str, route: str, body: Json) -> Json:
    auth = environment().get("GENIE_SERVICE_TOKEN")
    if not auth:
        raise HTTPException(503, "chat_unavailable")
    try:
        path = "/wp-json/linker/v1/genie/" + route
        headers = {"X-Linker-Service-Token": auth, "X-Linker-Chat-Cap": token}
        try:
            response = client.post(path, json=body, headers=headers)
        except (httpx.ReadError, httpx.ReadTimeout, httpx.RemoteProtocolError):
            if route != "commit":
                raise
            # Only the acknowledgement is uncertain. Repeat the same signed
            # pair once, including the original turn ID, never a new answer.
            response = client.post(path, json=body, headers=headers, timeout=5.0)
        if response.is_error:
            # Attribute the failure without logging a token, remote body or question.
            code = "other"
            try:
                error_body = response.json()
            except ValueError:
                error_body = None
            if isinstance(error_body, dict):
                value = error_body.get("code")
                if value in (
                    "linker_genie_chat_403",
                    "linker_genie_chat_409",
                    "linker_genie_publication_changed",
                    "rest_cookie_invalid_nonce",
                ):
                    code = value
            log.warning(
                "genie.callback_rejected route=%s status=%d code=%s",
                route if route in ("commit", "context") else "other",
                response.status_code,
                code,
            )
        if response.status_code in (401, 403, 409):
            raise HTTPException(response.status_code, "refresh_session")
        response.raise_for_status()
        result = response.json()
        if not isinstance(result, dict):
            raise ValueError("invalid chat callback")
        return result
    except (ValueError, TypeError, httpx.HTTPError) as error:
        if not isinstance(error, httpx.HTTPStatusError):
            log.warning(
                "genie.callback_unavailable route=%s cause=%s",
                route if route in ("commit", "context") else "other",
                type(error).__name__,
            )
        raise HTTPException(503, "conversation_unavailable") from None


def without_prices(value: Any) -> Any:
    if isinstance(value, list):
        return [without_prices(item) for item in value]
    if isinstance(value, dict):
        return {
            key: False if key == "price_visible" else without_prices(item)
            for key, item in value.items()
            if key
            not in (
                "price",
                "price_line",
                "price_html",
                "price_reason",
                "prices",
                "proof",
                "draft_proofs",
                "user_context",
            )
        }
    return value


def verify_price_frame(
    callbacks: httpx.Client, token: str, claims: Capability, permission: Snapshot
) -> None:
    """Recheck the signed conversation owner and price approval before any amount leaves."""
    if not claims.uid or not claims.sees_prices:
        raise ValueError("price approval unavailable")
    # WordPress checks the current user, the conversation and the live account
    # against this same capability. Waiting for commit would be too late for SSE.
    current = Snapshot.read(callback(callbacks, token, "context", {})["publication"])
    if current.source_revision != permission.source_revision or (
        permission.model_identity_revision
        and permission.model_identity_revision != current.model_identity_revision
    ):
        raise ValueError("price evidence changed")
