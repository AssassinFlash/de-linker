import type {
	InstallationInputs,
	InstallationReview,
	InstallationMaterial,
} from "./installation.ts";
import geometryPolicy from "../contracts/geometry-policy.json" with { type: "json" };
import { ApiError } from "../data/protocol.ts";
import { readObject } from "../data/readProtocol.ts";
import { sameJson } from "./draft.ts";

/** Validate reported quantities and source bindings against the submitted declarations. */
export function readMaterialReview(
	rawReview: unknown,
	requested: InstallationInputs,
): InstallationReview["material_review"] {
	let materialReview: InstallationReview["material_review"];
	if (requested.materials !== undefined) {
		const review = readObject(rawReview);
		if (
			review.method !== "project_declared_installation_materials_v1" ||
			review.qualified !== false ||
			review.complete_bos !== false ||
			!Array.isArray(review.rows) ||
			review.rows.length !== requested.materials.length
		)
			throw new ApiError(502, "invalid_installation_review");
		const rows = review.rows.map((raw, i) => {
			const item = readObject(raw),
				expected = requested.materials![i]!;
			const status =
				expected.circuit_id === null
					? "not_linked"
					: requested.circuits.some((c) => c.id === expected.circuit_id)
						? "linked"
						: "circuit_unavailable";
			const {
				circuit_status,
				verification,
				comparison_result,
				mounting_quantity_result,
				...declaration
			} = item;
			if (
				!sameJson(declaration, expected) ||
				circuit_status !== status ||
				verification !== "not_assessed"
			)
				throw new ApiError(502, "invalid_installation_review");
			if (expected.mounting_quantity_basis) {
				const result = readObject(mounting_quantity_result);
				if (
					!["calculated", "layout_changed", "no_modules"].includes(
						String(result.status),
					)
				)
					throw new ApiError(502, "invalid_installation_review");
				if (result.status === "calculated") {
					const { array, per_module, per_segment, per_adjacency } =
						expected.mounting_quantity_basis;
					if (array.rows * array.columns > geometryPolicy.max_panels)
						throw new ApiError(502, "invalid_installation_review");
					const excluded = new Set(array.excluded_slots);
					let modules = 0,
						segments = 0;
					for (let row = 0; row < array.rows; row++) {
						let previous = false;
						for (let column = 0; column < array.columns; column++) {
							const present = !excluded.has(`${row}:${column}`);
							if (present) {
								modules++;
								if (!previous) segments++;
							}
							previous = present;
						}
					}
					if (
						!modules ||
						result.modules !== modules ||
						result.segments !== segments ||
						result.adjacencies !== modules - segments ||
						result.per_module !== per_module ||
						result.per_segment !== per_segment ||
						result.per_adjacency !== per_adjacency ||
						result.quantity !==
							modules * per_module +
								segments * per_segment +
								(modules - segments) * per_adjacency
					)
						throw new ApiError(502, "invalid_installation_review");
				} else if (result.quantity !== null)
					throw new ApiError(502, "invalid_installation_review");
			} else if (mounting_quantity_result !== undefined)
				throw new ApiError(502, "invalid_installation_review");
			if (expected.comparison) {
				const comparison = readObject(comparison_result);
				const statuses = [
					"within_recommendation",
					"outside_recommendation",
					"meets_minimum_values",
					"below_minimum_values",
					"unavailable",
					"circuit_or_instance_unavailable",
					"instance_mismatch",
					"product_unavailable",
					"fact_unavailable",
					"document_unavailable",
					"conditions_not_assessed",
					"conditions_not_confirmed",
					"conditions_changed",
					"scope_mismatch",
				];
				if (
					comparison.qualified !== false ||
					typeof comparison.status !== "string" ||
					!statuses.includes(comparison.status)
				)
					throw new ApiError(502, "invalid_installation_review");
				if (
					[
						"within_recommendation",
						"outside_recommendation",
						"meets_minimum_values",
						"below_minimum_values",
					].includes(comparison.status)
				) {
					const fact = readObject(comparison.fact),
						source = readObject(fact.source),
						spec = readObject(fact.specification),
						binding = expected.comparison;
					const circuit = requested.circuits.find(
						(c) => c.id === expected.circuit_id,
					);
					const instance = requested.instances.find(
						(d) => d.id === binding.instance_id,
					);
					if (
						!circuit ||
						!instance ||
						![circuit.start.instance_id, circuit.end.instance_id].includes(
							instance.id,
						) ||
						instance.product_id !== binding.product_id ||
						instance.product_revision !== binding.product_revision ||
						!binding.conditions_confirmed ||
						!sameJson(binding.circuit_context, {
							id: circuit.id,
							kind: circuit.kind,
							start: circuit.start,
							end: circuit.end,
						}) ||
						fact.id !== binding.fact_id ||
						source.product_id !== binding.product_id ||
						source.document_id !== binding.document_id ||
						source.document_revision !== binding.document_revision ||
						!Array.isArray(fact.conditions) ||
						fact.conditions.length
					)
						throw new ApiError(502, "invalid_installation_review");
					if (
						expected.kind === "earthing" &&
						circuit.kind === "protective_earth" &&
						fact.basis === "manufacturer_recommended_pe_conductor" &&
						spec.terminal_domain === "pe"
					) {
						const range = readObject(spec.recommended_conductor_mm2),
							value = binding.cross_section_mm2;
						if (
							typeof range.low !== "number" ||
							typeof range.high !== "number" ||
							value === null ||
							comparison.status !==
								(value >= range.low && value <= range.high
									? "within_recommendation"
									: "outside_recommendation")
						)
							throw new ApiError(502, "invalid_installation_review");
					} else if (
						expected.kind === "protection" &&
						circuit.kind === "ac" &&
						fact.basis === "manufacturer_minimum_rating" &&
						spec.terminal_domain === "ac"
					) {
						if (
							typeof spec.minimum_current_a !== "number" ||
							typeof spec.minimum_voltage_v !== "number" ||
							binding.rated_current_a === null ||
							binding.rated_voltage_v === null ||
							comparison.status !==
								(binding.rated_current_a >= spec.minimum_current_a &&
								binding.rated_voltage_v >= spec.minimum_voltage_v
									? "meets_minimum_values"
									: "below_minimum_values")
						)
							throw new ApiError(502, "invalid_installation_review");
					} else throw new ApiError(502, "invalid_installation_review");
				} else if (comparison.fact !== null)
					throw new ApiError(502, "invalid_installation_review");
			} else if (comparison_result !== undefined)
				throw new ApiError(502, "invalid_installation_review");
			return item as unknown as InstallationMaterial & {
				circuit_status: string;
				verification: "not_assessed";
				comparison_result?: { status: string; qualified: false; fact: unknown };
				mounting_quantity_result?: {
					status: "calculated" | "layout_changed" | "no_modules";
					quantity: number | null;
					modules?: number;
					segments?: number;
					adjacencies?: number;
					per_module?: number;
					per_segment?: number;
					per_adjacency?: number;
				};
			};
		});
		materialReview = { rows };
	} else if (rawReview !== undefined)
		throw new ApiError(502, "invalid_installation_review");
	return materialReview;
}
