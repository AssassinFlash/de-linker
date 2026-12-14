"""Private, bounded project RPC over the real durable workspace.

This app is constructed behind ServiceBoundary, with no public off switch or
browser CORS. A separate WP route must verify native identity, nonce/origin
and resource policy before making this authenticated hop. The composed service
mounts this app outside legacy public middleware. Numerical work runs only in
the Worker.
"""

from __future__ import annotations

import fcntl
import json
import logging
import os
import sqlite3
import time
from collections.abc import Callable
from contextlib import closing
from dataclasses import dataclass
from pathlib import Path

from fastapi import FastAPI, Request
from fastapi.exceptions import RequestValidationError
from fastapi.responses import JSONResponse
from starlette.exceptions import HTTPException
from starlette.routing import Route
from starlette.types import ASGIApp

from .access import active_actor, positive_integer
from .assets import Assets
from .canonical import Json, Object
from .csv_issue import CsvIssue
from .direct_beam_service import DirectBeamService
from .energy_service import EnergyService
from .equipment_service import EquipmentService
from .errors import (
    Conflict,
    EvaluationRevisionChanged,
    EvidenceMissing,
    InvalidInput,
    LeaseLost,
    MethodDomainExceeded,
    NotFound,
    NumericalFailure,
    PlanningError,
    ServiceDraining,
    StorageUnavailable,
    VersionUnavailable,
)
from .execution_identity import storage_binding
from .geometric_pv_service import GeometricPvService
from .geometry_import import GeometryImport
from .http_asset_intake import HttpAssetIntake
from .http_assets import register_assets
from .http_documents import Command
from .http_places import register_places
from .http_projects import register_projects
from .http_replay import HttpReplay
from .http_runs import RunServices, register_runs
from .product_sources import ProductProvider, ProductSources
from .project_input_contracts import SUPPORTED_INPUT_CONTRACTS
from .pv_preparation import PvPreparationService
from .pvgis_reference_service import PvgisRoofReferenceService
from .report_kernel import ReportService
from .schema import SCHEMA_VERSION
from .service_boundary import ServiceBoundary, verified_actor
from .weather_service import WeatherService
from .worker_policy import WorkerPolicy
from .workspace import Workspace

logger = logging.getLogger(__name__)


@dataclass(frozen=True)
class HttpLimits:
    max_body_bytes: int
    max_csv_bytes: int
    max_page_size: int
    max_json_depth: int

    def __post_init__(self) -> None:
        for name in (
            "max_body_bytes",
            "max_csv_bytes",
            "max_page_size",
            "max_json_depth",
        ):
            positive_integer(getattr(self, name), name)


def health_route(workspace: Workspace, worker: WorkerPolicy) -> Route:
    """Read the store and the paired worker's live readiness lease on loopback."""
    database = workspace.database.path
    binding = storage_binding(database)
    revision = workspace.kernel_runtime().sha256
    ready = Path(worker.ready_file)

    def worker_alive() -> bool:
        try:
            with ready.open("rb") as record:
                try:
                    fcntl.flock(record, fcntl.LOCK_SH | fcntl.LOCK_NB)
                except BlockingIOError:
                    updated = os.fstat(record.fileno()).st_mtime
                    identity = json.load(record)
                    return (
                        time.time() - updated < worker.lease_seconds
                        and isinstance(identity, dict)
                        and identity.get("runtime_sha256") == revision
                        and identity.get("storage_binding") == binding
                    )
        except (OSError, ValueError):
            return False
        return False

    def health(_request: Request) -> JSONResponse:
        try:
            with closing(
                sqlite3.connect(database.as_uri() + "?mode=ro", uri=True)
            ) as db:
                readable = (
                    db.execute("PRAGMA user_version").fetchone()[0] == SCHEMA_VERSION
                )
                db.execute("SELECT 1 FROM projects LIMIT 1").fetchone()
        except sqlite3.Error:
            readable = False
        alive = worker_alive()
        ok = readable and alive
        return JSONResponse(
            {
                "service": "linker-planner-http",
                "status": "ok" if ok else "degraded",
                "revision": revision,
                "workspace_readable": readable,
                "worker_alive": alive,
            },
            status_code=200 if ok else 503,
            headers={"Cache-Control": "no-store"},
        )

    return Route("/health", health, methods=["GET"])


