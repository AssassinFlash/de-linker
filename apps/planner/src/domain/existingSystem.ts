import type { JsonObject } from "../data/protocol.ts";
import { ApiError } from "../data/protocol.ts";
import { validate2020 } from "../data/schemaValidator.ts";
import schema from "../contracts/existing-system.schema.json" with { type: "json" };
import {
	changeEquipment,
	equipmentDraft,
	type EquipmentUse,
	type PartUse,
} from "./equipment.ts";
import {
	applyEquipmentContext,
	equipmentContext,
	hasPlant,
	plantInputs,
	readPlantDraft,
} from "./equipmentPlant.ts";
import { invalidateEnergyReplay } from "./energyScenario.ts";
export interface ExistingSystem extends JsonObject {
	schema_version: 1;
	name: string;
	inverter_power_kw: number | null;
	keep_inverter: boolean;
}

const checkExisting = validate2020<ExistingSystem>(schema);
export function existingSystem(inputs: JsonObject): ExistingSystem | undefined {
	const value = inputs.existing_system;
	if (value === undefined) return undefined;
	if (!checkExisting(value)) throw new ApiError(422, "invalid_input");
	return value;
}

export function changeExistingSystem(
	current: JsonObject,
	patch: Partial<ExistingSystem> | null,
): JsonObject {
	const {
		existing_system: _previous,
		equipment_candidate: _candidate,
		...rest
	} = current;
	return patch === null
		? rest
		: {
				...rest,
				existing_system: {
					schema_version: 1,
					name: "",
					inverter_power_kw: null,
					keep_inverter: false,
					...existingSystem(current),
					...patch,
				},
			};
}

export function retainsUnverifiedInverter(inputs: JsonObject): boolean {
	if (existingSystem(inputs)?.keep_inverter !== true) return false;
	const primary = equipmentDraft(
		hasPlant(inputs)
			? (readPlantDraft(inputs).units[0]?.inputs ?? inputs)
			: inputs,
	);
	const use = primary.equipment_use as EquipmentUse | null | undefined;
	return !(
		typeof primary.inverter_product_id === "number" &&
		primary.inverter_product_id > 0 &&
		use?.inverter === "retain"
	);
}

/** Keep an explicit use change and the installation declaration in one edit.
 * The first system owns the installed inverter. A checkbox alone cannot
 * establish the identity of a previously proposed replacement. */
export function editInverterIntent(
	current: JsonObject,
	intent: PartUse | null,
	declarationOnly = false,
): JsonObject {
	const declared = changeExistingSystem(
		current,
		intent === null ? null : { keep_inverter: intent === "retain" },
	);
	const plant = hasPlant(current) ? readPlantDraft(current) : null;
	const source = plant?.units[0]?.inputs ?? current;
	const setup = equipmentDraft(source);
	const use = setup.equipment_use as EquipmentUse | null | undefined;
	const retained = use?.inverter === "retain";
	const clear = declarationOnly && retained !== (intent === "retain");
	if (declarationOnly && (!clear || setup.inverter_product_id == null))
		return declared;
	const inverter = clear ? "new" : (intent ?? "new");
	const battery = use?.battery ?? "new";
	const hardware = changeEquipment(source, {
		...(clear && { inverter_product_id: null }),
		equipment_use:
			inverter === "new" && battery === "new" ? null : { inverter, battery },
	});
	const updated = plant
		? plantInputs(current, {
				...plant,
				units: plant.units.map((unit, index) =>
					index === 0 ? { ...unit, inputs: hardware } : unit,
				),
			})
		: hardware;
	return invalidateEnergyReplay(
		applyEquipmentContext(declared, equipmentContext(updated)),
	);
}
