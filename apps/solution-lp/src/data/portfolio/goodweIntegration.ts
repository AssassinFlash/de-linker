import type { PortfolioFamily } from "./types.ts";

export const goodweIntegration: PortfolioFamily[] = [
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
];
