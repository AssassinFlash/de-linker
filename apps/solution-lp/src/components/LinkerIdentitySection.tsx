import { lpAsset } from "../landing";
import React, { useState } from "react";
import { motion } from "framer-motion";
import {
	ArrowRight,
	Building2,
	Cable,
	FileCheck2,
	Headset,
	MessageSquare,
	ShieldCheck,
	ZoomIn,
} from "lucide-react";
import { Lang } from "../data/systems";

interface Props {
	lang: Lang;
	onOpenLightbox: (src: string, title: string) => void;
	onJumpToInquiry: (contextNote: string) => void;
}

interface LinkerPillar {
	id: string;
	num: string;
	tag: { de: string; en: string };
	title: { de: string; en: string };
	deliverable: { de: string; en: string };
	desc: { de: string; en: string };
	mainImg: string;
	imgPos?: string;
	insetImg: string;
	photoCaption: { de: string; en: string };
	icon: "building" | "cable" | "cert" | "support";
}

const LINKER_PILLARS: LinkerPillar[] = [
	{
		id: "barleben-gmbh",
		num: "01",
		tag: { de: "DEUTSCHER GMBH-STANDORT", en: "GERMAN GMBH BASE" },
		title: {
			de: "Linker Technology GmbH in Barleben",
			en: "Linker Technology GmbH in Barleben",
		},
		deliverable: {
			de: "Amtsgericht Stendal HRB 33824 | Steinfeldstraße 3",
			en: "Commercial Register Stendal HRB 33824 | Saxony-Anhalt",
		},
		desc: {
			de: "Ihr direkter deutscher Vertragspartner für kombinierte PV- und Gewerbespeichersysteme — mit eigenem Prüffeld- und Logistikstandort bei Magdeburg.",
			en: "Your direct German legal and technical counterparty for C&I solar-plus-storage systems, operating from our Barleben facility near Magdeburg.",
		},
		mainImg: "assets/raw/linker-barleben-tor2-loading.webp",
		imgPos: "object-[22%_center]",
		insetImg: "assets/raw/linker-tv-loadcurve-planning.webp",
		photoCaption: {
			de: "BARLEBEN TOR 2 — WARENAUSGANG & SPRINTER-VERLADUNG IM GEWERBEGEBIET",
			en: "BARLEBEN GATE 2 — WAREHOUSE LOADING BAY & SPRINTER VAN STAGING",
		},
		icon: "building",
	},
	{
		id: "pinout-pairing",
		num: "02",
		tag: { de: "SCHALTSCHRANK & PINOUTS", en: "SWITCHBOARD & PINOUTS" },
		title: {
			de: "Vorab geprüfte CAN/RS485-Kopplung",
			en: "Pre-Verified CAN/RS485 Pinouts",
		},
		deliverable: {
			de: "RJ45-Klemmenplan + Firmware- & STS-Portfreigabe",
			en: "RJ45 Pinout Sheet + Firmware & STS Port Audit",
		},
		desc: {
			de: "Linker prüft Wechselrichter, Batteriebank, Wandlerzähler (GM330 / Chint DTSU666) und STS-Umschaltbox auf exakte Protokoll- und Port-Kompatibilität vor Baustellenbeginn.",
			en: "Linker cross-verifies inverter, battery rack, CT smart meter (GM330 / Chint DTSU666), and STS transfer limits down to exact pinout and firmware revision.",
		},
		mainImg: "assets/raw/linker-open-schaltschrank-rs485.webp",
		imgPos: "object-[38%_center]",
		insetImg: "assets/field/li-goodwe-et-concrete-wall.jpg",
		photoCaption: {
			de: "OFFENER SCHALTSCHRANK — ZONE-2-RS485-VERDRAHTUNG MIT LINKER-KLEMMENPLAN IN DER TÜR",
			en: "OPEN WALL ENCLOSURE — ZONE 2 RS485 WIRING WITH TAPED LINKER PINOUT SHEET",
		},
		icon: "cable",
	},
	{
		id: "vde-zerez-dossier",
		num: "03",
		tag: { de: "LAGER & VDE-DOSSIER", en: "STAGING & VDE DOSSIER" },
		title: {
			de: "180 hinterlegte VDE- & ZEREZ-Nachweise",
			en: "180 Hosted VDE & ZEREZ Files",
		},
		deliverable: {
			de: "VDE 4105 | SGS VDE 4110 | EN 50549 | TOR Typ A/B",
			en: "VDE 4105 | SGS VDE 4110 | EN 50549 | TOR Type A/B",
		},
		desc: {
			de: "Für eine verzögerungsfreie Netzbetreiber-Anmeldung stellt Linker das komplette projektbezogene Einheitenzertifikats-, ZEREZ- und Schutzkonzeptdossier zusammen.",
			en: "Eliminate DSO registration friction: Linker compiles the complete unit-certificate, ZEREZ ID, and NA-protection dossier matched to your selected hardware.",
		},
		mainImg: "assets/raw/linker-barleben-pallets-hubwagen.webp",
		insetImg: "assets/raw/linker-desk-vde-binder-bench.webp",
		photoCaption: {
			de: "LAGER BARLEBEN (39179) — EPAL-KOMMISSIONIERUNG PYLONTECH L260 & GOODWE-KARTONS",
			en: "BARLEBEN WAREHOUSE (39179) — EPAL PALLET STAGING FOR PYLONTECH L260 & GOODWE",
		},
		icon: "cert",
	},
	{
		id: "on-site-backing",
		num: "04",
		tag: { de: "INBETRIEBNAHME-BEGLEITUNG", en: "COMMISSIONING BACKING" },
		title: {
			de: "Ein Engineering-Team über 3 Hersteller",
			en: "Single Engineering Desk Across 3 OEMs",
		},
		deliverable: {
			de: "Direktdurchwahl Barleben & herstellerübergreifende Klärung",
			en: "Direct German Desk & Cross-Brand Technical Resolution",
		},
		desc: {
			de: "Während der BMS-Aufschaltung und Inbetriebnahme koordiniert Linker Parametrierung, Logfiles und Herstellerabstimmung direkt aus Deutschland ohne Zeitzonenverlust.",
			en: "During BMS startup and commissioning, Linker's team in Germany coordinates parameter sets, system logs, and cross-OEM diagnostics in real time.",
		},
		mainImg: "assets/raw/linker-crouching-bms-thinkpad.webp",
		insetImg: "assets/raw/linker-onsite-two-techs-container.webp",
		photoCaption: {
			de: "BAUSTELLEN-AUFSCHALTUNG — DIREKTER RJ45-BMS-ZUGRIFF AM OFFENEN HOCHVOLT-RACK",
			en: "ON-SITE BMS STARTUP — DIRECT RJ45 LAPTOP DIAGNOSTICS AT OPEN HV BATTERY CABINET",
		},
		icon: "support",
	},
];

