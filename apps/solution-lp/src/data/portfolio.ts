import { Lang } from "./systems";

export type BrandKey = "all" | "GoodWe" | "SAJ" | "Pylontech";
export type SubsystemRole =
	"all" | "all-in-one" | "inverters" | "batteries" | "transfer" | "ems-ev";

export interface PortfolioFamily {
	id: string;
	brand: "GoodWe" | "SAJ" | "Pylontech";
	brandLabel?: string;
	chipLabel?: string;
	role: Exclude<SubsystemRole, "all">;
	featuredDefault: boolean;
	img: string;
	fieldImg: string;
	skuCountLabel: { de: string; en: string };
	name: { de: string; en: string };
	roleBadge: { de: string; en: string };
	powerOrCap: { de: string; en: string };
	gridStatus: { de: string; en: string };
	models: string[];
	voltageAndCooling: { de: string; en: string };
	pairingChain: { de: string; en: string };
	engineeringNote: { de: string; en: string };
}

export interface EngineeringMatrixTable {
	id: string;
	tabLabel: { de: string; en: string };
	title: { de: string; en: string };
	subtitle: { de: string; en: string };
	columns: { de: string[]; en: string[] };
	rows: { de: string[][]; en: string[][] };
	footnote: { de: string; en: string };
}

export const PORTFOLIO_FAMILIES: PortfolioFamily[] = [
	// ================= GOODWE (12 SYSTEM FAMILIES — 55 ACTIVE SKUS + 20-FT BLOCK) =================
	{
		id: "gw-esa-261",
		brand: "GoodWe",
		chipLabel: "ESA 125/261 kWh",
		role: "all-in-one",
		featuredDefault: true,
		img: "assets/hardware/gw-esa-261.png",
		fieldImg: "assets/real/cabinet-architecture-de.webp",
		skuCountLabel: {
			de: "Komplettschrank | bis 8-15x Cluster",
			en: "All-in-One | up to 8-15x Cluster",
		},
		name: {
			de: "ESA 125/261 Flüssigkühl-Komplettspeicher",
			en: "ESA 125/261 Liquid-Cooled C&I All-in-One",
		},
		roleBadge: { de: "C&I LFP Komplettsystem", en: "C&I LFP All-in-One" },
		powerOrCap: {
			de: "125 kW / 261,25 kWh (bis 2,09 MWh+)",
			en: "125 kW / 261.25 kWh (up to 2.09 MWh+)",
		},
		gridStatus: {
			de: "VDE 4105 + SGS VDE 4110/4120/4130 PDF",
			en: "VDE 4105 + SGS VDE 4110/4120/4130 PDF",
		},
		models: ["GW125/261-ESA-LCN-G10"],
		voltageAndCooling: {
			de: "Pack-Flüssigkühlung | IP54 | 1,47 m² Stellfläche | 2.580 kg",
			en: "Pack liquid cooling | IP54 | 1.47 m² footprint | 2,580 kg",
		},
		pairingChain: {
			de: "Bis 8x (2,09 MWh) bzw. 15x mit SEC3000C, GM330 Wandlerzähler & optionalem STS",
			en: "Up to 8x (2.09 MWh) or 15x with SEC3000C parallel EMS and GM330 CT meter",
		},
		engineeringNote: {
			de: "Vollständige Drittzertifikate nach VDE-AR-N 4105 (A3 50677141 0001) und VDE-AR-N 4110/4120/4130 (250008RECO10-CER) inkl. ZEREZ-Eintrag hinterlegt. 137,5 kVA Maximalscheinleistung beachten (> 135 kW Schwelle).",
			en: "Complete third-party VDE-AR-N 4105 and SGS VDE-AR-N 4110/4120/4130 unit certificates hosted with active ZEREZ listing. Note 137.5 kVA max apparent power crosses Germany's 135 kW VDE 4110 threshold.",
		},
	},
	{
		id: "gw-etr-g10",
		brand: "GoodWe",
		chipLabel: "ETR 80-125K (1000 V)",
		role: "inverters",
		featuredDefault: true,
		img: "assets/hardware/gw-etr-125.png",
		fieldImg: "assets/field/eu-hyundai-commercial-rooftop-648kwp.jpg",
		skuCountLabel: {
			de: "6 Leistungsstufen (80-125 kW)",
			en: "6 Power Ratings (80-125 kW)",
		},
		name: {
			de: "ETR-G10 1000-V-Gewerbe-Hybridwechselrichter",
			en: "ETR-G10 1000 V C&I Hybrid Inverters",
		},
		roleBadge: {
			de: "C&I Hybrid-WR (10 MPPT)",
			en: "C&I Hybrid PCS (10 MPPT)",
		},
		powerOrCap: {
			de: "80 - 125 kW AC (inkl. 99,99 & 124,99 kVA)",
			en: "80 - 125 kW AC (incl. 99.99 & 124.99 kVA)",
		},
		gridStatus: {
			de: "VDE 4105/03.26 PDF + ZEREZ 4110 PTCER",
			en: "VDE 4105/03.26 PDF + ZEREZ 4110 PTCER",
		},
		models: [
			"GW80K-ETR-G10",
			"GW99.99K-ETR-G10",
			"GW100K-ETR-G10",
			"GW110K-ETR-G10",
			"GW124.99K-ETR-G10",
			"GW125K-ETR-G10",
		],
		voltageAndCooling: {
			de: "700-1.000 V HV-Batteriebus | bis 1.100 V / 250 kW PV | IP66",
			en: "700-1,000 V HV battery bus | up to 1,100 V / 250 kW PV | IP66",
		},
		pairingChain: {
			de: "Kombination mit GW261.2-BAT-LCD-G10, GW125K-STS-G10 (< 10 ms) & SEC3000C",
			en: "Pairs with GW261.2-BAT-LCD-G10 cabinets, GW125K-STS-G10 (< 10 ms) & SEC3000C",
		},
		engineeringNote: {
			de: "GW124.99K-ETR-G10 bleibt als Einzelgerät unter der deutschen 135-kW-Schwelle (GW125K mit 137,5 kVA liegt darüber). Bei ETR 80-124,99K mit BAT-LCD 261,2 muss PV-Voc > 813 V ausgelegt werden; ZEREZ-PTCER gültig bis 10.08.2028.",
			en: "GW124.99K-ETR-G10 stays below Germany's 135 kW LV cutoff as a single unit (unlike 137.5 kVA on GW125K). Pairing ETR 80-124.99K with BAT-LCD 261.2 requires PV string Voc > 813 V; ZEREZ 4110 PTCER valid until 10 Aug 2028.",
		},
	},
	{
		id: "gw-et-ci",
		brand: "GoodWe",
		chipLabel: "ET 50-100K Hybrid",
		role: "inverters",
		featuredDefault: true,
		img: "assets/hardware/gw-et-100.png",
		fieldImg: "assets/field/li-goodwe-battery-install.jpg",
		skuCountLabel: {
			de: "5 Leistungsstufen (50-100 kW)",
			en: "5 Power Ratings (50-100 kW)",
		},
		name: {
			de: "ET-10 & ET-G10 Gewerbe-Hybridwechselrichter",
			en: "ET-10 & ET-G10 Commercial Hybrid Inverters",
		},
		roleBadge: {
			de: "C&I Hybrid-WR (4-8 MPPT)",
			en: "C&I Hybrid PCS (4-8 MPPT)",
		},
		powerOrCap: {
			de: "50 / 75 / 80 / 99,99 / 100 kW AC",
			en: "50 / 75 / 80 / 99.99 / 100 kW AC",
		},
		gridStatus: {
			de: "VDE 4105 + VDE 4110/4120 PDFs hinterlegt",
			en: "Full VDE 4105 + VDE 4110/4120 PDFs hosted",
		},
		models: [
			"GW50K-ET-10",
			"GW75K-ET-G10",
			"GW80K-ET-G10",
			"GW99.99K-ET-G10",
			"GW100K-ET-G10",
		],
		voltageAndCooling: {
			de: "200-800 V (ET-10) bzw. 300-800 V (ET-G10) Batteriebus | IP66",
			en: "200-800 V (ET-10) / 300-800 V (ET-G10) HV battery bus | IP66",
		},
		pairingChain: {
			de: "ET 50K mit Lynx C / BAT-AC; ET 75-100K mit BAT-AC, BAT-LC 208,9 & GW125K-STS-G10",
			en: "ET 50K pairs with Lynx C / BAT-AC; ET 75-100K pairs with BAT-AC, BAT-LC 208.9 & GW125K-STS",
		},
		engineeringNote: {
			de: "Durchgängig hinterlegte VDE-AR-N-4105- und VDE-AR-N-4110/4120-Einheitenzertifikate; GW99.99K-ET-G10 hält die deutsche 100-kW-Direktvermarktungs- und 135-kW-Schwelle exakt ein.",
			en: "Backed by complete hosted third-party VDE-AR-N 4105 and VDE-AR-N 4110/4120 unit certificates; GW99.99K-ET-G10 cleanly respects Germany's 100 kW and 135 kW grid thresholds.",
		},
	},
	{
		id: "gw-ht-string",
		brand: "GoodWe",
		chipLabel: "HT 100-120K String",
		role: "inverters",
		featuredDefault: false,
		img: "assets/hardware/gw-ht-100-120.webp",
		fieldImg: "assets/field/eu-hyundai-commercial-rooftop-648kwp.jpg",
		skuCountLabel: {
			de: "2 Großdach-Modelle (100-120 kW)",
			en: "2 Commercial Roof Models (100-120 kW)",
		},
		name: {
			de: "HT 1100-V-Gewerbe-Stringwechselrichter",
			en: "HT 1100 V Commercial String PV Inverters",
		},
		roleBadge: {
			de: "PV-Stringwechselrichter (10-12 MPPT)",
			en: "String PV Inverter (10-12 MPPT)",
		},
		powerOrCap: {
			de: "100 kW & 120 kW AC (1.100 V DC)",
			en: "100 kW & 120 kW AC (1,100 V DC)",
		},
		gridStatus: {
			de: "VDE 4110 PDF hinterlegt + ZEREZ 4105 aktiv",
			en: "VDE 4110 PDF hosted + ZEREZ 4105 active",
		},
		models: ["GW100K-HT", "GW120K-HT"],
		voltageAndCooling: {
			de: "180-1.000 V MPPT-Fenster | IP66 | Anti-PID & String-Diagnose",
			en: "180-1,000 V MPPT range | IP66 | Anti-PID & string diagnostics",
		},
		pairingChain: {
			de: "AC-Kopplung mit GoodWe ESA 125/261 oder Pylontech L260-OMNI über SEC3000C",
			en: "AC-coupled commercial rooftops paired with GoodWe ESA 261 or Pylontech L260 clusters",
		},
		engineeringNote: {
			de: "Ausgelegt für große Industrie- und Logistikdächer ab 100 kWp; VDE-AR-N 4110 Zertifikat hinterlegt (ZEREZ-Nachfolgezertifikat gültig bis 16.08.2029) sowie aktiver ZEREZ-4105-Eintrag.",
			en: "Engineered for large industrial rooftops and AC-coupled PV + BESS parks; hosts VDE-AR-N 4110 unit certificate (ZEREZ validity to 16 Aug 2029) alongside active ZEREZ 4105 registration.",
		},
	},
	{
		id: "gw-bat-lcd",
		brand: "GoodWe",
		chipLabel: "BAT-LC/LCD 209-261 kWh",
		role: "batteries",
		featuredDefault: true,
		img: "assets/hardware/gw-bat-lcd.png",
		fieldImg: "assets/field/li-goodwe-mv-skid-field.jpg",
		skuCountLabel: {
			de: "3 Schrankmodelle (208,9-261,2 kWh)",
			en: "3 Cabinet SKUs (208.9-261.2 kWh)",
		},
		name: {
			de: "BAT-LC & BAT-LCD Flüssigkühl-Batterieschränke",
			en: "BAT-LC & BAT-LCD Liquid-Cooled C&I Cabinets",
		},
		roleBadge: {
			de: "Außen-LFP-Schrank (IP55)",
			en: "Outdoor Liquid LFP (IP55)",
		},
		powerOrCap: {
			de: "208,9 - 261,2 kWh (bis 4x = 1.044,8 kWh)",
			en: "208.9 - 261.2 kWh (up to 4x = 1,044.8 kWh)",
		},
		gridStatus: {
			de: "EU-DoC 2023/1542 | Kopplung an ET / ETR",
			en: "EU DoC 2023/1542 | Pairs with ET / ETR",
		},
		models: [
			"GW208.9-BAT-LC-G10",
			"GW208.9-BAT-LCD-G10",
			"GW261.2-BAT-LCD-G10",
		],
		voltageAndCooling: {
			de: "Flüssigkühlung | ≤ 60-65 dB | Aerosol- & Mehrstufen-Brandschutz",
			en: "Liquid thermal loop | ≤ 60-65 dB | Multi-stage aerosol suppression",
		},
		pairingChain: {
			de: "BAT-LC 208,9 für ET 75-100K; BAT-LCD 208,9 / 261,2 für ETR 80-125K Hybrid-Systeme",
			en: "BAT-LC 208.9 for ET 75-100K; BAT-LCD 208.9 / 261.2 for ETR 80-125K hybrid systems",
		},
		engineeringNote: {
			de: "DC-gekoppelte Außenschränke für geräuschsensible Gewerbestandorte; Netzzertifizierung erfolgt über den gekoppelten GoodWe ET-G10 oder ETR-G10 Wechselrichter.",
			en: "DC-coupled outdoor liquid-cooled cabinets for low-noise commercial sites; grid-code compliance is anchored through the paired GoodWe ET-G10 or ETR-G10 hybrid PCS.",
		},
	},
	{
		id: "gw-bat-ac",
		brand: "GoodWe",
		chipLabel: "BAT-AC 61-113 kWh",
		role: "batteries",
		featuredDefault: false,
		img: "assets/hardware/gw-bat-ac.png",
		fieldImg: "assets/real/munich-open-liquid-cabinet.webp",
		skuCountLabel: {
			de: "2 Außenmodelle (61,4 & 112,6 kWh)",
			en: "2 Outdoor SKUs (61.4 & 112.6 kWh)",
		},
		name: {
			de: "BAT-AC Luftgekühlte Außen-Batterieschränke",
			en: "BAT-AC Air-Cooled Outdoor LFP Cabinets",
		},
		roleBadge: {
			de: "Außen-LFP-Schrank (VDE 2510-50)",
			en: "Outdoor Air LFP (VDE 2510-50)",
		},
		powerOrCap: {
			de: "61,4 & 112,6 kWh (bis 4x = 450,4 kWh)",
			en: "61.4 & 112.6 kWh (up to 4x = 450.4 kWh)",
		},
		gridStatus: {
			de: "VDE-AR-E 2510-50 + IEC 62619/63056 PDF",
			en: "VDE-AR-E 2510-50 + IEC 62619/63056 PDF",
		},
		models: ["GW61.4-BAT-AC-G10", "GW112.6-BAT-AC-G10"],
		voltageAndCooling: {
			de: "Industrie-Luftkühlung | IP55 | 200-800 V HV-Systembus",
			en: "Industrial air cooling | IP55 | 200-800 V HV DC bus",
		},
		pairingChain: {
			de: "Freigegeben für GoodWe GW50K-ET-10 sowie ET-G10 (75-100 kW)",
			en: "Approved with GoodWe GW50K-ET-10 and ET-G10 (75-100 kW) hybrid inverters",
		},
		engineeringNote: {
			de: "Komplettes Drittprüfpaket hinterlegt: VDE-AR-E 2510-50 (R 50672280 0001), IEC 62619, IEC 63056, IEC 62040 und UN 38.3 für reibungslose Gewerbeabnahmen in Deutschland.",
			en: "Full third-party safety dossier hosted including VDE-AR-E 2510-50 (R 50672280 0001), IEC 62619, IEC 63056, IEC 62040, and UN 38.3 for German commercial inspections.",
		},
	},
	{
		id: "gw-lynx-c",
		brand: "GoodWe",
		chipLabel: "Lynx C 101-157 kWh",
		role: "batteries",
		featuredDefault: false,
		img: "assets/hardware/gw-lynx-c.png",
		fieldImg: "assets/field/li-goodwe-et-concrete-wall.jpg",
		skuCountLabel: {
			de: "3 Innenraum-Racks (101-156 kWh)",
			en: "3 Plant-Room Racks (101-156 kWh)",
		},
		name: {
			de: "Lynx C Technikraum-Hochvolt-Batterieracks",
			en: "Lynx C Indoor Plant-Room HV LFP Racks",
		},
		roleBadge: {
			de: "Innenraum-HV-Rack (IP21)",
			en: "Indoor Plant-Room Rack (IP21)",
		},
		powerOrCap: {
			de: "101,38 / 138,24 / 156,67 kWh (bis 3x = 468 kWh)",
			en: "101.38 / 138.24 / 156.67 kWh (up to 3x = 468 kWh)",
		},
		gridStatus: {
			de: "IEC 62619 / 63056 + GW50K-ET-10 VDE 4105/4110",
			en: "IEC 62619 / 63056 + GW50K-ET-10 VDE 4105/4110",
		},
		models: ["LX C101-10", "LX C138-10", "LX C156-10"],
		voltageAndCooling: {
			de: "IP21 trockener Elektroraum | 42,2-65,3 kW Lade-/Entladeleistung",
			en: "IP21 dry electrical room | 42.2-65.3 kW nominal charge/discharge",
		},
		pairingChain: {
			de: "Direkte Kopplung mit GoodWe GW50K-ET-10 (bis zu 3 Racks parallel = 468 kWh)",
			en: "Direct pairing with GoodWe GW50K-ET-10 (up to 3 racks in parallel = 468 kWh)",
		},
		engineeringNote: {
			de: "Für Bestandsgebäude ohne Außenstellfläche: modulare Einbringung in trockene Elektroräume (IP21 beachten). IEC 62619/63056/62040 und EU-DoC hinterlegt.",
			en: "Designed for retrofit buildings without outdoor plinth space: modular rack assembly for dry electrical rooms (strictly IP21 indoor). IEC 62619/63056/62040 and EU DoC hosted.",
		},
	},
	{
		id: "gw-esa-g20",
		brand: "GoodWe",
		chipLabel: "ESA G20 5-30K + BAT-D",
		role: "all-in-one",
		featuredDefault: false,
		img: "assets/hardware/gw-esa-tower.png",
		fieldImg: "assets/field/li-goodwe-battery-install.jpg",
		skuCountLabel: {
			de: "17+ SKUs (ETA-G20 + BAT-D Stapel)",
			en: "17+ SKUs (ETA-G20 + BAT-D Stack)",
		},
		name: {
			de: "ESA G20 Dreiphasen-Stapelsystem (inkl. 29,999 kVA)",
			en: "ESA G20 Three-Phase Modular Stack (incl. 29.999 kVA)",
		},
		roleBadge: {
			de: "Kleingewerbe & Filialen (IP66)",
			en: "Light C&I Modular Stack (IP66)",
		},
		powerOrCap: {
			de: "5 - 30 kW AC / 5,12 - 108 kWh LFP",
			en: "5 - 30 kW AC / 5.12 - 108 kWh LFP",
		},
		gridStatus: {
			de: "VDE 4105 PDF | 29,999 kVA spart zNAS & Wandler",
			en: "VDE 4105 PDF | 29.999 kVA avoids zNAS & CT",
		},
		models: [
			"GW5K..GW25K-ETA-G20",
			"GW29.999K-ETA-G20",
			"GW30K-ETA-G20",
			"GW5.1 / 6.0 / 8.3 / 9.0-BAT-D-G20/G21",
		],
		voltageAndCooling: {
			de: "700-950 V HV-Batteriebus | 4 MPPT (200 % DC-PV) | IP66 Außen/Innen",
			en: "700-950 V HV battery bus | 4 MPPT (200% DC PV) | IP66 indoor/outdoor",
		},
		pairingChain: {
			de: "Kombination mit GW30K-STS-G10 oder GW60K-STS-G10 (≤ 4 ms) & EzManager3000",
			en: "Pairs with GW30K-STS-G10 or GW60K-STS-G10 (≤ 4 ms) and EzManager3000",
		},
		engineeringNote: {
			de: "GW29.999K-ETA-G20 bleibt exakt ≤ 30 kVA / 43,5 A und vermeidet in Deutschland externen zNAS sowie Wandlerschrank. Hinweis: Einphasige EHA-G20 (3-10 kW) nur für EWR-Märkte außerhalb DE.",
			en: "GW29.999K-ETA-G20 stays at ≤ 30 kVA / 43.5 A to avoid external German zNAS and CT-cabinet upgrades. Single-phase EHA-G20 (3-10 kW) units are reserved for non-DE EEA markets.",
		},
	},
	{
		id: "gw-sts-g10",
		brand: "GoodWe",
		chipLabel: "STS-G10 30 / 60 / 125K",
		role: "transfer",
		featuredDefault: true,
		img: "assets/hardware/gw-sts-125.png",
		fieldImg: "assets/videos/v3-de-imsys-metering-poster.jpg",
		skuCountLabel: {
			de: "3 Umschaltboxen (30 / 60 / 125 kW)",
			en: "3 Static Transfer SKUs (30 / 60 / 125 kW)",
		},
		name: {
			de: "STS-G10 Statische 4-Pol-Ersatzstromboxen",
			en: "STS-G10 4-Pole Static Transfer Cabinets",
		},
		roleBadge: {
			de: "USV-Inselumschaltung (≤ 4-10 ms)",
			en: "Solid-State STS (≤ 4-10 ms)",
		},
		powerOrCap: {
			de: "30 kW / 60 kW Bypass / 125 kW (210 A)",
			en: "30 kW / 60 kW Bypass / 125 kW (210 A)",
		},
		gridStatus: {
			de: "Allpolige Trennung (3L/N/PE) | TÜV CE LVD",
			en: "4-Pole Isolation (3L/N/PE) | TÜV CE LVD",
		},
		models: ["GW30K-STS-G10", "GW60K-STS-G10", "GW125K-STS-G10"],
		voltageAndCooling: {
			de: "≤ 4 ms (30K/60K) bzw. < 10 ms (125K) elektronische Halbleiterumschaltung | IP54",
			en: "≤ 4 ms (30K/60K) and < 10 ms (125K) solid-state static transfer | IP54",
		},
		pairingChain: {
			de: "30K/60K für ETA-G20 (≤ 30 kW WR-Port!); 125K für ET-G10 (80-100K) & ETR-G10",
			en: "30K/60K for single ETA-G20 (30 kW inv-port cap!); 125K for ET-G10 & ETR-G10",
		},
		engineeringNote: {
			de: "Wichtige Auslegungsgrenze am GW60K-STS-G10: 60 kW / 100 A gelten für den Netz-Bypass, der Wechselrichter-Port ist zwingend auf 30 kW / 63 A begrenzt. Für GW50K-ET-10 wird projektbezogen die STS200-80-10 abgestimmt.",
			en: "Critical engineering boundary on GW60K-STS-G10: 60 kW / 100 A applies to grid bypass while the inverter port is strictly capped at 30 kW / 63 A. GW50K-ET-10 projects coordinate companion STS200-80-10.",
		},
	},
	{
		id: "gw-ems-meters",
		brand: "GoodWe",
		chipLabel: "SEC3000C / EzMgr / GM330",
		role: "ems-ev",
		featuredDefault: false,
		img: "assets/hardware/gw-sec3000c.png",
		fieldImg: "assets/raw/linker-desk-vde-binder-bench.webp",
		skuCountLabel: {
			de: "4 Steuer- & Mess-SKUs",
			en: "4 Control & Metering SKUs",
		},
		name: {
			de: "SEC3000C, EzManager3000 & GM330 / GMK330",
			en: "SEC3000C, EzManager3000 & GM330 / GMK330",
		},
		roleBadge: {
			de: "C&I Parallel-EMS & Wandlerzähler",
			en: "C&I Parallel EMS & CT Meters",
		},
		powerOrCap: {
			de: "< 100 ms RS485-Regelung & § 14a-Kopplung",
			en: "< 100 ms RS485 Loop & § 14a Interface",
		},
		gridStatus: {
			de: "Zweizonen-Messkonzept & Nulleinspeisung",
			en: "Two-Zone § 14a & Export Capping Ready",
		},
		models: ["SEC3000C", "EzManager3000", "GM330", "GMK330"],
		voltageAndCooling: {
			de: "RS485 / Modbus-TCP / Rundsteuer- & Steuerbox-Eingänge | Hutschiene / Wandgehäuse",
			en: "RS485 / Modbus-TCP / DSO ripple & dimming dry contacts | DIN & wall mount",
		},
		pairingChain: {
			de: "Koordiniert Multischrank-Verbünde aus ESA 261, ET, ETR und HT am Netzverknüpfungspunkt",
			en: "Coordinates multi-unit GoodWe ESA 261, ET, ETR, and HT arrays at the PCC",
		},
		engineeringNote: {
			de: "Zwingende Systembasis für zertifizierte Einspeisebegrenzung nach § 2 Abs. 4 NELEV, RLM-Lastspitzenkappung und saubere § 14a-Trennung ohne PV-Abregelung.",
			en: "Core control backbone for NELEV § 2(4) export capping, sub-100 ms RLM peak shaving, and clean EnWG § 14a two-zone decoupling without curtailing rooftop PV.",
		},
	},
	{
		id: "gw-hca-ev",
		brand: "GoodWe",
		chipLabel: "HCA 7-22 kW Wallbox",
		role: "ems-ev",
		featuredDefault: false,
		img: "assets/hardware/gw-hca-wallbox.webp",
		fieldImg: "assets/field/de-eibelstadt-hpc-fastcharger.jpg",
		skuCountLabel: {
			de: "3 AC-Lademodelle (7 / 11 / 22 kW)",
			en: "3 AC Charger SKUs (7 / 11 / 22 kW)",
		},
		name: {
			de: "HCA G2 Gewerbe- & Mitarbeiter-Wallboxen",
			en: "HCA G2 Commercial & Fleet AC Wallboxes",
		},
		roleBadge: { de: "AC-Ladelösung (7-22 kW)", en: "PV-Surplus AC Chargers" },
		powerOrCap: {
			de: "7 kW (1P) | 11 kW (3P) | 22 kW (3P)",
			en: "7 kW (1P) | 11 kW (3P) | 22 kW (3P)",
		},
		gridStatus: {
			de: "PV-Überschussladung & § 14a-steuerbar",
			en: "PV-Surplus Integration & § 14a Steerable",
		},
		models: ["GW7K-HCA-20", "GW11K-HCA-20", "GW22K-HCA-20"],
		voltageAndCooling: {
			de: "IP66 Außen/Innen | Typ-2-Anschluss | Direkte SEMS- & EzManager-Einbindung",
			en: "IP66 indoor/outdoor | Type-2 connector | Native SEMS & EzManager control",
		},
		pairingChain: {
			de: "Systemintegration mit GoodWe ESA G20, ET-10/G10 und EzManager3000",
			en: "Direct ecosystem integration with GoodWe ESA G20, ET hybrids, and EzManager3000",
		},
		engineeringNote: {
			de: "Ergänzt gewerbliche PV- und Speicherprojekte um lastgeregelte Mitarbeiter- und Fuhrpark-AC-Ladepunkte unter demselben Energiemanagement.",
			en: "Extends commercial PV and storage deployments with load-managed workplace and fleet AC charging under one unified EMS.",
		},
	},
	{
		id: "gw-utility-20ft",
		brand: "GoodWe",
		chipLabel: "GoodWe 20-ft MWh Block",
		role: "all-in-one",
		featuredDefault: false,
		img: "assets/hardware/gw-utility-20ft-container.webp",
		fieldImg: "assets/field/li-goodwe-mv-skid-field.jpg",
		skuCountLabel: {
			de: "Projektauslegung (1 - 5 MWh+)",
			en: "Project-Engineered (1 - 5 MWh+)",
		},
		name: {
			de: "GoodWe 20-Fuß-Großspeicherblöcke (MS-Klasse)",
			en: "GoodWe 20-ft Containerized Utility BESS",
		},
		roleBadge: {
			de: "MWh-Container & 10/20-kV-Skid",
			en: "MWh Container & MV Skid",
		},
		powerOrCap: {
			de: "Ab 1 MW / 2-5 MWh+ (10 / 20 kV MS)",
			en: "1 MW / 2-5 MWh+ (10 / 20 kV MV)",
		},
		gridStatus: {
			de: "VDE-AR-N 4110 (E.15) Projektdossier",
			en: "VDE-AR-N 4110 (E.15) Project Dossier",
		},
		models: ["GoodWe 20-ft Utility BESS Block", "MV PCS & Transformer Skid"],
		voltageAndCooling: {
			de: "Redundante Flüssigkühlung | Mehrstufen-Brandschutz | 20-ft ISO-Container",
			en: "Redundant liquid chillers | Multi-stage fire protection | 20-ft ISO enclosure",
		},
		pairingChain: {
			de: "Projektbezogene Auslegung inkl. 10/20-kV-Kompaktstation, Schutzrelais & Netzmodell",
			en: "Project-engineered with matched 10/20 kV transformer station and protection relays",
		},
		engineeringNote: {
			de: "Für Industrieparks, große Freiflächen-PV und Verteilnetz-Engpässe ab 1 MWh; Auslegung erfolgt individuell über unser Applikations-Engineering in Barleben.",
			en: "Engineered individually by our Barleben desk for industrial parks, solar parks, and MV grid bottlenecks from 1 MWh upward.",
		},
	},

	// ================= SAJ (7 SYSTEM FAMILIES — 34 ACTIVE SKUS) =================
	{
		id: "saj-chs2",
		brand: "SAJ",
		chipLabel: "CHS2 29.9 / 30 / 50K",
		role: "all-in-one",
		featuredDefault: true,
		img: "assets/hardware/saj-chs2.png",
		fieldImg: "assets/field/saj-chs2-eu-wall.webp",
		skuCountLabel: {
			de: "3 Leistungsmodelle (29,9 / 30 / 50 kW)",
			en: "3 Hybrid SKUs (29.9 / 30 / 50 kW)",
		},
		name: {
			de: "CHS2 C&I-Hybrid-Komplettsystem (inkl. 29,999 kVA)",
			en: "CHS2 Commercial Hybrid All-in-One (incl. 29.999 kVA)",
		},
		roleBadge: { de: "DC-PV Hybrid All-in-One", en: "DC-PV Hybrid All-in-One" },
		powerOrCap: {
			de: "29,999 - 50 kW AC (bis 10x = 500 kW)",
			en: "29.999 - 50 kW AC (up to 10x = 500 kW)",
		},
		gridStatus: {
			de: "VDE 4105 PDF hinterlegt + ZEREZ 4110 aktiv",
			en: "VDE 4105 PDF hosted + ZEREZ 4110 active",
		},
		models: ["CHS2-29.9K-T4-X", "CHS2-30K-T4-X", "CHS2-50K-T6-X"],
		voltageAndCooling: {
			de: "4-6 integrierte PV-MPPT (200 % DC) | 20 ms Backup integriert | ≤ 65 dB",
			en: "4-6 integrated PV MPPTs (200% DC) | Built-in 20 ms backup | ≤ 65 dB",
		},
		pairingChain: {
			de: "Kombination mit CB2-57.3..100.3-HV5 Batterieschrank & eManager-C1 Pro (2-10x Parallel)",
			en: "Pairs with CB2-57.3..100.3-HV5 battery enclosure and eManager-C1 Pro (2-10x parallel)",
		},
		engineeringNote: {
			de: "CHS2-29.9K-T4-X bleibt exakt ≤ 30 kVA / 43,3 A (kein externer zNAS oder Wandlerschrank in DE nötig). VDE 4105 PDF hinterlegt; VDE 4110 im ZEREZ aktiv bis 06.11.2030 (968/GI 2291.01/25).",
			en: "CHS2-29.9K-T4-X stays at ≤ 30 kVA / 43.3 A (avoiding external zNAS and CT metering in Germany). VDE 4105 PDF hosted; VDE 4110 active in ZEREZ until 6 Nov 2030 (968/GI 2291.01/25).",
		},
	},
	{
		id: "saj-cb2",
		brand: "SAJ",
		chipLabel: "CB2 57.3-100.3 kWh",
		role: "batteries",
		featuredDefault: true,
		img: "assets/hardware/saj-cb2-cabinet.webp",
		fieldImg: "assets/field/be-beloaded-carport-ev.webp",
		skuCountLabel: {
			de: "4 Kapazitätsstufen (57,3-100,3 kWh)",
			en: "4 Capacity SKUs (57.3-100.3 kWh)",
		},
		name: {
			de: "CB2-HV5 Gewerbe-Außen-LFP-Batterieschränke",
			en: "CB2-HV5 Outdoor Commercial LFP Cabinets",
		},
		roleBadge: {
			de: "Außen-LFP-Schrank (IP55/IP66)",
			en: "Outdoor C&I LFP (IP55/IP66)",
		},
		powerOrCap: {
			de: "57,3 / 71,6 / 85,9 / 100,3 kWh Brutto",
			en: "57.3 / 71.6 / 85.9 / 100.3 kWh Nominal",
		},
		gridStatus: {
			de: "Hersteller-EU-DoC | Systemeinheit mit CHS2",
			en: "Manufacturer EU DoC | Matched to CHS2",
		},
		models: ["CB2-57.3-HV5", "CB2-71.6-HV5", "CB2-85.9-HV5", "CB2-100.3-HV5"],
		voltageAndCooling: {
			de: "313,6-403,2 V DC | Industrie-Klimagerät | 1,06 m² Stellfläche | 1.035-1.365 kg",
			en: "313.6-403.2 V DC | Industrial HVAC | 1.06 m² pad area | 1,035-1,365 kg",
		},
		pairingChain: {
			de: "Werkseitig abgestimmte Schrankbasis für CHS2-29.9K, CHS2-30K und CHS2-50K",
			en: "Factory-matched outdoor battery cabinet base for CHS2-29.9K, CHS2-30K, and CHS2-50K",
		},
		engineeringNote: {
			de: "Feingranulare 14,3-kWh-Abstufung von 57,3 bis 100,3 kWh pro Schrank erlaubt exakte Netto-AC-Anpassung an Handwerks-, Hotel-, Agrar- und Gewerbebetriebe.",
			en: "Fine 14.3 kWh modular steps from 57.3 to 100.3 kWh per cabinet enable right-sized Net-AC configurations for workshops, hotels, farms, and commercial buildings.",
		},
	},
	{
		id: "saj-h2-t3",
		brand: "SAJ",
		chipLabel: "H2 10-30K-DE Hybrid",
		role: "inverters",
		featuredDefault: true,
		img: "assets/hardware/saj-h2-t3.png",
		fieldImg: "assets/field/saj-stakk-se-site2.jpg",
		skuCountLabel: {
			de: "6 Modelle (10-30 kW inkl. 30K-DE)",
			en: "6 Hybrid SKUs (10-30 kW incl. 30K-DE)",
		},
		name: {
			de: "H2-T3 Dreiphasen-Hybridwechselrichter (bis 30 kW)",
			en: "H2-T3 Three-Phase Hybrid Inverters (up to 30 kW)",
		},
		roleBadge: {
			de: "3-Phasen Hybrid-WR (IP65)",
			en: "3-Phase Hybrid Inverter (IP65)",
		},
		powerOrCap: {
			de: "10 / 12 / 15 / 20 / 25 / 30 kW (DE-Edition)",
			en: "10 / 12 / 15 / 20 / 25 / 30 kW (DE Edition)",
		},
		gridStatus: {
			de: "Im ZEREZ aktiv (VDE 4105) + EU-DoC PDF",
			en: "Active in ZEREZ (VDE 4105) + EU DoC PDF",
		},
		models: [
			"H2-10K-T3",
			"H2-12K-T3",
			"H2-15K-T3",
			"H2-20K-T3",
			"H2-25K-T3",
			"H2-30K-T3-DE",
		],
		voltageAndCooling: {
			de: "180-800 V HV-Batteriebus | 100 % dreiphasige Schieflastfähigkeit | IP65",
			en: "180-800 V HV battery bus | 100% three-phase unbalanced output | IP65",
		},
		pairingChain: {
			de: "Kombination mit SAJ B2-5.0..25.0-HV1 Türmen, ATS1-T63-A, eManager & DTSU666",
			en: "Pairs with SAJ B2-5.0..25.0-HV1 stacks, ATS1-T63-A transfer box, eManager & DTSU666",
		},
		engineeringNote: {
			de: "Spezielle H2-30K-T3-DE Ausführung für den deutschen 30-kW-Gewerbemarkt; aktiver ZEREZ-Eintrag (A3 50617818) für VDE-AR-N 4105.",
			en: "Includes dedicated H2-30K-T3-DE German 30 kW commercial model with active ZEREZ registration (A3 50617818) under VDE-AR-N 4105.",
		},
	},
	{
		id: "saj-b2-hv1",
		brand: "SAJ",
		chipLabel: "B2 / BU2 5-25 kWh HV",
		role: "batteries",
		featuredDefault: false,
		img: "assets/hardware/saj-b2-15.png",
		fieldImg: "assets/real/saj-outdoor-site.webp",
		skuCountLabel: {
			de: "7 Modul- & Turm-SKUs (5-25 kWh)",
			en: "7 Tower & Module SKUs (5-25 kWh)",
		},
		name: {
			de: "B2-HV1 & BU2 + BC2 Hochvolt-LFP-Speichertürme",
			en: "B2-HV1 & BU2 + BC2 Modular HV LFP Towers",
		},
		roleBadge: {
			de: "Modularer HV-Turm (IP65)",
			en: "Modular HV LFP Stack (IP65)",
		},
		powerOrCap: {
			de: "5,0 / 10,0 / 15,0 / 20,0 / 25,0 kWh pro Turm",
			en: "5.0 / 10.0 / 15.0 / 20.0 / 25.0 kWh per stack",
		},
		gridStatus: {
			de: "Kabellose Steckmontage | IP65 Außen/Innen",
			en: "Cable-free blind-mate stack | IP65",
		},
		models: [
			"B2-5.0-HV1",
			"B2-10.0-HV1",
			"B2-15.0-HV1",
			"B2-20.0-HV1",
			"B2-25.0-HV1",
			"BU2-5.0-HV1",
			"BC2-HV1",
		],
		voltageAndCooling: {
			de: "Kobaltfreie LFP-Zellen | Naturkonvektion (geräuschlos) | IP65",
			en: "Cobalt-free LFP chemistry | Silent natural convection | IP65",
		},
		pairingChain: {
			de: "Freigegeben für SAJ H2-T3 (10-30 kW) und SAJ HS2-T2-X (5-10 kW) Wechselrichter",
			en: "Certified stack architecture for SAJ H2-T3 (10-30 kW) and SAJ HS2-T2-X (5-10 kW)",
		},
		engineeringNote: {
			de: "Geräuschlose Konvektionskühlung für lärmsensible Büro-, Praxis-, Filial- und Mischgebietsstandorte bis 30 kW Wechselrichterleistung.",
			en: "Zero-fan natural convection cooling suited for noise-sensitive clinics, offices, retail branches, and mixed-use commercial sites up to 30 kW.",
		},
	},
	{
		id: "saj-hs3-hs2",
		brand: "SAJ",
		chipLabel: "HS3 & HS2 5-12K Tower",
		role: "all-in-one",
		featuredDefault: true,
		img: "assets/hardware/saj-hs3.png",
		fieldImg: "assets/trust/linker-trusted-on-commercial-bess.webp",
		skuCountLabel: {
			de: "10 System-SKUs (HS3 & HS2 5-12 kW)",
			en: "10 All-in-One SKUs (HS3 & HS2 5-12 kW)",
		},
		name: {
			de: "HS3 (5-12 kW) & HS2 (5-10 kW) Dreiphasen-Kompletttürme",
			en: "HS3 (5-12 kW) & HS2 (5-10 kW) 3-Phase All-in-One Towers",
		},
		roleBadge: { de: "3-Phasen Komplettturm", en: "3-Phase Integrated Tower" },
		powerOrCap: {
			de: "5 - 12 kW Dreiphasig | 5 - 40 kWh LFP",
			en: "5 - 12 kW Three-Phase | 5 - 40 kWh LFP",
		},
		gridStatus: {
			de: "Im ZEREZ aktiv (VDE 4105) + EU-DoC PDF",
			en: "Active in ZEREZ (VDE 4105) + EU DoC PDF",
		},
		models: ["HS3-5K..12K-T2-W/G-PX", "BU3-5.0-TV2-PRO", "HS2-5K..10K-T2-X"],
		voltageAndCooling: {
			de: "380-500 V DC (HS3) / 180-800 V DC (HS2) | Schlanke Standfläche | IP65",
			en: "380-500 V DC (HS3) / 180-800 V DC (HS2) | Slim tower footprint | IP65",
		},
		pairingChain: {
			de: "Ergänzbar mit SAJ ATS1-T63-A Umschaltbox, eManager und eSolar AIO3",
			en: "Integrates with SAJ ATS1-T63-A transfer switchboard, eManager, and eSolar AIO3",
		},
		engineeringNote: {
			de: "Für EPC-Rahmenprojekte mit verteilten Filialen, Nebengebäuden oder gemischten Objektportfolios unter einheitlicher SAJ-EMS-Plattform.",
			en: "Supports EPC framework rollouts covering distributed retail branches, outbuildings, and multi-site portfolios under one SAJ EMS platform.",
		},
	},
	{
		id: "saj-emanager",
		brand: "SAJ",
		chipLabel: "eManager-C1 Pro / AIO3",
		role: "ems-ev",
		featuredDefault: false,
		img: "assets/hardware/saj-emanager-c1-pro.png",
		fieldImg: "assets/raw/linker-tv-loadcurve-planning.webp",
		skuCountLabel: { de: "3 EMS- & Logger-SKUs", en: "3 EMS & Telemetry SKUs" },
		name: {
			de: "eManager-C1 Pro, eManager & eSolar AIO3",
			en: "eManager-C1 Pro, eManager & eSolar AIO3",
		},
		roleBadge: {
			de: "C&I Parallel-Controller & EMS",
			en: "C&I Parallel EMS & Logger",
		},
		powerOrCap: {
			de: "2-10x CHS2 Kaskade & § 14a-Steuerung",
			en: "2-10x CHS2 Cascade & § 14a Control",
		},
		gridStatus: {
			de: "RS485 / Modbus / VNB-Steuerbox-Schnittstelle",
			en: "RS485 / Modbus / DSO Dimming Interface",
		},
		models: ["eManager-C1 Pro", "eManager", "eSolar AIO3"],
		voltageAndCooling: {
			de: "WLAN / Ethernet / Bluetooth / RS485 | Lokale Spitzenlast- & Einspeiseregelung",
			en: "Wi-Fi / LAN / BLE / RS485 | Local peak-shaving & export-limit closed loop",
		},
		pairingChain: {
			de: "eManager-C1 Pro für 2-10x CHS2 Gewerbekaskaden; eManager & AIO3 für H2 / HS2 / HS3",
			en: "eManager-C1 Pro for 2-10x CHS2 C&I cascades; eManager & AIO3 for H2 / HS2 / HS3",
		},
		engineeringNote: {
			de: "Synchronisiert bis zu zehn CHS2-Schränke (500 kW / 1 MWh) am gemeinsamen Netzverknüpfungspunkt inklusive Lastspitzenkappung und Nulleinspeisung.",
			en: "Synchronizes up to ten parallel CHS2 cabinets (500 kW / 1 MWh) at a shared grid connection point for peak shaving and hard export capping.",
		},
	},
	{
		id: "saj-ats1",
		brand: "SAJ",
		chipLabel: "ATS1-T63-A (63 A)",
		role: "transfer",
		featuredDefault: false,
		img: "assets/hardware/saj-ats1.png",
		fieldImg: "assets/raw/linker-open-schaltschrank-rs485.webp",
		skuCountLabel: { de: "63 A Dreiphasen-ATS", en: "63 A Three-Phase ATS" },
		name: {
			de: "ATS1-T63-A Dreiphasige Ersatzstrom-Umschaltbox",
			en: "ATS1-T63-A Three-Phase Automatic Transfer Box",
		},
		roleBadge: {
			de: "Automatische Netzumschaltung (50 ms)",
			en: "Motor-Driven 3P ATS (50 ms)",
		},
		powerOrCap: {
			de: "63 A dreiphasig (380 / 400 / 415 V)",
			en: "63 A three-phase (380 / 400 / 415 V)",
		},
		gridStatus: {
			de: "EN IEC 61439-1 EU-DoC hinterlegt | IP54",
			en: "EN IEC 61439-1 EU DoC hosted | IP54",
		},
		models: ["ATS1-T63-A"],
		voltageAndCooling: {
			de: "50 ms motorisch-mechanische Umschaltung | 520 x 518 x 142 mm | 15,8 kg",
			en: "50 ms motor-driven mechanical transfer | 520 x 518 x 142 mm | 15.8 kg",
		},
		pairingChain: {
			de: "Abgestimmt auf SAJ H2 (10-30 kW), HS2 (5-10 kW) und HS3 (5-12 kW)",
			en: "Matched transfer switchboard for SAJ H2 (10-30 kW), HS2 (5-10 kW), and HS3 (5-12 kW)",
		},
		engineeringNote: {
			de: "Transparente Abgrenzung: 50 ms motorisch-mechanischer Ersatzstrom-Umschalter (für < 20 ms USV-Anforderungen wählen Sie SAJ CHS2 oder GoodWe STS-G10).",
			en: "Transparent engineering boundary: 50 ms motor-driven mechanical backup switchover (select SAJ CHS2 or GoodWe STS-G10 when < 20 ms UPS transfer is required).",
		},
	},

	// ================= PYLONTECH & SYSTEM METERING (5 SYSTEM FAMILIES) =================
	{
		id: "pyl-l260",
		brand: "Pylontech",
		chipLabel: "OPTIMUS L260-OMNI",
		role: "all-in-one",
		featuredDefault: true,
		img: "assets/hardware/pyl-l260.png",
		fieldImg: "assets/field/pylontech-belgium-eeklo-container-wide.webp",
		skuCountLabel: {
			de: "125 kW / 260 kWh | bis 6x = 1,56 MWh",
			en: "125 kW / 260 kWh | up to 6x = 1.56 MWh",
		},
		name: {
			de: "OPTIMUS L260-OMNI Flüssigkühl-Komplettschrank",
			en: "OPTIMUS L260-OMNI Liquid-Cooled C&I All-in-One",
		},
		roleBadge: {
			de: "Kompakt-C&I-Schrank (1,24 m²)",
			en: "Ultra-Compact C&I BESS (1.24 m²)",
		},
		powerOrCap: {
			de: "125 kW / 260 kWh LFP (bis 750 kW / 1,56 MWh)",
			en: "125 kW / 260 kWh LFP (up to 750 kW / 1.56 MWh)",
		},
		gridStatus: {
			de: "EN 50549 / IEC 62619 | DE-ZEREZ vorab klären",
			en: "EN 50549 / IEC 62619 | Pre-verify DE ZEREZ",
		},
		models: ["OPTIM US L260-OMNI"],
		voltageAndCooling: {
			de: "Voll-Flüssigkühlung | IP55 | 950 x 1.300 mm (1,24 m²) | 2.900 kg",
			en: "Full liquid cooling | IP55 | 950 x 1,300 mm (1.24 m²) | 2,900 kg",
		},
		pairingChain: {
			de: "Bis 6 Schränke parallel (1,56 MWh) mit offenem Eniris-, ComAp- oder Modbus-EMS",
			en: "Up to 6 cabinets in parallel (1.56 MWh) with open Eniris, ComAp, or Modbus-TCP EMS",
		},
		engineeringNote: {
			de: "Extrem schmales 1,24-m²-Grundmaß für beengte Benelux-/EU-Ladeparks und Gewerbehöfe. Hinweis: Aktuell 0 hinterlegte deutsche ZEREZ-Einträge – vor DE-Netzanmeldung durch Barleben prüfen lassen.",
			en: "Narrowest 1.24 m² cabinet footprint for tight Benelux/EU EV hubs and yards. Honest boundary: 0 German ZEREZ records currently hosted—verify DSO path upfront for DE sites.",
		},
	},
	{
		id: "pyl-powercube",
		brand: "Pylontech",
		chipLabel: "PowerCube H1/H2/X1/X2",
		role: "batteries",
		featuredDefault: true,
		img: "assets/hardware/pyl-powercube-rack.jpg",
		fieldImg: "assets/field/pylontech-l2200-open-racks.jpg",
		skuCountLabel: {
			de: "5 HV-Rack-Konfigurationen (H1/H2/X1/X2/M2A)",
			en: "5 HV Rack Series (H1/H2/X1/X2/M2A)",
		},
		name: {
			de: "PowerCube H1 / H2 / X1 / X2 & M2A HV-Racks",
			en: "PowerCube H1 / H2 / X1 / X2 & M2A HV Racks",
		},
		roleBadge: {
			de: "Modulares 1000-V-C&I-Rack",
			en: "Modular 1000 V C&I Racks",
		},
		powerOrCap: {
			de: "16,8 - 42,6 kWh je Rack -> MWh-Stringverbund",
			en: "16.8 - 42.6 kWh per rack -> MWh string banks",
		},
		gridStatus: {
			de: "IEC 62619 / VDE 2510-50 | Offene PCS-Kopplung",
			en: "IEC 62619 / VDE 2510-50 | Open C&I PCS Bus",
		},
		models: [
			"PowerCube-H1 (36 kWh)",
			"PowerCube-H2 (42.62 kWh)",
			"PowerCube-X1 (16.8 kWh)",
			"PowerCube-X2 (17.76 kWh)",
			"PowerCube-M2A180",
		],
		voltageAndCooling: {
			de: "H48050 / H48074 Einschübe + SC0500 / SC1000-100 BMS bis 1.000 V DC",
			en: "H48050 / H48074 rack modules + SC0500 / SC1000-100 BMS up to 1,000 V DC",
		},
		pairingChain: {
			de: "Projektbezogene Technikraum- und Containerintegration mit europäischen C&I-PCS",
			en: "Project-engineered electrical room and container integration with European C&I PCS",
		},
		engineeringNote: {
			de: "Bewährte 19-Zoll-Hochvolt-Rackplattform von Pylontech für kundenspezifische Elektroräume, USV-Anlagen und mehrsträngige Industriespeicher.",
			en: "Proven Pylontech 19-inch high-voltage LFP rack platform for custom industrial switchrooms, UPS banks, and multi-string C&I storage.",
		},
	},
	{
		id: "pyl-force-h3",
		brand: "Pylontech",
		chipLabel: "Force H2 / H3 / H3X",
		role: "batteries",
		featuredDefault: true,
		img: "assets/hardware/pyl-force-h3.png",
		fieldImg: "assets/field/pyl-l260-europe-install.webp",
		skuCountLabel: {
			de: "Force H2 / Force H3 / Force H3X Serie",
			en: "Force H2 / Force H3 / Force H3X Series",
		},
		name: {
			de: "Force H2 / H3 & H3X Hochvolt-Stapelspeicher",
			en: "Force H2 / H3 & H3X High-Voltage LFP Towers",
		},
		roleBadge: {
			de: "Offener HV-Stapelturm (IP55)",
			en: "Open-CAN HV Tower (IP55)",
		},
		powerOrCap: {
			de: "10,2 - 35,8 kWh je Turm (parallel bis > 200 kWh)",
			en: "10.2 - 35.8 kWh per tower (parallel > 200 kWh)",
		},
		gridStatus: {
			de: "VDE 2510-50 & IEC 62619 | Kompatibilität prüfen",
			en: "VDE 2510-50 & IEC 62619 | Verify PCS Matrix",
		},
		models: [
			"Force-H3 (FH10050, 2-7 Module)",
			"Force-H3X Komplettturm",
			"Force-H2 (FH9637M)",
		],
		voltageAndCooling: {
			de: "160-716 V DC Hochvoltfenster | IP55 | Steckbare Modulblöcke ohne DC-Verkabelung",
			en: "160-716 V DC HV window | IP55 | Cable-free stackable LFP blocks",
		},
		pairingChain: {
			de: "Projektprüfung gegen Hersteller-Freigabelisten (z. B. Pylontech Ver. 2.43 vs. GoodWe Garantie-Matrix)",
			en: "Cross-checked against dual OEM compatibility lists (Pylontech Ver. 2.43 & inverter warranty lists)",
		},
		engineeringNote: {
			de: "Unser Engineering gleicht beidseitige Herstellerfreigaben (Pylontech-Liste und Wechselrichter-Garantieliste) vorab ab, damit keine Garantie-Lücken auf der Baustelle entstehen.",
			en: "Our engineering desk cross-audits both Pylontech and inverter OEM warranty matrices upfront so installers never face mismatched firmware on site.",
		},
	},
	{
		id: "pyl-omni-20ft",
		brand: "Pylontech",
		chipLabel: "OMNI L2200/L3300 20-ft",
		role: "all-in-one",
		featuredDefault: false,
		img: "assets/field/pylontech-l2200-open-racks.jpg",
		fieldImg: "assets/field/pylontech-belgium-eeklo-container-wide.webp",
		skuCountLabel: {
			de: "20-ft ISO Flüssigkühlung (1,67-3,34 MWh+)",
			en: "20-ft ISO Liquid Container (1.67-3.34 MWh+)",
		},
		name: {
			de: "OMNI L2200 / L3300 20-Fuß-Flüssigkühl-Container",
			en: "OMNI L2200 / L3300 20-ft Liquid-Cooled Containers",
		},
		roleBadge: {
			de: "Industrie- & MS-Großspeicher",
			en: "Industrial & MV Container BESS",
		},
		powerOrCap: {
			de: "1,67 - 3,34 MWh je 20-ft Block (bis 5 MWh+)",
			en: "1.67 - 3.34 MWh per 20-ft block (to 5 MWh+)",
		},
		gridStatus: {
			de: "10/20 kV MS-Skid & VDE 4110 E.15 Auslegung",
			en: "10/20 kV MV Skid & VDE 4110 E.15 Engineering",
		},
		models: [
			"Pylontech L2200-OMNI",
			"Pylontech L3300-OMNI",
			"10/20 kV PCS-Trafo-Skid",
		],
		voltageAndCooling: {
			de: "Redundante Flüssig-Chiller (ΔT ≤ 2,5 K) | 0,5C Dauerbetrieb | ~26,5 t Kranlast",
			en: "Redundant liquid chillers (ΔT ≤ 2.5 K) | 0.5C continuous duty | ~26.5 t rigging mass",
		},
		pairingChain: {
			de: "Abgestimmter Mittelspannungs-Skid (10/20 kV), Schutztechnik und übergeordnetes Park-EMS",
			en: "Matched 10/20 kV MV transformer skid, protection relays, and plant-level SCADA/EMS",
		},
		engineeringNote: {
			de: "Vertikal integrierte Pylontech-Zell-bis-Container-Architektur für schwere Industrieanschlüsse, Co-Location-Solarparks und Logistik-Hubs im Megawatt-Maßstab.",
			en: "Vertically integrated Pylontech cell-to-container LFP platform for heavy industrial feeders, co-located solar parks, and megawatt logistics hubs.",
		},
	},
	{
		id: "chint-dtsu666",
		brand: "Pylontech",
		brandLabel: "Chint (Systemmessung)",
		chipLabel: "Chint DTSU666 (80 A)",
		role: "ems-ev",
		featuredDefault: false,
		img: "assets/hardware/chint-dtsu666.webp",
		fieldImg: "assets/real/din-meter-3cts.webp",
		skuCountLabel: {
			de: "80 A Direktmessung (4 TE Hutschiene)",
			en: "80 A Direct DIN Meter (4-Module)",
		},
		name: {
			de: "Chint DTSU666 Dreiphasiger DIN-Smart-Meter",
			en: "Chint DTSU666 80 A 3-Phase DIN Smart Meter",
		},
		roleBadge: {
			de: "Systemmessung (RS485 Modbus)",
			en: "System Metering (RS485 Modbus)",
		},
		powerOrCap: {
			de: "3x 230/400 V | bis 80 A Direktanschluss (3P4W)",
			en: "3x 230/400 V | up to 80 A direct (3P4W)",
		},
		gridStatus: {
			de: "Klasse 1 | Zweirichtungs-Übergabemessung",
			en: "Class 1 | Bidirectional PCC Telemetry",
		},
		models: ["Chint DTSU666 (DLK-CHINT-DTSU666)"],
		voltageAndCooling: {
			de: "72 x 100 x 65 mm (4 TE) | RS485 Modbus-RTU | IP20 Schaltschrankeinbau",
			en: "72 x 100 x 65 mm (4 DIN modules) | RS485 Modbus-RTU | IP20 cabinet mount",
		},
		pairingChain: {
			de: "Systemzähler für SAJ- und dreiphasige Hybridanlagen bis 80 A Hausanschluss",
			en: "Standard bidirectional control meter for SAJ and 3-phase hybrid systems up to 80 A",
		},
		engineeringNote: {
			de: "Liefert Echtzeit-Phasenströme und Leistungsfluss an Wechselrichter und EMS für Nulleinspeisung, Überschussladung und Lastspitzenbegrenzung.",
			en: "Delivers real-time per-phase import/export telemetry to hybrid inverters and EMS controllers for zero-export and peak-load regulation.",
		},
	},
];

