import { lpAsset } from "../landing";
import React, {
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from "react";
import { AnimatePresence, motion } from "framer-motion";
import {
	ArrowLeft,
	ArrowRight,
	ArrowUpRight,
	Camera,
	Check,
	ChevronDown,
	Copy,
	Plus,
	ShieldCheck,
	Table2,
	X,
} from "lucide-react";
import {
	BrandKey,
	ENGINEERING_MATRICES,
	PORTFOLIO_FAMILIES,
	PortfolioFamily,
	SubsystemRole,
} from "../data/portfolio";
import { Lang } from "../data/systems";

interface Props {
	lang: Lang;
	shortlistIds: string[];
	onToggleShortlist: (family: PortfolioFamily) => void;
	onInquireWithShortlist: (overrideFamily?: PortfolioFamily) => void;
	onInspectContext?: (label: string) => void;
	onCopyText?: (val: string, label: string) => void;
	onModalOpenStateChange?: (open: boolean) => void;
}

const BRAND_HERO_PHOTO: Record<
	BrandKey,
	{ img: string; caption: { de: string; en: string } }
> = {
	all: {
		img: "assets/raw/linker-barleben-forklift-team.webp",
		caption: {
			de: "LAGER BARLEBEN (39179) — GOODWE / SAJ / PYLONTECH KOMMISSIONIERUNG",
			en: "BARLEBEN WAREHOUSE (39179) — GOODWE / SAJ / PYLONTECH PALLET STAGING",
		},
	},
	GoodWe: {
		img: "assets/real/austria-hv-bess-site.webp",
		caption: {
			de: "GOODWE C&I PRAXIS — 55 AKTIVE SKUS & 132 HINTERLEGTE ORIGINAL-PDFS",
			en: "GOODWE C&I IN THE FIELD — 55 ACTIVE SKUS & 132 HOSTED OEM PDFS",
		},
	},
	SAJ: {
		img: "assets/field/saj-stakk-se-site1.jpg",
		caption: {
			de: "SAJ COMMERCIAL PRAXIS — 34 AKTIVE SKUS VON 5 BIS 500 KW KASKADE",
			en: "SAJ COMMERCIAL IN THE FIELD — 34 ACTIVE SKUS FROM 5 TO 500 KW CASCADE",
		},
	},
	Pylontech: {
		img: "assets/field/pyl-5x-l260-row.webp",
		caption: {
			de: "PYLONTECH C&I PRAXIS — VOM 1,24-M²-SCHRANK BIS ZUM 3,34-MWH-CONTAINER",
			en: "PYLONTECH C&I IN THE FIELD — FROM 1.24 M² CABINET TO 3.34 MWH CONTAINER",
		},
	},
};

// Other chapters change their photos independently as the visitor switches scenes or systems.
function usePhotosInOtherChapters() {
	const section = useRef<HTMLElement>(null);
	const [sources, setSources] = useState<string[]>([]);
	useLayoutEffect(() => {
		const gallery = section.current;
		const root = gallery?.closest("#root");
		if (!gallery || !root) return;
		const read = () => {
			const images = [...root.querySelectorAll<HTMLImageElement>("img[src]")];
			setSources(
				images
					.filter((img) => !gallery.contains(img))
					.map((img) => img.getAttribute("src")!),
			);
		};
		function containsImage(node: Node) {
			return (
				node instanceof Element &&
				(node.matches("img") || node.querySelector("img") !== null)
			);
		}
		const observer = new MutationObserver((records) => {
			if (
				records.some(
					(record) =>
						!gallery.contains(record.target) &&
						(record.type === "attributes" ||
							[...record.addedNodes, ...record.removedNodes].some(
								containsImage,
							)),
				)
			)
				read();
		});
		read();
		observer.observe(root, {
			subtree: true,
			childList: true,
			attributes: true,
			attributeFilter: ["src"],
		});
		return () => observer.disconnect();
	}, []);
	return { section, sources };
}

export const SystemPortfolio: React.FC<Props> = ({
	lang,
	shortlistIds,
	onToggleShortlist,
	onInquireWithShortlist,
	onInspectContext,
	onCopyText,
	onModalOpenStateChange,
}) => {
	const isDe = lang === "de";
	const [brandFilter, setBrandFilter] = useState<BrandKey>("all");
	const [roleFilter, setRoleFilter] = useState<SubsystemRole>("all");
	const [expandAllDefault, setExpandAllDefault] = useState(false);
	const [hoveredFieldPreviewId, setHoveredFieldPreviewId] = useState<
		string | null
	>(null);
	const [activeDetail, setActiveDetail] = useState<PortfolioFamily | null>(
		null,
	);
	const [detailStageMode, setDetailStageMode] = useState<"studio" | "field">(
		"studio",
	);
	const [detailScanTick, setDetailScanTick] = useState(0);
	const [matrixModalOpen, setMatrixModalOpen] = useState(false);
	const [matrixTab, setMatrixTab] = useState(0);

	useEffect(() => {
		onModalOpenStateChange?.(Boolean(activeDetail || matrixModalOpen));
	}, [activeDetail, matrixModalOpen, onModalOpenStateChange]);

	const brandGrid: { id: BrandKey; title: string; sub: string }[] = isDe
		? [
				{
					id: "all",
					title: "Alle 3 Kernmarken",
					sub: "24 Systemlinien | 91+ SKUs",
				},
				{ id: "GoodWe", title: "GoodWe", sub: "12 Linien | 3-125 kW & MWh" },
				{ id: "SAJ", title: "SAJ", sub: "7 Linien | 5-50 kW & CB2" },
				{
					id: "Pylontech",
					title: "Pylontech & Messung",
					sub: "5 Linien | L260 - 3,34 MWh",
				},
			]
		: [
				{
					id: "all",
					title: "All 3 Core Brands",
					sub: "24 System Lines | 91+ SKUs",
				},
				{ id: "GoodWe", title: "GoodWe", sub: "12 Lines | 3-125 kW & MWh" },
				{ id: "SAJ", title: "SAJ", sub: "7 Lines | 5-50 kW & CB2" },
				{
					id: "Pylontech",
					title: "Pylontech & Metering",
					sub: "5 Lines | L260 - 3.34 MWh",
				},
			];

	const roleGrid: { id: SubsystemRole; label: string }[] = isDe
		? [
				{ id: "all", label: "Alle Baugruppen (24)" },
				{ id: "all-in-one", label: "All-in-One & 20-ft" },
				{ id: "inverters", label: "Hybrid- & String-WR" },
				{ id: "batteries", label: "HV-Schränke & Racks" },
				{ id: "transfer", label: "STS & ATS Backup" },
				{ id: "ems-ev", label: "EMS, Zähler & Wallbox" },
			]
		: [
				{ id: "all", label: "All Subsystems (24)" },
				{ id: "all-in-one", label: "All-in-One & 20-ft" },
				{ id: "inverters", label: "Hybrid & String PCS" },
				{ id: "batteries", label: "HV Cabinets & Racks" },
				{ id: "transfer", label: "STS & ATS Backup" },
				{ id: "ems-ev", label: "EMS, Meters & EV" },
			];

	const matchingFamilies = useMemo(() => {
		const filtered = PORTFOLIO_FAMILIES.filter((f) => {
			if (brandFilter !== "all" && f.brand !== brandFilter) return false;
			if (roleFilter !== "all" && f.role !== roleFilter) return false;
			return true;
		});
		if (brandFilter !== "all") return filtered;
		const gw = filtered.filter((f) => f.brand === "GoodWe");
		const saj = filtered.filter((f) => f.brand === "SAJ");
		const pyl = filtered.filter((f) => f.brand === "Pylontech");
		const interleaved: PortfolioFamily[] = [];
		const maxLen = Math.max(gw.length, saj.length, pyl.length);
		for (let i = 0; i < maxLen; i++) {
			if (gw[i]) interleaved.push(gw[i]);
			if (saj[i]) interleaved.push(saj[i]);
			if (pyl[i]) interleaved.push(pyl[i]);
		}
		return interleaved;
	}, [brandFilter, roleFilter]);

	const isUnfiltered = brandFilter === "all" && roleFilter === "all";
	const visibleFamilies = useMemo(() => {
		if (!isUnfiltered || expandAllDefault) return matchingFamilies;
		return matchingFamilies.filter((f) => f.featuredDefault);
	}, [isUnfiltered, expandAllDefault, matchingFamilies]);

	const shortlistedFamilies = useMemo(
		() => PORTFOLIO_FAMILIES.filter((f) => shortlistIds.includes(f.id)),
		[shortlistIds],
	);

	function openFamilyDetail(
		fam: PortfolioFamily,
		initialView: "studio" | "field" = "studio",
	) {
		setActiveDetail(fam);
		setDetailStageMode(initialView);
		setDetailScanTick((n) => n + 1);
		onInspectContext?.(
			`${fam.brandLabel || fam.brand} ${fam.chipLabel || fam.models[0]}`,
		);
	}

	// Superpower sp2-modal-sidenav style Prev/Next keyboard & button navigation across matching lines
	const activeDetailIdx = useMemo(
		() =>
			activeDetail
				? matchingFamilies.findIndex((f) => f.id === activeDetail.id)
				: -1,
		[activeDetail, matchingFamilies],
	);

	function stepDetail(delta: number) {
		if (!matchingFamilies.length || activeDetailIdx < 0) return;
		const nextIdx =
			(activeDetailIdx + delta + matchingFamilies.length) %
			matchingFamilies.length;
		const nextFam = matchingFamilies[nextIdx];
		setActiveDetail(nextFam);
		setDetailScanTick((n) => n + 1);
		onInspectContext?.(
			`${nextFam.brandLabel || nextFam.brand} ${nextFam.chipLabel || nextFam.models[0]}`,
		);
	}

	useEffect(() => {
		if (!activeDetail) return;
		const onKey = (e: KeyboardEvent) => {
			if (e.key === "Escape") setActiveDetail(null);
			else if (e.key === "ArrowRight") stepDetail(1);
			else if (e.key === "ArrowLeft") stepDetail(-1);
		};
		window.addEventListener("keydown", onKey);
		return () => window.removeEventListener("keydown", onKey);
	}, [activeDetail, activeDetailIdx, matchingFamilies]);

	const activeMatrix =
		ENGINEERING_MATRICES[matrixTab] || ENGINEERING_MATRICES[0];
	const heroMedia = BRAND_HERO_PHOTO[brandFilter];
	const { section, sources } = usePhotosInOtherChapters();
	const usedPhotos = new Set(sources);
	usedPhotos.add(lpAsset(heroMedia.img));
	for (const family of visibleFamilies) usedPhotos.add(lpAsset(family.img));
	if (activeDetail && detailStageMode === "field")
		usedPhotos.add(lpAsset(activeDetail.fieldImg));

	const thumbnailIds = new Set<string>();
	for (const family of visibleFamilies) {
		const src = lpAsset(family.fieldImg);
		if (!usedPhotos.has(src)) {
			thumbnailIds.add(family.id);
			usedPhotos.add(src);
		}
	}

	return (
		<section
			id="systemportfolio"
			ref={section}
			className="border-t border-stone-900/8 bg-white py-24 md:py-32 text-[#0b1913]"
		>
			<div className="mx-auto max-w-[1640px] px-6 md:px-14">
				{/* ================= MULTIMEDIA BRAND HERO BANNER (FIELD PHOTO + 3-BRAND STUDIO LINEUP) ================= */}
				<div className="grid grid-cols-1 gap-5 lg:grid-cols-12 lg:h-[340px]">
					<div className="relative min-h-[260px] overflow-hidden rounded-[28px] bg-[#0c1a14] lg:col-span-7">
						<AnimatePresence mode="wait">
							<motion.img
								key={heroMedia.img}
								src={lpAsset(heroMedia.img)}
								alt={heroMedia.caption[lang]}
								initial={{ opacity: 0.35, scale: 1.03 }}
								animate={{ opacity: 1, scale: 1 }}
								exit={{ opacity: 0.35 }}
								transition={{ duration: 0.45 }}
								className="absolute inset-0 h-full w-full object-cover"
							/>
						</AnimatePresence>
						<div className="absolute inset-0 bg-gradient-to-t from-black/82 via-black/30 to-black/20" />

						<div className="relative z-10 flex h-full flex-col justify-between p-7 text-white sm:p-9">
							<span className="w-fit rounded-lg bg-black/55 px-3 py-1.5 font-mono-tech text-[10.5px] font-bold tracking-wider text-emerald-300 backdrop-blur-md">
								03 — {heroMedia.caption[lang]}
							</span>

							<div>
								<h2 className="font-serif-editorial text-4xl font-normal leading-[1.03] sm:text-5xl xl:text-[56px]">
									{isDe ? "Von Linker integriert." : "Integrated by Linker."}{" "}
									<span className="italic text-emerald-200">
										{isDe ? "24 Systemlinien." : "24 System Lines."}
									</span>
								</h2>
							</div>
						</div>
					</div>

					<div className="flex flex-col justify-between overflow-hidden rounded-[28px] bg-[#f4f3ee] p-6 sm:p-7 lg:col-span-5">
						<div className="flex items-center justify-between gap-3">
							<span className="font-mono-tech text-[10.5px] font-bold uppercase tracking-wider text-emerald-800">
								SAJ CHS2 / GOODWE ET &amp; BAT-C / PYLONTECH L260
							</span>
							<button
								type="button"
								onClick={() => setMatrixModalOpen(true)}
								className="inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-white px-3.5 py-2 text-xs font-bold text-[#0b1913] shadow-2xs transition hover:bg-[#0b1d16] hover:text-white cursor-pointer"
							>
								<Table2 className="h-3.5 w-3.5" />
								<span>{isDe ? "Schwellentabelle" : "Sizing Matrix"}</span>
							</button>
						</div>

						<div className="my-3 flex flex-1 items-center justify-center overflow-hidden rounded-2xl bg-white p-3">
							<img
								src={lpAsset("assets/hardware/three-brands-ci-lineup.webp")}
								alt="SAJ CHS2, GoodWe ET + BAT-C, Pylontech L260-OMNI"
								className="max-h-[168px] w-full object-contain"
							/>
						</div>

						<div className="grid grid-cols-3 divide-x divide-stone-900/12 text-center font-mono-tech text-xs">
							<div className="pr-2">
								<strong className="block text-sm font-bold text-[#0b1913]">
									55 SKUs
								</strong>
								<span className="text-[10.5px] text-stone-500">
									GoodWe (132 PDFs)
								</span>
							</div>
							<div className="px-2">
								<strong className="block text-sm font-bold text-[#0b1913]">
									34 SKUs
								</strong>
								<span className="text-[10.5px] text-stone-500">
									SAJ (43 PDFs)
								</span>
							</div>
							<div className="pl-2">
								<strong className="block text-sm font-bold text-[#0b1913]">
									10 kWh-3,3 MWh
								</strong>
								<span className="text-[10.5px] text-stone-500">
									Pylontech &amp; Chint
								</span>
							</div>
						</div>
					</div>
				</div>

				{/* ================= 100%-FILLED EXACT 4-COLUMN BRAND BAR + 6-COLUMN SUBSYSTEM BAR ================= */}
				<div className="mt-5 grid grid-cols-2 gap-2.5 lg:grid-cols-4">
					{brandGrid.map((b) => {
						const active = brandFilter === b.id;
						return (
							<button
								key={b.id}
								type="button"
								onClick={() => {
									setBrandFilter(b.id);
									if (b.id !== "all") onInspectContext?.(b.title);
								}}
								className={`flex items-center justify-between rounded-2xl px-5 py-3.5 text-left transition cursor-pointer ${
									active
										? "bg-[#0b1d16] text-white shadow-md"
										: "bg-[#f4f3ee] text-stone-800 hover:bg-[#eae8e0]"
								}`}
							>
								<div className="min-w-0">
									<strong className="block truncate text-sm font-bold sm:text-base">
										{b.title}
									</strong>
									<span
										className={`block truncate font-mono-tech text-[10.5px] ${
											active ? "text-emerald-300" : "text-stone-500"
										}`}
									>
										{b.sub}
									</span>
								</div>
								<ArrowUpRight
									className={`h-4 w-4 shrink-0 ${
										active ? "text-emerald-300" : "text-stone-400"
									}`}
								/>
							</button>
						);
					})}
				</div>

				<div className="mt-2.5 grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6">
					{roleGrid.map((r) => {
						const active = roleFilter === r.id;
						return (
							<button
								key={r.id}
								type="button"
								onClick={() => setRoleFilter(r.id)}
								className={`rounded-xl px-3.5 py-2.5 text-center text-xs font-bold transition cursor-pointer ${
									active
										? "bg-emerald-800 text-white"
										: "border border-stone-900/10 bg-white text-stone-700 hover:border-stone-900/30"
								}`}
							>
								{r.label}
							</button>
						);
					})}
				</div>

				{/* ================= SHORTLIST CONVERSION BAR (IF 1+ SELECTED) ================= */}
				<AnimatePresence>
					{shortlistedFamilies.length > 0 && (
						<motion.div
							initial={{ opacity: 0, y: -8 }}
							animate={{ opacity: 1, y: 0 }}
							exit={{ opacity: 0, y: -8 }}
							className="mt-5 flex flex-col gap-3 rounded-2xl bg-[#0b1d16] px-6 py-4 text-white sm:flex-row sm:items-center sm:justify-between"
						>
							<div className="text-xs">
								<span className="font-mono-tech font-bold uppercase tracking-wider text-emerald-300">
									{isDe
										? `${shortlistedFamilies.length} Systemlinien ausgewählt: `
										: `${shortlistedFamilies.length} System Lines Selected: `}
								</span>
								<span className="font-medium text-white/90">
									{shortlistedFamilies
										.map(
											(sf) =>
												`${sf.brandLabel || sf.brand} ${sf.chipLabel || sf.models[0]}`,
										)
										.join("  +  ")}
								</span>
							</div>

							<button
								type="button"
								onClick={() => onInquireWithShortlist()}
								className="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-emerald-400 px-5 py-2.5 text-xs font-bold text-[#07150f] transition hover:bg-emerald-300 cursor-pointer"
							>
								<span>
									{isDe
										? "Auswahl in Anfrage übernehmen"
										: "Attach Selection to Inquiry"}
								</span>
								<ArrowRight className="h-3.5 w-3.5" />
							</button>
						</motion.div>
					)}
				</AnimatePresence>

				{/* ================= 4-COLUMN INTERACTIVE HARDWARE TILES (HLIDA CAD CORNERS + LIVE FIELD LAYER SWAP) ================= */}
				<div className="mt-6 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
					{visibleFamilies.map((fam) => {
						const isShortlisted = shortlistIds.includes(fam.id);
						const hasThumbnail = thumbnailIds.has(fam.id);
						const isFieldPreview =
							hasThumbnail && hoveredFieldPreviewId === fam.id;
						const brandTag = (fam.brandLabel || fam.brand).replace(
							/\s*\(.*\)/,
							"",
						);

						return (
							<div
								key={fam.id}
								className={`group lk-cad-corners relative flex h-[355px] flex-col justify-between overflow-hidden rounded-[26px] p-5 transition duration-300 ${
									isShortlisted
										? "bg-[#e7efe9] ring-2 ring-emerald-800"
										: "bg-[#f4f3ee] hover:bg-[#eceae3] hover:-translate-y-0.5"
								}`}
							>
								{/* Live Full-Bleed European Field Cross-Preview Layer (when hovering top-right PiP!) */}
								{isFieldPreview && (
									<div className="pointer-events-none absolute inset-0 z-10 overflow-hidden">
										<img
											src={lpAsset(fam.fieldImg)}
											alt={fam.name[lang]}
											className="h-full w-full object-cover"
										/>
										<div className="absolute inset-0 bg-gradient-to-t from-black/80 via-black/20 to-black/35" />
										<span className="lk-scanline" />
									</div>
								)}

								{/* Top Row: Brand + Real Field Installation PiP Trigger + Shortlist Button */}
								<div className="relative z-20 flex items-center justify-between gap-2">
									<span
										className={`font-mono-tech text-[10.5px] font-bold uppercase tracking-[0.15em] transition ${
											isFieldPreview ? "text-emerald-300" : "text-stone-600"
										}`}
									>
										{isFieldPreview
											? isDe
												? "EU-PRAXISANSICHT"
												: "EU FIELD VIEW"
											: brandTag}
									</span>

									<div className="flex items-center gap-2">
										<button
											type="button"
											onMouseEnter={() =>
												setHoveredFieldPreviewId(hasThumbnail ? fam.id : null)
											}
											onMouseLeave={() => setHoveredFieldPreviewId(null)}
											onClick={() => openFamilyDetail(fam, "field")}
											aria-label={
												(isDe
													? "Baustellenbild öffnen: "
													: "Open field image: ") + fam.name[lang]
											}
											title={
												isDe
													? hasThumbnail
														? "Überfahren für Praxisansicht / Klicken für Details"
														: "Baustellenbild öffnen"
													: hasThumbnail
														? "Hover for field preview / click for details"
														: "Open field image"
											}
											className={`inline-flex h-9 w-13 items-center justify-center overflow-hidden rounded-lg border-2 shadow-2xs transition cursor-pointer ${
												isFieldPreview
													? "border-emerald-400 scale-105"
													: "border-white/90"
											}`}
										>
											{hasThumbnail && !isFieldPreview ? (
												<img
													src={lpAsset(fam.fieldImg)}
													alt={fam.name[lang]}
													className="h-full w-full object-cover"
												/>
											) : (
												<Camera aria-hidden="true" className="h-4 w-4" />
											)}
										</button>

										<button
											type="button"
											onClick={() => onToggleShortlist(fam)}
											title={
												isDe
													? "Für Projektanfrage vormerken"
													: "Shortlist for project inquiry"
											}
											className={`flex h-9 w-9 items-center justify-center rounded-lg transition cursor-pointer ${
												isShortlisted
													? "bg-[#0b1d16] text-emerald-300"
													: "bg-white text-stone-800 hover:bg-[#0b1d16] hover:text-white"
											}`}
										>
											{isShortlisted ? (
												<Check className="h-4 w-4" />
											) : (
												<Plus className="h-4 w-4" />
											)}
										</button>
									</div>
								</div>

								{/* Center Large Studio Hardware Visual */}
								<button
									type="button"
									onClick={() => openFamilyDetail(fam, "studio")}
									className="relative z-20 flex flex-1 items-center justify-center py-2 cursor-pointer"
								>
									<img
										src={lpAsset(fam.img)}
										alt={fam.name[lang]}
										className={`max-h-[178px] w-auto object-contain transition duration-400 group-hover:scale-106 ${
											isFieldPreview ? "opacity-0" : "opacity-100"
										}`}
									/>
								</button>

								{/* Bottom Full-Width Unified Info Bar Inside Tile */}
								<button
									type="button"
									onClick={() => openFamilyDetail(fam, "studio")}
									className="relative z-20 flex w-full items-center justify-between gap-3 rounded-2xl bg-white px-4 py-3 text-left shadow-2xs transition group-hover:shadow-sm cursor-pointer"
								>
									<div className="min-w-0">
										<strong className="block truncate text-sm font-bold text-[#0b1913]">
											{fam.chipLabel || fam.models[0]}
										</strong>
										<span className="mt-0.5 block truncate font-mono-tech text-[11px] font-semibold text-emerald-800">
											{fam.powerOrCap[lang].replace(/\s*\([^)]*\)/g, "")}
										</span>
									</div>
									<ArrowUpRight className="h-4 w-4 shrink-0 text-stone-400 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-[#0b1913]" />
								</button>
							</div>
						);
					})}
				</div>

				{/* ================= FULL-WIDTH EXPAND BAR FOR ALL 24 SYSTEM LINES ================= */}
				{isUnfiltered && (
					<button
						type="button"
						onClick={() => setExpandAllDefault((v) => !v)}
						className="mt-5 flex w-full items-center justify-center gap-2 rounded-2xl border border-stone-900/12 bg-[#f4f3ee] py-4 text-xs font-bold uppercase tracking-[0.14em] text-[#0b1913] transition hover:bg-[#e8e6de] cursor-pointer"
					>
						<span>
							{expandAllDefault
								? isDe
									? "Auf 12 Kernlinien einklappen"
									: "Collapse to 12 Core Lines"
								: isDe
									? "Alle 24 Systemlinien vollständig ausklappen (+12 weitere Linien)"
									: "Expand All 24 System Lines (+12 Additional Lines)"}
						</span>
						<ChevronDown
							className={`h-4 w-4 transition ${expandAllDefault ? "rotate-180" : ""}`}
						/>
					</button>
				)}
			</div>

			{/* ================= SYSTEM FAMILY TECHNICAL MODAL (WITH SUPERPOWER PREV/NEXT SWITCHER + HLIDA LAYER SCANLINE) ================= */}
			<AnimatePresence>
				{activeDetail && (
					<motion.div
						initial={{ opacity: 0 }}
						animate={{ opacity: 1 }}
						exit={{ opacity: 0 }}
						onClick={() => setActiveDetail(null)}
						className="fixed inset-0 z-50 flex items-center justify-center bg-stone-950/65 p-4 backdrop-blur-md"
					>
						<motion.div
							initial={{ scale: 0.96, opacity: 0 }}
							animate={{ scale: 1, opacity: 1 }}
							exit={{ scale: 0.96, opacity: 0 }}
							transition={{ type: "spring", stiffness: 380, damping: 32 }}
							onClick={(e) => e.stopPropagation()}
							role="dialog"
							aria-modal="true"
							data-testid="portfolio-detail-modal"
							className="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded-[32px] bg-white p-6 text-[#0b1913] shadow-2xl sm:p-9"
						>
							{/* Top Multi-Entity Modal Switcher Bar (Superpower sp2-modal-mnav craft) */}
							<div className="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-stone-200 pb-4">
								<div className="flex items-center gap-2">
									<button
										type="button"
										onClick={() => stepDetail(-1)}
										aria-label={
											isDe ? "Vorherige Systemlinie" : "Previous system line"
										}
										className="inline-flex h-8 w-8 items-center justify-center rounded-full bg-[#f4f3ee] text-stone-800 transition hover:bg-[#0b1d16] hover:text-white cursor-pointer"
									>
										<ArrowLeft className="h-3.5 w-3.5" />
									</button>
									<span className="font-mono-tech text-xs font-bold text-stone-600">
										{String(activeDetailIdx + 1).padStart(2, "0")} /{" "}
										{String(matchingFamilies.length).padStart(2, "0")}
									</span>
									<button
										type="button"
										onClick={() => stepDetail(1)}
										aria-label={
											isDe ? "Nächste Systemlinie" : "Next system line"
										}
										className="inline-flex h-8 w-8 items-center justify-center rounded-full bg-[#f4f3ee] text-stone-800 transition hover:bg-[#0b1d16] hover:text-white cursor-pointer"
									>
										<ArrowRight className="h-3.5 w-3.5" />
									</button>
									<span className="ml-2 hidden font-mono-tech text-[11px] text-stone-400 sm:inline">
										{isDe
											? "Pfeiltasten ← / → zum Blättern"
											: "Use ← / → keys to switch lines"}
									</span>
								</div>

								<button
									type="button"
									onClick={() => setActiveDetail(null)}
									className="inline-flex items-center gap-1.5 rounded-xl bg-[#f5f4ef] px-4 py-2 text-xs font-bold text-stone-800 hover:bg-stone-200 cursor-pointer"
								>
									<X className="h-3.5 w-3.5" />
									<span>{isDe ? "Schließen" : "Close"}</span>
								</button>
							</div>

							<div>
								<span className="font-mono-tech text-xs font-bold uppercase tracking-wider text-emerald-800">
									{activeDetail.brandLabel || activeDetail.brand} —{" "}
									{activeDetail.roleBadge[lang]}
								</span>
								<h3 className="mt-1 font-serif-editorial text-3xl font-normal tracking-tight sm:text-4xl">
									{activeDetail.name[lang]}
								</h3>
							</div>

							<div className="mt-6 grid grid-cols-1 gap-8 md:grid-cols-12">
								{/* Left 5 Cols: HLIDA-Style 2-Layer Studio / Field Stage with Scanline */}
								<div className="md:col-span-5 space-y-3">
									<div className="grid grid-cols-2 gap-2">
										<button
											type="button"
											onClick={() => {
												setDetailStageMode("studio");
												setDetailScanTick((n) => n + 1);
											}}
											className={`rounded-xl py-2 font-mono-tech text-[11px] font-bold transition cursor-pointer ${
												detailStageMode === "studio"
													? "bg-[#0b1d16] text-white"
													: "bg-[#f4f3ee] text-stone-700 hover:bg-stone-200"
											}`}
										>
											01 / {isDe ? "Baugruppe" : "Hardware"}
										</button>
										<button
											type="button"
											onClick={() => {
												setDetailStageMode("field");
												setDetailScanTick((n) => n + 1);
											}}
											className={`rounded-xl py-2 font-mono-tech text-[11px] font-bold transition cursor-pointer ${
												detailStageMode === "field"
													? "bg-[#0b1d16] text-white"
													: "bg-[#f4f3ee] text-stone-700 hover:bg-stone-200"
											}`}
										>
											02 / {isDe ? "EU-Baustelle" : "EU Field Site"}
										</button>
									</div>

									<div className="lk-cad-corners lk-cad-active relative flex h-72 items-center justify-center overflow-hidden rounded-2xl bg-[#f4f3ee]">
										{detailStageMode === "studio" ? (
											<img
												src={lpAsset(activeDetail.img)}
												alt={activeDetail.name[lang]}
												className="max-h-56 w-auto object-contain p-4"
											/>
										) : (
											<img
												src={lpAsset(activeDetail.fieldImg)}
												alt={activeDetail.name[lang]}
												className="h-full w-full object-cover"
											/>
										)}
										<span key={detailScanTick} className="lk-scanline" />
									</div>
								</div>

								{/* Right 7 Cols: SKUs + Copy Action + Audited Pairing */}
								<div className="md:col-span-7 space-y-4">
									<div className="rounded-2xl bg-[#f7f6f2] p-3.5">
										<div className="flex items-center justify-between gap-2">
											<span className="font-mono-tech text-[10.5px] font-bold uppercase tracking-wider text-stone-500">
												{isDe
													? "Aktive Modelle & SKUs"
													: "Active Models & SKUs"}
											</span>
											<button
												type="button"
												onClick={() =>
													onCopyText?.(
														activeDetail.models.join(", "),
														isDe
															? "Modellnummern kopiert"
															: "Copied SKU models",
													)
												}
												className="inline-flex items-center gap-1 rounded-lg bg-white px-2.5 py-1 font-mono-tech text-[10.5px] font-bold text-[#0b1913] shadow-2xs hover:bg-[#0b1d16] hover:text-white cursor-pointer"
											>
												<Copy className="h-3 w-3" />
												<span>{isDe ? "Kopieren" : "Copy"}</span>
											</button>
										</div>
										<p className="mt-1.5 font-mono-tech text-xs font-semibold leading-relaxed text-[#0b1913]">
											{activeDetail.models.join("  /  ")}
										</p>
									</div>

									<div className="grid grid-cols-2 gap-5 border-y border-stone-200 py-3.5 text-xs">
										<div>
											<span className="block font-mono-tech text-[10px] uppercase tracking-wider text-stone-400">
												{isDe ? "Leistung / Kapazität" : "Power / Capacity"}
											</span>
											<strong className="mt-1 block font-mono-tech text-sm text-[#0b1913]">
												{activeDetail.powerOrCap[lang]}
											</strong>
										</div>
										<div>
											<span className="block font-mono-tech text-[10px] uppercase tracking-wider text-stone-400">
												{isDe ? "Netzcode & Nachweis" : "Grid Code & Proof"}
											</span>
											<strong className="mt-1 block font-mono-tech text-sm text-emerald-800">
												{activeDetail.gridStatus[lang]}
											</strong>
										</div>
									</div>

									<div className="space-y-2 text-xs leading-relaxed text-stone-600">
										<p>
											<strong className="text-[#0b1913]">
												{isDe ? "Architektur:" : "Architecture:"}
											</strong>{" "}
											{activeDetail.voltageAndCooling[lang]}
										</p>
										<p>
											<strong className="text-[#0b1913]">
												{isDe ? "Freigegebene Kopplung:" : "Approved Pairing:"}
											</strong>{" "}
											{activeDetail.pairingChain[lang]}
										</p>
									</div>

									<div className="rounded-2xl bg-[#f4f3ee] p-4 text-xs leading-relaxed text-stone-700">
										<div className="flex items-center gap-1.5 font-bold text-emerald-900">
											<ShieldCheck className="h-4 w-4" />
											<span>
												{isDe
													? "Linker Engineering-Freigabe (Barleben)"
													: "Linker Engineering Clearance (Barleben)"}
											</span>
										</div>
										<p className="mt-1">{activeDetail.engineeringNote[lang]}</p>
									</div>

									<div className="grid grid-cols-1 gap-3 pt-1 sm:grid-cols-12">
										<button
											type="button"
											onClick={() => {
												const target = activeDetail;
												setActiveDetail(null);
												onInquireWithShortlist(target);
											}}
											className="inline-flex items-center justify-center gap-2 rounded-2xl bg-[#0b1d16] px-6 py-4 text-xs font-bold text-white transition hover:bg-emerald-900 sm:col-span-8 cursor-pointer"
										>
											<span>
												{isDe
													? "Mit dieser Systemlinie anfragen"
													: "Start Inquiry With This System Line"}
											</span>
											<ArrowRight className="h-4 w-4" />
										</button>

										<button
											type="button"
											onClick={() => onToggleShortlist(activeDetail)}
											className="rounded-2xl border border-stone-300 px-4 py-4 text-xs font-bold text-[#0b1913] hover:border-stone-900 sm:col-span-4 cursor-pointer"
										>
											{shortlistIds.includes(activeDetail.id)
												? isDe
													? "Entfernen"
													: "Remove"
												: isDe
													? "+ Vormerken"
													: "+ Shortlist"}
										</button>
									</div>
								</div>
							</div>
						</motion.div>
					</motion.div>
				)}
			</AnimatePresence>

			{/* ================= AUDITED C&I CAPACITY & STS COMPARISON MATRICES MODAL ================= */}
			<AnimatePresence>
				{matrixModalOpen && (
					<motion.div
						initial={{ opacity: 0 }}
						animate={{ opacity: 1 }}
						exit={{ opacity: 0 }}
						onClick={() => setMatrixModalOpen(false)}
						className="fixed inset-0 z-50 flex items-center justify-center bg-stone-950/65 p-4 backdrop-blur-md"
					>
						<motion.div
							initial={{ scale: 0.96, opacity: 0 }}
							animate={{ scale: 1, opacity: 1 }}
							exit={{ scale: 0.96, opacity: 0 }}
							onClick={(e) => e.stopPropagation()}
							role="dialog"
							aria-modal="true"
							className="max-h-[90vh] w-full max-w-6xl overflow-y-auto rounded-[32px] bg-white p-6 text-[#0b1913] shadow-2xl sm:p-10"
						>
							<div className="flex items-start justify-between gap-4 border-b border-stone-200 pb-5">
								<div>
									<span className="font-mono-tech text-xs font-bold uppercase tracking-wider text-emerald-800">
										{isDe
											? "TECHNISCHE VERGLEICHSTABELLEN"
											: "ENGINEERING COMPARISON MATRICES"}
									</span>
									<h3 className="mt-1 font-serif-editorial text-2xl sm:text-3xl">
										{activeMatrix.title[lang]}
									</h3>
								</div>
								<button
									type="button"
									onClick={() => setMatrixModalOpen(false)}
									className="inline-flex items-center gap-1.5 rounded-xl bg-[#f5f4ef] px-4 py-2 text-xs font-bold text-stone-800 hover:bg-stone-200 cursor-pointer"
								>
									<X className="h-3.5 w-3.5" />
									<span>{isDe ? "Schließen" : "Close"}</span>
								</button>
							</div>

							<div className="mt-6 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
								{ENGINEERING_MATRICES.map((m, idx) => (
									<button
										key={m.id}
										type="button"
										onClick={() => setMatrixTab(idx)}
										className={`rounded-2xl px-5 py-3 text-left text-xs font-bold transition cursor-pointer ${
											matrixTab === idx
												? "bg-[#0b1d16] text-white"
												: "bg-[#f5f4ef] text-stone-700 hover:bg-stone-200/70"
										}`}
									>
										{m.tabLabel[lang]}
									</button>
								))}
							</div>

							<div className="mt-6 overflow-x-auto rounded-2xl border border-stone-200">
								<table className="w-full min-w-[760px] border-collapse text-left text-xs">
									<thead>
										<tr className="border-b border-stone-200 bg-[#f6f5f0] font-mono-tech text-[11px] uppercase tracking-wider text-stone-700">
											{activeMatrix.columns[lang].map((col) => (
												<th key={col} className="px-4 py-3.5 font-bold">
													{col}
												</th>
											))}
										</tr>
									</thead>
									<tbody className="divide-y divide-stone-200/80">
										{activeMatrix.rows[lang].map((row, rIdx) => (
											<tr key={rIdx} className="hover:bg-[#faf9f6]">
												{row.map((cell, cIdx) => (
													<td
														key={cIdx}
														className={`px-4 py-3.5 leading-relaxed ${
															cIdx === 0
																? "font-bold text-[#0b1913]"
																: "text-stone-700"
														}`}
													>
														{cell}
													</td>
												))}
											</tr>
										))}
									</tbody>
								</table>
							</div>

							<p className="mt-4 text-xs leading-relaxed text-stone-500">
								{activeMatrix.footnote[lang]}
							</p>
						</motion.div>
					</motion.div>
				)}
			</AnimatePresence>
		</section>
	);
};
