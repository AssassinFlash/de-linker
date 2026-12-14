import test from "node:test";
import assert from "node:assert/strict";
import { existsSync } from "node:fs";
import { COPY } from "../src/data/copy.ts";
import {
	ENGINEERING_MATRICES,
	PORTFOLIO_FAMILIES as families,
	familyLabel,
	matchingFamilies,
} from "../src/data/portfolio.ts";

test("the metering filter group never becomes the manufacturer in an inquiry", () => {
	const meters = matchingFamilies("Pylontech", "ems-ev");
	assert.deepEqual(meters.map(familyLabel), ["Chint DTSU666 (80 A)"]);
	assert.equal(meters[0].brand, "Chint");
	assert.equal(
		familyLabel(families.find((f) => f.id === "gw-utility-20ft")),
		"GoodWe 20-ft MWh Block",
	);
	for (const family of families) {
		const value = familyLabel(family);
		assert.ok(value.startsWith(family.brand + " "));
		assert.ok(!value.startsWith(family.brand + " " + family.brand + " "));
		assert.ok(family.models.length > 0);
		for (const image of [family.img, family.fieldImg]) {
			assert.ok(existsSync(new URL("../" + image, import.meta.url)), image);
		}
	}
});

test("all subsystem filters keep the original interleaving and make every family reachable", () => {
	const groups = ["GoodWe", "SAJ", "Pylontech"];
	assert.deepEqual(
		groups.map((brand) => matchingFamilies(brand, "all").length),
		[12, 7, 5],
	);
	assert.equal(new Set(families.map((f) => f.id)).size, 24);
	for (const role of ["all", ...new Set(families.map((f) => f.role))]) {
		const rows = groups.map((brand) => matchingFamilies(brand, role));
		const expected = families.filter((f) => role === "all" || role === f.role);
		assert.deepEqual(rows.flat(), expected);
		const mixed = matchingFamilies("all", role);
		assert.deepEqual(
			mixed,
			Array.from({ length: expected.length }, (_, i) =>
				rows.map((r) => r[i]).filter(Boolean),
			).flat(),
		);
	}
});

test("scene routing and engineering table dimensions stay aligned in both languages", () => {
	const sceneKeys = (locale) =>
		COPY[locale].scenarios.scenes.map((scene) => [
			scene.id,
			scene.goal,
			scene.mvPreset,
			scene.systemChain.length,
			scene.telemetry.length,
		]);
	assert.deepEqual(sceneKeys("en"), sceneKeys("de"));
	assert.deepEqual(
		sceneKeys("en").map(([id]) => id),
		["peak", "ev", "ups", "mv"],
	);
	for (const table of ENGINEERING_MATRICES) {
		assert.equal(table.columns.en.length, table.columns.de.length);
		assert.equal(table.rows.en.length, table.rows.de.length);
		for (const locale of ["de", "en"]) {
			assert.ok(
				table.rows[locale].every(
					(row) => row.length === table.columns[locale].length,
				),
			);
		}
	}
});
