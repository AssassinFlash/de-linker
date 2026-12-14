import type { PortfolioFamily } from "./types.ts";

export const pylontech: PortfolioFamily[] = [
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
];
