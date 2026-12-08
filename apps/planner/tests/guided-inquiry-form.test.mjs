import assert from "node:assert/strict";
import test from "node:test";
import React, { act } from "react";
import { deferred, setupDom, until } from "./dom-fixture.mjs";

test("a selected report shows the quantities to send in the only inquiry form", async (t) => {
	const fixture = setupDom();
	const { createRoot } = await import("react-dom/client");
	const root = createRoot(fixture.element);
	t.after(() => fixture.dispose(root));
	const { ReviewInquiry } =
		await import("../src/components/configurator/ReviewInquiry.tsx");
	const { ReportContent } =
		await import("../src/components/configurator/ReviewProposal.tsx");
	const { emptyBrief } = await import("../src/domain/brief.ts");
	const brief = emptyBrief();
	const project = {
		id: "2".repeat(32),
		revision: 3,
		inputs: {
			existing_system: {
				schema_version: 1,
				name: "Installed inverter",
				inverter_power_kw: 3,
				keep_inverter: true,
			},
			brief: {
				...brief,
				system_scope: "storage_addition",
				site: { ...brief.site, country_code: "NL", location_label: "Utrecht" },
				annual_load: { ...brief.annual_load, kwh: 6412 },
			},
		},
	};
	const reportRunId = "3".repeat(32);
	const binding =
		reportRunId +
		":" +
		"4".repeat(32) +
		":11111111-1111-4111-8111-111111111111:" +
		"5".repeat(64);
	const requests = [];
	const client = {
		origin: "https://fixture.invalid",
		isCurrentScope: () => true,
		async query(path, input) {
			requests.push([path, input]);
			return {
				schema_version: 1,
				inquiry_form_html: `<form class="linker-inquiry-form" method="post" action="/wp-admin/admin-post.php">
					<input type="hidden" name="linker_preliminary_project" value="${project.id}:3">
					<input type="hidden" name="linker_report_transfer" value="${binding}">
					<input name="name"><input name="email"><textarea name="message"></textarea>
                    <button type="submit">Send inquiry</button></form>`,
				inquiry_project_facts: [
					{ label: "Location", value: "Utrecht, NL" },
					{ label: "Annual electricity use", value: "6412 kWh" },
					{ label: "Continuous discharge power", value: "5 kW" },
				],
				inquiry_lines: [
					{
						product_id: 42,
						label: "Selected inverter",
						sku: "INV-42",
						quantity: 4,
						project_id: project.id,
					},
					{
						product_id: 55,
						label: "Existing draft cable",
						product_url: "https://fixture.invalid/product/cable/",
						image_url: "https://fixture.invalid/uploads/cable.png",
						highlight: "Outdoor DC cable",
						quantity: 2,
						project_id: null,
					},
				],
				inquiry_changes: [
					{ product_id: 42, label: "Selected inverter", before: 2, after: 4 },
				],
			};
		},
	};
	const show = () =>
		act(async () =>
			root.render(
				React.createElement(ReviewInquiry, {
					project,
					reportRunId,
					equipmentDetails: React.createElement(ReportContent, {
						section: {
							id: "bom",
							title: "Bill of materials",
							rows: [],
							paragraphs: [],
							table: {
								columns: ["Quantity", "Product", "Reference", "Supply scope"],
								rows: [
									["4 pc", "Selected inverter", "INV-42", "Selected equipment"],
									[
										"1 pc",
										"Installed inverter",
										"INV-42",
										"Retained equipment",
									],
									[
										"—",
										"Selected battery",
										"BAT-55",
										"Confirm the required quantity in your inquiry",
									],
								],
							},
						},
					}),
					direction: "storage_addition",
					client,
					scope: "owned",
					locale: "en",
					active: true,
					changeSelection() {},
					recheck() {},
				}),
			),
		);
	await show();
	await until(() => fixture.element.querySelector(".linker-inquiry-form"));
	assert.deepEqual(requests, [
		[
			"inquiry/form",
			{
				schema_version: 1,
				lang: "en",
				project_id: project.id,
				revision: 3,
				report_run_id: reportRunId,
			},
		],
	]);
	const details = fixture.element.querySelector(
		'ul[aria-label="Bill of materials"]',
	);
	assert.ok(details);
	assert.equal(details.querySelector("table"), null);
	assert.doesNotMatch(details.textContent, /Selected inverter/);
	assert.match(details.textContent, /Installed inverter/);
	assert.match(details.textContent, /1 pc/);
	assert.match(details.textContent, /Selected battery/);
	assert.match(details.textContent, /Confirm the required quantity/);
	const cable = fixture.element.querySelector(
		'a[href="https://fixture.invalid/product/cable/"]',
	);
	assert.match(cable?.textContent ?? "", /Existing draft cable/);
	assert.equal(
		cable
			.closest(".linker-inquiry-line")
			.querySelector(".linker-inquiry-line-controls")
			.textContent.trim(),
		"× 2",
	);
	assert.equal(
		cable.querySelector("img")?.getAttribute("src"),
		"https://fixture.invalid/uploads/cable.png",
	);
	assert.equal(cable.title, "Outdoor DC cable");
	assert.match(
		fixture.element.querySelector("aside .sc-review-choice").textContent,
		/Keep the existing inverter/,
	);
	const summary = fixture.element.querySelector("aside details");
	assert.equal(
		summary?.querySelector("summary")?.textContent.trim(),
		"Project details",
	);
	assert.equal(
		fixture.element.querySelectorAll("form .sc-project-facts").length,
		0,
	);
	const projectDetails = summary.querySelector("dl.sc-project-facts");
	assert.match(projectDetails.textContent, /Continuous discharge power5 kW/);
	assert.match(projectDetails?.textContent ?? "", /Utrecht/);
	assert.match(projectDetails?.textContent ?? "", /6412 kWh/);
	const row = Array.from(fixture.element.querySelectorAll("tbody tr")).find(
		(r) => r.textContent.includes("Selected inverter"),
	);
	assert.deepEqual(
		Array.from(row.cells, (cell) => cell.textContent),
		["Selected inverter", "2", "4"],
	);
	assert.equal(
		fixture.element.querySelectorAll("button[type=submit]").length,
		1,
	);
	assert.equal(
		fixture.element.querySelector("button[type=submit]").textContent,
		"Send inquiry",
	);
	const edits = {
		name: "Installer",
		email: "installer@example.test",
		message: "Retain my notes",
	};
	for (const [key, value] of Object.entries(edits))
		fixture.element.querySelector('[name="' + key + '"]').value = value;
	await act(async () => root.render(null));
	await show();
	await until(() => fixture.element.querySelector("form.linker-inquiry-form"));
	for (const [key, value] of Object.entries(edits))
		assert.equal(
			fixture.element.querySelector('[name="' + key + '"]').value,
			value,
		);
});

