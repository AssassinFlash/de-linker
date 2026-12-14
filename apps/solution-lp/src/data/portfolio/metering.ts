import type { PortfolioFamily } from "./types.ts";

export const metering: PortfolioFamily[] = [
	{
		id: "chint-dtsu666",
		brand: "Chint",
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
