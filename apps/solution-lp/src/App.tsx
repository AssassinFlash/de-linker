import React, {
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from "react";
import { AnimatePresence, motion } from "framer-motion";
import {
	ArrowRight,
	ArrowUpRight,
	Copy,
	FileCheck2,
	MessageCircle,
	Phone,
	Play,
	ShieldCheck,
	X,
} from "lucide-react";
import { COPY, ScenarioScene } from "./data/copy";
import { PORTFOLIO_FAMILIES, PortfolioFamily } from "./data/portfolio";
import { CountryCode, GoalId } from "./data/systems";
import {
	ArchitectInputs,
	runSystemArchitect,
	SAMPLE_RLM_PROFILES,
} from "./data/rlmEngine";
import {
	ApplicationsTheatre,
	UnifiedProofSection,
} from "./components/BentoTraps";
import { LinkerIdentitySection } from "./components/LinkerIdentitySection";
import { SystemPortfolio } from "./components/SystemPortfolio";
import { SystemArchitect } from "./components/SystemArchitect";
import {
	attachEstimate,
	detachEstimate,
	inquiryText,
	selectionText,
} from "./data/estimate";
import { ExpressForm, LeadFormState } from "./components/ExpressForm";
import { SmartConversionPopups } from "./components/SmartConversionPopups";

import { config, lpAsset, otherLanguageUrl, submitInquiry } from "./landing";
import type { InquiryFields } from "./landing";

export const App: React.FC = () => {
	const lang = config.lang;
	const t = COPY[lang];

	const [archInputs, setArchInputs] = useState<ArchitectInputs>(() => ({
		goal: "peak",
		country: "DE",
		trafoKva: 400,
		peakKw: Math.max(...SAMPLE_RLM_PROFILES.metal_de.series96),
		existingPvKwp: 180,
		requireSts: false,
		requireDcPv: false,
		requireLowNoise: false,
		customSeries: SAMPLE_RLM_PROFILES.metal_de.series96,
	}));
	const [selectedSystemId, setSelectedSystemId] = useState<string | null>(null);

	const archResult = useMemo(
		() => runSystemArchitect(archInputs, lang),
		[archInputs, lang],
	);

	const chosenMatch = archInputs.csvStatus
		? null
		: (archResult.matched.find((m) => m.system.id === selectedSystemId) ??
			archResult.primaryMatch);

	const [form, updateForm] = useState<LeadFormState>({
		scale: "135-500kw",
		name: "",
		email: "",
		country: "DE",
		notes: "",
		gdpr: false,
		error: "",
		submitted: false,
		reference: "",
		pending: false,
	});
	function setForm(edit: React.SetStateAction<LeadFormState>) {
		updateForm((prev) => {
			const next = typeof edit === "function" ? edit(prev) : edit;
			if (
				next.selection === prev.selection &&
				(next.country !== prev.country || next.scale !== prev.scale)
			)
				return detachEstimate(next);
			return next;
		});
	}

	function changeSite(edit: React.SetStateAction<ArchitectInputs>) {
		setForm(detachEstimate);
		setSelectedSystemId(null);
		setArchInputs(edit);
	}

	function chooseSystem(id: string) {
		if (id === chosenMatch?.system.id) return;
		setForm(detachEstimate);
		setSelectedSystemId(id);
	}

	const sending = useRef(false);

	const [drawerOpen, setDrawerOpen] = useState(false);
	const [shortlistIds, setShortlistIds] = useState<string[]>([]);
	const [lightbox, setLightbox] = useState<{
		src: string;
		title: string;
	} | null>(null);
	const [videoIdx, setVideoIdx] = useState(0);
	const [videoModalIdx, setVideoModalIdx] = useState<number | null>(null);
	const [portfolioModalOpen, setPortfolioModalOpen] = useState(false);
	const [activeContextLabel, setActiveContextLabel] = useState<string>(() =>
		lang === "de" ? "15-Min-Lastspitzen (RLM)" : "15-Min Peak Shaving (RLM)",
	);
	const [toastMsg, setToastMsg] = useState("");
	const toastTimerRef = useRef<number | null>(null);
	const [openFullPopupCounter, setOpenFullPopupCounter] = useState(0);
	const [navScrolled, setNavScrolled] = useState(false);
	const [heroCoords, setHeroCoords] = useState<{ x: string; y: string } | null>(
		null,
	);
	const ledgerRef = useRef<HTMLDivElement | null>(null);

	const copyToClipboard = useCallback(
		async (value: string, success: string) => {
			let message = success;
			try {
				await navigator.clipboard.writeText(value);
				if (["sales@de-linker.com", "chester@de-linker.com"].includes(value)) {
					window.linkerTrack?.("copy_email", { surface: location.pathname });
				}
			} catch {
				message = lang === "de" ? "Kopieren nicht möglich" : "Unable to copy";
			}
			setToastMsg(message);
			if (toastTimerRef.current) window.clearTimeout(toastTimerRef.current);
			toastTimerRef.current = window.setTimeout(() => setToastMsg(""), 2400);
		},
		[lang],
	);

	// Header scroll-elevation listener (hlidaelectric.com nav is-scrolled craft)
	useEffect(() => {
		const onScroll = () => setNavScrolled(window.scrollY > 20);
		window.addEventListener("scroll", onScroll, { passive: true });
		onScroll();
		return () => window.removeEventListener("scroll", onScroll);
	}, []);

	useEffect(() => {
		const onKey = (e: KeyboardEvent) => {
			if (e.key === "Escape") {
				setDrawerOpen(false);
				setLightbox(null);
				setVideoModalIdx(null);
			}
		};
		window.addEventListener("keydown", onKey);
		return () => window.removeEventListener("keydown", onKey);
	}, []);

	const waUrl = useMemo(() => {
		const bp =
			selectionText(form.selection) ||
			`${form.scale} (${t.architect.goals.find((g) => g.id === archInputs.goal)?.label || "C&I Storage"})`;
		const msg =
			lang === "de"
				? `Guten Tag Chester, Anfrage zum C&I-Speicherprojekt (${form.country}): ${bp}.`
				: `Hello Chester, C&I battery project inquiry (${form.country}): ${bp}.`;
		return `https://wa.me/8613312892178?text=${encodeURIComponent(msg)}`;
	}, [
		form.selection,
		form.country,
		form.scale,
		archInputs.goal,
		t.architect.goals,
		lang,
	]);

	function focusInlineDesk() {
		document
			.getElementById("projektkontakt")
			?.scrollIntoView({ behavior: "smooth" });
		window.setTimeout(() => {
			document.getElementById("desk-name")?.focus();
		}, 520);
	}

	function handleHeroBarStart(e?: React.FormEvent) {
		if (e) e.preventDefault();
		const goalLabel =
			t.architect.goals.find((g) => g.id === archInputs.goal)?.label || "";
		setForm((prev) => ({
			...prev,
			selection: prev.selection || { title: goalLabel },
			submitted: false,
		}));
		focusInlineDesk();
	}

	function handleSendBlueprint() {
		if (archInputs.csvStatus) return;
		setForm((prev) => ({
			...prev,
			...attachEstimate(lang, archInputs, archResult, chosenMatch),
			estimateRemoved: false,
			submitted: false,
		}));
		focusInlineDesk();
	}

	function handleToggleShortlist(fam: PortfolioFamily) {
		setShortlistIds((prev) =>
			prev.includes(fam.id)
				? prev.filter((id) => id !== fam.id)
				: [...prev, fam.id],
		);
	}

	function handleInquireWithShortlist(overrideFamily?: PortfolioFamily) {
		const ids = overrideFamily
			? Array.from(new Set([...shortlistIds, overrideFamily.id]))
			: shortlistIds;
		if (overrideFamily && !shortlistIds.includes(overrideFamily.id)) {
			setShortlistIds(ids);
		}
		const items = PORTFOLIO_FAMILIES.filter((f) => ids.includes(f.id));
		const summary = items
			.map((f) => `${f.brandLabel || f.brand} ${f.chipLabel || f.models[0]}`)
			.join(" + ");
		setForm((prev) => ({
			...prev,
			selection: summary ? { title: summary } : prev.selection,
			submitted: false,
		}));
		focusInlineDesk();
	}

	function handleInquireScenario(scene: ScenarioScene) {
		const scale = scene.mvPreset ? "500kw-5mwh" : "135-500kw";
		setForm((prev) => ({
			...prev,
			scale,
			selection: { title: `${scene.title}: ${scene.hardwareName}` },
			submitted: false,
		}));
		focusInlineDesk();
	}

	async function sendLead(fields: InquiryFields, element: HTMLFormElement) {
		if (sending.current) return;
		sending.current = true;
		setForm((p) => ({ ...p, pending: true, error: "" }));
		try {
			const reference = await submitInquiry(fields, element);
			setForm((p) => ({ ...p, submitted: true, reference }));
			return reference;
		} finally {
			sending.current = false;
			setForm((p) => ({ ...p, pending: false }));
		}
	}

	async function handleFormSubmit(e: React.FormEvent<HTMLFormElement>) {
		e.preventDefault();
		const element = e.currentTarget;
		const okEmail = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email.trim());
		if (!form.name.trim() || !okEmail || !form.gdpr) {
			setForm((p) => ({ ...p, error: t.form.err }));
			return;
		}
		try {
			await sendLead(
				{
					source_slot:
						element.dataset.lpForm === "drawer" ? "drawer_form" : "desk_form",
					work_email: form.email.trim(),
					name_company: form.name.trim(),
					gdpr: form.gdpr,
					scale: form.scale,
					country: form.country,
					...inquiryText(form),
					attachment: form.attachment,
					website: String(new FormData(element).get("website") || ""),
				},
				element,
			);
		} catch (error) {
			setForm((p) => ({ ...p, error: (error as Error).message }));
		}
	}

	const shortlistedFamilies = useMemo(
		() => PORTFOLIO_FAMILIES.filter((f) => shortlistIds.includes(f.id)),
		[shortlistIds],
	);

	const matrixImg = "assets/hardware/three-brands-ci-lineup.webp";
	const certImg = "assets/trust/linker-unit-certificate-vde-ar-n-4110.webp";

	// Minimalist Architectural Header with Scroll-Elevation & Quick VDE-Dossier Popup Trigger
	const renderHeader = () => (
		<header
			className={`sticky top-0 z-40 w-full border-b transition-all duration-300 ${
				navScrolled
					? "border-stone-900/10 bg-white/96 shadow-[0_12px_36px_rgba(11,25,19,0.07)]"
					: "border-black/6 bg-white/92"
			} text-[#0b1913] backdrop-blur-2xl`}
		>
			<div
				className={`mx-auto flex max-w-[1640px] items-center justify-between gap-4 px-6 transition-all duration-300 md:px-14 ${
					navScrolled ? "h-17" : "h-20"
				}`}
			>
				<div className="flex items-center gap-4">
					<a href="#top" aria-label="Linker Technology GmbH">
						<img
							src={lpAsset("assets/linker-logo-light.png")}
							alt="Linker"
							className="h-7 w-auto"
						/>
					</a>
					<span className="hidden sm:inline-block border-l border-stone-900/15 pl-3.5 font-mono-tech text-[11px] font-semibold text-stone-500">
						{t.nav.entity}
					</span>
				</div>

				<nav className="hidden xl:flex items-center gap-7 whitespace-nowrap text-[13.5px] font-medium text-stone-600">
					<a
						href="#linker-standard"
						className="font-semibold text-[#0b1913] hover:text-emerald-800 transition"
					>
						{t.nav.linkerStandard}
					</a>
					<a href="#einsatzfelder" className="hover:text-[#0b1913] transition">
						{t.nav.scenarios}
					</a>
					<a
						href="#systemportfolio"
						className="hover:text-[#0b1913] transition"
					>
						{t.nav.portfolio}
					</a>
					<a href="#praxis" className="hover:text-[#0b1913] transition">
						{t.nav.cinema}
					</a>
					<a href="#vorabcheck" className="hover:text-[#0b1913] transition">
						{t.nav.precheck}
					</a>
					<a href="#projektkontakt" className="hover:text-[#0b1913] transition">
						{t.nav.contact}
					</a>
				</nav>

				<div className="flex items-center gap-2.5">
					<button
						type="button"
						onClick={() => setOpenFullPopupCounter((c) => c + 1)}
						data-testid="header-dossier-trigger"
						className="hidden md:inline-flex items-center gap-1.5 rounded-full border border-emerald-900/20 bg-emerald-50/75 px-3.5 py-1.5 text-xs font-bold text-emerald-950 transition hover:border-emerald-900 hover:bg-emerald-100 cursor-pointer"
					>
						<FileCheck2 className="h-3.5 w-3.5 text-emerald-700" />
						<span>{lang === "de" ? "VDE-Dossier" : "VDE Dossier"}</span>
					</button>

					<a
						href="tel:+491744276991"
						className="hidden lg:inline-flex items-center gap-1.5 px-2 text-xs font-semibold text-stone-700 hover:text-emerald-800"
					>
						<Phone className="h-3.5 w-3.5 text-emerald-700" />
						+49 174 4276991
					</a>

					<a
						href={otherLanguageUrl()}
						lang={lang === "de" ? "en" : "de"}
						hrefLang={lang === "de" ? "en" : "de"}
						className="inline-flex h-9 items-center rounded-full border border-stone-300 px-3.5 text-xs font-bold text-stone-800 transition hover:border-stone-900"
					>
						{t.nav.langToggle}
					</a>

					<a
						href={waUrl}
						target="_blank"
						rel="noopener noreferrer"
						aria-label="WhatsApp"
						className="inline-flex h-9 w-9 items-center justify-center rounded-full border border-stone-300 text-emerald-800 transition hover:border-emerald-800 hover:bg-emerald-50"
					>
						<MessageCircle className="h-4 w-4" />
					</a>

					<button
						type="button"
						onClick={() => setDrawerOpen(true)}
						className="inline-flex h-10 items-center rounded-full bg-[#0b1d16] px-5 text-xs font-bold text-white transition hover:bg-emerald-900"
					>
						{t.nav.cta}
					</button>
				</div>
			</div>
		</header>
	);

	// Signature C-Style Sleek 1-Step Conversion Launcher Bar (Directly Captures Scope + Work Email Above the Fold!)
	const renderHeroConversionBar = () => (
		<form
			data-lp-form="hero"
			onSubmit={handleHeroBarStart}
			className="w-full rounded-[28px] bg-white/96 p-3 text-left text-[#0b1913] shadow-[0_32px_90px_rgba(0,0,0,0.26)] backdrop-blur-2xl xl:rounded-full xl:px-5 xl:py-3"
		>
			<div className="grid grid-cols-1 items-center gap-3 md:grid-cols-2 xl:grid-cols-12">
				{/* 01 / Application */}
				<div className="xl:col-span-3 px-3 py-1 xl:border-r xl:border-stone-900/10">
					<span className="block font-mono-tech text-[10px] font-bold uppercase tracking-wider text-stone-400">
						{t.hero.barStep1}
					</span>
					<select
						value={archInputs.goal}
						onChange={(e) => {
							const g = e.target.value as GoalId;
							changeSite((p) => ({
								...p,
								goal: g,
								requireSts: g === "ups" ? true : p.requireSts,
							}));
						}}
						className="mt-0.5 w-full bg-transparent text-sm font-bold text-[#0b1913] focus:outline-none cursor-pointer"
					>
						{t.architect.goals.map((g) => (
							<option key={g.id} value={g.id} className="text-stone-900">
								{g.label}
							</option>
						))}
					</select>
				</div>

				{/* 02 / System Scale */}
				<div className="xl:col-span-2 px-3 py-1 xl:border-r xl:border-stone-900/10">
					<span className="block font-mono-tech text-[10px] font-bold uppercase tracking-wider text-stone-400">
						{t.hero.barStep2}
					</span>
					<select
						value={form.scale}
						onChange={(e) => setForm((p) => ({ ...p, scale: e.target.value }))}
						className="mt-0.5 w-full bg-transparent text-sm font-bold text-[#0b1913] focus:outline-none cursor-pointer"
					>
						{t.form.scales.map((sc) => (
							<option key={sc.id} value={sc.id} className="text-stone-900">
								{sc.title}
							</option>
						))}
					</select>
				</div>

				{/* 03 / Country */}
				<div className="xl:col-span-2 px-3 py-1 xl:border-r xl:border-stone-900/10">
					<span className="block font-mono-tech text-[10px] font-bold uppercase tracking-wider text-stone-400">
						{t.hero.barStep3}
					</span>
					<select
						value={form.country}
						onChange={(e) => {
							const cc = e.target.value as CountryCode;
							setForm((p) => ({ ...p, country: cc }));
							changeSite((p) => ({ ...p, country: cc }));
						}}
						className="mt-0.5 w-full bg-transparent text-sm font-bold text-[#0b1913] focus:outline-none cursor-pointer"
					>
						{t.form.countries.map((c) => (
							<option key={c.code} value={c.code} className="text-stone-900">
								{c.label}
							</option>
						))}
					</select>
				</div>

				{/* 04 / Work Email (Real Direct Lead Capture Input!) */}
				<div className="xl:col-span-3 px-3 py-1">
					<label
						htmlFor="hero-work-email"
						className="block font-mono-tech text-[10px] font-bold uppercase tracking-wider text-emerald-800"
					>
						{t.hero.barEmailLabel}
					</label>
					<input
						id="hero-work-email"
						type="email"
						value={form.email}
						onChange={(e) =>
							setForm((p) => ({ ...p, email: e.target.value, error: "" }))
						}
						placeholder={t.hero.barEmailPh}
						className="mt-0.5 w-full bg-transparent text-sm font-semibold text-[#0b1913] placeholder:text-stone-400 focus:outline-none"
					/>
				</div>

				{/* Single Unmistakable Conversion Action */}
				<div className="md:col-span-2 xl:col-span-2">
					<button
						type="submit"
						className="flex w-full items-center justify-center gap-2 whitespace-nowrap rounded-full bg-[#0b1d16] px-5 py-4 text-xs font-bold text-white transition hover:bg-emerald-900 cursor-pointer"
					>
						<span>{t.hero.barCtaInquire}</span>
						<ArrowRight className="h-3.5 w-3.5 shrink-0" />
					</button>
				</div>
			</div>
		</form>
	);

	// Flush Edge-to-Edge Visual Proof Ledger (4 Distinct Non-Duplicated Real Field & Linker Photos!)
	const ledgerThumbs = [
		"assets/field/pylontech-belgium-eeklo-04.webp",
		"assets/real/saj-outdoor-site.webp",
		"assets/field/goodwe-esa261-factory-9units-opt.jpg",
		"assets/trust/lk-about-capability-customer-and-linker-working-through-a-project-at-the.webp",
	];

	const renderFlushProofLedger = () => (
		<div ref={ledgerRef} className="border-b border-stone-900/12 bg-white">
			<div className="mx-auto grid max-w-[1640px] grid-cols-1 gap-6 px-6 py-8 sm:grid-cols-2 lg:grid-cols-4 lg:gap-0 md:px-14">
				{t.hero.stats.map((st, idx) => (
					<div
						key={st.val}
						className={`flex items-center gap-4 ${
							idx > 0 ? "lg:border-l lg:border-stone-900/12 lg:pl-8" : ""
						} ${idx < 3 ? "lg:pr-8" : ""}`}
					>
						<div className="flex h-15 w-15 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-[#f4f3ee]">
							<img
								src={lpAsset(ledgerThumbs[idx] || ledgerThumbs[0])}
								alt={st.lbl}
								className="h-full w-full object-cover"
							/>
						</div>
						<div className="min-w-0">
							<strong className="block font-serif-editorial text-2xl font-normal tracking-tight text-[#0b1913] xl:text-[30px]">
								{st.val}
							</strong>
							<span className="mt-0.5 block truncate text-[11px] font-bold uppercase tracking-wider text-emerald-900">
								{st.lbl}
							</span>
							<span className="block truncate text-xs text-stone-500">
								{st.detail}
							</span>
						</div>
					</div>
				))}
			</div>
		</div>
	);

	const pageContent = (
		<div id="top" className="min-h-screen bg-[#f5f4ef] text-[#0b1913]">
			{/* =====================================================================
          MOVEMENT 1: FULL-BLEED PANORAMIC B×C LIGHT HERO + FLUSH PROOF LEDGER
          (Zero outer rounded corners, zero pill soup, one unmistakable
           horizontal conversion bar, open panoramic German solar + BESS sightline)
         ===================================================================== */}
			<section className="relative w-full">
				<div className="relative flex min-h-[88vh] w-full flex-col justify-between overflow-hidden rounded-none">
					<img
						src={lpAsset("assets/field/de-eibelstadt-solar-ev-bess-aerial.jpg")}
						alt={t.hero.heroSiteCaption}
						className="absolute inset-0 h-full w-full object-cover"
					/>
					<div className="absolute inset-0 bg-gradient-to-r from-[#06150f]/86 via-[#06150f]/52 to-transparent" />
					<div className="absolute inset-0 bg-gradient-to-t from-[#06150f]/75 via-transparent to-black/10" />

					{renderHeader()}

					<div className="relative z-20 mx-auto mt-auto w-full max-w-[1640px] px-6 pt-16 pb-12 md:px-14 md:pb-16">
						{/* Balanced 12-Col Hero Composition: Left Headline + Right Live European Crane Video & Field Stack */}
						<div className="grid grid-cols-1 items-end gap-10 lg:grid-cols-12">
							<motion.div
								initial={{ opacity: 0, y: 18 }}
								animate={{ opacity: 1, y: 0 }}
								transition={{ duration: 0.55, ease: [0.22, 1, 0.36, 1] }}
								className="lg:col-span-7"
							>
								<div className="flex items-center gap-3 font-mono-tech text-[11px] font-bold uppercase tracking-[0.18em] text-emerald-300">
									<span className="h-[1px] w-8 bg-emerald-300" />
									<span>{t.hero.tag}</span>
								</div>

								<h1 className="mt-5 font-serif-editorial text-5xl font-normal leading-[1.01] tracking-[-0.02em] text-white sm:text-7xl xl:text-[82px]">
									{t.hero.h1B[0]}
									<span className="mt-1 block italic text-emerald-200">
										{t.hero.h1B[1]}
									</span>
								</h1>

								<p className="mt-5 max-w-xl text-base leading-relaxed text-white/88 md:text-lg">
									{t.hero.sub}
								</p>

								<div className="mt-7 flex flex-wrap items-center gap-x-7 gap-y-3 text-xs text-white/90">
									<div className="flex items-center gap-3">
										<div className="flex shrink-0 -space-x-2">
											<img
												src={lpAsset("assets/chester-hub-hd.jpg")}
												alt="Chester John"
												className="h-9 w-9 rounded-full border-2 border-white/80 object-cover object-top"
											/>
											<img
												src={lpAsset(
													"assets/raw/linker-colleague-office-portrait.webp",
												)}
												alt="Barleben Team Colleague"
												className="h-9 w-9 rounded-full border-2 border-white/80 object-cover object-top"
											/>
										</div>
										<span>
											<strong className="font-bold text-white">
												Chester John &amp; Team
											</strong>{" "}
											— {t.hero.teamBadge}
										</span>
									</div>

									<button
										type="button"
										onClick={() =>
											setLightbox({ src: certImg, title: "SGS VDE-AR-N 4110" })
										}
										className="inline-flex items-center gap-1.5 font-semibold text-emerald-200 underline decoration-emerald-300/60 underline-offset-4 hover:text-white cursor-pointer"
									>
										<ShieldCheck className="h-3.5 w-3.5" />
										<span>SGS VDE-AR-N 4110</span>
										<ArrowUpRight className="h-3.5 w-3.5" />
									</button>
								</div>
							</motion.div>

							{/* Right 5 Cols: HLIDA-Style Interactive CAD Telemetry + Live European Rigging Video Modal Trigger */}
							<div
								onPointerMove={(ev) => {
									const r = ev.currentTarget.getBoundingClientRect();
									const x = (
										(ev.clientX - r.left) /
										Math.max(1, r.width)
									).toFixed(3);
									const y = (
										(ev.clientY - r.top) /
										Math.max(1, r.height)
									).toFixed(3);
									setHeroCoords({ x, y });
								}}
								onPointerLeave={() => setHeroCoords(null)}
								className="hidden lg:grid lg:col-span-5 grid-cols-12 gap-3.5 relative"
							>
								{heroCoords && (
									<div className="pointer-events-none absolute -top-7 right-1 rounded-md bg-black/60 px-2.5 py-0.5 font-mono-tech text-[10px] font-bold text-emerald-300 backdrop-blur-md">
										CAD X {heroCoords.x} | Y {heroCoords.y} — 400 V / 10-20 kV
									</div>
								)}

								<button
									type="button"
									onClick={() => setVideoModalIdx(0)}
									data-testid="hero-video-trigger"
									className="group col-span-7 relative h-52 overflow-hidden rounded-[24px] border border-white/25 bg-black/40 text-left shadow-2xl cursor-pointer"
								>
									<video
										ref={(el) => {
											if (el) {
												el.muted = true;
												el.play().catch(() => {});
											}
										}}
										src={lpAsset("assets/videos/v5-pylontech-l2200-crane.mp4")}
										poster={lpAsset(
											"assets/videos/v5-pylontech-l2200-crane-poster.jpg",
										)}
										autoPlay
										muted
										loop
										playsInline
										className="h-full w-full object-cover transition duration-500 group-hover:scale-105"
									/>
									<div className="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-black/25" />
									<span className="absolute top-3 left-3 inline-flex items-center gap-1.5 rounded-md bg-black/55 px-2.5 py-1 font-mono-tech text-[10px] font-bold text-emerald-300 backdrop-blur-md">
										<Play className="h-2.5 w-2.5 fill-current" />
										LIVE EU RIGGING
									</span>
									<span className="absolute right-3 bottom-3 left-3 flex items-center justify-between text-xs font-bold text-white">
										<span>
											{lang === "de"
												? "20-ft Kranhub & 10/20-kV-Station"
												: "20-ft Crane Lift & 10/20 kV Skid"}
										</span>
										<ArrowUpRight className="h-3.5 w-3.5 shrink-0 text-emerald-300" />
									</span>
								</button>

								<button
									type="button"
									onClick={() =>
										setLightbox({
											src: "assets/raw/linker-barleben-testbay-staff.webp",
											title: t.hero.heroInsetCaption,
										})
									}
									className="group col-span-5 relative h-52 overflow-hidden rounded-[24px] border border-white/25 bg-black/40 text-left shadow-2xl cursor-pointer"
								>
									<img
										src={lpAsset(
											"assets/raw/linker-barleben-testbay-staff.webp",
										)}
										alt={t.hero.heroInsetCaption}
										className="h-full w-full object-cover transition duration-500 group-hover:scale-105"
									/>
									<div className="absolute inset-0 bg-gradient-to-t from-black/84 via-transparent to-black/20" />
									<span className="absolute top-3 left-3 rounded-md bg-black/55 px-2.5 py-1 font-mono-tech text-[9.5px] font-bold text-emerald-300 backdrop-blur-md">
										39179 BARLEBEN
									</span>
									<span className="absolute right-3 bottom-3 left-3 text-xs font-bold leading-snug text-white">
										{lang === "de"
											? "Prüffeld & Lager Barleben: Vorab-Check"
											: "Barleben Staging Bay: Hardware Check"}
									</span>
								</button>
							</div>
						</div>

						{/* Undisputed Focal Conversion Bar — Instant 0ms Visibility for Paid Search Traffic */}
						<div className="mt-11">{renderHeroConversionBar()}</div>
					</div>
				</div>

				<div className="lk-lp-dock">
					<SmartConversionPopups
						t={t}
						lang={lang}
						form={form}
						setForm={setForm}
						waUrl={waUrl}
						shortlistedFamilies={shortlistedFamilies}
						onClearShortlist={() => setShortlistIds([])}
						onJumpToShortlistInquiry={() => handleInquireWithShortlist()}
						activeContextLabel={activeContextLabel}
						hasOtherModalOpen={Boolean(
							drawerOpen ||
							lightbox ||
							videoModalIdx !== null ||
							portfolioModalOpen,
						)}
						onQuickSubmitLead={sendLead}
						toastMsg={toastMsg}
						onCopyText={copyToClipboard}
						externalOpenFullCounter={openFullPopupCounter}
					/>
				</div>
				{renderFlushProofLedger()}
			</section>
			{/* =====================================================================
          MOVEMENT 2: THE LINKER BARLEBEN STANDARD (IDENTITY, TEST BAY & EPC BACKING)
         ===================================================================== */}
			<LinkerIdentitySection
				lang={lang}
				onOpenLightbox={(src, title) => setLightbox({ src, title })}
				onJumpToInquiry={(note) => {
					setForm((prev) => ({
						...prev,
						selection: { title: note },
						submitted: false,
					}));
					focusInlineDesk();
				}}
			/>

			{/* =====================================================================
          MOVEMENT 3: EDITORIAL ACCORDION + FULL-SCALE EUROPEAN SITE GALLERY (#f5f4ef)
         ===================================================================== */}
			<ApplicationsTheatre
				t={t}
				lang={lang}
				onInquireScenario={handleInquireScenario}
				onOpenLightbox={(src, title) => setLightbox({ src, title })}
				onOpenVideoModal={(idx) => setVideoModalIdx(idx)}
				onActiveSceneChange={(lbl) => setActiveContextLabel(lbl)}
			/>

			{/* =====================================================================
          MOVEMENT 3: 3-BRAND 24-LINE BORDERLESS MUSEUM PEDESTAL SHOWROOM (#ffffff)
         ===================================================================== */}
			<SystemPortfolio
				lang={lang}
				shortlistIds={shortlistIds}
				onToggleShortlist={handleToggleShortlist}
				onInquireWithShortlist={handleInquireWithShortlist}
				onInspectContext={(lbl) => setActiveContextLabel(lbl)}
				onCopyText={copyToClipboard}
				onModalOpenStateChange={setPortfolioModalOpen}
			/>

			{/* =====================================================================
          MOVEMENT 4: WIDESCREEN EUROPEAN CINEMA + INTERACTIVE PROOF SIMULATORS (#f5f4ef)
         ===================================================================== */}
			<UnifiedProofSection
				t={t}
				lang={lang}
				videoIdx={videoIdx}
				setVideoIdx={setVideoIdx}
				onOpenLightbox={(src, title) => setLightbox({ src, title })}
				onOpenVideoModal={(idx) => setVideoModalIdx(idx)}
			/>

			{/* =====================================================================
          MOVEMENT 5: BARLEBEN GMBH CONVERSION FINALE (100% HEIGHT-MATCHED BENTO)
         ===================================================================== */}
			<section
				id="projektkontakt"
				className="border-t border-stone-900/8 bg-white py-24 md:py-32 text-[#0b1913]"
			>
				<div className="mx-auto max-w-[1640px] px-6 md:px-14">
					<div className="mb-8">
						<span className="font-mono-tech text-[11px] font-bold uppercase tracking-[0.18em] text-emerald-800">
							05 — {t.desk.kicker}
						</span>
						<h2 className="mt-2 font-serif-editorial text-4xl font-normal leading-[1.03] tracking-tight sm:text-5xl xl:text-[58px]">
							{t.desk.title[0]}{" "}
							<span className="italic text-emerald-800">{t.desk.title[1]}</span>
						</h2>
					</div>

					{/* 100%-Height-Aligned 5:7 Multi-Photo Linker Barleben Facility + 4-Field Inquiry Desk */}
					<div className="grid grid-cols-1 items-stretch gap-6 lg:grid-cols-12">
						{/* LEFT 5 COLS: Full-Height Multi-Photo Real Barleben Team, Tor 2 Loading Bay & EPAL Warehouse Bento */}
						<div className="flex flex-col justify-between rounded-[30px] bg-[#f4f3ee] p-6 sm:p-8 lg:col-span-5">
							<div className="space-y-3.5">
								<button
									type="button"
									onClick={() =>
										setLightbox({
											src: "assets/team-barleben.jpg",
											title:
												"Linker Technology GmbH — Team Barleben (Sachsen-Anhalt)",
										})
									}
									className="group relative block w-full overflow-hidden rounded-2xl text-left cursor-pointer"
								>
									<img
										src={lpAsset("assets/team-barleben.jpg")}
										alt="Linker Technology GmbH Team Barleben"
										className="h-60 w-full object-cover transition duration-500 group-hover:scale-105"
									/>
									<span className="absolute bottom-2.5 left-2.5 rounded-md bg-black/65 px-2.5 py-1 font-mono-tech text-[9.5px] font-bold text-emerald-300 backdrop-blur-md">
										LINKER TECHNOLOGY GMBH — TEAM BARLEBEN
									</span>
								</button>
								<div className="grid grid-cols-2 gap-3.5">
									<button
										type="button"
										onClick={() =>
											setLightbox({
												src: "assets/raw/linker-barleben-sprinter-handshake.webp",
												title:
													lang === "de"
														? "Barleben Team & Sprinter-Übergabe vor der Halle"
														: "Barleben Team & Sprinter Handover at Facility",
											})
										}
										className="group relative block overflow-hidden rounded-2xl text-left cursor-pointer"
									>
										<img
											src={lpAsset(
												"assets/raw/linker-barleben-sprinter-handshake.webp",
											)}
											alt="Linker Barleben Sprinter Handover"
											className="h-38 w-full object-cover transition duration-500 group-hover:scale-105"
										/>
										<span className="absolute bottom-2 left-2 rounded bg-black/65 px-2 py-0.5 font-mono-tech text-[9px] font-bold text-white">
											{lang === "de" ? "VOR ORT BARLEBEN" : "BARLEBEN FLEET"}
										</span>
									</button>
									<button
										type="button"
										onClick={() =>
											setLightbox({
												src: "assets/raw/linker-barleben-packing-bench.webp",
												title:
													lang === "de"
														? "Warenausgang 39179 Barleben — Projektkommissionierung"
														: "Barleben Outbound Staging Bench (39179)",
											})
										}
										className="group relative block overflow-hidden rounded-2xl text-left cursor-pointer"
									>
										<img
											src={lpAsset(
												"assets/raw/linker-barleben-packing-bench.webp",
											)}
											alt="Linker Barleben Outbound Packing Bench"
											className="h-38 w-full object-cover transition duration-500 group-hover:scale-105"
										/>
										<span className="absolute bottom-2 left-2 rounded bg-black/65 px-2 py-0.5 font-mono-tech text-[9px] font-bold text-white">
											{lang === "de"
												? "39179 KOMMISSIONIERUNG"
												: "39179 STAGING"}
										</span>
									</button>
								</div>
							</div>

							<div className="mt-6 rounded-2xl bg-white p-5">
								<div className="flex items-center justify-between gap-3">
									<div>
										<strong className="block text-base font-bold text-[#0b1913]">
											{t.desk.gmbhTitle}
										</strong>
										<div className="mt-0.5 text-xs text-stone-600">
											{t.desk.gmbhAddr}
										</div>
									</div>
									<span className="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1.5 font-mono-tech text-[10px] font-bold text-emerald-900">
										<ShieldCheck className="h-3.5 w-3.5 text-emerald-700" />
										<span>HRB 33824 | DE</span>
									</span>
								</div>
								<div className="mt-3 space-y-1.5 border-t border-stone-200/80 pt-3 font-mono-tech text-[11.5px] text-stone-800">
									<div className="flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5">
										<button
											type="button"
											onClick={() =>
												copyToClipboard(
													"+49 174 4276991",
													lang === "de"
														? "+49 174 4276991 kopiert"
														: "Copied +49 174 4276991",
												)
											}
											className="inline-flex items-center gap-1 font-bold text-[#0b1913] hover:text-emerald-800 cursor-pointer"
										>
											<span>Barleben (DE): +49 174 4276991</span>
											<Copy className="h-3 w-3 opacity-55" />
										</button>
										<button
											type="button"
											onClick={() =>
												copyToClipboard(
													"sales@de-linker.com",
													lang === "de"
														? "sales@de-linker.com kopiert"
														: "Copied sales@de-linker.com",
												)
											}
											data-testid="copy-sales-email"
											className="inline-flex items-center gap-1 whitespace-nowrap text-emerald-800 hover:underline cursor-pointer"
										>
											<span>sales@de-linker.com</span>
											<Copy className="h-3 w-3 opacity-70" />
										</button>
									</div>
									<div className="flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5">
										<button
											type="button"
											onClick={() =>
												copyToClipboard(
													"+86 133 1289 2178",
													lang === "de"
														? "+86 133 1289 2178 kopiert"
														: "Copied +86 133 1289 2178",
												)
											}
											className="inline-flex items-center gap-1 font-bold text-[#0b1913] hover:text-emerald-800 cursor-pointer"
										>
											<span>Engineering &amp; WA: +86 133 1289 2178</span>
											<Copy className="h-3 w-3 opacity-55" />
										</button>
										<button
											type="button"
											onClick={() =>
												copyToClipboard(
													"chester@de-linker.com",
													lang === "de"
														? "chester@de-linker.com kopiert"
														: "Copied chester@de-linker.com",
												)
											}
											className="inline-flex items-center gap-1 whitespace-nowrap text-emerald-800 hover:underline cursor-pointer"
										>
											<span>chester@de-linker.com</span>
											<Copy className="h-3 w-3 opacity-70" />
										</button>
									</div>
								</div>
							</div>
						</div>

						{/* RIGHT 7 COLS: Full-Height Matched 4-Field Technical Project Inquiry Card */}
						<div className="lg:col-span-7">
							<ExpressForm
								t={t}
								form={form}
								setForm={setForm}
								onSubmit={handleFormSubmit}
								waUrl={waUrl}
								dark={false}
								idPrefix="desk"
							/>
						</div>
					</div>

					{/* Full-Width 3-Column Compact Scope Strip (100% Space-Filled) */}
					<div className="mt-6 grid grid-cols-1 gap-5 md:grid-cols-3">
						{t.desk.faqs.map((fq, idx) => (
							<div key={fq.q} className="rounded-2xl bg-[#f4f3ee] p-5">
								<span className="font-mono-tech text-[10.5px] font-bold text-emerald-800">
									0{idx + 1}
								</span>
								<strong className="mt-1 block text-sm font-bold text-[#0b1913]">
									{fq.q}
								</strong>
								<p className="mt-2 text-xs leading-relaxed text-stone-600">
									{fq.a}
								</p>
							</div>
						))}
					</div>

					{/* Quiet 1-Line Optional Preliminary RLM/Feeder Utility Trigger */}
					<SystemArchitect
						t={t}
						lang={lang}
						dark={false}
						inputs={archInputs}
						setInputs={changeSite}
						result={archResult}
						chosenMatch={chosenMatch}
						setSelectedSystemId={chooseSystem}
						onSendBlueprint={handleSendBlueprint}
						onOpen8BrandMatrix={() =>
							setLightbox({
								src: matrixImg,
								title: t.cinema.docs[1].title,
							})
						}
					/>
				</div>
			</section>

			{/* ================= LOCKED MINIMAL CONVERSION FOOTER ================= */}
			<footer className="border-t border-stone-900/10 bg-[#f5f4ef] py-10 text-xs text-stone-600">
				<div className="mx-auto flex max-w-[1640px] flex-wrap items-center justify-between gap-4 px-6 md:px-14">
					<div className="flex items-center gap-4">
						<img
							src={lpAsset("assets/linker-logo-light.png")}
							alt="Linker"
							className="h-5 w-auto opacity-90"
						/>
						<span className="font-medium text-stone-700">{t.footer.legal}</span>
					</div>
					<div className="flex flex-wrap items-center gap-7 font-semibold">
						<a
							href={t.footer.impressumUrl}
							target="_blank"
							rel="noopener noreferrer"
							className="hover:text-[#0b1913] transition"
						>
							{t.footer.impressum}
						</a>
						<a
							href={t.footer.privacyUrl}
							target="_blank"
							rel="noopener noreferrer"
							className="hover:text-[#0b1913] transition"
						>
							{t.footer.privacy}
						</a>
						<button
							type="button"
							onClick={() => window.revisitCkyConsent?.()}
							className="hover:text-[#0b1913] transition cursor-pointer"
						>
							{t.footer.cookies}
						</button>
					</div>
				</div>
			</footer>
		</div>
	);

	return (
		<>
			<div className="no-print">
				{pageContent}

				{/* ================= SLIDE-OVER DRAWER (IF TRIGGERED) ================= */}
				<AnimatePresence>
					{drawerOpen && (
						<motion.div
							initial={{ opacity: 0 }}
							animate={{ opacity: 1 }}
							exit={{ opacity: 0 }}
							onClick={() => setDrawerOpen(false)}
							className="fixed inset-0 z-50 flex justify-end bg-stone-950/45 backdrop-blur-sm"
						>
							<motion.div
								initial={{ x: "100%" }}
								animate={{ x: 0 }}
								exit={{ x: "100%" }}
								transition={{ type: "spring", stiffness: 360, damping: 34 }}
								onClick={(e) => e.stopPropagation()}
								role="dialog"
								aria-modal="true"
								className="h-full w-full max-w-[540px] overflow-y-auto bg-white p-6 text-[#0b1913] shadow-2xl md:p-9"
							>
								<div className="mb-6 flex items-center justify-between">
									<div className="flex items-center gap-2.5">
										<span className="flex h-9 w-9 items-center justify-center rounded-full bg-[#0b1d16] text-emerald-300">
											<ShieldCheck className="h-4 w-4" />
										</span>
										<span className="text-xs font-bold">
											Chester John —{" "}
											{lang === "de"
												? "Applikations-Engineering"
												: "Engineering Desk"}
										</span>
									</div>
									<button
										type="button"
										onClick={() => setDrawerOpen(false)}
										className="inline-flex items-center gap-1.5 rounded-full bg-[#f5f4ef] px-3.5 py-1.5 text-xs font-semibold text-stone-700 cursor-pointer"
									>
										<X className="h-3.5 w-3.5" />
										{t.modalClose}
									</button>
								</div>

								<ExpressForm
									t={t}
									form={form}
									setForm={setForm}
									onSubmit={handleFormSubmit}
									waUrl={waUrl}
									dark={false}
									idPrefix="drawer"
								/>
							</motion.div>
						</motion.div>
					)}
				</AnimatePresence>

				{/* ================= HIGH-RES DOCUMENT & FIELD PHOTO LIGHTBOX ================= */}
				<AnimatePresence>
					{lightbox && (
						<motion.div
							initial={{ opacity: 0 }}
							animate={{ opacity: 1 }}
							exit={{ opacity: 0 }}
							onClick={() => setLightbox(null)}
							className="fixed inset-0 z-50 flex items-center justify-center bg-stone-950/75 p-4 backdrop-blur-md"
						>
							<motion.div
								initial={{ scale: 0.95, opacity: 0 }}
								animate={{ scale: 1, opacity: 1 }}
								exit={{ scale: 0.95, opacity: 0 }}
								onClick={(e) => e.stopPropagation()}
								role="dialog"
								aria-modal="true"
								className="max-h-[92vh] w-full max-w-6xl overflow-hidden rounded-3xl bg-white text-stone-900 shadow-2xl"
							>
								<div className="flex items-center justify-between border-b border-stone-200 px-6 py-4">
									<strong className="text-sm font-bold">
										{lightbox.title}
									</strong>
									<button
										type="button"
										onClick={() => setLightbox(null)}
										className="inline-flex items-center gap-1 rounded-full bg-[#f5f4ef] px-3.5 py-1.5 text-xs font-semibold hover:bg-stone-200 cursor-pointer"
									>
										<X className="h-3.5 w-3.5" />
										{t.modalClose}
									</button>
								</div>
								<div className="max-h-[82vh] overflow-auto bg-[#f5f4ef] p-5">
									<img
										src={lpAsset(lightbox.src)}
										alt={lightbox.title}
										className="mx-auto h-auto max-w-full rounded-xl"
									/>
								</div>
							</motion.div>
						</motion.div>
					)}
				</AnimatePresence>

				{/* ================= FULL-FRAME EUROPEAN CINEMA VIDEO MODAL ================= */}
				<AnimatePresence>
					{videoModalIdx !== null && (
						<motion.div
							initial={{ opacity: 0 }}
							animate={{ opacity: 1 }}
							exit={{ opacity: 0 }}
							onClick={() => setVideoModalIdx(null)}
							className="fixed inset-0 z-50 flex items-center justify-center bg-stone-950/82 p-4 backdrop-blur-md"
						>
							<motion.div
								initial={{ scale: 0.95, opacity: 0 }}
								animate={{ scale: 1, opacity: 1 }}
								exit={{ scale: 0.95, opacity: 0 }}
								onClick={(e) => e.stopPropagation()}
								role="dialog"
								aria-modal="true"
								data-testid="cinema-video-modal"
								className="w-full max-w-5xl overflow-hidden rounded-[28px] bg-[#08130e] text-white shadow-2xl"
							>
								<div className="flex items-center justify-between border-b border-white/10 px-6 py-4">
									<div>
										<span className="font-mono-tech text-[10.5px] font-bold uppercase tracking-wider text-emerald-300">
											{
												(t.cinema.videos[videoModalIdx] || t.cinema.videos[0])
													.loc
											}
										</span>
										<strong className="block text-sm font-bold">
											{
												(t.cinema.videos[videoModalIdx] || t.cinema.videos[0])
													.cap
											}
										</strong>
									</div>
									<button
										type="button"
										onClick={() => setVideoModalIdx(null)}
										className="inline-flex items-center gap-1 rounded-full bg-white/10 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-white/20 cursor-pointer"
									>
										<X className="h-3.5 w-3.5" />
										{t.modalClose}
									</button>
								</div>

								<div className="bg-black">
									<video
										key={
											(t.cinema.videos[videoModalIdx] || t.cinema.videos[0]).src
										}
										src={lpAsset(
											(t.cinema.videos[videoModalIdx] || t.cinema.videos[0])
												.src,
										)}
										poster={lpAsset(
											(t.cinema.videos[videoModalIdx] || t.cinema.videos[0])
												.poster,
										)}
										controls
										autoPlay
										playsInline
										className="max-h-[70vh] w-full object-contain"
									/>
								</div>

								<div className="grid grid-cols-2 divide-x divide-white/10 border-t border-white/10 sm:grid-cols-5">
									{t.cinema.videos.map((v, idx) => (
										<button
											key={v.src}
											type="button"
											onClick={() => setVideoModalIdx(idx)}
											className={`px-3.5 py-3 text-left text-xs font-bold transition cursor-pointer ${
												idx === videoModalIdx
													? "bg-emerald-400 text-[#07150f]"
													: "text-white/75 hover:bg-white/8 hover:text-white"
											}`}
										>
											<span className="block font-mono-tech text-[10px] opacity-75">
												0{idx + 1}
											</span>
											<span className="block truncate">{v.label}</span>
										</button>
									))}
								</div>
							</motion.div>
						</motion.div>
					)}
				</AnimatePresence>
			</div>

			{/* ================= PRINT-ONLY 1-PAGE A4 ENGINEERING SPEC SHEET ================= */}
			<section className="print-spec-sheet" aria-hidden="true">
				<div
					style={{
						borderBottom: "2px solid #0b1913",
						paddingBottom: 12,
						marginBottom: 16,
					}}
				>
					<strong style={{ fontSize: 18, display: "block" }}>
						Linker Technology GmbH — C&amp;I BESS System &amp; Grid-Code Summary
					</strong>
					<span style={{ fontSize: 12, color: "#444" }}>
						Steinfeldstraße 3, 39179 Barleben, Germany | +49 174 4276991 |
						sales@de-linker.com | chester@de-linker.com
					</span>
				</div>
				<div
					style={{
						display: "grid",
						gridTemplateColumns: "1fr 1fr",
						gap: 16,
						fontSize: 12.5,
					}}
				>
					<div
						style={{ border: "1px solid #ccc", borderRadius: 8, padding: 12 }}
					>
						<strong>
							{lang === "de" ? "Standortparameter" : "Site Constraints"}
						</strong>
						<div>Country: {archInputs.country}</div>
						<div>
							Transformer: {archInputs.trafoKva} kVA (Limit {archResult.limitKw}{" "}
							kW)
						</div>
						{archInputs.csvStatus ? (
							<div>
								{lang === "de"
									? "Kein gültiger Lastgang"
									: "No valid load profile"}
							</div>
						) : (
							<div>Peak Load: {archInputs.peakKw} kW</div>
						)}
						<div>Existing PV: {archInputs.existingPvKwp} kWp</div>
						{archResult.profileSummary && (
							<div>{archResult.profileSummary}</div>
						)}
					</div>
					<div
						style={{ border: "1px solid #ccc", borderRadius: 8, padding: 12 }}
					>
						<strong>
							{lang === "de"
								? "Systemorientierung"
								: "Preliminary System Match"}
						</strong>
						{chosenMatch ? (
							<>
								<div>
									{chosenMatch.units}&times; {chosenMatch.system.brand}{" "}
									{chosenMatch.system.model}
								</div>
								<div>
									Net Output: {chosenMatch.totalKw} kW /{" "}
									{chosenMatch.totalNetKwh} kWh Net AC
								</div>
								<div>
									Pad &amp; Mass: {chosenMatch.totalAreaM2} m&sup2; /{" "}
									{chosenMatch.totalWeightTons} t
								</div>
								<div>Grid Rule: {archResult.verdict.codeBadge}</div>
							</>
						) : (
							<p>
								{lang === "de"
									? "Keine Geräteauswahl. Bitte lassen Sie die Anforderungen überprüfen."
									: "No equipment selected. Please request an engineering review."}
							</p>
						)}
					</div>
				</div>
			</section>
		</>
	);
};
