import test from "node:test";
import assert from "node:assert/strict";
import {
	readEntryHints,
	entryInputs,
	productEntryField,
	placedProduct,
} from "./entryHints.ts";
import { readBrief } from "./brief.ts";
import { equipmentDraft } from "./equipment.ts";

test("historical sizing link becomes reviewed project inputs without assuming a country or approved system", () => {
	const hints = readEntryHints(
		new URLSearchParams(
			"annual_kwh=4500&pv_kwp=10.5&phase=3&backup=needed_accessory_ok&plz=SW1A%201AA&step=roof",
		),
	)!;
	const inputs = entryInputs(
		hints,
		"Carried from link",
		"Accessories permitted",
	);
	const brief = readBrief(inputs.brief),
		equipment = equipmentDraft(inputs);
	assert.equal(brief.annual_load.kwh, 4500);
	assert.equal(brief.annual_load.basis, "user_estimate");
	assert.equal(brief.site.location_label, "SW1A 1AA");
	assert.equal(brief.site.country_code, null);
	assert.equal(equipment.pv_dc_kw, 10.5);
	assert.equal(equipment.grid_phase, 3);
	assert.equal(equipment.operating_mode, "backup");
	assert.equal(equipment.inverter_product_id, null);
	assert.equal(hints.roof, true);
	assert.equal(hints.invalid, false);
});

test("ambiguous and invalid link values are rejected individually and cannot overwrite an existing project", () => {
	const params = new URLSearchParams(
		"pv_kwp=10&pv_kwp=20&annual_kwh=-1&phase=3&plz=",
	);
	const hints = readEntryHints(params)!;
	assert.equal(hints.pvKw, null);
	assert.equal(hints.annualKwh, null);
	assert.equal(hints.postalCode, null);
	assert.equal(hints.phase, 3);
	assert.equal(hints.invalid, true);
	params.set("project", "owned-project");
	assert.equal(readEntryHints(params), null);
	assert.equal(readEntryHints(new URLSearchParams()), null);
});

test("a product link is a proposed equipment input, not a roof result or an approval", () => {
	const hints = readEntryHints(
		new URLSearchParams("step=equipment&product_id=1946"),
	)!;
	assert.equal(hints.equipment, true);
	assert.equal(hints.productId, 1946);
	assert.equal(hints.roof, false);
	assert.equal(hints.invalid, false);
	const inverter = entryInputs(hints, "link", "accessory", {
		id: 1946,
		field: "inverter",
	});
	assert.equal(inverter.equipment_selection, undefined);
	assert.equal(
		(inverter.equipment_setup as { inverter_product_id: number })
			.inverter_product_id,
		1946,
	);
	assert.equal(
		(inverter.equipment_setup as { product_revisions?: unknown })
			.product_revisions,
		undefined,
	);
	const battery = entryInputs(hints, "link", "accessory", {
		id: 1954,
		field: "battery",
	});
	assert.equal(
		(battery.equipment_setup as { battery_product_id: number })
			.battery_product_id,
		1954,
	);
	const accessory = entryInputs(hints, "link", "accessory", {
		id: 2100,
		field: "accessory",
	});
	assert.deepEqual(
		(accessory.equipment_setup as { accessory_product_ids: number[] })
			.accessory_product_ids,
		[2100],
	);
});

test("device class places a current product; unknown classes are not inverters", () => {
	const figures = { ac_output_kw_nominal: { value: 5 } };
	assert.equal(productEntryField({ device_class: "inverters" }), "inverter");
	assert.equal(productEntryField({ device_class: "home-storage" }), "battery");
	assert.equal(
		productEntryField({ device_class: "battery-systems" }),
		"battery",
	);
	assert.equal(
		productEntryField({ device_class: "all-in-one-systems" }),
		"inverter",
	);
	assert.equal(
		productEntryField({ device_class: "all-in-one-systems" }),
		"inverter",
	);
	assert.equal(productEntryField({ device_class: "accessories" }), "accessory");
	assert.equal(
		productEntryField({ device_class: "ems-monitoring" }),
		"accessory",
	);
	assert.equal(productEntryField({ device_class: "ev-chargers" }), "accessory");
	assert.equal(productEntryField({ device_class: "unknown" }), null);
	assert.equal(productEntryField({ device_class: "meters" }), null);
	assert.equal(
		placedProduct([{ id: 1946, device_class: "unknown", figures }], 1946),
		null,
	);
	assert.deepEqual(
		placedProduct([{ id: 1946, device_class: "inverters", figures: {} }], 1946),
		{ id: 1946, field: "inverter" },
	);
	assert.equal(
		placedProduct([{ id: 1946, device_class: "inverters", figures: {} }], 999),
		null,
	);
});

