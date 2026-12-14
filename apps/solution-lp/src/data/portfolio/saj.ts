import type { PortfolioFamily } from "./types.ts";

export const saj: PortfolioFamily[] = [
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
			de: "Die angegebene Umschaltzeit von 50 ms erfüllt die Anforderung von ≤ 20 ms nicht. Lassen Sie die konkrete USV-Konfiguration prüfen.",
			en: "The listed 50 ms transfer time exceeds a UPS limit of 20 ms. Ask for a review of the specific backup configuration.",
		},
	},
];
