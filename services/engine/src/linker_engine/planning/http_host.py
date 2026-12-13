"""Mount private planning outside the existing engine's Gate and CORS layers.

The legacy FastAPI app retains its lifespan and routes. Planning allocates
short-lived SQLite connections per operation, has no startup/background hook
and runs no numerical work in its HTTP lifetime.
"""

from __future__ import annotations

import logging
import os
from collections.abc import Callable

from starlette.responses import JSONResponse
from starlette.routing import Mount, Route, Router
from starlette.types import ASGIApp, Receive, Scope, Send

from .http_app import create_private_app, health_route
from .product_sources import ProductProvider, ProductSources, worker_product_provider
from .runtime_config import RuntimeConfig
from .worker_policy import WorkerPolicy

LOG = logging.getLogger(__name__)


async def unavailable(scope: Scope, receive: Receive, send: Send) -> None:
    # No configured operation exists and no request body is consumed. This
    # response is private even when configuration/DB startup fails.
    body = (
        {
            "service": "linker-planner-http",
            "status": "degraded",
            "revision": None,
            "workspace_readable": False,
            "worker_alive": False,
        }
        if scope.get("path") == "/health"
        else {"error": {"code": "service_unconfigured"}}
    )
    response = JSONResponse(
        body,
        status_code=503,
        headers={
            "Cache-Control": "no-store, private",
            "Pragma": "no-cache",
            "X-Content-Type-Options": "nosniff",
        },
    )
    await response(scope, receive, send)


def configured_private_app(
    config: RuntimeConfig | None = None,
    *,
    product_provider: Callable[[], ProductProvider] | None = None,
    dedicated: bool = False,
) -> ASGIApp:
    try:
        settings = config or RuntimeConfig.from_environment()
        provider = product_provider or worker_product_provider
        products = ProductSources(provider)
        workspace, energy = settings.open(products=products)
        private = create_private_app(
            workspace,
            energy,
            credential=lambda: os.environ.get("GENIE_SERVICE_TOKEN", ""),
            limits=settings.http_limits(),
            pv=settings.pv_service(workspace, products=products),
            direct_beam=settings.direct_beam_service(workspace, products=products),
            geometric_pv=settings.geometric_pv_service(workspace, products=products),
            weather=settings.weather_service(workspace),
            pvgis_reference=settings.pvgis_reference_service(
                workspace, products=products
            ),
            product_provider=provider,
            equipment=settings.equipment_service(workspace, products=products),
            reports=settings.report_service(workspace, products=products),
            equipment_search=settings.equipment_search_service(
                workspace, products=products
            ),
        )
        if dedicated:
            from ..site_http import create_app

            probe = health_route(workspace, WorkerPolicy.from_environment())
            return EngineApplications(create_app(), private, health=probe)
        return private
    except Exception:
        LOG.exception("planning service configuration is unavailable")
        return unavailable


def dedicated_app() -> ASGIApp:
    """Uvicorn factory for the separately deployed Planner listener."""
    return configured_private_app(dedicated=True)


class AsgiEndpoint:
    """Starlette Route treats functions as Request handlers, not ASGI apps."""

    def __init__(self, app: ASGIApp) -> None:
        self.app = app

    async def __call__(self, scope: Scope, receive: Receive, send: Send) -> None:
        await self.app(scope, receive, send)


class EngineApplications:
    def __init__(
        self, legacy: ASGIApp, planning: ASGIApp, *, health: Route | None = None
    ) -> None:
        self.legacy = legacy
        self.router = Router(
            routes=[
                *([health] if health else []),
                # Cover the bare prefix without Router's public redirect.
                Route("/planning", endpoint=AsgiEndpoint(planning)),
                Mount("/planning", app=planning),
                Mount("/", app=legacy),
            ]
        )

    async def __call__(self, scope: Scope, receive: Receive, send: Send) -> None:
        if scope["type"] == "lifespan":
            await self.legacy(scope, receive, send)
        else:
            await self.router(scope, receive, send)