test("equipment without a valid product is not a route, and a stray product is refused", () => {
	const equipment = readEntryHints(new URLSearchParams("step=equipment"))!;
	assert.equal(equipment.equipment, false);
	assert.equal(equipment.productId, null);
	assert.equal(equipment.invalid, true);
	const stray = readEntryHints(
		new URLSearchParams("step=roof&product_id=1946"),
	)!;
	assert.equal(stray.roof, true);
	assert.equal(stray.equipment, false);
	assert.equal(stray.productId, null);
	assert.equal(stray.invalid, true);
	const broken = readEntryHints(
		new URLSearchParams("step=equipment&product_id=1946&product_id=1947"),
	)!;
	assert.equal(broken.equipment, false);
	assert.equal(broken.productId, null);
	assert.equal(broken.invalid, true);
	const malformed = readEntryHints(
		new URLSearchParams("step=equipment&product_id=nope"),
	)!;
	assert.equal(malformed.equipment, false);
	assert.equal(malformed.invalid, true);
	assert.equal(
		readEntryHints(new URLSearchParams("step=result"))!.invalid,
		true,
	);
	const zero = readEntryHints(
		new URLSearchParams("step=equipment&product_id=0"),
	)!;
	assert.equal(zero.equipment, false);
	assert.equal(zero.invalid, true);
});

test("retrofit links bring the project scope without inventing equipment or consumption", () => {
	const hints = readEntryHints(new URLSearchParams("scope=storage_addition"));
	assert.ok(hints);
	assert.equal(hints.invalid, false);
	const inputs = entryInputs(hints, "", "");
	assert.equal(
		(inputs.brief as { system_scope: string }).system_scope,
		"storage_addition",
	);
	assert.equal(inputs.equipment_setup, undefined);
});

test("commercial links preserve the selected use and distinguish charging peaks from backup", () => {
	for (const goal of [
		"peak_shaving",
		"self_consumption",
		"ev_buffer",
		"backup",
	]) {
		const hints = readEntryHints(
			new URLSearchParams({ application: "commercial", goal }),
		);
		assert.equal(hints?.commercialGoal, goal);
		assert.equal(
			(entryInputs(hints!, "", "").brief as { project_use: string })
				.project_use,
			"commercial",
		);
	}
});

test("homepage comparison carries a request without assuming a system or choosing a combined market", () => {
	const fromHome = (code: string) => {
		const hints = readEntryHints(
			new URLSearchParams({ compare: "preliminary", home_selection: code }),
		)!;
		assert.equal(hints.invalid, false);
		return entryInputs(hints, "", "");
	};
	const inputs = fromHome("residential.15-60.AT");
	const brief = readBrief(inputs.brief);
	assert.equal(brief.site.country_code, "AT");
	assert.equal(brief.project_use, "residential");
	assert.equal(brief.system_scope, null);
	assert.equal(brief.project_note, "15 – 60 kWh");
	assert.equal(inputs.equipment_setup, undefined);
	assert.equal(
		(inputs.country_rule_inputs as { basis: string }).basis,
		"at_tor_typ_a_max_capacity",
	);

	const region = readBrief(fromHome("business.100-522.NL-BE").brief);
	assert.equal(region.site.country_code, null);
	assert.equal(region.project_use, "commercial");
	assert.match(region.project_note, /100 – 522 kWh · NL \/ BE/);
	assert.equal(
		readBrief(fromHome("utility.1-5.DK").brief).project_note,
		"Utility-scale storage · 1 – 5 MWh+",
	);
	const utility = readEntryHints(
		new URLSearchParams(
			"compare=preliminary&home_selection=utility.100-522.DK",
		),
		"Großspeicher",
	)!;
	const proposal = entryInputs(utility, "", "");
	assert.equal(
		readBrief(proposal.brief).project_note,
		"Großspeicher · 100 – 522 kWh",
	);
	assert.equal(proposal.equipment_setup, undefined);
});

test("homepage choices never edit a saved project or insert arbitrary notes", () => {
	const params = new URLSearchParams(
		"compare=preliminary&home_selection=residential.15-60.AT",
	);
	params.set("project", "existing");
	assert.equal(readEntryHints(params), null);
	params.delete("project");
	for (const value of [
		"residential.15-60.ZZ",
		"utility.text.DE",
		"free text",
	]) {
		params.set("home_selection", value);
		const hints = readEntryHints(params)!;
		assert.equal(hints.invalid, true);
		assert.equal(readBrief(entryInputs(hints, "", "").brief).project_note, "");
	}
	params.append("home_selection", "business.100-522.CH");
	assert.equal(readEntryHints(params)?.invalid, true);
});
