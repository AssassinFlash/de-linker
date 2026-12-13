import type { JsonObject } from "../../data/protocol.ts";
import type { EquipmentCandidate } from "../../data/equipmentSearch.ts";
import { isPlantCandidate } from "../../data/equipmentSearch.ts";
import { __ } from "../../i18n.ts";

export const productName = (product: JsonObject | undefined) =>
	product
		? [product.brand, product.model]
				.filter((value) => typeof value === "string" && value)
				.join(" ") || __("Product identity not recorded", "linker-tools")
		: __("Product identity not recorded", "linker-tools");

export const systems = (item: EquipmentCandidate) =>
	isPlantCandidate(item)
		? item.plant.units
		: [{ id: "system", name: "", selection: item.selection }];

export function fitRank(item: EquipmentCandidate, backupEnergy: number | null) {
	if (item.status === "violated" || item.demand?.status === "violated")
		return 3;
	if (backupEnergy !== null) {
		if (typeof item.usable_energy_kwh !== "number") return 2;
		if (item.usable_energy_kwh < backupEnergy) return 3;
	}
	return item.status === "satisfied" &&
		(item.demand === undefined || item.demand.status === "satisfied")
		? 0
		: 1;
}

export function compareFit(
	left: EquipmentCandidate,
	right: EquipmentCandidate,
	backupEnergy: number | null,
) {
	const rank = fitRank(left, backupEnergy) - fitRank(right, backupEnergy);
	if (rank) return rank;
	const distances = (candidate: EquipmentCandidate) => {
		const targets = isPlantCandidate(candidate)
			? candidate.plant.requirements
			: candidate.selection;
		const pv =
			typeof targets.pv_dc_kw === "number" && targets.pv_dc_kw > 0
				? targets.pv_dc_kw
				: 0;
		const load =
			typeof targets.required_discharge_ac_kw === "number"
				? targets.required_discharge_ac_kw
				: 0;
		const kw = Math.max(pv, load);
		const kwh = Math.max(
			backupEnergy ?? 0,
			typeof targets.required_usable_kwh === "number"
				? targets.required_usable_kwh
				: 0,
		);
		const ac = candidate.nominal_ac_kw,
			energy = candidate.usable_energy_kwh;
		return [
			kw ? (typeof ac === "number" ? Math.abs(ac - kw) : Infinity) : 0,
			kw && typeof ac === "number" && ac < kw ? 1 : 0,
			kwh
				? typeof energy === "number"
					? Math.abs(energy - kwh)
					: Infinity
				: 0,
		];
	};
	const a = distances(left),
		b = distances(right);
	for (const [i, value] of a.entries()) {
		if (value !== b[i]) return value < b[i]! ? -1 : 1;
	}
	return 0;
}

/** Scope each lookup to the immutable catalog shipped with the corresponding run. */
export function candidateCatalog(search: JsonObject | null) {
	const products = new Map<number, JsonObject>();
	for (const item of (search?.products ?? []) as JsonObject[]) {
		if (typeof item.canonical_product_id === "number")
			products.set(item.canonical_product_id, item);
	}
	return products;
}
