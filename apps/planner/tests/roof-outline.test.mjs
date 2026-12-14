import assert from "node:assert/strict";
import { register } from "node:module";
import test from "node:test";
import React, { act, useState } from "react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { IDBFactory } from "fake-indexeddb";
import { deferred, enter, setupDom, until } from "./dom-fixture.mjs";
import { emptyBrief } from "../src/domain/brief.ts";
import { roofPlane } from "../src/domain/geometryEditing.ts";

register("./map-library-loader.mjs", import.meta.url);
const scope = "a".repeat(64);
const project = "2".repeat(32);
const site = {
	...emptyBrief().site,
	country_code: "DE",
	postal_code: "12345",
	location_label: "Synthetic site",
	latitude: 48,
	longitude: 11,
	coordinate_basis: "user_entered",
};
const ring = (x) => [
	[x, 48],
	[x + 0.0001, 48],
	[x + 0.0001, 48.0001],
	[x, 48.0001],
];
const survey = {
	schema_version: 1,
	found: true,
	country_code: "DE",
	source: "Survey fixture",
	licence: "Synthetic licence",
	licence_url: "https://creativecommons.org/licenses/by/4.0/",
	reference_sha256: "a".repeat(64),
	outline: ring(11),
	planes: [
		{
			id: 1,
			polygon: ring(10.9995),
			area_m2: 84,
			tilt_deg: 12,
			azimuth_deg: 110,
		},
		{ id: 2, polygon: ring(11), area_m2: 103, tilt_deg: 37, azimuth_deg: 212 },
	],
	preferred_plane_id: 2,
};
const review = {
	schema_version: 1,
	geometry_sha256: "a".repeat(64),
	runtime_sha256: "b".repeat(64),
	checker: "synthetic_layout_fixture",
	uv_resolution_m: 1e-14,
	libraries: { shapely: "fixture", geos: "fixture" },
	geometry_status: "no_conflicts_detected",
	engineering_status: "not_evaluated",
	review_complete: true,
	diagnostics_truncated: false,
	issue_count: 0,
	conflict_count: 0,
	candidate_checks: 0,
	module_count: 0,
	declared_stc_kwp: 0,
	limits: {
		max_diagnostics: 200,
		max_candidate_checks: 250000,
		max_uv_resolution_m: 1e-9,
	},
	issues: [],
};
const button = (name) =>
	[...document.querySelectorAll("button")].find(
		(node) => node.textContent.trim() === name,
	);
const card = () => document.querySelector(".sc-site-outline-card");
const choices = () => card()?.querySelector("select");
const permission = () => card()?.querySelector("input[type=checkbox]");
const apply = () => button("Use selected roof plane");

