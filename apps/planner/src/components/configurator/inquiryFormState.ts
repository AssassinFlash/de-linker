import { tabStorage } from "../../data/tabStorage.ts";

type CustomerField = HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement;

export type CustomerDraft = Map<string, string | boolean>;

export const DRAFT_KEY = "linker-preliminary-inquiry";
const contactFields = [
	"name",
	"email",
	"company",
	"message",
	"consent",
	"linker_include_project_notes",
];

export function parseUrl(input: string, base?: string): URL | null {
	try {
		return new URL(input, base);
	} catch {
		return null;
	}
}

export function customerFields(form: HTMLFormElement): CustomerField[] {
	return Array.from(form.elements).filter(
		(field): field is CustomerField =>
			((field instanceof window.HTMLInputElement &&
				field.type !== "hidden" &&
				!field.readOnly) ||
				(field instanceof window.HTMLTextAreaElement && !field.readOnly) ||
				field instanceof window.HTMLSelectElement) &&
			!field.disabled &&
			(contactFields.includes(field.name) || field.name.startsWith("billing_")),
	);
}

export function readCustomerFields(
	form: HTMLFormElement,
	tracked: CustomerDraft,
): CustomerDraft {
	const values: CustomerDraft = new Map();
	for (const field of customerFields(form)) {
		if (field instanceof window.HTMLInputElement && field.type === "checkbox") {
			if (tracked.has(field.name) || field.checked !== field.defaultChecked)
				values.set(field.name, field.checked);
		} else {
			const defaultValue =
				field instanceof window.HTMLSelectElement
					? (
							Array.from(field.options).find(
								(option) => option.defaultSelected,
							) ?? field.options[0]
						)?.value
					: field.defaultValue;
			if (tracked.has(field.name) || field.value !== defaultValue)
				values.set(field.name, field.value);
		}
	}
	return values;
}

export function restoreCustomerFields(
	form: HTMLFormElement,
	values: CustomerDraft,
): void {
	for (const field of customerFields(form)) {
		const previous = values.get(field.name);
		if (
			typeof previous === "boolean" &&
			field instanceof window.HTMLInputElement &&
			field.type === "checkbox"
		)
			field.checked = previous;
		else if (typeof previous === "string" && field.value !== previous) {
			if (
				field instanceof window.HTMLSelectElement &&
				!Array.from(field.options).some((option) => option.value === previous)
			)
				continue;
			field.value = previous;
			const details = field.closest("details");
			if (details) details.open = true;
		}
	}
	if (values.has("name") || values.has("email")) {
		const name = form.querySelector<HTMLInputElement>('input[name="name"]');
		const email = form.querySelector<HTMLInputElement>('input[name="email"]');
		const summary = form.querySelector(".linker-inquiry-details summary small");
		if (name && email && summary)
			summary.textContent = `${name.value} · ${email.value}`;
	}
}

export function takeNavigationDraft(
	scope: string,
	projectId: string,
): CustomerDraft | null {
	try {
		const draft = JSON.parse(tabStorage().getItem(DRAFT_KEY) ?? "null");
		if (!draft) return null;
		if (draft.scope === scope && draft.projectId !== projectId) return null;
		tabStorage().removeItem(DRAFT_KEY);
		if (
			draft.scope !== scope ||
			!draft.fields ||
			typeof draft.fields !== "object"
		)
			return null;
		return new Map(
			Object.entries(draft.fields).filter(
				(entry): entry is [string, string | boolean] =>
					typeof entry[1] === "string" || typeof entry[1] === "boolean",
			),
		);
	} catch {
		return null;
	}
}

export function restoreReportControls(
	previous: HTMLFormElement,
	form: HTMLFormElement,
	focused: Element | null,
): HTMLElement | undefined {
	const radios = 'input[type="radio"][name="heard_from"]:enabled';
	const selected = previous.querySelector<HTMLInputElement>(
		radios + ":checked",
	);
	const choices = Array.from(form.querySelectorAll<HTMLInputElement>(radios));
	const choice = choices.find((field) => field.value === selected?.value);
	if (choice) choice.checked = true;

	let focusedSummary: HTMLElement | undefined;
	for (const selector of [
		"details.linker-inquiry-guest:not([hidden])",
		"details.linker-inquiry-details:not([hidden])",
	]) {
		const before = previous.querySelector<HTMLDetailsElement>(selector);
		const after = form.querySelector<HTMLDetailsElement>(selector);
		const summary = after?.querySelector<HTMLElement>(
			":scope > summary:not([hidden])",
		);
		if (!before || !after || !summary) continue;
		after.open = before.open;
		if (focused === before.querySelector(":scope > summary"))
			focusedSummary = summary;
	}
	if (focusedSummary) return focusedSummary;
	if (
		focused instanceof window.HTMLInputElement &&
		previous.contains(focused) &&
		focused.matches(radios)
	)
		return choices.find((field) => field.value === focused.value);
}
