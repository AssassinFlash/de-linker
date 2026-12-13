"""Assess a proposed topology from frozen Woo evidence, before any ranking.

No legacy sizing ratios or device scalars are used. A passed electrical limit
is one check, not a manufacturer-mode/country release. Missing table mapping,
uninterpreted conditions and sales-unit basis remain explicit obligations.
"""

from __future__ import annotations

import re
from typing import Any, cast

from .accessory_requirements import assess_accessories
from .backup_demand import BackupDemand
from .canonical import Json, Object, decode_object, encode
from .converter_assessment import assess_converter
from .equipment_evidence import EquipmentEvidence
from .equipment_fact_resolution import resolve_fact
from .equipment_inputs import EquipmentSelection
from .grid_connection import country_assessment
from .selection_checks import SelectionChecks


def assess_equipment(
    inputs: Object,
    basis: Object,
    *,
    evidence: EquipmentEvidence | None = None,
    pv_module_scope: set[str] | None = None,
) -> Object:
    evidence = evidence or EquipmentEvidence(basis)
    evidence.require_basis(basis)
    selection = EquipmentSelection.read(inputs.get("equipment_selection"))
    brief = inputs.get("brief")
    scope = brief.get("system_scope") if isinstance(brief, dict) else None

    products = evidence.products
    review = SelectionChecks(selection, evidence)
    converter = assess_converter(review, inputs, pv_module_scope)
    converter_power, converter_refs = converter.power, converter.references
    pv_electrical = converter.pv_electrical
    requirements = assess_accessories(review)
    installation, bom = requirements.installation, requirements.bill
    pair_result = requirements.pair
    pair_accessory_missing = requirements.missing
    pair_accessory_unresolved = requirements.unresolved
    count, stacks = selection.modules_per_stack, selection.parallel_stacks
    total: float | None = None
    inv_discharge_kw: float | None = None
    discharge_limit: float | None = None
    discharge_refs: list[dict[str, Any]] = []
    port_discharge_kw: float | None = None
    energy_refs: list[dict[str, Any]] = []
    backup = BackupDemand.from_inputs(inputs, complete=True)
    pairing: Json = None
    if selection.battery_product_id is not None:
        if scope == "pv_only":
            review.add(
                "battery_scope", "violated", "battery_conflicts_with_pv_only_scope"
            )
        battery_id = selection.battery_product_id
        pair = pair_result
        assert pair is not None
        pair_documents: list[dict[str, Any]] = [
            {"url": doc.url, "page": doc.page} for doc in pair.documents
        ]
        pairing = {
            "verdict": pair.verdict,
            "conditions": [{"en": text.en, "de": text.de} for text in pair.conditions],
            "documents": cast(list[Json], pair_documents),
        }
        sales = review.fact(battery_id, "sales_unit_kind")
        sales_kind = (
            sales["raw_value"]
            if sales and sales["source"] and not sales["qualifier"]
            else None
        )
        min_val, min_refs = review.number(battery_id, "modules_per_stack_min", "count")
        max_val, max_refs = review.number(battery_id, "modules_per_stack_max", "count")
        sys_max_val, sys_max_refs = review.number(
            battery_id, "modules_per_system_max", "count"
        )
        stack_low = (
            int(min_val)
            if min_val is not None
            else 1
            if max_val is not None and sales_kind == "battery_module"
            else None
        )
        stack_bounds = ([pair.modules] if pair.modules is not None else []) + (
            [(stack_low, int(max_val))]
            if stack_low is not None and max_val is not None
            else []
        )
        if (
            sys_max_val is not None
            and stacks is not None
            and stacks >= 1
            and stack_bounds
        ):
            stack_bounds.append((1, int(sys_max_val) // stacks))
        count_refs = [*min_refs, *max_refs, *sys_max_refs]
        low, high = (
            (max(r[0] for r in stack_bounds), min(r[1] for r in stack_bounds))
            if stack_bounds
            else (None, None)
        )
        if low is None or high is None or low > high or count is None:
            modules_status = "unresolved"
        else:
            modules_status = "satisfied" if low <= count <= high else "violated"

        # Evaluate compatibility release and attached manufacturer conditions
        # against the selected configuration rather than rejecting all pairs
        # that carry documentation notes.
        if not pair.released:
            pair_status = "unresolved"
            pair_reason = "manufacturer_release_not_established"
        else:
            condition_texts = [text.en for text in pair.conditions]
            one_way_unapproved = any(
                "Listed one-way:" in text or "not a complete warranty approval" in text
                for text in condition_texts
            )
            column_limit_issue: str | None = None
            if any(
                "limits one column to six batteries" in text for text in condition_texts
            ):
                if count is None or stacks is None:
                    column_limit_issue = "unresolved"
                elif count > 6:
                    column_limit_issue = "violated"
            voc_condition_violated = False
            for text in condition_texts:
                voc_match = re.search(
                    r"open-circuit input voltage above (\d+(?:\.\d+)?)\s*V", text
                )
                if voc_match and pv_electrical is not None:
                    min_voc = float(voc_match.group(1))
                    for string_row in cast(
                        list[Object], pv_electrical.get("strings", [])
                    ):
                        cold_voc = string_row.get("cold_voc_v")
                        if isinstance(cold_voc, (int, float)) and cold_voc <= min_voc:
                            voc_condition_violated = True
            if (
                pair_accessory_missing
                or (pair.modules is not None and modules_status == "violated")
                or column_limit_issue == "violated"
                or voc_condition_violated
            ):
                pair_status = "violated"
                pair_reason = "manufacturer_conditions_require_assessment"
            elif (
                pair_accessory_unresolved
                or one_way_unapproved
                or (pair.modules is not None and modules_status == "unresolved")
                or column_limit_issue == "unresolved"
            ):
                pair_status = "unresolved"
                pair_reason = "manufacturer_conditions_require_assessment"
            else:
                pair_status = "satisfied"
                pair_reason = "manufacturer_pair_released"
        review.add(
            "manufacturer_pair",
            pair_status,
            pair_reason,
            documents=pair_documents,
        )
        if modules_status == "unresolved":
            review.add(
                "modules_per_stack",
                "unresolved",
                "cited_configuration_count_missing",
                count_refs,
            )
        else:
            assert low is not None and high is not None
            review.add(
                "modules_per_stack",
                modules_status,
                "manufacturer_pair_module_count",
                count_refs,
                actual=count,
                required=[low, high],
            )
        parallel, refs = review.number(battery_id, "stacks_parallel_max", "count")
        review.add(
            "parallel_stacks",
            "unresolved"
            if stacks is None or (parallel is None and stacks != 1)
            else "satisfied"
            if stacks == 1 or (parallel is not None and stacks <= parallel)
            else "violated",
            "single_stack_without_parallel_connection"
            if stacks == 1
            else "parallel_topology_limit",
            refs,
            stacks,
            parallel,
        )

        inv_range = review.fact(
            selection.inverter_product_id, "battery_voltage_range_v", "voltage"
        )
        voltage_status = "unresolved"
        operating: dict[str, Any] | None = None
        candidates: list[dict[str, Any]] = []
        ordered_table_unresolved = False
        for pid in [battery_id, *selection.accessory_product_ids]:
            found = None
            for vkey in (
                "system_operating_voltage_range_v",
                "operating_voltage_range_v",
                "voltage_range",
            ):
                found = review.fact(pid, vkey, "voltage")
                if found is not None:
                    break
            if found is None:
                continue
            voltage_projection = resolve_fact(
                cast(Object, found), review.fact_context, "battery_operating_voltage"
            ).fact
            if not voltage_projection or voltage_projection["shape"] != "interval":
                if found.get("shape") == "ordered_values":
                    ordered_table_unresolved = True
                continue
            if (
                voltage_projection.get("selected_module_count") == count
                and count is not None
            ):
                candidates.append(cast(dict[str, Any], voltage_projection))
            else:
                minimum, _ = review.number(pid, "modules_per_stack_min", "count")
                maximum, _ = review.number(pid, "modules_per_stack_max", "count")
                if count is not None and minimum == maximum == count:
                    candidates.append(cast(dict[str, Any], voltage_projection))
                elif (
                    pid == battery_id
                    and count is not None
                    and low is not None
                    and high is not None
                    and low <= count <= high
                ):
                    candidates.append(cast(dict[str, Any], voltage_projection))
        if (
            not candidates
            and not ordered_table_unresolved
            and count is not None
            and low is not None
            and high is not None
            and low <= count <= high
        ):
            mod_v = review.fact(battery_id, "module_voltage_range_v", "voltage")
            if (
                mod_v is not None
                and mod_v["status"] == "typed"
                and mod_v["shape"] == "interval"
            ):
                ml, mh = cast(list[float], mod_v["value"])
                if sales_kind == "battery_system" and min_val == max_val == count:
                    candidates.append(mod_v)
                elif (
                    sales_kind == "battery_module"
                    and inv_range is not None
                    and inv_range["shape"] == "interval"
                ):
                    il, ih = cast(list[float], inv_range["value"])
                    if il <= ml <= mh <= ih:
                        candidates.append(mod_v)
                    else:
                        candidates.append(
                            {
                                **mod_v,
                                "value": [
                                    round(ml * count, 6),
                                    round(mh * count, 6),
                                ],
                                "selected_module_count": count,
                            }
                        )
        if (
            candidates
            and len({encode(cast(Json, item["value"])) for item in candidates}) == 1
        ):
            operating = candidates[0]

        if (
            inv_range
            and inv_range["status"] == "typed"
            and inv_range["shape"] == "interval"
            and operating
        ):
            il, ih = inv_range["value"]
            bl, bh = operating["value"]
            status = (
                "violated"
                if bh < il or bl > ih
                else "satisfied"
                if il <= bl <= bh <= ih
                else "unresolved"
            )
            voltage_status = status
            review.add(
                "battery_voltage",
                status,
                "disjoint_voltage_windows"
                if status == "violated"
                else "full_voltage_window_containment"
                if status == "satisfied"
                else "partial_voltage_window_energy_not_established",
                [inv_range, operating],
            )
        else:
            review.add(
                "battery_voltage", "unresolved", "cited_topology_voltage_missing"
            )

        # A field describing one internal pack does not define the Woo SKU's
        # sales unit. Without this cited identity we publish no battery count.
        multiplier: int | None = None
        energy_val: float | None = None
        energy_refs = []
        if sales_kind == "battery_module" and count is not None and stacks is not None:
            multiplier = count * stacks
            energy_val, energy_refs = review.number(
                battery_id, "module_energy_kwh_usable", "energy"
            )
        elif sales_kind == "battery_system" and stacks is not None:
            multiplier = stacks
            for ekey in (
                "system_usable_energy_kwh",
                "usable_energy_kwh",
                "usable_energy",
            ):
                energy_val, energy_refs = review.number(
                    battery_id, ekey, "energy", "usable_energy"
                )
                if energy_val is not None or energy_refs:
                    break
            if energy_val is None and not energy_refs:
                dod_val, dod_refs = review.number(battery_id, "dod_pct", "fraction")
                if dod_val == 1.0:
                    for nkey in (
                        "system_nominal_energy_kwh",
                        "system_capacity_kwh_nominal",
                        "system_energy_kwh_nominal",
                        "rated_energy_kwh",
                        "rated_energy",
                    ):
                        nom_val, nom_refs = review.number(battery_id, nkey, "energy")
                        if nom_val is not None:
                            energy_val = nom_val
                            energy_refs = [*nom_refs, *dod_refs]
                            break
        review.add(
            "battery_sales_unit",
            "satisfied" if multiplier is not None else "unresolved",
            "cited_sales_unit_basis"
            if multiplier is not None
            else "sales_unit_basis_not_established",
            [sales] if sales else [],
        )
        if multiplier is not None:
            if battery_id != selection.inverter_product_id:
                bom.append(
                    {
                        "product_id": battery_id,
                        "quantity": multiplier,
                        "basis": sales_kind,
                    }
                )
            else:
                review.add(
                    "integrated_sales_unit",
                    "unresolved",
                    "combined_converter_and_battery_sales_unit_requires_assessment",
                )
        rated_total = (
            energy_val * multiplier
            if energy_val is not None and multiplier is not None
            else None
        )
        # Capacity at the battery's own rated window does not prove usable
        # energy through a narrower converter window. No V-SOC curve is inferred.
        total = rated_total if voltage_status == "satisfied" else None
        required = selection.required_usable_kwh
        review.add(
            "usable_energy",
            "unresolved"
            if required is None or total is None
            else "satisfied"
            if total >= required
            else "violated",
            "cited_usable_energy_and_sales_basis"
            if voltage_status == "satisfied"
            else "usable_energy_requires_full_voltage_window",
            energy_refs,
            total,
            required,
            derivation={
                "operation": "multiply",
                "factors": [energy_val, multiplier],
                "unit": "kWh",
            }
            if total is not None
            else None,
        )
        if (
            selection.required_discharge_ac_kw is not None
            or selection.operating_mode == "backup"
        ):
            requested_discharge = selection.required_discharge_ac_kw
            discharge_bounds: list[float] = []
            discharge_refs = []
            inv_discharge_kw = None
            inv_discharge_refs: list[dict[str, Any]] = []
            for dkey in (
                ("backup_ac_active_power_kw", "rated_backup_ac_active_power_kw")
                if selection.operating_mode == "backup"
                else (
                    "continuous_battery_discharge_ac_power_kw",
                    "max_battery_discharge_power_kw",
                )
            ):
                inv_discharge_kw, inv_discharge_refs = review.number(
                    selection.inverter_product_id, dkey, "active_power"
                )
                if inv_discharge_kw is not None or inv_discharge_refs:
                    break
            if (
                inv_discharge_kw is None
                and not inv_discharge_refs
                and selection.operating_mode != "backup"
            ):
                inv_discharge_kw, inv_discharge_refs = converter_power, converter_refs
            if inv_discharge_kw is not None:
                discharge_bounds.append(inv_discharge_kw)
                discharge_refs.extend(inv_discharge_refs)
            elif inv_discharge_refs:
                discharge_refs.extend(inv_discharge_refs)

            bat_discharge_kw: float | None = None
            bat_discharge_refs: list[dict[str, Any]] = []
            for bkey in (
                "system_rated_dc_power_w",
                "system_rated_dc_power_kw",
                "rated_power_w",
            ):
                bat_discharge_kw, bat_discharge_refs = review.number(
                    battery_id, bkey, "active_power", "bank_rated_dc_power"
                )
                if bat_discharge_kw is not None:
                    break
            if bat_discharge_kw is None:
                for bkey in (
                    "max_input_output_power_kw",
                    "max_charging_discharging_power_kw",
                    "max_charge_discharge_power_kw",
                ):
                    bfact = review.fact(battery_id, bkey, "active_power")
                    if bfact is None or bfact["status"] != "typed":
                        continue
                    if bfact["shape"] == "scalar":
                        bat_discharge_kw = float(cast(float, bfact["value"]))
                        bat_discharge_refs = [bfact]
                        break
                    if (
                        bfact["shape"] == "ordered_values"
                        and isinstance(bfact["value"], list)
                        and len(bfact["value"]) == 2
                        and isinstance(bfact["value"][1], dict)
                        and bfact["value"][1].get("shape") == "scalar"
                    ):
                        bat_discharge_kw = float(
                            cast(float, bfact["value"][1]["value"])
                        )
                        bat_discharge_refs = [bfact]
                        break
            if bat_discharge_kw is not None and stacks is not None:
                discharge_bounds.append(bat_discharge_kw * stacks)
                discharge_refs.extend(bat_discharge_refs)

            if selection.operating_mode == "backup":
                port_discharge_kw, port_refs = review.number(
                    selection.inverter_product_id,
                    "max_battery_terminal_discharge_power_kw",
                    "active_power",
                    "battery_terminal_power",
                )
                if port_discharge_kw is not None:
                    discharge_bounds.append(port_discharge_kw)
                discharge_refs.extend(port_refs)
            discharge_limit = min(discharge_bounds) if discharge_bounds else None
            if discharge_limit is None or (
                selection.operating_mode == "backup" and inv_discharge_kw is None
            ):
                review.add(
                    "continuous_battery_ac_output",
                    "unresolved",
                    "current_cited_limit_missing_or_conditional",
                    discharge_refs,
                    required=requested_discharge,
                    actual=discharge_limit,
                )
            else:
                shortfall = (
                    requested_discharge is not None
                    and requested_discharge > discharge_limit
                )
                review.add(
                    "continuous_battery_ac_output",
                    "violated"
                    if shortfall
                    else "unresolved"
                    if selection.operating_mode == "backup"
                    else "satisfied",
                    "backup_conversion_and_port_limits_not_established"
                    if selection.operating_mode == "backup" and not shortfall
                    else "published_limit_comparison",
                    discharge_refs,
                    discharge_limit,
                    requested_discharge,
                )
            path_satisfied = (
                pair.released
                and voltage_status == "satisfied"
                and discharge_limit is not None
                and inv_range is not None
                and operating is not None
                and selection.operating_mode != "backup"
            )
            review.add(
                "battery_discharge_path",
                "satisfied" if path_satisfied else "unresolved",
                "cited_battery_port_and_converter_output"
                if path_satisfied
                else "battery_continuous_output_ports_and_conversion_require_assessment",
                [inv_range, operating, *discharge_refs]
                if path_satisfied and inv_range is not None and operating is not None
                else [],
            )
        else:
            review.add(
                "continuous_battery_ac_output",
                "unresolved",
                "discharge_requirement_not_declared",
            )
    else:
        storage_required = scope in (
            "new_pv_storage",
            "storage_addition",
            "storage_only",
        )
        requirements_positive = any(
            value is not None and value > 0
            for value in (
                selection.required_usable_kwh,
                selection.required_discharge_ac_kw,
            )
        )
        review.add(
            "battery",
            "violated"
            if storage_required or requirements_positive
            else "satisfied"
            if scope == "pv_only"
            else "unresolved",
            "no_battery_selected",
        )

    if backup is not None:
        summary = backup.summary()
        # Reuse the selected assembly's resolved limits. DC usable capacity is
        # an upper bound on AC energy, never a supported duration by itself.
        missing = ["starting_usable_energy_kwh", "documented_backup_discharge_losses"]
        if total is None:
            missing.append("usable_energy_at_selected_voltage_and_assembly")
        if inv_discharge_kw is None:
            missing.append("backup_ac_active_power_kw")
        if port_discharge_kw is None:
            missing.append("battery_port_discharge_limits")
        if selection.battery_product_id is None:
            missing.append("selected_backup_battery")
        missing.extend(
            str(row["id"])
            for row in cast(list[Object], review.checks)
            if row["status"] == "unresolved" and row["id"] == "battery_discharge_path"
        )
        energy_shortfall = total is not None and total < cast(
            float, summary["ac_load_energy_kwh"]
        )
        power_shortfall = discharge_limit is not None and discharge_limit < cast(
            float, backup.load_kw
        )
        review.add(
            "backup_runtime",
            "violated"
            if energy_shortfall
            or power_shortfall
            or selection.battery_product_id is None
            else "unresolved",
            "backup_demand_exceeds_published_upper_bound"
            if energy_shortfall or power_shortfall
            else "backup_duration_requires_starting_energy_and_documented_losses",
            [*energy_refs, *discharge_refs],
            {
                "usable_energy_kwh": total,
                "backup_active_output_kw": inv_discharge_kw,
                "discharge_upper_bound_kw": discharge_limit,
            },
            summary,
            missing_facts=missing,
        )
    if selection.operating_mode == "backup":
        review.add(
            "backup_mode",
            "unresolved",
            "mode_ports_transfer_and_continuous_output_require_assessment",
        )
    statuses = [cast(dict[str, Any], check)["status"] for check in review.checks]
    equipment_status = (
        "violated"
        if "violated" in statuses
        else "unresolved"
        if "unresolved" in statuses
        else "satisfied"
    )
    return decode_object(
        encode(
            {
                "equipment_status": equipment_status,
                "checks": review.checks,
                **(
                    {"pv_electrical": pv_electrical}
                    if pv_electrical is not None
                    else {}
                ),
                "manufacturer_pair": pairing,
                "installation_requirements": [
                    {
                        "kind": r.kind,
                        "included": r.included,
                        "conditions": [
                            {"en": text.en, "de": text.de} for text in r.conditions
                        ],
                        "documents": [
                            {"url": doc.url, "page": doc.page} for doc in r.documents
                        ],
                    }
                    for r in installation
                ],
                "selected_products": [
                    review.typed[key] for key in sorted(review.typed)
                ],
                "provisional_bill_of_materials": [
                    {
                        **cast(Object, line),
                        "model": products[cast(dict[str, Any], line)["product_id"]][
                            "model"
                        ],
                        "brand": products[cast(dict[str, Any], line)["product_id"]][
                            "brand"
                        ],
                        "sku": products[cast(dict[str, Any], line)["product_id"]][
                            "sku"
                        ],
                    }
                    for line in bom
                ],
                "bill_of_materials_status": "unresolved"
                if any(
                    cast(dict[str, Any], c)["status"] != "satisfied"
                    for c in review.checks
                )
                else "equipment_checks_satisfied",
                "country_assessment": country_assessment(inputs),
                "overall_status": equipment_status,
                "ranking": "not_performed_before_qualification",
            }
        )
    )
