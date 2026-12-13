"""Bind a report, its recorded source and its material model to the selected run."""

from __future__ import annotations

from .canonical import Object, digest, encode
from .errors import VersionUnavailable
from .records import Run


def matches_run_inputs(document: Object, run: Run) -> bool:
    """Report evidence must identify the exact revision and authored inputs."""
    return (
        document.get("project_id") == run.project_id
        and type(document.get("revision")) is int
        and document.get("revision") == run.revision
        and document.get("input_sha256") == run.manifest.get("input_sha256")
    )


def has_material_binding(run: Run, dependencies: Object, source: Object | None) -> bool:
    """An original commitment on any side precludes fallback to a pre-model bill."""
    context = run.manifest.get("context")
    models = context.get("models") if isinstance(context, dict) else None
    source_dependencies = source.get("dependencies") if source else None
    return (
        "materials_model" in dependencies
        or isinstance(source_dependencies, dict)
        and "materials_model" in source_dependencies
        or isinstance(models, dict)
        and "materials" in models
    )


def transfer_materials(
    run: Run, report: Object, source: Object, source_hash: str
) -> Object | None:
    """Return None only for an original report issued without frozen materials."""
    context = run.manifest.get("context")
    pinned = context.get("assets") if isinstance(context, dict) else None
    dependencies = report.get("dependencies")
    if (
        not isinstance(pinned, dict)
        or pinned.get("report.source") != source_hash
        or not isinstance(dependencies, dict)
        or dependencies.get("report_source") != source_hash
        or not matches_run_inputs(source, run)
    ):
        raise VersionUnavailable("the report source cannot be verified")
    material_sha = report.get("materials_sha256")
    if material_sha is None:
        if "materials" in source or has_material_binding(run, dependencies, source):
            raise VersionUnavailable("the frozen report materials identity is missing")
        return None

    materials = source.get("materials")
    source_dependencies = source.get("dependencies")
    models = context.get("models") if isinstance(context, dict) else None
    version = materials.get("schema_version") if isinstance(materials, dict) else None
    if (
        not isinstance(materials, dict)
        or digest(encode(materials)) != material_sha
        or dependencies.get("materials_model") != material_sha
        or not isinstance(source_dependencies, dict)
        or source_dependencies.get("materials_model") != material_sha
        or not matches_run_inputs(materials, run)
        or type(version) is not int
        or version not in (1, 2, 3)
        or materials.get("kind") != f"project_materials_v{version}"
        or not isinstance(models, dict)
        or models.get("materials") != materials["kind"]
    ):
        raise VersionUnavailable("the report materials cannot be verified")
    return materials
