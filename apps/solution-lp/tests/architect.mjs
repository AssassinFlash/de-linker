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
			assert.equal(original.series96[0], 18.2);
			const sampled = runSystemArchitect(
				{
					...base,
					customSeries: original.series96,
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
				assert.equal(profile.series96[32], 600);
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
	assert.equal(profile.series96[29], 30);
	assert.deepEqual(
		profile.series96,
		parseRlmCsvText(csv("kW", (i) => (i === 30 ? 60 : 30))).series96,
	);
	assert.equal(
		parseRlmCsvText(csv("Load_kW", (i) => (i === 123 ? 100 : 12), 192))
			.series96[27],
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