async function mount(t, options = {}) {
	const dom = setupDom(),
		{ createRoot } = await import("react-dom/client"),
		root = createRoot(dom.element),
		cache = new QueryClient({ defaultOptions: { queries: { retry: false } } });
	const previous = new Map();
	for (const [name, value] of Object.entries({
		indexedDB: new IDBFactory(),
		getComputedStyle: window.getComputedStyle.bind(window),
		requestAnimationFrame: window.requestAnimationFrame,
		cancelAnimationFrame: window.cancelAnimationFrame,
	})) {
		previous.set(name, Object.getOwnPropertyDescriptor(globalThis, name));
		Object.defineProperty(globalThis, name, { configurable: true, value });
	}
	t.after(async () => {
		await dom.dispose(root);
		cache.clear();
		for (const [name, desc] of previous) {
			if (desc) Object.defineProperty(globalThis, name, desc);
			else delete globalThis[name];
		}
	});
	const style = document.createElement("style");
	style.textContent =
		".sc-map-host{--proto-neutral-300:#cccccc;--proto-teal-900:#112233;--proto-neutral-600:#445566;--proto-teal-700:#007777;--proto-teal-400:#44bbbb;--proto-neutral-100:#eeeeee;}";
	document.head.append(style);
	const { SolarInstallation } =
		await import("../src/components/configurator/SolarInstallation.tsx");
	await import("../src/components/design/LayoutInspector.tsx");
	const { maps } = await import("./map-library-fixture.mjs");
	const reviews = [],
		lookups = [],
		outlines = [],
		edits = [];
	let activeScope = scope;
	const client = {
		isCurrentScope: (s) => s === activeScope,
		async query(path, command, owner, signal) {
			assert.equal(owner, scope);
			if (path === "places/lookup") {
				lookups.push(command);
				return {
					country_code: "DE",
					latitude: 48,
					longitude: 11,
					imagery: null,
					viewing_imagery: options.viewOnly
						? {
								tiles: ["https://fixture.invalid/{z}/{x}/{y}"],
								credit: "Fixture",
								licence: "View only",
								licence_url: "https://fixture.invalid/terms",
							}
						: null,
				};
			}
			if (path === "places/outline") {
				outlines.push(command);
				return options.outline?.(command, signal) ?? survey;
			}
			if (path === "geometry/review") {
				reviews.push({ command, signal });
				return options.review?.(command, signal) ?? review;
			}
			if (path === "products/current")
				return { schema_version: 1, provider: "woocommerce", products: [] };
			throw new Error("Unexpected path " + path);
		},
	};
	let location = options.site ?? site,
		projectId = project;
	function Harness({ address, id }) {
		const [geometry, setGeometry] = useState();
		const inputs = {
			brief: { ...emptyBrief(), site: address },
			...(geometry && { geometry }),
		};
		return React.createElement(SolarInstallation, {
			inputs,
			config: { locale: "en", mapModuleUrl: null },
			session: { query_scope: scope },
			client,
			disabled: false,
			geometryImport: {
				projectId: id,
				recheck: () => assert.fail("identity"),
				confirmedInputs: {},
				onActivity() {},
			},
			initialMap: true,
			edit(op) {
				const updated = op(inputs);
				edits.push(updated);
				setGeometry(updated.geometry);
				return true;
			},
			next() {},
		});
	}
	const render = async (address = location, id = projectId) => {
		location = address;
		projectId = id;
		await act(async () =>
			root.render(
				React.createElement(
					QueryClientProvider,
					{ client: cache },
					React.createElement(Harness, { address, id }),
				),
			),
		);
	};
	await render();
	await until(() =>
		button("Design objects and properties")?.matches(":enabled"),
	);
	await act(async () => button("Design objects and properties").click());
	await until(
		() =>
			document.querySelector(".sc-map-workspace") &&
			!document
				.querySelector(".sc-map-workspace")
				.textContent.includes("Checking saved drawings…"),
	);
	return {
		edits,
		reviews,
		lookups,
		outlines,
		render,
		revokeScope() {
			activeScope = null;
		},
		map: () => maps.findLast((m) => !m.removed),
	};
}

test("the site RPC reaches the measured plane editor and only the approved second plane is committed", async (t) => {
	const app = await mount(t);
	await until(card);
	assert.deepEqual(app.outlines.at(-1), {
		schema_version: 1,
		query: site.postal_code,
		country: "DE",
		latitude: 48,
		longitude: 11,
	});
	assert.equal(
		choices()?.value,
		"2",
		"The surveyed face is available through the project editor",
	);
	assert.equal(
		choices().querySelectorAll("option[value='1'],option[value='2']").length,
		2,
	);
	assert.match(card().textContent, /Synthetic licence/);
	assert.equal(card().querySelector("a").href, survey.licence_url);
	assert.equal(apply().disabled, true);
	assert.deepEqual(app.edits, []);
	assert.deepEqual(app.reviews, []);
	await act(async () => permission().click());
	assert.equal(apply().disabled, false);
	await act(async () => {
		apply().click();
		apply().click();
	});
	await until(() => app.edits.length > 0);
	assert.equal(app.reviews.length, 1);
	assert.equal(app.reviews[0].command.project_id, project);
	const geometry = app.edits[0].geometry;
	assert.deepEqual(geometry, app.reviews[0].command.geometry);
	const roof = geometry.roofs[0];
	assert.equal(roof.name, "Roof plane 2");
	const expected = roofPlane(37, 212, [0, 0, 0]);
	assert.deepEqual(roof.u_axis_enu, expected.u_axis_enu);
	assert.deepEqual(roof.v_axis_enu, expected.v_axis_enu);
	assert.equal(geometry.coordinate_system.anchor.longitude_deg, 11);
	assert.equal(geometry.sources[0].id, roof.source_id);
	assert.equal(geometry.sources[0].rights_note, survey.licence);
	assert.equal(geometry.sources[0].kind, "licensed_dataset");
	assert.equal(geometry.sources[0].rights_basis, "referenced_licence");
	assert.equal(geometry.sources[0].reference_url, survey.licence_url);
	assert.equal(geometry.sources[0].reference_sha256, survey.reference_sha256);
	assert.equal(geometry.sources[0].permissions.export, "unknown");
});

