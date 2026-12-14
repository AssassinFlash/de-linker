import type { FormEvent } from "react";
import type { SiteCopy } from "../data/copy";
import type { PortfolioFamily } from "../data/portfolio";
import type { Lang } from "../data/systems";
import { selectionText } from "../data/estimate";
import type { SourceSlot } from "../landing";
import {
	inquiryFields,
	type LeadFormState,
	type EditInquiry,
	type SubmitLead,
} from "../inquiryDraft";
import {
	useInquiryPrompts,
	type PopupTriggerReason,
} from "../useInquiryPrompts";
import { DossierModal } from "./DossierModal";
import { QuickDesk } from "./QuickDesk";
import { QuickCard } from "./QuickCard";
import { LandingToolbar } from "./LandingToolbar";
interface Props {
	t: SiteCopy;
	lang: Lang;
	form: LeadFormState;
	setForm: EditInquiry;
	waUrl: string;
	shortlistedFamilies: PortfolioFamily[];
	onClearShortlist: () => void;
	onJumpToShortlistInquiry: () => void;
	hasOtherModalOpen: boolean;
	onQuickSubmitLead: SubmitLead;
	toastMsg: string;
	onCopyText: (val: string, label: string) => void;
	externalOpenFullCounter: number;
}

export function SmartConversionPopups({
	t,
	lang,
	form,
	setForm,
	waUrl,
	shortlistedFamilies,
	onClearShortlist,
	onJumpToShortlistInquiry,
	hasOtherModalOpen,
	onQuickSubmitLead,
	toastMsg,
	onCopyText,
	externalOpenFullCounter,
}: Props) {
	const isDe = lang === "de";
	const prompts = useInquiryPrompts(
		form.pending || form.submitted,
		hasOtherModalOpen,
		shortlistedFamilies.length,
		externalOpenFullCounter,
	);
	const summary = selectionText(form.selection);
	const reasonBadgeText = (reason: PopupTriggerReason) => {
		if (
			reason === "spec_interest" &&
			form.selection?.fromShortlist &&
			shortlistedFamilies.length
		) {
			return isDe
				? `Ihre Auswahl (${shortlistedFamilies.length})`
				: `Your shortlist (${shortlistedFamilies.length})`;
		}
		return isDe ? "Technische Vorprüfung" : "Engineering pre-check";
	};

	async function submit(e: FormEvent<HTMLFormElement>, source: SourceSlot) {
		e.preventDefault();
		const element = e.currentTarget;
		// The checkbox belongs only to the visible form. A different invitation
		// or a fresh inquiry must collect its own confirmation.
		const data = new FormData(element);
		const consent = data.has("gdpr");
		if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(form.email.trim()) || !consent) {
			const error = isDe
				? "Bitte geschäftliche E-Mail und Datenschutz-Bestätigung angeben."
				: "Please enter a valid work email and confirm privacy processing.";
			setForm((p) => ({ ...p, error }));
			return;
		}
		const fields = inquiryFields(
			form,
			source,
			String(data.get("website") || ""),
			consent,
		);
		const reference = await onQuickSubmitLead(fields, element);
		if (reference) prompts.setSideState("done");
	}
	const quick = {
		t,
		form,
		setForm,
		waUrl,
		summary,
		onSubmit: submit,
		fullModalOpen: prompts.fullModalOpen,
	};
	return (
		<>
			<LandingToolbar
				isDe={isDe}
				activeSecId={prompts.activeSecId}
				scrollPct={prompts.scrollPct}
				toastMsg={toastMsg}
				shortlistedFamilies={shortlistedFamilies}
				fullModalOpen={prompts.fullModalOpen}
				onClearShortlist={onClearShortlist}
				onJumpToShortlistInquiry={onJumpToShortlistInquiry}
			/>
			<QuickCard
				{...quick}
				badge={reasonBadgeText(prompts.sideTriggerReason)}
				sideState={prompts.sideState}
				setSideState={prompts.setSideState}
				showCard={prompts.showCard}
				expandCard={prompts.expandCard}
				hasOtherModalOpen={hasOtherModalOpen}
			/>
			{prompts.sideState === "docked" && !prompts.fullModalOpen && (
				<QuickDesk
					isDe={isDe}
					waUrl={waUrl}
					onCopyText={onCopyText}
					openContact={prompts.openContact}
				/>
			)}
			<DossierModal
				{...quick}
				lang={lang}
				badge={reasonBadgeText(prompts.fullTriggerReason)}
				fullSource={prompts.fullSource}
				closeModal={prompts.closeModal}
			/>
		</>
	);
}
