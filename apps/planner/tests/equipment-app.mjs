import { authoredDiscoveryInputs } from "../src/domain/currentCalculation.ts";
import assert from "node:assert/strict";
import { register } from "node:module";
import React, { act } from "react";
import { setupDom, until } from "./dom-fixture.mjs";
import { environmentManager, focusManager } from "@tanstack/react-query";
import { IDBFactory } from "fake-indexeddb";
register("./map-library-loader.mjs", import.meta.url);

const SEARCH_TASK = "search_woo_equipment_v1";

function makeSession() {
	return {
		schema_version: 1,
		kind: "guest",
		cookie_confirmed: true,
		expires_at: 2000000000,
		query_scope: "3".repeat(64),
		nonce: "abcdefghij",
		claim_pending: false,
		runtime: {
			schema_version: 1,
			runtime_sha256: "4".repeat(64),
			models: {
				equipment_search: SEARCH_TASK,
				report: "planning_report_v1",
				equipment_plant_search: "declared_plant_v1",
			},
			limits: {
				max_body_bytes: 1000000,
				max_csv_bytes: 100000,
				max_page_size: 30,
				max_json_depth: 32,
			},
		},
	};
}

/** A saved single-system equipment plan with consistent requirements. */
export const savedRequirements = {
	schema_version: 1,
	grid_phase: 3,
	operating_mode: "grid_connected",
	pv_dc_kw: 200,
	required_usable_kwh: 61.4,
	required_discharge_ac_kw: 100,
	application: "commercial",
};
export const savedSetup = {
	schema_version: 1,
	inverter_product_id: null,
	battery_product_id: null,
	modules_per_stack: null,
	parallel_stacks: null,
	accessory_product_ids: [],
	grid_phase: 3,
	operating_mode: "grid_connected",
	pv_dc_kw: 200,
	required_usable_kwh: 61.4,
	required_discharge_ac_kw: 100,
};
export const emptySetup = {
	schema_version: 1,
	inverter_product_id: null,
	battery_product_id: null,
	modules_per_stack: null,
	parallel_stacks: null,
	accessory_product_ids: [],
	grid_phase: null,
	operating_mode: null,
	pv_dc_kw: null,
	required_usable_kwh: null,
	required_discharge_ac_kw: null,
};

const catalog = () => ({
	schema_version: 1,
	provider: "woocommerce",
	products: [
		{
			id: 101,
			canonical_product_id: 101,
			product_revision: "6".repeat(64),
			model: "ESS 5K",
			brand: "Linker",
			device_class: "hybrid_inverter",
			figures: { ac_output_kw_nominal: 5 },
		},
		{
			id: 201,
			canonical_product_id: 201,
			product_revision: "6".repeat(64),
			model: "Battery HV",
			brand: "Linker",
			device_class: "battery_system",
			figures: { module_energy_kwh_usable: 5 },
		},
	],
	battery_assemblies: {},
	dc_battery_ports: {},
	parallel_controller_product_ids: [],
	cable_references: [],
	figure_projection_version: 2,
	compatibility_origin: "woocommerce",
});

