"""Queued planning runs, owned results and retained weather views."""

from __future__ import annotations

from dataclasses import dataclass
from typing import Protocol

from fastapi import FastAPI, Request, Response
from fastapi.responses import JSONResponse

from .assets import Assets
from .canonical import Object
from .capacity_window import REFERENCE_CAPACITY
from .certificate_evidence import CertificateEvidence
from .direct_beam_service import DirectBeamService
from .direct_beam_weather import weather_assets, weather_preview
from .energy_comparison import MODEL as COMPARISON_MODEL
from .energy_comparison import compare_energy_runs
from .energy_service import EnergyService
from .equipment_candidate_store import EquipmentCandidateStore
from .equipment_service import EquipmentService
from .errors import InvalidInput, NotFound, VersionUnavailable
from .execution_registry import ExecutionRegistry, service_registry
from .geometric_pv_service import GeometricPvService
from .http_documents import (
    CertificateRead,
    EnergyCalculate,
    EnergyEvaluate,
    EquipmentCandidateRead,
    EquipmentFind,
    ProfilePreviewRead,
    ReportEvaluate,
    RunCompare,
    RunInputsRead,
    RunRead,
    TraceRead,
    WeatherAssetsRead,
)
from .http_replay import HttpReplay
from .http_views import owned_run_view, project_view, run_view
from .product_sources import ProductSources
from .pv_preparation import PvPreparationService
from .pvgis_known_inputs import MODEL as KNOWN_PV_MODEL
from .pvgis_reference_service import PvgisRoofReferenceService
from .records import Actor, Project, Run
from .report_kernel import ReportService
from .retained_panels import display_document, project_panels
from .service_boundary import verified_actor
from .trace_window import TraceWindow
from .weather_service import WeatherService
from .weather_status import weather_status
from .workspace import Workspace


class _Evaluator(Protocol):
    def evaluate(
        self, actor: Actor, project_id: str, expected_revision: int, /, *, key: str
    ) -> Run: ...


@dataclass(frozen=True)
class RunServices:
    energy: EnergyService
    pv: PvPreparationService | None
    weather: WeatherService | None
    equipment: EquipmentService | None
    equipment_search: EquipmentService | None
    reports: ReportService | None
    pvgis_reference: PvgisRoofReferenceService | None
    direct_beam: DirectBeamService | None
    geometric_pv: GeometricPvService | None

    def model_versions(self) -> Object:
        models: Object = {**self.energy.kernel.models, "comparison": COMPARISON_MODEL}
        if self.energy.dc_kernel is not None or self.energy.plant_kernel is not None:
            models["capacity_reference"] = REFERENCE_CAPACITY
        for name, kernel in (
            ("dc_replay", self.energy.dc_kernel),
            ("plant_replay", self.energy.plant_kernel),
            ("plant_dc_replay", self.energy.plant_dc_kernel),
        ):
            if kernel is not None:
                models[name] = kernel.kind
        if self.reports is not None:
            models["report"] = self.reports.kernel.kind
        if self.direct_beam is not None:
            models["direct_beam_visibility"] = self.direct_beam.kernel.kind
        if self.geometric_pv is not None:
            models["geometric_pv_generation"] = self.geometric_pv.kernel.kind
        if self.pvgis_reference is not None:
            models["pvgis_roof_reference"] = self.pvgis_reference.kernel.kind
            models["pvgis_known_reference"] = KNOWN_PV_MODEL
        if self.equipment_search is not None:
            models["equipment_search"] = self.equipment_search.kernel.kind
            models["equipment_plant_search"] = "declared_plant_v1"
        return models

    def geometry_limits(self) -> Object:
        limits: Object = {}
        if self.direct_beam is not None:
            limits["direct_beam_visibility"] = (
                self.direct_beam.kernel.limits.model_dump(mode="json")
            )
        if self.geometric_pv is not None:
            geometry = self.geometric_pv.kernel
            limits["geometric_pv_generation"] = geometry.limits.model_dump(mode="json")
            if geometry.expanded_limits is not None:
                limits["geometric_pv_clear_flat_roof"] = (
                    geometry.expanded_limits.model_dump(mode="json")
                )
            if geometry.pitched_limits is not None:
                limits["geometric_pv_clear_pitched_roof"] = (
                    geometry.pitched_limits.model_dump(mode="json")
                )
        return limits

    def registry(
        self, workspace: Workspace, products: ProductSources | None
    ) -> ExecutionRegistry:
        """Check HTTP admission against the same kernels registered for background execution."""
        for service, message in (
            (self.energy, "HTTP and energy service must share the same authority"),
            (self.pv, "HTTP and PV preparation must share the same authority"),
            (self.weather, "HTTP and weather acquisition must share project authority"),
        ):
            if service is not None and (
                service.workspace is not workspace
                or service.kernel.workspace is not workspace
            ):
                raise InvalidInput(message)

        for source, message in (
            (
                self.equipment,
                "equipment qualification requires shared project and Woo authority",
            ),
            (
                self.equipment_search,
                "equipment search requires shared project and Woo authority",
            ),
            (self.reports, "reports require shared project and Woo authority"),
            (
                self.pvgis_reference,
                "PVGIS roof reference requires shared project and Woo authority",
            ),
            (
                self.direct_beam,
                "direct-beam visibility requires shared project and Woo authority",
            ),
            (
                self.geometric_pv,
                "geometric PV requires shared project and Woo authority",
            ),
        ):
            if source is not None and (
                source.workspace is not workspace
                or source.kernel.workspace is not workspace
                or products is None
            ):
                raise InvalidInput(message)
        return service_registry(
            self.energy,
            self.pv,
            self.weather,
            self.equipment,
            self.equipment_search,
            self.reports,
            self.pvgis_reference,
            self.direct_beam,
            self.geometric_pv,
        )