export const ENGINEERING_MATRICES: EngineeringMatrixTable[] = [
	{
		id: "ci-tiers",
		tabLabel: {
			de: "01 / 5 C&I-Auslegungsklassen (50 kWh - 2+ MWh)",
			en: "01 / 5 C&I Capacity Tiers (50 kWh - 2+ MWh)",
		},
		title: {
			de: "Gewerbespeicher-Auslegungsklassen & deutsche VDE-Schwellenwerte",
			en: "Commercial Storage Sizing Tiers & German VDE Grid Thresholds",
		},
		subtitle: {
			de: "Direkter Architekturabgleich über GoodWe, SAJ und Pylontech nach Kühlung, 400-V-Strom und Zertifikatsstatus.",
			en: "Direct architectural comparison across GoodWe, SAJ, and Pylontech by cooling, 400 V current, and hosted certificate status.",
		},
		columns: {
			de: [
				"Kapazitätsklasse",
				"Aktive Systemlinien",
				"AC-Leistung & 400-V-Strom",
				"DE-Netzschwelle (30 kVA / 44 A / 135 kW)",
				"Zertifikatsstatus",
			],
			en: [
				"Capacity Tier",
				"Active System Lines",
				"AC Power & 400 V Current",
				"DE Grid Threshold (30 kVA / 44 A / 135 kW)",
				"Certificate Status",
			],
		},
		rows: {
			de: [
				[
					"50-100 kWh DC-Komplettsystem",
					"SAJ CHS2-29.9K / 30K / 50K + CB2-57.3..100.3-HV5 (IP55/IP66)",
					"29,999 kVA (43,3 A) bis 55,0 kVA (79,8 A)",
					"CHS2-29.9K bleibt ≤ 30 kVA & ≤ 44 A (ohne externen zNAS/Wandler); ab 30K mit zNAS + Wandler",
					"VDE 4105 PDF hinterlegt; VDE 4110 im ZEREZ aktiv bis 06.11.2030",
				],
				[
					"60-112 kWh Luftgekühlt Außen",
					"GoodWe GW61.4 / 112.6-BAT-AC-G10 + ET-10 (50K) oder ET-G10 (75-100K)",
					"50 kVA (72,5 A) bis 99,99 / 110 kVA (144,4-158,8 A)",
					"Über 30 kVA & 44 A (zNAS + Wandlermessung); GW99.99K hält ≤ 100 kW Schwelle",
					"VDE-AR-E 2510-50, IEC 62619/63056 auf BAT-AC + VDE 4105 & 4110 auf ET hinterlegt",
				],
				[
					"101-156 kWh Technikraum-Rack",
					"GoodWe LX C101 / C138 / C156-10 + GW50K-ET-10 (bis 3x = 468 kWh)",
					"50 kVA (72,5 A) Wechselrichter | 42,2-65,3 kW Rack",
					"Nur trockener Innenraum (IP21); > 30 kVA & > 44 A (zNAS + Wandler)",
					"IEC 62619/63056 + EU-DoC auf Lynx C; VDE 4105 + 4110/4120 auf GW50K-ET-10",
				],
				[
					"208-261 kWh Flüssig Außen (Hybrid)",
					"GoodWe BAT-LC / BAT-LCD (208,9-261,2 kWh) + ET-G10 oder ETR-G10",
					"75-124,99 kVA (108,3-180,5 A) bzw. 137,5 kVA (GW125K)",
					"GW124.99K-ETR bleibt < 135 kW NS (PV-Voc > 813 V mit BAT-LCD 261,2 beachten)",
					"ET-G10 mit 4105+4110 PDF; ETR-G10 mit 4105/03.26 PDF + ZEREZ PTCER bis 10.08.2028",
				],
				[
					"260 kWh - 3,3+ MWh Flüssig All-in-One",
					"GoodWe ESA 125/261 (bis 8-15x) | Pylontech L260-OMNI (bis 6x) & OMNI 20-ft",
					"125 kW nominal (180,4 A) | 137,5 kVA max. je Schrank",
					"137,5 kVA überschreitet 135 kW -> NELEV § 2 Abs. 4 (NS) oder VDE-AR-N 4110 (MS)",
					"ESA 261 mit VDE 4105 + SGS 4110/4120/4130 PDF; L260-OMNI vor DE-Einsatz prüfen",
				],
			],
			en: [
				[
					"50-100 kWh DC All-in-One",
					"SAJ CHS2-29.9K / 30K / 50K + CB2-57.3..100.3-HV5 (IP55/IP66)",
					"29.999 kVA (43.3 A) to 55.0 kVA (79.8 A)",
					"CHS2-29.9K stays ≤ 30 kVA & ≤ 44 A (no external zNAS/CT); 30K/50K use zNAS + CT",
					"VDE 4105 PDF hosted; VDE 4110 active in ZEREZ until 6 Nov 2030",
				],
				[
					"60-112 kWh Air-Cooled Outdoor",
					"GoodWe GW61.4 / 112.6-BAT-AC-G10 + ET-10 (50K) or ET-G10 (75-100K)",
					"50 kVA (72.5 A) to 99.99 / 110 kVA (144.4-158.8 A)",
					"Above 30 kVA & 44 A (zNAS + CT required); GW99.99K respects ≤ 100 kW cap",
					"VDE-AR-E 2510-50, IEC 62619/63056 on BAT-AC + VDE 4105 & 4110 on ET hosted",
				],
				[
					"101-156 kWh Indoor Plant Rack",
					"GoodWe LX C101 / C138 / C156-10 + GW50K-ET-10 (up to 3x = 468 kWh)",
					"50 kVA (72.5 A) inverter | 42.2-65.3 kW rack",
					"Strictly dry indoor IP21; > 30 kVA & > 44 A (zNAS + CT meter)",
					"IEC 62619/63056 + EU DoC on Lynx C; VDE 4105 + 4110/4120 on GW50K-ET-10",
				],
				[
					"208-261 kWh Liquid Outdoor Hybrid",
					"GoodWe BAT-LC / BAT-LCD (208.9-261.2 kWh) + ET-G10 or ETR-G10",
					"75-124.99 kVA (108.3-180.5 A) or 137.5 kVA (GW125K)",
					"GW124.99K-ETR stays < 135 kW LV (keep PV Voc > 813 V with BAT-LCD 261.2)",
					"ET-G10 hosts 4105+4110 PDF; ETR-G10 hosts 4105/03.26 + ZEREZ PTCER to 10 Aug 2028",
				],
				[
					"260 kWh - 3.3+ MWh Liquid All-in-One",
					"GoodWe ESA 125/261 (up to 8-15x) | Pylontech L260-OMNI (up to 6x) & OMNI 20-ft",
					"125 kW rated (180.4 A) | 137.5 kVA max per cabinet",
					"137.5 kVA crosses 135 kW -> NELEV § 2(4) export-capped LV or VDE-AR-N 4110 MV",
					"ESA 261 hosts VDE 4105 + SGS 4110/4120/4130 PDF; verify L260-OMNI before DE filing",
				],
			],
		},
		footnote: {
			de: "Alle Auslegungen werden vor Projektübergabe durch unser Applikations-Engineering gegen reale Netto-AC-Arbeit, Wandlermessung und ZEREZ-Registerstand geprüft.",
			en: "Every system pairing is audited against usable 400 V Net-AC energy, CT metering boundaries, and active ZEREZ registry status prior to project handover.",
		},
	},
	{
		id: "sts-ats",
		tabLabel: {
			de: "02 / STS- & ATS-Umschaltmatrix (inkl. 30-kW-Portgrenze)",
			en: "02 / STS & ATS Transfer Matrix (incl. 30 kW Port Limit)",
		},
		title: {
			de: "Dreiphasige STS- & ATS-Ersatzstromboxen im Parametervergleich",
			en: "Three-Phase STS & ATS Backup Transfer Cabinets Compared",
		},
		subtitle: {
			de: "Verbindliche Port-Stromgrenzen, Wechselrichter-Eingangslimits und reale Umschaltzeiten.",
			en: "Mandatory port current ratings, inverter-side ceilings, and verified switchover speeds.",
		},
		columns: {
			de: [
				"Modell",
				"Netz- / Backup-Port",
				"Wechselrichter-Port-Limit (Prüfpflicht)",
				"Umschaltzeit",
				"Schutzart & Kopplung",
			],
			en: [
				"Model",
				"Grid / Backup Port",
				"Inverter-Side Port Limit (Critical)",
				"Switchover Speed",
				"Enclosure & Pairing",
			],
		},
		rows: {
			de: [
				[
					"GoodWe GW30K-STS-G10",
					"30 kW / 43,5 A nom. (63 A max., 3L/N/PE)",
					"30 kW / 63 A max. (ein ETA-G20 ≤ 30 kW)",
					"≤ 4 ms (statisch)",
					"IP54 | 12,5 kg | Naturkonvektion",
				],
				[
					"GoodWe GW60K-STS-G10",
					"60 kW / 87,0 A nom. (100 A max. Bypass)",
					"WICHTIG: WR-Port auf 30 kW / 63 A begrenzt (60 kW gilt für Netz-Bypass)",
					"≤ 4 ms (statisch)",
					"IP54 | 15,0 kg | Ein ETA-G20 ≤ 30 kW",
				],
				[
					"GoodWe GW125K-STS-G10",
					"125 kW / 137,5 kVA / 210 A (4-Port)",
					"125 kW / 137,5 kVA / 210 A voll belastbar",
					"< 10 ms (statisch)",
					"IP54 | 21,0 kg | ET-G10 (80-100K) & ETR-G10",
				],
				[
					"SAJ ATS1-T63-A",
					"63 A dreiphasig (380 / 400 / 415 V)",
					"63 A max. (H2 10-30K, HS2 5-10K, HS3 5-12K)",
					"50 ms (motorisch)",
					"IP54 | 15,8 kg | Mechanische Netzumschaltung",
				],
			],
			en: [
				[
					"GoodWe GW30K-STS-G10",
					"30 kW / 43.5 A rated (63 A max, 3L/N/PE)",
					"30 kW / 63 A max (single ETA-G20 ≤ 30 kW)",
					"≤ 4 ms (solid-state)",
					"IP54 | 12.5 kg | Natural convection",
				],
				[
					"GoodWe GW60K-STS-G10",
					"60 kW / 87.0 A rated (100 A max bypass)",
					"CRITICAL: Inverter port capped at 30 kW / 63 A (60 kW is whole-site bypass)",
					"≤ 4 ms (solid-state)",
					"IP54 | 15.0 kg | Single ETA-G20 ≤ 30 kW",
				],
				[
					"GoodWe GW125K-STS-G10",
					"125 kW / 137.5 kVA / 210 A (all 4 ports)",
					"125 kW / 137.5 kVA / 210 A full rating",
					"< 10 ms (solid-state)",
					"IP54 | 21.0 kg | ET-G10 (80-100K) & ETR-G10",
				],
				[
					"SAJ ATS1-T63-A",
					"63 A three-phase (380 / 400 / 415 V)",
					"63 A max (H2 10-30K, HS2 5-10K, HS3 5-12K)",
					"50 ms (motor-driven)",
					"IP54 | 15.8 kg | Mechanical backup transfer",
				],
			],
		},
		footnote: {
			de: "Hinweis: SAJ CHS2 integriert bereits ab Werk eine 20-ms-Ersatzstromumschaltung. Für GoodWe GW50K-ET-10 wird projektbezogen die STS200-80-10 abgestimmt.",
			en: "Note: SAJ CHS2 cabinets include built-in 20 ms backup switching as standard. GoodWe GW50K-ET-10 projects coordinate the companion STS200-80-10 per inquiry.",
		},
	},
];
