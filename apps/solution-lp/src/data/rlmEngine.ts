import {
	AUDITED_SYSTEMS,
	AuditedSystem,
	CountryCode,
	GoalId,
	Lang,
} from "./systems";

export interface ArchitectInputs {
	goal: GoalId;
	country: CountryCode;
	trafoKva: number;
	peakKw: number;
	existingPvKwp: number;
	requireSts: boolean;
	requireDcPv: boolean;
	requireLowNoise: boolean; // <= 65 dB
	customSeries?: number[]; // 96 x 15-min kW values from real CSV or preset
	csvSourceLabel?: string;
}

export interface DisqualifiedItem {
	system: AuditedSystem;
	reason: string;
}

export interface MatchedOption {
	system: AuditedSystem;
	units: number;
	totalKw: number;
	totalNetKwh: number;
	totalAreaM2: number;
	totalWeightTons: number;
}

export interface GridComplianceVerdict {
	codeBadge: string;
	routeTitle: string;
	routeDetail: string;
	meteringRule: string;
	stromNev2500hNote: string;
}

export interface RlmPoint {
	slot: number;
	time: string;
	rawKw: number;
	netKw: number;
	bessKw: number;
}

export interface ArchitectResult {
	limitKw: number;
	shaveKw: number;
	recPowerKw: number;
	recNetKwh: number;
	trafoBeforePct: number;
	trafoAfterPct: number;
	fullLoadHoursEst: number;
	verdict: GridComplianceVerdict;
	matched: MatchedOption[];
	disqualified: DisqualifiedItem[];
	primaryMatch: MatchedOption;
	series: RlmPoint[];
}

export const SAMPLE_RLM_PROFILES: Record<
	string,
	{
		label: { de: string; en: string };
		country: CountryCode;
		goal: GoalId;
		trafoKva: number;
		existingPvKwp: number;
		requireSts: boolean;
		series96: number[];
	}
> = {
	metal_de: {
		label: { de: "DE Metallwerk (400 kVA)", en: "DE Metal Plant (400 kVA)" },
		country: "DE",
		goal: "peak",
		trafoKva: 400,
		existingPvKwp: 180,
		requireSts: false,
		series96: Array.from({ length: 96 }, (_, i) => {
			const h = i / 4;
			if (h >= 6.5 && h <= 8.75)
				return Math.round(525 - Math.abs(h - 7.5) * 75);
			if (h >= 13.25 && h <= 14.75)
				return Math.round(435 - Math.abs(h - 14.0) * 65);
			if (h >= 6 && h <= 18) return 285 + ((i * 7) % 24);
			return 145 + ((i * 5) % 18);
		}),
	},
	ev_nl: {
		label: {
			de: "NL E-LKW-Depot (250 kVA)",
			en: "NL EV Truck Depot (250 kVA)",
		},
		country: "NL",
		goal: "ev",
		trafoKva: 250,
		existingPvKwp: 90,
		requireSts: false,
		series96: Array.from({ length: 96 }, (_, i) => {
			const h = i / 4;
			if (h >= 11.5 && h <= 13.5)
				return Math.round(450 - Math.abs(h - 12.5) * 80);
			if (h >= 17.0 && h <= 19.5)
				return Math.round(470 - Math.abs(h - 18.25) * 70);
			if (h >= 7 && h <= 21) return 165 + ((i * 9) % 22);
			return 110 + ((i * 4) % 15);
		}),
	},
	cold_at: {
		label: {
			de: "AT Kühlhaus USV (630 kVA)",
			en: "AT Cold-Chain UPS (630 kVA)",
		},
		country: "AT",
		goal: "ups",
		trafoKva: 630,
		existingPvKwp: 320,
		requireSts: true,
		series96: Array.from({ length: 96 }, (_, i) => {
			const h = i / 4;
			if (h >= 9.5 && h <= 12.0)
				return Math.round(740 - Math.abs(h - 10.75) * 75);
			if (h >= 15.0 && h <= 16.5)
				return Math.round(675 - Math.abs(h - 15.75) * 60);
			return 360 + ((i * 11) % 35);
		}),
	},
	mv_de: {
		label: {
			de: "DE MS-Industrie (1.250 kVA)",
			en: "DE MV Heavy Plant (1,250 kVA)",
		},
		country: "DE",
		goal: "peak",
		trafoKva: 1250,
		existingPvKwp: 650,
		requireSts: false,
		series96: Array.from({ length: 96 }, (_, i) => {
			const h = i / 4;
			if (h >= 7.0 && h <= 10.0)
				return Math.round(1860 - Math.abs(h - 8.5) * 190);
			if (h >= 13.5 && h <= 15.5)
				return Math.round(1580 - Math.abs(h - 14.5) * 140);
			if (h >= 6 && h <= 20) return 890 + ((i * 17) % 60);
			return 520 + ((i * 13) % 40);
		}),
	},
};

