"""Assemble owned report sections, then confirm current permission for every distinct proof."""

from __future__ import annotations

from datetime import UTC, datetime
from typing import cast

from .canonical import Json, Object
from .comparison_capacity import is_known
from .energy_comparison import resolve_energy_comparison
from .energy_inputs import storage_only_project
from .errors import (
    InvalidInput,
    ProductEvidenceChanged,
    ReportSourceExportRequired,
    VersionUnavailable,
)
from .geometry_documents import GeometryDocument
from .installation_inputs import InstallationInputs
from .installation_takeoff import product_basis, route_takeoff
from .partial_equipment import partial_equipment
from .product_sources import ProductSources
from .records import Actor, Project
from .report_analysis_sources import (
    bind_comparison,
    selected_beam,
    selected_energy,
    selected_pv,
)
from .report_equipment_sources import (
    certificate_fields,
    selected_equipment,
    verify_wiring,
)
from .report_inputs import ReportOptions
from .report_overview import replay_months
from .report_profile_sources import ReportProfiles
from .report_pv_components import saved_roof_components
from .report_run_inputs import ReportInputsChanged as ReportInputsChanged
from .report_run_inputs import ReportRuns
from .report_run_inputs import ReportWiringCheckRequired as ReportWiringCheckRequired
from .workspace import Workspace


def renew_module_permission(previous: Object, current: Object) -> Object:
    """Renew permission only when every frozen module fact and citation matches."""
    if previous.get("kind") == "project_panel_parameters" and current == previous:
        return previous
    if previous.get("schema_version") != 1 or not isinstance(
        previous.get("module"), dict
    ):
        raise VersionUnavailable("frozen Woo module proof is missing")
    if previous["module"] != current.get("module"):
        raise ProductEvidenceChanged("the frozen Woo module facts have changed")
    return current


def _declared_panels(inputs: Object, components: Object | None) -> Object | None:
    if (
        isinstance(components, dict) and components.get("status") == "available"
    ) or storage_only_project(inputs):
        return None
    setup = inputs.get("pvgis_reference_setup", inputs.get("pvgis_reference"))
    details = inputs.get("known_panel_details")
    if not is_known(setup) or not isinstance(details, dict):
        return None
    count, power = details.get("count"), details.get("power_w")
    if count is not None and (type(count) is not int or count <= 0):
        raise InvalidInput("the declared panel count must be a positive whole number")
    if power is not None and (
        type(power) not in (int, float) or cast(float, power) <= 0
    ):
        raise InvalidInput("the declared panel power must be positive")
    return (
        {"count": count, "stc_power_w": power}
        if count is not None or power is not None
        else None
    )


def _project_fields(runs: ReportRuns, components: Object | None) -> Object:
    """A historical comparison owns both designs. A later draft owns neither."""
    fields: Object = {"brief": None, "equipment_selection": None}
    if runs.comparison_only:
        return fields
    inputs = runs.project.inputs
    fields["brief"] = inputs.get("brief")
    for field in ("inquiry_quantities", "existing_system"):
        if field in inputs:
            fields[field] = inputs[field]
    declared = _declared_panels(runs.declared_inputs, components)
    if declared is not None:
        fields["declared_pv_panels"] = declared
    if runs.retained_comparison is not None:
        fields["retained_inverter"] = runs.retained_comparison
    else:
        fields["equipment_selection"] = inputs.get("equipment_selection")
        if "equipment_plant" in inputs:
            fields["equipment_plant"] = inputs["equipment_plant"]
    return fields


