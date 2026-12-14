import assert from "node:assert/strict";
import test from "node:test";
import { act } from "react";
import { enter } from "./dom-fixture.mjs";
import {
	equipmentApp,
	makeRun,
	savedSetup,
	untilRun,
} from "./equipment-app.mjs";
import { emptyBrief } from "../src/domain/brief.ts";
import { ApiError } from "../src/data/protocol.ts";
import fixture from "./fixtures/index.ts";

const update = "Update project report";
const increment = "Increase quantity for ESS 5K";
const retry = "Try again";

async function legacyReview(t, rejected) {
	const report = structuredClone(fixture.direct_beam.report_run);
	const search = makeRun(report.project_id, "succeeded", report.revision - 1);
	const candidate = search.result.search.candidates[0];
	const choice = {
		run_id: search.id,
		candidate_id: candidate.id,
		assessment_sha256: candidate.assessment_sha256,
	};
	const selected = candidate.selection;
	const brief = { ...emptyBrief(), system_scope: "new_pv_storage" };
	const quantity = selected.modules_per_stack * selected.parallel_stacks;
	const lines = [
		{
			product_id: selected.inverter_product_id,
			quantity: 1,
			project_id: report.project_id,
			label: "ESS 5K",
		},
		{
			product_id: selected.battery_product_id,
			quantity: quantity + 1,
			project_id: report.project_id,
			label: "Battery HV",
		},
	];
	report.result.has_draft_items = true;
	report.result.report.sections.push({
		id: "bom",
		title: "Selected equipment",
		paragraphs: [],
		rows: [],
		table: {
			columns: ["Quantity", "Product"],
			rows: [
				...lines.map((row) => [String(row.quantity), row.label]),
				...(rejected ? [["Pending", "Battery HV"]] : []),
			],
		},
	});
	const app = await equipmentApp(t, {
		projectId: report.project_id,
		projectRevision: report.revision,
		projectHash: report.manifest.input_sha256,
		reports: [report],
		hash: "#sc-review",
		legacyInputs: { brief, equipment_setup: savedSetup },
		savedRun: search,
		legacyUnavailable: true,
		inputs: {
			brief,
			equipment_setup: selected,
			equipment_candidate: choice,
			inquiry_quantities: {
				[selected.battery_product_id]: {
					planned_purchase: quantity,
					requested: quantity + 1,
				},
			},
		},
		inquiryForm(body) {
			if (body.report_run_id && rejected)
				throw new ApiError(422, "handoff_incomplete");
			const binding =
				report.id +
				":" +
				"4".repeat(32) +
				":11111111-1111-4111-8111-111111111111:" +
				"5".repeat(64);
			return {
				schema_version: 1,
				inquiry_lines: body.report_run_id ? lines : [],
				inquiry_form_html:
					'<form class="linker-inquiry-form" method="post" action="/wp-admin/admin-post.php"><input type="hidden" name="linker_preliminary_project" value="' +
					report.project_id +
					":" +
					report.revision +
					'">' +
					(body.report_run_id
						? '<input type="hidden" name="linker_report_transfer" value="' +
							binding +
							'">'
						: "") +
					'<textarea name="message"></textarea><button type="submit">Send inquiry</button></form>',
			};
		},
	});
	await untilRun(
		() =>
			app.button(update) &&
			app.button(retry)?.matches(":enabled") &&
			(rejected || app.button("Send inquiry")?.matches(":enabled")),
	);
	assert.equal(location.hash, "#sc-review");
	assert.equal(
		app.reads.filter((row) => row.path === "runs/inputs").at(-1).body.run_id,
		search.id,
	);
	assert.equal(
		app.reads.filter((row) => row.path === "inquiry/form").at(-1).body
			.report_run_id,
		report.id,
	);
	assert.ok(app.button(retry).closest(".sc-card[role=alert]"));
	assert.deepEqual(app.requests, []);
	return app;
}

for (const rejected of [false, true]) {
	test(
		(rejected ? "a rejected handoff" : "a retained spare") +
			" waits for the original candidate inputs before rebuilding the report",
		async (t) => {
			const app = await legacyReview(t, rejected);
			if (!rejected) {
				assert.ok(app.button("Send inquiry").matches(":enabled"));
				await enter(
					document.querySelector("[name=message]"),
					"Keep the spare I chose",
				);
			}
			await act(async () => app.button(update).click());
			assert.deepEqual(app.requests, []);
			assert.ok(
				app.button(update).disabled,
				"No ineffective report button during a failed model read",
			);
			if (!rejected) assert.ok(app.button(increment).disabled);
			app.recoverLegacyInputs();
			await act(async () => app.button(retry).click());
			await untilRun(() => app.button(update)?.matches(":enabled"));
			assert.equal(
				app.reads.filter((row) => row.path === "runs/inputs").length,
				2,
			);
			assert.deepEqual(app.requests, []);
			if (!rejected) {
				assert.ok(app.button(increment).matches(":enabled"));
				assert.equal(
					document.querySelector("[name=message]").value,
					"Keep the spare I chose",
				);
			}
			await act(async () => {
				app.button(update).click();
				app.button(update).click();
			});
			await untilRun(() =>
				app.requests.some((row) => row.path === "runs/report"),
			);
			assert.deepEqual(
				app.requests.map((row) => row.path),
				["runs/report"],
			);
			assert.equal(
				app.requests[0].body.expected_revision,
				app.project.revision,
			);
			assert.equal(app.project.inputs.inquiry_quantities["201"].requested, 11);
		},
	);
}

test("a quantity click cannot leave unsaved changes when a model read failed", async (t) => {
	const app = await legacyReview(t, false);
	await act(async () => app.button(increment).click());
	assert.ok(
		app.button("Undo").disabled,
		"No stale edit before report regeneration becomes possible",
	);
	assert.ok(app.button("Send inquiry").matches(":enabled"));
	assert.deepEqual(app.requests, []);
	const before = structuredClone(app.project);
	app.recoverLegacyInputs();
	await act(async () => app.button(retry).click());
	await untilRun(() => app.button(increment)?.matches(":enabled"));
	await act(async () => app.button(increment).click());
	await untilRun(() => app.requests.some((row) => row.path === "runs/report"));
	assert.deepEqual(
		app.requests.map((row) => row.path),
		["projects/revise", "runs/report"],
	);
	const [saved, generated] = app.requests;
	assert.equal(saved.body.expected_revision, before.revision);
	assert.equal(generated.body.expected_revision, before.revision + 1);
	assert.deepEqual(
		saved.body.inputs.equipment_candidate,
		before.inputs.equipment_candidate,
	);
	assert.deepEqual(saved.body.inputs.inquiry_quantities, {
		...before.inputs.inquiry_quantities,
		101: { planned_purchase: 1, requested: 2 },
	});
});
