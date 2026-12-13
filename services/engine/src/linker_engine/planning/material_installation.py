"""Bind recorded materials and cable runs to the matching frozen assessments."""

from __future__ import annotations

from typing import cast

from .canonical import Json, Object
from .report_copy import text


def installation_lines(installation: Object) -> list[Json]:
    lines: list[Json] = []
    declared = installation.get("material_review")
    protection = installation.get("protection_review")
    protection_rows = (
        protection.get("assessments", []) if isinstance(protection, dict) else []
    )
    if isinstance(declared, dict):
        by_material: dict[str, list[Json]] = {}
        if isinstance(protection_rows, list):
            for row in protection_rows:
                material_id = (
                    row.get("protection_material_id") if isinstance(row, dict) else None
                )
                if isinstance(material_id, str):
                    by_material.setdefault(material_id, []).append(row)
        for item in cast(list[Object], declared["rows"]):
            mounting_result = item.get("mounting_quantity_result")
            assessments = by_material.get(str(item["id"]))
            lines.append(
                {
                    "id": f"installation-material:{item['id']}",
                    "handling": "installation_requirement",
                    "label": {"en": item["name"], "de": item["name"]},
                    "quantity": mounting_result.get("quantity")
                    if isinstance(mounting_result, dict)
                    else item["quantity"],
                    "unit": item["unit"],
                    "basis": "project_declared_installation_materials_v1",
                    "source": {
                        "installation_input_sha256": installation["input_sha256"],
                        "qualified": False,
                        "declaration": item,
                        **(
                            {"protection_assessments": assessments}
                            if assessments
                            else {}
                        ),
                    },
                }
            )
    electrical = installation.get("electrical")
    current_checks: dict[str, list[Json]] = {}
    circuits: dict[str, Object] = {}
    if isinstance(electrical, dict):
        if installation["cables"]:
            for circuit in cast(list[Object], electrical["circuits"]):
                circuits.setdefault(str(circuit["circuit_id"]), circuit)
        for segment in cast(
            list[Object], electrical.get("reference_current_segments", [])
        ):
            current_checks.setdefault(str(segment["run_id"]), []).append(segment)
    for cable in cast(list[Object], installation["cables"]):
        lines.append(
            {
                "id": f"installation:{cable['id']}",
                "handling": "installation_requirement",
                "label": {"en": cable["name"], "de": cable["name"]},
                "quantity": cable["quantity"],
                "unit": "m",
                "basis": installation["method"],
                "source": {
                    "installation_input_sha256": installation["input_sha256"],
                    "geometry_sha256": installation["geometry_sha256"],
                    **cable,
                    **(
                        {"reference_current_segments": current_checks[str(cable["id"])]}
                        if str(cable["id"]) in current_checks
                        else {}
                    ),
                    **(
                        {
                            "electrical": {
                                "method": electrical["method"],
                                "circuit": circuits.get(str(cable["circuit_id"])),
                            }
                        }
                        if isinstance(electrical, dict)
                        else {}
                    ),
                },
            }
        )
    terminals = installation.get("terminal_assessment")
    if isinstance(terminals, dict):
        for circuit in cast(list[Object], terminals["circuits"]):
            lines.append(
                {
                    "id": f"installation-terminals:{circuit['circuit_id']}",
                    "handling": "installation_requirement",
                    "label": {
                        "en": f"Terminal check · {circuit['name']}",
                        "de": f"Klemmenprüfung · {circuit['name']}",
                    },
                    "quantity": None,
                    "unit": "piece",
                    "basis": "manufacturer_one_end_mapping",
                    "source": {
                        "installation_input_sha256": installation["input_sha256"],
                        "qualified": False,
                        "circuit": circuit,
                    },
                }
            )
    reconciliation = installation.get("pv_string_reconciliation")
    if isinstance(reconciliation, dict):
        # Review requirements carry identity gaps into the existing export.
        # They have no material quantity and never become Woo sale rows.
        reviewed = cast(list[Object], reconciliation["rows"])
        review_rows: list[Object | None] = list(reviewed) if reviewed else [None]
        for link in review_rows:
            lines.append(
                {
                    "id": f"installation-link:{link['string_id'] if link else 'plan'}",
                    "handling": "installation_requirement",
                    "label": {
                        locale: text("installation_string_link_review", locale)
                        for locale in ("en", "de")
                    },
                    "quantity": None,
                    "unit": "piece",
                    "basis": "pv_plant_string_circuit_identity_v2"
                    if reconciliation["schema_version"] == 2
                    else "pv_string_circuit_identity_v1",
                    "source": {
                        "scope": reconciliation["scope"],
                        **(
                            {
                                "pv_plant_string_plan_sha256": reconciliation[
                                    "pv_plant_string_plan_sha256"
                                ]
                            }
                            if reconciliation["schema_version"] == 2
                            else {
                                "pv_string_plan_sha256": reconciliation[
                                    "pv_string_plan_sha256"
                                ]
                            }
                        ),
                        "installation_input_sha256": reconciliation[
                            "installation_input_sha256"
                        ],
                        "geometry_sha256": reconciliation["geometry_sha256"],
                        "plan_status": reconciliation["plan_status"],
                        "link": link,
                    },
                }
            )
    return lines