test("contact fields remain editable until Woo returns the report-bound form and its products", async (t) => {
	const page = setupDom();
	const { createRoot } = await import("react-dom/client");
	const { ReviewInquiry } =
		await import("../src/components/configurator/ReviewInquiry.tsx");
	const root = createRoot(page.element);
	t.after(() => page.dispose(root));
	const project = { id: "2".repeat(32), revision: 3, inputs: {} };
	const run = "3".repeat(32);
	let finish;
	const waiting = new Promise((resolve) => {
		finish = resolve;
	});
	const client = {
		origin: location.origin,
		isCurrentScope: () => true,
		async query(_, command) {
			if (command.report_run_id) await waiting;
			return {
				schema_version: 1,
				inquiry_form_html: `<form class="linker-inquiry-form" method="post" action="/wp-admin/admin-post.php"><input name="linker_preliminary_project" type="hidden" value="${project.id}:3">${command.report_run_id ? `<input type="hidden" name="linker_report_transfer" value="${run}:owned">` : ""}<input name="email"><button type="submit">Send inquiry</button></form>`,
				inquiry_lines: command.report_run_id
					? [
							{
								product_id: 42,
								label: "Selected inverter",
								quantity: 2,
								project_id: project.id,
							},
						]
					: [],
			};
		},
	};
	const props = {
		project,
		direction: null,
		client,
		scope: "owned",
		locale: "en",
		active: true,
		changeSelection() {},
		recheck() {},
	};
	const render = (ready) =>
		act(async () =>
			root.render(
				React.createElement(ReviewInquiry, {
					...props,
					reportRunId: ready ? run : undefined,
					submitReady: ready,
				}),
			),
		);
	const email = () => page.element.querySelector("input[name=email]");
	const send = () => page.element.querySelector("button[type=submit]");
	await render(false);
	assert.equal(send().disabled, true);
	email().focus();
	email().value = "installer";
	await render(true);
	assert.equal(document.activeElement, email());
	email().value += "@example.test";
	assert.equal(send().disabled, true);
	await act(async () => finish());
	assert.equal(send().disabled, false);
	assert.equal(email().value, "installer@example.test");
	assert.equal(document.activeElement, email());
	assert.match(
		page.element.querySelector("aside").textContent,
		/Selected inverter/,
	);
	assert.equal(
		page.element.querySelector("input[name=linker_report_transfer]").value,
		run + ":owned",
	);
});

for (const focus of [
	"message",
	"source choice",
	"contact summary",
	"guest summary",
])
	test(`adding the report equipment keeps the first submission and the focused ${focus}`, (t) =>
		checkRenewedInquiry(t, focus));