def _installation(
    runs: ReportRuns, products: ProductSources, assessment: Object | None
) -> Object | None:
    if not runs.options.include_installation:
        return None
    workspace, project, bases = runs.workspace, runs.project, runs.bases
    plan = InstallationInputs.read(project.inputs.get("installation"))
    from .installation_conductor_comparison import has_conductor_comparison
    from .installation_terminals import has_terminal_feature

    ports = {
        (device.id, port.id): port for device in plan.instances for port in device.ports
    }
    terminals = has_terminal_feature(plan)
    has_terminal_circuit = terminals and any(
        circuit.kind == "control"
        and "communication_use" in circuit.model_fields_set
        or any(
            ports[(endpoint.instance_id, endpoint.port_id)].terminal_binding is not None
            for endpoint in (circuit.start, circuit.end)
        )
        for circuit in plan.circuits
    )
    if (
        not plan.cable_runs
        and "pv_string_links" not in plan.model_fields_set
        and project.inputs.get("pv_plant_string_plan") is None
        and not has_terminal_circuit
        and not plan.materials
    ):
        raise InvalidInput("select at least one physical cable for the routing report")

    basis = product_basis(
        plan,
        products.equipment_basis(include_cables=True),
        allow_stale=terminals or has_conductor_comparison(plan),
    )
    installation = route_takeoff(project.inputs, basis)
    geometry = GeometryDocument.read(project.inputs.get("geometry"))
    mounting_sources = {
        source_id
        for item in plan.materials
        if item.mounting_quantity_basis is not None
        for source_id in (
            item.mounting_quantity_basis.array.source_id,
            item.mounting_quantity_basis.roof.source_id,
        )
    }
    exportable_sources = {
        s.id for s in geometry.sources if s.permissions.export == "permitted"
    }
    if not mounting_sources.issubset(exportable_sources):
        raise ReportSourceExportRequired(
            "mounting layout source export permission is unconfirmed"
        )
    instance_sources = {instance.source_id for instance in plan.instances}
    if any(
        s.id in instance_sources and s.permissions.export != "permitted"
        for s in geometry.sources
    ):
        raise ReportSourceExportRequired(
            "installation instance source export permission is unconfirmed"
        )
    if any(
        "source_export_unconfirmed" in cast(list[str], cable["reasons"])
        for cable in cast(list[Object], installation["cables"])
    ):
        raise ReportSourceExportRequired(
            "installation source export permission is unconfirmed"
        )
    bases["installation"] = workspace.blobs.put_object(basis)
    if isinstance(assessment, dict):
        counts: dict[tuple[int, str], int] = {}
        for instance in plan.instances:
            if instance.product_id is not None:
                assert instance.product_revision is not None
                product_identity = (instance.product_id, instance.product_revision)
                counts[product_identity] = counts.get(product_identity, 0) + 1
        selected = cast(list[Object], assessment["selected_products"])
        bom = cast(list[Object], assessment["provisional_bill_of_materials"])
        if any(
            len(products_for_id := [p for p in selected if p.get("product_id") == pid])
            != 1
            or products_for_id[0].get("product_revision") != revision
            or len(lines := [p for p in bom if p.get("product_id") == pid]) != 1
            or type(lines[0].get("quantity")) is not int
            or quantity > cast(int, lines[0]["quantity"])
            for (pid, revision), quantity in counts.items()
        ):
            raise ReportInputsChanged(
                "installation instances differ from the selected equipment assessment scope"
            )

    return installation


def _dependencies(
    runs: ReportRuns,
    products: ProductSources,
    profiles: ReportProfiles,
    component_list: Object | None,
    direct_beam: Object | None,
) -> tuple[Object, Object]:
    workspace, project, bases, sources = (
        runs.workspace,
        runs.project,
        runs.bases,
        runs.sources,
    )
    historical_bases = {
        name: sha for name, sha in bases.items() if name.startswith("energy.")
    }
    # Comparison bindings have already been checked against each side's
    # original inputs. Preserve their exact proofs for live confirmation, even
    # when the editable project now has a third roof or no panels at all.
    active = {
        name: sha
        for name, sha in historical_bases.items()
        if not name.startswith("energy.comparison.")
    }
    if active:
        current_module = (
            workspace.blobs.object(cast(str, bases["pv"]))
            if "pv" in bases
            else products.roof_basis(project.inputs)
        )
        for name, sha in active.items():
            current = renew_module_permission(
                workspace.blobs.object(cast(str, sha)), current_module
            )
            bases[name] = workspace.blobs.put_object(current)
    bases.update(profiles.equipment_bases())
    dependencies: Object = {f"woo.{name}": sha for name, sha in bases.items()}
    dependencies.update(
        {f"historical_woo.{name}": sha for name, sha in historical_bases.items()}
    )
    for index, item in enumerate(cast(list[Object], sources)):
        dependencies[f"run.{index}.manifest"] = item["manifest_sha256"]
        dependencies[f"run.{index}.result"] = item["result_sha256"]
    if component_list is not None and component_list.get("status") == "available":
        for name, sha in cast(Object, component_list["dependencies"]).items():
            dependencies[f"pv_components.{name}"] = sha
    dependencies.update(profiles.dependencies())
    if direct_beam is not None:
        for name, sha in cast(Object, direct_beam["dependencies"]).items():
            dependencies[f"direct_beam.{name}"] = sha
    return dependencies, historical_bases


