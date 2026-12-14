import type { PortfolioFamily } from "./types.ts";

export const goodweSystems: PortfolioFamily[] = [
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
];
