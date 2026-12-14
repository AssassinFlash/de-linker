"""Private project ownership, saved revisions, design review and inquiry handoffs."""

from __future__ import annotations

from fastapi import FastAPI, Request
from fastapi.exceptions import RequestValidationError
from pydantic import ValidationError

from .assets import Assets
from .assistant_context import assistant_context
from .canonical import Object
from .direct_beam_weather import check_direct_beam
from .equipment_candidate_choice import check_equipment_candidate
from .errors import Conflict, InvalidInput, NotFound, VersionUnavailable
from .geometric_pv_job import check_geometric_pv
from .geometry_import import GeometryImport
from .geometry_import_selections import check_geometry_imports
from .geometry_review import review_geometry
from .guest_claims import GuestClaims
from .handoffs import Handoffs
from .http_documents import (
    CheckedProjectDelete,
    GeometryImportCommand,
    GeometryReview,
    HandoffPrepare,
    HandoffRead,
    InquiryAdmission,
    InstallationReview,
    PreparedHandoffs,
    ProjectAssistant,
    ProjectCreate,
    ProjectDelete,
    ProjectInquiry,
    ProjectList,
    ProjectRead,
    ProjectRevise,
    ProjectRuns,
    SessionClaim,
)
from .http_index import project_page, run_page
from .http_replay import HttpReplay
from .http_views import asset_view, project_view
from .product_sources import ProductSources
from .profile_selections import check_profile_selections
from .pv_preparation import check_pv_preparation
from .records import Actor
from .service_boundary import verified_actor, verified_previous_guest
from .workspace import Workspace


