import { lpAsset, verificationSlot } from "../landing";
import React, { useEffect, useMemo, useRef, useState } from "react";
import { AnimatePresence, motion } from "framer-motion";
import {
	Activity,
	ArrowRight,
	Check,
	CheckCircle2,
	Copy,
	FileCheck2,
	Maximize2,
	MessageCircle,
	Phone,
	ShieldCheck,
	Sparkles,
	X,
} from "lucide-react";
import { SiteCopy } from "../data/copy";
import { PortfolioFamily } from "../data/portfolio";
import { CountryCode, Lang } from "../data/systems";
import { LeadFormState } from "./ExpressForm";
import { EngineeringDocuments } from "./EngineeringDocuments";
import type { InquiryFields, SourceSlot } from "../landing";

export type PopupTriggerReason =
	"exit_intent" | "scroll_depth" | "active_dwell" | "spec_interest" | "manual";

interface Props {
	t: SiteCopy;
	lang: Lang;
	form: LeadFormState;
	setForm: (
		updater: LeadFormState | ((prev: LeadFormState) => LeadFormState),
	) => void;
	waUrl: string;
	shortlistedFamilies: PortfolioFamily[];
	onClearShortlist: () => void;
	onJumpToShortlistInquiry: () => void;
	activeContextLabel: string;
	hasOtherModalOpen: boolean;
	onQuickSubmitLead: (
		fields: InquiryFields,
		element: HTMLFormElement,
	) => Promise<string | undefined>;
	toastMsg: string;
	onCopyText: (val: string, label: string) => void;
	externalOpenFullCounter: number;
}

// A small screen has room for the two inline launchers, not an unsolicited overlay.
function canAutoOpen() {
	return window.matchMedia("(min-width: 64rem)").matches;
}

