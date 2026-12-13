import { ApiError, type JsonObject } from "./protocol.ts";
import type { readEquipmentProducts } from "./equipmentProducts.ts";
import {
	isPlantCandidate,
	type EquipmentCandidate,
} from "./equipmentSearch.ts";
import { sameEquipmentDemand } from "../domain/currentCalculation.ts";
import { adoptPlantCandidate } from "../domain/plantSearch.ts";
import {
	checkRetainedEquipment,
	comparisonModels,
	changeEquipment,
	equipmentDraft,
} from "../domain/equipment.ts";

/** A saved search and the current comparison use the same ownership-checked inputs
 * and current WooCommerce revisions before adopting equipment into the draft. */
export function projectCandidate(
	snapshot: JsonObject,
	frozen: JsonObject,
	products: ReturnType<typeof readEquipmentProducts>,
	candidate: EquipmentCandidate,
	runId: string,
): JsonObject {
	if (!products.prepared) throw new ApiError(409, "product_evidence_changed");
	if (!sameEquipmentDemand(snapshot, frozen))
		throw new ApiError(409, "equipment_selection_changed");
	const choice = {
		run_id: runId,
		candidate_id: candidate.id,
		assessment_sha256: candidate.assessment_sha256,
	};
	let next: JsonObject;
	if (isPlantCandidate(candidate))
		next = adoptPlantCandidate(
			snapshot,
			candidate.plant,
			products.products,
			choice,
			frozen,
		);
	else {
		if (
			Object.entries(candidate.selection.product_revisions).some(
				([id, revision]) =>
					!products.products.some(
						(p) => String(p.id) === id && p.product_revision === revision,
					),
			)
		)
			throw new ApiError(409, "product_evidence_changed");
		checkRetainedEquipment(equipmentDraft(snapshot), candidate.selection);
		const { product_revisions: _revisions, ...selection } = candidate.selection;
		next = {
			...changeEquipment(snapshot, {
				...selection,
				comparison_models: comparisonModels(equipmentDraft(frozen)),
			}),
			equipment_selection: candidate.selection,
			equipment_candidate: choice,
		};
	}

	return next;
}
