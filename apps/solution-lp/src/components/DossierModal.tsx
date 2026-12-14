import { LandingDialog } from "./LandingDialog";
import { InquiryVerification } from "./InquiryVerification";
import { AnimatePresence, motion } from "framer-motion";

import {
	ArrowRight,
	CheckCircle2,
	MessageCircle,
	ShieldCheck,
	Sparkles,
	X,
} from "lucide-react";
import { lpAsset, type SourceSlot } from "../landing";
import type { Lang } from "../data/systems";
import { QuickInquiryDetails, type QuickInquiryProps } from "./QuickInquiry";
import { EngineeringDocuments } from "./EngineeringDocuments";
interface Props extends QuickInquiryProps {
	lang: Lang;
	fullModalOpen: boolean;
	fullSource: SourceSlot;
	closeModal: () => void;
}
export function DossierModal({
	t,
	lang,
	form,
	setForm,
	waUrl,
	summary,
	badge,
	onSubmit,
	fullModalOpen,
	fullSource,
	closeModal,
}: Props) {
	const isDe = lang === "de";
	return (
		<AnimatePresence>
			{fullModalOpen && (
				<LandingDialog
					labelledBy="lk-smart-modal-title"
					close={closeModal}
					testId="smart-exit-modal"
					returnId={
						fullSource === "side_card"
							? "lk-open-dossier"
							: fullSource === "concierge_popover"
								? "lk-open-contact"
								: undefined
					}
					className="items-center justify-center bg-stone-950/70 p-2 sm:p-4 backdrop-blur-md"
				>
					<motion.div
						initial={{ opacity: 0, scale: 0.95, y: 20 }}
						animate={{ opacity: 1, scale: 1, y: 0 }}
						exit={{ opacity: 0, scale: 0.96, y: 16 }}
						transition={{ duration: 0.38, ease: [0.16, 1, 0.3, 1] }}
						className="relative grid max-h-[calc(100dvh-2rem)] w-full max-w-5xl scroll-pt-18 grid-cols-1 overflow-y-auto overscroll-contain rounded-[24px] bg-white text-[#0b1913] shadow-[0_40px_120px_rgba(0,0,0,0.45)] lg:grid-cols-12"
					>
						<button
							type="button"
							onClick={closeModal}
							aria-label={t.modalClose}
							data-testid="smart-exit-close"
							className="sticky top-2 z-20 col-span-full row-start-1 mr-3 mt-2 flex size-11 items-center self-start justify-self-end justify-center rounded-full bg-[#f4f3ee] text-[#0b1913] transition hover:bg-[#0b1d16] hover:text-white cursor-pointer"
						>
							<X className="h-4 w-4" />
						</button>

						<div className="row-start-3 flex min-w-0 flex-col justify-between bg-[#eceae2] p-5 sm:p-8 lg:col-span-5 lg:row-start-2">
							<div>
								<span className="inline-flex items-center gap-1.5 rounded-lg bg-[#0b1d16] px-3 py-1.5 font-mono-tech text-[10px] font-bold tracking-wider text-emerald-300">
									<Sparkles className="h-3 w-3" />
									<span>{badge}</span>
								</span>

								<div className="mt-4 overflow-hidden rounded-2xl border border-stone-900/8 bg-white p-2 shadow-sm">
									<div className="relative overflow-hidden rounded-xl">
										<img
											src={lpAsset("assets/raw/linker-popup-team-meeting.webp")}
											alt="Linker Technology GmbH Team Meeting in Barleben"
											className="h-52 w-full object-cover object-[center_46%]"
										/>
										<span className="absolute top-2.5 right-2.5 inline-flex items-center gap-1 rounded-full bg-[#0b1d16]/85 px-2.5 py-1 font-mono-tech text-[9.5px] font-bold text-emerald-300 backdrop-blur-md">
											<span className="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse" />
											{isDe ? "Werktags aktiv" : "Desk Active"}
										</span>
									</div>
									<div className="flex items-center justify-between px-1.5 pt-2 pb-0.5">
										<strong className="text-xs font-bold text-[#0b1913]">
											{isDe
												? "Ihr Linker-Team in Barleben"
												: "Your Linker Team in Barleben"}
										</strong>
										<span className="font-mono-tech text-[10px] font-semibold text-emerald-800">
											39179 Barleben (DE)
										</span>
									</div>
								</div>

								<div className="mt-3.5 grid grid-cols-2 gap-3">
									<div className="overflow-hidden rounded-2xl border border-stone-900/8 bg-white p-2">
										<img
											src={lpAsset("assets/raw/linker-popup-chester-desk.webp")}
											alt="Chester John — Application Engineering Desk"
											className="h-28 w-full rounded-xl object-cover object-[35%_28%]"
										/>
										<strong className="mt-1.5 block text-xs font-bold text-[#0b1913]">
											Chester John
										</strong>
										<span className="block font-mono-tech text-[9.5px] font-semibold text-emerald-800">
											{isDe
												? "System- & Netztechnik"
												: "Application Engineering"}
										</span>
									</div>

									<div className="overflow-hidden rounded-2xl border border-stone-900/8 bg-white p-2">
										<img
											src={lpAsset(
												"assets/trust/linker-warehouse-logistics-engineer-inventory-management-desk.webp",
											)}
											alt="Linker Barleben Operations & Staging Desk"
											className="h-28 w-full rounded-xl object-cover object-center"
										/>
										<strong className="mt-1.5 block text-xs font-bold text-[#0b1913]">
											{isDe ? "Disposition Barleben" : "Barleben Operations"}
										</strong>
										<span className="block font-mono-tech text-[9.5px] font-semibold text-emerald-800">
											{isDe
												? "Projekt- & Technikabgleich"
												: "Project & Staging Desk"}
										</span>
									</div>
								</div>
							</div>

							<div className="mt-5 rounded-2xl bg-white/92 px-4 py-3 text-xs">
								<div className="flex flex-wrap items-center justify-between gap-x-2">
									<span className="font-mono-tech text-[10px] font-bold uppercase tracking-wider text-emerald-800">
										{isDe
											? "PERSÖNLICHE DIREKTLEITUNG"
											: "DIRECT HUMAN COUNTERPARTY"}
									</span>
									<a
										href="tel:+491744276991"
										className="inline-flex min-h-11 shrink-0 items-center font-mono-tech text-[11px] font-bold text-[#0b1913] hover:text-emerald-800"
									>
										+49 174 4276991
									</a>
								</div>
								<strong className="mt-1 block break-words text-sm font-bold text-[#0b1913]">
									{summary}
								</strong>
								<span className="mt-1 block text-[11px] text-stone-600">
									{isDe
										? "sales@de-linker.com | chester@de-linker.com — Rückmeldung direkt aus unserem Team"
										: "sales@de-linker.com | chester@de-linker.com — direct reply from our engineers"}
								</span>
							</div>
						</div>

						<div className="lk-dossier-body contents">
							<EngineeringDocuments lang={lang} dossierOnly />
							{form.submitted ? (
								<div className="my-auto space-y-4 py-8">
									<CheckCircle2 className="h-12 w-12 text-emerald-600" />
									<h3
										id="lk-smart-modal-title"
										className="font-serif-editorial text-3xl font-normal"
									>
										{t.form.okTitle}
									</h3>
									<p className="text-sm leading-relaxed text-stone-600">
										{t.form.okBody} <strong>{form.reference}</strong>
									</p>
									<div className="flex flex-wrap gap-3 pt-2">
										<a
											href={waUrl}
											target="_blank"
											rel="noopener noreferrer"
											className="inline-flex items-center gap-2 rounded-full bg-[#158549] px-6 py-3.5 text-xs font-bold text-white hover:bg-[#12703d]"
										>
											<MessageCircle className="h-4 w-4" />
											<span>{t.form.whatsapp}</span>
										</a>
										<button
											type="button"
											onClick={closeModal}
											className="rounded-full border border-stone-300 px-6 py-3.5 text-xs font-bold text-stone-800 cursor-pointer"
										>
											{t.modalClose}
										</button>
									</div>
								</div>
							) : (
								<form
									onSubmit={(e) => onSubmit(e, fullSource)}
									data-lp-form={fullSource}
									aria-busy={form.pending}
									noValidate
									className="flex flex-col justify-between"
								>
									<QuickInquiryDetails form={form} setForm={setForm} t={t} />
									<div>
										<span className="font-mono-tech text-[11px] font-bold uppercase tracking-[0.16em] text-emerald-800">
											{isDe
												? "PERSÖNLICHER ANSPRECHPARTNER — LINKER TEAM BARLEBEN"
												: "DIRECT HUMAN ENGINEERING DESK — LINKER BARLEBEN"}
										</span>
										<h2
											id="lk-smart-modal-title"
											className="mt-2 font-serif-editorial text-3xl font-normal leading-[1.08] tracking-tight sm:text-4xl"
										>
											{isDe
												? "Direkt mit unserem Team in Barleben sprechen."
												: "Speak Directly With Our Barleben Engineering Team."}
										</h2>
										<p className="mt-2.5 text-sm leading-relaxed text-stone-600">
											{isDe
												? "Kein Callcenter, kein Bot: Chester John und unsere Kollegen in Barleben prüfen Ihren Netzpunkt, VDE-4110-Nachweise und die passende Systemkombination persönlich."
												: "No call center, no bot: Chester John and our colleagues in Barleben personally review your grid point, VDE 4110 files, and matched 3-brand topology."}
										</p>

										<div className="lk-power-tiers mt-5 grid grid-cols-3 gap-2.5">
											{t.form.scales.map((sc) => {
												const active = form.scale === sc.id;
												return (
													<button
														key={sc.id}
														aria-pressed={active}
														type="button"
														disabled={form.pending}
														onClick={() =>
															setForm((p) => ({ ...p, scale: sc.id }))
														}
														className={`rounded-2xl border px-3.5 py-2.5 text-left transition cursor-pointer ${
															active
																? "border-[#0b1d16] bg-[#0b1d16] text-white"
																: "border-stone-200 bg-[#f7f6f1] text-stone-800 hover:border-stone-400"
														}`}
													>
														<strong className="block text-xs font-bold">
															{sc.title}
														</strong>
														<span
															className={`block text-[10px] ${
																active ? "text-emerald-300" : "text-stone-500"
															}`}
														>
															{sc.sub}
														</span>
													</button>
												);
											})}
										</div>

										<div className="mt-5 grid grid-cols-1 items-end gap-5 sm:grid-cols-2">
											<div>
												<label
													htmlFor="dossier-email"
													className="mb-2 block text-sm font-semibold leading-snug"
												>
													{t.form.emailLabel}
												</label>
												<input
													id="dossier-email"
													disabled={form.pending}
													type="email"
													value={form.email}
													onChange={(e) => {
														setForm((p) => ({
															...p,
															email: e.target.value,
															error: "",
														}));
													}}
													placeholder={t.form.emailPh}
													className="w-full rounded-xl border border-stone-300 bg-white px-4 py-3 text-sm focus:border-[#0b1d16] focus:outline-none"
													required
												/>
											</div>
											<div>
												<label
													htmlFor="dossier-name"
													className="mb-2 block text-sm font-semibold leading-snug"
												>
													{isDe
														? "Name / Unternehmen (optional)"
														: "Name / company (optional)"}
												</label>
												<input
													id="dossier-name"
													disabled={form.pending}
													type="text"
													value={form.name}
													onChange={(e) =>
														setForm((p) => ({ ...p, name: e.target.value }))
													}
													placeholder={t.form.namePh}
													className="w-full rounded-xl border border-stone-300 bg-white px-4 py-3 text-sm focus:border-[#0b1d16] focus:outline-none"
												/>
											</div>
										</div>

										<div className="mt-5">
											<span
												id="dossier-country"
												className="mb-2 block text-sm font-semibold leading-snug"
											>
												{t.form.countryLabel}
											</span>
											<div
												role="group"
												aria-labelledby="dossier-country"
												className="grid grid-cols-3 gap-2 min-[410px]:grid-cols-6"
											>
												{t.form.countries.map((c) => (
													<button
														key={c.code}
														aria-pressed={form.country === c.code}
														type="button"
														disabled={form.pending}
														onClick={() =>
															setForm((p) => ({ ...p, country: c.code }))
														}
														className={`rounded-xl py-2 font-mono-tech text-xs font-bold transition cursor-pointer ${
															form.country === c.code
																? "bg-emerald-800 text-white"
																: "bg-[#f4f3ee] text-stone-700 hover:bg-stone-200"
														}`}
													>
														{c.code}
													</button>
												))}
											</div>
										</div>

										<label className="mt-5 flex items-start gap-3 text-[13px] leading-relaxed text-stone-600 cursor-pointer">
											<input
												disabled={form.pending}
												type="checkbox"
												name="gdpr"
												onChange={() => setForm((p) => ({ ...p, error: "" }))}
												className="accent-emerald-700"
											/>
											<span>{t.form.gdpr}</span>
										</label>

										<InquiryVerification />

										{form.error && (
											<div
												role="alert"
												className="mt-3 rounded-xl border border-rose-500/30 bg-rose-50 px-3.5 py-2 text-xs font-semibold text-rose-700"
											>
												{form.error}
											</div>
										)}
									</div>

									<div className="mt-6 space-y-2.5">
										<button
											type="submit"
											disabled={form.pending}
											className="flex w-full items-center justify-center gap-2 rounded-full bg-[#0b1d16] px-4 py-4 text-sm font-bold text-white shadow-[0_14px_34px_rgba(11,29,22,0.2)] transition hover:bg-emerald-900 cursor-pointer"
										>
											<span>
												{form.pending
													? isDe
														? "Wird gesendet …"
														: "Sending…"
													: isDe
														? "Vorprüfung & SGS-Zertifikatsmappe anfordern"
														: "Request Pre-Check & SGS Certificate Dossier"}
											</span>
											<ArrowRight className="h-4 w-4" />
										</button>

										<div className="flex flex-wrap items-center justify-center gap-x-4 gap-y-2 pt-2 text-[11px] sm:justify-between font-medium text-stone-500">
											<span className="inline-flex items-center gap-1 text-emerald-800 font-semibold">
												<ShieldCheck className="h-3.5 w-3.5" />
												SGS VDE 4110
											</span>
											<span className="text-center">Barleben GmbH</span>
											<span className="text-right">
												{isDe ? "Reines B2B ≥ 30 kW" : "Strictly B2B ≥ 30 kW"}
											</span>
										</div>
									</div>
								</form>
							)}
						</div>
					</motion.div>
				</LandingDialog>
			)}
		</AnimatePresence>
	);
}