/** Server-side run document for runs/equipment-search, per planningProtocol. */
export function makeRun(
	projectId,
	state,
	revision = 1,
	inputSha = "2".repeat(64),
	kind = SEARCH_TASK,
) {
	const succeeded = state === "succeeded";
	const search = succeeded
		? {
				schema: 1,
				kind: SEARCH_TASK,
				project_id: projectId,
				revision,
				input_sha256: inputSha,
				manifest_sha256: "a".repeat(64),
				runtime_sha256: "4".repeat(64),
				pinned_assets: { "woo.equipment_inputs": "5".repeat(64) },
				search: {
					coverage: {
						template: "one_converter_one_external_battery_assembly",
						gaps: {},
					},
					completion: "budget_exhausted",
					work_used: 4,
					work_budget: 1000,
					candidates: [
						{
							id: "c".repeat(64),
							assessment_sha256: "d".repeat(64),
							status: "satisfied",
							violated_checks: 0,
							unresolved_checks: 0,
							usable_energy_kwh: 80,
							selection: {
								schema_version: 1,
								inverter_product_id: 101,
								battery_product_id: 201,
								modules_per_stack: 5,
								parallel_stacks: 2,
								accessory_product_ids: [],
								grid_phase: 3,
								operating_mode: "grid_connected",
								pv_dc_kw: 200,
								required_usable_kwh: 61.4,
								required_discharge_ac_kw: 100,
								product_revisions: {
									101: "6".repeat(64),
									201: "6".repeat(64),
								},
							},
						},
					],
					qualified_count: 1,
					products: [
						{
							canonical_product_id: 101,
							model: "ESS 5K",
							brand: "Linker",
							sku: "L-ESS-5K",
							product_revision: "6".repeat(64),
						},
						{
							canonical_product_id: 201,
							model: "Battery HV",
							brand: "Linker",
							sku: "L-BAT-HV",
							product_revision: "6".repeat(64),
							energy: { nominal_kwh: 10 },
						},
					],
					ranking: "not_performed_before_qualification",
				},
			}
		: null;
	const run = {
		id: "7".repeat(32),
		project_id: projectId,
		revision,
		manifest_sha256: "a".repeat(64),
		result_sha256: succeeded ? "b".repeat(64) : null,
		state,
		is_current: true,
		manifest: {
			schema: 1,
			project_id: projectId,
			revision,
			input_sha256: inputSha,
			context: {
				code_sha256: "4".repeat(64),
				models: { task: kind },
				assets: { "woo.equipment_inputs": "5".repeat(64) },
				parameters: { kind },
			},
		},
		result: search,
		error: null,
	};
	return run;
}

const runPageItem = (run) => ({
	id: run.id,
	project_id: run.project_id,
	revision: run.revision,
	manifest_sha256: run.manifest_sha256,
	result_sha256: run.result_sha256,
	state: run.state,
	is_current: run.is_current,
	created_at: 1730000000,
	task_kind: run.manifest.context.parameters.kind,
});

