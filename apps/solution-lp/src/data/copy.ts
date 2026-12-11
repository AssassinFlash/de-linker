import { GoalId, Lang } from "./systems";

export interface ScenarioScene {
	id: string;
	num: string;
	goal: GoalId;
	mvPreset?: boolean;
	badge: string;
	siteTag: string;
	title: string;
	headline: string;
	sub: string;
	mainImg: string;
	insetImg: string;
	insetCaption: string;
	hardwareImg: string;
	hardwareName: string;
	systemChain: string[];
	telemetry: { label: string; value: string; delta: string }[];
	ctaLabel: string;
}

export interface BrandLensItem {
	id: string;
	brand: string;
	model: string;
	siteImg: string;
	siteLocation: string;
	hardwareImg: string;
	powerBand: string;
	gridCerts: string;
	padAndNoise: string;
	summary: string;
}

export interface SiteCopy {
	langCode: string;

	nav: {
		entity: string;
		linkerStandard: string;
		scenarios: string;
		portfolio: string;
		risks: string;
		cinema: string;
		precheck: string;
		contact: string;
		cta: string;
		langToggle: string;
	};
	hero: {
		tag: string;
		h1B: [string, string];

		sub: string;
		barStep1: string;
		barStep2: string;
		barStep3: string;
		barEmailLabel: string;
		barEmailPh: string;
		barPreviewLabel: string;
		barCtaPortfolio: string;
		barCtaInquire: string;
		ctaPortfolio: string;
		ctaFilm: string;
		ctaInquire: string;
		stats: { val: string; lbl: string; detail: string }[];
		assurances: string[];
		teamBadge: string;
		heroSiteCaption: string;
		heroInsetCaption: string;
	};
	scenarios: {
		kicker: string;
		title: [string, string];
		sub: string;
		filmstripLabel: string;
		scenes: ScenarioScene[];
	};
	risks: {
		kicker: string;
		title: [string, string];
		sub: string;
		stage1: {
			num: string;
			tag: string;
			title: string;
			desc: string;
			matrixBtn: string;
			brands: BrandLensItem[];
		};
		stage2: {
			num: string;
			tag: string;
			title: string;
			desc: string;
			img: string;
			meterImg: string;
			meterCaption: string;
			simTitle: string;
			simNormalBtn: string;
			simActiveBtn: string;
			zone1Label: string;
			zone1Normal: string;
			zone1Dimmed: string;
			zone2Label: string;
			zone2Value: string;
			statusNoteNormal: string;
			statusNoteDimmed: string;
		};
		stage3: {
			num: string;
			tag: string;
			title: string;
			desc: string;
			img: string;
			certBtn: string;
			netAcTitle: string;
			grossLabel: string;
			lossLabel: string;
			netLabel: string;
			tiersTitle: string;
			tiers: { band: string; code: string; note: string }[];
		};
	};
	architect: {
		toggleOpenBtn: string;
		toggleCloseBtn: string;
		kicker: string;
		title: [string, string];
		sub: string;
		goals: {
			id: "peak" | "ev" | "ups" | "pv14a";
			label: string;
			short: string;
		}[];
		presetsLabel: string;
		csvDropIdle: string;
		csvDropActive: string;
		trafoLabel: string;
		peakLabel: string;
		pvLabel: string;
		filterSts: string;
		filterDc: string;
		filterQuiet: string;
		kpiSizing: string;
		kpiRule: string;
		kpiPad: string;
		viewHardware: string;
		viewSchematic: string;
		viewRlm: string;
		listHeading: string;
		filteredOutPrefix: string;
		open8BrandMatrix: string;
		sendBlueprintBtn: string;
		printSheetBtn: string;
		padBlueprintTitle: string;
		sldTitle: string;
		rlmLegendRaw: string;
		rlmLegendNet: string;
		rlmLegendLimit: string;
	};
	cinema: {
		kicker: string;
		title: [string, string];
		sub: string;
		liveTag: string;
		videos: {
			label: string;
			src: string;
			poster: string;
			cap: string;
			loc: string;
		}[];
		docs: { tag: string; title: string; sub: string; img: string }[];
	};
	desk: {
		kicker: string;
		title: [string, string];
		steps: { num: string; title: string; desc: string }[];
		gmbhTitle: string;
		gmbhAddr: string;
		faqTitle: string;
		faqs: { q: string; a: string }[];
	};
	form: {
		kicker: string;
		title: string;
		attachedLabel: string;
		scales: { id: string; title: string; sub: string }[];
		nameLabel: string;
		namePh: string;
		emailLabel: string;
		emailPh: string;
		countryLabel: string;
		countries: {
			code: "DE" | "AT" | "NL" | "BE" | "CH" | "EU";
			label: string;
		}[];
		notesLabel: string;
		notesPh: string;
		gdpr: string;
		submit: string;
		whatsapp: string;
		err: string;
		okTitle: string;
		okBody: string;
		resetBtn: string;
		lineDe: string;
		lineEng: string;
	};
	footer: {
		legal: string;
		impressum: string;
		impressumUrl: string;
		privacy: string;
		privacyUrl: string;
		cookies: string;
	};
	modalClose: string;
}