async function checkRenewedInquiry(t, focus) {
	const isGuest = focus === "guest summary";
	const page = setupDom();
	const { createRoot } = await import("react-dom/client");
	const { ReviewInquiry } =
		await import("../src/components/configurator/ReviewInquiry.tsx");
	const root = createRoot(page.element);
	t.after(() => page.dispose(root));
	const project = { id: "2".repeat(32), revision: 3, inputs: {} };
	const run = "3".repeat(32);
	const updated = deferred();
	const requests = [];
	const client = {
		origin: location.origin,
		isCurrentScope: (scope) => scope === "visitor",
		async query(path, input, scope) {
			requests.push({ path, input, scope });
			const state = requests.length === 1 ? "empty" : "applied";
			if (state === "applied") await updated.promise;
			return {
				schema_version: 1,
				inquiry_lines: [
					{
						product_id: 42,
						label: "Selected inverter",
						quantity: 1,
						project_id: project.id,
					},
				],
				inquiry_form_html: `<form class="linker-inquiry-form" method="post" action="/wp-admin/admin-post.php">
					<input type="hidden" name="linker_preliminary_project" value="${project.id}:3">
					<input type="hidden" name="linker_draft_hash" value="${state}">
					<input type="hidden" name="linker_report_transfer" value="${input.report_run_id}:${state}">
					<input type="hidden" name="linker_inquiry_nonce" value="nonce-${state}">
					<details class="linker-inquiry-guest" ${isGuest ? "" : "hidden"}><summary>Already a Linker partner? Sign in</summary>
						<a href="/my-account/">Sign in</a> <a href="/register/">Create an account</a></details>
					<details class="linker-inquiry-details" ${isGuest ? "open" : ""}><summary ${isGuest ? "hidden" : ""}>Contact details</summary>
						<input name="name" value="${focus === "contact summary" ? "Installer" : ""}"><input name="email" value="${focus === "contact summary" ? "installer@example.test" : ""}"></details>
					<textarea name="message"></textarea>
					<fieldset><input type="radio" name="heard_from" value="google"><input type="radio" name="heard_from" value="bing"></fieldset>
					<input type="checkbox" name="consent" value="1"><button type="submit">Send inquiry</button></form>`,
			};
		},
	};
	const props = {
		project,
		reportRunId: run,
		client,
		scope: "visitor",
		locale: "en",
		active: true,
		recheck() {},
	};
	const show = (submitReady, reportRunId = run) =>
		act(async () =>
			root.render(
				React.createElement(ReviewInquiry, {
					...props,
					submitReady,
					reportRunId,
				}),
			),
		);
	await show(true);
	const field = (name) => page.element.querySelector(`[name="${name}"]`);
	const send = () => page.element.querySelector("button[type=submit]");
	const equipment = () => page.element.querySelector(".linker-inquiry-line");
	const originalRow = equipment();
	const originalForm = send().form;
	assert.match(originalRow.textContent, /Selected inverter/);
	const details = () => page.element.querySelector(".linker-inquiry-details");
	const guestDetails = () =>
		page.element.querySelector(".linker-inquiry-guest");
	const source = () =>
		page.element.querySelector('[name="heard_from"][value="bing"]');
	const focusedField = () => {
		if (focus === "source choice") return source();
		if (focus === "contact summary") return details().querySelector("summary");
		if (isGuest) return guestDetails().querySelector("summary");
		return field("message");
	};
	details().open = true;
	guestDetails().open = isGuest;
	source().checked = true;
	if (focus !== "contact summary") {
		field("name").value = "Installer";
		field("email").value = "installer@example.test";
	}
	field("message").value = "Keep the existing inverter.";
	field("consent").checked = true;
	focusedField().focus();
	await show(false);
	assert.equal(send().disabled, true);
	assert.equal(equipment(), originalRow);
	await act(async () =>
		document.body.dispatchEvent(
			new window.CustomEvent("wc-blocks_added_to_cart", { bubbles: true }),
		),
	);
	await show(true);
	assert.equal(requests.length, 2);
	assert.deepEqual(requests[1], requests[0]);
	assert.equal(send().disabled, true);
	assert.equal(equipment(), originalRow);
	assert.equal(send().form, originalForm);
	assert.equal(document.activeElement, focusedField());
	const staleSubmit = new window.Event("submit", {
		bubbles: true,
		cancelable: true,
	});
	originalForm.dispatchEvent(staleSubmit);
	assert.equal(staleSubmit.defaultPrevented, true);
	field("message").value += " The roof is ready.";
	if (focus === "message") field("message").setSelectionRange(5, 8);
	await act(async () => updated.resolve());
	assert.equal(send().disabled, false);
	assert.equal(equipment(), originalRow);
	assert.equal(source().checked, true);
	assert.equal(details().open, true);
	assert.equal(guestDetails().open, isGuest);
	assert.equal(document.activeElement, focusedField());
	if (focus === "message")
		assert.deepEqual(
			[field("message").selectionStart, field("message").selectionEnd],
			[5, 8],
		);
	const submissions = [];
	document.addEventListener(
		"submit",
		(event) => {
			if (!event.defaultPrevented)
				submissions.push(Object.fromEntries(new window.FormData(event.target)));
			event.preventDefault();
		},
		{ once: true },
	);
	await act(async () => send().click());
	assert.deepEqual(submissions, [
		{
			linker_preliminary_project: project.id + ":3",
			linker_draft_hash: "applied",
			linker_report_transfer: run + ":applied",
			linker_inquiry_nonce: "nonce-applied",
			name: "Installer",
			email: "installer@example.test",
			message: "Keep the existing inverter. The roof is ready.",
			consent: "1",
			heard_from: "bing",
		},
	]);
	if (focus === "contact summary" || isGuest) {
		await show(true, "4".repeat(32));
		assert.equal(guestDetails().open, false);
		assert.equal(details().open, isGuest);
		assert.equal(source().checked, false);
	}
}