export const SmartConversionPopups: React.FC<Props> = ({
	t,
	lang,
	form,
	setForm,
	waUrl,
	shortlistedFamilies,
	onClearShortlist,
	onJumpToShortlistInquiry,
	activeContextLabel,
	hasOtherModalOpen,
	onQuickSubmitLead,
	toastMsg,
	onCopyText,
	externalOpenFullCounter,
}) => {
	const isDe = lang === "de";

	// Behavior telemetry tracked strictly in local tab memory (Consent Mode v2 Basic compliant)
	const [scrollPct, setScrollPct] = useState(0);
	const [activeSecId, setActiveSecId] = useState<string>("top");
	const [visibleSeconds, setVisibleSeconds] = useState(0);

	// Tier 1: Superpower-style Smart Bottom-Right Side-Card + Morph-to-Docked-Tab
	const [sideState, setSideState] = useState<
		"docked" | "card" | "capture" | "done"
	>("docked");
	const [sideTriggerReason, setSideTriggerReason] =
		useState<PopupTriggerReason>("active_dwell");
	const sideAutoShownRef = useRef(false);

	const [fullModalOpen, setFullModalOpen] = useState(false);
	const [fullTriggerReason, setFullTriggerReason] =
		useState<PopupTriggerReason>("manual");
	const [fullSource, setFullSource] = useState<SourceSlot>("exit_modal");
	const exitAutoShownRef = useRef(false);

	// Quick-Concierge Bottom-Right Popover (Barleben Direct Desk)
	const [conciergeOpen, setConciergeOpen] = useState(false);

	// Local popup form fields (pre-synced with main form)
	const [popEmail, setPopEmail] = useState(form.email);
	const [popName, setPopName] = useState(form.name);
	const [popScale, setPopScale] = useState(form.scale);
	const [popCountry, setPopCountry] = useState<CountryCode>(form.country);
	const [popGdpr, setPopGdpr] = useState(false);
	const [popErr, setPopErr] = useState("");

	useEffect(() => {
		if (form.email && !popEmail) setPopEmail(form.email);
		if (form.name && !popName) setPopName(form.name);
	}, [form.email, form.name, popEmail, popName]);

	useEffect(() => {
		setPopScale(form.scale);
	}, [form.scale]);

	// External manual triggers from header / prototype dock
	useEffect(() => {
		if (externalOpenFullCounter > 0) {
			setFullSource("exit_modal");
			setFullTriggerReason("manual");
			setFullModalOpen(true);
			setConciergeOpen(false);
		}
	}, [externalOpenFullCounter]);

	// 1. Live Scroll Progress + Active Chapter Scroll-Spy + Rapid Upward Hesitation Monitor
	const maxScrollRef = useRef(0);
	useEffect(() => {
		const chapterIds = [
			"top",
			"linker-standard",
			"einsatzfelder",
			"systemportfolio",
			"praxis",
			"projektkontakt",
		];
		let raf = 0;

		const updateScroll = () => {
			raf = 0;
			const docH = Math.max(
				1,
				document.documentElement.scrollHeight - window.innerHeight,
			);
			const pct = Math.min(
				100,
				Math.max(0, Math.round((window.scrollY / docH) * 100)),
			);
			setScrollPct(pct);
			if (pct > maxScrollRef.current) {
				maxScrollRef.current = pct;
			}

			// Determine active section in viewport
			let current = "top";
			for (const id of chapterIds) {
				const el = document.getElementById(id);
				if (!el) continue;
				const rect = el.getBoundingClientRect();
				if (rect.top <= window.innerHeight * 0.42) {
					current = id;
				}
			}
			setActiveSecId(current);

			// Auto-trigger Side-Card when visitor reaches >= 46% depth (into Portfolio/Proof) and hasn't submitted
			if (
				pct >= 46 &&
				pct < 84 &&
				canAutoOpen() &&
				!sideAutoShownRef.current &&
				!form.submitted &&
				!hasOtherModalOpen &&
				!fullModalOpen
			) {
				sideAutoShownRef.current = true;
				setSideTriggerReason("scroll_depth");
				setSideState("card");
			}
		};

		const onScroll = () => {
			if (!raf) raf = window.requestAnimationFrame(updateScroll);
		};
		window.addEventListener("scroll", onScroll, { passive: true });
		updateScroll();
		return () => {
			window.removeEventListener("scroll", onScroll);
			if (raf) window.cancelAnimationFrame(raf);
		};
	}, [form.submitted, hasOtherModalOpen, fullModalOpen]);

	// 2. Active Visible Dwell Clock (Superpower visibilityState timer pattern)
	useEffect(() => {
		let last = Date.now();
		let accMs = 0;
		const iv = window.setInterval(() => {
			const now = Date.now();
			if (document.visibilityState === "visible") {
				accMs += now - last;
				const secs = Math.floor(accMs / 1000);
				setVisibleSeconds(secs);

				if (
					secs >= 14 &&
					canAutoOpen() &&
					!sideAutoShownRef.current &&
					!form.submitted &&
					!hasOtherModalOpen &&
					!fullModalOpen &&
					activeSecId !== "projektkontakt"
				) {
					sideAutoShownRef.current = true;
					setSideTriggerReason("active_dwell");
					setSideState("card");
				}
			}
			last = now;
		}, 500);

		return () => window.clearInterval(iv);
	}, [form.submitted, hasOtherModalOpen, fullModalOpen, activeSecId]);

	// 3. Desktop Exit-Intent Vector Detector (mouseout/mouseleave at top viewport edge after 4s from initial page boot)
	const bootAtRef = useRef(Date.now());
	useEffect(() => {
		const ARM_DELAY_MS = 4000;

		const triggerExit = (
			clientY: number,
			relatedTarget: EventTarget | null,
		) => {
			if (relatedTarget || clientY > 12) return;
			if (window.innerWidth < 992) return;
			if (Date.now() - bootAtRef.current < ARM_DELAY_MS) return;
			if (exitAutoShownRef.current || form.submitted) return;
			if (hasOtherModalOpen || fullModalOpen) return;

			exitAutoShownRef.current = true;
			setFullSource("exit_modal");
			setFullTriggerReason("exit_intent");
			setFullModalOpen(true);
			setConciergeOpen(false);
		};

		const onMouseOut = (e: MouseEvent) =>
			triggerExit(e.clientY, e.relatedTarget);
		const onMouseLeave = (e: MouseEvent) => triggerExit(e.clientY, null);

		document.addEventListener("mouseout", onMouseOut);
		document.documentElement.addEventListener("mouseleave", onMouseLeave);
		return () => {
			document.removeEventListener("mouseout", onMouseOut);
			document.documentElement.removeEventListener("mouseleave", onMouseLeave);
		};
	}, [form.submitted, hasOtherModalOpen, fullModalOpen]);

	// 4. Shortlist Hesitation Trigger: if user shortlisted 2+ system lines, surface smart side card contextually
	useEffect(() => {
		if (
			shortlistedFamilies.length >= 2 &&
			canAutoOpen() &&
			!sideAutoShownRef.current &&
			!form.submitted &&
			!hasOtherModalOpen &&
			!fullModalOpen
		) {
			sideAutoShownRef.current = true;
			setSideTriggerReason("spec_interest");
			setSideState("card");
		}
	}, [
		shortlistedFamilies.length,
		form.submitted,
		hasOtherModalOpen,
		fullModalOpen,
	]);

	// Body scroll lock & Escape handler for Full Editorial Modal
	useEffect(() => {
		if (!fullModalOpen) return;
		const prevOverflow = document.documentElement.style.overflow;
		document.documentElement.style.overflow = "hidden";
		const onKey = (e: KeyboardEvent) => {
			if (e.key === "Escape") setFullModalOpen(false);
		};
		window.addEventListener("keydown", onKey);
		return () => {
			document.documentElement.style.overflow = prevOverflow;
			window.removeEventListener("keydown", onKey);
		};
	}, [fullModalOpen]);

	const reasonBadgeText = (reason: PopupTriggerReason): string => {
		if (isDe) {
			switch (reason) {
				case "exit_intent":
					return "EXIT-MONITOR — VOR DEM TAB-WECHSEL";
				case "scroll_depth":
					return `PROJEKT-MONITOR — ${scrollPct} % LESETIEFE ERKANNT`;
				case "spec_interest":
					return `SYSTEM-MONITOR — ${shortlistedFamilies.length} BAUGRUPPEN VORGEMERKT`;
				case "active_dwell":
					return `ENGINEERING-DESK — BARLEBEN AKTIV (${visibleSeconds}s)`;
				default:
					return "TECHNISCHES VORPRÜFUNGS-DOSSIER";
			}
		}
		switch (reason) {
			case "exit_intent":
				return "EXIT MONITOR — BEFORE YOU LEAVE";
			case "scroll_depth":
				return `SESSION MONITOR — ${scrollPct}% DEPTH DETECTED`;
			case "spec_interest":
				return `SYSTEM MONITOR — ${shortlistedFamilies.length} LINES SHORTLISTED`;
			case "active_dwell":
				return `ENGINEERING DESK — BARLEBEN LIVE (${visibleSeconds}s)`;
			default:
				return "TECHNICAL PRE-CHECK DOSSIER";
		}
	};

	async function handlePopupLeadSubmit(
		e: React.FormEvent<HTMLFormElement>,
		source: SourceSlot,
	) {
		e.preventDefault();
		const cleanEmail = popEmail.trim();
		const okEmail = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(cleanEmail);
		if (!okEmail || !popGdpr) {
			setPopErr(
				isDe
					? "Bitte geschäftliche E-Mail und Datenschutz-Bestätigung angeben."
					: "Please enter a valid work email and confirm privacy processing.",
			);
			return;
		}
		setPopErr("");
		const contextNote =
			shortlistedFamilies.length > 0
				? shortlistedFamilies
						.map((f) => `${f.brand} ${f.chipLabel || f.models[0]}`)
						.join(" + ")
				: activeContextLabel;

		try {
			const reference = await onQuickSubmitLead(
				{
					work_email: cleanEmail,
					name_company: popName.trim(),
					scale: popScale,
					country: popCountry,
					notes: contextNote,
					source_slot: source,
					gdpr: popGdpr,
					attached_blueprint: form.attachedBlueprint || contextNote,
					website: String(new FormData(e.currentTarget).get("website") || ""),
				},
				e.currentTarget,
			);
			if (reference) {
				setForm((prev) => ({
					...prev,
					email: cleanEmail,
					name: popName.trim(),
					scale: popScale,
					country: popCountry,
				}));
				setSideState("done");
			}
		} catch (error) {
			setPopErr((error as Error).message);
		}
	}

	const chapters = useMemo(
		() =>
			isDe
				? [
						{ id: "top", num: "00", label: "Start" },
						{ id: "linker-standard", num: "01", label: "Linker" },
						{ id: "einsatzfelder", num: "02", label: "Einsatz" },
						{ id: "systemportfolio", num: "03", label: "24 Linien" },
						{ id: "praxis", num: "04", label: "Nachweise" },
						{ id: "projektkontakt", num: "05", label: "Barleben" },
					]
				: [
						{ id: "top", num: "00", label: "Overview" },
						{ id: "linker-standard", num: "01", label: "Linker" },
						{ id: "einsatzfelder", num: "02", label: "Scenarios" },
						{ id: "systemportfolio", num: "03", label: "24 Lines" },
						{ id: "praxis", num: "04", label: "Proof" },
						{ id: "projektkontakt", num: "05", label: "Barleben" },
					],
		[isDe],
	);

	return (
		<>
			{/* ================= 0. TOP 2.5PX LIVE READING PROGRESS RIBBON ================= */}
			<div
				aria-hidden="true"
				className="pointer-events-none fixed top-0 right-0 left-0 z-50 h-[2.5px] bg-transparent"
			>
				<div
					className="h-full bg-emerald-500 transition-[width] duration-150 ease-out"
					style={{ width: `${scrollPct}%` }}
				/>
			</div>

			{/* ================= 1. HLIDA-INSPIRED RIGHT-GUTTER SLIM CHAPTER SCROLL-SPY (34PX WIDE -> ZERO CONTENT OVERLAP AT 1440PX!) ================= */}
			<nav
				aria-label={isDe ? "Seitenkapitel" : "Page chapters"}
				className="fixed top-[28%] right-2 z-30 hidden -translate-y-1/2 flex-col gap-1 rounded-full border border-stone-900/10 bg-white/92 p-1 shadow-[0_12px_32px_rgba(11,25,19,0.1)] backdrop-blur-xl xl:flex"
			>
				{chapters.map((ch) => {
					const active = activeSecId === ch.id;
					return (
						<a
							key={ch.id}
							href={`#${ch.id}`}
							title={`${ch.num} — ${ch.label}`}
							className={`group relative flex h-7 w-7 items-center justify-center rounded-full font-mono-tech text-[10px] font-bold transition ${
								active
									? "bg-[#0b1d16] text-emerald-300 shadow-xs"
									: "text-stone-500 hover:bg-stone-900/8 hover:text-[#0b1913]"
							}`}
						>
							<span>{ch.num}</span>
							<span className="pointer-events-none absolute right-9 whitespace-nowrap rounded-lg bg-[#0b1d16] px-2.5 py-1 font-sans text-[11px] font-bold text-white opacity-0 shadow-lg transition group-hover:opacity-100">
								{ch.label}
							</span>
						</a>
					);
				})}
			</nav>

			{/* ================= 2. GLOBAL COPY-TO-CLIPBOARD / ACTION FEEDBACK TOAST ================= */}
			<AnimatePresence>
				{toastMsg && (
					<motion.div
						initial={{ opacity: 0, y: -18, scale: 0.96 }}
						animate={{ opacity: 1, y: 0, scale: 1 }}
						exit={{ opacity: 0, y: -14, scale: 0.96 }}
						role="status"
						className="fixed top-22 right-6 z-50 flex items-center gap-2 rounded-full bg-[#0b1d16] px-4 py-2.5 text-xs font-bold text-white shadow-[0_18px_45px_rgba(11,29,22,0.3)]"
					>
						<Check className="h-3.5 w-3.5 text-emerald-400" />
						<span>{toastMsg}</span>
					</motion.div>
				)}
			</AnimatePresence>

			{/* ================= 3. FLOATING SHORTLIST TRAY (WHEN 1+ SYSTEM LINES SELECTED) ================= */}
			<AnimatePresence>
				{shortlistedFamilies.length > 0 &&
					activeSecId !== "projektkontakt" &&
					!fullModalOpen && (
						<motion.div
							initial={{ opacity: 0, y: 24 }}
							animate={{ opacity: 1, y: 0 }}
							exit={{ opacity: 0, y: 24 }}
							className="fixed bottom-16 left-6 z-40 hidden max-w-md items-center gap-3 rounded-2xl border border-emerald-400/30 bg-[#0b1d16] p-3 text-white shadow-[0_24px_65px_rgba(6,21,15,0.38)] md:flex"
						>
							<div className="flex -space-x-2 pl-1">
								{shortlistedFamilies.slice(0, 3).map((fam) => (
									<div
										key={fam.id}
										className="flex h-9 w-9 items-center justify-center rounded-xl border border-stone-200 bg-white p-1"
									>
										<img
											src={lpAsset(fam.img)}
											alt={fam.models[0]}
											className="h-full w-full object-contain"
										/>
									</div>
								))}
							</div>
							<div className="min-w-0 flex-1">
								<span className="block font-mono-tech text-[10px] font-bold uppercase tracking-wider text-emerald-300">
									{shortlistedFamilies.length}{" "}
									{isDe ? "Systemlinien vorgemerkt" : "System Lines Selected"}
								</span>
								<span className="block truncate text-xs font-semibold text-white/90">
									{shortlistedFamilies
										.map((f) => f.chipLabel || f.models[0])
										.join(" + ")}
								</span>
							</div>
							<button
								type="button"
								onClick={onJumpToShortlistInquiry}
								className="inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-emerald-400 px-3.5 py-2 text-xs font-bold text-[#07150f] transition hover:bg-emerald-300 cursor-pointer"
							>
								<span>{isDe ? "Übernehmen" : "Attach"}</span>
								<ArrowRight className="h-3.5 w-3.5" />
							</button>
							<button
								type="button"
								onClick={onClearShortlist}
								aria-label={isDe ? "Auswahl leeren" : "Clear shortlist"}
								className="rounded-lg p-1 text-white/60 hover:bg-white/10 hover:text-white cursor-pointer"
							>
								<X className="h-3.5 w-3.5" />
							</button>
						</motion.div>
					)}
			</AnimatePresence>

			{/* ================= 4. SUPERPOWER-INSPIRED DOCKED RIGHT-EDGE VERTICAL TAB (`is-tab`) ================= */}
			<AnimatePresence>
				{sideState === "docked" && !fullModalOpen && !form.submitted && (
					<motion.button
						type="button"
						initial={{ opacity: 0, x: 24 }}
						animate={{ opacity: 1, x: 0 }}
						exit={{ opacity: 0, x: 24 }}
						onClick={() => {
							setSideTriggerReason("manual");
							setSideState("card");
							setConciergeOpen(false);
						}}
						data-testid="smart-docked-tab"
						className="lg:fixed lg:top-[63%] lg:right-0 z-40 flex lg:-translate-y-1/2 items-center gap-2 rounded-full lg:rounded-l-2xl lg:rounded-r-none border lg:border-r-0 border-emerald-400/30 bg-[#0b1d16] px-4 lg:px-2.5 py-4 text-white shadow-[0_18px_45px_rgba(6,21,15,0.28)] transition hover:bg-emerald-950 lg:hover:pr-3.5 cursor-pointer"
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

			{/* ================= 5. SUPERPOWER-INSPIRED SMART MONITORED SIDE-CARD POPUP (`smc`) ================= */}
			<AnimatePresence>
				{(sideState === "card" || sideState === "capture") &&
					!fullModalOpen &&
					!hasOtherModalOpen && (
						<motion.aside
							initial={{ opacity: 0, y: 28, scale: 0.96 }}
							animate={{ opacity: 1, y: 0, scale: 1 }}
							exit={{ opacity: 0, y: 20, scale: 0.95 }}
							transition={{ duration: 0.34, ease: [0.16, 1, 0.3, 1] }}
							role="dialog"
							aria-label={
								isDe ? "Technische Vorprüfung" : "Engineering Pre-Check"
							}
							data-testid="smart-side-card"
							className="fixed right-5 bottom-18 z-40 w-[calc(100vw-2.5rem)] max-w-[430px] max-h-[calc(100dvh-6rem)] overflow-y-auto rounded-[26px] border border-white/15 bg-[#0b1d16] p-4 text-white shadow-[0_30px_85px_rgba(4,15,10,0.48)]"
						>
							{/* Top Monitor Telemetry Bar */}
							<div className="mb-3 flex items-center justify-between gap-2 border-b border-white/10 pb-2.5">
								<span className="inline-flex items-center gap-1.5 font-mono-tech text-[10px] font-bold tracking-wider text-emerald-300">
									<Activity className="h-3 w-3 text-emerald-400" />
									<span>{reasonBadgeText(sideTriggerReason)}</span>
								</span>

								<div className="flex items-center gap-1">
									<button
										type="button"
										onClick={() => {
											setSideState("docked");
											setFullSource("side_card");
											setFullTriggerReason(sideTriggerReason);
											setFullModalOpen(true);
										}}
										title={
											isDe ? "Vollansicht öffnen" : "Expand full dossier modal"
										}
										className="flex h-7 w-7 items-center justify-center rounded-full text-white/65 transition hover:bg-white/10 hover:text-white cursor-pointer"
									>
										<Maximize2 className="h-3.5 w-3.5" />
									</button>
									<button
										type="button"
										onClick={() => setSideState("docked")}
										aria-label={
											isDe ? "An Seitenrand andocken" : "Minimize to edge tab"
										}
										data-testid="smart-side-minimize"
										className="flex h-7 w-7 items-center justify-center rounded-full text-white/70 transition hover:bg-white/10 hover:text-white cursor-pointer"
									>
										<X className="h-4 w-4" />
									</button>
								</div>
							</div>

							{sideState === "card" ? (
								<div className="grid grid-cols-12 items-center gap-3.5">
									{/* Left Visual Thumbnail: Unique Candid Barleben Two-Engineer Desk Photo */}
									<div className="col-span-4 relative h-29 overflow-hidden rounded-2xl bg-[#f4f3ee]">
										<img
											src={lpAsset(
												"assets/raw/linker-sidecard-two-engineers.webp",
											)}
											alt="Linker Technology GmbH Engineering Team Barleben"
											className="h-full w-full object-cover object-[center_28%]"
										/>
										<div className="absolute inset-0 bg-gradient-to-t from-black/75 via-transparent to-transparent" />
										<div className="absolute right-2 bottom-2 left-2 flex items-center gap-1.5">
											<span className="h-2 w-2 shrink-0 rounded-full bg-emerald-400" />
											<span className="truncate font-mono-tech text-[9px] font-bold text-emerald-300">
												BARLEBEN TEAM
											</span>
										</div>
									</div>

									{/* Right Human Offer & 1-Click Morph */}
									<div className="col-span-8">
										<span className="inline-flex items-center gap-1.5 font-mono-tech text-[10px] font-semibold text-emerald-300/95 truncate max-w-full">
											<span className="h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-400 animate-pulse" />
											<span className="truncate">
												{isDe
													? "Chester & Team Barleben"
													: "Chester & Barleben Desk"}
											</span>
										</span>
										<h4 className="mt-1 font-serif-editorial text-xl font-normal leading-snug text-white">
											{isDe
												? "Projekt kurz mit unserem Team in Barleben abgleichen?"
												: "Review Your Site With Our Barleben Team?"}
										</h4>
										<p className="mt-1 text-[11.5px] leading-relaxed text-white/75">
											{isDe
												? "Persönliche Vorprüfung inkl. VDE-4110-Nachweisen & Systemauslegung."
												: "Personal engineering pre-check with VDE 4110 files & topology match."}
										</p>
										<div className="mt-3 flex items-center gap-2">
											<button
												type="button"
												onClick={() => setSideState("capture")}
												data-testid="smart-side-cta"
												className="inline-flex items-center gap-1.5 rounded-full bg-white px-4 py-2 text-xs font-bold text-[#0b1913] transition hover:bg-emerald-300 cursor-pointer"
											>
												<span>
													{isDe ? "Team kontaktieren" : "Ask Our Team"}
												</span>
												<ArrowRight className="h-3.5 w-3.5" />
											</button>
											<a
												href={waUrl}
												target="_blank"
												rel="noopener noreferrer"
												className="inline-flex items-center gap-1 rounded-full border border-white/20 px-3 py-2 text-[11px] font-semibold text-white/90 hover:bg-white/10"
											>
												<MessageCircle className="h-3.5 w-3.5 text-emerald-400" />
												<span>WhatsApp</span>
											</a>
										</div>
									</div>
								</div>
							) : (
								<form
									onSubmit={(e) => handlePopupLeadSubmit(e, "side_card")}
									data-lp-form="side_card"
									aria-busy={form.pending}
									noValidate
									className="space-y-2.5"
								>
									<input
										type="text"
										name="website"
										hidden
										tabIndex={-1}
										autoComplete="off"
									/>
									<div className="grid grid-cols-3 gap-1.5">
										{t.form.scales.map((sc) => (
											<button
												key={sc.id}
												type="button"
												onClick={() => setPopScale(sc.id)}
												className={`rounded-xl px-2.5 py-1.5 text-center font-mono-tech text-[10.5px] font-bold transition cursor-pointer ${
													popScale === sc.id
														? "bg-emerald-400 text-[#07150f]"
														: "bg-white/8 text-white/75 hover:bg-white/15"
												}`}
											>
												{sc.title}
											</button>
										))}
									</div>

									<input
										type="email"
										value={popEmail}
										onChange={(e) => {
											setPopEmail(e.target.value);
											setPopErr("");
										}}
										placeholder={t.form.emailPh}
										aria-label={t.form.emailLabel}
										className="w-full rounded-xl border border-white/20 bg-white/10 px-3.5 py-2.5 text-xs text-white placeholder:text-white/45 focus:border-emerald-400 focus:outline-none"
										required
									/>

									<label className="flex items-start gap-2 text-[10.5px] leading-snug text-white/75 cursor-pointer">
										<input
											type="checkbox"
											checked={popGdpr}
											onChange={(e) => setPopGdpr(e.target.checked)}
											className="mt-0.5 accent-emerald-400"
										/>
										<span>
											{isDe
												? "Verarbeitung durch Linker Technology GmbH gemäß Datenschutz zur Projektvorprüfung."
												: "Process inquiry via Linker Technology GmbH under Privacy Policy."}
										</span>
									</label>

									<div data-lp-verification ref={verificationSlot} />

									{popErr && (
										<p
											role="alert"
											className="text-[11px] font-semibold text-rose-300"
										>
											{popErr}
										</p>
									)}

									<div className="flex items-center gap-2 pt-1">
										<button
											type="submit"
											disabled={form.pending}
											className="flex flex-1 items-center justify-center gap-1.5 rounded-full bg-emerald-400 py-2.5 text-xs font-bold text-[#07150f] transition hover:bg-emerald-300 cursor-pointer"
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
											onClick={() => setSideState("card")}
											className="rounded-full border border-white/15 px-3 py-2.5 text-[11px] text-white/75 hover:text-white cursor-pointer"
										>
											{isDe ? "Zurück" : "Back"}
										</button>
									</div>
								</form>
							)}
						</motion.aside>
					)}
			</AnimatePresence>

			{sideState === "done" && !fullModalOpen && form.reference && (
				<aside
					role="status"
					className="fixed bottom-18 right-5 z-40 max-w-[calc(100vw-2.5rem)] rounded-2xl bg-[#0b1d16] p-4 text-sm text-white"
				>
					<strong>{t.form.okTitle}</strong> {form.reference}
					<button
						type="button"
						aria-label={t.modalClose}
						className="ml-3 align-middle"
						onClick={() => setSideState("docked")}
					>
						<X size={16} />
					</button>
				</aside>
			)}

			{/* ================= 6. BOTTOM-RIGHT BARLEBEN ENGINEERING QUICK-LAUNCHER BUBBLE ================= */}
			{sideState === "docked" && !fullModalOpen && (
				<div className="lg:fixed lg:right-5 lg:bottom-16 z-40">
					<AnimatePresence>
						{conciergeOpen && (
							<motion.div
								initial={{ opacity: 0, y: 12, scale: 0.95 }}
								animate={{ opacity: 1, y: 0, scale: 1 }}
								exit={{ opacity: 0, y: 12, scale: 0.95 }}
								className="max-lg:fixed max-lg:right-5 max-lg:bottom-5 max-lg:max-w-[calc(100vw-2.5rem)] max-lg:max-h-[calc(100dvh-3rem)] lg:mb-3 w-[328px] overflow-y-auto rounded-[24px] border border-stone-900/12 bg-white text-[#0b1913] shadow-[0_24px_70px_rgba(11,25,19,0.22)]"
							>
								<div className="relative h-38 w-full overflow-hidden">
									<img
										src={lpAsset(
											"assets/raw/linker-glassdoor-two-colleagues.webp",
										)}
										alt="Linker Team Barleben Entrance"
										className="h-full w-full object-cover object-[center_18%]"
									/>
									<div className="absolute inset-0 bg-gradient-to-t from-black/80 via-black/15 to-transparent" />
									<button
										type="button"
										onClick={() => setConciergeOpen(false)}
										className="absolute top-2.5 right-2.5 rounded-full bg-black/50 p-1 text-white/90 hover:bg-black/75 cursor-pointer"
									>
										<X className="h-3.5 w-3.5" />
									</button>
									<div className="absolute right-3.5 bottom-2.5 left-3.5 text-white">
										<strong className="block text-xs font-bold">
											Chester John &amp; Team Barleben
										</strong>
										<span className="inline-flex items-center gap-1.5 font-mono-tech text-[10px] text-emerald-300">
											<span className="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse" />
											{isDe
												? "Persönlicher Ansprechpartner (39179)"
												: "Direct Engineering Team (Barleben)"}
										</span>
									</div>
								</div>

								<div className="p-4 space-y-2 text-xs">
									<button
										type="button"
										onClick={() => {
											setConciergeOpen(false);
											setFullSource("concierge_popover");
											setFullTriggerReason("manual");
											setFullModalOpen(true);
										}}
										className="flex w-full items-center justify-between rounded-xl bg-[#0b1d16] px-3.5 py-2.5 font-bold text-white transition hover:bg-emerald-900 cursor-pointer"
									>
										<span className="inline-flex items-center gap-2">
											<FileCheck2 className="h-4 w-4 text-emerald-300" />
											{isDe
												? "VDE-4110-Dossier Popup öffnen"
												: "Open VDE 4110 Dossier Modal"}
										</span>
										<ArrowRight className="h-3.5 w-3.5" />
									</button>

									<button
										type="button"
										onClick={() =>
											onCopyText(
												"sales@de-linker.com",
												isDe
													? "sales@de-linker.com kopiert"
													: "Copied sales@de-linker.com",
											)
										}
										className="flex w-full items-center justify-between rounded-xl bg-[#f4f3ee] px-3.5 py-2 font-mono-tech text-[11px] font-semibold text-[#0b1913] hover:bg-[#e9e7df] cursor-pointer"
									>
										<span>sales@de-linker.com</span>
										<Copy className="h-3.5 w-3.5 text-stone-500" />
									</button>

									<button
										type="button"
										onClick={() =>
											onCopyText(
												"chester@de-linker.com",
												isDe
													? "chester@de-linker.com kopiert"
													: "Copied chester@de-linker.com",
											)
										}
										className="flex w-full items-center justify-between rounded-xl bg-[#f4f3ee] px-3.5 py-2 font-mono-tech text-[11px] font-semibold text-[#0b1913] hover:bg-[#e9e7df] cursor-pointer"
									>
										<span>chester@de-linker.com</span>
										<Copy className="h-3.5 w-3.5 text-stone-500" />
									</button>

									<div className="grid grid-cols-2 gap-2 pt-1">
										<a
											href="tel:+491744276991"
											className="inline-flex items-center justify-center gap-1.5 rounded-xl border border-stone-200 py-2 font-bold text-[#0b1913] hover:border-stone-900"
										>
											<Phone className="h-3.5 w-3.5 text-emerald-800" />
											<span>Barleben DE</span>
										</a>
										<a
											href={waUrl}
											target="_blank"
											rel="noopener noreferrer"
											className="inline-flex items-center justify-center gap-1.5 rounded-xl bg-emerald-50 py-2 font-bold text-emerald-950 hover:bg-emerald-100"
										>
											<MessageCircle className="h-3.5 w-3.5 text-emerald-700" />
											<span>WhatsApp</span>
										</a>
									</div>
								</div>
							</motion.div>
						)}
					</AnimatePresence>

					<button
						type="button"
						onClick={() => setConciergeOpen((v) => !v)}
						aria-label={
							isDe ? "Engineering Schnellkontakt" : "Engineering Quick Desk"
						}
						data-testid="concierge-bubble"
						className="group relative flex h-13 w-13 items-center justify-center rounded-full border-2 border-white bg-[#0b1d16] text-white shadow-[0_18px_42px_rgba(11,29,22,0.32)] transition hover:scale-105 cursor-pointer"
					>
						<img
							src={lpAsset("assets/real/chester-headshot.jpg")}
							alt="Chester John"
							className="h-full w-full rounded-full object-cover"
						/>
						<span className="absolute -top-0.5 -right-0.5 flex h-4.5 w-4.5 items-center justify-center rounded-full border border-white bg-emerald-500 font-mono-tech text-[10px] font-bold text-[#06150f]">
							1
						</span>
					</button>
				</div>
			)}

			{/* ================= 7. FULL EDITORIAL SPLIT-VISUAL EXIT-INTENT / DOSSIER MODAL (`#hh-modal` CRAFT) ================= */}
			<AnimatePresence>
				{fullModalOpen && (
					<motion.div
						initial={{ opacity: 0 }}
						animate={{ opacity: 1 }}
						exit={{ opacity: 0 }}
						transition={{ duration: 0.25 }}
						onClick={() => setFullModalOpen(false)}
						role="dialog"
						aria-modal="true"
						aria-labelledby="lk-smart-modal-title"
						data-testid="smart-exit-modal"
						className="fixed inset-0 z-50 flex items-center justify-center bg-stone-950/70 p-4 backdrop-blur-md"
					>
						<motion.div
							initial={{ opacity: 0, scale: 0.95, y: 20 }}
							animate={{ opacity: 1, scale: 1, y: 0 }}
							exit={{ opacity: 0, scale: 0.96, y: 16 }}
							transition={{ duration: 0.38, ease: [0.16, 1, 0.3, 1] }}
							onClick={(e) => e.stopPropagation()}
							className="relative grid max-h-[92vh] w-full max-w-5xl grid-cols-1 overflow-y-auto rounded-[32px] bg-white text-[#0b1913] shadow-[0_40px_120px_rgba(0,0,0,0.45)] lg:grid-cols-12"
						>
							{/* Top-Right Circular Close Button (Superpower #hh-modal signature) */}
							<button
								type="button"
								onClick={() => setFullModalOpen(false)}
								aria-label={t.modalClose}
								data-testid="smart-exit-close"
								className="absolute top-5 right-5 z-20 flex h-10 w-10 items-center justify-center rounded-full bg-[#f4f3ee] text-[#0b1913] transition hover:bg-[#0b1d16] hover:text-white cursor-pointer"
							>
								<X className="h-4 w-4" />
							</button>

							{/* LEFT 5 COLS: Warm Human Linker Team Collage (Group Photo + Real Staff Working!) */}
							<div className="flex flex-col justify-between bg-[#eceae2] p-6 sm:p-8 lg:col-span-5">
								<div>
									<span className="inline-flex items-center gap-1.5 rounded-lg bg-[#0b1d16] px-3 py-1.5 font-mono-tech text-[10px] font-bold tracking-wider text-emerald-300">
										<Sparkles className="h-3 w-3" />
										<span>{reasonBadgeText(fullTriggerReason)}</span>
									</span>

									{/* Main Warm Group Photo: Candid Linker Barleben Meeting Table (100% Unique Asset!) */}
									<div className="mt-4 overflow-hidden rounded-2xl border border-stone-900/8 bg-white p-2 shadow-sm">
										<div className="relative overflow-hidden rounded-xl">
											<img
												src={lpAsset(
													"assets/raw/linker-popup-team-meeting.webp",
												)}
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

									{/* Paired Candid Staff Working Scenes (Zero Reuse Anywhere Else!) */}
									<div className="mt-3.5 grid grid-cols-2 gap-3">
										<div className="overflow-hidden rounded-2xl border border-stone-900/8 bg-white p-2">
											<img
												src={lpAsset(
													"assets/raw/linker-popup-chester-desk.webp",
												)}
												alt="Chester John — Application Engineering Desk"
												className="h-28 w-full rounded-xl object-cover object-[35%_28%]"
											/>
											<strong className="mt-1.5 block truncate text-xs font-bold text-[#0b1913]">
												Chester John
											</strong>
											<span className="block truncate font-mono-tech text-[9.5px] font-semibold text-emerald-800">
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
											<strong className="mt-1.5 block truncate text-xs font-bold text-[#0b1913]">
												{isDe ? "Disposition Barleben" : "Barleben Operations"}
											</strong>
											<span className="block truncate font-mono-tech text-[9.5px] font-semibold text-emerald-800">
												{isDe
													? "Projekt- & Technikabgleich"
													: "Project & Staging Desk"}
											</span>
										</div>
									</div>
								</div>

								{/* Human Direct Contact & Session Context Card */}
								<div className="mt-5 rounded-2xl bg-white/92 p-4 text-xs">
									<div className="flex items-center justify-between gap-2">
										<span className="font-mono-tech text-[10px] font-bold uppercase tracking-wider text-emerald-800">
											{isDe
												? "PERSÖNLICHE DIREKTLEITUNG"
												: "DIRECT HUMAN COUNTERPARTY"}
										</span>
										<a
											href="tel:+491744276991"
											className="font-mono-tech text-[11px] font-bold text-[#0b1913] hover:text-emerald-800"
										>
											+49 174 4276991
										</a>
									</div>
									<strong className="mt-1 block truncate text-sm font-bold text-[#0b1913]">
										{shortlistedFamilies.length > 0
											? shortlistedFamilies
													.map(
														(f) => `${f.brand} ${f.chipLabel || f.models[0]}`,
													)
													.join(" + ")
											: activeContextLabel}
									</strong>
									<span className="mt-1 block text-[11px] text-stone-600">
										{isDe
											? "sales@de-linker.com | chester@de-linker.com — Rückmeldung direkt aus unserem Team"
											: "sales@de-linker.com | chester@de-linker.com — direct reply from our engineers"}
									</span>
								</div>
							</div>

							{/* RIGHT 7 COLS: Editorial Conversion Capture */}
							<div className="flex flex-col justify-between p-7 sm:p-10 lg:col-span-7">
								<EngineeringDocuments lang={lang} dossierOnly />
								{form.submitted ? (
									<div className="my-auto space-y-4 py-8">
										<CheckCircle2 className="h-12 w-12 text-emerald-600" />
										<h3 className="font-serif-editorial text-3xl font-normal">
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
												onClick={() => setFullModalOpen(false)}
												className="rounded-full border border-stone-300 px-6 py-3.5 text-xs font-bold text-stone-800 cursor-pointer"
											>
												{t.modalClose}
											</button>
										</div>
									</div>
								) : (
									<form
										onSubmit={(e) => handlePopupLeadSubmit(e, fullSource)}
										data-lp-form={fullSource}
										aria-busy={form.pending}
										noValidate
										className="flex h-full flex-col justify-between"
									>
										<input
											type="text"
											name="website"
											hidden
											tabIndex={-1}
											autoComplete="off"
										/>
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

											{/* 3-Column Power Tier Selector (100% Width) */}
											<div className="mt-5 grid grid-cols-3 gap-2.5">
												{t.form.scales.map((sc) => {
													const active = popScale === sc.id;
													return (
														<button
															key={sc.id}
															type="button"
															onClick={() => setPopScale(sc.id)}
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

											<div className="mt-4 grid grid-cols-1 gap-3.5 sm:grid-cols-2">
												<div>
													<label className="mb-1 block text-xs font-bold">
														{t.form.emailLabel}
													</label>
													<input
														type="email"
														value={popEmail}
														onChange={(e) => {
															setPopEmail(e.target.value);
															setPopErr("");
														}}
														placeholder={t.form.emailPh}
														className="w-full rounded-xl border border-stone-300 bg-white px-4 py-3 text-sm focus:border-[#0b1d16] focus:outline-none"
														required
													/>
												</div>
												<div>
													<label className="mb-1 block text-xs font-bold">
														{isDe
															? "Name / Unternehmen (optional)"
															: "Name / company (optional)"}
													</label>
													<input
														type="text"
														value={popName}
														onChange={(e) => setPopName(e.target.value)}
														placeholder={t.form.namePh}
														className="w-full rounded-xl border border-stone-300 bg-white px-4 py-3 text-sm focus:border-[#0b1d16] focus:outline-none"
													/>
												</div>
											</div>

											<div className="mt-3">
												<label className="mb-1 block text-xs font-bold">
													{t.form.countryLabel}
												</label>
												<div className="grid grid-cols-6 gap-1.5">
													{t.form.countries.map((c) => (
														<button
															key={c.code}
															type="button"
															onClick={() => setPopCountry(c.code)}
															className={`rounded-xl py-2 font-mono-tech text-xs font-bold transition cursor-pointer ${
																popCountry === c.code
																	? "bg-emerald-800 text-white"
																	: "bg-[#f4f3ee] text-stone-700 hover:bg-stone-200"
															}`}
														>
															{c.code}
														</button>
													))}
												</div>
											</div>

											<label className="mt-4 flex items-start gap-2.5 text-xs leading-relaxed text-stone-600 cursor-pointer">
												<input
													type="checkbox"
													checked={popGdpr}
													onChange={(e) => setPopGdpr(e.target.checked)}
													className="mt-1 accent-emerald-700"
												/>
												<span>{t.form.gdpr}</span>
											</label>

											<div data-lp-verification ref={verificationSlot} />

											{popErr && (
												<div
													role="alert"
													className="mt-3 rounded-xl border border-rose-500/30 bg-rose-50 px-3.5 py-2 text-xs font-semibold text-rose-700"
												>
													{popErr}
												</div>
											)}
										</div>

										<div className="mt-6 space-y-2.5">
											<button
												type="submit"
												disabled={form.pending}
												className="flex w-full items-center justify-center gap-2 rounded-full bg-[#0b1d16] py-4 text-sm font-bold text-white shadow-[0_14px_34px_rgba(11,29,22,0.2)] transition hover:bg-emerald-900 cursor-pointer"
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

											<div className="grid grid-cols-3 items-center pt-1 text-[11px] font-medium text-stone-500">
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
					</motion.div>
				)}
			</AnimatePresence>
		</>
	);
};
