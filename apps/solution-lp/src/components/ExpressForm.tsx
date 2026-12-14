import React, { useRef, useState } from "react";
import {
	ArrowRight,
	CheckCircle2,
	FileUp,
	MessageCircle,
	Paperclip,
	ShieldCheck,
	X,
} from "lucide-react";
import { selectionText } from "../data/estimate";
import { InquiryVerification } from "./InquiryVerification";
import { SiteCopy } from "../data/copy";
import { CountryCode } from "../data/systems";

import {
	clearSelection,
	selectAttachment,
	type LeadFormState,
	type EditInquiry,
} from "../inquiryDraft";
export type { LeadFormState } from "../inquiryDraft";

interface Props {
	t: SiteCopy;
	form: LeadFormState;
	setForm: EditInquiry;
	onSubmit: (e: React.FormEvent<HTMLFormElement>) => void;
	waUrl: string;
	dark?: boolean;
	idPrefix: string;
}

export const ExpressForm: React.FC<Props> = ({
	t,
	form,
	setForm,
	onSubmit,
	waUrl,
	dark = false,
	idPrefix,
}) => {
	const isDe = t.langCode === "de";
	const [dragOver, setDragOver] = useState(false);
	const fileRef = useRef<HTMLInputElement | null>(null);

	const cardCls = dark
		? "h-full flex flex-col justify-between rounded-[30px] border border-white/15 bg-white/[0.04] p-7 md:p-11 text-white backdrop-blur-2xl"
		: "flex flex-col justify-between rounded-[24px] bg-[#f4f3ee] p-5 sm:p-7 text-[#0b1913]";

	const inputCls = dark
		? "w-full rounded-xl border border-white/15 bg-white/[0.06] px-4 py-3 text-sm text-white placeholder:text-slate-400 focus:border-emerald-400 focus:outline-none transition"
		: "w-full rounded-xl border border-stone-900/10 bg-white px-4 py-3 text-sm text-stone-900 placeholder:text-stone-400 focus:border-[#0b1d16] focus:outline-none transition";

	function acceptFiles(files: FileList | null) {
		if (form.pending) return;
		const update = selectAttachment(
			files,
			isDe
				? "Bitte wählen Sie eine Datei mit maximal 10 MB."
				: "Please select one file of up to 10 MB.",
		);
		if (update) setForm((p) => ({ ...p, ...update }));
	}

	if (form.submitted) {
		return (
			<div className={cardCls}>
				<div className="flex flex-col items-start gap-4 py-6">
					<CheckCircle2 className="h-11 w-11 text-emerald-500" />
					<h3 id={`${idPrefix}-title`} className="text-2xl font-bold">
						{t.form.okTitle}
					</h3>
					<p
						className={`text-sm leading-relaxed ${dark ? "text-slate-300" : "text-stone-600"}`}
					>
						{t.form.okBody} <strong>{form.reference}</strong>
					</p>
					<div className="mt-2 flex flex-wrap gap-3">
						<a
							href={waUrl}
							target="_blank"
							rel="noopener noreferrer"
							className="inline-flex items-center gap-2 rounded-full bg-[#158549] px-5 py-3 text-xs font-bold text-white hover:bg-[#12703d]"
						>
							<MessageCircle className="h-4 w-4" />
							{t.form.whatsapp}
						</a>
						<button
							type="button"
							disabled={form.pending}
							onClick={() => setForm((p) => ({ ...p, submitted: false }))}
							className={`rounded-full border px-5 py-3 text-xs font-semibold cursor-pointer ${
								dark
									? "border-white/20 text-slate-200"
									: "border-stone-300 text-stone-700"
							}`}
						>
							{t.form.resetBtn}
						</button>
					</div>
				</div>
			</div>
		);
	}

	return (
		<form
			onSubmit={onSubmit}
			data-lp-form={idPrefix}
			aria-busy={form.pending}
			noValidate
			className={cardCls}
		>
			<input
				disabled={form.pending}
				name="website"
				type="text"
				hidden
				aria-hidden="true"
				tabIndex={-1}
				autoComplete="off"
			/>
			<div>
				<span
					className={`block font-mono-tech text-[11px] font-bold uppercase tracking-[0.12em] leading-relaxed ${
						dark ? "text-emerald-400" : "text-emerald-800"
					}`}
				>
					{t.form.kicker}
				</span>
				<h3
					id={`${idPrefix}-title`}
					className="mt-1.5 font-serif-editorial text-3xl font-normal tracking-tight"
				>
					{t.form.title}
				</h3>

				{form.estimateRemoved && !form.selection && (
					<p role="status" className="mt-3 text-sm">
						{isDe
							? "Die Eingaben haben sich geändert. Übernehmen Sie die aktualisierten Eckdaten bei Bedarf erneut."
							: "Your inputs changed. Attach the updated estimate again to include it in this inquiry."}
					</p>
				)}
				{form.selection && (
					<div
						className={`mt-3.5 flex items-center justify-between gap-2 rounded-2xl border px-4 py-2 text-xs font-medium ${
							dark
								? "border-emerald-400/35 bg-emerald-500/15 text-emerald-200"
								: "border-emerald-800/20 bg-emerald-50 text-emerald-950"
						}`}
					>
						<span className="min-w-0 break-words">
							<strong>{t.form.attachedLabel}</strong>{" "}
							{selectionText(form.selection)}
						</span>
						<button
							type="button"
							disabled={form.pending}
							onClick={() => setForm(clearSelection)}
							className="grid size-11 shrink-0 place-items-center rounded-xl opacity-70 hover:bg-stone-500/10 hover:opacity-100 cursor-pointer"
							aria-label={isDe ? "Auswahl entfernen" : "Clear blueprint"}
						>
							<X className="h-3.5 w-3.5" />
						</button>
					</div>
				)}

				{/* Power Tier Selector */}
				<div className="lk-power-tiers mt-5 grid grid-cols-3 gap-2">
					{t.form.scales.map((sc) => {
						const active = form.scale === sc.id;
						return (
							<button
								key={sc.id}
								aria-pressed={active}
								type="button"
								disabled={form.pending}
								onClick={() => setForm((p) => ({ ...p, scale: sc.id }))}
								className={`rounded-2xl border px-3 py-2.5 text-left transition cursor-pointer ${
									active
										? dark
											? "border-emerald-400 bg-emerald-400 text-slate-950"
											: "border-[#0b1d16] bg-[#0b1d16] text-white"
										: dark
											? "border-white/12 bg-white/[0.04] text-slate-300 hover:border-white/25"
											: "border-stone-200 bg-[#faf9f6] text-stone-800 hover:border-stone-400"
								}`}
							>
								<div className="text-xs font-bold">{sc.title}</div>
								<div
									className={`mt-0.5 text-[10px] ${active ? "opacity-85" : "opacity-60"}`}
								>
									{sc.sub}
								</div>
							</button>
						);
					})}
				</div>

				<div className="mt-5 grid grid-cols-1 gap-5 sm:grid-cols-2">
					<div className="flex flex-col justify-between">
						<label
							htmlFor={`${idPrefix}-name`}
							className="mb-2 block text-sm font-semibold leading-snug"
						>
							{t.form.nameLabel}
						</label>
						<input
							disabled={form.pending}
							id={`${idPrefix}-name`}
							type="text"
							value={form.name}
							onChange={(e) =>
								setForm((p) => ({ ...p, name: e.target.value, error: "" }))
							}
							placeholder={t.form.namePh}
							className={inputCls}
							required
						/>
					</div>

					<div className="flex flex-col justify-between">
						<label
							htmlFor={`${idPrefix}-email`}
							className="mb-2 block text-sm font-semibold leading-snug"
						>
							{t.form.emailLabel}
						</label>
						<input
							disabled={form.pending}
							id={`${idPrefix}-email`}
							type="email"
							value={form.email}
							onChange={(e) =>
								setForm((p) => ({ ...p, email: e.target.value, error: "" }))
							}
							placeholder={t.form.emailPh}
							className={inputCls}
							required
						/>
					</div>
				</div>

				<div className="mt-5 grid grid-cols-1 gap-5 sm:grid-cols-2">
					<div className="flex flex-col justify-between">
						<label
							htmlFor={`${idPrefix}-country`}
							className="mb-2 block text-sm font-semibold leading-snug"
						>
							{t.form.countryLabel}
						</label>
						<select
							disabled={form.pending}
							id={`${idPrefix}-country`}
							value={form.country}
							onChange={(e) =>
								setForm((p) => ({
									...p,
									country: e.target.value as CountryCode,
								}))
							}
							className={inputCls}
						>
							{t.form.countries.map((c) => (
								<option key={c.code} value={c.code} className="text-stone-900">
									{c.label}
								</option>
							))}
						</select>
					</div>

					<div className="flex flex-col justify-between">
						<label
							htmlFor={`${idPrefix}-notes`}
							className="mb-2 block text-sm font-semibold leading-snug"
						>
							{t.form.notesLabel}
						</label>
						<input
							disabled={form.pending}
							id={`${idPrefix}-notes`}
							type="text"
							value={form.notes}
							onChange={(e) =>
								setForm((p) => ({ ...p, notes: e.target.value }))
							}
							placeholder={t.form.notesPh}
							className={inputCls}
						/>
					</div>
				</div>

				{/* HLIDA-Inspired Tactile Drag-and-Drop Engineering File / RLM CSV Dropzone */}
				<div
					onDragOver={(e) => {
						e.preventDefault();
						setDragOver(true);
					}}
					onDragLeave={() => setDragOver(false)}
					onDrop={(e) => {
						e.preventDefault();
						setDragOver(false);
						acceptFiles(e.dataTransfer.files);
					}}
					onClick={(event) => {
						if (!form.pending && event.target !== fileRef.current)
							fileRef.current?.click();
					}}
					data-testid={`${idPrefix}-dropzone`}
					className={`relative mt-5 flex min-h-12 items-center justify-between gap-3 rounded-xl border border-dashed focus-within:outline-2 px-4 py-2.5 text-xs transition cursor-pointer ${
						dragOver
							? "border-emerald-600 bg-emerald-50 text-emerald-950"
							: form.attachment?.name
								? "border-emerald-800/35 bg-emerald-50/75 text-emerald-950"
								: "border-stone-900/18 bg-white/75 text-stone-600 hover:border-[#0b1d16] hover:bg-white"
					}`}
				>
					<div className="flex min-w-0 items-center gap-2">
						{form.attachment?.name ? (
							<Paperclip className="h-3.5 w-3.5 shrink-0 text-emerald-700" />
						) : (
							<FileUp className="h-3.5 w-3.5 shrink-0 text-emerald-700" />
						)}
						<span
							id={`${idPrefix}-attachment-label`}
							className="leading-relaxed font-medium [overflow-wrap:anywhere]"
						>
							{form.attachment?.name
								? `${isDe ? "Angehängt:" : "Attached:"} ${form.attachment?.name}`
								: isDe
									? "Optional: Einlinienschema (.pdf / .dwg) oder 15-Min-Lastgang (.csv) hier ablegen"
									: "Optional: drop single-line diagram (.pdf / .dwg) or 15-min RLM (.csv) here"}
						</span>
					</div>

					{form.attachment?.name ? (
						<button
							type="button"
							disabled={form.pending}
							onClick={(e) => {
								e.stopPropagation();
								setForm((p) => ({ ...p, attachment: undefined }));
							}}
							aria-label={isDe ? "Datei entfernen" : "Remove file"}
							className="grid size-11 shrink-0 place-items-center rounded-full text-stone-500 hover:text-stone-950 cursor-pointer"
						>
							<X className="h-3.5 w-3.5" />
						</button>
					) : (
						<span className="shrink-0 font-mono-tech text-[10px] font-bold uppercase text-emerald-800">
							{isDe ? "+ Datei" : "+ File"}
						</span>
					)}

					<input
						disabled={form.pending}
						ref={fileRef}
						type="file"
						accept=".pdf,.csv,.xlsx,.xls,.dwg,.dxf,.png,.jpg,.jpeg"
						className="sr-only"
						aria-labelledby={`${idPrefix}-attachment-label`}
						onChange={(e) => {
							acceptFiles(e.target.files);
							e.target.value = "";
						}}
					/>
				</div>

				<label className="mt-5 flex items-start gap-3 text-[13px] leading-relaxed opacity-85 cursor-pointer">
					<input
						disabled={form.pending}
						type="checkbox"
						checked={form.gdpr}
						onChange={(e) =>
							setForm((p) => ({ ...p, gdpr: e.target.checked, error: "" }))
						}
						className="accent-emerald-600"
					/>
					<span>{t.form.gdpr}</span>
				</label>

				<InquiryVerification />

				{form.error && (
					<div
						role="alert"
						className="mt-3 rounded-2xl border border-rose-500/40 bg-rose-500/10 px-4 py-2 text-xs font-semibold text-rose-600"
					>
						{form.error}
					</div>
				)}
			</div>

			<div>
				<div className="mt-5 space-y-2.5">
					<button
						type="submit"
						disabled={form.pending}
						className={`flex w-full items-center justify-center gap-2 rounded-full px-5 py-4 text-sm font-bold transition cursor-pointer ${
							dark
								? "bg-emerald-400 text-slate-950 hover:bg-emerald-300 shadow-[0_12px_34px_rgba(52,211,153,0.28)]"
								: "bg-[#0b1d16] text-white hover:bg-emerald-900 shadow-[0_12px_30px_rgba(11,29,22,0.16)]"
						}`}
					>
						{form.pending
							? isDe
								? "Wird gesendet …"
								: "Sending…"
							: t.form.submit}
						<ArrowRight className="h-4 w-4" />
					</button>

					<a
						href={waUrl}
						target="_blank"
						rel="noopener noreferrer"
						className={`flex w-full items-center justify-center gap-2 rounded-full border px-5 py-3.5 text-xs font-bold transition ${
							dark
								? "border-emerald-400/30 bg-emerald-500/10 text-emerald-300 hover:bg-emerald-500/20"
								: "border-emerald-800/20 bg-emerald-50/80 text-emerald-950 hover:bg-emerald-100"
						}`}
					>
						<MessageCircle className="h-4 w-4" />
						{t.form.whatsapp}
					</a>
				</div>

				<div
					className={`mt-4 border-t pt-3.5 text-xs ${
						dark
							? "border-white/10 text-slate-400"
							: "border-stone-200 text-stone-600"
					}`}
				>
					{idPrefix === "drawer" ? (
						<div className="space-y-1">
							<div className="flex items-center gap-1.5 font-semibold text-emerald-700">
								<ShieldCheck className="h-3.5 w-3.5" />
								<span>SGS VDE-AR-N 4110 &amp; ZEREZ Verified</span>
							</div>
							<div>{t.form.lineDe}</div>
							<div>{t.form.lineEng}</div>
						</div>
					) : (
						<div className="grid grid-cols-1 gap-2 sm:grid-cols-3">
							<div className="flex items-center gap-1.5 font-semibold text-emerald-800">
								<ShieldCheck className="h-3.5 w-3.5 shrink-0" />
								<span>SGS VDE-AR-N 4110 &amp; ZEREZ</span>
							</div>
							<div className="font-medium text-stone-600">
								{isDe
									? "Werktags-Rückmeldung ab Barleben"
									: "Weekday Engineering Response"}
							</div>
							<div className="font-medium text-stone-600 sm:text-right">
								{isDe ? "Reines B2B ab 30 kW" : "Strictly B2B ≥ 30 kW"}
							</div>
						</div>
					)}
				</div>
			</div>
		</form>
	);
};
