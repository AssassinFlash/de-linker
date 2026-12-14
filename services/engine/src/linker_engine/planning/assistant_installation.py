"""Anonymise frozen installation details before displaying an owned report to the assistant."""

from __future__ import annotations

from typing import cast

from .canonical import Json, Object
from .installation_report import installation_sections
from .installation_takeoff import METHOD as ROUTE_TAKEOFF
from .project_materials import project_materials
from .report_copy import text
from .report_materials import frozen_material_sections


def _string_link_projection(link: Object, private: str) -> Object:
    """v2 unit bindings are owner identifiers, not engineering scope text."""
    return (
        {
            **link,
            "unit_id": private if link["unit_id"] is not None else None,
            "inverter_instance_id": private
            if link.get("inverter_instance_id") is not None
            else None,
        }
        if "unit_id" in link
        else link
    )


def _terminal_circuit_projection(
    circuit: Object,
    index: int,
    locale: str,
    instance_ids: dict[str, str],
    port_ids: dict[tuple[str, str], str],
) -> Object:
    """Retain public manufacturer evidence, never owner endpoint labels."""
    endpoints: list[Json] = []
    for endpoint in cast(list[Object], circuit["endpoints"]):
        raw_instance, raw_port = str(endpoint["instance_id"]), str(endpoint["port_id"])
        instance = instance_ids.setdefault(
            raw_instance,
            f"{text('installation_instance', locale)} {len(instance_ids) + 1}",
        )
        port = port_ids.setdefault(
            (raw_instance, raw_port),
            f"{text('installation_ports', locale)} {len(port_ids) + 1}",
        )
        fact = endpoint.get("fact") if endpoint.get("status") == "documented" else None
        binding = endpoint.get("binding")
        specification = fact.get("specification") if isinstance(fact, dict) else None
        terminals = (
            specification.get("terminals") if isinstance(specification, dict) else None
        )
        terminal = binding.get("terminal") if isinstance(binding, dict) else None
        # A stale or unresolved selection can contain arbitrary owner-entered
        # text. Show a terminal only when the retained manufacturer fact lists it.
        safe_binding: Json = (
            {"terminal": terminal}
            if isinstance(terminal, str)
            and isinstance(terminals, list)
            and terminal in terminals
            else None
        )
        endpoints.append(
            {
                "side": endpoint["side"],
                "instance_id": instance,
                "port_id": port,
                "status": endpoint["status"],
                "binding": safe_binding,
                "fact": fact,
                "domain_status": endpoint["domain_status"],
                "use_status": endpoint["use_status"],
            }
        )
    return {
        "circuit_id": f"{'Stromkreis' if locale == 'de' else 'Circuit'} {index}",
        "name": f"{'Stromkreis' if locale == 'de' else 'Circuit'} {index}",
        "kind": circuit["kind"],
        "communication_use": circuit["communication_use"],
        "endpoints": endpoints,
    }