const postal = {
	...site,
	latitude: null,
	longitude: null,
	coordinate_basis: "not_provided",
};
async function choose(id) {
	await act(async () => {
		const field = choices();
		field.value = String(id);
		field.dispatchEvent(new window.Event("change", { bubbles: true }));
	});
}
const overlay = (app) =>
	app.map()?.getSource("linker-site-outline")?.data.features[0].geometry
		.coordinates[0];

for (const center of ["postal", "no recommendation"])
	test(
		center +
			" requires choosing the actual plane before permission or adoption",
		async (t) => {
			const { preferred_plane_id: _, ...legacy } = survey;
			const app = await mount(
				t,
				center === "postal" ? { site: postal } : { outline: () => legacy },
			);
			await until(() => choices() && overlay(app));
			assert.equal(choices().value, "");
			assert.ok(permission().disabled && apply().disabled);
			await choose(1);
			assert.deepEqual(overlay(app), [
				...survey.planes[0].polygon,
				survey.planes[0].polygon[0],
			]);
			await act(async () => permission().click());
			await choose(2);
			assert.equal(permission().checked, false);
			assert.equal(apply().disabled, true);
			assert.deepEqual(app.reviews, []);
			await choose(1);
			await act(async () => permission().click());
			await act(async () => apply().click());
			await until(() => app.edits.length === 1);
			assert.equal(
				app.edits[0].geometry.coordinate_system.anchor.longitude_deg,
				10.9995,
			);
			assert.equal(app.edits[0].geometry.roofs[0].name, "Roof plane 1");
		},
	);

test("a footprint still needs both angles and explicit rights", async (t) => {
	const { preferred_plane_id: _, ...flat } = survey;
	const app = await mount(t, { outline: () => ({ ...flat, planes: [] }) });
	await until(card);
	const use = button("Use building outline");
	assert.equal(choices(), null);
	assert.equal(use.disabled, true);
	await act(async () => permission().click());
	await act(async () => use.click());
	assert.deepEqual(app.reviews, []);
	await enter(card().querySelector("[name=outline_pitch]"), "25");
	await enter(card().querySelector("[name=outline_bearing]"), "149");
	await act(async () => use.click());
	await until(() => app.edits.length === 1);
	const roof = app.edits[0].geometry.roofs[0];
	assert.deepEqual(roof.v_axis_enu, roofPlane(25, 149, [0, 0, 0]).v_axis_enu);
	const [source] = app.edits[0].geometry.sources;
	assert.equal(source.kind, "licensed_dataset");
	assert.equal(source.reference_url, survey.licence_url);
	assert.equal(source.reference_sha256, survey.reference_sha256);
	assert.equal(source.rights_basis, "referenced_licence");
	assert.equal(source.permissions.export, "unknown");
});

test("view-only imagery cannot offer adoption", async (t) => {
	const app = await mount(t, { viewOnly: true });
	await until(() => app.outlines.length > 0 && overlay(app));
	assert.equal(card(), null);
	assert.deepEqual(app.edits, []);
});

