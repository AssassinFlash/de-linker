import type { EngineeringMatrixTable } from "./types.ts";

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