/**
 * Parses real German/European 15-min RLM CSV/TSV files client-side (handles ';' or ',', decimal ',', kW or kWh/15m)
 */
export function parseRlmCsvText(rawText: string): {
	series96: number[];
	detectedPeakKw: number;
	totalRows: number;
} | null {
	const lines = rawText
		.split(/\r?\n/)
		.map((l) => l.trim())
		.filter((l) => l.length > 0);
	if (lines.length < 16) return null;

	// Detect whether header mentions kWh (15-min energy -> multiply by 4 for kW)
	const headerSample = lines.slice(0, 4).join(" ").toLowerCase();
	const isKwhInterval =
		headerSample.includes("kwh") &&
		!headerSample.includes("kw ") &&
		!headerSample.includes("(kw)");

	const values: number[] = [];
	for (const line of lines) {
		const parts = line.includes(";") ? line.split(";") : line.split(/,|\t/);
		// Scan right-to-left for numeric measurement column (skipping date/time on left)
		for (let c = parts.length - 1; c >= Math.max(0, parts.length - 3); c--) {
			const cleaned = parts[c].replace(/["'\s]/g, "").replace(",", ".");
			if (/^-?\d+(\.\d+)?$/.test(cleaned)) {
				const num = parseFloat(cleaned);
				if (!isNaN(num) && num >= 0 && num < 50000) {
					values.push(isKwhInterval ? num * 4 : num);
					break;
				}
			}
		}
	}

	if (values.length < 24) return null;

	// Find the peak day (96-slot window surrounding the global maximum)
	let maxVal = -1;
	let maxIdx = 0;
	for (let i = 0; i < values.length; i++) {
		if (values[i] > maxVal) {
			maxVal = values[i];
			maxIdx = i;
		}
	}

	const dayStart = Math.max(
		0,
		Math.min(values.length - 96, Math.floor(maxIdx / 96) * 96),
	);
	const slice = values.slice(dayStart, dayStart + 96);
	const series96 =
		slice.length === 96
			? slice.map((v) => Math.round(v))
			: Array.from({ length: 96 }, (_, idx) =>
					Math.round(values[idx % values.length]),
				);

	return {
		series96,
		detectedPeakKw: Math.round(maxVal),
		totalRows: values.length,
	};
}

export function runSystemArchitect(
	inp: ArchitectInputs,
	lang: Lang,
): ArchitectResult {
	const isDe = lang === "de";
	// Safe continuous transformer limit (90% of kVA at cos phi ~0.95 -> ~0.88 * kVA)
	const limitKw = Math.round(inp.trafoKva * 0.88);

	// Build 96-slot 15-min series
	const baseSeries: number[] =
		inp.customSeries && inp.customSeries.length === 96
			? inp.customSeries.map((v) => {
					// Scale custom series proportionally if user manually adjusted peakKw slider/input
					const currentMax = Math.max(...inp.customSeries!, 1);
					return Math.round((v / currentMax) * inp.peakKw);
				})
			: Array.from({ length: 96 }, (_, i) => {
					const h = i / 4;
					const base = Math.round(limitKw * 0.56);
					if (h >= 7.0 && h <= 9.25) {
						const shape = 1 - Math.abs(h - 8.1) / 1.4;
						return Math.round(
							base + (inp.peakKw - base) * Math.max(0.15, shape),
						);
					}
					if (h >= 13.5 && h <= 15.0) {
						return Math.round(base + (inp.peakKw - base) * 0.65);
					}
					return base + ((i * 7) % 18);
				});

	const actualPeak = Math.max(...baseSeries, inp.peakKw);
	const rawShaveKw = Math.max(0, actualPeak - limitKw);
	const recPowerKw =
		inp.goal === "ups"
			? Math.max(
					50,
					Math.round(Math.max(rawShaveKw, inp.peakKw * 0.45) / 10) * 10,
				)
			: Math.max(
					30,
					Math.round(
						(rawShaveKw > 0 ? rawShaveKw * 1.08 : inp.trafoKva * 0.25) / 5,
					) * 5,
				);

	// Integrate actual energy above limitKw across 15-min slots + 12% chiller/DoD reserve
	let energyAboveKwh = 0;
	const series: RlmPoint[] = baseSeries.map((raw, idx) => {
		const hh = String(Math.floor(idx / 4)).padStart(2, "0");
		const mm = String((idx % 4) * 15).padStart(2, "0");
		let bess = 0;
		if (raw > limitKw) {
			bess = -Math.min(recPowerKw, raw - limitKw);
			energyAboveKwh += Math.abs(bess) * 0.25;
		} else if (idx >= 44 && idx <= 58 && raw < limitKw * 0.82) {
			bess = Math.round(Math.min(recPowerKw * 0.35, limitKw * 0.82 - raw));
		}
		return {
			slot: idx,
			time: `${hh}:${mm}`,
			rawKw: raw,
			netKw: Math.max(0, raw + bess),
			bessKw: bess,
		};
	});

	const minHours = inp.goal === "ups" || inp.goal === "pv14a" ? 2.0 : 1.7;
	const recNetKwh = Math.max(
		60,
		Math.round(Math.max(energyAboveKwh * 1.15, recPowerKw * minHours)),
	);

	const trafoBeforePct = Math.round(
		(actualPeak / Math.max(1, inp.trafoKva * 0.95)) * 100,
	);
	const shavedPeak = Math.max(...series.map((s) => s.netKw));
	const trafoAfterPct = Math.round(
		(shavedPeak / Math.max(1, inp.trafoKva * 0.95)) * 100,
	);

	const avgKw = baseSeries.reduce((a, b) => a + b, 0) / 96;
	const fullLoadHoursEst = Math.round((avgKw * 8760) / Math.max(1, shavedPeak));

	// Cumulative active power at PCC (PV + BESS) determines German VDE 4105 vs NELEV § 2(4) vs VDE 4110!
	const cumulativePccKw = inp.existingPvKwp + recPowerKw;
	const needsVde4110Cert =
		inp.country === "DE" &&
		(recPowerKw >= 135 || cumulativePccKw >= 135 || inp.trafoKva >= 800);
	const isMvScale = recPowerKw > 650 || recNetKwh > 1450;

	let verdict: GridComplianceVerdict;
	if (inp.country === "DE") {
		if (isMvScale || cumulativePccKw > 500) {
			verdict = {
				codeBadge: "VDE-AR-N 4110 (E.15)",
				routeTitle: isDe
					? `Kumuliert ${cumulativePccKw} kW am NAP (> 500 kW) — VDE-AR-N 4110 Pflicht`
					: `${cumulativePccKw} kW cumulative at PCC (> 500 kW) — VDE-AR-N 4110 Mandatory`,
				routeDetail: isDe
					? "Erfordert SGS/TÜV VDE-4110-Einheitenzertifikat inkl. DIgSILENT-MD5-Modell und E.15-Anlagenzertifikat."
					: "Requires VDE 4110 unit certificate with DIgSILENT MD5 model and E.15 plant certification.",
				meteringRule: isDe
					? "Zweizonen-Trennung (§ 14a EnWG MSB-Raum vs. 50-ms-RS485-EMS) + zNAS"
					: "Two-zone decoupling (EnWG § 14a utility bay vs. 50 ms RS485 EMS) + central NA protection",
				stromNev2500hNote: isDe
					? `Geschätzte Benutzungsdauer nach Kappung: ~${fullLoadHoursEst.toLocaleString("de-DE")} h/a (${fullLoadHoursEst >= 2500 ? "§ 19 Abs. 2 StromNEV Schwelle ≥ 2.500 h erreichbar" : "unter 2.500-h-Schwelle"})`
					: `Est. post-shave utilization: ~${fullLoadHoursEst.toLocaleString("en-US")} h/yr (${fullLoadHoursEst >= 2500 ? "meets ≥ 2,500 h § 19(2) StromNEV grid-fee tier" : "below 2,500 h tier"})`,
			};
		} else if (cumulativePccKw >= 135) {
			verdict = {
				codeBadge: "NELEV § 2 Abs. 4",
				routeTitle: isDe
					? `Kumuliert ${cumulativePccKw} kW (135–500 kW) — NELEV § 2(4) spart E.15-Anlagenzertifikat`
					: `${cumulativePccKw} kW cumulative (135–500 kW) — NELEV § 2(4) bypasses full E.15 plant cert`,
				routeDetail: isDe
					? "Bei fester Einspeisebegrenzung am 400-V-NAP entfällt das aufwendige E.15-Anlagenzertifikat; PCS mit VDE-4110-Einheitenzertifikat & ZEREZ-ID vorab abgestimmt."
					: "With hard PCC export capping on 400 V LV, full E.15 plant cert is waived; VDE 4110 unit cert & ZEREZ-ID matched upfront.",
				meteringRule: isDe
					? "40-mA-/5-A-Wandlermessung + § 14a EnWG Zweizonen-Entkopplung (Dach-PV bleibt ungedrosselt)"
					: "40 mA / 5 A CT metering + EnWG § 14a two-zone decoupling (rooftop PV stays unthrottled)",
				stromNev2500hNote: isDe
					? `Benutzungsdauer nach Kappung: ~${fullLoadHoursEst.toLocaleString("de-DE")} h/a`
					: `Est. post-shave utilization: ~${fullLoadHoursEst.toLocaleString("en-US")} h/yr`,
			};
		} else {
			verdict = {
				codeBadge: "VDE-AR-N 4105 + ZEREZ",
				routeTitle: isDe
					? `Kumuliert ${cumulativePccKw} kW (< 135 kW) — Vereinfachter 400-V-Pfad nach VDE-AR-N 4105`
					: `${cumulativePccKw} kW cumulative (< 135 kW) — Standard 400 V VDE-AR-N 4105 Path`,
				routeDetail: isDe
					? "Direkter VNB-Portalabgleich über exakte PCS-ZEREZ-ID und Anhang E.1–E.8 ohne Mittelspannungsauflagen."
					: "Direct DSO registration via exact PCS ZEREZ-ID and Annex E.1–E.8 without MV plant modeling.",
				meteringRule: isDe
					? "zNAS ab > 30 kVA Scheinleistung + § 14a EnWG Zweizonen-Steuerbox-Trennung"
					: "Central NA protection > 30 kVA + EnWG § 14a two-zone control decoupling",
				stromNev2500hNote: isDe
					? `Benutzungsdauer nach Kappung: ~${fullLoadHoursEst.toLocaleString("de-DE")} h/a`
					: `Est. post-shave utilization: ~${fullLoadHoursEst.toLocaleString("en-US")} h/yr`,
			};
		}
	} else if (inp.country === "NL") {
		verdict = {
			codeBadge: "EN 50549-1/-2 (NL)",
			routeTitle: isDe
				? "Niederlande Netcongestie — EN 50549-1/-2 & geschlossener < 100 ms CT-Begrenzer"
				: "Netherlands Netcongestie — EN 50549-1/-2 & < 100 ms Closed-Loop Feeder Cap",
			routeDetail: isDe
				? "Lokaler Hardware-Importbegrenzer hält die vertragliche Transportkapazität (GTV) gegenüber Liander/Stedin/Enexis strikt ein."
				: "Hardwired < 100 ms CT import limiter enforces contracted GTV feeder capacity for Liander / Stedin / Enexis.",
			meteringRule: isDe
				? "Lokaler RS485/Modbus-TCP-Regelkreis am Übergabefeld"
				: "Local RS485 / Modbus-TCP closed loop at main breaker",
			stromNev2500hNote: isDe
				? "GTV-Überschreitungsschutz aktiv"
				: "GTV peak-exceedance protection active",
		};
	} else if (inp.country === "AT") {
		verdict = {
			codeBadge:
				cumulativePccKw >= 250 ? "TOR Erzeuger Typ B" : "TOR Erzeuger Typ A",
			routeTitle: isDe
				? `Österreich Netzanschluss — ${cumulativePccKw >= 250 ? "TOR Erzeuger Typ B" : "TOR Erzeuger Typ A"} & Oesterreichs Energie Liste`
				: `Austria Grid Code — ${cumulativePccKw >= 250 ? "TOR Generator Type B" : "TOR Generator Type A"} Verified`,
			routeDetail: isDe
				? "Abgestimmt auf österreichische Verteilnetzbetreiber inkl. allpoliger Netztrennung bei < 20 ms Inselbetrieb."
				: "Matched to Austrian DSO whitelist requirements including 4-pole island isolation for < 20 ms backup.",
			meteringRule: isDe
				? "TOR-konformer Entkupplungsschutz & Smart-Meter-Schnittstelle"
				: "TOR interface protection & local EMS loop",
			stromNev2500hNote: isDe
				? "Lastspitzen-Kappung aktiv"
				: "Demand-peak shaving active",
		};
	} else {
		verdict = {
			codeBadge:
				inp.country === "BE" ? "Synergrid C10/11" : "EN 50549-1/-2 (EU)",
			routeTitle: isDe
				? "Europäischer Gewerbe-Netzanschluss — EN 50549-1/-2 & CE/UN 38.3 Konformitätspaket"
				: "European C&I Grid Connection — EN 50549-1/-2 & EU Conformity Dossier",
			routeDetail: isDe
				? "Lieferung ab Barleben (DE) inkl. vollständiger EU-Konformitätserklärung und Prüfprotokollen."
				: "Supplied via Linker Technology GmbH (Barleben, DE) with complete EU Declaration of Conformity dossier.",
			meteringRule: isDe
				? "Lokales 50–100 ms RS485 / Modbus-TCP EMS"
				: "Local 50–100 ms RS485 / Modbus-TCP EMS",
			stromNev2500hNote: isDe
				? "Netto-AC-Dimensionierung inkl. Kühlreserve"
				: "Net-AC sizing incl. thermal auxiliary reserve",
		};
	}

	// Filter Linker's real 8-brand database against site constraints!
	const matched: MatchedOption[] = [];
	const disqualified: DisqualifiedItem[] = [];

	for (const sys of AUDITED_SYSTEMS) {
		// 1. Scale check
		if (isMvScale && sys.tier !== "mv") {
			disqualified.push({
				system: sys,
				reason: isDe
					? "Für > 650 kW / MS wird die 20-Fuß-MS-Skid-Klasse benötigt"
					: "Site scale > 650 kW requires 20-ft MV Skid tier",
			});
			continue;
		}
		if (!isMvScale && sys.tier === "mv") {
			continue;
		}
		if (recPowerKw > sys.unitKw * sys.maxUnits) {
			disqualified.push({
				system: sys,
				reason: isDe
					? `Max. Clusterleistung (${sys.unitKw * sys.maxUnits} kW) unter Bedarf`
					: `Max cluster power (${sys.unitKw * sys.maxUnits} kW) below target`,
			});
			continue;
		}

		// 2. German VDE compliance filter
		if (
			inp.country === "DE" &&
			!needsVde4110Cert &&
			!sys.hasVde4105 &&
			!sys.hasVde4110Unit
		) {
			disqualified.push({
				system: sys,
				reason: isDe
					? "Kein gelistetes VDE-AR-N 4105 / ZEREZ-Zertifikat im Datenblatt"
					: "No published VDE-AR-N 4105 / ZEREZ listing in datasheet",
			});
			continue;
		}
		if (needsVde4110Cert && !sys.hasVde4110Unit) {
			disqualified.push({
				system: sys,
				reason: isDe
					? `Kumuliert ≥ 135 kW in DE: Kein VDE-AR-N 4110 Einheitenzertifikat gelistet`
					: `≥ 135 kW cumulative in DE: No published VDE-AR-N 4110 unit certificate`,
			});
			continue;
		}

		// 3. < 20 ms STS requirement
		if ((inp.requireSts || inp.goal === "ups") && !sys.supportsSts20ms) {
			disqualified.push({
				system: sys,
				reason: isDe
					? "Kein nativer 4-Pol-STS (< 20 ms USV-Umschaltung) freigegeben"
					: "No native 4-pole STS (< 20 ms island transfer) pair",
			});
			continue;
		}

		// 4. DC-PV Hybrid requirement
		if (inp.requireDcPv && sys.coupling !== "dc") {
			disqualified.push({
				system: sys,
				reason: isDe
					? "Reines AC-System (0 MPPT) — DC-PV-Hybrid angefordert"
					: "AC-coupled (0 MPPT) — DC-PV hybrid requested",
			});
			continue;
		}

		// 5. Low-noise <= 65 dB requirement
		if (inp.requireLowNoise && sys.noiseDb > 65) {
			disqualified.push({
				system: sys,
				reason: isDe
					? `Schallpegel ${sys.noiseLabel} überschreitet ≤ 65-dB-Vorgabe`
					: `Noise rating ${sys.noiseLabel} exceeds ≤ 65 dB filter`,
			});
			continue;
		}

		const unitsByKw = Math.ceil(recPowerKw / sys.unitKw);
		const unitsByKwh = Math.ceil(recNetKwh / sys.unitNetKwh);
		const units = Math.max(
			1,
			Math.min(sys.maxUnits, Math.max(unitsByKw, unitsByKwh)),
		);

		matched.push({
			system: sys,
			units,
			totalKw: Math.round(units * sys.unitKw),
			totalNetKwh: Math.round(units * sys.unitNetKwh),
			totalAreaM2: Number((units * sys.padW * sys.padD * 1.15).toFixed(1)),
			totalWeightTons: Number(((units * sys.weightKg) / 1000).toFixed(1)),
		});
	}

	// Fallback if user combined ultra-strict conflicting filters (e.g. MV + DC-PV)
	if (matched.length === 0) {
		const mvSys =
			AUDITED_SYSTEMS.find((s) => s.tier === "mv") || AUDITED_SYSTEMS[0];
		const ciSys =
			AUDITED_SYSTEMS.find((s) => s.id === "goodwe-etr-bat") ||
			AUDITED_SYSTEMS[0];
		const fallbackSys = isMvScale ? mvSys : ciSys;
		const units = Math.max(1, Math.ceil(recNetKwh / fallbackSys.unitNetKwh));
		matched.push({
			system: fallbackSys,
			units,
			totalKw: units * fallbackSys.unitKw,
			totalNetKwh: Math.round(units * fallbackSys.unitNetKwh),
			totalAreaM2: Number(
				(units * fallbackSys.padW * fallbackSys.padD * 1.15).toFixed(1),
			),
			totalWeightTons: Number(
				((units * fallbackSys.weightKg) / 1000).toFixed(1),
			),
		});
	}

	// Sort matched options cleanly by closest capacity match
	matched.sort(
		(a, b) =>
			Math.abs(a.totalNetKwh - recNetKwh) - Math.abs(b.totalNetKwh - recNetKwh),
	);

	return {
		limitKw,
		shaveKw: rawShaveKw,
		recPowerKw,
		recNetKwh,
		trafoBeforePct,
		trafoAfterPct,
		fullLoadHoursEst,
		verdict,
		matched,
		disqualified,
		primaryMatch: matched[0],
		series,
	};
}
