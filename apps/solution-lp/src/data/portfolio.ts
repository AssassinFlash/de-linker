import type { PortfolioFamily, SubsystemRole } from "./portfolio/types.ts";
import { goodweSystems } from "./portfolio/goodweSystems.ts";
import { goodweIntegration } from "./portfolio/goodweIntegration.ts";
import { saj } from "./portfolio/saj.ts";
import { pylontech } from "./portfolio/pylontech.ts";
import { metering } from "./portfolio/metering.ts";
export type {
	PortfolioFamily,
	SubsystemRole,
	EngineeringMatrixTable,
} from "./portfolio/types.ts";
export { ENGINEERING_MATRICES } from "./portfolio/engineeringMatrices.ts";

// The third filter combines Pylontech storage with metering accessories.
// A filter group must never substitute for the manufacturer on an inquiry.
const groups = {
	GoodWe: [...goodweSystems, ...goodweIntegration],
	SAJ: saj,
	Pylontech: [...pylontech, ...metering],
};
export type BrandKey = "all" | keyof typeof groups;
export const PORTFOLIO_FAMILIES: PortfolioFamily[] =
	Object.values(groups).flat();

export function familyLabel(family: PortfolioFamily): string {
	const model = family.chipLabel || family.models[0];
	return model.startsWith(family.brand + " ")
		? model
		: family.brand + " " + model;
}

export function matchingFamilies(
	brand: BrandKey,
	role: SubsystemRole,
): PortfolioFamily[] {
	const accepts = (family: PortfolioFamily) =>
		role === "all" || family.role === role;
	if (brand !== "all") return groups[brand].filter(accepts);
	const rows = Object.values(groups).map((items) => items.filter(accepts));
	const result: PortfolioFamily[] = [];
	const count = Math.max(...rows.map((items) => items.length));
	for (let i = 0; i < count; i++) {
		for (const items of rows) if (items[i]) result.push(items[i]);
	}
	return result;
}
