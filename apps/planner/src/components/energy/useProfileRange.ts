import {
	plantEnergyDraft,
	plantEnergyInputs,
	plantEnergyEquipment,
} from "../../domain/plantEnergy.ts";
import type { PlantEnergyDraft } from "../../domain/plantEnergy.ts";
import { useEffect, useRef, useState } from "react";
import { sameJson } from "../../domain/draft.ts";
import {
	isStorageOnly,
	isPvOnly,
	readScenarioDraft,
	scenarioInputs,
} from "../../domain/energyScenario.ts";
import type { ScenarioDraft } from "../../domain/energyScenario.ts";
import {
	readAsset,
	readPreview,
	readSelections,
} from "../../domain/profiles.ts";
import type { ProfileRole } from "../../domain/profiles.ts";
import { sharedProfileRange } from "../../domain/profileCoverage.ts";
import type { JsonObject } from "../../data/protocol.ts";
import { ApiError } from "../../data/protocol.ts";
import { hasPlant } from "../../domain/equipmentPlant.ts";

import type { CalculationPanel } from "./calculation.ts";
import type { Scenario } from "./useScenario.ts";

export function useProfileRange(
	{ draft, edit, client, session, recheck, setError }: CalculationPanel,
	{ currentSetup, joint, jointContext, selections, setup }: Scenario,
) {
	const [rangeBusy, setRangeBusy] = useState(false);
	const projectId = draft.baseline.id;
	const lifetime = useRef(0),
		rangeFlight = useRef<AbortController | null>(null);
	useEffect(
		() => () => {
			lifetime.current++;
			rangeFlight.current?.abort();
		},
		[projectId, session.query_scope],
	);
	async function applyRange() {
		if (
			!currentSetup ||
			rangeFlight.current ||
			!client.isCurrentScope(session.query_scope)
		)
			return;
		const controller = new AbortController(),
			instance = lifetime.current;
		rangeFlight.current = controller;
		setRangeBusy(true);
		setError(null);
		try {
			const profileRoles = (
				inputs: JsonObject,
				value: ScenarioDraft | PlantEnergyDraft,
			): ProfileRole[] => {
				const selected = readSelections(inputs.profile_selections).selected,
					dc =
						!isPvOnly(inputs) &&
						(value.coupling === "shared_dc" ||
							value.coupling === "plant_shared_dc"),
					inactive =
						isStorageOnly(inputs) ||
						(!dc &&
							value.schedule.every((period) => period.pv_enabled === false)),
					pvRoles: ProfileRole[] = inactive
						? []
						: joint && dc
							? (["pv_reference", "pv_available_ac"] as const).filter(
									(role) => !!selected[role],
								)
							: ["pv_available_ac"];
				return [
					...(value.schedule.some((period) => period.mode !== "outage")
						? ["gross_load" as const]
						: []),
					...pvRoles,
					...(value.aux_ac_kw == null ? ["aux_ac" as const] : []),
					...(value.schedule.some((period) => period.mode === "outage")
						? ["critical_load" as const]
						: []),
				];
			};
			const roles = profileRoles(draft.history.current, currentSetup);
			const ranges = await Promise.all(
				roles.map(async (role) => {
					const id = selections.selected[role];
					if (!id) throw new ApiError(422, "scenario_profiles_required");
					const asset = readAsset(
						await client.query(
							"assets/read",
							{ schema_version: 1, project_id: projectId, asset_id: id },
							session.query_scope,
							controller.signal,
						),
						projectId,
					);
					const preview = readPreview(
						await client.query(
							"profiles/preview",
							{
								schema_version: 1,
								project_id: projectId,
								asset_id: id,
								offset: 0,
								page_size: 1,
							},
							session.query_scope,
							controller.signal,
						),
						asset,
					);
					if (
						asset.id !== id ||
						(preview.measurement !== role &&
							!(
								role === "pv_reference" &&
								asset.purpose === "pvlib_reference_profile_v1" &&
								preview.measurement === "pv_available_ac"
							))
					)
						throw new ApiError(502, "profile_role_mismatch");
					return preview.summary;
				}),
			);
			if (
				instance !== lifetime.current ||
				!client.isCurrentScope(session.query_scope)
			)
				return;
			const range = sharedProfileRange(ranges);
			const applied = edit((inputs) => {
				if (hasPlant(inputs) !== joint)
					throw new ApiError(409, "scenario_changed");
				const selected = readSelections(inputs.profile_selections).selected;
				function applyRange<T extends ScenarioDraft | PlantEnergyDraft>(
					value: T,
				): T {
					if (
						!sameJson(profileRoles(inputs, value), roles) ||
						roles.some(
							(role) => selected[role] !== selections.selected[role],
						) ||
						!sameJson(
							value.schedule.map(({ id, start_utc, end_utc }) => ({
								id,
								start_utc,
								end_utc,
							})),
							currentSetup!.schedule.map(({ id, start_utc, end_utc }) => ({
								id,
								start_utc,
								end_utc,
							})),
						)
					)
						throw new ApiError(409, "scenario_changed");
					return {
						...value,
						schedule: value.schedule.map((period, index) => ({
							...period,
							...(index === 0 ? { start_utc: range.start_utc } : {}),
							...(index === value.schedule.length - 1
								? { end_utc: range.end_utc }
								: {}),
						})),
					};
				}
				return joint
					? plantEnergyInputs(
							inputs,
							applyRange(
								inputs.energy_plant_setup === undefined
									? jointContext.value!.setup
									: plantEnergyDraft(inputs, plantEnergyEquipment(inputs)),
							),
						)
					: scenarioInputs(
							inputs,
							applyRange(
								inputs.energy_scenario === undefined
									? setup!
									: readScenarioDraft(inputs.energy_scenario),
							),
						);
			});
			if (!applied) throw new ApiError(409, "scenario_changed");
		} catch (cause) {
			if (
				cause instanceof ApiError &&
				([401, 403].includes(cause.status) || cause.code === "session_changed")
			)
				recheck();
			if (
				instance === lifetime.current &&
				client.isCurrentScope(session.query_scope)
			)
				setError(cause);
		} finally {
			if (rangeFlight.current === controller) {
				rangeFlight.current = null;
				if (instance === lifetime.current) setRangeBusy(false);
			}
		}
	}

	return { rangeBusy, applyRange };
}