export async function equipmentApp(
	t,
	{
		projectId,
		projectRevision = 1,
		projectHash = "2".repeat(64),
		inquiryForm,
		locale = "en-US",
		reports = [],
		inputs,
		hash,
		guided = false,
		loseSelectionReply = false,
		failFirstReport = false,
		loseFirstReportResponse = false,
		rejectFind = false,
		foreignSelection = false,
		selectionGate = null,
		searchGate = null,
		reviseGate = null,
		readGate = null,
		findRefusal = null,
		pvReference = null,
		selectedPv = null,
		effectivePv = null,
		pvFailure = null,
		legacyInputs = null,
		savedRun = legacyInputs ? makeRun(projectId, "succeeded") : null,
		legacyUnavailable = false,
	},
) {
	const fixture = setupDom();
	const priorIndexedDB = Object.getOwnPropertyDescriptor(
		globalThis,
		"indexedDB",
	);
	t.after(() => {
		environmentManager.setIsServer(() => typeof window === "undefined");
		focusManager.setFocused(undefined);
		if (priorIndexedDB)
			Object.defineProperty(globalThis, "indexedDB", priorIndexedDB);
		else delete globalThis.indexedDB;
	});
	// jsdom loads after module evaluation, so query-core's module-level isServer
	// const stays true and would disable refetchInterval scheduling entirely.
	environmentManager.setIsServer(() => false);
	globalThis.indexedDB = new IDBFactory();
	window.history.replaceState(
		null,
		"",
		`/workspace/?project=${projectId}${guided ? "&guided=inquiry" : ""}${hash}`,
	);
	const browserGlobals = new Map();
	const browserValues = {
		MutationObserver: window.MutationObserver,
		getComputedStyle: window.getComputedStyle.bind(window),
		requestAnimationFrame: (callback) =>
			setTimeout(() => callback(Date.now()), 0),
		cancelAnimationFrame: clearTimeout,
	};
	for (const [name, value] of Object.entries(browserValues)) {
		browserGlobals.set(name, Object.getOwnPropertyDescriptor(globalThis, name));
		Object.defineProperty(globalThis, name, {
			value,
			configurable: true,
			writable: true,
		});
	}
	const { createRoot } = await import("react-dom/client");
	const { SessionBoundary } =
		await import("../src/components/SessionBoundary.tsx");
	const { Workspace } = await import("../src/components/Workspace.tsx");
	const { emptyBrief } = await import("../src/domain/brief.ts");
	const { readPlantDraft } = await import("../src/domain/equipmentPlant.ts");
	const { compilePlantSearch } = await import("../src/domain/plantSearch.ts");
	const { ApiError } = await import("../src/data/protocol.ts");
	const brief = { ...emptyBrief(), system_scope: "new_pv_storage" };
	brief.annual_load.kwh = 10;
	const project = {
		id: projectId,
		title: "Equipment lifecycle fixture",
		revision: projectRevision,
		input_sha256: projectHash,
		inputs: { brief, ...inputs },
	};
	const session = makeSession();
	const requests = [];
	const reads = [];
	let frozenInputs = legacyInputs;
	let comparisonUnavailable = legacyUnavailable;
	let findAttempts = 0;
	let lostReceipt = null;
	let lostSelection = null;
	let reportRun = null;
	let reportAttempts = 0;
	const revisions = new Map([[project.revision, structuredClone(project)]]);
	let serverRun = savedRun,
		nextScope = session.query_scope,
		admittedScope = session.query_scope;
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
	const client = {
		origin: location.origin,
		invalidate() {
			admittedScope = null;
		},
		async bootstrap() {
			admittedScope = nextScope;
			return { ...session, query_scope: nextScope };
		},
		async probeScope() {
			return nextScope;
		},
		isCurrentScope(scope) {
			return scope === admittedScope;
		},
		async query(path, body, scope) {
			assert.equal(scope, admittedScope);
			reads.push({ path, body, scope });
			if (path === readGate?.path) await readGate.wait();
			if (path === "inquiry/form" && inquiryForm) return inquiryForm(body);
			if (path === "inquiry/form")
				return {
					schema_version: 1,
					inquiry_lines: [],
					inquiry_form_html: `<form class="linker-inquiry-form" method="post" action="/wp-admin/admin-post.php">
						<input type="hidden" name="linker_preliminary_project" value="${projectId}:${body.revision}">
						<input name="email" type="email"><button type="submit">Send inquiry</button></form>`,
				};
			if (path === "products/current") return catalog();
			if (path === "assets/read" && body.asset_id === selectedPv?.id)
				return structuredClone(selectedPv);
			if (path === "projects/runs")
				return {
					items: [...reports, ...(serverRun ? [serverRun] : [])].map(
						runPageItem,
					),
					next: null,
				};
			if (path === "runs/read") {
				const historic = reports.find((run) => run.id === body.run_id);
				if (historic) return structuredClone(historic);
				assert.equal(
					body.run_id,
					(body.run_id === reportRun?.id ? reportRun : serverRun)?.id,
				);
				return structuredClone(
					body.run_id === reportRun?.id ? reportRun : serverRun,
				);
			}
			if (path === "runs/inputs") {
				assert.equal(body.project_id, projectId);
				assert.equal(body.run_id, serverRun.id);
				if (selectionGate) await selectionGate.promise;
				if (comparisonUnavailable)
					throw new ApiError(503, "version_unavailable");
				return {
					schema_version: 1,
					project_id: foreignSelection ? "0".repeat(32) : projectId,
					run_id: serverRun.id,
					manifest_sha256: serverRun.manifest_sha256,
					inputs: structuredClone(frozenInputs),
				};
			}
			if (path === "equipment/candidates/read") {
				const candidate = serverRun.result.search.candidates[0];
				assert.equal(body.run_id, serverRun.id);
				assert.equal(body.candidate_id, candidate.id);
				return {
					run_id: serverRun.id,
					candidate_id: candidate.id,
					assessment_sha256: candidate.assessment_sha256,
					assessment: {
						equipment_status: "satisfied",
						overall_status: "satisfied",
						checks: [
							{
								id: "usable_energy",
								status: "satisfied",
								reason: "cited_usable_energy_and_sales_basis",
								facts: [],
								actual: 80,
								required: 61.4,
							},
						],
						provisional_bill_of_materials: [],
						selected_products: catalog().products.map((product) => ({
							product_id: product.id,
							model: product.model,
							brand: product.brand,
						})),
						country_assessment: {
							country_code: null,
							reason: "versioned_country_rules_required",
							status: "unresolved",
						},
					},
				};
			}
			if (path === "projects/read") {
				assert.equal(body.project_id, projectId);
				if (scope !== session.query_scope) throw new ApiError(404, "not_found");
				return structuredClone(
					body.revision == null ? project : revisions.get(body.revision),
				);
			}
			throw new ApiError(404, "not_found");
		},
		async send(path, body, scope) {
			assert.equal(scope, admittedScope);
			const command = JSON.parse(body);
			requests.push({ path, body: command });
			assert.equal(command.project_id, projectId);
			if (path === "runs/find-equipment" && lostReceipt) {
				assert.equal(body, lostReceipt.body);
				return structuredClone(lostReceipt.receipt);
			}
			if (path === "projects/revise" && lostSelection) {
				assert.equal(body, lostSelection.body);
				return structuredClone(lostSelection.project);
			}
			assert.equal(command.expected_revision, project.revision);
			if (path === "projects/revise") {
				if (reviseGate) await reviseGate.promise;
				project.inputs = structuredClone(command.inputs);
				project.revision += 1;
				project.input_sha256 = "8".repeat(64);
				revisions.set(project.revision, structuredClone(project));
				if (loseSelectionReply) {
					lostSelection = { body, project: structuredClone(project) };
					throw new ApiError(502, "network_error");
				}
				return structuredClone(project);
			}
			if (path === "runs/report") {
				if (loseFirstReportResponse) {
					loseFirstReportResponse = false;
					throw new ApiError(503, "service_unavailable");
				}
				reportRun = makeRun(
					projectId,
					++reportAttempts === 1 && failFirstReport ? "failed" : "queued",
					project.revision,
					project.input_sha256,
					"planning_report_v1",
				);
				reportRun.id = (reportAttempts === 1 ? "8" : "9").repeat(32);
				return structuredClone(reportRun);
			}
			if (path === "runs/find-equipment") {
				if (++findAttempts === 1 && findRefusal)
					throw new ApiError(422, "invalid_input", null, null, findRefusal);
				if (searchGate) await searchGate.promise;
				project.inputs = authoredDiscoveryInputs(command.inputs);
				frozenInputs = structuredClone(project.inputs);
				project.revision += 1;
				project.input_sha256 = "8".repeat(64);
				revisions.set(project.revision, structuredClone(project));
				serverRun = makeRun(
					projectId,
					"queued",
					project.revision,
					project.input_sha256,
					SEARCH_TASK,
				);
				const receipt = {
					schema_version: 1,
					project: structuredClone(project),
					run: structuredClone(serverRun),
				};
				if (rejectFind || (findAttempts === 1 && pvFailure === "receipt")) {
					lostReceipt = { body, receipt };
					throw new ApiError(503, "request_failed");
				}
				return receipt;
			}
			throw new ApiError(404, "not_found");
		},
	};
	const config = {
		baseUrl: location.origin + "/api/",
		nonceUrl: location.origin + "/nonce",
		locale,
		countries: { NO: "Norway" },
	};
	const root = createRoot(fixture.element);
	t.after(async () => {
		await fixture.dispose(root);
		for (const [name, descriptor] of browserGlobals) {
			if (descriptor) Object.defineProperty(globalThis, name, descriptor);
			else delete globalThis[name];
		}
	});
	const mount = () =>
		act(async () =>
			root.render(
				React.createElement(
					React.StrictMode,
					null,
					React.createElement(SessionBoundary, { client }, (value, recheck) =>
						React.createElement(Workspace, {
							key: value.query_scope,
							session: value,
							client,
							store,
							config,
							recheck,
						}),
					),
				),
			),
		);
	await mount();
	const button = (text) =>
		[...document.querySelectorAll("button")].find(
			(node) =>
				(node.getAttribute("aria-label") === text ||
					node.textContent.trim() === text) &&
				!node.closest("[hidden]") &&
				node.getAttribute("aria-hidden") !== "true",
		);
	const field = (label, tag) =>
		[...document.querySelectorAll("label")]
			.find(
				(node) =>
					node.querySelector("span")?.textContent.trim().startsWith(label) &&
					!node.closest("[hidden]"),
			)
			?.querySelector(tag);
	const fieldInput = (label) => field(label, "input");
	const fieldSelect = (label) => field(label, "select");
	async function updateSelect(label, value) {
		const select = fieldSelect(label);
		assert.ok(select, `Expected ${label} select`);
		await act(async () => {
			select.value = value;
			select.dispatchEvent(new window.Event("change", { bubbles: true }));
		});
	}
	async function step(label) {
		const find = (name) =>
			[
				...document.querySelectorAll(
					".sc-project-navigation button,.sc-refinement-tabs button",
				),
			].find((node) => node.textContent.replace(/^\d+/, "").trim() === name);
		async function activate(name) {
			await untilRun(() => find(name)?.matches(":enabled"));
			await act(async () => find(name).click());
		}
		if (
			!find(label) &&
			["Roof & PV", "Energy profile & CSV", "Matched equipment"].includes(label)
		) {
			await activate("Fine-tune (optional)");
		}
		await activate(label);
	}

	return {
		async reopen() {
			await act(async () => root.render(null));
			await mount();
		},
		async switchScope() {
			nextScope = "9".repeat(64);
			await act(async () => window.dispatchEvent(new window.Event("focus")));
			await until(
				() =>
					admittedScope === nextScope &&
					!document.body.textContent.includes(project.title),
			);
		},
		recoverLegacyInputs() {
			comparisonUnavailable = false;
		},
		project,
		requests,
		reads,
		step,
		updateSelect,
		fieldInput,
		fieldSelect,
		button,
		pending: () =>
			document
				.querySelector("main")
				?.textContent.includes("Finding equipment for your project"),
		setServerRun(state) {
			const previous = serverRun;
			serverRun = makeRun(
				projectId,
				state,
				previous.revision,
				previous.manifest.input_sha256,
				previous.manifest.context.parameters.kind,
			);
			if (state === "failed")
				serverRun.error = { code: "weather_provider_unavailable" };
			if (state === "succeeded" && pvReference) {
				const asset = structuredClone(pvReference.result.prepared_asset);
				asset.metadata.derived_from_revision = serverRun.revision;
				serverRun.result.prepared_asset = asset;
			}
			if (
				state === "succeeded" &&
				effectivePv !== null &&
				!frozenInputs.equipment_plant_setup
			) {
				frozenInputs.equipment_setup.pv_dc_kw = effectivePv;
				serverRun.result.search.candidates[0].selection.pv_dc_kw = effectivePv;
			}
			if (state === "succeeded" && frozenInputs.equipment_plant_setup) {
				const search = serverRun.result.search;
				const draft = readPlantDraft(frozenInputs);
				const backup = frozenInputs.backup_demand;
				if (backup) {
					draft.requirements = {
						...draft.requirements,
						operating_mode: "backup",
					};
				}
				if (effectivePv !== null) {
					draft.requirements = { ...draft.requirements, pv_dc_kw: effectivePv };
					frozenInputs.equipment_plant_setup.requirements.pv_dc_kw =
						effectivePv;
				}
				const plan = compilePlantSearch(draft);
				if (effectivePv !== null)
					frozenInputs.equipment_plant_requirements = plan;
				search.coverage = {
					template: "declared_plant_one_external_assembly_per_converter",
					gaps: {},
					plan,
				};
				const { selection, ...candidate } = search.candidates[0];
				search.candidates = [
					{
						...candidate,
						plant: {
							schema_version: 1,
							requirements: plan.requirements,
							units: plan.units.map(({ id, name, requirements }) => {
								const { application: _application, ...demand } = requirements;
								return { id, name, selection: { ...selection, ...demand } };
							}),
							parallel_groups: [],
						},
					},
				];
			}
		},
		serverRunId: () => serverRun?.id ?? null,
	};
}

/** Wait for a condition across real poll intervals (default budget 12s). */
export async function untilRun(predicate) {
	const deadline = performance.now() + 12000;
	do {
		await act(async () => {
			await new Promise((resolve) => setTimeout(resolve, 25));
		});
		if (predicate()) return;
	} while (performance.now() < deadline);
	throw new Error("Expected run state was not reached");
}
