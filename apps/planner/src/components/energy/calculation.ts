import { readObject } from "../../data/readProtocol.ts";
import type { Draft } from "../../domain/draft.ts";
import { readEnergyInputs } from "../../domain/energyScenario.ts";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { JsonObject, Session } from "../../data/protocol.ts";
import type { EnergyView } from "../../data/plannerLocation.ts";
import type { usePlanningOperations } from "../../data/usePlanningOperations.ts";
import type { RunOperation } from "../../data/planningProtocol.ts";
import type { useEnergyRoute } from "../../data/useEnergyRoute.ts";

export type ProjectCalculation = {
	draft: Draft;
	client: PlannerClient;
	session: Session;
	recheck: () => void;
	locale: string;
	active: boolean;
	blocked: boolean;
	edit: (operation: (inputs: JsonObject) => JsonObject) => boolean;
	operations: ReturnType<typeof usePlanningOperations>;
	route: ReturnType<typeof useEnergyRoute>;
};

export type CalculationPanel = ProjectCalculation & {
	view: EnergyView;
	syntaxValid: boolean;
	setError: (error: unknown) => void;
	submit: (path: RunOperation, fields?: JsonObject) => Promise<void>;
};

export function confirmedBatteries(inputs: JsonObject) {
	try {
		const plant = inputs.energy_plant;
		if (plant && Array.isArray(readObject(plant).units)) {
			return (readObject(plant).units as readonly JsonObject[]).map((u) =>
				String(u.battery_parameters_asset_id),
			);
		}
		return [readEnergyInputs(inputs.energy_replay).battery_parameters_asset_id];
	} catch {
		return [];
	}
}
