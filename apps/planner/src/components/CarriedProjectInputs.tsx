import type { JsonObject } from "../data/protocol.ts";
import { emptyBrief, readBrief } from "../domain/brief.ts";
import { changeEquipment, equipmentDraft } from "../domain/equipment.ts";
import { sameJson } from "../domain/draft.ts";
import { __ } from "../i18n.ts";
import { Notice } from "./Notice.tsx";
import { entryInputs } from "../domain/entryHints.ts";
import { formatDecimal } from "../domain/decimal.ts";
import { changeEnergyGoal, energyGoal } from "../domain/energyGoal.ts";

import type { NewProjectState } from "./useNewProjectState.ts";
export function CarriedProjectInputs({ state }: { state: NewProjectState }) {
	const { entryHints, initialProject, locale } = state.entry;
	const {
		useHints,
		setUseHints,
		catalog,
		setDraft,
		setCarriedProduct,
		proposed,
		product,
		inputs,
		hasCarriedValues,
	} = state.draft;
	const { intent } = state.pending;
	return (
		<>
			{entryHints &&
				!intent.current &&
				(hasCarriedValues || entryHints.invalid) && (
					<Notice>
						<dl className="sc-fields">
							{entryHints.annualKwh !== null && (
								<div>
									<dt>
										{__("Annual electricity consumption", "linker-tools")}
									</dt>
									<dd>{formatDecimal(entryHints.annualKwh, locale)} kWh</dd>
								</div>
							)}
							{entryHints.pvKw !== null && (
								<div>
									<dt>{__("PV array", "linker-tools")}</dt>
									<dd>{formatDecimal(entryHints.pvKw, locale)} kWp</dd>
								</div>
							)}
							{entryHints.phase !== null && (
								<div>
									<dt>{__("Grid connection", "linker-tools")}</dt>
									<dd>
										{entryHints.phase === 3
											? __("Three-phase", "linker-tools")
											: __("Single-phase", "linker-tools")}
									</dd>
								</div>
							)}
							{entryHints.backup !== null && (
								<div>
									<dt>{__("Backup supply", "linker-tools")}</dt>
									<dd>
										{entryHints.backup === "none"
											? __("Not needed", "linker-tools")
											: __("Requested", "linker-tools")}
									</dd>
								</div>
							)}
							{entryHints.postalCode !== null && (
								<div>
									<dt>{__("Postal code", "linker-tools")}</dt>
									<dd>{entryHints.postalCode}</dd>
								</div>
							)}
							{entryHints.productId !== null && (
								<div>
									<dt>
										{product?.field === "inverter"
											? __(
													"Inverter or integrated storage system",
													"linker-tools",
												)
											: product?.field === "battery"
												? __("Battery or storage system", "linker-tools")
												: product?.field === "accessory"
													? __("Additional products", "linker-tools")
													: __("Use current product data", "linker-tools")}
									</dt>
									<dd>
										{proposed
											? `${proposed.brand} ${proposed.model}`.trim()
											: catalog.isPending
												? __("Loading product data…", "linker-tools")
												: __(
														"Product from the link is unavailable",
														"linker-tools",
													)}
									</dd>
								</div>
							)}
						</dl>
						{entryHints.invalid && (
							<p>
								{initialProject
									? __(
											"Some saved inputs cannot be carried over automatically. They are kept for reference and need review in the new project.",
											"linker-tools",
										)
									: __(
											"Some link values are invalid and have not been applied. Check the project inputs before calculating.",
											"linker-tools",
										)}
							</p>
						)}
						{!intent.current && hasCarriedValues && (
							<label className="sc-checkbox">
								<input
									type="checkbox"
									checked={useHints}
									onChange={(e) => {
										setUseHints(e.currentTarget.checked);
										const next = e.currentTarget.checked;
										const hintInputs = entryInputs(
											entryHints,
											__(
												"Values carried from a tool link. Review them for this project.",
												"linker-tools",
											),
											__(
												"Backup supply requested; accessories may be considered.",
												"linker-tools",
											),
											product,
										);
										const hintBrief = readBrief(hintInputs.brief);
										const empty = emptyBrief();
										const currentBrief = readBrief(inputs.brief);
										const matchedBrief = next ? empty : hintBrief;
										const replacement = next ? hintBrief : empty;
										const edited = {
											...inputs,
											brief: {
												...currentBrief,
												site: {
													...currentBrief.site,
													location_label:
														currentBrief.site.location_label ===
														matchedBrief.site.location_label
															? replacement.site.location_label
															: currentBrief.site.location_label,
												},
												annual_load: sameJson(
													currentBrief.annual_load,
													matchedBrief.annual_load,
												)
													? replacement.annual_load
													: currentBrief.annual_load,
												project_note:
													currentBrief.project_note ===
													matchedBrief.project_note
														? replacement.project_note
														: currentBrief.project_note,
											},
										};
										setDraft(reviseCarriedEquipment(edited, hintInputs, next));
										setCarriedProduct(next);
									}}
								/>
								{__("Use these values for the new project", "linker-tools")}
							</label>
						)}
					</Notice>
				)}
		</>
	);
}
function reviseCarriedEquipment(
	inputs: JsonObject,
	hints: JsonObject,
	include: boolean,
): JsonObject {
	if (
		inputs.equipment_plant_setup !== undefined ||
		inputs.equipment_plant !== undefined ||
		hints.equipment_setup === undefined
	)
		return inputs;
	const current = equipmentDraft(inputs);
	const carried = equipmentDraft(hints);
	const blank = equipmentDraft({});
	const from = include ? blank : carried;
	const to = include ? carried : blank;
	const fields = [
		"pv_dc_kw",
		"grid_phase",
		"inverter_product_id",
		"battery_product_id",
		"accessory_product_ids",
	] as const;
	const patch = Object.fromEntries(
		fields
			.filter(
				(field) =>
					sameJson(current[field], from[field]) &&
					!sameJson(from[field], to[field]),
			)
			.map((field) => [field, to[field]!]),
	);
	let updated = Object.keys(patch).length
		? changeEquipment(inputs, patch)
		: inputs;
	if (carried.operating_mode === "backup") {
		if (include && !energyGoal(updated))
			updated = changeEnergyGoal(updated, "backup");
		if (
			!include &&
			energyGoal(updated) === "backup" &&
			sameJson(updated.backup_demand, {
				schema_version: 1,
				load_kw: null,
				duration_hours: null,
			})
		) {
			const { backup_demand, energy_scenario, ...rest } = updated;
			updated = changeEquipment(rest, { operating_mode: null });
		}
	} else if (
		carried.operating_mode === "grid_connected" &&
		!energyGoal(updated) &&
		current.operating_mode === from.operating_mode
	) {
		updated = changeEquipment(updated, { operating_mode: to.operating_mode! });
	}
	return updated;
}
