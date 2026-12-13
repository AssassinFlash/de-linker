import {
	PLANT_ENERGY_TASK,
	DC_PLANT_ENERGY_TASK,
	plantEnergyTask,
	plantEnergyDraft,
	plantEnergyEquipment,
} from "../../domain/plantEnergy.ts";
import { useMemo } from "react";
import type { Draft } from "../../domain/draft.ts";
import {
	isStorageOnly,
	isPvOnly,
	emptyScenario,
	readScenarioDraft,
} from "../../domain/energyScenario.ts";
import { readSelections } from "../../domain/profiles.ts";
import type { Session } from "../../data/protocol.ts";
import { hasPlant } from "../../domain/equipmentPlant.ts";
import {
	readEquipmentSelection,
	equipmentDraft,
} from "../../domain/equipment.ts";
import { readSolarSetup } from "../../domain/solarSetup.ts";

export function useScenario(draft: Draft, session: Session) {
	const storageOnly = isStorageOnly(draft.history.current);
	const pvOnly = isPvOnly(draft.history.current);
	const joint = hasPlant(draft.history.current);
	const jointContext = useMemo(() => {
		if (!joint) return { value: null, error: null };
		try {
			const plant = plantEnergyEquipment(draft.history.current);
			return {
				value: { plant, setup: plantEnergyDraft(draft.history.current, plant) },
				error: null,
			};
		} catch (error) {
			return { value: null, error };
		}
	}, [
		joint,
		draft.history.current.brief,
		draft.history.current.equipment_plant,
		draft.history.current.equipment_plant_setup,
		draft.history.current.energy_plant_setup,
	]);
	const jointTask =
		!pvOnly && jointContext.value
			? plantEnergyTask(jointContext.value.setup)
			: PLANT_ENERGY_TASK;
	const jointAvailable =
		session.runtime.models[
			jointTask === DC_PLANT_ENERGY_TASK ? "plant_dc_replay" : "plant_replay"
		] === jointTask;

	const parsed = useMemo(() => {
		try {
			return {
				value:
					draft.history.current.energy_scenario === undefined
						? emptyScenario()
						: readScenarioDraft(draft.history.current.energy_scenario),
				error: null,
			};
		} catch (error) {
			return { value: null, error };
		}
	}, [draft.history.current.energy_scenario]);
	const converterIds = useMemo(() => {
		try {
			return readSolarSetup(draft.history.current).pv.converters.map(
				(c) => c.id,
			);
		} catch {
			return [];
		}
	}, [draft.history.current.solar_setup]);
	const setupDocument = joint
		? draft.history.current.energy_plant_setup
		: draft.history.current.energy_scenario;
	const equipmentSelection = useMemo(() => {
		try {
			return readEquipmentSelection(draft.history.current.equipment_selection);
		} catch {
			return null;
		}
	}, [draft.history.current.equipment_selection]);
	const equipmentForEditing = useMemo(() => {
		try {
			const current = equipmentDraft(draft.history.current);
			return typeof current.inverter_product_id === "number" ? current : null;
		} catch {
			return null;
		}
	}, [
		draft.history.current.equipment_setup,
		draft.history.current.equipment_selection,
		draft.history.current.equipment_requirements,
		draft.history.current.brief,
	]);
	const setup = parsed.value,
		currentSetup = joint ? (jointContext.value?.setup ?? null) : setup,
		selections = readSelections(draft.history.current.profile_selections);
	const sharedDc =
		!pvOnly &&
		(currentSetup?.coupling === "shared_dc" ||
			currentSetup?.coupling === "plant_shared_dc");
	const pvInactive =
		storageOnly ||
		Boolean(
			currentSetup &&
			!sharedDc &&
			currentSetup.schedule.length > 0 &&
			currentSetup.schedule.every((period) => period.pv_enabled === false),
		);

	return {
		storageOnly,
		pvOnly,
		joint,
		jointContext,
		jointAvailable,
		parsed,
		converterIds,
		setupDocument,
		equipmentSelection,
		equipmentForEditing,
		setup,
		currentSetup,
		selections,
		sharedDc,
		pvInactive,
	};
}
export type Scenario = ReturnType<typeof useScenario>;
