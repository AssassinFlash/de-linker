import { inquiryAttempt } from "./inquiryAttempts.ts";
import type { CountryCode, Lang } from "./data/systems";

type LandingConfig = {
	lang: Lang;
	assetBaseUrl: string;
	arrivalUrl: string;
	inquiryUrl: string;
	turnstileEnabled: boolean;
};

declare global {
	interface Window {
		linkerSolutionLpConfig: LandingConfig;
		linkerTurnstile?: {
			mount: (
				node: HTMLElement,
				action: "lp_inquiry",
				onToken: (token: string, state?: "retrying") => void,
			) => () => void;
		};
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

// The form remains mounted during its exit animation. Disable it as soon as
// React detaches the verification ref, including when no widget is required.
export function verificationSlot(slot: HTMLDivElement | null) {
	if (!slot) return;
	const form = slot.closest("form");
	if (form) form.inert = false;
	return () => {
		if (form) form.inert = true;
		slot.dispatchEvent(new Event("cancel"));
	};
}

function verificationError() {
	return new Error(
		config.lang === "de"
			? "Die Überprüfung ist fehlgeschlagen. Bitte versuchen Sie es erneut oder schreiben Sie an sales@de-linker.com."
			: "Verification failed. Please try again or email sales@de-linker.com.",
	);
}

// Closing cancels preparation, including an ongoing file read. Once the
// request leaves the browser it owns the receipt even if the form closes.
async function prepareInquiry(
	form: HTMLFormElement,
	body: FormData,
	values: Parameters<typeof inquiryAttempt>[0],
	attachment?: File,
) {
	if (form.inert) throw verificationError();
	const slot = form.querySelector?.<HTMLElement>("[data-lp-verification]");
	const widget = window.linkerTurnstile;
	const controller = new AbortController();
	const { signal } = controller;
	const cancel = () => controller.abort(verificationError());
	const timer = setTimeout(cancel, 60_000);
	let dispose: (() => void) | undefined;
	slot?.addEventListener("cancel", cancel, { signal });
	form.addEventListener("input", cancel, { signal });
	form.addEventListener("change", cancel, { signal });
	const interrupted = new Promise<never>((_, reject) =>
		signal.addEventListener("abort", () => reject(signal.reason)),
	);
	try {
		if (config.turnstileEnabled) {
			const proof = new Promise<string>((resolve, reject) => {
				if (!widget || !slot) {
					reject(verificationError());
					return;
				}
				dispose = widget.mount(slot, "lp_inquiry", (token, state) => {
					if (token) resolve(token);
					else if (state !== "retrying") cancel();
				});
				slot.scrollIntoView?.({ block: "nearest" });
			});
			body.set(
				"cf-turnstile-response",
				await Promise.race([proof, interrupted]),
			);
		}
		return await Promise.race([
			inquiryAttempt(values, attachment, signal),
			interrupted,
		]);
	} finally {
		clearTimeout(timer);
		controller.abort();
		dispose?.();
	}
}

export async function submitInquiry(
	{ attachment, country, gdpr, ...fields }: InquiryFields,
	form: HTMLFormElement,
): Promise<string> {
	// The server checks the byte count after multipart line normalization.
	const notes = fields.notes?.replace(/\r\n?|\n/g, "\r\n");
	if (notes && new TextEncoder().encode(notes).byteLength > 65_535) {
		throw new Error(
			config.lang === "de"
				? "Bitte kürzen Sie die Eckdaten im Anfrageformular und versuchen Sie es erneut."
				: "Please shorten the site notes in the inquiry form and try again.",
		);
	}
	const body = new FormData();
	const values = {
		...fields,
		...attribution,
		surface: config.lang,
		country: country === "EU" ? "OTHER" : country,
		gdpr: gdpr ? "1" : "0",
		landing_path: location.pathname,
	};
	const attempt = await prepareInquiry(form, body, values, attachment);
	for (const [key, value] of Object.entries({ ...values, ...attempt.fields }))
		body.set(key, value);
	if (attachment) body.set("attachment", attachment);
	const fallback =
		config.lang === "de"
			? "Wir konnten den Eingang nicht bestätigen. Senden Sie das Formular mit denselben Angaben erneut."
			: "We couldn’t confirm receipt. Submit the same details again to check.";
	let result;
	const controller = new AbortController();
	const timer = setTimeout(() => controller.abort(), 60_000);
	try {
		const response = await fetch(config.inquiryUrl, {
			method: "POST",
			signal: controller.signal,
			credentials: "same-origin",
			referrerPolicy: "origin",
			body,
		});
		result = await response.json();
		if (
			result?.code === "linker_admission_proof" ||
			result?.code === "linker_admission_configuration"
		) {
			throw verificationError();
		}
		if (config.lang === "de" && result?.code === "rate_limit") {
			throw new Error("Bitte versuchen Sie es später erneut.");
		}
		if (
			response.status !== 200 ||
			result?.ok !== true ||
			typeof result.reference !== "string" ||
			!/^DLK-LP-\d{8}-[A-Z0-9]{4}$/.test(result.reference)
		) {
			throw new Error(
				response.status < 500 && typeof result?.message === "string"
					? result.message
					: fallback,
			);
		}
	} catch (error) {
		throw new Error(
			controller.signal.aborted ||
				error instanceof TypeError ||
				error instanceof SyntaxError ||
				!(error instanceof Error)
				? fallback
				: error.message,
		);
	} finally {
		clearTimeout(timer);
	}
	if (attempt.confirm()) {
		try {
			window.linkerTrack?.("generate_lead", {
				lead_surface: "lp_" + config.lang,
			});
		} catch {
			// A failed analytics callback cannot invalidate a confirmed receipt.
		}
	}
	return result.reference;
}
