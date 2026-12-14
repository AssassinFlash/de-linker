"""Read an owned mutation result without repeating its work.

No writes, CSV parsing, new source capture, context compilation or numerical
execution occur here. Every mutation checks its owner and original command key.
"""

from __future__ import annotations

from typing import cast

from . import commands
from .access import active_actor, project_row
from .canonical import Object
from .direct_beam_job import DirectBeamKernel
from .energy_service import EnergyService
from .equipment_kernel import EquipmentKernel
from .equipment_search_kernel import EquipmentSearchKernel
from .errors import NotFound
from .geometric_pv_inputs import KIND as GEOMETRIC_PV_KIND
from .geometry_import import GeometryImport
from .handoffs import Handoffs
from .http_asset_intake import HttpAssetIntake
from .http_documents import (
    BatteryScenario,
    Command,
    CsvImport,
    EnergyCalculate,
    EnergyEvaluate,
    EquipmentFind,
    GeometryImportCommand,
    HandoffPrepare,
    ProjectCreate,
    ProjectDelete,
    ProjectRevise,
    ReportEvaluate,
    StandardProfile,
)
from .http_views import asset_view, owned_run_view, project_view
from .project_input_contracts import (
    create_command,
    require_input_contract,
    revise_command,
)
from .pv_preparation import PvReferenceKernel
from .pvgis_reference_kernel import PvgisRoofReferenceKernel
from .records import Actor
from .weather_kernel import WeatherKernel
from .workspace import Workspace


