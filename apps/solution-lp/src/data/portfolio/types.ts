export type SubsystemRole =
	"all" | "all-in-one" | "inverters" | "batteries" | "transfer" | "ems-ev";

export interface PortfolioFamily {
	id: string;
	brand: "GoodWe" | "SAJ" | "Pylontech" | "Chint";
	chipLabel?: string;
	role: Exclude<SubsystemRole, "all">;
	featuredDefault: boolean;
	img: string;
	fieldImg: string;
	skuCountLabel: { de: string; en: string };
	name: { de: string; en: string };
	roleBadge: { de: string; en: string };
	powerOrCap: { de: string; en: string };
	gridStatus: { de: string; en: string };
	models: string[];
	voltageAndCooling: { de: string; en: string };
	pairingChain: { de: string; en: string };
	engineeringNote: { de: string; en: string };
}

export interface EngineeringMatrixTable {
	id: string;
	tabLabel: { de: string; en: string };
	title: { de: string; en: string };
	subtitle: { de: string; en: string };
	columns: { de: string[]; en: string[] };
	rows: { de: string[][]; en: string[][] };
	footnote: { de: string; en: string };
}
