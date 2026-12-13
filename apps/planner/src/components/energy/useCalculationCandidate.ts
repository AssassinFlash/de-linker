import { readObject } from "../../data/readProtocol.ts";
import { useEffect, useRef } from "react";
import { sameJson } from "../../domain/draft.ts";
import {
	emptyScenario,
	useEquipmentCapacity,
	readScenarioDraft,
	scenarioInputs,
} from "../../domain/energyScenario.ts";
import { ApiError } from "../../data/protocol.ts";
import { readRunInputs } from "../../data/planningProtocol.ts";
import {
	hasPlant,
	equipmentContext,
	applyEquipmentContext,
} from "../../domain/equipmentPlant.ts";
import { projectCandidate } from "../../data/projectCandidate.ts";
import { readEquipmentProducts } from "../../data/equipmentProducts.ts";
import { isPlantCandidate } from "../../data/equipmentSearch.ts";
import type { EquipmentCandidate } from "../../data/equipmentSearch.ts";

import type { CalculationPanel } from "./calculation.ts";
/** A historical search can populate the scenario only against its original demand. */
export function useCalculationCandidate({
	client,
	session,
	draft,
	edit,
	blocked,
	route,
	setError,
}: CalculationPanel) {
	const { runs, chooseView } = route;
	const projectId = draft.baseline.id;
	const lifetime = useRef(0);
	useEffect(
		() => () => {
			lifetime.current++;
		},
		[projectId, session.query_scope, runs.runId, route.view],
	);
	return async function applyEquipment(candidate: EquipmentCandidate) {
		const selectedRun = runs.run.data;
		if (
			!selectedRun ||
			selectedRun.project_id !== projectId ||
			blocked ||
			draft.pending ||
			draft.conflict
		)
			return;
		const snapshot = draft.history.current,
			instance = lifetime.current;
		if (hasPlant(snapshot) !== isPlantCandidate(candidate))
			throw new ApiError(422, "equipment_plant_single_candidate");
		const current = readEquipmentProducts(
			await client.query(
				"products/current",
				{ schema_version: 1 },
				session.query_scope,
			),
		);
		const demandInputs = readRunInputs(
			await client.query(
				"runs/inputs",
				{
					schema_version: 1,
					project_id: projectId,
					run_id: selectedRun.id,
				},
				session.query_scope,
			),
			selectedRun,
		);
		if (
			!client.isCurrentScope(session.query_scope) ||
			instance !== lifetime.current
		)
			return;
		const next = projectCandidate(
			snapshot,
			demandInputs,
			current,
			candidate,
			selectedRun.id,
		);
		const replacement = equipmentContext(next);
		const applied = edit((inputs) => {
			if (!sameJson(inputs, snapshot))
				throw new ApiError(409, "equipment_selection_changed");
			const updated = applyEquipmentContext(inputs, replacement);
			if (
				!isPlantCandidate(candidate) &&
				typeof candidate.usable_energy_kwh === "number"
			) {
				const scenario =
					updated.energy_scenario === undefined
						? emptyScenario()
						: readScenarioDraft(updated.energy_scenario);
				if (candidate.demand?.metrics) {
					const initial = readObject(candidate.demand.metrics.stored_initial);
					return scenarioInputs(updated, {
						...scenario,
						battery: {
							...scenario.battery,
							usable_window_kwh: candidate.usable_energy_kwh,
						},
						initial_inventory: {
							pv_kwh: initial.pv_kwh as number,
							grid_kwh: initial.grid_kwh as number,
							initial_unknown_kwh: initial.initial_unknown_kwh as number,
							source_note: readObject(demandInputs.equipment_demand)
								.source_note as string,
						},
						battery_binding: null,
					});
				}
				return scenarioInputs(
					updated,
					useEquipmentCapacity(scenario, candidate.usable_energy_kwh),
				);
			}
			return updated;
		});
		if (!applied) throw new ApiError(409, "equipment_selection_changed");
		setError(null);
		chooseView("scenario");
	};
}
