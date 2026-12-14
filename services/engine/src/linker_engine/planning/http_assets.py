"""Owned downloads and bounded profile intake, inspection and preview."""

from __future__ import annotations

from fastapi import FastAPI, Request, Response

from .assets import Assets
from .canonical import Object
from .csv_inspection import inspect_csv
from .errors import InvalidInput
from .http_asset_intake import HttpAssetIntake
from .http_documents import (
    AssetRead,
    BatteryScenario,
    CsvImport,
    CsvInspect,
    ProfilePreviewRead,
    StandardProfile,
)
from .http_views import asset_view
from .profile_preview import ProfilePreview
from .service_boundary import verified_actor
from .workspace import Workspace


def register_assets(
    app: FastAPI,
    workspace: Workspace,
    *,
    assets: Assets,
    intake: HttpAssetIntake,
    max_page_size: int,
    max_body_bytes: int,
) -> None:
    previews = ProfilePreview(assets)

    @app.post("/assets/read")
    def asset_read(body: AssetRead, request: Request) -> Object:
        return asset_view(
            assets.customer_asset(
                verified_actor(request.scope), body.project_id, body.asset_id
            )
        )

    @app.post("/assets/content")
    def asset_content(body: AssetRead, request: Request) -> Response:
        asset = assets.customer_asset(
            verified_actor(request.scope), body.project_id, body.asset_id
        )
        return Response(
            workspace.blobs.read(asset.content_sha256),
            media_type="application/octet-stream",
            headers={"Content-Disposition": f'attachment; filename="{body.asset_id}"'},
        )

    @app.post("/profiles/csv")
    def csv_profile(body: CsvImport, request: Request) -> Object:
        actor = verified_actor(request.scope, write=True)
        return asset_view(intake.csv(actor, body))

    @app.post("/profiles/standard")
    def standard_profile(body: StandardProfile, request: Request) -> Object:
        actor = verified_actor(request.scope, write=True)
        return asset_view(intake.standard(actor, body))

    @app.post("/profiles/inspect")
    def csv_inspect(body: CsvInspect, request: Request) -> Object:
        workspace.get(verified_actor(request.scope), body.project_id)
        if body.page_size > max_page_size:
            raise InvalidInput("CSV preview page exceeds deployment limit")
        return inspect_csv(
            intake.decode_csv(body.content_base64),
            body.delimiter,
            page_size=body.page_size,
            max_reply_bytes=max_body_bytes,
        )

    @app.post("/battery/scenario")
    def battery_scenario(body: BatteryScenario, request: Request) -> Object:
        actor = verified_actor(request.scope, write=True)
        return asset_view(intake.battery(actor, body))

    @app.post("/profiles/preview")
    def profile_preview(body: ProfilePreviewRead, request: Request) -> Object:
        if body.page_size > max_page_size:
            raise InvalidInput("profile page exceeds deployment limit")
        return previews.page(
            verified_actor(request.scope),
            body.project_id,
            body.asset_id,
            offset=body.offset,
            page_size=body.page_size,
        )