export const LinkerIdentitySection: React.FC<Props> = ({
	lang,
	onOpenLightbox,
	onJumpToInquiry,
}) => {
	const isDe = lang === "de";
	const [activeIdx, setActiveIdx] = useState(0);
	const [scanKey, setScanKey] = useState(0);

	const active = LINKER_PILLARS[activeIdx] || LINKER_PILLARS[0];

	const renderIcon = (kind: LinkerPillar["icon"], selected: boolean) => {
		const cls = `h-4 w-4 ${selected ? "text-emerald-300" : "text-emerald-800"}`;
		switch (kind) {
			case "building":
				return <Building2 className={cls} />;
			case "cable":
				return <Cable className={cls} />;
			case "cert":
				return <FileCheck2 className={cls} />;
			default:
				return <Headset className={cls} />;
		}
	};

	const epcStatements = isDe
		? [
				{
					img: "assets/raw/linker-epc-training-handover.webp",
					project:
						"Gewerbespeicher- & VDE-4110-Inbetriebnahme — Norddeutschland",
					statement:
						"Klare Modbus-Registerkarten, RS485-Pinout-Pläne und vorab geprüfte VDE-Unterlagen vom Linker-Team in Deutschland haben uns bei der Inbetriebnahme mehrere Tage auf der Baustelle gespart.",
					person: "Stefan Hartmann",
					role: "Geschäftsführer, NordSolar Grid (Hamburg)",
				},
				{
					img: "assets/raw/linker-van-belgium-bess-farm.webp",
					project: "Gewerbe- & Agrarspeicher am MS-Trafo — Benelux",
					statement:
						"Alles lief beim ersten Einschalten sauber zusammen. Und als während der Aufschaltung eine Detailfrage aufkam, ging das Linker-Engineering in Deutschland sofort ans Telefon.",
					person: "Dirk van de Berg",
					role: "Lead System Engineer, GridLock B.V. (Utrecht)",
				},
			]
		: [
				{
					img: "assets/raw/linker-epc-training-handover.webp",
					project: "C&I Storage & VDE 4110 Commissioning — Northern Germany",
					statement:
						"Having clear Modbus register maps, RS485 pinout tables, and verified VDE grid files from Linker before site startup saved our commissioning crew days on the jobsite.",
					person: "Stefan Hartmann",
					role: "Managing Director, NordSolar Grid (Hamburg)",
				},
				{
					img: "assets/raw/linker-van-belgium-bess-farm.webp",
					project: "Commercial & Agricultural BESS at MV Skid — Benelux",
					statement:
						"Everything communicated cleanly on first power-up. Whenever a detail came up on site, Linker's engineering desk in Germany picked up the phone right away.",
					person: "Dirk van de Berg",
					role: "Lead System Engineer, GridLock B.V. (Utrecht)",
				},
			];

	return (
		<section
			id="linker-standard"
			className="border-b border-stone-900/8 bg-white py-24 md:py-32 text-[#0b1913]"
		>
			<div className="mx-auto max-w-[1640px] px-6 md:px-14">
				{/* Section Header: Unmistakable Linker Brand Protagonist */}
				<div className="mb-8 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
					<div>
						<div className="inline-flex items-center gap-2.5 rounded-full bg-[#f4f3ee] px-3.5 py-1.5">
							<img
								src={lpAsset("assets/linker-logo-light.png")}
								alt="Linker"
								className="h-4 w-auto"
							/>
							<span className="font-mono-tech text-[10.5px] font-bold uppercase tracking-[0.16em] text-emerald-900">
								{isDe
									? "01 — DER LINKER-STANDARD | SYSTEMINTEGRATION AB BARLEBEN"
									: "01 — THE LINKER STANDARD | SYSTEM INTEGRATION FROM BARLEBEN"}
							</span>
						</div>
						<h2 className="mt-3 font-serif-editorial text-4xl font-normal leading-[1.03] tracking-tight sm:text-5xl xl:text-[58px]">
							{isDe
								? "Warum EPCs mit Linker bauen."
								: "Why European EPCs Build With Linker."}{" "}
							<span className="italic text-emerald-800">
								{isDe
									? "Systemfertig ab Barleben."
									: "Engineered Beyond Hardware."}
							</span>
						</h2>
					</div>

					<button
						type="button"
						onClick={() =>
							onJumpToInquiry(
								isDe
									? "Linker System- & Kompatibilitätsprüfung ab Barleben"
									: "Linker System & Compatibility Pre-Check (Barleben)",
							)
						}
						className="inline-flex w-fit items-center gap-2 rounded-full bg-[#0b1d16] px-5 py-3 text-xs font-bold text-white transition hover:bg-emerald-900 cursor-pointer"
					>
						<span>
							{isDe
								? "Projekt direkt mit Linker besprechen"
								: "Discuss Project With Linker"}
						</span>
						<ArrowRight className="h-3.5 w-3.5" />
					</button>
				</div>

				{/* 100%-FILLED 12-COL MULTIMEDIA LINKER BACKBONE STAGE */}
				<div className="grid grid-cols-1 items-stretch gap-5 lg:grid-cols-12">
					{/* Left 6 Cols: Bespoke Linker Barleben Facility & Engineering Desk Stage */}
					<div className="relative min-h-[440px] overflow-hidden rounded-[28px] bg-[#0c1a14] lg:col-span-6">
						<motion.img
							key={active.mainImg}
							src={lpAsset(active.mainImg)}
							alt={active.photoCaption[lang]}
							initial={{ opacity: 0.55 }}
							animate={{ opacity: 1 }}
							transition={{ duration: 0.22 }}
							className={`absolute inset-0 h-full w-full object-cover ${
								active.imgPos || "object-center"
							}`}
						/>

						<span key={scanKey} className="lk-scanline" />
						<div className="absolute inset-0 bg-gradient-to-t from-black/86 via-black/22 to-black/25" />

						{/* Top Left Linker Badge + Top Right Zoom */}
						<div className="absolute top-5 right-5 left-5 flex items-center justify-between gap-3">
							<span className="inline-flex items-center gap-2 rounded-lg bg-black/60 px-3.5 py-1.5 font-mono-tech text-[10.5px] font-bold tracking-wider text-emerald-300 backdrop-blur-md">
								<ShieldCheck className="h-3.5 w-3.5" />
								<span>LINKER TECHNOLOGY GMBH — {active.num} / 04</span>
							</span>
							<button
								type="button"
								onClick={() =>
									onOpenLightbox(active.mainImg, active.photoCaption[lang])
								}
								aria-label="Zoom Linker photo"
								className="flex h-10 w-10 items-center justify-center rounded-full bg-white/92 text-[#0b1913] transition hover:bg-white cursor-pointer"
							>
								<ZoomIn className="h-4 w-4" />
							</button>
						</div>

						{/* Bottom Caption + Secondary Linker Inset Thumbnail */}
						<div className="absolute right-5 bottom-5 left-5 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
							<div className="max-w-md text-white">
								<span className="block font-mono-tech text-[10px] font-bold tracking-wider text-emerald-300">
									{active.photoCaption[lang]}
								</span>
								<h3 className="mt-1 font-serif-editorial text-2xl font-normal leading-snug sm:text-3xl">
									{active.title[lang]}
								</h3>
								<p className="mt-1.5 text-xs leading-relaxed text-white/85">
									{active.desc[lang]}
								</p>
							</div>

							<button
								type="button"
								onClick={() =>
									onOpenLightbox(active.insetImg, active.deliverable[lang])
								}
								className="hidden sm:block h-22 w-34 shrink-0 overflow-hidden rounded-2xl border-2 border-white/85 bg-white shadow-xl transition hover:scale-105 cursor-pointer"
							>
								<img
									src={lpAsset(active.insetImg)}
									alt={active.deliverable[lang]}
									className="h-full w-full object-cover"
								/>
							</button>
						</div>
					</div>

					{/* Right 6 Cols: Exact 2x2 100%-Space-Filled Interactive Linker Pillar Cards */}
					<div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:col-span-6">
						{LINKER_PILLARS.map((pil, idx) => {
							const selected = idx === activeIdx;
							return (
								<button
									key={pil.id}
									type="button"
									onMouseEnter={() => {
										if (activeIdx !== idx) {
											setActiveIdx(idx);
											setScanKey((k) => k + 1);
										}
									}}
									onClick={() => {
										setActiveIdx(idx);
										setScanKey((k) => k + 1);
									}}
									data-testid={`linker-pillar-${idx}`}
									className={`lk-cad-corners flex flex-col justify-between rounded-[26px] p-6 text-left transition cursor-pointer ${
										selected
											? "lk-cad-active bg-[#0b1d16] text-white shadow-[0_22px_55px_rgba(11,29,22,0.18)]"
											: "bg-[#f4f3ee] text-[#0b1913] hover:bg-[#eae8e0]"
									}`}
								>
									<div>
										<div className="flex items-center justify-between gap-2">
											<span
												className={`font-mono-tech text-[10.5px] font-bold tracking-wider ${
													selected ? "text-emerald-300" : "text-emerald-800"
												}`}
											>
												{pil.num} / {pil.tag[lang]}
											</span>
											{renderIcon(pil.icon, selected)}
										</div>

										<h3 className="mt-3 font-serif-editorial text-2xl font-normal leading-snug">
											{pil.title[lang]}
										</h3>

										<p
											className={`mt-2 text-xs leading-relaxed ${
												selected ? "text-white/80" : "text-stone-600"
											}`}
										>
											{pil.desc[lang]}
										</p>
									</div>

									<div
										className={`mt-5 rounded-xl px-3.5 py-2 font-mono-tech text-[10.5px] font-bold ${
											selected
												? "bg-white/10 text-emerald-200"
												: "bg-white text-[#0b1913]"
										}`}
									>
										✓ {pil.deliverable[lang]}
									</div>
								</button>
							);
						})}
					</div>
				</div>

				{/* BOTTOM 100%-FILLED 2-COLUMN EUROPEAN EPC FIELD VOICES WORKING WITH LINKER */}
				<div className="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-2">
					{epcStatements.map((q) => (
						<div
							key={q.person}
							className="grid grid-cols-1 items-center gap-5 rounded-[26px] bg-[#f4f3ee] p-5 sm:grid-cols-12 sm:p-6"
						>
							<button
								type="button"
								onClick={() =>
									onOpenLightbox(q.img, `${q.person} — ${q.project}`)
								}
								className="group relative h-44 overflow-hidden rounded-2xl sm:col-span-5 sm:h-full sm:min-h-[164px] cursor-pointer"
							>
								<img
									src={lpAsset(q.img)}
									alt={q.person}
									className="h-full w-full object-cover transition duration-500 group-hover:scale-105"
								/>
								<span className="absolute bottom-2.5 left-2.5 rounded-md bg-black/65 px-2.5 py-1 font-mono-tech text-[9.5px] font-bold text-emerald-300 backdrop-blur-md">
									LINKER EPC-REFERENZ
								</span>
							</button>

							<div className="flex flex-col justify-between sm:col-span-7">
								<div>
									<div className="flex items-center justify-between gap-2">
										<span className="font-mono-tech text-[10.5px] font-bold uppercase tracking-wider text-emerald-800">
											{q.project}
										</span>
										<MessageSquare className="h-4 w-4 shrink-0 text-emerald-800/40" />
									</div>
									<p className="mt-2 text-xs leading-relaxed font-medium text-[#0b1913] sm:text-[13px]">
										&ldquo;{q.statement}&rdquo;
									</p>
								</div>

								<div className="mt-3 border-t border-stone-900/10 pt-2.5 text-xs">
									<strong className="font-bold text-[#0b1913]">
										{q.person}
									</strong>
									<span className="text-stone-500"> — {q.role}</span>
								</div>
							</div>
						</div>
					))}
				</div>
			</div>
		</section>
	);
};