def create_private_app(
    workspace: Workspace,
    energy: EnergyService,
    *,
    credential: Callable[[], str],
    limits: HttpLimits,
    pv: PvPreparationService | None = None,
    weather: WeatherService | None = None,
    product_provider: Callable[[], ProductProvider] | None = None,
    equipment: EquipmentService | None = None,
    equipment_search: EquipmentService | None = None,
    reports: ReportService | None = None,
    pvgis_reference: PvgisRoofReferenceService | None = None,
    direct_beam: DirectBeamService | None = None,
    geometric_pv: GeometricPvService | None = None,
) -> ASGIApp:
    products = (
        ProductSources(product_provider) if product_provider is not None else None
    )
    services = RunServices(
        energy=energy,
        pv=pv,
        weather=weather,
        equipment=equipment,
        equipment_search=equipment_search,
        reports=reports,
        pvgis_reference=pvgis_reference,
        direct_beam=direct_beam,
        geometric_pv=geometric_pv,
    )
    registry = services.registry(workspace, products)
    app = FastAPI(docs_url=None, redoc_url=None, openapi_url=None)
    assets = Assets(workspace)
    intake = HttpAssetIntake(
        assets, max_csv_bytes=limits.max_csv_bytes, products=energy.kernel.products
    )
    geometry_intake = GeometryImport(assets)
    replays = HttpReplay(
        workspace,
        energy,
        intake,
        geometry_intake,
        check_before_write=products is not None,
    )

    @app.exception_handler(PlanningError)
    async def domain_error(_request: Request, error: PlanningError) -> JSONResponse:
        statuses = {
            NotFound: 404,
            Conflict: 409,
            EvaluationRevisionChanged: 409,
            InvalidInput: 422,
            EvidenceMissing: 422,
            MethodDomainExceeded: 422,
            CsvIssue: 422,
            VersionUnavailable: 503,
            ServiceDraining: 503,
            StorageUnavailable: 503,
            LeaseLost: 409,
            NumericalFailure: 422,
        }
        status = next(
            (status for kind, status in statuses.items() if isinstance(error, kind)),
            500,
        )
        # Private row/file values and exception traces are not returned.
        detail: Object = {"code": error.code}
        if isinstance(error, InvalidInput) and error.public_fields:
            detail["fields"] = list(error.public_fields)
        if isinstance(error, EvidenceMissing) and error.public_details:
            detail["details"] = dict(error.public_details)
        if isinstance(error, CsvIssue):
            detail["profile_issue"] = error.document()
        return JSONResponse({"error": detail}, status_code=status)

    @app.exception_handler(RequestValidationError)
    async def bad_command(
        _request: Request, error: RequestValidationError
    ) -> JSONResponse:
        # Bounded transport diagnostics, not engineering tolerances. The
        # explicit request depth gate precedes recursive union validation.
        errors = error.errors()
        fields: list[Json] = [
            {
                "path": [str(part)[:64] for part in item["loc"][:16]],
                "kind": item["type"],
            }
            for item in errors[:16]
        ]
        detail: Object = {"code": "invalid_input", "fields": fields}
        if len(errors) > 16 or any(
            len(item["loc"]) > 16 or any(len(str(part)) > 64 for part in item["loc"])
            for item in errors[:16]
        ):
            detail["truncated"] = True
        return JSONResponse({"error": detail}, status_code=422)

    @app.exception_handler(HTTPException)
    async def framework_error(_request: Request, error: HTTPException) -> JSONResponse:
        code = {
            400: "invalid_input",
            404: "not_found",
            405: "method_not_allowed",
            413: "request_too_large",
        }.get(error.status_code, "http_error")
        allowed = (error.headers or {}).get("Allow")
        return JSONResponse(
            {"error": {"code": code}},
            status_code=error.status_code,
            headers={"Allow": allowed} if allowed else None,
        )

    @app.exception_handler(Exception)
    async def unexpected_error(_request: Request, error: Exception) -> JSONResponse:
        logger.error("private planner request failed", exc_info=error)
        return JSONResponse({"error": {"code": "execution_failed"}}, status_code=500)

    @app.post("/version")
    def runtime(_body: Command) -> Object:
        return {
            "schema_version": 1,
            "runtime_sha256": energy.kernel.runtime.sha256,
            "models": services.model_versions(),
            "execution_key": registry.execution_key(),
            "storage_binding": storage_binding(workspace.database.path),
            "limits": {
                "max_body_bytes": limits.max_body_bytes,
                "max_csv_bytes": limits.max_csv_bytes,
                "max_page_size": limits.max_page_size,
                "max_json_depth": limits.max_json_depth,
                **services.geometry_limits(),
            },
        }

    @app.post("/identity/status")
    def identity_status(_body: Command, request: Request) -> Object:
        actor = verified_actor(request.scope)
        with workspace.database.read() as connection:
            try:
                active_actor(connection, actor)
            except NotFound:
                return {"schema_version": 1, "status": "retired"}
        return {"schema_version": 1, "status": "active"}

    @app.post("/inputs/contracts")
    def input_contract_status(_body: Command, request: Request) -> Object:
        if verified_actor(request.scope).kind != "team":
            raise NotFound("operator state not found")
        from .project_input_floor import read_project_input_floor

        try:
            floor = read_project_input_floor(workspace.database.path.parent)
        except ValueError as error:
            raise VersionUnavailable("project input floor is unavailable") from error
        return {
            **floor,
            "supported_input_contracts": list(SUPPORTED_INPUT_CONTRACTS),
        }

    @app.post("/products/current")
    def current_products(_body: Command, request: Request) -> Object:
        actor = verified_actor(request.scope)
        with workspace.database.read() as connection:
            active_actor(connection, actor)
        if products is None:
            raise VersionUnavailable("current Woo product data is unavailable")
        return products.current()

    register_places(app, workspace)
    register_projects(
        app,
        workspace,
        assets=assets,
        geometry_intake=geometry_intake,
        replays=replays,
        products=products,
        max_page_size=limits.max_page_size,
        runtime_sha256=energy.kernel.runtime.sha256,
    )
    register_runs(
        app,
        services,
        assets=assets,
        replays=replays,
        max_page_size=limits.max_page_size,
    )
    register_assets(
        app,
        workspace,
        assets=assets,
        intake=intake,
        max_page_size=limits.max_page_size,
        max_body_bytes=limits.max_body_bytes,
    )

    return ServiceBoundary(
        app,
        credential=credential,
        max_body_bytes=limits.max_body_bytes,
        max_json_depth=limits.max_json_depth,
    )
