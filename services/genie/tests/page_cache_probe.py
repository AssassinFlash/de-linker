"""Test process for #405. Not a route the service ships.

The integration test starts this file. It is the real Genie app plus one read
route on the same PageReader, so WordPress's `wp_remote_post` and the next
read share one cache.
"""

from __future__ import annotations

import socket
from typing import Any

import uvicorn
from fastapi import Request
from pydantic import BaseModel, ConfigDict

from linker_genie.app import app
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
    return (
        runtime_for(request)
        .page_reader()
        .read(
            PageContext(type=body.type, url=body.url, post_id=body.post_id),
            "what does this page say",
            False,
        )
    )


class ProbeServer(uvicorn.Server):
    """Expose the listener only after application startup has succeeded."""

    async def startup(self, sockets: list[socket.socket] | None = None) -> None:
        await super().startup(sockets=sockets)
        if not self.started:
            return
        assert sockets and len(sockets) == 1
        print(f"READY {sockets[0].getsockname()[1]}", flush=True)


def main() -> None:
    # Importing the readiness checks must not add a route to the service.
    app.add_api_route("/__page_cache_test/read", read_for_test, methods=["POST"])
    config = uvicorn.Config(app, log_level="warning", lifespan="on")
    with socket.socket() as listener:
        listener.bind(("127.0.0.1", 0))
        ProbeServer(config).run(sockets=[listener])


if __name__ == "__main__":
    main()