class HttpReplay:
    def __init__(
        self,
        workspace: Workspace,
        energy: EnergyService,
        intake: HttpAssetIntake,
        geometry_intake: GeometryImport,
        *,
        check_before_write: bool,
    ) -> None:
        self.workspace = workspace
        self.energy = energy
        self.intake = intake
        self.geometry_intake = geometry_intake
        self.check_before_write = check_before_write

    def previous(self, actor: Actor, path: str, body: Command) -> Object | None:
        # With a current Woo source, recover the owned receipt before checking
        # today's permissions. The HTTP body has already passed its command
        # model. Keep it typed so omitted legacy fields stay omitted.
        if not self.check_before_write:
            return None
        result = self.read(actor, path, body)
        return (
            cast(Object, result["result"]) if result["status"] == "replayed" else None
        )

    def read(self, actor: Actor, path: str, value: Object | Command) -> Object:
        if actor.kind == "team":
            raise NotFound("mutation receipt not found")
        result: Object | None
        if path == "projects/create":
            create = ProjectCreate.model_validate(value)
            command_scope = "create"
            receipt, command_sha256 = self.receipt(
                actor,
                command_scope,
                create.key,
                create_command(
                    create.title, create.inputs, input_contract=create.input_contract
                ),
            )
            if receipt is None:
                require_input_contract(None, create.inputs, create.input_contract)
            result = (
                None
                if receipt is None
                else project_view(
                    self.workspace.get(
                        actor,
                        commands.receipt_string(receipt, "project_id"),
                        revision=1,
                    )
                )
            )
        elif path == "projects/revise":
            revise = ProjectRevise.model_validate(value)
            command_scope = f"revise:{revise.project_id}"
            receipt, command_sha256 = self.receipt(
                actor,
                command_scope,
                revise.key,
                revise_command(
                    revise.expected_revision,
                    revise.inputs,
                    input_contract=revise.input_contract,
                ),
                project_id=revise.project_id,
            )
            if receipt is None:
                previous = self.workspace.get(actor, revise.project_id)
                if previous.revision == revise.expected_revision:
                    require_input_contract(
                        previous.inputs, revise.inputs, revise.input_contract
                    )
            result = (
                None
                if receipt is None
                else project_view(
                    self.workspace.get(
                        actor,
                        revise.project_id,
                        revision=commands.receipt_number(receipt, "revision"),
                    )
                )
            )
        elif path in ("runs/calculate", "runs/find-equipment", "runs/check-equipment"):
            current = (
                EnergyCalculate.model_validate(value)
                if path == "runs/calculate"
                else EquipmentFind.model_validate(value)
            )
            command_scope = f"{path.removeprefix('runs/')}:{current.project_id}"
            receipt, command_sha256 = self.receipt(
                actor,
                command_scope,
                current.key,
                revise_command(
                    current.expected_revision,
                    current.inputs,
                    input_contract=current.input_contract,
                ),
                project_id=current.project_id,
            )
            result = None
            if receipt is not None:
                run = self.workspace.run(
                    actor, commands.receipt_string(receipt, "run_id")
                )
                result = {
                    "schema_version": 1,
                    "project": project_view(
                        self.workspace.get(
                            actor, current.project_id, revision=run.revision
                        )
                    ),
                    "run": owned_run_view(self.workspace, actor, run),
                }
        elif path == "projects/delete":
            delete = ProjectDelete.model_validate(value)
            command_scope = f"delete:{delete.project_id}"
            # Unlike revise, a delete retry must read its receipt without
            # requiring the project: the first attempt removed it. Existence
            # is only checked for the first command, mirroring Workspace.delete.
            command: Object = {"expected_revision": delete.expected_revision}
            command_sha256 = commands.command_hash(command, delete.key)
            with self.workspace.database.read() as connection:
                active_actor(connection, actor)
                receipt = commands.replay(
                    connection,
                    self.workspace.blobs,
                    actor,
                    command_scope,
                    delete.key,
                    command_sha256,
                )
                if receipt is None:
                    project_row(connection, actor, delete.project_id, write=True)
            result = (
                None
                if receipt is None
                else {
                    "project_id": delete.project_id,
                    "revision": commands.receipt_number(receipt, "revision"),
                    "deleted": True,
                }
            )
        elif path == "handoffs/prepare":
            handoff = HandoffPrepare.model_validate(value)
            command_scope = f"handoff:{handoff.project_id}"
            receipt, command_sha256 = self.receipt(
                actor,
                command_scope,
                handoff.key,
                {
                    "expected_revision": handoff.expected_revision,
                    "report_run_id": handoff.report_run_id,
                },
                project_id=handoff.project_id,
            )
            result = (
                None
                if receipt is None
                else Handoffs(self.workspace).read(
                    actor, commands.receipt_string(receipt, "handoff_id")
                )
            )
        elif path == "runs/report":
            report = ReportEvaluate.model_validate(value)
            command_scope = f"evaluate:{report.project_id}"
            receipt, command_sha256 = self.receipt(
                actor,
                command_scope,
                report.key,
                {
                    "expected_revision": report.expected_revision,
                    "intent": report.options.intent(),
                },
                project_id=report.project_id,
            )
            result = (
                None
                if receipt is None
                else owned_run_view(
                    self.workspace,
                    actor,
                    self.workspace.run(
                        actor, commands.receipt_string(receipt, "run_id")
                    ),
                )
            )
        elif path in (
            "runs/energy",
            "runs/pv",
            "runs/pvgis-reference",
            "runs/direct-beam",
            "runs/geometric-pv",
            "runs/weather",
            "runs/equipment",
            "runs/equipment-search",
        ):
            evaluate = EnergyEvaluate.model_validate(value)
            command_scope = f"evaluate:{evaluate.project_id}"
            receipt, command_sha256 = self.receipt(
                actor,
                command_scope,
                evaluate.key,
                {
                    "expected_revision": evaluate.expected_revision,
                    "intent": {
                        "kind": self.energy.kind_for(
                            actor, evaluate.project_id, evaluate.expected_revision
                        )
                        if path == "runs/energy"
                        else PvReferenceKernel.kind
                        if path == "runs/pv"
                        else PvgisRoofReferenceKernel.kind
                        if path == "runs/pvgis-reference"
                        else DirectBeamKernel.kind
                        if path == "runs/direct-beam"
                        else GEOMETRIC_PV_KIND
                        if path == "runs/geometric-pv"
                        else EquipmentKernel.kind
                        if path == "runs/equipment"
                        else EquipmentSearchKernel.kind
                        if path == "runs/equipment-search"
                        else WeatherKernel.kind
                    },
                },
                project_id=evaluate.project_id,
            )
            result = (
                None
                if receipt is None
                else owned_run_view(
                    self.workspace,
                    actor,
                    self.workspace.run(
                        actor, commands.receipt_string(receipt, "run_id")
                    ),
                )
            )
        elif path == "profiles/csv":
            csv = CsvImport.model_validate(value)
            command_scope = f"asset:{csv.project_id}"
            command = self.intake.csv_command(actor, csv)
            command_sha256 = commands.command_hash(command, csv.key)
            asset = self.intake.assets.receipt(actor, csv.project_id, csv.key, command)
            result = None if asset is None else asset_view(asset)
        elif path == "profiles/standard":
            standard = StandardProfile.model_validate(value)
            command_scope = f"asset:{standard.project_id}"
            command = self.intake.standard_command(standard)
            command_sha256 = commands.command_hash(command, standard.key)
            asset = self.intake.assets.receipt(
                actor, standard.project_id, standard.key, command
            )
            result = None if asset is None else asset_view(asset)
        elif path == "geometry/import":
            geometry = GeometryImportCommand.model_validate(value)
            self.intake.assets.check_write(actor, geometry.project_id)
            content = self.geometry_intake.decode(geometry.content_base64)
            command_scope = f"asset:{geometry.project_id}"
            command = self.geometry_intake.command(content, geometry.options)
            command_sha256 = commands.command_hash(command, geometry.key)
            asset = self.geometry_intake.previous(
                actor, geometry.project_id, content, geometry.options, key=geometry.key
            )
            result = None if asset is None else asset_view(asset)
        elif path == "battery/scenario":
            battery = BatteryScenario.model_validate(value)
            command_scope = f"asset:{battery.project_id}"
            command = self.intake.battery_command(battery)
            command_sha256 = commands.command_hash(command, battery.key)
            asset = self.intake.assets.receipt(
                actor, battery.project_id, battery.key, command
            )
            result = None if asset is None else asset_view(asset)
        else:
            raise NotFound("mutation receipt not found")
        reply: Object = {
            "schema_version": 1,
            "status": "absent" if result is None else "replayed",
            "command_scope": command_scope,
            "command_sha256": command_sha256,
        }
        if result is not None:
            reply["result"] = result
        return reply

    def receipt(
        self,
        actor: Actor,
        scope: str,
        key: str,
        command: Object,
        *,
        project_id: str | None = None,
    ) -> tuple[Object | None, str]:
        command_sha256 = commands.command_hash(command, key)
        with self.workspace.database.read() as connection:
            active_actor(connection, actor)
            if project_id is not None:
                project_row(connection, actor, project_id, write=True)
            receipt = commands.replay(
                connection,
                self.workspace.blobs,
                actor,
                scope,
                key,
                command_sha256,
            )
            return receipt, command_sha256
