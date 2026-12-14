import assert from "node:assert/strict";
import test from "node:test";
import { register } from "node:module";
import React, { act } from "react";
import { createRoot } from "react-dom/client";
import { IDBFactory } from "fake-indexeddb";
import { deferred, enter, setupDom, until } from "./dom-fixture.mjs";
import { ApiError } from "../src/data/protocol.ts";
import { emptyBrief } from "../src/domain/brief.ts";
import fixture from "./fixtures/index.ts";

register("./map-library-loader.mjs", import.meta.url);

const absent = "This inquiry does not include the current PDF report.";
const update = "Update project report";
const reload = "Load inquiry form again";
const button = (text) =>
	[...document.querySelectorAll("button")].find(
		(node) => node.textContent.trim() === text && !node.closest("[hidden]"),
	);

async function open(
	t,
	{
		preliminary = false,
		retry,
		pdfFailure = false,
		error = new ApiError(422, "handoff_incomplete"),
	} = {},
) {
	const dom = setupDom();
	const root = createRoot(dom.element);
	const previous = Object.getOwnPropertyDescriptor(globalThis, "indexedDB");
	globalThis.indexedDB = new IDBFactory();
	t.after(async () => {
		await dom.dispose(root);
		if (previous) Object.defineProperty(globalThis, "indexedDB", previous);
		else delete globalThis.indexedDB;
	});
	const { SessionBoundary } =
		await import("../src/components/SessionBoundary.tsx");
	const { Workspace } = await import("../src/components/Workspace.tsx");
	if (preliminary)
		await import("../src/components/configurator/PreliminaryProject.tsx");
	else await import("../src/components/configurator/ProjectWorkbench.tsx");
	const issued = structuredClone(fixture.direct_beam.report_run);

	issued.result.has_draft_items = true;
	issued.result.report.sections.push({
		id: "bom",
		title: "Selected equipment",
		paragraphs: [],
		rows: [],
		table: {
			columns: ["Quantity", "Product"],
			rows: [
				["3", "Rack"],
				["Pending", "Rack"],
			],
		},
	});
	const project = {
		id: issued.project_id,
		revision: issued.revision,
		title: "Harbour",
		input_sha256: issued.manifest.input_sha256,
		inputs: { brief: { ...emptyBrief(), system_scope: "storage_only" } },
	};
	const refreshed = structuredClone(issued);
	refreshed.id = "4".repeat(32);
	refreshed.result.has_draft_items = false;
	const scope = "a".repeat(64);
	if (!preliminary && !retry)
		window.sessionStorage.setItem(
			"linker-preliminary-inquiry",
			JSON.stringify({
				scope,
				projectId: project.id,
				fields: { message: "Please retain my equipment" },
			}),
		);
	const session = {
		kind: "guest",
		cookie_confirmed: true,
		claim_pending: false,
		query_scope: scope,
		runtime: {
			models: { report: "planning_report_v1" },
			limits: {
				max_body_bytes: 1000000,
				max_page_size: 30,
				max_json_depth: 32,
			},
		},
	};
	history.replaceState(
		null,
		"",
		"/workspace/?project=" +
			project.id +
			(retry
				? "&guided=inquiry&run=" +
					issued.id +
					"&retry_revision=" +
					project.revision +
					"&linker_inquiry_retry=" +
					retry
				: "") +
			(preliminary ? "#sc-preliminary-review" : "#sc-review"),
	);
	const reads = [],
		writes = [],
		downloads = [];
	const dispatch = deferred();
	const entry = (run) => ({
		id: run.id,
		project_id: run.project_id,
		revision: run.revision,
		manifest_sha256: run.manifest_sha256,
		result_sha256: run.result_sha256,
		state: run.state,
		is_current: true,
		created_at: 1730000000,
		task_kind: "planning_report_v1",
	});
	const client = {
		origin: location.origin,
		invalidate() {},
		async bootstrap() {
			return session;
		},
		async probeScope() {
			return scope;
		},
		isCurrentScope: (key) => key === scope,
		async query(path, body) {
			if (path === "projects/read") return structuredClone(project);
			if (path === "projects/runs")
				return { items: preliminary ? [] : [entry(issued)], next: null };
			if (path === "runs/read")
				return structuredClone(body.run_id === issued.id ? issued : refreshed);
			if (path === "products/current")
				return { schema_version: 1, provider: "woocommerce", products: [] };
			if (path !== "inquiry/form") throw new ApiError(404, "not_found");
			reads.push(body);
			if (body.report_run_id === issued.id) throw error;
			return {
				schema_version: 1,
				inquiry_lines: [
					{
						product_id: 42,
						label: "Rack",
						quantity: 2,
						project_id: "b".repeat(32),
						project_title: "Other factory",
					},
				],
				inquiry_form_html:
					'<form class="linker-inquiry-form" method="post" action="/wp-admin/admin-post.php"><input type="hidden" name="linker_preliminary_project" value="' +
					project.id +
					":" +
					project.revision +
					'"><textarea name="message"></textarea><button type="submit">Send inquiry</button></form>',
			};
		},
		async send(path, body) {
			writes.push({ path, body: JSON.parse(body) });
			assert.equal(path, "runs/report");
			await dispatch.promise;
			return structuredClone(refreshed);
		},
		async reportPdf(id, asset) {
			assert.equal(id, project.id);
			assert.equal(asset, refreshed.result.prepared_asset.id);
			if (pdfFailure) throw new ApiError(502, "report_download_failed");
			return new Blob(["pdf"]);
		},
	};
	window.HTMLAnchorElement.prototype.click = function () {
		downloads.push(this.download);
	};
	const config = {
		baseUrl: location.origin + "/api/",
		nonceUrl: location.origin + "/nonce",
		locale: "en",
		countries: {},
	};
	const store = {
		async read() {
			return null;
		},
		async readProfileImports() {
			return [];
		},
		async candidates() {
			return [];
		},
		async write() {},
	};
	await act(async () =>
		root.render(
			React.createElement(SessionBoundary, { client }, (current, recheck) =>
				React.createElement(Workspace, {
					session: current,
					recheck,
					client,
					store,
					config,
				}),
			),
		),
	);
	await until(() =>
		preliminary
			? button("Download PDF")?.matches(":enabled") && button("Send inquiry")
			: button(reload) || button(update),
	);
	return { reads, writes, downloads, dispatch, project, issued };
}

