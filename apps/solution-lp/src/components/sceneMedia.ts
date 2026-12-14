interface HotspotDef {
	xPct: number;
	yPct: number;
	note: { de: string; en: string };
}
export interface SceneMedia {
	videoCinemaIdx: number;
	videoTag: { de: string; en: string };
	hotspots: HotspotDef[];
	hardwareTrio: {
		// A photo marker requires a matching named device in the scene evidence.
		hotspotNumber?: number;
		img: string;
		name: string;
		spec: { de: string; en: string };
	}[];
}

const SCENE_MULTIMEDIA: Record<string, SceneMedia> = {
	peak: {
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
				hotspotNumber: 1,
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

export function mediaForScene(id: string): SceneMedia | undefined {
	// Never borrow another installation's equipment if editorial data gains a new scene.
	return Object.hasOwn(SCENE_MULTIMEDIA, id) ? SCENE_MULTIMEDIA[id] : undefined;
}