def _saved_run(project: Project, run: Run) -> Object:
    return {"schema_version": 1, "project": project_view(project), "run": run_view(run)}


def register_runs(
    app: FastAPI,
    services: RunServices,
    *,
    assets: Assets,
    replays: HttpReplay,
    max_page_size: int,
) -> None:
    workspace = services.energy.workspace

    @app.post("/runs/read")
    def run_read(body: RunRead, request: Request) -> Object:
        actor = verified_actor(request.scope)
        return owned_run_view(workspace, actor, workspace.run(actor, body.run_id))

    @app.post("/runs/inputs")
    def run_inputs(body: RunInputsRead, request: Request) -> Object:
        run = workspace.run(verified_actor(request.scope), body.run_id)
        if run.project_id != body.project_id:
            raise NotFound("run not found in this project")
        inputs = workspace.pinned_inputs(run.manifest)
        return {
            "schema_version": 1,
            "project_id": run.project_id,
            "run_id": run.id,
            "manifest_sha256": run.manifest_sha256,
            "inputs": display_document(inputs, project_panels(inputs), inputs=True),
        }

    @app.post("/runs/compare")
    def run_compare(body: RunCompare, request: Request) -> Object:
        return compare_energy_runs(
            workspace,
            verified_actor(request.scope),
            body.project_id,
            body.baseline_run_id,
            body.candidate_run_id,
        )

    @app.post("/runs/cancel")
    def cancel(body: RunRead, request: Request) -> Object:
        return run_view(
            workspace.cancel(verified_actor(request.scope, write=True), body.run_id)
        )

    @app.post("/runs/calculate")
    def calculate(body: EnergyCalculate, request: Request) -> Object:
        actor = verified_actor(request.scope, write=True)
        previous = replays.previous(actor, "runs/calculate", body)
        if previous is not None:
            return previous
        project, run = services.energy.calculate(
            actor,
            body.project_id,
            body.expected_revision,
            body.inputs,
            key=body.key,
            input_contract=body.input_contract,
        )
        return _saved_run(project, run)

    def evaluation(
        path: str, name: str, service: _Evaluator | None, label: str
    ) -> None:
        @app.post("/" + path, name=name)
        def enqueue(body: EnergyEvaluate, request: Request) -> Object:
            actor = verified_actor(request.scope, write=True)
            previous = replays.previous(actor, path, body)
            if previous is not None:
                return previous
            if service is None:
                raise VersionUnavailable(f"{label} is not configured")
            return run_view(
                service.evaluate(
                    actor, body.project_id, body.expected_revision, key=body.key
                )
            )

    evaluation("runs/energy", "evaluate", services.energy, "energy")
    evaluation("runs/pv", "prepare_pv", services.pv, "PV preparation")
    evaluation(
        "runs/direct-beam",
        "prepare_direct_beam",
        services.direct_beam,
        "direct-beam visibility",
    )
    evaluation(
        "runs/geometric-pv",
        "prepare_geometric_pv",
        services.geometric_pv,
        "geometric PV generation",
    )
    evaluation(
        "runs/pvgis-reference",
        "prepare_pvgis_reference",
        services.pvgis_reference,
        "PVGIS roof reference",
    )
    evaluation(
        "runs/equipment",
        "qualify_equipment",
        services.equipment,
        "equipment qualification",
    )

    @app.post("/runs/check-equipment")
    def check_current_equipment(body: EquipmentFind, request: Request) -> Object:
        actor = verified_actor(request.scope, write=True)
        previous = replays.previous(actor, "runs/check-equipment", body)
        if previous is not None:
            return previous
        if services.equipment is None:
            raise VersionUnavailable("equipment qualification is not configured")
        project, run = services.equipment.check(
            actor,
            body.project_id,
            body.expected_revision,
            body.inputs,
            key=body.key,
            input_contract=body.input_contract,
        )
        return _saved_run(project, run)

    @app.post("/runs/find-equipment")
    def find_current_equipment(body: EquipmentFind, request: Request) -> Object:
        actor = verified_actor(request.scope, write=True)
        previous = replays.previous(actor, "runs/find-equipment", body)
        if previous is not None:
            return previous
        if services.equipment_search is None:
            raise VersionUnavailable("equipment search is not configured")
        project, run = services.equipment_search.find(
            actor,
            body.project_id,
            body.expected_revision,
            body.inputs,
            key=body.key,
            input_contract=body.input_contract,
        )
        return _saved_run(project, run)

    evaluation(
        "runs/equipment-search",
        "equipment_find",
        services.equipment_search,
        "equipment search",
    )

    @app.post("/runs/report")
    def planning_report(body: ReportEvaluate, request: Request) -> Object:
        actor = verified_actor(request.scope, write=True)
        previous = replays.previous(actor, "runs/report", body)
        if previous is not None:
            return previous
        if services.reports is None:
            raise VersionUnavailable("planning reports are unavailable")
        return run_view(
            services.reports.evaluate(
                actor,
                body.project_id,
                body.expected_revision,
                body.options,
                key=body.key,
            )
        )

    @app.post("/equipment/candidates/read")
    def equipment_candidate(body: EquipmentCandidateRead, request: Request) -> Object:
        return EquipmentCandidateStore(workspace).read(
            verified_actor(request.scope), body.run_id, body.candidate_id
        )

    @app.post("/equipment/certificates/read")
    def equipment_certificates(body: CertificateRead, request: Request) -> Object:
        return CertificateEvidence(workspace).read(
            verified_actor(request.scope), body.run_id, body.candidate_id
        )

    @app.post("/runs/trace")
    def energy_trace(body: TraceRead, request: Request) -> Response:
        if body.offset is not None and body.page_size is not None:
            if body.page_size > max_page_size:
                raise InvalidInput("trace window exceeds deployment page limit")
            return JSONResponse(
                TraceWindow(workspace).page(
                    verified_actor(request.scope),
                    body.run_id,
                    offset=body.offset,
                    page_size=body.page_size,
                    unit_id=body.unit_id,
                )
            )
        run = workspace.run(verified_actor(request.scope), body.run_id)
        trace_hash = run.result.get("trace_sha256") if run.result else None
        if not isinstance(trace_hash, str):
            raise NotFound("trace not found")
        return Response(
            workspace.blobs.read(trace_hash),
            media_type="application/json",
            headers={
                "Content-Disposition": f'attachment; filename="{body.run_id}-energy-trace.json"'
            },
        )

    @app.post("/runs/weather")
    def acquire_weather(body: EnergyEvaluate, request: Request) -> Object:
        actor = verified_actor(request.scope, write=True)
        # Acquisition owns its revision-specific errors and has no Woo dependency.
        if services.weather is not None:
            return run_view(
                services.weather.evaluate(
                    actor, body.project_id, body.expected_revision, key=body.key
                )
            )
        # Disabling new acquisitions cannot invalidate an existing receipt.
        # Unavailable and foreign projects retain the same disabled response.
        try:
            receipt = replays.read(actor, "runs/weather", body)
        except NotFound as exc:
            raise VersionUnavailable("weather acquisition is not configured") from exc
        result = receipt.get("result")
        if isinstance(result, dict):
            return result
        raise VersionUnavailable("weather acquisition is not configured")

    @app.post("/runs/weather/status")
    def read_weather(body: RunRead, request: Request) -> Object:
        return weather_status(workspace, verified_actor(request.scope), body.run_id)

    @app.post("/weather/assets")
    def owned_weather(body: WeatherAssetsRead, request: Request) -> Object:
        if services.direct_beam is None and services.geometric_pv is None:
            raise VersionUnavailable(
                "retained-weather geometry services are not configured"
            )
        if body.page_size > max_page_size:
            raise InvalidInput("weather page exceeds deployment limit")
        return weather_assets(
            assets,
            verified_actor(request.scope),
            body.project_id,
            offset=body.offset,
            page_size=body.page_size,
        )

    @app.post("/weather/preview")
    def preview_weather(body: ProfilePreviewRead, request: Request) -> Object:
        selected = services.direct_beam or services.geometric_pv
        if selected is None:
            raise VersionUnavailable(
                "retained-weather geometry services are not configured"
            )
        if body.page_size > max_page_size:
            raise InvalidInput("weather page exceeds deployment limit")
        return weather_preview(
            assets,
            verified_actor(request.scope),
            body.project_id,
            body.asset_id,
            selected.kernel.weather_limits,
            offset=body.offset,
            page_size=body.page_size,
        )
