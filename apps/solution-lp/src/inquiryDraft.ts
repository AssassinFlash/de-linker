import type { SetStateAction } from "react";
import {
	detachEstimate,
	inquiryText,
	type Selection,
} from "./data/estimate.ts";
import { PORTFOLIO_FAMILIES, familyLabel } from "./data/portfolio.ts";
import type { CountryCode } from "./data/systems.ts";
import type { InquiryFields, SourceSlot } from "./landing.ts";

export interface LeadFormState {
	scale: string;
	name: string;
	email: string;
	country: CountryCode;
	notes: string;
	gdpr: boolean;
	shortlistIds: string[];
	selection?: Selection & { fromHero?: boolean; fromShortlist?: boolean };
	estimateRemoved?: boolean;
	attachment?: File;
	pending: boolean;
	reference: string;
	error: string;
	submitted: boolean;
}

export type EditInquiry = (edit: SetStateAction<LeadFormState>) => void;
export type SubmitLead = (
	fields: InquiryFields,
	element: HTMLFormElement,
) => Promise<string | undefined>;

export function newInquiry(): LeadFormState {
	return {
		scale: "135-500kw",
		country: "DE",
		name: "",
		email: "",
		notes: "",
		shortlistIds: [],
		gdpr: false,
		pending: false,
		submitted: false,
		reference: "",
		error: "",
	};
}

// React can run the state updater after the picker has cleared its live FileList.
export function selectAttachment(
	files: FileList | null,
	invalidMessage: string,
) {
	if (!files?.length) return null;
	const file = files[0];
	if (files.length !== 1 || !file.size || file.size > 10 * 1024 * 1024)
		return { attachment: undefined, error: invalidMessage };
	return { attachment: file, error: "" };
}

export function detachSiteSelection(form: LeadFormState) {
	return form.selection?.fromHero
		? { ...form, selection: undefined }
		: detachEstimate(form);
}

export function clearSelection(form: LeadFormState): LeadFormState {
	return {
		...form,
		shortlistIds: form.selection?.fromShortlist ? [] : form.shortlistIds,
		selection: undefined,
		estimateRemoved: false,
	};
}

export function updateShortlist(
	form: LeadFormState,
	shortlistIds: string[],
	attach = false,
): LeadFormState {
	// Keep a separately attached estimate until the buyer chooses Attach.
	if (!attach && form.selection && !form.selection.fromShortlist)
		return { ...form, shortlistIds };
	const title = PORTFOLIO_FAMILIES.filter((family) =>
		shortlistIds.includes(family.id),
	)
		.map(familyLabel)
		.join(" + ");
	return {
		...form,
		shortlistIds,
		selection: title ? { title, fromShortlist: true } : undefined,
		estimateRemoved: false,
	};
}

export function confirmInquiry(
	sent: LeadFormState,
	reference: string,
): LeadFormState {
	// Keep only the project context used by the receipt's WhatsApp link.
	return {
		...newInquiry(),
		country: sent.country,
		scale: sent.scale,
		selection: sent.selection,
		reference,
		submitted: true,
	};
}

export function updateDraft(
	current: LeadFormState,
	edit: SetStateAction<LeadFormState>,
) {
	if (current.pending) return current;
	const base = current.submitted
		? { ...newInquiry(), country: current.country, scale: current.scale }
		: current;
	const next = typeof edit === "function" ? edit(base) : edit;
	if (
		next.selection === base.selection &&
		(next.country !== base.country || next.scale !== base.scale)
	)
		return detachEstimate(next);
	return next;
}

export function inquiryFields(
	form: LeadFormState,
	source_slot: SourceSlot,
	website: string,
	consent: boolean,
): InquiryFields {
	const text = inquiryText(form);
	// InquiryEndpoint allows 500 characters in the title. Keep the entire
	// selection in the same record as the buyer's note and in the retry key.
	if ([...text.attached_blueprint].length > 500) {
		text.notes = [text.attached_blueprint, text.notes]
			.filter(Boolean)
			.join("\n");
		text.attached_blueprint = form.selection?.fromShortlist
			? `Portfolio (${form.shortlistIds.length})`
			: "C&I";
	}
	return {
		source_slot,
		work_email: form.email.trim(),
		name_company: form.name.trim(),
		gdpr: consent,
		scale: form.scale,
		country: form.country,
		...text,
		attachment: form.attachment,
		website,
	};
}
