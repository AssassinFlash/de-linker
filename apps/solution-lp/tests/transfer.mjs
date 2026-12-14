import assert from "node:assert/strict";
import { test } from "node:test";
import { runSystemArchitect } from "../src/data/rlmEngine.ts";
import {
	attachEstimate,
	detachEstimate,
	inquiryText,
	selectionText,
} from "../src/data/estimate.ts";

const inputs = {
	country: "DE",
	goal: "peak",
	trafoKva: 400,
	peakKw: 60,
	existingPvKwp: 180,
	requireSts: false,
	requireDcPv: false,
	requireLowNoise: false,
	customSeries: Array(96).fill(30).with(32, 60),
};
const buyer = { notes: "Keep this test comment" };
for (const lang of ["en", "de"]) {
	test(lang + " ignores implicit context in an empty inquiry", () => {
		assert.deepEqual(inquiryText(buyer, "Previous popup context"), {
			attached_blueprint: "",
			notes: buyer.notes,
		});
	});
	for (const goal of ["ups", "peak"]) {
		test(lang + " preserves the inclusive transfer limit for " + goal, () => {
			const site = {
				...inputs,
				country: "AT",
				goal,
				requireSts: goal === "peak",
			};
			const result = runSystemArchitect(site, lang);
			const text = inquiryText({
				...buyer,
				...attachEstimate(lang, site, result, result.primaryMatch),
			});
			assert.match(text.notes, /STS ≤ 20 ms/);
			assert.ok(text.notes.endsWith(buyer.notes));
			assert.ok(result.matched.every(({ system }) => system.supportsSts20ms));
			const reasons = result.disqualified.map(({ reason }) => reason).join(" ");
			assert.doesNotMatch(reasons + result.verdict.routeDetail, /< 20 ms/);
		});
	}
	test(lang + " does not impose a transfer limit on other requests", () => {
		const site = { ...inputs, country: "AT" };
		const result = runSystemArchitect(site, lang);
		const text = inquiryText({
			...buyer,
			...attachEstimate(lang, site, result, null),
		});
		assert.doesNotMatch(text.notes + result.verdict.routeDetail, /20 ms/);
	});
	test(
		lang +
			" replaces automatically attached fields without overwriting buyer text",
		() => {
			const old = runSystemArchitect(inputs, lang);
			const first = {
				...buyer,
				...attachEstimate(lang, inputs, old, old.primaryMatch),
			};
			assert.match(inquiryText(first).notes, /60 kW/);
			const changed = { ...inputs, peakKw: 600, existingPvKwp: 200 };
			const result = runSystemArchitect(changed, lang);
			const chosen = result.primaryMatch;
			const next = {
				...first,
				...attachEstimate(lang, changed, result, chosen),
			};
			const desk = inquiryText(next);
			assert.deepEqual(inquiryText(next, "Previous popup context"), desk);
			assert.match(desk.notes, /600 kW/);
			assert.match(desk.notes, /200 kWp/);
			assert.match(desk.notes, /Keep this test comment/);
			assert.ok(desk.attached_blueprint.includes(chosen.system.model));
			assert.doesNotMatch(desk.notes, /180 kWp|60 kW/);
			const share = selectionText(next.selection);
			assert.match(share, /600 kW/);
			assert.doesNotMatch(share, /·/);
			assert.ok(share.includes(chosen.system.model));
			assert.doesNotMatch(share, /Keep this test comment/);
			assert.deepEqual(inquiryText(detachEstimate(next)), {
				notes: buyer.notes,
				attached_blueprint: "",
			});
		},
	);
	test(
		lang +
			" no-match inquiry asks for review with original site constraints and no product",
		() => {
			const site = {
				...inputs,
				peakKw: 820,
				requireDcPv: true,
				requireLowNoise: true,
			};
			const result = runSystemArchitect(site, lang);
			assert.equal(result.matched.length, 0);
			const form = { ...buyer, ...attachEstimate(lang, site, result, null) };
			const lead = inquiryText(form, "Old model");
			assert.match(lead.notes, /820 kW/);
			assert.match(lead.notes, /MPPT/);
			assert.match(lead.notes, /65 dB/);
			assert.doesNotMatch(
				lead.attached_blueprint,
				/GoodWe|SAJ|Pylontech|Old model/,
			);
		},
	);
}
