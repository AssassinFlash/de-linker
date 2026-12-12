import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { test } from "node:test";
import { parseRlmCsvText, runSystemArchitect } from "../src/data/rlmEngine.ts";

function template(name) {
	return readFileSync(
		new URL(
			"../../../plugins/linker-commerce/data/engineering-toolkit/" + name,
			import.meta.url,
		),
		"utf8",
	);
}

const base = {
	goal: "peak",
	country: "DE",
	trafoKva: 400,
	peakKw: 820,
	existingPvKwp: 180,
	requireSts: false,
	requireLowNoise: false,
	requireDcPv: false,
	customSeries: Array.from({ length: 96 }, (_, i) =>
		i === 32 || i === 33 ? 820 : 410,
	),
};

for (const [lang, file, sep] of [
	["en", "linker-load-profile-template-15min-en.csv", ","],
	["de", "linker-vorlage-lastgang-15min-de.csv", ";"],
]) {
	test(
		lang +
			" official template reads imported power and preserves the original decimals",
		() => {
			const csv = template(file);
			const original = parseRlmCsvText(csv);
			assert.equal(original.detectedPeakKw, 74.2);
			assert.equal(original.readingsKw[0], 18.2);
			const sampled = runSystemArchitect(
				{
					...base,
					customSeries: original.readingsKw,
					peakKw: original.detectedPeakKw,
				},
				lang,
			);
			assert.equal(sampled.series[0].rawKw, 18.2);
			for (const exported of [null, 0, 40]) {
				const modified = csv
					.trimEnd()
					.split(/\r?\n/)
					.map((line, i) => {
						const fields = line.split(sep);
						if (!i)
							return exported === null ? fields.slice(0, 3).join(sep) : line;
						return [
							...fields.slice(0, 2),
							i === 33 ? 600 : 120,
							...(exported === null ? [] : [exported, ""]),
						].join(sep);
					})
					.join("\n");
				const profile = parseRlmCsvText(modified);
				assert.equal(profile.detectedPeakKw, 600);
				assert.equal(profile.readingsKw[32], 600);
			}
		},
	);
}

const csv = (header, reading, size = 96) =>
	[
		"Time;" + header,
		...Array.from({ length: size }, (_, i) => {
			const time =
				String(Math.floor(i / 4) % 24).padStart(2, "0") +
				":" +
				["00", "15", "30", "45"][i % 4];
			return time + ";" + reading(i);
		}),
	].join("\n");

test("uses the unit of the import column even with export and quoted text", () => {
	const profile = parseRlmCsvText(
		csv(
			"Export_kW;Import_kWh;Comment",
			(i) => '60;"' + (i === 30 ? "15" : "7,5") + '";"measured; 400"',
		),
	);
	assert.equal(profile.detectedPeakKw, 60);
	assert.equal(profile.readingsKw[29], 30);
	assert.deepEqual(
		profile.readingsKw,
		parseRlmCsvText(csv("kW", (i) => (i === 30 ? 60 : 30))).readingsKw,
	);
	assert.equal(
		parseRlmCsvText(csv("Load_kW", (i) => (i === 123 ? 100 : 12), 192))
			.readingsKw[123],
		100,
	);
});

test("rejects incomplete, shifted, ambiguous and invalid readings instead of inventing a day", () => {
	for (const sample of [
		csv("Load_kW", () => 20, 24),
		csv("Load_kW", () => 20, 97),
		csv("Load_kW", () => 20).replace("12:15", "12:30"),
		csv("Load_kW", () => 20).replace("12:15", "12:18"),
		csv("Load_kW", () => 0),
		csv("Export_kW", () => 40),
		csv("Load_kW;Load_kW", () => "40;55"),
		csv("Import_kW;Export_kW", (i) => (i === 4 ? "oops;20" : "100;20")),
		csv("Import_kW;Export_kW", (i) => (i === 4 ? ";20" : "100;20")),
		csv("Import_kW;Export_kW", (i) => (i === 4 ? "-25;20" : "100;20")),
	])
		assert.equal(parseRlmCsvText(sample), null, sample.slice(0, 26));
});

test("projects annual hours from the same post-shave curve and avoids tariff claims", () => {
	for (const lang of ["en", "de"]) {
		const result = runSystemArchitect(base, lang);
		// 352 kW every quarter-hour after capping, including the two 820 kW peaks.
		assert.ok(result.series.every((point) => point.netKw === 352));
		assert.equal(result.fullLoadHoursEst, 8760);
		assert.doesNotMatch(result.verdict.stromNev2500hNote, /StromNEV|2[,.]500/i);
	}
});

