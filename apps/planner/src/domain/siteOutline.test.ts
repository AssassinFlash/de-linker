import assert from "node:assert/strict";
import test from "node:test";
import { readSiteOutline } from "./siteOutline.ts";

const outline = [
	[11, 48],
	[11.0001, 48],
	[11.0001, 48.0001],
	[11, 48.0001],
];
const plane = {
	id: 2,
	polygon: outline,
	tilt_deg: 37,
	azimuth_deg: 212,
	area_m2: 103,
};
const reply = {
	schema_version: 1,
	found: true,
	country_code: "DE",
	source: "Survey",
	licence: "Synthetic licence",
	outline,
};
const survey = { ...reply, planes: [plane], preferred_plane_id: 2 };

test("a 2D answer keeps its footprint, never an invented measured slope", () => {
	for (const row of [reply, { ...reply, planes: [] }]) {
		const result = readSiteOutline(row, "DE");
		assert.deepEqual(result?.ring, outline);
		assert.deepEqual(result?.planes, []);
		assert.equal(result?.preferredPlaneId, null);
	}
	assert.equal(
		readSiteOutline(
			{ schema_version: 1, found: false, country_code: "DE" },
			"DE",
		),
		null,
	);
});

test("the outline protocol keeps plane identity and accepts north rounded to 360°", () => {
	const edge = {
		...plane,
		polygon: [...outline, outline[0]],
		azimuth_deg: 360,
	};
	const result = readSiteOutline({ ...survey, planes: [edge] }, "DE");
	assert.deepEqual(result?.planes, [{ ...plane, azimuth_deg: 0 }]);
	assert.equal(result?.preferredPlaneId, 2);
	assert.equal(
		readSiteOutline({ ...reply, planes: [plane] }, "DE")?.preferredPlaneId,
		null,
	);
});

test("mixed-up or malformed outlines cannot turn into selectable roofs", () => {
	const invalid = [
		{ schema_version: true },
		{ country_code: "NL" },
		{ source: " " },
		{ licence: "" },
		{ planes: null },
		{ planes: {} },
		{ outline: [] },
		{
			outline: [
				[1, 2],
				[2, 3],
				[3, 4],
			],
		},
		{ outline: [...outline, outline[2]] },
		{ preferred_plane_id: "2" },
		{ preferred_plane_id: 1 },
		{ preferred_plane_id: 0 },
		{ preferred_plane_id: null },
		{ planes: [plane, plane] },
		{ planes: [null] },
		{ planes: [], preferred_plane_id: 2 },
	];
	for (const extra of invalid)
		assert.throws(
			() => readSiteOutline({ ...survey, ...extra }, "DE"),
			JSON.stringify(extra),
		);
	for (const extra of [
		{ id: "2" },
		{ id: 0 },
		{ id: -3 },
		{ id: 1.5 },
		{ id: Number.MAX_SAFE_INTEGER + 1 },
		{ tilt_deg: 90 },
		{ tilt_deg: -1 },
		{ tilt_deg: "37" },
		{ tilt_deg: null },
		{ azimuth_deg: -1 },
		{ azimuth_deg: 361 },
		{ azimuth_deg: true },
		{ area_m2: 0.99 },
		{ area_m2: 3000.1 },
		{ area_m2: NaN },
		{ area_m2: "103" },
		{ polygon: [] },
		{ polygon: outline.slice(0, 2) },
		{ polygon: [[0, 1, 2], ...outline] },
		{ polygon: [[11, 91], ...outline] },
		{ polygon: [[181, 48], ...outline] },
		{ polygon: [["11", 48], ...outline] },
		{ polygon: [...outline, outline[2]] },
	])
		assert.throws(
			() =>
				readSiteOutline({ ...reply, planes: [{ ...plane, ...extra }] }, "DE"),
			JSON.stringify(extra),
		);
});

test("survey references need both the exact content identifier and a safe publisher link", () => {
	const licence_url = "https://creativecommons.org/licenses/by/4.0/";
	const reference_sha256 = "7".repeat(64);
	const licensed = { ...survey, licence_url, reference_sha256 };
	assert.deepEqual(readSiteOutline(licensed, "DE")?.reference, {
		url: licence_url,
		sha256: reference_sha256,
	});
	assert.equal(readSiteOutline(survey, "DE")?.reference, null);
	for (const invalid of [
		{ licence_url: undefined },
		{ reference_sha256: undefined },
		{ licence_url: "javascript:alert(1)" },
		{ licence_url: "https://u:p@creativecommons.org/licenses/by/4.0/" },
		{ licence_url: "https://creativecommons.org.invalid/licenses/by/4.0/" },
		{ reference_sha256: "7".repeat(63) },
		{ reference_sha256: 5 },
	])
		assert.throws(() => readSiteOutline({ ...licensed, ...invalid }, "DE"));
});
