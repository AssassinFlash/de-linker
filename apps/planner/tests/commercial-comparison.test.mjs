import assert from "node:assert/strict";
import test from "node:test";
import { IDBFactory } from "fake-indexeddb";
import React, { act } from "react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { enter, setupDom, until } from "./dom-fixture.mjs";
import fixture from "./fixtures/known-pv-reference.json" with { type: "json" };
import { emptyBrief } from "../src/domain/brief.ts";
import { ApiError } from "../src/data/protocol.ts";

// A full week with two adjacent 100 kW intervals across midnight.
// At 20 kW otherwise, this is 3,400 kWh, including 15 kWh above 70 kW.
const time = (i) =>
	new Date(Date.UTC(2026, 0, 1) + i * 900000)
		.toISOString()
		.replace(".000Z", "Z");
const csv = [
	"time;load",
	...Array.from(
		{ length: 672 },
		(_, i) => time(i) + ";" + (i === 95 || i === 96 ? "100,0" : "20,0"),
	),
].join("\n");
const kind = "search_woo_equipment_v1";
const scope = "3".repeat(64);
const asset = {
	id: "4".repeat(32),
	project_id: fixture.project.id,
	content_sha256: "a".repeat(64),
	metadata_sha256: "b".repeat(64),
	media_type: "application/json",
	purpose: "csv_profile_v1",
	metadata: {},
};
const preview = {
	schema_version: 1,
	evaluation_scope: "profile_interpretation",
	project_id: asset.project_id,
	asset_id: asset.id,
	content_sha256: asset.content_sha256,
	metadata_sha256: asset.metadata_sha256,
	measurement: "gross_load",
	source: {},
	transformations: [],
	summary: {
		start_utc: time(0),
		end_utc: time(672),
		interval_count: 672,
		covered_seconds: 604800,
		span_seconds: 604800,
		gap_seconds: 0,
		gap_count: 0,
		energy_kwh: 3400,
		min_interval_mean_kw: 20,
		max_interval_mean_kw: 100,
		native_max_interval_seconds: 900,
		effective_max_interval_seconds: 900,
		reconstructed_means: false,
	},
	rows: [
		{
			interval_index: 0,
			start_utc: time(0),
			end_utc: time(1),
			interval_mean_kw: 20,
		},
	],
	first_gaps: [],
	gaps_truncated: false,
	next_offset: 1,
};
const demand = {
	model: "profile_physical_bounds_v1",
	controller: "peak_shaving_with_reserve_v1",
	peak_target_kw: 70,
	interval_count: 672,
	horizon_start_utc: time(0),
	horizon_end_utc: time(672),
	completion: "complete",
	work_used: 1,
	work_budget: 100,
	baseline: {
		load_kwh: 3400,
		pv_available_kwh: 0,
		direct_pv_use_kwh: 0,
		grid_import_kwh: 3400,
		grid_export_kwh: 0,
		peak_grid_import_kw: 100,
		over_target_kwh: 15,
	},
};

function search(project, complete) {
	const manifest = {
		...fixture.run.manifest,
		revision: project.revision,
		input_sha256: project.input_sha256,
		context: {
			...fixture.run.manifest.context,
			models: { task: kind },
			parameters: { kind },
			assets: {
				"woo.equipment_inputs": "e".repeat(64),
				"gross_load.raw": asset.content_sha256,
				"gross_load.metadata": asset.metadata_sha256,
			},
		},
	};
	return {
		...fixture.run,
		revision: project.revision,
		manifest,
		state: complete ? "succeeded" : "queued",
		result_sha256: complete ? "c".repeat(64) : null,
		result: complete
			? {
					schema: 1,
					kind,
					project_id: project.id,
					revision: project.revision,
					input_sha256: project.input_sha256,
					manifest_sha256: fixture.run.manifest_sha256,
					runtime_sha256: manifest.context.code_sha256,
					pinned_assets: manifest.context.assets,
					search: {
						demand,
						completion: "exhausted_supported_domain",
						work_used: 1,
						work_budget: 100,
						qualified_count: 0,
						ranking: "not_performed_before_qualification",
						products: [],
						candidates: [],
						coverage: {
							template: "one_converter_one_external_battery_assembly",
							gaps: {},
						},
					},
				}
			: null,
	};
}

