import type {
	ArchitectInputs,
	ArchitectResult,
	MatchedOption,
} from "./rlmEngine.ts";
import type { Lang } from "./systems.ts";

export interface Selection {
	title: string;
	requirements?: string;
}

export function attachEstimate(
	lang: Lang,
	site: ArchitectInputs,
	result: ArchitectResult,
	chosen: MatchedOption | null,
) {
	const de = lang === "de";
	const power = chosen?.totalKw ?? result.recPowerKw;
	const title = chosen
		? `${chosen.units}x ${chosen.system.brand} ${chosen.system.model} (${chosen.totalKw} kW / ${chosen.totalNetKwh} kWh)`
		: de
			? "Technische Prüfung ohne Geräteauswahl"
			: "Engineering review without equipment selection";
	const goal = {
		peak: de ? "Lastspitzenkappung" : "Peak shaving",
		ev: de ? "Ladeinfrastruktur" : "EV charging",
		ups: de ? "Ersatzstrom" : "Backup power",
		pv14a: de ? "PV-Eigenverbrauch" : "Solar self-consumption",
	}[site.goal];
	const requirements = [
		goal,
		`${de ? "Trafo" : "Transformer"} ${site.trafoKva} kVA`,
		`${de ? "Lastspitze" : "Peak"} ${site.peakKw} kW`,
		`PV ${site.existingPvKwp} kWp`,
		(site.requireSts || site.goal === "ups") && "STS < 20 ms",
		site.requireDcPv && "DC-PV (MPPT)",
		site.requireLowNoise && "≤ 65 dB",
		result.profileSummary,
	]
		.filter(Boolean)
		.join(", ");
	return {
		country: site.country,
		scale: power < 135 ? "30-135kw" : power <= 500 ? "135-500kw" : "500kw-5mwh",
		selection: { title, requirements },
	};
}

// Editing a site or choosing another device requires attaching its estimate again.
// Do not erase an independent inquiry from the portfolio or the buyer's own notes.
export function detachEstimate<T extends { selection?: Selection }>(form: T) {
	return form.selection?.requirements
		? { ...form, selection: undefined, estimateRemoved: true }
		: form;
}

export function selectionText(selection?: Selection) {
	return [selection?.title, selection?.requirements]
		.filter(Boolean)
		.join(" · ");
}

export function inquiryText(
	form: { selection?: Selection; notes: string },
	fallback = "",
) {
	return {
		attached_blueprint: form.selection?.title ?? fallback,
		notes: [form.selection?.requirements, form.notes]
			.filter(Boolean)
			.join("\n"),
	};
}
