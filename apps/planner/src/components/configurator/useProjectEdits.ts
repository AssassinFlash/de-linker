import { useCallback, useEffect, useRef } from "react";
import type { JsonObject } from "../../data/protocol.ts";
import { editDraft, undoDraft, sameJson } from "../../domain/draft.ts";
import {
	needsComparisonModels,
	restoreComparisonModels,
	sameEquipmentDemand,
} from "../../domain/currentCalculation.ts";
import { invalidateEnergyReplay } from "../../domain/energyScenario.ts";
import { dropGeometricRoofAc } from "../../domain/profiles.ts";
import type { ProjectEditor } from "./workbench.ts";

/** All project edits, including undo, pass through the same evidence and roof-save rules. */
export function useProjectEdits(
	editor: ProjectEditor,
	comparisonInputs: JsonObject | undefined,
	projectWritesBlocked: boolean,
	unconfirmedOperation: boolean,
) {
	const { session, client, step, controller, latest, setError } = editor;
	const { draft, update } = controller;
	const requestedRoofSave = useRef<JsonObject | null>(null);
	const attemptedRoofSave = useRef<JsonObject | null>(null);
	useEffect(() => {
		if (
			step !== "solar" ||
			!draft ||
			projectWritesBlocked ||
			unconfirmedOperation
		)
			return;
		const inputs = draft.history.current;
		const recoverRoofSave =
			controller.recovered &&
			draft.pending &&
			!sameJson(inputs.geometry, draft.baseline.inputs.geometry);
		if (requestedRoofSave.current !== inputs && !recoverRoofSave) return;
		if (attemptedRoofSave.current === inputs) return;
		attemptedRoofSave.current = inputs;
		void controller.save().catch(setError);
	});
	const edit = useCallback(
		(operation: (inputs: JsonObject) => JsonObject): boolean => {
			if (
				!client.isCurrentScope(session.query_scope) ||
				!latest.current ||
				latest.current.pending ||
				latest.current.conflict
			)
				return false;
			let applied = false;
			const next = update((previous) => {
				const before = previous.history.current;
				const legacy = needsComparisonModels(before);
				const restored =
					comparisonInputs && legacy
						? restoreComparisonModels(before, comparisonInputs)
						: before;
				const after = operation(restored);
				const sameChoice = sameJson(
					after.equipment_candidate,
					before.equipment_candidate,
				);
				// The adopted run is the source of the original preferences. Do not
				// discard that reference before recovering them.
				if (
					legacy &&
					!comparisonInputs &&
					(!sameChoice || !sameEquipmentDemand(restored, after))
				)
					return previous;
				applied = true;
				if (
					after.equipment_candidate != null &&
					sameChoice &&
					!sameEquipmentDemand(restored, after)
				) {
					const { equipment_candidate: _stale, ...inputs } = after;
					return editDraft(previous, inputs);
				}
				return editDraft(previous, after);
			});
			latest.current = next;
			return next !== null && applied;
		},
		[client, comparisonInputs, session.query_scope, update],
	);
	function editHistory(operation: typeof undoDraft) {
		const before = latest.current?.history.current;
		const after = update(operation)?.history.current;
		if (
			step === "solar" &&
			before &&
			after &&
			!sameJson(before.geometry, after.geometry)
		)
			requestedRoofSave.current = after;
	}
	const editWiring = useCallback(
		(operation: (inputs: JsonObject) => JsonObject) =>
			edit((inputs) =>
				invalidateEnergyReplay(dropGeometricRoofAc(operation(inputs))),
			),
		[edit],
	);

	return { edit, editHistory, editWiring, requestedRoofSave };
}