test("a commercial project compares a mapped 15-minute load against the chosen limit and reopens the saved result", async (t) => {
	const dom = setupDom();
	globalThis.indexedDB = new IDBFactory();
	const { createRoot } = await import("react-dom/client");
	const { default: ProjectWorkbench } =
		await import("../src/components/configurator/ProjectWorkbench.tsx");
	const brief = emptyBrief();
	let project = {
		...fixture.project,
		title: "Workshop",
		inputs: {
			brief: {
				...brief,
				project_use: "commercial",
				system_scope: "storage_only",
				site: {
					...brief.site,
					country_code: "NL",
					postal_code: "9401 AB",
					location_label: "9401 AB Assen",
					timezone: "Europe/Amsterdam",
				},
				annual_load: { kwh: 380000, basis: "user_estimate", source_note: "" },
			},
		},
	};
	window.history.replaceState(
		null,
		"",
		"?project=" + project.id + "#sc-energy",
	);
	let run = null;
	const sourceReads = [];
	const imports = [],
		comparisons = [];
	const client = {
		isCurrentScope: (value) => value === scope,
		async query(path, body) {
			switch (path) {
				case "projects/runs": {
					if (!run) return { items: [], next: null };
					const { manifest, result, error, ...summary } = run;
					return {
						items: [
							{ ...summary, task_kind: kind, created_at: 1, is_current: true },
						],
						next: null,
					};
				}
				case "profiles/inspect":
					return {
						schema_version: 1,
						evaluation_scope: "csv_structure_only",
						content_sha256: asset.content_sha256,
						delimiter: ";",
						columns: ["time", "load"],
						record_count: 672,
						rows: [{ line: 2, cells: [time(0), "20,0"] }],
						rows_truncated: true,
					};
				case "profiles/csv":
					imports.push(body);
					if (body.mapping.decimal !== ",")
						throw new ApiError(422, "invalid_input");
					return asset;
				case "assets/read":
					sourceReads.push(path);
					return asset;
				case "profiles/preview":
					sourceReads.push(path);
					return preview;
				case "runs/read":
					return run;
				default:
					throw new Error(path);
			}
		},
		async send(path, raw) {
			const command = JSON.parse(raw);
			assert.equal(command.expected_revision, project.revision);
			project = {
				...project,
				inputs: command.inputs,
				revision: project.revision + 1,
			};
			if (path === "projects/revise") return { schema_version: 1, project };
			assert.equal(path, "runs/find-equipment");
			comparisons.push(command.inputs);
			run = search(project, false);
			return { schema_version: 1, project, run };
		},
	};
	const store = {
		read: async () => null,
		candidates: async () => [],
		write: async () => {},
	};
	const session = {
		kind: "guest",
		query_scope: scope,
		claim_pending: false,
		runtime: {
			models: {},
			limits: {
				max_page_size: 30,
				max_json_depth: 32,
				max_body_bytes: 1000000,
				max_csv_bytes: 100000,
			},
		},
	};
	let cache, root;
	async function open() {
		cache = new QueryClient({ defaultOptions: { queries: { retry: false } } });
		root = createRoot(dom.element);
		await act(async () =>
			root.render(
				React.createElement(
					QueryClientProvider,
					{ client: cache },
					React.createElement(ProjectWorkbench, {
						project,
						session,
						client,
						store,
						config: { locale: "en", countries: { NL: "Netherlands" } },
						close: () => true,
						recheck: () => assert.fail("Unexpected session change"),
					}),
				),
			),
		);
	}
	t.after(async () => {
		await dom.dispose(root);
		cache.clear();
		delete globalThis.indexedDB;
	});
	const control = (name, tag = "input") =>
		[...dom.element.querySelectorAll(".sc-energy-demand label")]
			.find((x) => x.textContent.includes(name))
			?.querySelector(tag);
	const choose = async (name, value) => {
		await until(() => control(name, "select")?.matches(":enabled"));
		await act(async () => {
			const field = control(name, "select");
			field.value = value;
			field.dispatchEvent(new Event("change", { bubbles: true }));
		});
		assert.equal(control(name, "select").value, value);
	};
	const button = (text) =>
		[...dom.element.querySelectorAll("button")].find(
			(x) => x.textContent === text,
		);
	const click = (text) => act(async () => button(text).click());
	await open();
	await until(() => button("Compare systems"));
	await choose("Purpose", "peak");
	await choose("Grid connection", "3");
	assert.equal(control("Annual electricity use").value, "380000");
	const file = new File([csv], "meter.csv");
	// The workbench can still be recovering a draft when its inputs first mount.
	// A synthetic change on a disabled picker cannot represent a buyer action.
	await until(() => control("CSV file")?.matches(":enabled"));
	const input = control("CSV file");
	Object.defineProperty(input, "files", { value: [file] });
	await act(async () =>
		input.dispatchEvent(new Event("change", { bubbles: true })),
	);
	await until(() => button("Read CSV columns")?.matches(":enabled"));
	await click("Read CSV columns");
	await choose("Timestamp column", "time");
	await choose("Consumption column", "load");
	await choose("Values represent", "interval_average_kw");
	await choose("Timestamp marks", "start");
	await enter(control("Interval length"), "15");
	await choose("Decimal separator", ".");
	await choose("Data source", "synthetic");
	await enter(control("Source and permission", "textarea"), "Test data");
	await click("Energy calculation");
	await until(() => button("Scenario settings"));
	assert.ok(control("Consumption column", "select")?.closest("[hidden]"));
	await click("Energy profile & CSV");
	assert.equal(
		control("Consumption column", "select")?.value,
		"load",
		"reviewing the detailed scenario must not discard a pending CSV mapping",
	);
	assert.equal(control("Source and permission", "textarea").value, "Test data");
	await click("Use CSV consumption");
	assert.match(
		dom.element.textContent,
		/Check the profile columns, units and time interval/,
	);
	await choose("Decimal separator", ",");
	await click("Use CSV consumption");
	assert.equal(imports.length, 2);
	assert.deepEqual(
		sourceReads,
		["profiles/preview"],
		"the accepted CSV already provided the owned asset and its verified preview",
	);
	const { mapping, content_base64, project_id } = imports[1];
	assert.equal(project_id, project.id);
	assert.equal(Buffer.from(content_base64, "base64").toString(), csv);
	assert.equal(mapping.interval_seconds, 900);
	assert.equal(mapping.timezone, "Europe/Amsterdam");
	assert.equal(mapping.measurement, "gross_load");
	assert.equal(mapping.value_kind, "interval_average_kw");
	assert.equal(mapping.value_column, "load");
	assert.equal(button("Compare systems").disabled, true);
	assert.match(dom.element.textContent, /Enter a grid import target/);
	await enter(control("Target grid import limit"), "70");
	await until(() => !button("Compare systems").disabled);
	assert.match(dom.element.textContent, /Peak in this profile100 kW/);
	await click("Compare systems");
	await until(
		() => comparisons.length === 1 && window.location.hash === "#sc-system",
	);
	const inputs = comparisons[0];
	assert.equal(inputs.brief.site.postal_code, "9401 AB");
	assert.equal(inputs.brief.project_use, "commercial");
	assert.equal(inputs.profile_selections.selected.gross_load, asset.id);
	assert.equal(
		inputs.energy_scenario.controller,
		"peak_shaving_with_reserve_v1",
	);
	const [period] = inputs.energy_scenario.schedule;
	assert.equal(period.start_utc, time(0));
	assert.equal(period.end_utc, time(672));
	assert.equal(period.import_cap_kw, 70);
	assert.equal(period.pv_enabled, false);
	assert.equal(inputs.equipment_setup.grid_phase, 3);
	await act(async () => root.unmount());
	cache.clear();
	run = search(project, true);
	await open();
	await until(() => dom.element.textContent.includes("Your demand profile"));
	assert.match(dom.element.textContent, /Electricity use3,400 kWh/);
	assert.match(dom.element.textContent, /Target grid import limit70 kW/);
	assert.match(
		dom.element.textContent,
		/Grid import peak without storage100 kW/,
	);
	assert.doesNotMatch(dom.element.textContent, /Sized storage/);
	assert.equal(comparisons.length, 1);
});
