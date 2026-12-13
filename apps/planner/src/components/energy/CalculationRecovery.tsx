import {
	plantEnergyInputs,
	plantEnergyParts,
} from "../../domain/plantEnergy.ts";
import { readObject } from "../../data/readProtocol.ts";
import {
	DC_MODEL,
	restoreDcConditions,
	readDcLossScenario,
} from "../../domain/dcEnergy.ts";
import { useEffect, useRef } from "react";
import { isDirty, sameJson } from "../../domain/draft.ts";
import {
	BATTERY_FIELDS,
	readScenarioDraft,
	readBatteryParameters,
	scenarioInputs,
} from "../../domain/energyScenario.ts";
import { ApiError } from "../../data/protocol.ts";
import { readPlanningOperation } from "../../data/planningProtocol.ts";
import {
	readEquipmentPlant,
	equipmentContext,
} from "../../domain/equipmentPlant.ts";
import type { PlanningIntent } from "../../data/PlanningIntentStore.ts";
import { __, sprintf } from "../../i18n.ts";
import { Notice } from "../Notice.tsx";

import type { CalculationPanel } from "./calculation.ts";
import type { Scenario } from "./useScenario.ts";

export function CalculationRecovery({
	draft,
	client,
	session,
	operations,
	route,
	edit,
	blocked,
	syntaxValid,
	setError,
	scenario,
	flush,
}: CalculationPanel & {
	scenario: Scenario;
	flush: () => Promise<boolean>;
}) {
	const {
		jointContext,
		joint,
		setup,
		setupDocument,
		selections,
		equipmentSelection,
	} = scenario;
	const { runs } = route;
	const lifetime = useRef(0);
	useEffect(
		() => () => {
			lifetime.current++;
		},
		[draft.baseline.id, session.query_scope],
	);
	const dirty = isDirty(draft);
	const unconfirmed = operations.records.filter(
		(record) => record.resultId === null,
	);
	async function recover(record: PlanningIntent) {
		if (
			blocked ||
			!syntaxValid ||
			operations.busy ||
			!client.isCurrentScope(session.query_scope)
		)
			return;
		const instance = lifetime.current;
		setError(null);
		try {
			if (record.path !== "battery/scenario") {
				const reply = await operations.retry(record);
				if (
					reply &&
					"run" in reply &&
					instance === lifetime.current &&
					client.isCurrentScope(session.query_scope)
				) {
					runs.accepted(reply.run);
				}
				return;
			}

			const command = readPlanningOperation(record.path, record.body),
				parameters =
					readObject(command.parameters).model === DC_MODEL
						? readDcLossScenario(command.parameters)
						: readBatteryParameters(command.parameters),
				dc = parameters.model === DC_MODEL;
			// Confirm the original receipt before deciding whether it can be applied.
			const reply = await operations.retry(record);
			if (
				!reply ||
				reply.path !== "battery/scenario" ||
				instance !== lifetime.current ||
				!client.isCurrentScope(session.query_scope)
			)
				return;
			if (command.equipment_unit_id !== undefined) {
				if (
					!jointContext.value ||
					!dc ||
					command.expected_revision !== draft.baseline.revision ||
					!sameJson(
						equipmentContext(draft.history.current),
						equipmentContext(draft.baseline.inputs),
					)
				)
					throw new ApiError(409, "product_evidence_changed");
				const { setup: current } = jointContext.value;
				const plant = readEquipmentPlant(draft.history.current.equipment_plant);
				const unit = current.units.find(
						(u) => u.unit_id === command.equipment_unit_id,
					),
					hardware = plant.units.find(
						(u) => u.id === command.equipment_unit_id,
					);
				if (
					!unit ||
					!hardware ||
					!sameJson(
						plantEnergyParts(
							current,
							selections,
							plant,
							draft.history.current,
						).parameters.get(unit.unit_id),
						parameters,
					)
				)
					throw new ApiError(409, "scenario_changed");
				const next = {
					...current,
					units: current.units.map((u) =>
						u.unit_id === unit.unit_id
							? {
									...u,
									settings: {
										...u.settings,
										battery_binding: {
											asset_id: reply.asset.id,
											parameters,
											source_note: String(command.source_note),
											equipment_selection: hardware.selection,
										},
									},
								}
							: u,
					),
				};
				if (
					!edit((inputs) => {
						if (
							!sameJson(inputs.energy_plant_setup, setupDocument) ||
							!sameJson(inputs.equipment_plant, plant)
						)
							throw new ApiError(409, "scenario_changed");
						return plantEnergyInputs(inputs, next);
					})
				)
					throw new ApiError(409, "scenario_changed");
				await flush();
				return;
			}
			if (!setup || joint) return;
			if (
				dc &&
				(dirty ||
					command.expected_revision !== draft.baseline.revision ||
					!sameJson(
						equipmentSelection,
						draft.baseline.inputs.equipment_selection,
					))
			) {
				setError(new ApiError(409, "product_evidence_changed"));
				return;
			}

			const restored = readScenarioDraft({
				...setup,
				coupling: dc ? "shared_dc" : "independent_ac",
				...(dc
					? {
							dc: {
								...restoreDcConditions(
									setup.dc,
									readDcLossScenario(parameters),
								),
								source_note: command.source_note,
								battery_port_id: parameters.battery_port_id,
								losses: Object.fromEntries(
									[
										"eta_bus_to_battery",
										"eta_battery_to_bus",
										"eta_store_charge",
										"eta_store_discharge",
										"eta_inverter_forward",
										"eta_inverter_reverse",
										"internal_aux_kw",
										"standing_loss_rate_per_hour",
									].map((key) => [key, parameters[key]]),
								),
							},
						}
					: {
							battery: Object.fromEntries(
								BATTERY_FIELDS.map((key) => [key, parameters[key]]),
							),
						}),
				...(dc ? {} : { source_note: command.source_note }),
				battery_binding: null,
			});
			const applied = edit((inputs) => {
				const current = restored;
				if (
					!sameJson(inputs.energy_scenario, setupDocument) ||
					!sameJson(
						inputs.equipment_selection,
						draft.history.current.equipment_selection,
					)
				)
					throw new Error("scenario_changed");
				return scenarioInputs(inputs, {
					...current,
					battery_binding: {
						asset_id: reply.asset.id,
						parameters,
						source_note: dc ? parameters.source_note : restored.source_note,
						...(dc && equipmentSelection
							? { equipment_selection: equipmentSelection }
							: {}),
					},
				});
			});
			if (!applied) throw new ApiError(409, "scenario_changed");
			await flush();
		} catch (cause) {
			if (client.isCurrentScope(session.query_scope)) setError(cause);
		}
	}

	return (
		<>
			{operations.storageFailed && (
				<Notice error>
					<p>
						{__(
							"This browser could not save or read the information needed to recover calculation requests. New requests are paused until this is available.",
							"linker-tools",
						)}
					</p>
					<button
						type="button"
						className="sc-text-button"
						onClick={operations.refresh}
					>
						{__("Check browser storage", "linker-tools")}
					</button>
				</Notice>
			)}
			{operations.records.length > 0 && (
				<details
					className="sc-disclosure sc-energy-recovery sc-work-panel"
					open={unconfirmed.length > 0}
				>
					<summary>{__("Stored requests", "linker-tools")}</summary>
					{unconfirmed.length > 0 && (
						<p role="status">
							{__(
								"Recover the stored request below before starting a new calculation or report.",
								"linker-tools",
							)}
						</p>
					)}
					<p>
						{__(
							"Retrying a calculation uses its original request and saved input revision. Restoring storage settings replaces those settings in your open draft.",
							"linker-tools",
						)}
					</p>
					{operations.records.map((record) => (
						<div
							key={record.scope + record.path + record.key}
							className="sc-energy-recovery-row"
						>
							<span>
								{record.path === "battery/scenario"
									? __("Saved storage settings", "linker-tools")
									: record.path === "draft/apply"
										? sprintf(
												__(
													"Product transfer · input revision %d",
													"linker-tools",
												),
												Number(
													readPlanningOperation(record.path, record.body)
														.expected_revision,
												),
											)
										: sprintf(
												__("Calculation request · revision %d", "linker-tools"),
												Number(
													readPlanningOperation(record.path, record.body)
														.expected_revision,
												),
											)}
							</span>
							<button
								type="button"
								className="sc-button"
								disabled={operations.busy || blocked || !syntaxValid}
								onClick={() => void recover(record)}
							>
								{record.path === "battery/scenario"
									? __("Restore and retry storage settings", "linker-tools")
									: record.path === "draft/apply"
										? __("Retry transfer", "linker-tools")
										: __("Retry original calculation request", "linker-tools")}
							</button>
							<button
								type="button"
								className="sc-text-button"
								disabled={operations.busy || operations.checking}
								onClick={() => void operations.discard(record)}
							>
								{__("Discard stored request", "linker-tools")}
							</button>
							{record.resultId !== null && (
								<button
									type="button"
									className="sc-text-button"
									disabled={operations.busy || operations.checking}
									onClick={() => void operations.dismissAcknowledged(record)}
								>
									{__("Dismiss confirmed request", "linker-tools")}
								</button>
							)}
						</div>
					))}
				</details>
			)}
		</>
	);
}
