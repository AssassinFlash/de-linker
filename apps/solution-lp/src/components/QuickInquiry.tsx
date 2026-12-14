import type { FormEvent } from "react";
import { X } from "lucide-react";
import type { SiteCopy } from "../data/copy";
import type { LeadFormState, EditInquiry } from "../inquiryDraft";
import type { SourceSlot } from "../landing";
export interface QuickInquiryProps {
	t: SiteCopy;
	form: LeadFormState;
	setForm: EditInquiry;
	waUrl: string;
	summary: string;
	badge: string;
	onSubmit: (e: FormEvent<HTMLFormElement>, slot: SourceSlot) => void;
}

export function QuickInquiryDetails({
	form,
	setForm,
	t,
}: Pick<QuickInquiryProps, "form" | "setForm" | "t">) {
	const isDe = t.langCode === "de";
	return (
		<>
			{form.notes && (
				<p className="max-h-16 overflow-y-auto whitespace-pre-wrap break-words text-xs">
					{form.notes}
				</p>
			)}
			<input
				type="text"
				name="website"
				hidden
				tabIndex={-1}
				autoComplete="off"
			/>

			{form.attachment && (
				<div className="flex items-center justify-between gap-2 text-xs">
					<span className="min-w-0 break-words">
						{isDe ? "Angehängt:" : "Attached:"} {form.attachment.name}
					</span>
					<button
						type="button"
						disabled={form.pending}
						onClick={() =>
							setForm((p) => ({ ...p, attachment: undefined, error: "" }))
						}
						aria-label={isDe ? "Datei entfernen" : "Remove file"}
						className="grid size-11 shrink-0 cursor-pointer place-items-center rounded-xl"
					>
						<X size={16} />
					</button>
				</div>
			)}
		</>
	);
}
