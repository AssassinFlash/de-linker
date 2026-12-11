import { lpAsset } from "../landing";
import { EngineeringDocuments } from "./EngineeringDocuments";
import React, { useEffect, useRef, useState } from "react";
import { AnimatePresence, motion } from "framer-motion";
import {
	ArrowRight,
	ArrowUpRight,
	Pause,
	Play,
	ShieldCheck,
	Zap,
	ZoomIn,
} from "lucide-react";
import { ScenarioScene, SiteCopy } from "../data/copy";
import { Lang } from "../data/systems";

interface AppsProps {
	t: SiteCopy;
	lang: Lang;
	onInquireScenario: (scene: ScenarioScene) => void;
	onOpenLightbox: (src: string, title: string) => void;
	onOpenVideoModal?: (videoIdx: number) => void;
	onActiveSceneChange?: (label: string) => void;
}

interface HotspotDef {
	xPct: number;
	yPct: number;
	note: { de: string; en: string };
}

const SCENE_MULTIMEDIA: Record<
	string,
	{
		videoSrc: string;
		videoPoster: string;
		videoCinemaIdx: number;
		videoTag: { de: string; en: string };
		hotspots: HotspotDef[];
		hardwareTrio: {
			img: string;
			name: string;
			spec: { de: string; en: string };
		}[];
	}
> = {
	peak: {
		videoSrc: "assets/videos/v2-de-din-control-wiring.mp4",
		videoPoster: "assets/videos/v2-de-din-control-wiring-poster.jpg",
		videoCinemaIdx: 2,
		videoTag: {
			de: "LIVE: RS485 & ZNAS STEUERUNG",
			en: "LIVE: RS485 & ZNAS CONTROL",
		},
		hotspots: [
			{
				xPct: 34,
				yPct: 48,
				note: {
					de: "01 — 3x GoodWe ESA 261 Flüssigkühl-Schränke auf Betonfundament",
					en: "01 — 3x GoodWe ESA 261 Liquid-Cooled Cabinets on Concrete Plinth",
				},
			},
			{
				xPct: 62,
				yPct: 38,
				note: {
					de: "02 — Parallel-Leistungsstufe (375 kW / 783 kWh) mit Erdungsspießen",
					en: "02 — Parallel PCS Stage (375 kW / 783 kWh) & Earthing Rods",
				},
			},
			{
				xPct: 14,
				yPct: 61,
				note: {
					de: "03 — AC-Sammelschrank & < 100 ms RS485-Wandlerregelung (SEC3000C)",
					en: "03 — AC Combiner Cabinet & < 100 ms RS485 CT Loop (SEC3000C)",
				},
			},
		],
		hardwareTrio: [
			{
				img: "assets/hardware/gw-esa-261.png",
				name: "GoodWe ESA 261",
				spec: { de: "125 kW / 261 kWh", en: "125 kW / 261 kWh" },
			},
			{
				img: "assets/hardware/gw-etr-125.png",
				name: "GoodWe ETR 124.99K",
				spec: { de: "1000 V Hybrid", en: "1000 V Hybrid" },
			},
			{
				img: "assets/hardware/gw-sec3000c.png",
				name: "SEC3000C + GM330",
				spec: { de: "< 100 ms Regler", en: "< 100 ms EMS" },
			},
		],
	},
	ev: {
		videoSrc: "assets/videos/v4-de-cable-trench.mp4",
		videoPoster: "assets/videos/v4-de-cable-trench-poster.jpg",
		videoCinemaIdx: 4,
		videoTag: {
			de: "LIVE: ERDKABEL & FUNDAMENT",
			en: "LIVE: FEEDER TRENCH & PAD",
		},
		hotspots: [
			{
				xPct: 62,
				yPct: 54,
				note: {
					de: "01 — Flüssiggekühlter Außenspeicher auf Fertigteil-Fundament",
					en: "01 — Liquid-Cooled Outdoor BESS on Precast Plinth",
				},
			},
			{
				xPct: 26,
				yPct: 58,
				note: {
					de: "02 — Gepufferte Ladeplätze & Erdkabelschleife am Stellplatz",
					en: "02 — Buffered EV Charging Post & Underground Feeder Loop",
				},
			},
			{
				xPct: 53,
				yPct: 64,
				note: {
					de: "03 — AC-Unterverteilung & dynamischer 80-160-kW-Trafo-Puffer",
					en: "03 — AC Sub-Distribution & Dynamic 80-160 kW Feeder Buffer",
				},
			},
		],
		hardwareTrio: [
			{
				img: "assets/hardware/pyl-l260.png",
				name: "Pylontech L260",
				spec: { de: "1,24 m² / 260 kWh", en: "1.24 m² / 260 kWh" },
			},
			{
				img: "assets/hardware/gw-hca-wallbox.webp",
				name: "GoodWe HCA 22K",
				spec: { de: "7-22 kW Flotte", en: "7-22 kW Fleet" },
			},
			{
				img: "assets/hardware/saj-chs2.png",
				name: "SAJ CHS2-50K",
				spec: { de: "DC-PV Puffer", en: "DC-PV Buffer" },
			},
		],
	},
	ups: {
		videoSrc: "assets/videos/v3-de-imsys-metering.mp4",
		videoPoster: "assets/videos/v3-de-imsys-metering-poster.jpg",
		videoCinemaIdx: 3,
		videoTag: { de: "LIVE: NSHV & MESSFELD", en: "LIVE: LV SWITCHGEAR BAY" },
		hotspots: [
			{
				xPct: 35,
				yPct: 46,
				note: {
					de: "01 — SAJ CHS2-50K Hybridstufe mit integrierter 20-ms-Inselumschaltung",
					en: "01 — SAJ CHS2-50K Hybrid Stage With Built-In 20 ms Island Transfer",
				},
			},
			{
				xPct: 60,
				yPct: 54,
				note: {
					de: "02 — CB2-100.3-HV5 Außen-Batterieschränke (10x Kaskade = 1 MWh)",
					en: "02 — CB2-100.3-HV5 Outdoor Battery Cabinets (10x Cascade = 1 MWh)",
				},
			},
			{
				xPct: 84,
				yPct: 52,
				note: {
					de: "03 — eManager-C1 Pro Parallelbus auf 100 % schieflastfähige NSHV",
					en: "03 — eManager-C1 Pro Parallel Bus to Unbalanced Critical LV Board",
				},
			},
		],
		hardwareTrio: [
			{
				img: "assets/hardware/gw-sts-125.png",
				name: "GoodWe STS-G10",
				spec: { de: "≤ 4-10 ms 4-Pol", en: "≤ 4-10 ms 4-Pole" },
			},
			{
				img: "assets/hardware/saj-chs2.png",
				name: "SAJ CHS2 + CB2",
				spec: { de: "20 ms integriert", en: "20 ms built-in" },
			},
			{
				img: "assets/hardware/gw-lynx-c.png",
				name: "GoodWe Lynx C",
				spec: { de: "IP21 Technikraum", en: "IP21 Plant Room" },
			},
		],
	},
	mv: {
		videoSrc: "assets/videos/v5-pylontech-l2200-crane.mp4",
		videoPoster: "assets/videos/v5-pylontech-l2200-crane-poster.jpg",
		videoCinemaIdx: 0,
		videoTag: {
			de: "LIVE: 20-FT KRANMONTAGE",
			en: "LIVE: 20-FT CRANE RIGGING",
		},
		hotspots: [
			{
				xPct: 30,
				yPct: 48,
				note: {
					de: "01 — Linker x Pylontech 3,3-MWh-Flüssigkühl-Container (20-ft ISO)",
					en: "01 — Linker x Pylontech 3.3 MWh Liquid-Cooled Container (20-ft ISO)",
				},
			},
			{
				xPct: 76,
				yPct: 48,
				note: {
					de: "02 — 10/20-kV-Kompakt-Trafostation & Mittelspannungs-Leerrohre",
					en: "02 — 10/20 kV Compact Transformer Station & Underground MV Conduits",
				},
			},
			{
				xPct: 54,
				yPct: 61,
				note: {
					de: "03 — Erdverlegte Leistungs- & Schutztrasse nach VDE-AR-N 4110 (E.15)",
					en: "03 — Underground Power & Protection Conduit per VDE-AR-N 4110 (E.15)",
				},
			},
		],
		hardwareTrio: [
			{
				img: "assets/hardware/gw-utility-20ft-container.webp",
				name: "20-ft MWh Block",
				spec: { de: "1 - 5 MWh+ MS", en: "1 - 5 MWh+ MV" },
			},
			{
				img: "assets/hardware/gw-ht-100-120.webp",
				name: "GoodWe HT 120K",
				spec: { de: "1100 V String-PV", en: "1100 V String PV" },
			},
			{
				img: "assets/hardware/pyl-powercube-rack.jpg",
				name: "PowerCube 1000V",
				spec: { de: "HV-Rackbank", en: "HV Rack Bank" },
			},
		],
	},
};

