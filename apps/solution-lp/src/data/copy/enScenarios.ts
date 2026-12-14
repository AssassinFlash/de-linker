import type { SiteCopy } from "./types.ts";

export const scenarios: SiteCopy["scenarios"] = {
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
			headline: "Clamp heavy machinery surges below your transformer ceiling",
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
			headline: "100-120 kW string PV and 20-ft liquid containers up to 5 MWh+",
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
};
