import type { Brief } from "./brief.ts";

export interface HomeSelection {
	code: string;
	use: NonNullable<Brief["project_use"]>;
	country: string | null;
	note: string;
}

// Carry the requested size as a range. It is not the capacity of an approved system.
export function readHomeSelection(
	code: string,
	utilityLabel = "Utility-scale storage",
): HomeSelection | null {
	const parts = code.split(".");
	if (parts.length !== 3) return null;
	const [usage, range, market] = parts;
	const use =
		usage === "residential"
			? "residential"
			: usage === "business" || usage === "utility"
				? "commercial"
				: null;
	const size =
		range === "15-60"
			? "15 – 60 kWh"
			: range === "100-522"
				? "100 – 522 kWh"
				: range === "1-5"
					? "1 – 5 MWh+"
					: null;
	if (
		!use ||
		!size ||
		!market ||
		!["AT", "DE", "CH", "DK", "NL-BE"].includes(market)
	)
		return null;
	return {
		code,
		use,
		country: market === "NL-BE" ? null : market,
		note: [
			usage === "utility" && utilityLabel,
			size,
			market === "NL-BE" && "NL / BE",
		]
			.filter(Boolean)
			.join(" · "),
	};
}