def _materials_projection(source: Object, private: str) -> Object:
    """Apply the same boundary after either pinned or historical BOM loading."""
    materials = source.get("materials")
    if not isinstance(materials, dict):
        materials = project_materials(source)
    plan = source.get("installation")
    method = plan.get("method") if isinstance(plan, dict) else None
    lines: list[Json] = []
    retained = source.get("retained_inverter")
    units = retained.get("units") if isinstance(retained, dict) else None
    aliases = {
        f"pending-battery:{i}": f"{text('plant_unit', str(source['locale']))} {i + 1}"
        for i in range(len(units) if isinstance(units, list) else 0)
    }
    for index, line in enumerate(cast(list[Object], materials["lines"]), 1):
        safe = {key: value for key, value in line.items() if key != "unit_name"}
        lines.append(safe)
        if line.get("handling") == "pending_battery_selection":
            safe["unit_name"] = aliases.get(str(line.get("id")))
        if line.get("handling") == "existing_system_declared":
            # The model is the owner's free-form site name on this kind of row.
            safe["model"] = None
        if line.get("handling") != "installation_requirement":
            continue
        # Older snapshots can retain material lines without the route plan.
        if line.get("basis") in (method, ROUTE_TAKEOFF):
            safe["label"] = {
                lang: f"{text('installation_conductor', lang)} {index}"
                for lang in ("en", "de")
            }
        origin = line.get("source")
        if line.get("basis") == "project_declared_installation_materials_v1":
            safe["id"] = f"installation-material:{index}"
            safe["label"] = {
                "en": f"Installation material {index}",
                "de": f"Installationsmaterial {index}",
            }
            safe["source"] = {"qualified": False}
        if isinstance(origin, dict) and "reference_current_segments" in origin:
            # The report renders these from its redacted installation branch.
            # BOM source JSON can contain site notes and paired run identities.
            safe["source"] = {
                key: value
                for key, value in origin.items()
                if key
                not in {"reference_current_segments", "reference_current_installation"}
            }
        if line.get("basis") == "manufacturer_one_end_mapping":
            safe["id"] = f"installation-terminals:{index}"
            safe["label"] = {
                "en": f"Terminal check {index}",
                "de": f"Klemmenprüfung {index}",
            }
            circuit = origin.get("circuit") if isinstance(origin, dict) else None
            safe["source"] = (
                {
                    "installation_input_sha256": origin.get(
                        "installation_input_sha256"
                    ),
                    "qualified": False,
                    "circuit": _terminal_circuit_projection(
                        circuit, index, str(source.get("locale", "en")), {}, {}
                    ),
                }
                if isinstance(origin, dict) and isinstance(circuit, dict)
                else {}
            )
        link = origin.get("link") if isinstance(origin, dict) else None
        if isinstance(origin, dict) and isinstance(link, dict):
            safe["source"] = {**origin, "link": _string_link_projection(link, private)}
        if isinstance(origin, dict) and isinstance(
            origin.get("manufacturer_comparison"), dict
        ):
            conductor = origin.get("conductor")
            safe["source"] = {
                "manufacturer_comparison": origin["manufacturer_comparison"],
                "cross_section_mm2": conductor.get("cross_section_mm2")
                if isinstance(conductor, dict)
                else None,
                "qualified": False,
            }
    return {**materials, "lines": lines}


