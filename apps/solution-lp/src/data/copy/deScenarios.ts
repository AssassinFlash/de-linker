import type { SiteCopy } from "./types.ts";

export const scenarios: SiteCopy["scenarios"] = {
	kicker: "VIER EINSATZFELDER — VON LINKER INTEGRIERT",
	title: ["Gebaut für reale", "Netzengpässe."],
	sub: "Prüfen Sie reale europäische Baustellenaufbauten samt den von Linker freigegebenen Baugruppen aus GoodWe, SAJ und Pylontech und starten Sie direkt Ihre technische Vorprüfung.",
	filmstripLabel: "Szenario wechseln",
	scenes: [
		{
			id: "peak",
			num: "01",
			goal: "peak",
			badge: "< 100 ms RS485-Regelschleife",
			siteTag:
				"REALE BAUSTELLE — 3X GOODWE ESA 261 (375 KW / 783 KWH) AUF BETONFUNDAMENT",
			title: "15-Min-Lastspitzen (RLM)",
			headline: "Maschinenanläufe unter der Trafo-Grenze abfangen",
			sub: "Lokale Wandlermessung (GM330 / DTSU666) erkennt Lastsprünge im Millisekundentakt und speist über SEC3000C oder eManager-C1 Pro exakt die fehlende Wirkleistung ein, bevor das 15-Minuten-Mittel reißt.",
			mainImg: "assets/field/goodwe-poland-3x-esa261-factory.jpg",
			insetImg: "assets/real/munich-open-liquid-cabinet.webp",
			insetCaption:
				"Offener Hochvolt-Flüssigkühlschrank (BAT-C / ESA) mit STS-Kopplung",
			hardwareImg: "assets/hardware/gw-esa-261.png",
			hardwareName: "GoodWe ESA 125/261 | ETR 100-124.99K + BAT-LCD",
			systemChain: [
				"GW125/261-ESA-LCN-G10",
				"GW124.99K-ETR-G10 + BAT-LCD 261.2",
				"SEC3000C + GM330 CT-Meter",
				"SAJ CHS2-50K + CB2-100.3 + eManager-C1 Pro",
			],
			telemetry: [
				{
					label: "RLM-Messfenster",
					value: "15 Min",
					delta: "2.500-h-Schwelle (StromNEV)",
				},
				{
					label: "Reaktionszeit",
					value: "< 100 ms",
					delta: "Direkte RS485-Wandler",
				},
				{
					label: "Einzelfundament",
					value: "1,47 m²",
					delta: "VDE 4105 + SGS VDE 4110",
				},
			],
			ctaLabel: "Technische Auslegung für RLM-Lastspitzen anfragen",
		},
		{
			id: "ev",
			num: "02",
			goal: "ev",
			badge: "HPC- & Flotten-Puffer",
			siteTag:
				"BENELUX & DE LADEPARK — AUSSENSPEICHER & LADESÄULE IM REALBETRIEB",
			title: "Ladepark & Trafo-Puffer",
			headline: "DC-Schnelllader und Flotten-Wallboxen am begrenzten Anschluss",
			sub: "Wenn der Netzbetreiber nur 80-160 kW freigibt, liefern flüssiggekühlte L260-OMNI- oder ESA-261-Schränke die Spitzenleistung lokal und binden AC-Flottenlader (HCA 7-22 kW) sauber ein.",
			mainImg: "assets/field/nl-sollo-laadplein-bess-1600.webp",
			insetImg: "assets/field/nl-sollo-van-dc-fastcharger-1600.webp",
			insetCaption:
				"Flotten-DC-Schnellladung gepuffert am begrenzten Hausanschluss",
			hardwareImg: "assets/hardware/pyl-l260.png",
			hardwareName: "Pylontech OPTIMUS L260 | GoodWe ESA + HCA 22K",
			systemChain: [
				"Pylontech OPTIMUS L260-OMNI (1,24 m²)",
				"GoodWe ESA 125/261 + SEC3000C",
				"GoodWe HCA-20 (7 / 11 / 22 kW Wallboxen)",
				"SAJ CHS2-29.9K / 50K + CB2-HV5",
			],
			telemetry: [
				{
					label: "Netzanschluss",
					value: "55-160 kW",
					delta: "Kein MS-Tiefbau nötig",
				},
				{
					label: "Boost-Leistung",
					value: "+125-750 kW",
					delta: "Für CCS2- & Flottenlader",
				},
				{
					label: "Stellfläche",
					value: "ab 1,24 m²",
					delta: "EN 50549-1/-2 & VDE",
				},
			],
			ctaLabel: "Technische Auslegung für Ladepark-Puffer anfragen",
		},
		{
			id: "ups",
			num: "03",
			goal: "ups",
			badge: "4-Pol STS ≤ 4-20 ms",
			siteTag:
				"METALLBETRIEB EUROPA — 10X SAJ CHS2 + CB2 PARALLELKASKADE (1 MWH)",
			title: "USV-Inselbetrieb & Backup",
			headline: "Allpolige Ersatzstromumschaltung für Prozess & Kühlkette",
			sub: "Statische 4-Pol-Umschaltboxen (GW30K / 60K / 125K-STS-G10 in ≤ 4-10 ms) oder integrierte 20-ms-Hybridschränke (SAJ CHS2) trennen L1/L2/L3/N normgerecht für Server, Kühlhäuser und Lüftung.",
			mainImg: "assets/raw/saj-slovenia-10x-chs2-factory.webp",
			insetImg: "assets/field/li-goodwe-et50-4x-plantroom.jpg",
			insetCaption:
				"Technikraum-Aufbau: 4x GoodWe ET Hybrid-WR auf Gitterrinne & NSHV",
			hardwareImg: "assets/hardware/gw-sts-125.png",
			hardwareName: "GoodWe ET/ETR + GW125K-STS | SAJ CHS2 + CB2",
			systemChain: [
				"GoodWe ET 80-100K / ETR + GW125K-STS (< 10 ms)",
				"GoodWe GW29.999K-ETA + BAT-D + GW30K/60K-STS (≤ 4 ms)",
				"GoodWe GW50K-ET-10 + Lynx C / BAT-AC",
				"SAJ CHS2-29.9K / 50K (20 ms) | H2-30K-DE + ATS1 (50 ms)",
			],
			telemetry: [
				{
					label: "Umschaltzeit",
					value: "≤ 4-20 ms",
					delta: "Allpolig 3L/N/PE (STS)",
				},
				{
					label: "Schieflastfähigkeit",
					value: "100 %",
					delta: "Dreiphasig unsymmetrisch",
				},
				{
					label: "Aufstellung",
					value: "IP21 - IP66",
					delta: "Technikraum oder Außen",
				},
			],
			ctaLabel: "Technische Auslegung für Ersatzstrom anfragen",
		},
		{
			id: "mv",
			num: "04",
			goal: "peak",
			mvPreset: true,
			badge: "100-120K PV & 10/20-kV-MWh",
			siteTag:
				"MS-BAUSTELLE — LINKER X PYLONTECH 3,3-MWH-CONTAINER & KOMPAKTSTATION",
			title: "Großdach-PV & MS-Container",
			headline: "100-120-kW-String-PV und 20-Fuß-Containerblöcke bis 5 MWh+",
			sub: "AC-gekoppelte Gewerbedächer mit GoodWe HT 100-120K Stringwechselrichtern sowie 20-Fuß-Flüssigkühl-Container (Pylontech L2200/L3300-OMNI & GoodWe Utility) samt 10/20-kV-Skid und VDE-4110-Dossier.",
			mainImg: "assets/raw/linker-pylontech-3300-mudsite.webp",
			insetImg: "assets/field/pylontech-slovakia-13mwh-omni.jpg",
			insetCaption:
				"4x Pylontech 20-ft Flüssigkühl-Blöcke unter Werks-Rohrbrücke",
			hardwareImg: "assets/hardware/gw-utility-20ft-container.webp",
			hardwareName: "Pylontech L2200/L3300-OMNI | GoodWe HT & 20-ft",
			systemChain: [
				"Pylontech L2200 / L3300-OMNI 20-ft (1,67-3,34 MWh)",
				"GoodWe 20-ft Utility BESS Block",
				"GoodWe GW100K-HT / GW120K-HT String-PV",
				"Pylontech PowerCube H1/H2/M2A 1000-V-Racks",
			],
			telemetry: [
				{
					label: "Systemgröße",
					value: "1 - 5 MWh+",
					delta: "0,5C Dauerleistung",
				},
				{
					label: "Netzanschluss",
					value: "10 / 20 kV",
					delta: "VDE-AR-N 4110 (E.15)",
				},
				{
					label: "Zellkühlung",
					value: "ΔT ≤ 2,5 K",
					delta: "Redundante Flüssig-Chiller",
				},
			],
			ctaLabel: "Technische Auslegung für MWh-Projekt anfragen",
		},
	],
};
