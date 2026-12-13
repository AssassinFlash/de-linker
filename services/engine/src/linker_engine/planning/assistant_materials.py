"""Verify archived materials and roof counts without issuing new product permission."""

from __future__ import annotations

from typing import cast

from .assistant_calculation_sources import matches_run_inputs
from .canonical import Json, Object, digest, encode
from .certificate_information import report_source_with_information
from .errors import InvalidInput
from .project_materials import material_quantity, mounting_quantity_explanation
from .records import Run
from .workspace import Workspace

_MATERIAL_HANDLING = frozenset(
    {
        "customer_equipment_pending",
        "customer_equipment_retained",
        "customer_supplied_required",
        "existing_system_declared",
        "installation_requirement",
        "manufacturer_included",
        "pending_battery_selection",
        "pv_reference",
        "pv_declared",
        "site_engineering_required",
        "woo_product",
    }
)


def _roof_panel_count(lines: list[Object]) -> int | None:
    if not lines or any(row.get("scope") == "dc_group" for row in lines):
        return None
    quantities = [row.get("quantity") for row in lines]
    if not all(type(n) is int and n >= 0 for n in quantities):
        return None
    return sum(cast(list[int], quantities))


def _issued_reference_groups(workspace: Workspace, source: Object) -> Object:
    references = source.get("pvlib_references")
    inputs_sha = source.get("input_sha256")
    if not isinstance(references, list) or not isinstance(inputs_sha, str):
        return {}
    geometry = workspace.blobs.object(inputs_sha).get("geometry")
    if not isinstance(geometry, dict):
        return {}
    geometry_sha = digest(encode(geometry))
    arrays = cast(list[Object], geometry["arrays"])
    modules = {
        row["id"]: row.get("stc_power_w")
        for row in cast(list[Object], geometry["module_specs"])
        if isinstance(row.get("id"), str)
    }
    layout = {str(row["id"]): row["module_spec_id"] for row in arrays}
    quantities: dict[str, int] = {}
    for reference in references:
        if not isinstance(reference, dict) or reference.get("converter_id") is not None:
            continue
        proof = reference.get("dependencies")
        if not isinstance(proof, dict) or proof.get("geometry") != geometry_sha:
            continue
        rows = reference.get("arrays")
        if not isinstance(rows, list):
            return {}
        recorded = {}
        for row in rows:
            if not isinstance(row, dict):
                return {}
            key, module, count = (
                row.get("id"),
                row.get("module_spec_id"),
                row.get("module_count"),
            )
            if (
                not isinstance(key, str)
                or key not in layout
                or module != layout[key]
                or type(count) is not int
                or count < 0
                or key in recorded
            ):
                return {}
            recorded[key] = count
        if recorded.keys() != layout.keys() or (quantities and quantities != recorded):
            return {}
        quantities = recorded
    if not quantities:
        return {}
    by_module: dict[str, int] = {}
    for key, count in quantities.items():
        module = str(layout[key])
        by_module[module] = by_module.get(module, 0) + count
    groups: list[Json] = []
    for module, count in by_module.items():
        power = modules.get(module)
        groups.append(
            {
                "quantity": count,
                "stc_power_w": power
                if type(power) in (int, float) and cast(float, power) > 0
                else None,
                "rating_basis": "planning_assumption",
            }
        )
    return {
        "saved_roof_panel_groups": groups,
        "saved_roof_layout_revision": source["revision"],
    }


def _roof_groups(workspace: Workspace, source: Object) -> Object:
    components = source.get("pv_components")
    if (
        isinstance(components, dict)
        and components.get("status") == "unavailable"
        and components.get("reason") == "declared_reference_module"
    ):
        return _issued_reference_groups(workspace, source)
    if (
        not isinstance(components, dict)
        or components.get("status") != "available"
        or components.get("scope") == "dc_group"
    ):
        return {}
    rows = components.get("components")
    if not isinstance(rows, list) or not rows:
        return {}
    groups: list[Json] = []
    for row in rows:
        if not isinstance(row, dict):
            return {}
        count, power = row.get("quantity"), row.get("stc_power_w")
        groups.append(
            {
                "quantity": count if type(count) is int and count >= 0 else None,
                "stc_power_w": power
                if isinstance(power, (int, float))
                and not isinstance(power, bool)
                and power > 0
                else None,
            }
        )
    return {
        "saved_roof_panel_groups": groups,
        "saved_roof_layout_revision": components.get("layout_revision"),
    }


def _archived_roof_groups(
    workspace: Workspace, run: Run, source: Object | None
) -> Object:
    if run.result is None:
        return {}
    context = run.manifest.get("context")
    pinned = context.get("assets") if isinstance(context, dict) else None
    dependencies = run.result.get("dependencies")
    if not isinstance(pinned, dict) or not isinstance(dependencies, dict):
        return {}
    sha = pinned.get("report.source")
    if not isinstance(sha, str) or sha != dependencies.get("report_source"):
        return {}
    if source is None:
        source = workspace.blobs.object(sha)
    if not matches_run_inputs(source, run):
        return {}
    return _roof_groups(workspace, source)


