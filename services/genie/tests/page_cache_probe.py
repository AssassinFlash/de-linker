"""Test process for #405. Not a route the service ships.

The integration test starts this file. It is the real Genie app plus one read
route on the same PageReader, so WordPress's `wp_remote_post` and the next
read share one cache.
"""

from __future__ import annotations

import os
import socket
from ipaddress import ip_address
from typing import Any
from unittest.mock import patch
from urllib.parse import urlsplit

import uvicorn
from fastapi import HTTPException, Request
from pydantic import BaseModel, ConfigDict

from linker_genie.app import app
from linker_genie.page import PageUnavailable
from linker_genie.publication import PublicationUnavailable
from linker_genie.runtime import runtime_for
from linker_genie.schema import PageContext, PageType


class ProbeRead(BaseModel):
    """One read-page: the type and path the shell would send on a turn."""

    model_config = ConfigDict(extra="forbid")

    type: PageType
    url: str
    post_id: int | None = None


def read_for_test(body: ProbeRead, request: Request) -> dict[str, Any]:
    """The next read-page, through the process that received the invalidation."""
    page = PageContext(type=body.type, url=body.url, post_id=body.post_id)
    try:
        reader = runtime_for(request).page_reader()
        return reader.read(page, "what does this page say", False)
    except (PageUnavailable, PublicationUnavailable) as error:
        # The integration assertion sees only the response body. Keep it safe
        # to print even when an upstream exception includes a URL or headers.
        stage = "publication" if isinstance(error, PublicationUnavailable) else "page"
        reason = type(error.__cause__ or error).__name__
        raise HTTPException(500, detail={"stage": stage, "reason": reason}) from None


class ProbeServer(uvicorn.Server):
    """Expose the listener only after application startup has succeeded."""

    async def startup(self, sockets: list[socket.socket] | None = None) -> None:
        await super().startup(sockets=sockets)
        if not self.started:
            return
        assert sockets and len(sockets) == 1
        print(f"READY {sockets[0].getsockname()[1]}", flush=True)


def _local_proxy_bypass() -> dict[str, str]:
    """Keep #405's WordPress traffic on loopback, including publication checks."""
    host = urlsplit(os.environ.get("GENIE_WP_URL", "http://127.0.0.1")).hostname
    if not host:
        return {}
    if host != "localhost":
        try:
            if not ip_address(host).is_loopback:
                return {}
        except ValueError:
            return {}
    previous = os.environ.get("no_proxy", os.environ.get("NO_PROXY", ""))
    return {"no_proxy": ",".join(filter(None, (previous, host)))}


def main() -> None:
    # Importing the readiness checks must not add a route to the service.
    app.add_api_route("/__page_cache_test/read", read_for_test, methods=["POST"])
    config = uvicorn.Config(app, log_level="warning", lifespan="on")
    # httpx reads proxy settings when lifespan constructs the shared clients.
    # Importing the probe or returning from it must leave the host unchanged.
    with patch.dict(os.environ, _local_proxy_bypass()), socket.socket() as listener:
        listener.bind(("127.0.0.1", 0))
        ProbeServer(config).run(sockets=[listener])


if __name__ == "__main__":
    main()