for (const kind of ["consent", "location", "project", "identity", "pagehide"])
	test("a pending roof check expires on " + kind + " change", async (t) => {
		const hold = deferred();
		const app = await mount(t, { review: () => hold.promise });
		await until(choices);
		await act(async () => permission().click());
		await act(async () => apply().click());
		assert.equal(app.reviews.length, 1);
		if (kind === "location")
			await app.render({
				...site,
				location_label: "Other building",
				longitude: 11.0005,
			});
		else if (kind === "project") await app.render(site, "4".repeat(32));
		else if (kind === "identity") app.revokeScope();
		else if (kind === "pagehide")
			await act(async () =>
				window.dispatchEvent(new window.PageTransitionEvent("pagehide")),
			);
		else
			await act(async () =>
				document.dispatchEvent(new Event("wp_listen_for_consent_change")),
			);
		await act(async () => hold.resolve(review));
		assert.deepEqual(app.edits, []);
		if (kind !== "identity") {
			assert.equal(app.reviews[0].signal.aborted, true);
			await until(choices);
			assert.equal(permission().checked, false);
			assert.ok(apply().disabled);
		}
	});

test("a late survey cannot replace a more recent location", async (t) => {
	const old = deferred();
	const app = await mount(t, {
		outline: (cmd) =>
			cmd.longitude === 11
				? old.promise
				: { ...survey, source: "Latest survey" },
	});
	await until(() => app.outlines.length === 1);
	await app.render({ ...site, longitude: 11.0001 });
	await until(choices);
	assert.match(card().textContent, /Latest survey/);
	await act(async () => old.resolve(survey));
	assert.match(card().textContent, /Latest survey/);
	assert.equal(app.edits.length, 0);
});

test("the full surveyed area, tilt and bearing are readable outside the closed picker", async (t) => {
	await mount(t);
	await until(choices);
	const detail = card().querySelector("output");
	assert.match(detail?.textContent ?? "", /103 m².*37°.*212°/);
	await choose(1);
	assert.match(detail.textContent, /84 m².*12°.*110°/);
});

test("an incomplete layout review cannot update the design", async (t) => {
	const app = await mount(t, {
		review: () => ({
			...review,
			geometry_status: "incomplete",
			review_complete: false,
		}),
	});
	await until(choices);
	await act(async () => permission().click());
	await act(async () => apply().click());
	assert.equal(app.reviews.length, 1);
	assert.equal(app.edits.length, 0);

	assert.ok(
		card().textContent.includes("could not pass the geometry check") ||
			card().textContent.includes("could not be completed"),
	);
});

test("undo removes the adopted roof, new anchor and source in a single edit", async (t) => {
	const app = await mount(t);
	await until(choices);
	await act(async () => permission().click());
	await act(async () => apply().click());
	await until(() => app.edits.length === 1);
	await act(async () => button("Design objects and properties").click());
	await until(() => button("Undo")?.matches(":enabled"));
	await act(async () => button("Undo").click());
	assert.equal(app.edits.length, 2);
	assert.equal(app.edits.at(-1).geometry, undefined);
});

test("a real asynchronous layout check survives the editor's busy-state renders", async (t) => {
	const hold = deferred();
	const app = await mount(t, { review: () => hold.promise });
	await until(choices);
	await act(async () => permission().click());
	await act(async () => apply().click());
	await act(async () => {
		await new Promise((resolve) => setTimeout(resolve, 20));
	});
	assert.equal(app.reviews.length, 1);
	assert.equal(app.reviews[0].signal.aborted, false);
	assert.deepEqual(app.edits, []);
	await act(async () => hold.resolve(review));
	assert.equal(app.edits.length, 1);
});

test("a survey without the reference remains viewable without an adoption path", async (t) => {
	const { licence_url, reference_sha256, ...unreferenced } = survey;
	const app = await mount(t, { outline: () => unreferenced });
	await until(card);
	assert.ok(card().textContent.includes(unreferenced.licence));
	assert.equal(card().querySelectorAll("input[type=checkbox]").length, 0);
	assert.equal(card().querySelectorAll("button").length, 0);
	assert.equal(card().querySelectorAll("a").length, 0);
	assert.equal(app.reviews.length, 0);
	assert.equal(app.edits.length, 0);
});