export const COPY: Record<Lang, SiteCopy> = {
	de: {
		langCode: "de",

		nav: {
			entity: "Linker Technology GmbH | Barleben",
			linkerStandard: "Der Linker-Standard",
			scenarios: "Einsatzfelder",
			portfolio: "Systemportfolio",
			risks: "Netzkonformität",
			cinema: "Nachweise",
			precheck: "Vorab-Check",
			contact: "Projektanfrage",
			cta: "Projekt anfragen",
			langToggle: "EN",
		},
		hero: {
			tag: "LINKER TECHNOLOGY GMBH | EUROPÄISCHE B2B-SYSTEMINTEGRATION AB BARLEBEN (30 KW - 5 MWH)",
			h1B: ["Lastspitzen kappen.", "Ohne Netzausbau."],

			sub: "Linker integriert, prüft und dokumentiert komplette Gewerbe- und Industriespeichersysteme über GoodWe, SAJ und Pylontech – VDE- und ZEREZ-konform über Ihren deutschen GmbH-Vertragspartner in Barleben.",
			barStep1: "01 / Vorhaben",
			barStep2: "02 / Größenordnung",
			barStep3: "03 / Projektland",
			barEmailLabel: "04 / Geschäftliche E-Mail",
			barEmailPh: "name@unternehmen.de",
			barPreviewLabel: "Passende Systemlinie",
			barCtaPortfolio: "24 Systemlinien",
			barCtaInquire: "Vorprüfung starten",
			ctaPortfolio: "Systemportfolio ansehen",
			ctaFilm: "Reale Baustellen ansehen",
			ctaInquire: "Anfrage in 4 Feldern",
			stats: [
				{
					val: "30 kW - 5 MWh",
					lbl: "400 V NS bis 10/20 kV MS",
					detail: "29,999-kVA-Hybrid bis 20-ft-Block",
				},
				{
					val: "≤ 4 - 20 ms",
					lbl: "4-Pol-STS & Hybrid-Insel",
					detail: "Allpolig (STS-G10 & SAJ CHS2)",
				},
				{
					val: "3 Kernmarken",
					lbl: "GoodWe | SAJ | Pylontech",
					detail: "24 Linien & 180 OEM-PDFs",
				},
				{
					val: "Barleben, DE",
					lbl: "Linker Technology GmbH",
					detail: "Vertragspartner Sachsen-Anhalt",
				},
			],
			assurances: [
				"SGS VDE-AR-N 4110",
				"NELEV § 2 Abs. 4 Pfad",
				"§ 14a EnWG Zweizonen",
				"Reines B2B ab 30 kW",
			],
			teamBadge: "Linker Applikations-Engineering Barleben",
			heroSiteCaption:
				"Reale C&I-Integration in Deutschland: 600 kWp Gewerbe-PV, HPC-Schnelllader & Außenspeicher",
			heroInsetCaption:
				"Lager Barleben (39179) — EPAL-Bereitstellung Pylontech L260 & GoodWe",
		},
		scenarios: {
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
					headline:
						"DC-Schnelllader und Flotten-Wallboxen am begrenzten Anschluss",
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
					headline:
						"100-120-kW-String-PV und 20-Fuß-Containerblöcke bis 5 MWh+",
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
		},
		risks: {
			kicker: "TECHNISCHE SICHERHEIT VOR PROJEKTÜBERGABE",
			title: ["Drei Projektrisiken.", "Architektonisch gelöst."],
			sub: "Wir klären herstellerübergreifende Baugruppen-Kompatibilität, § 14a-Zweizonen-Messung und reale 400-V-Netto-AC-Zertifikate verbindlich in der Auslegungsphase.",
			stage1: {
				num: "01",
				tag: "DOKUMENTIERTE 3-MARKEN-SYSTEMINTEGRATION",
				title: "Geprüfte Baugruppen-Kopplung über GoodWe, SAJ & Pylontech",
				desc: "Vom 29,999-kVA-Schwellenmodell über Technikraum-Racks und Außen-Flüssigkühlschränke bis zu 4-Pol-STS-Boxen, Wandlerzählern und Parallel-EMS greifen alle 24 Systemlinien dokumentiert ineinander.",
				matrixBtn: "Alle 24 Systemlinien im Portfolio prüfen",
				brands: [
					{
						id: "goodwe",
						brand: "GoodWe (55 SKUs)",
						model:
							"ESA 261 | ETR 80-125K | ET 50-100K | HT | BAT-LCD/AC | Lynx C",
						siteImg: "assets/field/goodwe-poland-3x-esa261-factory.jpg",
						siteLocation:
							"Industrieanlage Europa — 3x GoodWe ESA 261 (375 kW / 783 kWh)",
						hardwareImg: "assets/hardware/gw-esa-261.png",
						powerBand: "3 - 125 kW WR | 5 - 261,2 kWh & 20-ft | STS 30-125K",
						gridCerts: "132 Original-PDFs inkl. VDE 4105 & SGS VDE 4110",
						padAndNoise: "IP21 Rack bis IP66 Hybrid | ≤ 45-70 dB(A)",
						summary:
							"Abdeckung der kompletten Kette: ETA-G20 (inkl. 29,999 kVA), ET 50-100K, ETR 80-125K, HT 100-120K, BAT-LCD/AC, Lynx C, STS-G10, SEC3000C, GM330 und HCA-Wallboxen.",
					},
					{
						id: "saj",
						brand: "SAJ (34 SKUs)",
						model:
							"CHS2 29.9-50K + CB2 | H2 10-30K-DE + B2 | HS3/HS2 | eManager-C1",
						siteImg: "assets/field/saj-stakk-se-site1.jpg",
						siteLocation: "Technikzentrale Europa — 3x SAJ CHS2 Hybrid-Kaskade",
						hardwareImg: "assets/hardware/saj-chs2.png",
						powerBand: "5 - 50 kW (bis 500 kW Kaskade) | 5 - 100,3 kWh",
						gridCerts: "43 Original-PDFs | VDE 4105 PDF + ZEREZ 4110 aktiv",
						padAndNoise: "1,06 m² Schrank oder IP65 Konvektionsturm",
						summary:
							"Durchgängig dreiphasiges Gewerbe- und Filialportfolio: CHS2-29.9K spart zNAS & Wandler, eManager-C1 Pro koppelt bis zu 10x CHS2, H2-30K-T3-DE + B2 für lautlose Standorte.",
					},
					{
						id: "pylontech",
						brand: "Pylontech & Messung",
						model: "OPTIMUS L260 | PowerCube HV-Racks | Force H3 | OMNI 20-ft",
						siteImg: "assets/field/pyl-5x-l260-row.webp",
						siteLocation:
							"Gewerbestandort Europa — Pylontech OPTIMUS L260-OMNI Schrankreihe",
						hardwareImg: "assets/hardware/pyl-l260.png",
						powerBand: "10,2 kWh HV-Turm | 16-42 kWh Rack | 260 kWh - 3,34 MWh",
						gridCerts: "EN 50549-1/-2, VDE 2510-50, IEC 62619 + Chint DTSU666",
						padAndNoise: "1,24 m² Schrank | 19-Zoll-HV-Racks | 20-ft ISO",
						summary:
							"Vom schmalen 1,24-m²-Außenschrank L260-OMNI über modulare 1000-V-PowerCube-Racks und Force-H3-Stapel bis zum flüssiggekühlten L2200/L3300-OMNI-Container.",
					},
					{
						id: "thresholds",
						brand: "DE-Schwellen & STS",
						model: "29,999 kVA | 99,99 kVA | 124,99 kVA | STS-Portgrenzen",
						siteImg: "assets/field/de-eibelstadt-solar-ev-bess-aerial.jpg",
						siteLocation:
							"Deutschland — 600 kWp Gewerbe-PV + HPC-Lader + C&I-Speicher",
						hardwareImg: "assets/hardware/three-brands-ci-lineup.webp",
						powerBand: "≤ 30 kVA (44 A) | ≤ 100 kW | < 135 kW NS | ≥ 135 kW",
						gridCerts: "ZEREZ-Abgleich & verbindliche STS-Portprüfung",
						padAndNoise: "GW60K-STS (30 kW WR-Port!) | GW125K-STS (210 A)",
						summary:
							"Gezielte Auswahl der deutschen Schwellenmodelle (GW29.999K-ETA, CHS2-29.9K, GW99.99K-ET, GW124.99K-ETR) inklusive Prüfung aller STS-Wechselrichter-Portlimits.",
					},
				],
			},
			stage2: {
				num: "02",
				tag: "ZWEIZONEN-MESSKONZEPT NACH § 14A ENWG",
				title: "§ 14a EnWG ohne Drosselung Ihrer Dach-PV",
				desc: "Saubere Hardware-Trennung zwischen MSB-Steuerbox am Netzverknüpfungspunkt (Zone 1) und lokalem 50-ms-RS485-EMS über SEC3000C, EzManager3000 oder eManager-C1 Pro (Zone 2).",
				img: "assets/field/de-eibelstadt-solar-ev-bess-aerial.jpg",
				meterImg: "assets/real/din-meter-3cts.webp",
				meterCaption: "GM330 / DTSU666 Zweirichtungszähler + 3 Klappwandler",
				simTitle: "Interaktiver § 14a-Dimmtest",
				simNormalBtn: "Regelbetrieb",
				simActiveBtn: "VNB-Dimmsignal (4,2 kW) testen",
				zone1Label: "Zone 1: Netzbezug in Speicher (MSB)",
				zone1Normal: "85,0 kW zulässig",
				zone1Dimmed: "4,2 kW begrenzt (§ 14a aktiv)",
				zone2Label: "Zone 2: Dach-PV -> Speicher (RS485)",
				zone2Value: "185,0 kW (100 % ungedrosselt)",
				statusNoteNormal:
					"Kein Steuersignal aktiv: Speicher nutzt PV-Überschuss und Schwachlast-Fenster.",
				statusNoteDimmed:
					"VNB-Steuerbox aktiv: Lediglich der externe Netzbezug wird auf 4,2 kW begrenzt — Ihr eigener PV-Ertrag lädt weiter mit 100 %.",
			},
			stage3: {
				num: "03",
				tag: "ECHTE 400-V-NETTO-AC & ZEREZ / NELEV",
				title: "Geprüfte Abgangskapazität & klarer VDE-Pfad",
				desc: "Wir rechnen konsequent mit nutzbarer 400-V-AC-Arbeit nach Abzug von Chiller-Eigenbedarf, DoD-Fenster und Wechselrichterverlusten — hinterlegt mit prüfbaren Einheitenzertifikaten.",
				img: "assets/field/li-goodwe-et50-4x-plantroom.jpg",
				certBtn: "Original SGS VDE-AR-N 4110 Zertifikat prüfen",
				netAcTitle: "Reale Energiebilanz am 400-V-Abgang",
				grossLabel: "261 kWh Brutto-DC",
				lossLabel: "− 8,8 % Chiller / DoD / PCS",
				netLabel: "238 kWh nutzbare Netto-AC",
				tiersTitle: "Deutscher Netzanschluss-Entscheidungspfad (PV + BESS)",
				tiers: [
					{
						band: "< 135 kW kumuliert",
						code: "VDE-AR-N 4105",
						note: "Standard-Niederspannung ohne Anlagenzertifikat; bis ≤ 30 kVA / ≤ 44 A ohne zNAS & Wandler.",
					},
					{
						band: "135 - 500 kW (NS)",
						code: "NELEV § 2 Abs. 4",
						note: "Mit zertifizierter Einspeisebegrenzung am 400-V-Netz ohne volles E.15-Anlagenzertifikat realisierbar.",
					},
					{
						band: "> 500 kW / 10-20 kV",
						code: "VDE-AR-N 4110 (E.15)",
						note: "Mittelspannungs-Pfad inkl. SGS-Einheitenzertifikat & Netzsimulationsmodell.",
					},
				],
			},
		},
		architect: {
			toggleOpenBtn:
				"Optionale Vorab-Rechenhilfe öffnen (15-Min-RLM-CSV & Trafo-Check)",
			toggleCloseBtn: "Optionale Vorab-Rechenhilfe einklappen",
			kicker: "LINKER VORAB-ORIENTIERUNG FÜR FACHPLANER (BARLEBEN)",
			title: ["Vorab-Orientierung:", "Lastgang (.csv) & Trafo-Reserve."],
			sub: "Unverbindliches Hilfswerkzeug zur ersten technischen Eingrenzung über unsere 3 Kernmarken vor der verbindlichen Auslegung durch das Linker-Engineering in Barleben.",
			goals: [
				{ id: "peak", label: "15-Min-Lastspitzen", short: "RLM Peak Shaving" },
				{ id: "ev", label: "Ladepark-Puffer", short: "Trafo-Engpass" },
				{ id: "ups", label: "USV-Insel ≤ 20 ms", short: "4-Pol STS Backup" },
				{
					id: "pv14a",
					label: "Gewerbe-PV & § 14a",
					short: "Überschuss-Speicher",
				},
			],
			presetsLabel: "Beispielprofil:",
			csvDropIdle: "15-Min-RLM (.csv) einlesen",
			csvDropActive: "CSV aktiv:",
			trafoLabel: "Trafo-Leistung",
			peakLabel: "Spitzenlast",
			pvLabel: "Bestands-PV",
			filterSts: "≤ 20 ms 4-Pol-STS",
			filterDc: "DC-PV-Hybrid (MPPT)",
			filterQuiet: "TA Lärm ≤ 65 dB",
			kpiSizing: "Netto-AC-Orientierung",
			kpiRule: "Netzregel am NAP",
			kpiPad: "Stellfläche & Masse",
			viewHardware: "Systemlinie & Referenz",
			viewSchematic: "Prinzipbild & Fundament",
			viewRlm: "96-Punkte-RLM-Kurve",
			listHeading: "Passende 3-Marken-Systeme",
			filteredOutPrefix: "Ausgeblendete Linien",
			open8BrandMatrix: "3-Marken-Systemübersicht",
			sendBlueprintBtn: "Eckdaten in Anfrage übernehmen",
			printSheetBtn: "A4-Übersicht drucken",
			padBlueprintTitle: "Richtwert Betonfundament",
			sldTitle: "Prinzipschema Energie- & Messfluss",
			rlmLegendRaw: "Ohne Speicher",
			rlmLegendNet: "Mit Speicher",
			rlmLegendLimit: "Trafo-Limit",
		},
		cinema: {
			kicker: "ECHTE DOKUMENTE & EUROPÄISCHE BAUSTELLEN",
			title: ["Keine Renderings.", "Reale Nachweise."],
			sub: "Fünf ungeschnittene Baustellenaufnahmen aus Europa sowie vier sofort prüfbare Zertifikats- und Auslegungsblätter.",
			liveTag: "EUROPÄISCHE BAUSTELLENPRAXIS",
			videos: [
				{
					label: "20-ft Kranhub",
					loc: "Plzeň, EU — 1.674 kWh L2200-OMNI",
					src: "assets/videos/v5-pylontech-l2200-crane.mp4",
					poster: "assets/videos/v5-pylontech-l2200-crane-poster.jpg",
					cap: "Schwerlastkran-Einbringung eines flüssiggekühlten Pylontech L2200-OMNI 20-Fuß-Speichers",
				},
				{
					label: "10/20-kV-Trafo",
					loc: "Sindelfingen, DE — Kompaktstation",
					src: "assets/videos/v1-de-trafostation-crane.mp4",
					poster: "assets/videos/v1-de-trafostation-crane-poster.jpg",
					cap: "Millimetergenaue Kranmontage einer Kompakt-Mittelspannungsstation in Sindelfingen",
				},
				{
					label: "VDE-Steuerung",
					loc: "Deutschland — Hutschienen-zNAS",
					src: "assets/videos/v2-de-din-control-wiring.mp4",
					poster: "assets/videos/v2-de-din-control-wiring-poster.jpg",
					cap: "Hutschienen-Verdrahtung für zentralen NA-Schutz und RS485-EMS-Koppelrelais",
				},
				{
					label: "MSB-Zählerfeld",
					loc: "Deutschland — Zweirichtungsmessung",
					src: "assets/videos/v3-de-imsys-metering.mp4",
					poster: "assets/videos/v3-de-imsys-metering-poster.jpg",
					cap: "Abnahmefertiger Zählerplatz für § 14a EnWG Zweizonen-Messkonzept",
				},
				{
					label: "Kabel & Fundament",
					loc: "Deutschland — Erdverlegung",
					src: "assets/videos/v4-de-cable-trench.mp4",
					poster: "assets/videos/v4-de-cable-trench-poster.jpg",
					cap: "Erdverlegte Leistungs- und RS485-Steuertrasse zum Betonfundament",
				},
			],
			docs: [
				{
					tag: "ORIGINAL SGS-ZERTIFIKAT",
					title: "VDE-AR-N 4110 Einheitenzertifikat",
					sub: "Prüfbericht & ZEREZ-Grundlage für Gewerbe- & MS-Projekte",
					img: "assets/trust/linker-unit-certificate-vde-ar-n-4110.webp",
				},
				{
					tag: "3-MARKEN-C&I-PLATTFORMEN",
					title: "SAJ CHS2, GoodWe ET/BAT-C & Pylontech L260",
					sub: "Abgestimmte Schrank- und Hybridarchitekturen im Vergleich",
					img: "assets/hardware/three-brands-ci-lineup.webp",
				},
				{
					tag: "TA LÄRM & KRANLASTEN",
					title: "Schallabstände (10-32 m) & Massen",
					sub: "Planungshilfe für Gewerbe- & Mischgebiete",
					img: "assets/hardware/ta-laerm-noise-weight-guide.webp",
				},
				{
					tag: "4-PORT-STS-SCHALTKARTE",
					title: "Umschalttopologie (≤ 4-20 ms) & Bypass",
					sub: "Allpolige Netztrennung und Wartungs-Bypass",
					img: "assets/real/sts-4port-topology-de.webp",
				},
			],
		},
		desk: {
			kicker:
				"LINKER TECHNOLOGY GMBH — DEUTSCHER VERTRAGSPARTNER IN SACHSEN-ANHALT",
			title: ["Direkter Draht", "zu Linker in Barleben."],
			steps: [
				{
					num: "01",
					title: "Projektrahmen übermitteln",
					desc: "Projektland, Trafo-kVA und gewünschte Systemlinien aus GoodWe, SAJ oder Pylontech senden.",
				},
				{
					num: "02",
					title: "ZEREZ- & Kopplungsprüfung",
					desc: "Applikations-Engineering prüft Netto-AC, STS-Portgrenzen, Wandler, TA Lärm und Zertifikate.",
				},
				{
					num: "03",
					title: "Schaltbild & Systemdossier",
					desc: "Dokumentierte Systemzusammenstellung und Zertifikatsmappe für Ihren Fachbetrieb erhalten.",
				},
			],
			gmbhTitle: "Linker Technology GmbH",
			gmbhAddr: "Steinfeldstraße 3, 39179 Barleben (Technologiepark Ostfalen)",
			faqTitle: "Projektrahmen & Rollentrennung",
			faqs: [
				{
					q: "Wer übernimmt Vor-Ort-Montage und VNB-Unterschrift?",
					a: "Linker erstellt und liefert das vorab geprüfte Hardware- und Zertifikatspaket über die Linker Technology GmbH in Barleben. Montage, VNB-Portalanmeldung und Inbetriebnahme erfolgen durch Ihren eingetragenen Elektrofachbetrieb oder EPC.",
				},
				{
					q: "Wo liegen die wichtigsten deutschen Schwellenwerte (30 kVA / 135 kW)?",
					a: "Bis 30 kVA Scheinleistung und ≤ 44 A (z. B. GW29.999K-ETA-G20 oder SAJ CHS2-29.9K-T4-X) entfallen externer zNAS und Wandlermessung. Unter 135 kW kumuliert gilt VDE-AR-N 4105; zwischen 135 und 500 kW eröffnet § 2 Abs. 4 NELEV bei Einspeisebegrenzung einen Weg ohne volles E.15-Anlagenzertifikat.",
				},
				{
					q: "Begleiten Sie Projekte in Österreich, Benelux und im EWR?",
					a: "Ja, inklusive der jeweiligen Ländernachweise (TOR Typ A/B in Österreich, EN 50549-1/-2 für NL-Netcongestie, Synergrid C10/11 in Belgien).",
				},
			],
		},
		form: {
			kicker: "TECHNISCHE PROJEKTANFRAGE (4 FELDER)",
			title: "Systemauslegung anfordern",
			attachedLabel: "Auswahl:",
			scales: [
				{ id: "30-135kw", title: "30 - 135 kW", sub: "50 - 261 kWh (400 V)" },
				{ id: "135-500kw", title: "135 - 500 kW", sub: "260 kWh - 1,2 MWh" },
				{ id: "500kw-5mwh", title: "Ab 500 kW", sub: "1 - 5 MWh+ (10/20 kV)" },
			],
			nameLabel: "1. Name & Unternehmen *",
			namePh: "Dipl.-Ing. T. Becker, Becker Elektro GmbH",
			emailLabel: "2. Geschäftliche E-Mail *",
			emailPh: "t.becker@unternehmen.de",
			countryLabel: "3. Projektland",
			countries: [
				{ code: "DE", label: "Deutschland" },
				{ code: "AT", label: "Österreich" },
				{ code: "NL", label: "Niederlande" },
				{ code: "BE", label: "Belgien" },
				{ code: "CH", label: "Schweiz" },
				{ code: "EU", label: "Weiteres EU-/EWR-Land" },
			],
			notesLabel: "4. Eckdaten (Trafo-kVA / Einsatzziel)",
			notesPh: "z. B. 400 kVA Trafo, 540 kW Lastspitze, 180 kWp Bestands-PV",
			gdpr: "Ich stimme der Verarbeitung meiner Angaben durch die Linker Technology GmbH gemäß Datenschutzerklärung zur Bearbeitung dieser Projektanfrage zu. *",
			submit: "Technische Vorprüfung starten",
			whatsapp: "Direkt per WhatsApp mit Engineering",
			err: "Bitte Name/Unternehmen, geschäftliche E-Mail und Datenschutzzustimmung ausfüllen.",
			okTitle: "Anfrage beim Engineering-Team eingegangen",
			okBody:
				"Ihre Projektdaten wurden erfasst. Unser Applikations-Engineering meldet sich werktags mit einem abgestimmten Topologievorschlag.",
			resetBtn: "Weitere Anfrage erfassen",
			lineDe: "Barleben (DE): +49 174 4276991 — sales@de-linker.com",
			lineEng:
				"Engineering & WhatsApp: +86 133 1289 2178 — chester@de-linker.com",
		},
		footer: {
			legal:
				"Linker Technology GmbH, Steinfeldstraße 3, 39179 Barleben, Deutschland",
			impressum: "Impressum",
			impressumUrl: "/de/impressum/",
			privacy: "Datenschutz",
			privacyUrl: "/de/datenschutz/",
			cookies: "Cookie-Einstellungen",
		},
		modalClose: "Schließen",
	},

	en: {
		langCode: "en",

		nav: {
			entity: "Linker Technology GmbH | Barleben",
			linkerStandard: "Linker Standard",
			scenarios: "Applications",
			portfolio: "System Portfolio",
			risks: "Grid Compliance",
			cinema: "Sites & Proof",
			precheck: "Pre-Check",
			contact: "Project Inquiry",
			cta: "Project Inquiry",
			langToggle: "DE",
		},
		hero: {
			tag: "LINKER TECHNOLOGY GMBH | EUROPEAN B2B SYSTEM INTEGRATION FROM BARLEBEN (30 KW - 5 MWH)",
			h1B: ["Shave Peak Loads.", "Skip Grid Delays."],

			sub: "Linker integrates, pre-verifies, and documents complete C&I solar-plus-storage systems across GoodWe, SAJ, and Pylontech — VDE and ZEREZ verified via our German GmbH base in Barleben.",
			barStep1: "01 / Application",
			barStep2: "02 / System Scale",
			barStep3: "03 / Country",
			barEmailLabel: "04 / Work Email",
			barEmailPh: "name@company.eu",
			barPreviewLabel: "Matched System Line",
			barCtaPortfolio: "24 System Lines",
			barCtaInquire: "Request Review",
			ctaPortfolio: "Browse System Portfolio",
			ctaFilm: "Watch European Sites",
			ctaInquire: "4-Field Inquiry",
			stats: [
				{
					val: "30 kW - 5 MWh",
					lbl: "400 V LV up to 10/20 kV MV",
					detail: "29.999 kVA hybrid to 20-ft block",
				},
				{
					val: "≤ 4 - 20 ms",
					lbl: "4-Pole STS & hybrid backup",
					detail: "All-pole (STS-G10 & SAJ CHS2)",
				},
				{
					val: "3 Core Brands",
					lbl: "GoodWe | SAJ | Pylontech",
					detail: "24 system lines & 180 OEM PDFs",
				},
				{
					val: "Barleben, DE",
					lbl: "Linker Technology GmbH",
					detail: "German GmbH in Saxony-Anhalt",
				},
			],
			assurances: [
				"SGS VDE-AR-N 4110",
				"NELEV § 2(4) Route",
				"EnWG § 14a Two-Zone",
				"Strictly B2B ≥ 30 kW",
			],
			teamBadge: "Linker Application Engineering Barleben",
			heroSiteCaption:
				"Real German C&I sector coupling: 600 kWp rooftop PV, HPC fast chargers & outdoor BESS",
			heroInsetCaption:
				"Barleben Warehouse (39179) — EPAL Staging for Pylontech L260 & GoodWe",
		},
		scenarios: {
			kicker: "FOUR CORE APPLICATIONS — INTEGRATED BY LINKER",
			title: ["Engineered for Real", "Grid Bottlenecks."],
			sub: "Inspect real unedited European jobsite setups alongside the Linker-approved multi-component chains across GoodWe, SAJ, and Pylontech, then request a formal engineering review.",
			filmstripLabel: "Switch Application",
			scenes: [
				{
					id: "peak",
					num: "01",
					goal: "peak",
					badge: "< 100 ms RS485 Closed Loop",
					siteTag:
						"REAL JOBSITE — 3X GOODWE ESA 261 (375 KW / 783 KWH) ON CONCRETE PLINTH",
					title: "15-Min Peak Shaving (RLM)",
					headline:
						"Clamp heavy machinery surges below your transformer ceiling",
					sub: "Split-core CT meters (GM330 / DTSU666) detect motor and furnace spikes in milliseconds, driving SEC3000C or eManager-C1 Pro clusters before the utility 15-minute billing window records a breach.",
					mainImg: "assets/field/goodwe-poland-3x-esa261-factory.jpg",
					insetImg: "assets/real/munich-open-liquid-cabinet.webp",
					insetCaption:
						"Open HV liquid-cooled rack interior (BAT-C / ESA) & STS pairing",
					hardwareImg: "assets/hardware/gw-esa-261.png",
					hardwareName: "GoodWe ESA 125/261 | ETR 100-124.99K + BAT-LCD",
					systemChain: [
						"GW125/261-ESA-LCN-G10",
						"GW124.99K-ETR-G10 + BAT-LCD 261.2",
						"SEC3000C + GM330 CT Meter",
						"SAJ CHS2-50K + CB2-100.3 + eManager-C1 Pro",
					],
					telemetry: [
						{
							label: "Billing Window",
							value: "15 Min",
							delta: "2,500 h StromNEV grid rule",
						},
						{
							label: "Loop Response",
							value: "< 100 ms",
							delta: "Direct RS485 CT feedback",
						},
						{
							label: "Cabinet Pad",
							value: "1.47 m²",
							delta: "VDE 4105 + SGS VDE 4110",
						},
					],
					ctaLabel: "Request RLM Peak-Shaving System Review",
				},
				{
					id: "ev",
					num: "02",
					goal: "ev",
					badge: "HPC & Fleet Feeder Buffer",
					siteTag: "BENELUX & DE EV HUB — OUTDOOR BESS & CHARGING POST ON SITE",
					title: "EV Depot & Feeder Buffer",
					headline:
						"Run DC fast chargers and fleet wallboxes on a constrained feeder",
					sub: "When the DSO caps your connection at 80-160 kW, outdoor liquid-cooled L260-OMNI or ESA 261 cabinets buffer high-power fast chargers while integrating HCA 7-22 kW AC fleet wallboxes.",
					mainImg: "assets/field/nl-sollo-laadplein-bess-1600.webp",
					insetImg: "assets/field/nl-sollo-van-dc-fastcharger-1600.webp",
					insetCaption:
						"Commercial fleet DC fast charging buffered on a constrained feeder",
					hardwareImg: "assets/hardware/pyl-l260.png",
					hardwareName: "Pylontech OPTIMUS L260 | GoodWe ESA + HCA 22K",
					systemChain: [
						"Pylontech OPTIMUS L260-OMNI (1.24 m²)",
						"GoodWe ESA 125/261 + SEC3000C",
						"GoodWe HCA-20 (7 / 11 / 22 kW Wallboxes)",
						"SAJ CHS2-29.9K / 50K + CB2-HV5",
					],
					telemetry: [
						{
							label: "Grid Feeder",
							value: "55-160 kW",
							delta: "Skip multi-year MV trenching",
						},
						{
							label: "Power Boost",
							value: "+125-750 kW",
							delta: "Feeds CCS2 & fleet chargers",
						},
						{
							label: "Pad Footprint",
							value: "from 1.24 m²",
							delta: "EN 50549-1/-2 & VDE ready",
						},
					],
					ctaLabel: "Request EV Feeder-Buffer System Review",
				},
				{
					id: "ups",
					num: "03",
					goal: "ups",
					badge: "4-Pole STS ≤ 4-20 ms",
					siteTag:
						"METAL PLANT EUROPE — 10X SAJ CHS2 + CB2 PARALLEL CASCADE (1 MWH)",
					title: "Sub-20 ms Island Backup",
					headline: "All-pole backup transfer for cold-chain and process lines",
					sub: "Solid-state 4-pole transfer cabinets (GW30K / 60K / 125K-STS-G10 in ≤ 4-10 ms) or built-in 20 ms hybrid cabinets (SAJ CHS2) isolate L1/L2/L3/N cleanly through grid outages.",
					mainImg: "assets/raw/saj-slovenia-10x-chs2-factory.webp",
					insetImg: "assets/field/li-goodwe-et50-4x-plantroom.jpg",
					insetCaption:
						"Plant room build: 4x GoodWe ET hybrids on wire-mesh tray & LV board",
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
							label: "Transfer Speed",
							value: "≤ 4-20 ms",
							delta: "All-pole 3L/N/PE isolation",
						},
						{
							label: "Phase Imbalance",
							value: "100%",
							delta: "3-phase unbalanced loads",
						},
						{
							label: "Enclosure",
							value: "IP21 - IP66",
							delta: "Plant room or outdoor plinth",
						},
					],
					ctaLabel: "Request Backup Continuity System Review",
				},
				{
					id: "mv",
					num: "04",
					goal: "peak",
					mvPreset: true,
					badge: "100-120K PV & 10/20 kV MWh",
					siteTag:
						"MV JOBSITE — LINKER X PYLONTECH 3.3 MWH CONTAINER & COMPACT SKID",
					title: "Commercial PV & MV Containers",
					headline:
						"100-120 kW string PV and 20-ft liquid containers up to 5 MWh+",
					sub: "AC-coupled commercial roofs using GoodWe HT 100-120K string inverters alongside 20-ft liquid-cooled containers (Pylontech L2200/L3300-OMNI & GoodWe Utility) with matched 10/20 kV skids.",
					mainImg: "assets/raw/linker-pylontech-3300-mudsite.webp",
					insetImg: "assets/field/pylontech-slovakia-13mwh-omni.jpg",
					insetCaption:
						"4x Pylontech 20-ft liquid blocks under industrial factory pipe rack",
					hardwareImg: "assets/hardware/gw-utility-20ft-container.webp",
					hardwareName: "Pylontech L2200/L3300-OMNI | GoodWe HT & 20-ft",
					systemChain: [
						"Pylontech L2200 / L3300-OMNI 20-ft (1.67-3.34 MWh)",
						"GoodWe 20-ft Utility BESS Block",
						"GoodWe GW100K-HT / GW120K-HT String PV",
						"Pylontech PowerCube H1/H2/M2A 1000 V Racks",
					],
					telemetry: [
						{
							label: "System Scale",
							value: "1 - 5 MWh+",
							delta: "0.5C continuous duty",
						},
						{
							label: "Grid Voltage",
							value: "10 / 20 kV",
							delta: "VDE-AR-N 4110 (E.15)",
						},
						{
							label: "Cell Thermal",
							value: "ΔT ≤ 2.5 K",
							delta: "Redundant liquid chillers",
						},
					],
					ctaLabel: "Request MWh Container Engineering Review",
				},
			],
		},
		risks: {
			kicker: "ENGINEERED OUT PRIOR TO PROJECT HANDOVER",
			title: ["Three Project Risks.", "Solved by Architecture."],
			sub: "We verify multi-component hardware pairing, EnWG § 14a two-zone metering, and true 400 V Net-AC certification upfront during system engineering.",
			stage1: {
				num: "01",
				tag: "DOCUMENTED 3-BRAND SYSTEM INTEGRATION",
				title:
					"Verified Multi-Component Pairing Across GoodWe, SAJ & Pylontech",
				desc: "From 29.999 kVA threshold twins to indoor plant-room racks, liquid-cooled outdoor cabinets, 4-pole STS boxes, CT smart meters, and parallel EMS controllers, all 24 system lines are cross-audited.",
				matrixBtn: "Inspect All 24 System Lines in Portfolio",
				brands: [
					{
						id: "goodwe",
						brand: "GoodWe (55 SKUs)",
						model:
							"ESA 261 | ETR 80-125K | ET 50-100K | HT | BAT-LCD/AC | Lynx C",
						siteImg: "assets/field/goodwe-poland-3x-esa261-factory.jpg",
						siteLocation:
							"Industrial Facility, Europe — 3x GoodWe ESA 261 (375 kW / 783 kWh)",
						hardwareImg: "assets/hardware/gw-esa-261.png",
						powerBand: "3 - 125 kW PCS | 5 - 261.2 kWh & 20-ft | STS 30-125K",
						gridCerts: "132 hosted PDFs incl. VDE 4105 & SGS VDE 4110",
						padAndNoise: "IP21 rack up to IP66 hybrid | ≤ 45-70 dB(A)",
						summary:
							"Complete ecosystem coverage: ETA-G20 (incl. 29.999 kVA), ET 50-100K, ETR 80-125K, HT 100-120K, BAT-LCD/AC, Lynx C racks, STS-G10, SEC3000C, GM330, and HCA wallboxes.",
					},
					{
						id: "saj",
						brand: "SAJ (34 SKUs)",
						model:
							"CHS2 29.9-50K + CB2 | H2 10-30K-DE + B2 | HS3/HS2 | eManager-C1",
						siteImg: "assets/field/saj-stakk-se-site1.jpg",
						siteLocation: "European Plant Room — 3x SAJ CHS2 Hybrid Cascade",
						hardwareImg: "assets/hardware/saj-chs2.png",
						powerBand: "5 - 50 kW (to 500 kW cascade) | 5 - 100.3 kWh",
						gridCerts: "43 hosted PDFs | VDE 4105 PDF + active ZEREZ 4110",
						padAndNoise: "1.06 m² cabinet or IP65 convection stack",
						summary:
							"All-three-phase commercial and multi-branch lineup: CHS2-29.9K avoids external zNAS & CT cabinet, eManager-C1 Pro coordinates up to 10x CHS2, H2-30K-T3-DE + B2 for silent sites.",
					},
					{
						id: "pylontech",
						brand: "Pylontech & Metering",
						model: "OPTIMUS L260 | PowerCube HV Racks | Force H3 | OMNI 20-ft",
						siteImg: "assets/field/pyl-5x-l260-row.webp",
						siteLocation:
							"European Commercial Site — Pylontech OPTIMUS L260-OMNI Row",
						hardwareImg: "assets/hardware/pyl-l260.png",
						powerBand:
							"10.2 kWh HV stack | 16-42 kWh rack | 260 kWh - 3.34 MWh",
						gridCerts: "EN 50549-1/-2, VDE 2510-50, IEC 62619 + Chint DTSU666",
						padAndNoise: "1.24 m² cabinet | 19-in HV racks | 20-ft ISO",
						summary:
							"Spans narrow 1.24 m² L260-OMNI outdoor cabinets, modular 1,000 V PowerCube rack banks, Force H3 stacks, and liquid-cooled L2200/L3300-OMNI 20-ft containers.",
					},
					{
						id: "thresholds",
						brand: "DE Cutoffs & STS",
						model: "29.999 kVA | 99.99 kVA | 124.99 kVA | STS Port Limits",
						siteImg: "assets/field/de-eibelstadt-solar-ev-bess-aerial.jpg",
						siteLocation:
							"Germany — 600 kWp Commercial PV + HPC Chargers + C&I BESS",
						hardwareImg: "assets/hardware/three-brands-ci-lineup.webp",
						powerBand: "≤ 30 kVA (44 A) | ≤ 100 kW | < 135 kW LV | ≥ 135 kW",
						gridCerts: "ZEREZ verification & mandatory STS port audit",
						padAndNoise: "GW60K-STS (30 kW inv-port!) | GW125K-STS (210 A)",
						summary:
							"Precision matching around German grid cutoffs (GW29.999K-ETA, CHS2-29.9K, GW99.99K-ET, GW124.99K-ETR) with upfront verification of every STS inverter-port ceiling.",
					},
				],
			},
			stage2: {
				num: "02",
				tag: "ENWG § 14A TWO-ZONE METERING",
				title: "EnWG § 14a Compliance Without Throttling Rooftop PV",
				desc: "Clean hardware separation between the DSO dimming box at the public boundary (Zone 1) and your local 50 ms RS485 EMS via SEC3000C, EzManager3000, or eManager-C1 Pro (Zone 2).",
				img: "assets/field/de-eibelstadt-solar-ev-bess-aerial.jpg",
				meterImg: "assets/real/din-meter-3cts.webp",
				meterCaption: "GM330 / DTSU666 bidirectional meter + 3 split-core CTs",
				simTitle: "Interactive § 14a Dimming Test",
				simNormalBtn: "Normal Operation",
				simActiveBtn: "Test Utility 4.2 kW Dimming Signal",
				zone1Label: "Zone 1: Grid-to-BESS Import (Utility)",
				zone1Normal: "85.0 kW permitted",
				zone1Dimmed: "4.2 kW capped (§ 14a active)",
				zone2Label: "Zone 2: Rooftop PV -> BESS (RS485)",
				zone2Value: "185.0 kW (100% unthrottled)",
				statusNoteNormal:
					"No utility curtailment signal: battery absorbs solar surplus and shaves demand spikes.",
				statusNoteDimmed:
					"DSO dimming signal active: external grid import clamps to 4.2 kW while on-site rooftop PV keeps charging at 100%.",
			},
			stage3: {
				num: "03",
				tag: "TRUE 400 V NET-AC & ZEREZ / NELEV",
				title: "Verified Busbar Capacity & Clear VDE Grid Pathway",
				desc: "Every layout is sized on usable 400 V AC energy after liquid-chiller consumption, DoD window, and PCS conversion losses — backed by inspectable SGS certificates.",
				img: "assets/field/li-goodwe-et50-4x-plantroom.jpg",
				certBtn: "Inspect Original SGS VDE-AR-N 4110 Certificate",
				netAcTitle: "Real 400 V Busbar Energy Balance",
				grossLabel: "261 kWh Gross DC",
				lossLabel: "− 8.8% Chiller / DoD / PCS",
				netLabel: "238 kWh Usable Net AC",
				tiersTitle: "German Cumulative Grid-Code Pathway (PV + BESS)",
				tiers: [
					{
						band: "< 135 kW cumulative",
						code: "VDE-AR-N 4105",
						note: "Standard 400 V LV procedure without plant certificate; ≤ 30 kVA / ≤ 44 A avoids zNAS & CT cabinet.",
					},
					{
						band: "135 - 500 kW (LV)",
						code: "NELEV § 2(4)",
						note: "Certified export cap unlocks 400 V LV connection without a full E.15 plant certificate.",
					},
					{
						band: "> 500 kW / 10-20 kV",
						code: "VDE-AR-N 4110 (E.15)",
						note: "Medium-voltage route backed by SGS unit certificate and grid simulation dossier.",
					},
				],
			},
		},
		architect: {
			toggleOpenBtn: "Open Optional Preliminary Sizing & 15-Min RLM CSV Check",
			toggleCloseBtn: "Collapse Optional Utility",
			kicker: "LINKER PRELIMINARY ENGINEERING UTILITY (BARLEBEN)",
			title: ["Preliminary Check:", "RLM Load Curve (.csv) & Feeder."],
			sub: "Non-binding auxiliary tool for initial scoping across our 3 core brands prior to formal system engineering by Linker's Barleben desk.",
			goals: [
				{ id: "peak", label: "15-Min Peak Shaving", short: "RLM Demand Cap" },
				{
					id: "ev",
					label: "EV Fast-Charge Buffer",
					short: "Feeder Congestion",
				},
				{
					id: "ups",
					label: "≤ 20 ms Island Backup",
					short: "4-Pole STS Backup",
				},
				{
					id: "pv14a",
					label: "Commercial PV & § 14a",
					short: "Surplus Shifting",
				},
			],
			presetsLabel: "Sample Profile:",
			csvDropIdle: "Load 15-Min RLM (.csv)",
			csvDropActive: "CSV active:",
			trafoLabel: "Transformer Rating",
			peakLabel: "Peak Load",
			pvLabel: "Existing PV",
			filterSts: "≤ 20 ms 4-Pole STS",
			filterDc: "DC-PV Hybrid (MPPT)",
			filterQuiet: "Low Noise ≤ 65 dB",
			kpiSizing: "Net-AC Estimate",
			kpiRule: "Triggered Grid Rule",
			kpiPad: "Pad & Mass",
			viewHardware: "System Line & Site",
			viewSchematic: "Schematic & Pad",
			viewRlm: "96-Slot RLM Curve",
			listHeading: "Matched 3-Brand Systems",
			filteredOutPrefix: "Excluded Lines",
			open8BrandMatrix: "3-Brand System Overview",
			sendBlueprintBtn: "Attach Estimate to Inquiry",
			printSheetBtn: "Print A4 Summary",
			padBlueprintTitle: "Estimated Concrete Plinth",
			sldTitle: "Power & Metering Flow Schematic",
			rlmLegendRaw: "Raw Load",
			rlmLegendNet: "Shaved Net Import",
			rlmLegendLimit: "Feeder Limit",
		},
		cinema: {
			kicker: "VERIFIED CERTIFICATES & EUROPEAN SITES",
			title: ["Zero Renders.", "Inspectable Proof."],
			sub: "Five unedited European field recordings alongside four high-resolution engineering and certificate sheets.",
			liveTag: "EUROPEAN FIELD REALITY",
			videos: [
				{
					label: "20-ft Crane Lift",
					loc: "Plzeň, EU — 1,674 kWh L2200-OMNI",
					src: "assets/videos/v5-pylontech-l2200-crane.mp4",
					poster: "assets/videos/v5-pylontech-l2200-crane-poster.jpg",
					cap: "Heavy mobile crane rigging of a liquid-cooled Pylontech L2200-OMNI 20-ft BESS container",
				},
				{
					label: "10/20 kV Station",
					loc: "Sindelfingen, DE — Compact MV Skid",
					src: "assets/videos/v1-de-trafostation-crane.mp4",
					poster: "assets/videos/v1-de-trafostation-crane-poster.jpg",
					cap: "Crane placement of a compact MV transformer station in Sindelfingen, Germany",
				},
				{
					label: "VDE NA-Control",
					loc: "Germany — DIN-Rail Central zNAS",
					src: "assets/videos/v2-de-din-control-wiring.mp4",
					poster: "assets/videos/v2-de-din-control-wiring-poster.jpg",
					cap: "DIN-rail control wiring for central NA protection and RS485 EMS interposing relays",
				},
				{
					label: "Sealed Utility Bay",
					loc: "Germany — Two-Zone Utility Bay",
					src: "assets/videos/v3-de-imsys-metering.mp4",
					poster: "assets/videos/v3-de-imsys-metering-poster.jpg",
					cap: "Utility-sealed smart metering bay for EnWG § 14a two-zone compliance",
				},
				{
					label: "Feeder & Plinth",
					loc: "Germany — Underground Conduit",
					src: "assets/videos/v4-de-cable-trench.mp4",
					poster: "assets/videos/v4-de-cable-trench-poster.jpg",
					cap: "Underground power and RS485 conduit run to outdoor concrete pad",
				},
			],
			docs: [
				{
					tag: "ORIGINAL SGS CERTIFICATE",
					title: "VDE-AR-N 4110 Unit Certificate",
					sub: "Accredited test report & MV ZEREZ foundation",
					img: "assets/trust/linker-unit-certificate-vde-ar-n-4110.webp",
				},
				{
					tag: "3-BRAND C&I PLATFORMS",
					title: "SAJ CHS2, GoodWe ET/BAT-C & Pylontech L260",
					sub: "Matched cabinet and hybrid architectures side by side",
					img: "assets/hardware/three-brands-ci-lineup.webp",
				},
				{
					tag: "TA LÄRM & RIGGING GUIDE",
					title: "Acoustic Setbacks (10-32 m) & Rigging Mass",
					sub: "Setback planning sheet for commercial & mixed zones",
					img: "assets/hardware/ta-laerm-noise-weight-guide.webp",
				},
				{
					tag: "4-PORT STS TOPOLOGY",
					title: "Static Transfer Card (≤ 4-20 ms) & Bypass",
					sub: "4-pole island isolation and maintenance bypass diagram",
					img: "assets/real/sts-4port-topology-en.webp",
				},
			],
		},
		desk: {
			kicker: "LINKER TECHNOLOGY GMBH — GERMAN COUNTERPARTY IN SAXONY-ANHALT",
			title: ["Direct Line", "to Linker in Barleben."],
			steps: [
				{
					num: "01",
					title: "Send Project Scope",
					desc: "Share country, feeder kVA, and target lines across GoodWe, SAJ, or Pylontech.",
				},
				{
					num: "02",
					title: "ZEREZ & Pairing Audit",
					desc: "Application engineers verify net AC kWh, STS port limits, CTs, acoustics, and grid certs.",
				},
				{
					num: "03",
					title: "SLD & System Dossier",
					desc: "Receive documented hardware pairing and certificate dossier for your EPC.",
				},
			],
			gmbhTitle: "Linker Technology GmbH",
			gmbhAddr:
				"Steinfeldstraße 3, 39179 Barleben (Ostfalen Technology Park, Germany)",
			faqTitle: "Project Scope & EEA Delivery",
			faqs: [
				{
					q: "Who handles on-site installation and DSO sign-off?",
					a: "Linker engineers and supplies the pre-verified hardware and certificate package through Linker Technology GmbH in Barleben. Local installation, DSO portal filing, and site commissioning stay with your licensed electrical contractor or EPC.",
				},
				{
					q: "Where are the key German grid thresholds (30 kVA / 135 kW)?",
					a: "At or below 30 kVA and ≤ 44 A (such as GW29.999K-ETA-G20 or SAJ CHS2-29.9K-T4-X), external zNAS and CT metering are avoided. Under 135 kW cumulative active power follows VDE-AR-N 4105; between 135 and 500 kW, NELEV § 2(4) enables an export-capped LV route without full E.15 plant certification.",
				},
				{
					q: "Do you supply projects across NL, AT, BE, and the EEA?",
					a: "Yes, complete with national compliance packages (EN 50549-1/-2 for Dutch Netcongestie, TOR Type A/B in Austria, Synergrid C10/11 in Belgium).",
				},
			],
		},
		form: {
			kicker: "TECHNICAL PROJECT INQUIRY (4 FIELDS)",
			title: "Request System Engineering Review",
			attachedLabel: "Selection:",
			scales: [
				{ id: "30-135kw", title: "30 - 135 kW", sub: "50 - 261 kWh (400 V)" },
				{ id: "135-500kw", title: "135 - 500 kW", sub: "260 kWh - 1.2 MWh" },
				{
					id: "500kw-5mwh",
					title: "500 kW - 5 MWh+",
					sub: "1 - 5 MWh+ (10/20 kV)",
				},
			],
			nameLabel: "1. Name & company *",
			namePh: "Jan de Vries, NoordGrid EPC B.V.",
			emailLabel: "2. Work email *",
			emailPh: "j.devries@company.eu",
			countryLabel: "3. Project country",
			countries: [
				{ code: "DE", label: "Germany" },
				{ code: "NL", label: "Netherlands" },
				{ code: "AT", label: "Austria" },
				{ code: "BE", label: "Belgium" },
				{ code: "CH", label: "Switzerland" },
				{ code: "EU", label: "Other EU / EEA country" },
			],
			notesLabel: "4. Site notes (kVA / peak kW / PV)",
			notesPh: "e.g. 400 kVA transformer, 540 kW morning peak, 180 kWp PV",
			gdpr: "I agree that Linker Technology GmbH may process these details under the Privacy Policy to evaluate this technical project inquiry. *",
			submit: "Request Engineering Pre-Check",
			whatsapp: "Message Engineering on WhatsApp",
			err: "Please complete name/company, work email, and privacy consent.",
			okTitle: "Inquiry logged with our engineering desk",
			okBody:
				"Your technical outline is recorded. Our application engineering desk will respond during business hours with a matched topology.",
			resetBtn: "Submit another inquiry",
			lineDe: "Barleben (DE): +49 174 4276991 — sales@de-linker.com",
			lineEng:
				"Engineering & WhatsApp: +86 133 1289 2178 — chester@de-linker.com",
		},
		footer: {
			legal:
				"Linker Technology GmbH, Steinfeldstraße 3, 39179 Barleben, Germany",
			impressum: "Legal Notice (Impressum)",
			impressumUrl: "/imprint/",
			privacy: "Privacy Policy",
			privacyUrl: "/privacy-policy/",
			cookies: "Cookie Settings",
		},
		modalClose: "Close",
	},
};
