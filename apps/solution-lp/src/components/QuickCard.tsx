import { InquiryCountry, InquiryName } from "./InquiryFields";
import { useLayoutEffect, useRef } from "react";
import { InquiryVerification } from "./InquiryVerification";
import { AnimatePresence, motion } from "framer-motion";

import {
	Activity,
	ArrowRight,
	Maximize2,
	MessageCircle,
	X,
} from "lucide-react";
import { lpAsset } from "../landing";
import { QuickInquiryDetails, type QuickInquiryProps } from "./QuickInquiry";
import type { SideState } from "../useInquiryPrompts";
interface Props extends QuickInquiryProps {
	sideState: SideState;
	setSideState: (state: SideState) => void;
	showCard: () => void;
	expandCard: () => void;
	hasOtherModalOpen: boolean;
	fullModalOpen: boolean;
}
export function QuickCard({
	t,
	form,
	setForm,
	waUrl,
	summary,
	badge,
	onSubmit,
	sideState,
	setSideState,
	showCard,
	expandCard,
	hasOtherModalOpen,
	fullModalOpen,
}: Props) {
	const isDe = t.langCode === "de";
	const fieldClass =
		"min-h-11 w-full rounded-xl border border-white/25 bg-white/10 px-3 py-2.5 text-base text-white placeholder:text-white/60 focus:border-emerald-400 focus:outline-2 focus:outline-offset-2 focus:outline-emerald-400";
	const dock = useRef<HTMLButtonElement>(null);
	const expand = useRef<HTMLButtonElement>(null);
	const invitation = useRef<HTMLButtonElement>(null);
	const firstScale = useRef<HTMLButtonElement>(null);
	// Automatic invitations leave focus alone. An explicit action can remove
	// its own control, so hand off only when its replacement has mounted.
	const nextFocus = useRef<typeof dock | null>(null);
	useLayoutEffect(() => {
		const target = nextFocus.current;
		nextFocus.current = null;
		if (!target) return;
		const button = target.current;
		if (button && !button.disabled) button.focus();
		else expand.current?.focus();
	}, [sideState]);
	function dismiss() {
		nextFocus.current = dock;
		setSideState("docked");
	}
	return (
		<>
			<AnimatePresence>
				{sideState === "docked" && !fullModalOpen && !form.submitted && (
					<motion.button
						type="button"
						initial={{ opacity: 0, x: 24 }}
						animate={{ opacity: 1, x: 0 }}
						exit={{ opacity: 0, x: 24 }}
						ref={dock}
						aria-haspopup="dialog"
						onClick={() => {
							nextFocus.current = expand;
							showCard();
						}}
						id="lk-open-dossier"
						data-testid="smart-docked-tab"
						className="lk-edge-button lg:fixed lg:top-[63%] lg:right-0 z-40 flex lg:-translate-y-1/2 items-center gap-2 rounded-full lg:rounded-l-2xl lg:rounded-r-none border lg:border-r-0 border-emerald-400/30 bg-[#0b1d16] px-4 lg:px-2.5 py-4 text-white shadow-[0_18px_45px_rgba(6,21,15,0.28)] transition hover:bg-emerald-950 lg:hover:pr-3.5 cursor-pointer"
					>
						<span className="lk-vertical-tab flex items-center gap-2 font-mono-tech text-[11px] font-bold tracking-wider uppercase">
							<span className="inline-block h-2 w-2 rounded-full bg-emerald-400 animate-pulse" />
							<span>
								{isDe ? "VDE-Dossier & Vorprüfung" : "VDE Dossier & Pre-Check"}
							</span>
						</span>
					</motion.button>
				)}
			</AnimatePresence>

			{(sideState === "card" || sideState === "capture") &&
				!fullModalOpen &&
				!hasOtherModalOpen &&
				!form.submitted && (
					<motion.aside
						initial={{ opacity: 0, y: 28, scale: 0.96 }}
						animate={{ opacity: 1, y: 0, scale: 1 }}
						transition={{ duration: 0.34, ease: [0.16, 1, 0.3, 1] }}
						role="dialog"
						onBlur={(event) => {
							const next = event.relatedTarget;
							if (next instanceof Node && !event.currentTarget.contains(next)) {
								// Leaving a non-modal form uncovers the new target without
								// returning focus to the launcher or discarding the draft.
								setSideState("docked");
							}
						}}
						onKeyDown={(event) => {
							if (event.key === "Escape") dismiss();
						}}
						aria-label={
							isDe ? "Technische Vorprüfung" : "Engineering Pre-Check"
						}
						data-testid="smart-side-card"
						className="fixed right-3 bottom-4 z-40 w-[calc(100vw-1.5rem)] max-w-[430px] max-h-[calc(100dvh-2rem)] scroll-pt-18 overscroll-contain overflow-y-auto sm:right-5 sm:bottom-6 rounded-[26px] border border-white/15 bg-[#0b1d16] p-4 text-white shadow-[0_30px_85px_rgba(4,15,10,0.48)]"
					>
						<div className="sticky -top-4 z-10 -mt-2 mb-4 flex items-center justify-between gap-2 border-b border-white/10 bg-[#0b1d16] py-2">
							<span className="inline-flex items-center gap-1.5 font-mono-tech text-[10px] font-bold tracking-wider text-emerald-300">
								<Activity className="h-3 w-3 text-emerald-400" />
								<span>{badge}</span>
							</span>

							<div className="flex items-center gap-1">
								<button
									type="button"
									ref={expand}
									aria-haspopup="dialog"
									onClick={expandCard}
									title={
										isDe ? "Vollansicht öffnen" : "Expand full dossier modal"
									}
									className="flex size-11 items-center justify-center rounded-full text-white/65 transition hover:bg-white/10 hover:text-white cursor-pointer"
								>
									<Maximize2 className="h-3.5 w-3.5" />
								</button>
								<button
									type="button"
									onClick={dismiss}
									aria-label={
										isDe ? "An Seitenrand andocken" : "Minimize to edge tab"
									}
									data-testid="smart-side-minimize"
									className="flex size-11 items-center justify-center rounded-full text-white/70 transition hover:bg-white/10 hover:text-white cursor-pointer"
								>
									<X className="h-4 w-4" />
								</button>
							</div>
						</div>

						{sideState === "card" ? (
							<div className="grid grid-cols-12 items-center gap-3.5">
								<div className="col-span-4 relative h-36 overflow-hidden rounded-2xl bg-[#f4f3ee]">
									<img
										src={lpAsset(
											"assets/raw/linker-sidecard-two-engineers.webp",
										)}
										alt="Linker Technology GmbH Engineering Team Barleben"
										className="h-full w-full object-cover object-[center_28%]"
									/>
									<div className="absolute inset-0 bg-gradient-to-t from-black/75 via-transparent to-transparent" />
									<div className="absolute right-2 bottom-2 left-2 flex items-center gap-1">
										<span className="h-2 w-2 shrink-0 rounded-full bg-emerald-400" />
										<span className="font-mono-tech text-[9px] font-bold text-emerald-300">
											BARLEBEN TEAM
										</span>
									</div>
								</div>

								<div className="col-span-8">
									<span className="inline-flex items-center gap-1.5 font-mono-tech text-[10px] font-semibold text-emerald-300/95 max-w-full">
										<span className="h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-400 animate-pulse" />
										<span className="break-words">
											{isDe
												? "Chester & Team Barleben"
												: "Chester & Barleben Desk"}
										</span>
									</span>
									<h4 className="mt-2 font-serif-editorial text-xl font-normal leading-snug text-white">
										{isDe
											? "Projekt kurz mit unserem Team in Barleben abgleichen?"
											: "Review Your Site With Our Barleben Team?"}
									</h4>
									<p className="mt-2 text-xs leading-relaxed text-white/75">
										{isDe
											? "Persönliche Vorprüfung inkl. VDE-4110-Nachweisen & Systemauslegung."
											: "Personal engineering pre-check with VDE 4110 files & topology match."}
									</p>
									<div className="mt-4 flex flex-wrap items-center gap-2">
										<button
											type="button"
											ref={invitation}
											onClick={() => {
												nextFocus.current = firstScale;
												setSideState("capture");
											}}
											data-testid="smart-side-cta"
											className="inline-flex min-h-11 grow items-center justify-center gap-1.5 rounded-full bg-white px-4 py-2 text-xs font-bold text-[#0b1913] transition hover:bg-emerald-300 cursor-pointer"
										>
											<span>{isDe ? "Team kontaktieren" : "Ask Our Team"}</span>
											<ArrowRight className="h-3.5 w-3.5" />
										</button>
										<a
											href={waUrl}
											target="_blank"
											rel="noopener noreferrer"
											className="inline-flex min-h-11 grow items-center justify-center gap-1 rounded-full border border-white/20 px-3 py-2 text-[11px] font-semibold text-white/90 hover:bg-white/10"
										>
											<MessageCircle className="h-3.5 w-3.5 text-emerald-400" />
											<span>WhatsApp</span>
										</a>
									</div>
								</div>
							</div>
						) : (
							<form
								onSubmit={(e) => onSubmit(e, "side_card")}
								data-lp-form="side_card"
								aria-busy={form.pending}
								noValidate
								className="space-y-4"
							>
								{summary && <p className="break-words text-sm">{summary}</p>}
								<QuickInquiryDetails form={form} setForm={setForm} t={t} />
								<div className="grid grid-cols-3 gap-1.5">
									{t.form.scales.map((sc, index) => (
										<button
											key={sc.id}
											ref={index === 0 ? firstScale : undefined}
											aria-pressed={form.scale === sc.id}
											type="button"
											disabled={form.pending}
											onClick={() => setForm((p) => ({ ...p, scale: sc.id }))}
											className={`rounded-xl px-2.5 py-1.5 text-center font-mono-tech text-[11px] font-bold transition cursor-pointer ${
												form.scale === sc.id
													? "bg-emerald-400 text-[#07150f]"
													: "bg-white/8 text-white/75 hover:bg-white/15"
											}`}
										>
											{sc.title}
										</button>
									))}
								</div>

								<InquiryCountry
									id="quick-country"
									label={isDe ? "Projektland" : "Project country"}
									t={t}
									form={form}
									setForm={setForm}
									className={fieldClass}
								/>
								<InquiryName
									id="quick-name"
									t={t}
									form={form}
									setForm={setForm}
									className={fieldClass}
								/>
								<div>
									<label
										className="mb-2 block text-sm font-semibold leading-snug"
										htmlFor="quick-email"
									>
										{isDe ? "Geschäftliche E-Mail" : "Work email"}
									</label>
									<input
										id="quick-email"
										disabled={form.pending}
										type="email"
										value={form.email}
										onChange={(e) =>
											setForm((p) => ({
												...p,
												email: e.target.value,
												error: "",
											}))
										}
										placeholder={t.form.emailPh}
										className={fieldClass}
										required
									/>
								</div>

								<label className="flex items-start gap-3 text-[13px] leading-relaxed text-white/75 cursor-pointer">
									<input
										disabled={form.pending}
										type="checkbox"
										name="gdpr"
										onChange={() => setForm((p) => ({ ...p, error: "" }))}
										className="accent-emerald-400"
									/>
									<span>
										{isDe
											? "Verarbeitung durch Linker Technology GmbH gemäß Datenschutz zur Projektvorprüfung."
											: "Process inquiry via Linker Technology GmbH under Privacy Policy."}
									</span>
								</label>

								<InquiryVerification />

								{form.error && (
									<p
										role="alert"
										className="text-[11px] font-semibold text-rose-300"
									>
										{form.error}
									</p>
								)}

								<div className="flex items-center gap-2 pt-1">
									<button
										type="submit"
										disabled={form.pending}
										className="flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-full bg-emerald-400 px-4 py-3 text-xs font-bold text-[#07150f] transition hover:bg-emerald-300 cursor-pointer"
									>
										<span>
											{form.pending
												? isDe
													? "Wird gesendet …"
													: "Sending…"
												: isDe
													? "Zertifikatsmappe & Check senden"
													: "Send Dossier & Pre-Check"}
										</span>
										<ArrowRight className="h-3.5 w-3.5" />
									</button>
									<button
										type="button"
										disabled={form.pending}
										onClick={() => {
											nextFocus.current = invitation;
											setSideState("card");
										}}
										className="min-h-11 rounded-full border border-white/15 px-3 py-2.5 text-[11px] text-white/75 hover:text-white cursor-pointer"
									>
										{isDe ? "Zurück" : "Back"}
									</button>
								</div>
							</form>
						)}
					</motion.aside>
				)}

			{sideState === "done" && !fullModalOpen && form.reference && (
				<aside
					role="status"
					className="fixed bottom-18 right-5 z-40 max-w-[calc(100vw-2.5rem)] rounded-2xl bg-[#0b1d16] p-4 text-sm text-white"
				>
					<strong>{t.form.okTitle}</strong> {form.reference}
					<button
						type="button"
						aria-label={t.modalClose}
						className="ml-3 inline-grid size-11 place-items-center align-middle"
						onClick={() => setSideState("docked")}
					>
						<X size={16} />
					</button>
				</aside>
			)}
		</>
	);
}