def report_sources(
    workspace: Workspace,
    products: ProductSources,
    actor: Actor,
    project: Project,
    options: ReportOptions,
) -> Object:
    runs = ReportRuns(workspace, actor, project, options)
    project = runs.project
    bases, sources = runs.bases, runs.sources
    profiles = ReportProfiles(workspace)
    equipment = selected_equipment(runs)
    energy, scenario, component_list = selected_energy(runs, equipment, profiles)
    pv: Object | None = None
    if options.pv_run_id is not None:
        pv, component_list = selected_pv(runs, profiles, scenario, options.pv_run_id)
    comparison: Object | None = None
    if options.comparison is not None:
        comparison, sides = resolve_energy_comparison(
            workspace,
            actor,
            project.id,
            options.comparison.baseline_run_id,
            options.comparison.candidate_run_id,
        )
        bind_comparison(runs, profiles, sides)
    direct_beam, component_list = selected_beam(runs, component_list)
    verify_wiring(runs, equipment)
    assessment, candidate = equipment.assessment, equipment.candidate
    installation = _installation(runs, products, assessment)
    customer_selection = (
        partial_equipment(project.inputs, products)
        if assessment is None
        and not runs.comparison_only
        and runs.retained_comparison is None
        else None
    )
    if customer_selection:
        bases["customer_equipment"] = workspace.blobs.put_object(customer_selection[1])
    brief = project.inputs.get("brief")
    if (
        not sources
        and not customer_selection
        and installation is None
        and not (isinstance(brief, dict) and brief.get("system_scope"))
    ):
        raise InvalidInput(
            "choose a project direction or a completed analysis for the report"
        )
    if isinstance(assessment, dict) and isinstance(
        assessment.get("pv_electrical"), dict
    ):
        equipment_basis = workspace.blobs.object(cast(str, bases["equipment"]))
        electrical_proof = equipment_basis.get("pv_module_inputs")
        if not isinstance(electrical_proof, dict):
            raise VersionUnavailable(
                "the wiring report has no frozen PV reference proof"
            )
        # Handoffs aggregate the top-level Woo bases. Keep the reference
        # separately addressable so later withdrawal checks retain it too.
        bases["equipment_pv"] = workspace.blobs.put_object(electrical_proof)
        if component_list is None:
            component_list = saved_roof_components(
                project.inputs.get("geometry"),
                electrical_proof,
                workspace.blobs,
                project.revision,
            )
    layout = project.inputs.get("geometry")
    if (
        component_list is None
        and isinstance(candidate, dict)
        and comparison is None
        and not storage_only_project(project.inputs)
        and not is_known(
            project.inputs.get(
                "pvgis_reference_setup", project.inputs.get("pvgis_reference")
            )
        )
        and isinstance(layout, dict)
        and layout.get("arrays")
    ):
        component_list = saved_roof_components(
            layout,
            lambda: products.roof_basis(project.inputs),
            workspace.blobs,
            project.revision,
        )
        component_dependencies = component_list.get("dependencies")
        if (
            isinstance(component_dependencies, dict)
            and "woo_module" in component_dependencies
        ):
            bases["equipment_pv"] = component_dependencies["woo_module"]
    dependencies, historical_bases = _dependencies(
        runs, products, profiles, component_list, direct_beam
    )
    certificate_details = certificate_fields(runs, equipment)
    peak_comparison, self_use_comparison = (
        equipment.peak_comparison,
        equipment.self_use_comparison,
    )
    source: Object = {
        "schema_version": 1,
        "project_id": project.id,
        "revision": project.revision,
        "input_sha256": project.input_sha256,
        "title": project.title,
        **_project_fields(runs, component_list),
        **certificate_details,
        "candidate": candidate,
        **({"peak_comparison": peak_comparison} if peak_comparison is not None else {}),
        **(
            {"self_use_comparison": self_use_comparison}
            if self_use_comparison is not None
            else {}
        ),
        "equipment": assessment,
        **(
            {"customer_equipment": cast(list[Json], customer_selection[0])}
            if customer_selection
            else {}
        ),
        "installation": installation,
        "energy": energy,
        "energy_scenario": scenario.model_dump(mode="json")
        if scenario is not None
        else None,
        "energy_equipment": energy.get("equipment_binding") if energy else None,
        "pv_components": component_list,
        "pv": pv,
        **({"direct_beam": direct_beam} if direct_beam is not None else {}),
        **profiles.fields(),
        "source_runs": sources,
        "woo_bases": bases,
        "historical_woo_bases": historical_bases,
        "generated_at": datetime.fromtimestamp(workspace.clock(), UTC).isoformat(),
        "locale": options.locale,
        "source_labels": list(dict.fromkeys(runs.labels)),
        "dependencies": dependencies,
    }
    if energy and isinstance(energy.get("trace_sha256"), str):
        source["monthly_energy"] = replay_months(
            workspace.blobs.object(str(energy["trace_sha256"]))
        )
    elif energy is None:
        monthly = profiles.monthly(equipment.source_run)
        if monthly is not None:
            source["monthly_energy"] = monthly

    if comparison is not None:
        source["comparison"] = comparison
        dependencies["energy_comparison"] = workspace.blobs.put_object(comparison)
    if installation is not None:
        dependencies["installation_model"] = workspace.blobs.put_object(installation)
    # All owned artifacts above remain frozen source facts. Confirm each
    # distinct Woo proof once here, before admission can publish a run. An
    # eager check per profile/consumer would repeat the same live publication
    # reads; the durable worker independently confirms before and after use.
    confirm_report_sources(workspace, products, source)
    return source


def confirm_report_sources(
    workspace: Workspace, products: ProductSources, source: Object
) -> None:
    bases = source.get("woo_bases")
    if not isinstance(bases, dict):
        raise VersionUnavailable("report source permission proofs are missing")
    distinct: dict[str, bool] = {}
    for name, sha in bases.items():
        if not isinstance(sha, str):
            raise VersionUnavailable("report source permission proof is invalid")
        distinct[sha] = distinct.get(sha, False) or (
            not name.startswith(("comparison_equipment.", "pv_equipment."))
            and name
            not in {
                "equipment",
                "energy_equipment",
                "installation",
            }
        )
    products.confirm_bases(
        [
            (workspace.blobs.object(sha), require_reference)
            for sha, require_reference in distinct.items()
        ]
    )