def _report_source_projection(source: Object, locale: str) -> Object:
    """Keep frozen engineering facts; project labels/notes remain owner-only.

    Redact native source fields before reusing the report presenter. This keeps
    the same numerical labels, source evidence and scope in either language,
    without parsing localized prose or changing the stored report/PDF/CSV.
    """
    projected = {**source, "locale": locale}
    raw_plan = source.get("installation")
    private = (
        "Im eigenen Bericht erfasst" if locale == "de" else "Recorded in owned report"
    )
    if not isinstance(raw_plan, dict):
        projected["materials"] = _materials_projection(projected, private)
        return projected
    # Copy only edited branches. Unrelated saved profiles and evidence are read
    # as-is, and no persistent blob or source object is changed.
    plan = {**raw_plan, "sources": []}
    plan.pop("prepared_inputs", None)
    projected["installation"] = plan
    instance_ids: dict[str, str] = {}
    port_ids: dict[tuple[str, str], str] = {}
    instances: list[Json] = []
    for index, device in enumerate(cast(list[Object], raw_plan["instances"]), 1):
        original_id = str(device["id"])
        name = f"{text('installation_instance', locale)} {index}"
        instance_ids[original_id] = name
        ports: list[Json] = []
        for port_index, port in enumerate(cast(list[Object], device["ports"]), 1):
            port_name = f"{text('installation_ports', locale)} {port_index}"
            port_ids[(original_id, str(port["id"]))] = port_name
            ports.append(
                {
                    **{
                        key: value
                        for key, value in port.items()
                        if key != "terminal_binding"
                    },
                    "id": port_name,
                    "name": port_name,
                }
            )
        instances.append({**device, "id": name, "name": name, "ports": ports})
    plan["instances"] = instances
    protection = raw_plan.get("protection_review")
    if isinstance(protection, dict):
        cases: list[Json] = []
        for index, item in enumerate(
            cast(list[Object], protection.get("assessments", [])), 1
        ):

            def safe_notes(row: Object) -> Object:
                return {
                    key: private if key.endswith("source_note") else value
                    for key, value in row.items()
                }

            thermal: list[Json] = [
                {
                    **safe_notes(row),
                    "run_id": f"{'Leiter' if locale == 'de' else 'Conductor'} {position}",
                }
                for position, row in enumerate(
                    cast(list[Object], item.get("thermal", [])), 1
                )
            ]
            cases.append(
                {
                    "id": f"protection-{index}",
                    "circuit_id": private,
                    "protection_material_id": private,
                    "scenario": f"{'Schutzfall' if locale == 'de' else 'Protection case'} {index}",
                    "confirmation_status": item.get("confirmation_status"),
                    "breaking": safe_notes(cast(Object, item["breaking"])),
                    "disconnection": safe_notes(cast(Object, item["disconnection"])),
                    "thermal": thermal,
                    "qualified": False,
                }
            )
        plan["protection_review"] = {
            "method": protection.get("method"),
            "assessments": cases,
            "qualified": False,
        }
    material_review = raw_plan.get("material_review")
    if isinstance(material_review, dict):
        plan["material_review"] = {
            **material_review,
            "rows": [
                {
                    **{
                        key: value
                        for key, value in item.items()
                        if key
                        not in {
                            "comparison",
                            "comparison_result",
                            "mounting_quantity_basis",
                        }
                    },
                    "id": f"material-{index}",
                    "name": f"{'Installationsmaterial' if locale == 'de' else 'Installation material'} {index}",
                    "circuit_id": private
                    if item.get("circuit_id") is not None
                    else None,
                    "specification": private,
                    "source_note": private,
                    **(
                        {
                            "comparison": {
                                key: cast(Object, item["comparison"]).get(key)
                                for key in (
                                    "cross_section_mm2",
                                    "rated_current_a",
                                    "rated_voltage_v",
                                )
                            },
                            "comparison_result": item.get("comparison_result"),
                        }
                        if isinstance(item.get("comparison"), dict)
                        else {}
                    ),
                }
                for index, item in enumerate(
                    cast(list[Object], material_review["rows"]), 1
                )
            ],
        }
    terminals = raw_plan.get("terminal_assessment")
    if isinstance(terminals, dict):
        plan["terminal_assessment"] = {
            **terminals,
            "circuits": [
                _terminal_circuit_projection(
                    circuit, index, locale, instance_ids, port_ids
                )
                for index, circuit in enumerate(
                    cast(list[Object], terminals["circuits"]), 1
                )
            ],
        }
    plan["cables"] = [
        {
            **cable,
            **(
                {
                    "circuit_id": private,
                    "route_id": private,
                    "conductor": {
                        **cast(Object, cable["conductor"]),
                        "source_note": private,
                    }
                    if isinstance(cable.get("conductor"), dict)
                    else None,
                }
                if isinstance(cable.get("manufacturer_comparison"), dict)
                else {}
            ),
            "name": f"{text('installation_conductor', locale)} {index}",
            "circuit_name": private,
            "route_name": private,
            "extra_length_note": private
            if cable.get("extra_length_note") is not None
            else None,
        }
        for index, cable in enumerate(cast(list[Object], raw_plan["cables"]), 1)
    ]
    reconciliation = raw_plan.get("pv_string_reconciliation")
    if isinstance(reconciliation, dict):
        plan["pv_string_reconciliation"] = {
            **reconciliation,
            "rows": [
                _string_link_projection(row, private)
                for row in cast(list[Object], reconciliation["rows"])
            ],
        }
    electrical = raw_plan.get("electrical")
    if isinstance(electrical, dict):
        circuits: list[Json] = []
        plan["electrical"] = {**electrical, "circuits": circuits}
        for index, circuit in enumerate(cast(list[Object], electrical["circuits"]), 1):
            conditions: list[Json] = []
            circuits.append(
                {
                    **circuit,
                    "name": f"{'Stromkreis' if locale == 'de' else 'Circuit'} {index}",
                    "conditions": conditions,
                }
            )
            for condition_index, result in enumerate(
                cast(list[Object], circuit["conditions"]), 1
            ):
                condition = cast(Object, result["condition"])
                limit = cast(Object, result["limit"])
                declared = limit.get("declared")
                conditions.append(
                    {
                        **result,
                        "name": f"{'Betriebsfall' if locale == 'de' else 'Condition'} {condition_index}",
                        "condition": {
                            **condition,
                            "source_note": private,
                            "arrangement": private
                            if condition.get("arrangement") is not None
                            else None,
                        },
                        "limit": {
                            **limit,
                            "declared": {**declared, "source_note": private}
                            if isinstance(declared, dict)
                            else declared,
                        },
                        "segments": [
                            {
                                **segment,
                                "run_id": f"{text('installation_conductor', locale)} {segment_index}",
                            }
                            for segment_index, segment in enumerate(
                                cast(list[Object], result["segments"]), 1
                            )
                        ],
                    }
                )
        if "reference_current_segments" in electrical:
            _project_reference_currents(plan)
    for index, cable in enumerate(cast(list[Object], plan["cables"]), 1):
        if isinstance(cable.get("manufacturer_comparison"), dict):
            cable["id"] = f"run-{index}"
    projected["materials"] = _materials_projection(projected, private)
    return projected