def register_projects(
    app: FastAPI,
    workspace: Workspace,
    *,
    assets: Assets,
    geometry_intake: GeometryImport,
    replays: HttpReplay,
    products: ProductSources | None,
    max_page_size: int,
    runtime_sha256: str,
) -> None:
    claims = GuestClaims(workspace)
    handoffs = Handoffs(workspace)

    def check_inputs(
        actor: Actor,
        project_id: str | None,
        inputs: Object,
        previous: Object | None = None,
    ) -> None:
        check_profile_selections(assets, actor, project_id, inputs)
        check_geometry_imports(assets, actor, project_id, inputs)
        check_pv_preparation(assets, actor, project_id, inputs)
        check_direct_beam(assets, actor, project_id, inputs)
        check_geometric_pv(assets, actor, project_id, inputs)
        check_equipment_candidate(
            workspace, actor, project_id, inputs, products=products, previous=previous
        )
        if products is not None:
            products.check_project(inputs, previous)

    @app.post("/handoffs/prepare")
    def prepare_handoff(body: HandoffPrepare, request: Request) -> Object:
        return handoffs.prepare(
            verified_actor(request.scope, write=True),
            body.project_id,
            body.report_run_id,
            body.expected_revision,
            key=body.key,
        )

    @app.post("/handoffs/admit-inquiry")
    def admit_inquiry(body: InquiryAdmission, request: Request) -> Object:
        return handoffs.admit_inquiry(
            verified_actor(request.scope, write=True),
            body.handoff_id,
            body.snapshot_sha256,
        )

    @app.post("/handoffs/read")
    def read_handoff(body: HandoffRead, request: Request) -> Object:
        return handoffs.read(verified_actor(request.scope), body.handoff_id)

    @app.post("/identity/claim-session")
    def claim_session(body: SessionClaim, request: Request) -> Object:
        user = verified_actor(request.scope, write=True)
        if user.kind != "user":
            raise NotFound("verified account required")
        return claims.claim(verified_previous_guest(request.scope), user, key=body.key)

    @app.post("/operations/replay/{path:path}")
    def replay(path: str, body: Object, request: Request) -> Object:
        try:
            return replays.read(verified_actor(request.scope, write=True), path, body)
        except ValidationError as error:
            raise RequestValidationError(error.errors()) from error

    @app.post("/projects/create")
    def create(body: ProjectCreate, request: Request) -> Object:
        actor = verified_actor(request.scope, write=True)
        previous = replays.previous(actor, "projects/create", body)
        if previous is not None:
            return previous
        check_inputs(actor, None, body.inputs)
        return project_view(
            workspace.create(
                actor,
                body.title,
                body.inputs,
                key=body.key,
                input_contract=body.input_contract,
            )
        )

    @app.post("/projects/list")
    def listing(body: ProjectList, request: Request) -> Object:
        page_size = min(30, max_page_size) if body.page_size is None else body.page_size
        if page_size > max_page_size:
            raise InvalidInput("project page exceeds deployment limit")
        return project_page(
            workspace,
            verified_actor(request.scope),
            page_size,
            body.after,
            body.title_query,
        )

    @app.post("/projects/read")
    def read(body: ProjectRead, request: Request) -> Object:
        return project_view(
            workspace.get(
                verified_actor(request.scope), body.project_id, revision=body.revision
            )
        )

    @app.post("/projects/assistant")
    def assistant(body: ProjectAssistant, request: Request) -> Object:
        return assistant_context(
            workspace,
            verified_actor(request.scope),
            body.project_id,
            body.revision,
            list(body.run_ids),
            body.locale,
            unsaved_changes=body.unsaved_changes,
        )

    @app.post("/projects/revise")
    def revise(body: ProjectRevise, request: Request) -> Object:
        actor = verified_actor(request.scope, write=True)
        receipt = replays.previous(actor, "projects/revise", body)
        if receipt is not None:
            return receipt
        # Reject a foreign writer before publishing even an orphan input blob.
        previous = workspace.get(actor, body.project_id)
        check_inputs(actor, body.project_id, body.inputs, previous.inputs)
        return project_view(
            workspace.revise(
                actor,
                body.project_id,
                body.expected_revision,
                body.inputs,
                key=body.key,
                input_contract=body.input_contract,
            )
        )

    @app.post("/projects/admit-inquiry")
    def admit_project_inquiry(body: ProjectInquiry, request: Request) -> Object:
        return workspace.admit_project_inquiry(
            verified_actor(request.scope, write=True), body.project_id, body.revision
        )

    @app.post("/projects/prepared-handoffs")
    def prepared_handoffs(body: PreparedHandoffs, request: Request) -> Object:
        return workspace.prepared_handoffs(
            verified_actor(request.scope, write=True), body.project_id
        )

    @app.post("/projects/delete")
    def delete(body: ProjectDelete, request: Request) -> Object:
        actor = verified_actor(request.scope, write=True)
        previous = replays.previous(actor, "projects/delete", body)
        if previous is not None:
            return previous
        return workspace.delete(
            actor, body.project_id, body.expected_revision, key=body.key
        )

    @app.post("/projects/delete-after-inquiry-check")
    def checked_delete(body: CheckedProjectDelete, request: Request) -> Object:
        return workspace.delete(
            verified_actor(request.scope, write=True),
            body.project_id,
            body.expected_revision,
            key=body.key,
            inquiry_generation=body.inquiry_generation,
        )

    @app.post("/projects/runs")
    def runs(body: ProjectRuns, request: Request) -> Object:
        page_size = min(20, max_page_size) if body.page_size is None else body.page_size
        if page_size > max_page_size:
            raise InvalidInput("run page exceeds deployment limit")
        return run_page(
            workspace,
            verified_actor(request.scope),
            body.project_id,
            page_size,
            body.before_created_at,
            body.before_id,
        )

    @app.post("/geometry/review")
    def geometry_review(body: GeometryReview, request: Request) -> Object:
        # Ownership is checked before geometry work; this read-only review
        # never publishes a source blob or mutates the saved revision.
        workspace.get(verified_actor(request.scope), body.project_id)
        reply = review_geometry(body.geometry)
        reply["runtime_sha256"] = runtime_sha256
        return reply

    @app.post("/geometry/import")
    def geometry_import(body: GeometryImportCommand, request: Request) -> Object:
        actor = verified_actor(request.scope, write=True)
        assets.check_write(actor, body.project_id)
        return asset_view(
            geometry_intake.prepare(
                actor,
                body.project_id,
                geometry_intake.decode(body.content_base64),
                body.options,
                key=body.key,
            )
        )

    @app.post("/installation/review")
    def installation_review(body: InstallationReview, request: Request) -> Object:
        from .installation_inputs import InstallationInputs
        from .installation_takeoff import product_basis, route_takeoff
        from .installation_terminals import has_terminal_feature

        project = workspace.get(verified_actor(request.scope), body.project_id)
        if (
            body.expected_revision is not None
            and body.expected_revision != project.revision
        ):
            raise Conflict("project inputs have changed")
        if products is None:
            raise VersionUnavailable("current Woo installation evidence is unavailable")
        inputs: Object = {"geometry": body.geometry, "installation": body.installation}
        for field in (
            "pv_string_plan",
            "pv_plant_string_plan",
            "equipment_plant",
            "equipment_plant_setup",
        ):
            if field in project.inputs:
                inputs[field] = project.inputs[field]
        plan = InstallationInputs.read(body.installation)
        basis = product_basis(
            plan,
            products.equipment_basis(include_cables=True),
            allow_stale=inputs.get("pv_plant_string_plan") is not None
            or has_terminal_feature(plan),
        )
        reply = route_takeoff(
            inputs,
            basis,
            bind_geometry=body.bind_geometry,
            allow_stale_products=inputs.get("pv_plant_string_plan") is not None,
        )
        products.confirm_basis(basis, require_reference=False)
        reply["project_id"] = body.project_id
        if body.expected_revision is not None:
            reply["project_revision"] = project.revision
        reply["runtime_sha256"] = runtime_sha256
        return reply
