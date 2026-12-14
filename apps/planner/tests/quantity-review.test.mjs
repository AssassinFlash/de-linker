import assert from "node:assert/strict";
import test from "node:test";
import React, { act } from "react";
import { createRoot } from "react-dom/client";
import { setupDom, until } from "./dom-fixture.mjs";
import fixture from "./fixtures/index.ts";
import { readRun } from "../src/data/planningProtocol.ts";
import { changeEquipment } from "../src/domain/equipment.ts";
import { ProjectReview } from "../src/components/configurator/ProjectReview.tsx";

const product = 42;
const projectId = fixture.geometric_pv.report_run.project_id;
const owned = "a".repeat(64);
function review(t) {
	const dom = setupDom();
	const edits = [];
	const root = createRoot(dom.element);
	t.after(() => dom.dispose(root));
	const saved = [];
	const requests = [];
	const present = async ({
		inputs,
		planned,
		quantity,
		lines,
		transfer = true,
		noteOnly = false,
	}) => {
		const documentRun = structuredClone(fixture.geometric_pv.report_run);
		documentRun.result.has_draft_items = transfer;
		if (planned !== undefined)
			documentRun.result.inquiry_planned_purchases = { 42: planned };
		const run = readRun(documentRun, documentRun.project_id);
		const project = {
			id: run.project_id,
			revision: run.revision,
			inputs,
			title: "Harbour",
		};
		let latest = inputs;
		const editor = {
			session: { query_scope: owned },
			config: { locale: "en" },
			operations: { records: [], busy: false },
			recheck() {},
			client: {
				origin: "https://fixture.invalid",
				isCurrentScope: () => true,
				async query(path, command) {
					requests.push([path, command]);
					return {
						schema_version: 1,
						inquiry_form_html:
							'<form class="linker-inquiry-form" method="post" action="/wp-admin/admin-post.php"><input type="hidden" name="linker_preliminary_project" value="' +
							project.id +
							":" +
							project.revision +
							'">' +
							(transfer
								? '<input type="hidden" name="linker_report_transfer" value="' +
									run.id +
									':owned">'
								: "") +
							'<button type="submit">Send inquiry</button></form>',
						inquiry_lines: lines ?? [
							{
								product_id: product,
								quantity,
								project_id: project.id,
								label: "Rack",
							},
						],
					};
				},
			},
		};
		const page = {
			editor,
			draft: { baseline: project, history: { current: inputs } },
			brief: {},
			results: {
				admitted: true,
				historicalRunQuery: {},
				history: {},
				olderHistory: {},
				earlierReports: [],
				firstCursor: null,
				reportRun: noteOnly ? undefined : run,
			},
			recovery: {
				reportReady: !noteOnly,
				noteOnly,
				currentReport: !noteOnly,
				activeTransferRunId: transfer ? run.id : undefined,
			},
		};
		const proposal = {
			branding: {},
			reportLogo: { current: null },
			generate: async () => {
				saved.push(structuredClone(latest));
			},
		};
		await act(async () =>
			root.render(
				React.createElement(ProjectReview, {
					page,
					proposal,
					edit(update) {
						latest = update(latest);
						edits.push(latest);
						return true;
					},
					editEquipment() {},
					navigate() {},
				}),
			),
		);
		await until(() => dom.element.querySelector(".linker-inquiry-form"));
	};
	const move = async (direction) => {
		const button = dom.element.querySelector(
			'button[aria-label="' + direction + ' quantity for Rack"]',
		);
		assert.ok(button && !button.disabled);
		await act(async () => button.click());
	};
	return { present, move, saved, requests, edits, element: dom.element };
}

test("the buyer can request four after the design catches up with an earlier request for three", async (t) => {
	const previous = {
		inquiry_quantities: { 42: { planned_purchase: 2, requested: 3 } },
	};
	const inputs = changeEquipment(previous, {
		battery_product_id: product,
		modules_per_stack: 3,
		parallel_stacks: 1,
	});
	const app = review(t);
	await app.present({ inputs, planned: 3, quantity: 3 });
	assert.doesNotMatch(
		app.element.textContent,
		/This inquiry does not include the current PDF report/,
	);
	await app.move("Increase");
	assert.deepEqual(app.saved, [
		{
			...inputs,
			inquiry_quantities: { 42: { planned_purchase: 3, requested: 4 } },
		},
	]);
});