def _report_materials(
    workspace: Workspace, run: Run, result: Object, source: Object | None = None
) -> tuple[Object | None, Object]:
    """Expose one verified materials projection without duplicating its rows."""
    materials_sha = result.get("materials_sha256")
    if materials_sha is None:
        roof = _archived_roof_groups(workspace, run, source)
        return None, {
            **roof,
            "saved_roof_panel_count": _roof_panel_count(
                cast(list[Object], roof.get("saved_roof_panel_groups", []))
            ),
        }
    if (
        not isinstance(materials_sha, str)
        or len(materials_sha) != 64
        or any(character not in "0123456789abcdef" for character in materials_sha)
    ):
        raise InvalidInput("saved report materials identity is invalid")
    dependencies = result.get("dependencies")
    if (
        not isinstance(dependencies, dict)
        or dependencies.get("materials_model") != materials_sha
    ):
        raise InvalidInput("saved report materials dependency differs")
    manifest_context = run.manifest.get("context")
    models = (
        manifest_context.get("models") if isinstance(manifest_context, dict) else None
    )
    model = models.get("materials") if isinstance(models, dict) else None
    if not isinstance(model, str) or not model:
        raise InvalidInput("saved report materials model is missing")
    pinned = (
        manifest_context.get("assets") if isinstance(manifest_context, dict) else None
    )
    if (
        not isinstance(pinned, dict)
        or not isinstance(pinned.get("report.source"), str)
        or dependencies.get("report_source") != pinned["report.source"]
    ):
        raise InvalidInput("saved materials differ from the frozen report source")
    if source is None:
        source = report_source_with_information(workspace.blobs, dependencies)
    source_dependencies = source.get("dependencies")
    if (
        not matches_run_inputs(source, run)
        or not isinstance(source_dependencies, dict)
        or source_dependencies.get("materials_model") != materials_sha
    ):
        raise InvalidInput("saved report materials source differs from selected result")
    stored = source.get("materials")
    frozen = workspace.blobs.object(materials_sha)
    if (
        not isinstance(stored, dict)
        or stored != frozen
        or type(frozen.get("schema_version")) is not int
        or frozen.get("schema_version") != 3
        or frozen.get("kind") != model
        or frozen.get("installation_status") != "not_assessed"
        or not matches_run_inputs(frozen, run)
    ):
        raise InvalidInput("saved report materials projection is inconsistent")
    raw_lines = frozen.get("lines")
    if not isinstance(raw_lines, list):
        raise InvalidInput("saved report materials lines are missing")
    handling_counts: dict[str, int] = {}
    unresolved = 0
    for line in raw_lines:
        if not isinstance(line, dict):
            raise InvalidInput("saved report materials line is invalid")
        raw_handling = line.get("handling")
        if (
            not isinstance(line.get("id"), str)
            or not isinstance(raw_handling, str)
            or raw_handling not in _MATERIAL_HANDLING
        ):
            raise InvalidInput("saved report materials line is invalid")
        quantity = line.get("quantity")
        if quantity is not None:
            if (
                isinstance(quantity, bool)
                or not isinstance(quantity, (int, float))
                or quantity < 0
            ):
                raise InvalidInput("saved report materials quantity is invalid")
        handling = raw_handling
        handling_counts[handling] = handling_counts.get(handling, 0) + 1
        if quantity is None:
            unresolved += 1
    declaration = next(
        (
            line
            for line in raw_lines
            if isinstance(line, dict) and line.get("handling") == "pv_declared"
        ),
        None,
    )
    roof = _roof_groups(workspace, source)
    counted_materials = [
        row
        for row in raw_lines
        if isinstance(row, dict) and row.get("handling") == "pv_reference"
    ]
    panel_facts: Object = {
        **roof,
        **(
            {
                "declared_panel_count": declaration.get("quantity"),
                "declared_panel_stc_power_w": declaration.get("stc_power_w"),
            }
            if declaration is not None
            else {}
        ),
        "saved_roof_panel_count": _roof_panel_count(
            counted_materials
            or cast(list[Object], roof.get("saved_roof_panel_groups", []))
        ),
    }
    return {
        "status": "verified",
        "sha256": materials_sha,
        "model": model,
        "line_count": len(raw_lines),
        "unresolved_quantity_count": unresolved,
        "handling_counts": dict(sorted(handling_counts.items())),
        "scope": "provisional_not_complete_bos",
    }, panel_facts


def material_facts(
    workspace: Workspace, run: Run, result: Object, source: Object | None
) -> Object:
    """Expose quantities and explanations only for the verified saved materials."""
    materials, facts = _report_materials(workspace, run, result, source)
    if materials is None:
        return facts
    facts["materials"] = materials
    installation = source.get("installation") if source is not None else None
    review = (
        installation.get("material_review") if isinstance(installation, dict) else None
    )
    if isinstance(review, dict) and isinstance(review.get("rows"), list):
        items: list[Json] = []
        for item in cast(list[Object], review["rows"]):
            calculated = item.get("mounting_quantity_result")
            quantity = (
                calculated.get("quantity")
                if isinstance(calculated, dict)
                else item.get("quantity")
            )
            items.append(
                {
                    "quantity": {
                        lang: material_quantity({**item, "quantity": quantity}, lang)
                        if quantity is not None
                        else ("Offen" if lang == "de" else "Open")
                        for lang in ("en", "de")
                    },
                    "explanation": {
                        lang: mounting_quantity_explanation(calculated, lang)
                        for lang in ("en", "de")
                    }
                    if isinstance(calculated, dict)
                    else None,
                }
            )
        facts["declared_installation_materials"] = items
    return facts
