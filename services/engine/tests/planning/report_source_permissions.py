"""Report publication assertions on the real series I–V worker's frozen result."""

from dataclasses import replace
from typing import Any

import pytest

from linker_engine.pdf import render
from linker_engine.planning import report_kernel
from linker_engine.planning.assets import Asset, Assets
from linker_engine.planning.energy_service import EnergyService
from linker_engine.planning.errors import ProductEvidenceChanged, VersionUnavailable
from linker_engine.planning.records import Actor, Run
from linker_engine.planning.report_inputs import ComparisonSelection, ReportOptions
from linker_engine.planning.report_kernel import ReportService
from linker_engine.planning.worker import Worker
from linker_engine.publication import Publication

from .conftest import FixtureObject, json_object


def verify_series_report_permissions(
    reports: ReportService,
    worker: Worker,
    owner: Actor,
    run: Run,
    asset: Asset,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    workspace = reports.workspace
    options = ReportOptions(
        locale="en",
        pv_run_id=run.id,
        energy_run_id=None,
        equipment_run_id=None,
        logo=None,
    )
    original = Publication.read
    withdrawn = True

    def current(publication: Publication) -> FixtureObject:
        value = original(publication)
        if withdrawn:
            value["products"] = [
                row for row in value["products"] if row["product_id"] != 4107
            ]
        return value

    def request(key: str) -> Run:
        return reports.evaluate(owner, run.project_id, run.revision, options, key=key)

    # A valid asset cannot supply a different run's equipment binding.
    with monkeypatch.context() as mismatch:
        saved = json_object(run.result)
        pinned = {**saved["pinned_assets"], "woo.equipment_inputs": "b" * 64}
        other = replace(run, result={**saved, "pinned_assets": pinned})
        mismatch.setattr(workspace, "run", lambda actor, identity: other)
        with pytest.raises(VersionUnavailable, match="equipment proof differs"):
            request("series-pv-other-equipment")

    with monkeypatch.context() as permissions:
        permissions.setattr(Publication, "read", current)
        with pytest.raises(ProductEvidenceChanged):
            reports.kernel.products.check_profile(asset.metadata)
        with pytest.raises(ProductEvidenceChanged):
            request("series-pv-withdrawn")
        withdrawn = False
        queued = request("series-pv-permitted")
        frozen = json_object(
            workspace.blobs.object(
                json_object(queued.manifest)["context"]["assets"]["report.source"]
            )
        )
        proof = json_object(asset.metadata)["dependencies"]["woo.equipment_inputs"]
        assert proof in frozen["woo_bases"].values()
        assert frozen["equipment"] is None
        assert worker.run_once()
        completed = workspace.run(owner, queued.id)
        assert completed.state == "succeeded", completed.error
        pdf = json_object(completed.result)["prepared_asset"]["id"]

        def withdraw_while_rendering(*args: Any, **kwargs: Any) -> bytes:
            nonlocal withdrawn
            content = render(*args, **kwargs)
            withdrawn = True
            return content

        permissions.setattr(report_kernel, "render", withdraw_while_rendering)
        pending = request("series-pv-race")
        assert worker.run_once() and withdrawn
        failed = workspace.run(owner, pending.id)
        assert failed.state == "failed" and failed.result is None
        assert json_object(failed.error)["code"] == "product_evidence_changed"
        assert (
            Assets(workspace).content(owner, run.project_id, pdf).startswith(b"%PDF-")
        )


def verify_historical_series_permissions(
    energy: EnergyService,
    reports: ReportService,
    worker: Worker,
    owner: Actor,
    run: Run,
    asset: Asset,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    workspace = reports.workspace
    project = workspace.get(owner, run.project_id)
    contract = "project_panel_parameters_v1"
    alternative = workspace.revise(
        owner,
        project.id,
        project.revision,
        project.inputs,
        key="same-design",
        input_contract=contract,
    )
    candidate = energy.evaluate(
        owner, project.id, alternative.revision, key="series-comparison"
    )
    assert worker.run_once()
    assert workspace.run(owner, candidate.id).state == "succeeded"
    # The current draft has neither the original roof nor its inverter.
    head = workspace.revise(
        owner,
        project.id,
        alternative.revision,
        {},
        key="clear-series",
        input_contract=contract,
    )
    options = ReportOptions(
        locale="en",
        pv_run_id=None,
        energy_run_id=None,
        equipment_run_id=None,
        logo=None,
        comparison=ComparisonSelection(
            baseline_run_id=run.id, candidate_run_id=candidate.id
        ),
    )

    def request(key: str) -> Run:
        return reports.evaluate(owner, head.id, head.revision, options, key=key)

    queued = request("series-historical")
    frozen = json_object(
        workspace.blobs.object(
            json_object(queued.manifest)["context"]["assets"]["report.source"]
        )
    )
    proof = json_object(asset.metadata)["dependencies"]["woo.equipment_inputs"]
    assert proof in frozen["woo_bases"].values() and frozen["equipment"] is None
    assert len(frozen["geometric_pv_references"]) == 1
    roles = frozen["geometric_pv_references"][0]["used_by"]
    assert [s["run_id"] for s in roles] == [run.id, candidate.id]
    original = Publication.read

    def withdrawn(publication: Publication) -> FixtureObject:
        value = original(publication)
        value["products"] = [
            row for row in value["products"] if row["product_id"] != 4107
        ]
        return value

    with monkeypatch.context() as permissions:
        permissions.setattr(Publication, "read", withdrawn)
        with pytest.raises(ProductEvidenceChanged):
            request("series-historical-withdrawn")
        assert worker.run_once()
        failed = workspace.run(owner, queued.id)
        assert failed.state == "failed" and failed.result is None
        assert json_object(failed.error)["code"] == "product_evidence_changed"