export const ApplicationsTheatre: React.FC<AppsProps> = ({
	t,
	lang,
	onInquireScenario,
	onOpenLightbox,
	onOpenVideoModal,
	onActiveSceneChange,
}) => {
	const isDe = lang === "de";
	const [sceneIdx, setSceneIdx] = useState(0);
	const [activeHotspot, setActiveHotspot] = useState<number>(0);
	const [autoCycle, setAutoCycle] = useState(true);
	const [hoverPaused, setHoverPaused] = useState(false);
	const [inView, setInView] = useState(false);
	const [ringProg, setRingProg] = useState(0);
	const sectionRef = useRef<HTMLElement | null>(null);

	const scenesCount = t.scenarios.scenes.length;
	const activeScene = t.scenarios.scenes[sceneIdx] || t.scenarios.scenes[0];
	const media = SCENE_MULTIMEDIA[activeScene.id] || SCENE_MULTIMEDIA.peak;

	useEffect(() => {
		onActiveSceneChange?.(activeScene.title);
	}, [activeScene.title, onActiveSceneChange]);

	// IntersectionObserver pauses timer offscreen (Superpower section_hiws craft)
	useEffect(() => {
		const el = sectionRef.current;
		if (!el || !("IntersectionObserver" in window)) return;
		const io = new IntersectionObserver(
			(entries) => {
				setInView(Boolean(entries[entries.length - 1]?.isIntersecting));
			},
			{ threshold: 0.25 },
		);
		io.observe(el);
		return () => io.disconnect();
	}, []);

	// Auto-advance SVG ring timer (8.5s per scenario when visible & not hovered)
	useEffect(() => {
		const reduce = window.matchMedia?.(
			"(prefers-reduced-motion: reduce)",
		).matches;
		if (!autoCycle || hoverPaused || !inView || reduce) return;
		const DURATION_MS = 8500;
		let last = performance.now();
		let acc = ringProg * DURATION_MS;
		let raf = 0;

		const tick = (now: number) => {
			acc += now - last;
			last = now;
			if (acc >= DURATION_MS) {
				setRingProg(0);
				setSceneIdx((prev) => (prev + 1) % scenesCount);
				return;
			}
			setRingProg(acc / DURATION_MS);
			raf = window.requestAnimationFrame(tick);
		};
		raf = window.requestAnimationFrame(tick);
		return () => window.cancelAnimationFrame(raf);
	}, [autoCycle, hoverPaused, inView, sceneIdx, scenesCount]);

	function selectSceneManual(idx: number) {
		setSceneIdx(idx);
		setRingProg(0);
		setActiveHotspot(0);
	}

	const RING_R = 9.5;
	const RING_C = 2 * Math.PI * RING_R;

	return (
		<section
			id="einsatzfelder"
			ref={sectionRef}
			onMouseEnter={() => setHoverPaused(true)}
			onMouseLeave={() => setHoverPaused(false)}
			onKeyDown={(e) => {
				if (e.key === "ArrowRight") {
					e.preventDefault();
					selectSceneManual((sceneIdx + 1) % scenesCount);
				} else if (e.key === "ArrowLeft") {
					e.preventDefault();
					selectSceneManual((sceneIdx - 1 + scenesCount) % scenesCount);
				}
			}}
			className="bg-[#f5f4ef] py-24 md:py-32 text-[#0b1913]"
		>
			<div className="mx-auto max-w-[1640px] px-6 md:px-14">
				{/* Compact Visual Header + Auto-Cycle Toggle */}
				<div className="mb-8 flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
					<div>
						<span className="font-mono-tech text-[11px] font-bold uppercase tracking-[0.18em] text-emerald-800">
							02 — {t.scenarios.kicker}
						</span>
						<h2 className="mt-2 font-serif-editorial text-4xl font-normal leading-[1.03] tracking-tight sm:text-5xl xl:text-[58px]">
							{t.scenarios.title[0]}{" "}
							<span className="italic text-emerald-800">
								{t.scenarios.title[1]}
							</span>
						</h2>
					</div>

					<div className="flex items-center gap-4">
						<button
							type="button"
							onClick={() => setAutoCycle((v) => !v)}
							className="inline-flex items-center gap-1.5 rounded-full border border-stone-900/12 bg-white px-3.5 py-1.5 font-mono-tech text-[11px] font-bold text-stone-700 transition hover:border-stone-900/35 cursor-pointer"
						>
							{autoCycle && !hoverPaused ? (
								<Pause className="h-3 w-3 text-emerald-700" />
							) : (
								<Play className="h-3 w-3 text-emerald-700" />
							)}
							<span>
								{autoCycle
									? hoverPaused
										? isDe
											? "Pausiert (Fokus)"
											: "Paused (Hover)"
										: isDe
											? "Auto-Zyklus"
											: "Auto-Cycle"
									: isDe
										? "Manuell"
										: "Manual"}
							</span>
						</button>

						<a
							href="#systemportfolio"
							className="inline-flex items-center gap-1.5 font-mono-tech text-xs font-bold uppercase tracking-wider text-stone-700 hover:text-emerald-900"
						>
							<span>
								{isDe
									? "Alle 24 Systemlinien ansehen"
									: "Explore All 24 System Lines"}
							</span>
							<ArrowUpRight className="h-4 w-4" />
						</a>
					</div>
				</div>

				{/* 100%-WIDTH EXACT 4-COLUMN ARCHITECTURAL SWITCHER WITH SUPERPOWER SVG PROGRESS RINGS */}
				<div className="mb-5 grid grid-cols-1 gap-2.5 sm:grid-cols-2 xl:grid-cols-4">
					{t.scenarios.scenes.map((sc, idx) => {
						const active = idx === sceneIdx;
						const dashOffset = active ? RING_C * (1 - ringProg) : RING_C;
						return (
							<button
								key={sc.id}
								type="button"
								onClick={() => selectSceneManual(idx)}
								className={`flex items-center justify-between rounded-2xl px-5 py-4 text-left transition cursor-pointer ${
									active
										? "bg-[#0b1d16] text-white shadow-[0_16px_40px_rgba(11,29,22,0.16)]"
										: "bg-white text-stone-700 hover:bg-stone-900/5 hover:text-[#0b1913]"
								}`}
							>
								<div className="min-w-0 pr-2">
									<span
										className={`block truncate font-mono-tech text-[10.5px] font-bold ${
											active ? "text-emerald-300" : "text-emerald-800"
										}`}
									>
										{sc.num} / {sc.badge}
									</span>
									<strong className="mt-0.5 block truncate text-base font-bold">
										{sc.title}
									</strong>
								</div>

								{/* Live SVG Circular Progress Ring */}
								<div className="relative flex h-7 w-7 shrink-0 items-center justify-center">
									<svg
										className="h-7 w-7 -rotate-90"
										viewBox="0 0 24 24"
										aria-hidden="true"
									>
										<circle
											cx="12"
											cy="12"
											r={RING_R}
											fill="none"
											stroke={
												active
													? "rgba(255,255,255,0.18)"
													: "rgba(11,25,19,0.12)"
											}
											strokeWidth="2"
										/>
										{active && (
											<circle
												cx="12"
												cy="12"
												r={RING_R}
												fill="none"
												stroke="#34d399"
												strokeWidth="2.2"
												strokeLinecap="round"
												strokeDasharray={RING_C.toFixed(2)}
												strokeDashoffset={dashOffset.toFixed(2)}
											/>
										)}
									</svg>
									<span
										className={`absolute font-mono-tech text-[9.5px] font-bold ${
											active ? "text-emerald-300" : "text-stone-400"
										}`}
									>
										{sc.num}
									</span>
								</div>
							</button>
						);
					})}
				</div>

				{/* 100%-FILLED MULTIMEDIA BENTO STAGE WITH BIDIRECTIONAL HLIDA HOTSPOTS */}
				<div className="grid grid-cols-1 gap-5 lg:grid-cols-12 lg:h-[620px]">
					{/* LEFT 7 COLS: Full-Bleed European Installation Stage + Interactive Numbered Hotspots */}
					<div className="relative min-h-[440px] overflow-hidden rounded-[28px] bg-[#0c1a14] lg:col-span-7 lg:h-full">
						<AnimatePresence mode="wait">
							<motion.img
								key={activeScene.mainImg}
								src={lpAsset(activeScene.mainImg)}
								alt={activeScene.title}
								initial={{ opacity: 0.3, scale: 1.03 }}
								animate={{ opacity: 1, scale: 1 }}
								exit={{ opacity: 0.3 }}
								transition={{ duration: 0.45 }}
								className="absolute inset-0 h-full w-full object-cover"
							/>
						</AnimatePresence>

						<div className="absolute inset-0 bg-gradient-to-t from-black/84 via-black/18 to-black/28" />

						{/* Top Bar: Site Tag + Active Hotspot Callout Readout + Zoom */}
						<div className="absolute top-5 right-5 left-5 flex items-center justify-between gap-3">
							<span className="rounded-lg bg-black/55 px-3.5 py-1.5 font-mono-tech text-[10.5px] font-bold tracking-wider text-white backdrop-blur-md">
								{activeScene.siteTag}
							</span>
							<button
								type="button"
								onClick={() =>
									onOpenLightbox(activeScene.mainImg, activeScene.title)
								}
								aria-label="Zoom site photo"
								className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white/90 text-[#0b1913] transition hover:bg-white cursor-pointer"
							>
								<ZoomIn className="h-4 w-4" />
							</button>
						</div>

						{/* HLIDA-Inspired Interactive Numbered Hardware Hotspots on Real Field Photo */}
						{media.hotspots.map((hs, hIdx) => {
							const isHi = activeHotspot === hIdx;
							return (
								<button
									key={`${activeScene.id}-hs-${hIdx}`}
									type="button"
									onMouseEnter={() => setActiveHotspot(hIdx)}
									onClick={() => setActiveHotspot(hIdx)}
									style={{ left: `${hs.xPct}%`, top: `${hs.yPct}%` }}
									aria-label={hs.note[lang]}
									data-testid={`scene-hotspot-${hIdx}`}
									className={`absolute z-10 flex h-8 w-8 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full font-mono-tech text-[11px] font-bold transition duration-200 cursor-pointer ${
										isHi
											? "scale-115 bg-emerald-400 text-[#06150f] ring-4 ring-emerald-400/35 shadow-lg"
											: "bg-black/65 text-white border border-white/55 hover:bg-emerald-400 hover:text-[#06150f]"
									}`}
								>
									0{hIdx + 1}
								</button>
							);
						})}

						{/* Bottom Live Hotspot Callout Bar + Visual Headline + 3 HUD Metrics */}
						<div className="absolute right-6 bottom-6 left-6 text-white">
							{media.hotspots[activeHotspot] && (
								<div className="mb-3 inline-flex max-w-full items-center gap-2 rounded-xl border border-emerald-400/35 bg-black/65 px-3.5 py-1.5 font-mono-tech text-[11px] font-semibold text-emerald-200 backdrop-blur-md">
									<span className="h-2 w-2 shrink-0 rounded-full bg-emerald-400" />
									<span className="truncate">
										{media.hotspots[activeHotspot].note[lang]}
									</span>
								</div>
							)}

							<h3 className="max-w-2xl font-serif-editorial text-3xl font-normal leading-[1.08] sm:text-4xl">
								{activeScene.headline}
							</h3>

							<div className="mt-4 grid grid-cols-3 gap-3 border-t border-white/20 pt-4">
								{activeScene.telemetry.map((tm) => (
									<div key={tm.label}>
										<strong className="block font-mono-tech text-xl font-bold text-emerald-300 sm:text-2xl">
											{tm.value}
										</strong>
										<span className="block text-xs text-white/80">
											{tm.label}
										</span>
									</div>
								))}
							</div>
						</div>
					</div>

					{/* RIGHT 5 COLS: Live Field Video + Companion Close-Up + Bidirectionally Linked 3-Hardware Trio */}
					<div className="flex flex-col justify-between gap-5 lg:col-span-5 lg:h-full">
						{/* Top Half: 50/50 Live Auto-Playing Video (Clickable for Full-Frame Player) + Companion Detail */}
						<div className="grid min-h-[240px] flex-1 grid-cols-1 gap-5 sm:grid-cols-2">
							<button
								type="button"
								onClick={() => onOpenVideoModal?.(media.videoCinemaIdx)}
								className="group relative min-h-[220px] overflow-hidden rounded-[24px] bg-[#0c1a14] text-left cursor-pointer"
							>
								<video
									key={media.videoSrc}
									ref={(el) => {
										if (el) {
											el.muted = true;
											el.play().catch(() => {});
										}
									}}
									src={lpAsset(media.videoSrc)}
									poster={lpAsset(media.videoPoster)}
									autoPlay
									muted
									loop
									playsInline
									className="absolute inset-0 h-full w-full object-cover transition duration-500 group-hover:scale-105"
								/>
								<div className="absolute inset-0 bg-gradient-to-t from-black/75 via-transparent to-black/25" />
								<span className="absolute top-3.5 left-3.5 inline-flex items-center gap-1.5 rounded-md bg-black/60 px-2.5 py-1 font-mono-tech text-[10px] font-bold text-emerald-300 backdrop-blur-md">
									<span className="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse" />
									{media.videoTag[lang]}
								</span>
								<span className="absolute right-3.5 bottom-3.5 left-3.5 inline-flex items-center justify-between text-[11px] font-bold text-white/90">
									<span>
										{isDe ? "Baustellenfilm vergrößern" : "Expand site film"}
									</span>
									<ArrowUpRight className="h-3.5 w-3.5 text-emerald-300" />
								</span>
							</button>

							<button
								type="button"
								onClick={() =>
									onOpenLightbox(activeScene.insetImg, activeScene.insetCaption)
								}
								className="group relative min-h-[220px] overflow-hidden rounded-[24px] bg-[#0c1a14] text-left cursor-pointer"
							>
								<img
									src={lpAsset(activeScene.insetImg)}
									alt={activeScene.insetCaption}
									className="absolute inset-0 h-full w-full object-cover transition duration-500 group-hover:scale-105"
								/>
								<div className="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-transparent" />
								<span className="absolute right-3.5 bottom-3.5 left-3.5 text-xs font-bold leading-snug text-white">
									{activeScene.insetCaption}
								</span>
							</button>
						</div>

						{/* Bottom Half: Bidirectionally Linked 3-Column Visual Hardware Trio (Hover highlights Hotspot 01/02/03!) */}
						<div className="flex flex-col justify-between rounded-[28px] bg-white p-5 sm:p-6">
							<div className="mb-3 flex items-center justify-between">
								<span className="font-mono-tech text-[10.5px] font-bold uppercase tracking-wider text-emerald-800">
									{isDe
										? "VON LINKER GEPRÜFTE BAUGRUPPEN -> IM BILD VERORTEN"
										: "LINKER-VERIFIED SUBSYSTEMS -> LOCATE ON SITE"}
								</span>
								<a
									href="#systemportfolio"
									className="font-mono-tech text-[10.5px] font-bold text-stone-500 hover:text-[#0b1913]"
								>
									{isDe ? "24 Linien ->" : "24 Lines ->"}
								</a>
							</div>

							<div className="grid grid-cols-3 gap-3">
								{media.hardwareTrio.map((hw, hIdx) => {
									const isLinked = activeHotspot === hIdx;
									return (
										<button
											key={hw.name}
											type="button"
											onMouseEnter={() => setActiveHotspot(hIdx)}
											onClick={() => setActiveHotspot(hIdx)}
											data-testid={`scene-hw-card-${hIdx}`}
											className={`group lk-cad-corners relative flex flex-col items-center rounded-2xl p-3 text-center transition cursor-pointer ${
												isLinked
													? "lk-cad-active bg-[#e9f0ec] ring-2 ring-[#0b1d16]"
													: "bg-[#f6f5f0] hover:bg-[#eceae2]"
											}`}
										>
											<span
												className={`absolute top-2 left-2 rounded-md px-1.5 py-0.5 font-mono-tech text-[9.5px] font-bold ${
													isLinked
														? "bg-[#0b1d16] text-emerald-300"
														: "bg-white text-stone-500"
												}`}
											>
												0{hIdx + 1}
											</span>
											<div className="flex h-20 w-full items-center justify-center pt-1">
												<img
													src={lpAsset(hw.img)}
													alt={hw.name}
													className="max-h-17 w-auto object-contain transition duration-300 group-hover:scale-106"
												/>
											</div>
											<strong className="mt-2 block w-full truncate text-xs font-bold text-[#0b1913]">
												{hw.name}
											</strong>
											<span className="mt-0.5 block w-full truncate font-mono-tech text-[10px] text-stone-500">
												{hw.spec[lang]}
											</span>
										</button>
									);
								})}
							</div>

							<button
								type="button"
								onClick={() => onInquireScenario(activeScene)}
								className="mt-4 flex w-full items-center justify-center gap-2 rounded-2xl bg-[#0b1d16] px-6 py-4 text-xs font-bold text-white transition hover:bg-emerald-900 cursor-pointer"
							>
								<span>{activeScene.ctaLabel}</span>
								<ArrowRight className="h-4 w-4" />
							</button>
						</div>
					</div>
				</div>
			</div>
		</section>
	);
};

interface ProofProps {
	t: SiteCopy;
	lang: Lang;
	videoIdx: number;
	setVideoIdx: (idx: number) => void;
	onOpenLightbox: (src: string, title: string) => void;
	onOpenVideoModal?: (videoIdx: number) => void;
}

export const UnifiedProofSection: React.FC<ProofProps> = ({
	t,
	lang,
	videoIdx,
	setVideoIdx,
	onOpenLightbox,
	onOpenVideoModal,
}) => {
	const isDe = lang === "de";
	const activeVideo = t.cinema.videos[videoIdx] || t.cinema.videos[0];
	const certDoc = t.cinema.docs[0];
	const stsDoc = t.cinema.docs[3];
	const taDoc = t.cinema.docs[2];

	// Live video playback progress bar
	const [vidProgress, setVidProgress] = useState(0);

	// HLIDA Nameplate-style bidirectional VDE threshold inspector + scanline trigger
	const [activeVdeTier, setActiveVdeTier] = useState<number>(1);
	const [scanTick, setScanTick] = useState(0);

	// Interactive Engineering Simulators on Row 2 Cards (1-click tactile physics!)
	const [dimmed14a, setDimmed14a] = useState(true);
	const [stsIslandActive, setStsIslandActive] = useState(false);
	const [netAcMode, setNetAcMode] = useState<"netac" | "acoustic">("netac");

	const vdeTierCallouts = isDe
		? [
				{
					band: "≤ 30 kVA / 44 A",
					rule: "Ohne zNAS & Wandler",
					stamp:
						"FIG. 03.1 — VDE-AR-N 4105 Direktmessung (GW29.999K / CHS2-29.9K)",
				},
				{
					band: "135 - 500 kW",
					rule: "NELEV § 2 Abs. 4 (ohne E.15)",
					stamp:
						"FIG. 03.2 — Zertifizierte Einspeisebegrenzung am 400-V-NS-Netz",
				},
				{
					band: "> 500 kW (MS)",
					rule: "SGS VDE-AR-N 4110 (E.15)",
					stamp:
						"FIG. 03.3 — SGS Einheitenzertifikat Nr. 250008RECO10-CER & ZEREZ",
				},
			]
		: [
				{
					band: "≤ 30 kVA / 44 A",
					rule: "No external zNAS / CT",
					stamp:
						"FIG. 03.1 — VDE-AR-N 4105 Direct Metering (GW29.999K / CHS2-29.9K)",
				},
				{
					band: "135 - 500 kW",
					rule: "NELEV § 2(4) LV route",
					stamp:
						"FIG. 03.2 — Certified Export Cap on 400 V LV Without Full E.15",
				},
				{
					band: "> 500 kW (MV)",
					rule: "SGS VDE-AR-N 4110 (E.15)",
					stamp:
						"FIG. 03.3 — SGS Unit Certificate No. 250008RECO10-CER & ZEREZ",
				},
			];

	return (
		<section
			id="praxis"
			className="border-t border-stone-900/8 bg-[#f5f4ef] py-24 md:py-32 text-[#0b1913]"
		>
			<div className="mx-auto max-w-[1640px] px-6 md:px-14">
				<div className="mb-8 flex flex-col gap-2 md:flex-row md:items-end md:justify-between">
					<div>
						<span className="font-mono-tech text-[11px] font-bold uppercase tracking-[0.18em] text-emerald-800">
							04 — {t.cinema.kicker}
						</span>
						<h2 className="mt-2 font-serif-editorial text-4xl font-normal leading-[1.03] tracking-tight sm:text-5xl xl:text-[58px]">
							{t.cinema.title[0]}{" "}
							<span className="italic text-emerald-800">
								{t.cinema.title[1]}
							</span>
						</h2>
					</div>
					<span className="font-mono-tech text-xs font-semibold text-stone-500">
						{isDe
							? "5 Baustellenfilme + interaktive Originalnachweise"
							: "5 European site films + interactive original proofs"}
					</span>
				</div>

				{/* ROW 1: 8-COL WIDESCREEN CINEMA + 4-COL INTERACTIVE SGS VDE 4110 INSPECTOR */}
				<div className="grid grid-cols-1 gap-5 lg:grid-cols-12">
					{/* Left 8 Cols: Live Widescreen Cinema + Playback Progress + 100%-Filled 5-Col Chapter Bar */}
					<div className="flex flex-col overflow-hidden rounded-[28px] bg-[#0c1a14] lg:col-span-8">
						<div className="relative h-[360px] w-full sm:h-[440px]">
							<video
								key={activeVideo.src}
								ref={(el) => {
									if (el) {
										el.muted = true;
										el.play().catch(() => {});
									}
								}}
								onTimeUpdate={(e) => {
									const v = e.currentTarget;
									if (v.duration > 0)
										setVidProgress((v.currentTime / v.duration) * 100);
								}}
								src={lpAsset(activeVideo.src)}
								poster={lpAsset(activeVideo.poster)}
								autoPlay
								muted
								loop
								playsInline
								className="h-full w-full object-cover"
							/>
							<div className="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-black/25" />

							<div className="absolute top-5 right-5 left-5 flex items-center justify-between gap-3">
								<span className="inline-flex items-center gap-2 rounded-lg bg-black/55 px-3.5 py-1.5 font-mono-tech text-[11px] font-bold text-white backdrop-blur-md">
									<span className="h-2 w-2 rounded-full bg-emerald-400 animate-pulse" />
									{activeVideo.loc}
								</span>

								<button
									type="button"
									onClick={() => onOpenVideoModal?.(videoIdx)}
									className="inline-flex items-center gap-1.5 rounded-full bg-white/90 px-3.5 py-1.5 font-mono-tech text-[10.5px] font-bold text-[#0b1913] transition hover:bg-white cursor-pointer"
								>
									<ZoomIn className="h-3.5 w-3.5" />
									<span>{isDe ? "Vollbild" : "Expand"}</span>
								</button>
							</div>

							<div className="absolute right-5 bottom-4 left-5">
								<p className="text-sm font-semibold text-white/95">
									{activeVideo.cap}
								</p>
							</div>

							{/* Live Optical Scrub Progress Line */}
							<div className="absolute right-0 bottom-0 left-0 h-[3px] bg-white/15">
								<div
									className="h-full bg-emerald-400 transition-[width] duration-150 ease-linear"
									style={{ width: `${vidProgress}%` }}
								/>
							</div>
						</div>

						{/* Exact 5-Column Full-Width Video Chapter Bar */}
						<div className="grid grid-cols-2 divide-x divide-y divide-white/10 border-t border-white/12 bg-[#08130e] sm:grid-cols-5 sm:divide-y-0">
							{t.cinema.videos.map((v, idx) => {
								const active = idx === videoIdx;
								return (
									<button
										key={v.src}
										type="button"
										onClick={() => {
											setVideoIdx(idx);
											setVidProgress(0);
										}}
										className={`px-3.5 py-3.5 text-left transition cursor-pointer ${
											active
												? "bg-emerald-400 text-[#07150f]"
												: "text-white/75 hover:bg-white/8 hover:text-white"
										}`}
									>
										<span className="block font-mono-tech text-[10px] font-bold opacity-75">
											0{idx + 1}
										</span>
										<strong className="mt-0.5 block truncate text-xs font-bold">
											{v.label}
										</strong>
									</button>
								);
							})}
						</div>
					</div>

					{/* Right 4 Cols: HLIDA-Style Interactive SGS VDE-AR-N 4110 Certificate Inspector */}
					<div className="group flex flex-col justify-between overflow-hidden rounded-[28px] bg-white p-6 text-left transition hover:shadow-xl lg:col-span-4">
						<div>
							<div className="flex items-center justify-between">
								<span className="inline-flex items-center gap-1.5 font-mono-tech text-[10.5px] font-bold uppercase tracking-wider text-emerald-800">
									<ShieldCheck className="h-4 w-4" />
									{certDoc.tag}
								</span>
								<button
									type="button"
									onClick={() => onOpenLightbox(certDoc.img, certDoc.title)}
									aria-label="Zoom certificate"
									className="flex h-9 w-9 items-center justify-center rounded-full bg-[#f5f4ef] text-[#0b1913] transition hover:bg-[#0b1d16] hover:text-white cursor-pointer"
								>
									<ZoomIn className="h-4 w-4" />
								</button>
							</div>

							<h3 className="mt-2 font-serif-editorial text-2xl font-normal text-[#0b1913]">
								{certDoc.title}
							</h3>

							{/* Certificate Scan Stage with Scanline Sweep & Live Stamp Overlay */}
							<button
								type="button"
								onClick={() => onOpenLightbox(certDoc.img, certDoc.title)}
								className="lk-cad-corners lk-cad-active relative mt-4 block h-56 w-full overflow-hidden rounded-2xl border border-stone-900/10 bg-[#f6f5f0] text-left cursor-pointer"
							>
								<img
									src={lpAsset(certDoc.img)}
									alt={certDoc.title}
									className="h-full w-full object-cover object-top transition duration-500 hover:scale-103"
								/>
								<span key={scanTick} className="lk-scanline" />
								<div className="absolute right-2.5 bottom-2.5 left-2.5 rounded-xl bg-[#0b1d16]/92 px-3 py-1.5 font-mono-tech text-[10px] font-bold text-emerald-300 backdrop-blur-md">
									{vdeTierCallouts[activeVdeTier]?.stamp}
								</div>
							</button>
						</div>

						{/* 3 Interactive VDE Threshold Rows (Hover/Click fires scanline & updates stamp!) */}
						<div className="mt-3 space-y-1 pt-2 text-xs">
							{vdeTierCallouts.map((tier, tIdx) => {
								const isSelected = activeVdeTier === tIdx;
								return (
									<button
										key={tier.band}
										type="button"
										onMouseEnter={() => {
											if (activeVdeTier !== tIdx) {
												setActiveVdeTier(tIdx);
												setScanTick((n) => n + 1);
											}
										}}
										onClick={() => {
											setActiveVdeTier(tIdx);
											setScanTick((n) => n + 1);
										}}
										className={`flex w-full items-center justify-between rounded-xl px-3 py-2 transition cursor-pointer ${
											isSelected
												? "bg-[#0b1d16] text-white"
												: "bg-[#f6f5f0] text-[#0b1913] hover:bg-[#eceae2]"
										}`}
									>
										<span
											className={`font-mono-tech font-bold ${
												isSelected ? "text-emerald-300" : "text-[#0b1913]"
											}`}
										>
											{tier.band}
										</span>
										<span
											className={
												isSelected ? "text-white/90" : "text-stone-600"
											}
										>
											{tier.rule}
										</span>
									</button>
								);
							})}
						</div>
					</div>
				</div>

				{/* ROW 2: 3 INTERACTIVE ENGINEERING SIMULATOR CARDS (100% FILLED, LIVE CLICKABLE TOGGLES!) */}
				<div className="mt-5 grid grid-cols-1 gap-5 md:grid-cols-3">
					{/* Interactive Card 1: Live EnWG § 14a 4.2 kW Dimming Signal Simulator */}
					<div className="flex flex-col justify-between rounded-[28px] bg-white p-6">
						<div className="flex items-center justify-between gap-2">
							<span className="font-mono-tech text-[10.5px] font-bold uppercase tracking-wider text-emerald-800">
								ENWG § 14A ZWEIZONEN
							</span>
							<div className="inline-flex rounded-full bg-[#f4f3ee] p-0.5 text-[10.5px] font-bold">
								<button
									type="button"
									onClick={() => setDimmed14a(false)}
									className={`rounded-full px-2.5 py-1 transition cursor-pointer ${
										!dimmed14a ? "bg-[#0b1d16] text-white" : "text-stone-600"
									}`}
								>
									{isDe ? "Normal" : "Normal"}
								</button>
								<button
									type="button"
									onClick={() => setDimmed14a(true)}
									data-testid="toggle-14a-dim"
									className={`rounded-full px-2.5 py-1 transition cursor-pointer ${
										dimmed14a ? "bg-amber-600 text-white" : "text-stone-600"
									}`}
								>
									{isDe ? "4,2 kW Test" : "4.2 kW Test"}
								</button>
							</div>
						</div>

						<div className="my-4 grid grid-cols-12 items-center gap-4 rounded-2xl bg-[#f6f5f0] p-4">
							<button
								type="button"
								onClick={() =>
									onOpenLightbox(
										"assets/real/din-meter-3cts.webp",
										t.risks.stage2.meterCaption,
									)
								}
								className="col-span-5 flex h-28 items-center justify-center overflow-hidden rounded-xl bg-white p-1.5 cursor-pointer"
							>
								<img
									src={lpAsset("assets/real/din-meter-3cts.webp")}
									alt={t.risks.stage2.meterCaption}
									className="h-full w-full object-contain transition duration-400 hover:scale-105"
								/>
							</button>
							<div className="col-span-7 space-y-3">
								<div>
									<div className="flex justify-between font-mono-tech text-[10.5px] font-bold">
										<span className="text-stone-500">
											{isDe ? "Netzbezug" : "Grid Import"}
										</span>
										<span
											className={
												dimmed14a ? "text-amber-700" : "text-[#0b1913]"
											}
										>
											{dimmed14a
												? "4,2 kW Limit"
												: isDe
													? "85,0 kW frei"
													: "85.0 kW open"}
										</span>
									</div>
									<div className="mt-1 h-2.5 w-full overflow-hidden rounded-full bg-stone-200">
										<div
											className={`h-full rounded-full transition-all duration-500 ${
												dimmed14a
													? "w-[14%] bg-amber-500"
													: "w-[74%] bg-[#0b1d16]"
											}`}
										/>
									</div>
								</div>
								<div>
									<div className="flex justify-between font-mono-tech text-[10.5px] font-bold">
										<span className="text-stone-500">
											{isDe ? "Dach-PV" : "Rooftop PV"}
										</span>
										<span className="text-emerald-700">100 % (185 kW)</span>
									</div>
									<div className="mt-1 h-2.5 w-full overflow-hidden rounded-full bg-emerald-100">
										<div className="h-full w-full rounded-full bg-emerald-600" />
									</div>
								</div>
							</div>
						</div>

						<div className="flex items-end justify-between gap-2">
							<div>
								<strong className="block text-base font-bold text-[#0b1913]">
									{isDe
										? "§ 14a ohne Drosselung Ihrer Dach-PV"
										: "EnWG § 14a Without Solar Curtailment"}
								</strong>
								<span className="mt-0.5 block text-xs text-stone-500">
									{dimmed14a
										? isDe
											? "VNB-Signal aktiv: nur Netzbezug gedimmt, PV lädt 100 %."
											: "Utility dim active: grid capped at 4.2 kW, PV charges 100%."
										: t.risks.stage2.meterCaption}
								</span>
							</div>
						</div>
					</div>

					{/* Interactive Card 2: Live 4-Port STS Grid-Outage Transfer Simulator + Schematic Zoom */}
					<div className="flex flex-col justify-between rounded-[28px] bg-white p-6">
						<div className="flex items-center justify-between gap-2">
							<span className="font-mono-tech text-[10.5px] font-bold uppercase tracking-wider text-emerald-800">
								{stsDoc.tag}
							</span>
							<div className="inline-flex rounded-full bg-[#f4f3ee] p-0.5 text-[10.5px] font-bold">
								<button
									type="button"
									onClick={() => setStsIslandActive(false)}
									className={`rounded-full px-2.5 py-1 transition cursor-pointer ${
										!stsIslandActive
											? "bg-[#0b1d16] text-white"
											: "text-stone-600"
									}`}
								>
									{isDe ? "Netz" : "Grid"}
								</button>
								<button
									type="button"
									onClick={() => setStsIslandActive(true)}
									data-testid="toggle-sts-island"
									className={`rounded-full px-2.5 py-1 transition cursor-pointer ${
										stsIslandActive
											? "bg-emerald-700 text-white"
											: "text-stone-600"
									}`}
								>
									{isDe ? "Insel ≤ 4 ms" : "Island ≤ 4 ms"}
								</button>
							</div>
						</div>

						<button
							type="button"
							onClick={() => onOpenLightbox(stsDoc.img, stsDoc.title)}
							className="group relative my-4 flex h-36 w-full items-center justify-center overflow-hidden rounded-2xl border border-stone-900/6 bg-[#f6f5f0] p-2 cursor-pointer"
						>
							<img
								src={lpAsset(stsDoc.img)}
								alt={stsDoc.title}
								className="h-full w-full object-contain transition duration-500 group-hover:scale-103"
							/>
							{stsIslandActive && (
								<div className="absolute right-2.5 bottom-2.5 left-2.5 flex items-center justify-between rounded-xl bg-[#0b1d16]/94 px-3 py-1.5 font-mono-tech text-[10px] font-bold text-emerald-300">
									<span className="inline-flex items-center gap-1.5">
										<Zap className="h-3 w-3 text-emerald-400" />
										{isDe
											? "3L/N/PE GETRENNT — USV-ERSATZSTROM AKTIV"
											: "3L/N/PE ISOLATED — BACKUP BUS LIVE"}
									</span>
									<span>≤ 4 ms</span>
								</div>
							)}
						</button>

						<div className="flex items-end justify-between gap-2">
							<div>
								<strong className="block text-base font-bold text-[#0b1913]">
									{stsDoc.title}
								</strong>
								<span className="mt-0.5 block text-xs text-stone-500">
									{stsIslandActive
										? isDe
											? "GW60K-STS (30 kW WR-Port) / GW125K-STS (210 A) aktiv"
											: "GW60K-STS (30 kW inv-port) / GW125K-STS (210 A) active"
										: stsDoc.sub}
								</span>
							</div>
							<button
								type="button"
								onClick={() => onOpenLightbox(stsDoc.img, stsDoc.title)}
								aria-label="Zoom STS schematic"
								className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#f4f3ee] text-stone-700 hover:bg-[#0b1d16] hover:text-white cursor-pointer"
							>
								<ZoomIn className="h-3.5 w-3.5" />
							</button>
						</div>
					</div>

					{/* Interactive Card 3: Live Net-AC vs. TA-Lärm Acoustic Setback Inspector */}
					<div className="flex flex-col justify-between rounded-[28px] bg-white p-6">
						<div className="flex items-center justify-between gap-2">
							<span className="font-mono-tech text-[10.5px] font-bold uppercase tracking-wider text-emerald-800">
								{taDoc.tag}
							</span>
							<div className="inline-flex rounded-full bg-[#f4f3ee] p-0.5 text-[10.5px] font-bold">
								<button
									type="button"
									onClick={() => setNetAcMode("netac")}
									className={`rounded-full px-2.5 py-1 transition cursor-pointer ${
										netAcMode === "netac"
											? "bg-[#0b1d16] text-white"
											: "text-stone-600"
									}`}
								>
									Netto-AC
								</button>
								<button
									type="button"
									onClick={() => setNetAcMode("acoustic")}
									className={`rounded-full px-2.5 py-1 transition cursor-pointer ${
										netAcMode === "acoustic"
											? "bg-[#0b1d16] text-white"
											: "text-stone-600"
									}`}
								>
									TA Lärm
								</button>
							</div>
						</div>

						{netAcMode === "acoustic" ? (
							<button
								type="button"
								onClick={() => onOpenLightbox(taDoc.img, taDoc.title)}
								className="group my-4 flex h-36 w-full items-center justify-center overflow-hidden rounded-2xl border border-stone-900/6 bg-[#f6f5f0] p-2 cursor-pointer"
							>
								<img
									src={lpAsset(taDoc.img)}
									alt={taDoc.title}
									className="h-full w-full object-contain transition duration-500 group-hover:scale-103"
								/>
							</button>
						) : (
							<div className="my-4 flex h-36 flex-col justify-center space-y-3 rounded-2xl bg-[#f6f5f0] p-4">
								<div>
									<div className="flex justify-between font-mono-tech text-[11px] font-bold">
										<span className="text-stone-500">
											{isDe ? "Typenschild Brutto-DC" : "Nameplate Gross DC"}
										</span>
										<span className="text-stone-700">261,2 kWh (100 %)</span>
									</div>
									<div className="mt-1 h-2.5 w-full rounded-full bg-stone-300" />
								</div>
								<div>
									<div className="flex justify-between font-mono-tech text-[11px] font-bold">
										<span className="text-emerald-900">
											{isDe ? "Nutzbare 400-V-Netto-AC" : "Usable 400 V Net AC"}
										</span>
										<span className="text-emerald-700">
											238,0 kWh (−8,8 % Chiller/PCS)
										</span>
									</div>
									<div className="mt-1 h-2.5 w-full overflow-hidden rounded-full bg-emerald-100">
										<div className="h-full w-[91.1%] rounded-full bg-emerald-600" />
									</div>
								</div>
							</div>
						)}

						<div className="flex items-end justify-between gap-2">
							<div>
								<strong className="block text-base font-bold text-[#0b1913]">
									{taDoc.title}
								</strong>
								<span className="mt-0.5 block text-xs text-stone-500">
									{isDe
										? "261 kWh Brutto-DC -> 238 kWh echte 400-V-Netto-AC"
										: "261 kWh Gross DC -> 238 kWh usable 400 V Net AC"}
								</span>
							</div>
							<button
								type="button"
								onClick={() => onOpenLightbox(taDoc.img, taDoc.title)}
								aria-label="Zoom TA Lärm guide"
								className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#f4f3ee] text-stone-700 hover:bg-[#0b1d16] hover:text-white cursor-pointer"
							>
								<ZoomIn className="h-3.5 w-3.5" />
							</button>
						</div>
					</div>
				</div>
				<EngineeringDocuments lang={lang} />
			</div>
		</section>
	);
};