test("a reopened legacy report with an ambiguous purchase offers regeneration before editing", async (t) => {
	const inputs = {
		inquiry_quantities: { 42: { planned_purchase: 2, requested: 3 } },
	};
	const app = review(t);
	await app.present({ inputs, quantity: 3 });
	const row = app.element.querySelector(".linker-inquiry-line");
	assert.ok(
		!row.querySelector('button[aria-label="Increase quantity for Rack"]'),
	);
	const refresh = [...row.querySelectorAll("button")].find(
		(button) => button.textContent === "Update project report",
	);
	assert.ok(refresh);
	await act(async () => refresh.click());
	assert.deepEqual(app.edits, []);
	assert.deepEqual(app.saved, [inputs]);
});
test("a malformed purchase override basis cannot enter a saved report", () => {
	for (const [plan, transfer] of [
		[{}, true],
		[null, true],
		[[], true],
		[{ "042": 2 }, true],
		[{ 42: 0 }, true],
		[{ 42: 1.5 }, true],
		[{ 42: "3" }, true],
		[{ 42: 3 }, false],
	]) {
		const run = structuredClone(fixture.geometric_pv.report_run);
		run.result.has_draft_items = transfer;
		run.result.inquiry_planned_purchases = plan;
		assert.throws(() => readRun(run, run.project_id), { status: 502 });
	}
});
test("only lines in this report share a product total, keeping the other demand intact", async (t) => {
	const prior = { 77: { planned_purchase: 4, requested: 6 } };
	const inputs = { inquiry_quantities: prior };
	const app = review(t);
	const line = { product_id: 42, project_id: projectId, label: "Rack" };
	await app.present({
		inputs,
		planned: 3,
		lines: [
			{ ...line, quantity: 1 },
			{
				...line,
				quantity: 5,
				project_id: "b".repeat(32),
				label: "Another project",
			},
			{ ...line, quantity: 2 },
			{
				...line,
				quantity: 2,
				project_id: null,
				cart_key: "manual",
				label: "Manual",
			},
		],
	});
	assert.equal(app.element.querySelectorAll(".linker-inquiry-line").length, 3);
	assert.equal(
		app.element.querySelectorAll(".linker-inquiry-stepper").length,
		1,
	);
	assert.equal(
		app.element.querySelector(".linker-inquiry-stepper span").textContent,
		"3",
	);
	await app.move("Increase");
	assert.deepEqual(app.saved, [
		{
			inquiry_quantities: {
				...prior,
				42: { planned_purchase: 3, requested: 4 },
			},
		},
	]);
	assert.deepEqual(inputs, { inquiry_quantities: prior });
});
test("a preliminary inquiry identifies the other project already in the Woo draft", async (t) => {
	const app = review(t);
	await app.present({
		inputs: {},
		transfer: false,
		lines: [
			{
				product_id: 42,
				quantity: 1,
				label: "Rack",
				project_id: "b".repeat(32),
				project_title: "Factory North",
			},
			{
				product_id: 42,
				quantity: 2,
				label: "Rack",
				project_id: "c".repeat(32),
				project_title: "Factory South",
			},
		],
	});
	assert.equal(app.requests.length, 1);
	assert.equal(app.requests[0][1].report_run_id, undefined);
	const lines = [...app.element.querySelectorAll(".linker-inquiry-line")];
	assert.equal(lines.length, 2);
	assert.match(lines[0].textContent, /Factory North/);
	assert.match(lines[1].textContent, /Factory South/);
	assert.equal(
		app.element.querySelectorAll(".linker-inquiry-stepper").length,
		0,
	);
	assert.match(
		app.element.querySelector(".sc-inquiry-overview").textContent,
		/Solution draft/,
	);
	assert.ok(!app.element.querySelector("[name=linker_report_transfer]"));
	assert.match(
		app.element.querySelector(".sc-inquiry-overview").textContent,
		/This inquiry does not include the current PDF report/,
	);
});
test("an unrelated purchase baseline cannot produce an edit the engine would ignore", async (t) => {
	const app = review(t);
	await app.present({ inputs: {}, planned: 2, quantity: 3 });
	const row = app.element.querySelector(".linker-inquiry-line");
	assert.equal(row.querySelectorAll(".linker-inquiry-stepper").length, 0);
	assert.match(row.textContent, /Update project report/);
});

test("a reopened spare is removed when the buyer returns to the revised plan", async (t) => {
	const app = review(t);
	const inputs = {
		inquiry_quantities: { 42: { planned_purchase: 3, requested: 4 } },
		existing_note: "keep",
	};
	await app.present({ inputs, planned: 3, quantity: 4 });
	await app.move("Decrease");
	assert.deepEqual(app.saved, [{ existing_note: "keep" }]);
});

test("a note-only inquiry never announces a missing report or pretends to transfer products", async (t) => {
	const app = review(t);
	await app.present({ inputs: {}, transfer: false, noteOnly: true, lines: [] });
	assert.equal(app.requests[0][1].report_run_id, undefined);
	assert.doesNotMatch(
		app.element.textContent,
		/This inquiry does not include the current PDF report/,
	);
	assert.equal(
		app.element.querySelectorAll(".linker-inquiry-stepper").length,
		0,
	);
});
