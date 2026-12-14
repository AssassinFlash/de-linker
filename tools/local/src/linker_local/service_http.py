"""HTTP reads confined to an instance's own listener."""

from __future__ import annotations

from contextlib import closing
from http.client import HTTPConnection, HTTPException
from urllib.parse import urlsplit

from linker_local.instance import HOST


def read_service(
    origin: str,
    path: str,
    timeout: float,
    *,
    data: bytes | None = None,
    headers: dict[str, str] | None = None,
) -> bytes:
    """Only the original local port may supply a feed or a planning identity."""
    port = urlsplit(origin).port
    if not port or origin != f"http://{HOST}:{port}":
        raise ValueError("expected the instance's loopback origin and port")
    # A direct connection ignores system proxies and never follows a redirect
    # with the private planner headers. Downloads retain their normal proxy policy.
    try:
        with closing(HTTPConnection(HOST, port, timeout=timeout)) as connection:
            method = "GET" if data is None else "POST"
            connection.request(method, path, body=data, headers=headers or {})
            with connection.getresponse() as response:
                if not 200 <= response.status < 300:
                    raise OSError(f"HTTP status {response.status}")
                return response.read()
    except HTTPException as error:
        raise OSError("invalid or incomplete local HTTP response") from error
