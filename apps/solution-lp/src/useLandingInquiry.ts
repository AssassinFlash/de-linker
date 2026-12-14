import { useCallback, useRef, useState, type FormEvent } from "react";
import {
	confirmInquiry,
	inquiryFields,
	newInquiry,
	updateDraft,
	type EditInquiry,
	type SubmitLead,
} from "./inquiryDraft";
import { submitInquiry } from "./landing";

export function useLandingInquiry(invalidMessage: string) {
	const [form, update] = useState(newInquiry);
	const sending = useRef(false);
	const setForm = useCallback<EditInquiry>((edit) => {
		update((current) => updateDraft(current, edit));
	}, []);

	// State disables every copy of the form. The ref also covers a second
	// submit in the same event before React has committed the disabled state.
	const sendLead: SubmitLead = async (fields, element) => {
		if (sending.current || form.submitted) return;
		sending.current = true;
		update((current) => ({ ...current, pending: true, error: "" }));
		try {
			const reference = await submitInquiry(fields, element);
			update((current) => confirmInquiry(current, reference));
			return reference;
		} catch (error) {
			const message = error instanceof Error ? error.message : invalidMessage;
			update((current) => ({ ...current, pending: false, error: message }));
		} finally {
			sending.current = false;
		}
	};

	function handleFormSubmit(event: FormEvent<HTMLFormElement>) {
		event.preventDefault();
		if (
			!form.name.trim() ||
			!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email.trim()) ||
			!form.gdpr
		) {
			setForm((current) => ({ ...current, error: invalidMessage }));
			return;
		}
		const element = event.currentTarget;
		const slot =
			element.dataset.lpForm === "drawer" ? "drawer_form" : "desk_form";
		const website = String(new FormData(element).get("website") || "");
		void sendLead(inquiryFields(form, slot, website, form.gdpr), element);
	}

	return { form, setForm, sendLead, handleFormSubmit };
}