test("an excluded system cannot become an estimate when there is no DC match", () => {
	for (const lang of ["en", "de"]) {
		const result = runSystemArchitect({ ...base, requireDcPv: true }, lang);
		assert.ok(result.disqualified.some((item) => item.system.tier === "mv"));
		assert.deepEqual(
			result.matched.map((item) => item.system.id),
			[],
		);
		assert.equal(result.primaryMatch, null);
	}
});

test("matched systems meet both the kW and kWh targets within published cluster size", () => {
	const result = runSystemArchitect(
		{ ...base, peakKw: 420, customSeries: Array(96).fill(400).with(32, 420) },
		"en",
	);
	assert.equal(result.recNetKwh, 1331);
	assert.ok(result.matched.length > 0);
	for (const item of result.matched) {
		assert.ok(item.totalNetKwh >= result.recNetKwh, item.system.id);
		assert.ok(item.totalKw >= result.recPowerKw);
		assert.ok(item.units <= item.system.maxUnits);
	}
});

test("a flat load beyond the largest cluster has no fabricated match", () => {
	const result = runSystemArchitect(
		{ ...base, peakKw: 9000, customSeries: Array(96).fill(9000) },
		"en",
	);
	assert.equal(result.matched.length, 0);
	assert.equal(result.primaryMatch, null);
});

test("never substitutes another channel for an unsupported or ambiguous grid import", () => {
	for (const [labels, values] of [
		["Import_W;PV_Power_kW", "600000;35"],
		["Import_MW;Load_kW", "0.6;35"],
		["Wirkleistung_Bezug_W;Leistung_kW", "600000;35"],
		["Import_W;Import_kW", "600000;35"],
		["PV_Power_kW", "35"],
		["PV_Leistung_kW;Export_kW", "35;20"],
	])
		assert.equal(parseRlmCsvText(csv(labels, () => values)), null, labels);
	assert.equal(
		parseRlmCsvText(csv("PV_Power_kW;Import_kW", () => "35;600"))
			.detectedPeakKw,
		600,
	);
});

test("sizes for every measured day even when the peak and largest energy deficit occur on different days", () => {
	for (const swap of [false, true]) {
		const profile = parseRlmCsvText(
			csv(
				"Import_kW",
				(i) => (i < 96 !== swap ? (i % 96 === 32 ? 600 : 160) : 500),
				192,
			),
		);
		const result = runSystemArchitect(
			{
				...base,
				existingPvKwp: 0,
				customSeries: profile.readingsKw,
				peakKw: profile.detectedPeakKw,
			},
			"en",
		);
		// 500 - 352 = 148 kW for 24 hours, with 15% reserve = 4084.8 kWh.
		assert.equal(result.recNetKwh, 4085);
		assert.equal(result.recPowerKw, 270);
		assert.equal(result.series.length, 96);
		assert.equal(result.series[32].rawKw, 600);
		assert.equal(result.days, 2);
		assert.equal(result.peakDay, swap ? 2 : 1);
		assert.equal(result.capacityDay, swap ? 1 : 2);
		assert.ok(result.primaryMatch.totalNetKwh >= 4085);
		// First day net = 80 × 160 + 15 × (160 + 95) + 352. Second day = 96 × 352.
		assert.equal(
			result.fullLoadHoursEst,
			Math.round(((16977 + 33792) / 192 / 352) * 8760),
		);
	}
});

test("a capacity-driven tier below 500 kW does not assert the power threshold or statutory approval", () => {
	for (const lang of ["en", "de"]) {
		const result = runSystemArchitect(
			{
				...base,
				existingPvKwp: 0,
				peakKw: 500,
				customSeries: Array(96).fill(500),
			},
			lang,
		);
		assert.equal(result.recNetKwh, 4085);
		assert.equal(result.recPowerKw, 160);
		assert.match(result.verdict.routeTitle, /4[.,]?085 kWh/);
		assert.match(result.verdict.routeTitle, /160 kW\b/);
		assert.doesNotMatch(
			JSON.stringify(result.verdict),
			/500 kW|Mandatory|Pflicht|ZEREZ OK|E\.15/,
		);
	}
});
