import type { CountryCode, Lang } from "./data/systems";

type LandingConfig = {
	lang: Lang;
	assetBaseUrl: string;
	arrivalUrl: string;
	inquiryUrl: string;
};

declare global {
	interface Window {
		linkerSolutionLpConfig: LandingConfig;
		linkerTrack?: (event: string, fields: Record<string, string>) => void;
		revisitCkyConsent?: () => void;
	}
}

export const config = window.linkerSolutionLpConfig;

export function lpAsset(path: string): string {
	return config.assetBaseUrl + path.replace(/^assets\//, "");
}

export function otherLanguageUrl(): string {
	return (
		(config.lang === "de"
			? "/commercial-energy-storage/"
			: "/de/gewerbespeicher-systeme/") + window.location.search
	);
}

const clicks = ["gclid", "gbraid", "wbraid"] as const;
const campaigns = [
	"utm_source",
	"utm_medium",
	"utm_campaign",
	"utm_id",
	"utm_term",
	"utm_content",
] as const;

function captureAttribution(query: string) {
	const params = new URLSearchParams(query);
	const values: Record<string, string> = {};
	for (const key of clicks) {
		const value = params.get(key);
		if (value && /^[a-zA-Z0-9._~-]{1,128}$/.test(value)) values[key] = value;
	}
	for (const key of campaigns) {
		const value = params.get(key);
		const limit = ["utm_campaign", "utm_term", "utm_content"].includes(key)
			? 190
			: 128;
		if (
			value &&
			[...value].length <= limit &&
			!/[\u0000-\u001f\u007f-\u009f]/u.test(value)
		)
			values[key] = value;
	}
	return values;
}

// Scoped to this document's lifetime, including when browser storage is unavailable.
const attribution = captureAttribution(window.location.search);

export function recordArrival() {
	const [navigation] = performance.getEntriesByType(
		"navigation",
	) as PerformanceNavigationTiming[];
	if (navigation?.type === "reload" || navigation?.type === "back_forward")
		return;
	const clickKind =
		clicks.find((key) => attribution[key]) ||
		(campaigns.some((key) => attribution[key]) ? "utm_only" : "direct");
	void fetch(config.arrivalUrl, {
		method: "POST",
		credentials: "omit",
		referrerPolicy: "origin",
		keepalive: true,
		headers: { "Content-Type": "application/json" },
		body: JSON.stringify({ surface: config.lang, click_kind: clickKind }),
	}).catch(() => {
		// Aggregate arrival reporting does not interrupt a visitor's form.
	});
}

export function trackStart(event: FocusEvent) {
	const input = event.target;
	if (
		!(input instanceof HTMLElement) ||
		!input.matches(
			'form[data-lp-form] :is(input:not([type="hidden"]), select, textarea)',
		)
	)
		return;
	document.removeEventListener("focusin", trackStart);
	window.linkerTrack?.("form_start", { lead_surface: "lp_" + config.lang });
}

export type SourceSlot =
	| "desk_form"
	| "drawer_form"
	| "side_card"
	| "exit_modal"
	| "concierge_popover";

export interface InquiryFields {
	source_slot: SourceSlot;
	scale: string;
	country: CountryCode;
	work_email: string;
	name_company: string;
	notes: string;
	attached_blueprint: string;
	gdpr: boolean;
	website: string;
	attachment?: File;
}

export async function submitInquiry({
	attachment,
	country,
	gdpr,
	...fields
}: InquiryFields): Promise<string> {
	const body = new FormData();
	const values = {
		...fields,
		...attribution,
		surface: config.lang,
		country: country === "EU" ? "OTHER" : country,
		gdpr: gdpr ? "1" : "0",
		landing_path: location.pathname,
	};
	for (const [key, value] of Object.entries(values)) body.set(key, value);
	if (attachment) body.set("attachment", attachment);
	const fallback =
		config.lang === "de"
			? "Die Anfrage konnte nicht gesendet werden. Bitte versuchen Sie es erneut."
			: "Your inquiry could not be sent. Please try again.";
	let result;
	try {
		const response = await fetch(config.inquiryUrl, {
			method: "POST",
			credentials: "same-origin",
			referrerPolicy: "origin",
			body,
		});
		result = await response.json();
		if (
			response.status !== 200 ||
			result?.ok !== true ||
			typeof result.reference !== "string" ||
			!result.reference
		) {
			throw new Error(
				typeof result?.message === "string" ? result.message : fallback,
			);
		}
	} catch (error) {
		throw new Error(
			error instanceof TypeError ||
				error instanceof SyntaxError ||
				!(error instanceof Error)
				? fallback
				: error.message,
		);
	}
	window.linkerTrack?.("generate_lead", { lead_surface: "lp_" + config.lang });
	return result.reference;
}