test("a rejected legacy subtotal offers one explicit report update before a form exists", async (t) => {
	const app = await open(t);
	assert.equal(location.hash, "#sc-review");
	assert.equal(app.reads.at(-1).report_run_id, app.issued.id);
	assert.ok(!button("Send inquiry")?.matches(":enabled"));
	assert.deepEqual(app.writes, []);
	await until(() => button(update)?.matches(":enabled") || button(reload));
	const refresh = button(update);
	assert.ok(
		refresh?.matches(":enabled"),
		"The buyer can rebuild the rejected report",
	);
	assert.equal(button(reload), undefined);
	const stale = document.querySelector("form.linker-inquiry-form");
	if (stale) {
		const submit = new Event("submit", { bubbles: true, cancelable: true });
		await act(async () => {
			stale.dispatchEvent(submit);
		});
		assert.ok(submit.defaultPrevented);
	}
	await act(async () => {
		refresh.click();
		refresh.click();
	});
	await until(() => app.writes.length > 0);
	assert.equal(app.writes.length, 1);
	assert.equal(app.writes[0].path, "runs/report");
	assert.equal(app.writes[0].body.expected_revision, app.project.revision);
	assert.ok(!button(update)?.matches(":enabled"));
	await act(async () => app.dispatch.resolve());
	await until(() => button("Send inquiry")?.matches(":enabled"));
	assert.equal(
		document.querySelector("[name=message]").value,
		"Please retain my equipment",
	);
	assert.equal(app.reads.at(-1).report_run_id, undefined);
	assert.match(
		document.querySelector(".sc-inquiry-overview").textContent,
		/Other factory/,
	);
	assert.ok(document.body.textContent.includes(absent));
	assert.equal(app.writes.length, 1);
});

for (const error of [
	new ApiError(422, "invalid_input"),
	new ApiError(503, "handoff_incomplete"),
]) {
	test(
		"a distinct form error retains the native retry (" +
			error.status +
			", " +
			error.code +
			")",
		async (t) => {
			const app = await open(t, { error });
			assert.equal(button(update), undefined);
			const attempts = app.reads.length;
			await act(async () => button(reload).click());
			await until(() => app.reads.length === attempts + 1);
			assert.deepEqual(app.reads.at(-1), app.reads[attempts - 1]);
			assert.deepEqual(app.writes, []);
		},
	);
}

test("a downloaded preliminary PDF is absent from an inquiry with another project's draft", async (t) => {
	const app = await open(t, { preliminary: true });
	assert.equal(location.hash, "#sc-preliminary-review");
	const form = document.querySelector("form.linker-inquiry-form");
	const message = form.querySelector("textarea");
	await enter(message, "Keep my draft");
	const summary = document.querySelector(".sc-inquiry-overview");
	assert.match(summary.textContent, /Other factory/);
	assert.ok(!summary.textContent.includes(absent));
	const attempts = app.reads.length;
	await act(async () => button("Download PDF").click());
	await until(() => app.writes.length === 1);
	assert.ok(!summary.textContent.includes(absent));
	await act(async () => app.dispatch.resolve());
	await until(() => app.downloads.length === 1);
	assert.ok(
		summary.textContent.includes(absent),
		"The current report was downloaded, not attached",
	);
	assert.equal(app.reads.length, attempts);
	assert.equal(app.reads.at(-1).report_run_id, undefined);
	assert.equal(document.querySelector("form.linker-inquiry-form"), form);
	assert.equal(message.value, "Keep my draft");
	assert.ok(!form.querySelector("[name=linker_report_transfer]"));
	assert.match(summary.textContent, /Other factory/);
	assert.equal(app.writes.length, 1);
	assert.equal(app.writes[0].path, "runs/report");
});

test("a native retry stays bound to its original receipt and report", async (t) => {
	const retry = "11111111-1111-4111-8111-111111111111";
	const app = await open(t, { retry });
	assert.equal(app.reads.at(-1).retry, retry);
	assert.equal(button(update), undefined);
	const previous = app.reads.at(-1);
	const attempts = app.reads.length;
	await act(async () => button(reload).click());
	await until(() => app.reads.length === attempts + 1);
	assert.deepEqual(app.reads.at(-1), previous);
	assert.equal(app.writes.length, 0);
});

test("a failed PDF read does not signal a completed preliminary export", async (t) => {
	const app = await open(t, { preliminary: true, pdfFailure: true });
	await act(async () => button("Download PDF").click());
	await until(() => app.writes.length === 1);
	await act(async () => app.dispatch.resolve());
	await until(() => document.querySelector(".sc-export-strip [role=alert]"));
	assert.deepEqual(app.downloads, []);
	assert.ok(!document.body.textContent.includes(absent));
	assert.match(
		document.querySelector(".sc-inquiry-overview").textContent,
		/Other factory/,
	);
});