def _project_reference_currents(plan: Object) -> None:
    """Retain numeric results and manufacturer citations, with anonymous segment keys."""
    electrical = cast(Object, plan["electrical"])
    run_keys = {}
    for i, cable in enumerate(cast(list[Object], plan["cables"]), 1):
        run_keys[str(cable["id"])] = cable["id"] = f"run-{i}"
        cable.pop("reference_current_installation", None)
    circuit_keys = {}
    condition_keys = {}
    for i, circuit in enumerate(cast(list[Object], electrical["circuits"]), 1):
        cid = str(circuit["circuit_id"])
        circuit_keys[cid] = circuit["circuit_id"] = f"circuit-{i}"
        for j, condition in enumerate(cast(list[Object], circuit["conditions"]), 1):
            key = (cid, str(condition["condition_id"]))
            condition_keys[key] = condition["condition_id"] = f"condition-{j}"
    safe: list[Json] = []
    for segment in cast(list[Object], electrical["reference_current_segments"]):
        cid = str(segment["circuit_id"])
        safe.append(
            {
                **segment,
                "circuit_id": circuit_keys.get(cid),
                "run_id": run_keys.get(str(segment["run_id"])),
                "condition_id": condition_keys.get((cid, str(segment["condition_id"]))),
                # Unconfirmed site testimony and paired run IDs stay with the owner.
                "installation": None,
            }
        )
    electrical["reference_current_segments"] = safe


def _installation_report_projection(
    report: Object, source: Object, locale: str
) -> Object:
    """Reuse stored non-installation sections; re-present only redacted branches."""
    safe = _report_source_projection(source, locale)
    replacements = {
        section.id: cast(Object, section.model_dump(mode="json"))
        for section in installation_sections(safe, locale)
    }
    # Frozen circuit/condition order also identifies details in older reports,
    # whose hyphen-joined IDs can coincide or differ from the redacted IDs.
    electrical_details = (
        section
        for key, section in replacements.items()
        if key.startswith("installation-electrical-")
    )
    lists_rendered = False
    sections: list[Json] = []
    for section in cast(list[Object], report.get("sections", [])):
        identifier = str(section.get("id", ""))
        if identifier.startswith("installation-electrical-"):
            sections.append(next(electrical_details))
        elif identifier in replacements:
            sections.append(replacements[identifier])
        elif identifier in ("bom", "site-materials") and isinstance(
            section.get("table"), dict
        ):
            # Replace the stored lists together. A partial historical view may
            # contain no material table at all and must not gain one.
            if not lists_rendered:
                materials = cast(Object, safe["materials"])
                sections.extend(
                    cast(Json, group.model_dump(mode="json"))
                    for group in frozen_material_sections(
                        cast(list[Object], materials["lines"]), locale
                    )
                    if group.id in ("bom", "site-materials")
                )
                lists_rendered = True
        else:
            sections.append(section)
    return {**report, "sections": sections}
