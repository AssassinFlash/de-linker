import { chooseCreation, creationChoice } from "./creation-choice.mjs";
import assert from "node:assert/strict";
import test from "node:test";
import React, { act } from "react";
import { setupDom, until, deferred } from "./dom-fixture.mjs";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";

async function exercise(t, historical) {
	const fixture = setupDom();
	const { createRoot } = await import("react-dom/client");
	const { NewProject } = await import("../src/components/NewProject.tsx");
	const { PlannerClient } = await import("../src/data/PlannerClient.ts");
	const { emptyBrief } = await import("../src/domain/brief.ts");
	const session = {
		schema_version: 1,
		kind: "user",
		cookie_confirmed: true,
		expires_at: 2000000000,
		query_scope: "3".repeat(64),
		nonce: "abcdefghij",
		claim_pending: false,
		runtime: {
			schema_version: 1,
			runtime_sha256: "4".repeat(64),
			models: {},
			limits: {
				max_body_bytes: 1000000,
				max_csv_bytes: 100000,
				max_page_size: 30,
				max_json_depth: 32,
			},
		},
	};
	const originScope = historical ? "a".repeat(64) : session.query_scope;
	const pending = ["Synthetic tab A", "Synthetic tab B"].map((title, index) => {
		const key = crypto.randomUUID();
		return {
			key,
			title,
			body: JSON.stringify({
				schema_version: 1,
				title,
				inputs: { brief: emptyBrief() },
				key,
			}),
			destination: index === 1 ? "equipment" : null,
			createdAt: index,
		};
	});
	const sent = [],
		cleared = [];
	let created = null,
		createdDestination = null,
		writtenDestination = null;
	const response = (value) =>
		new Response(JSON.stringify(value), {
			headers: { "Content-Type": "application/json" },
		});
	const client = new PlannerClient({
		origin: location.origin,
		baseUrl: location.origin + "/rpc/",
		nonceUrl: location.origin + "/nonce",
		fetch: async (url, init) => {
			if (String(url).endsWith("/nonce")) return new Response("abcdefghij");
			if (String(url).endsWith("/bootstrap")) return response(session);
			assert.ok(String(url).endsWith("/projects/create"));
			sent.push(init.body);
			const command = JSON.parse(init.body);
			return response({
				id: "1".repeat(32),
				title: command.title,
				revision: 1,
				input_sha256: "2".repeat(64),
				inputs: command.inputs,
			});
		},
	});
	await client.bootstrap();
	const store = {
		async readCreations(scope) {
			return scope === originScope ? pending : [];
		},
		async writeCreation(scope, body, destination) {
			assert.equal(scope, originScope);
			assert.equal(body, pending[1].body);
			writtenDestination = destination;
		},
		async clearCreation(scope, body) {
			cleared.push([scope, body]);
		},
	};
	const root = createRoot(fixture.element);
	t.after(() => fixture.dispose(root));
	const queryClient = new QueryClient({
		defaultOptions: { queries: { retry: false } },
	});
	await act(async () =>
		root.render(
			React.createElement(
				QueryClientProvider,
				{ client: queryClient },
				React.createElement(
					React.StrictMode,
					null,
					React.createElement(NewProject, {
						session,
						client,
						store,
						recoveryScopes: [session.query_scope, originScope],
						recheck: () => assert.fail("unexpected identity failure"),
						created: (project, destination) => {
							created = project;
							createdDestination = destination;
							return true;
						},
					}),
				),
			),
		),
	);
	await until(creationChoice);
	assert.equal(sent.length, 0);
	assert.equal(creationChoice().value, "");
	assert.equal(document.body.textContent.includes("Synthetic tab"), false);
	assert.equal(document.querySelector("input").value, "");
	await chooseCreation(1);
	assert.equal(document.querySelector("input").value, pending[0].title);
	assert.equal(document.querySelector("input").readOnly, true);
	await chooseCreation(2);
	assert.equal(document.querySelector("input").value, pending[1].title);
	assert.equal(sent.length, 0);
	await act(async () =>
		document
			.querySelector("form")
			.dispatchEvent(
				new window.Event("submit", { bubbles: true, cancelable: true }),
			),
	);
	await until(() => created !== null);
	assert.deepEqual(sent, [pending[1].body]);
	assert.deepEqual(cleared, [[originScope, pending[1].body]]);
	assert.equal(created.title, pending[1].title);
	assert.equal(writtenDestination, "equipment");
	assert.equal(createdDestination, "equipment");
}

test("several pending creations require selection and an explicit retry of the exact bytes", (t) =>
	exercise(t, false));
test("a native-granted prior scope restores exact creations without automatically sending or clearing another scope", (t) =>
	exercise(t, true));

test("the roof entry offers an older design request for explicit retry without adopting it as a new roof", async (t) => {
	const fixture = setupDom();
	const { createRoot } = await import("react-dom/client");
	const { NewProject } = await import("../src/components/NewProject.tsx");
	const { emptyBrief } = await import("../src/domain/brief.ts");
	const { readEntryHints } = await import("../src/domain/entryHints.ts");
	const scope = "3".repeat(64);
	const session = {
		query_scope: scope,
		runtime: { limits: { max_json_depth: 32, max_body_bytes: 100000 } },
	};
	const pending = [
		["Preliminary request", "preliminary-review", "storage_addition"],
		["Roof request", "design", "new_pv_storage"],
	].map(([title, destination, system_scope], createdAt) => {
		const key = crypto.randomUUID();
		return {
			title,
			key,
			destination,
			createdAt,
			body: JSON.stringify({
				title,
				key,
				inputs: { brief: { ...emptyBrief(), system_scope } },
			}),
		};
	});
	const received = [];
	const client = {
		isCurrentScope: (value) => value === scope,
		async send(path, body) {
			assert.equal(path, "projects/create");
			received.push(body);
			const command = JSON.parse(body);
			return {
				id: "1".repeat(32),
				revision: 1,
				input_sha256: "2".repeat(64),
				title: command.title,
				inputs: command.inputs,
			};
		},
	};
	const store = {
		async readCreations() {
			return pending;
		},
		async writeCreation() {},
		async clearCreation(_scope, body) {
			pending.splice(
				pending.findIndex((record) => record.body === body),
				1,
			);
		},
	};
	const root = createRoot(fixture.element);
	const cache = new QueryClient();
	t.after(async () => {
		await fixture.dispose(root);
		cache.clear();
	});
	const destinations = [];
	const render = async (preliminary) => {
		history.replaceState(
			null,
			"",
			preliminary
				? "/workspace/#sc-preliminary-options"
				: "/workspace/?step=roof",
		);
		await act(async () =>
			root.render(
				React.createElement(
					QueryClientProvider,
					{ client: cache },
					React.createElement(NewProject, {
						key: location.href,
						session,
						client,
						store,
						compareOnLoad: preliminary,
						config: { locale: "en", countries: { DE: "Germany" } },
						entryHints: readEntryHints(new URL(location.href).searchParams),
						created: (_project, destination) => {
							destinations.push(destination);
							return true;
						},
						recheck: () => assert.fail("unexpected session failure"),
					}),
				),
			),
		);
	};
	const [preliminary, roof] = pending;
	await render(false);
	const choice = creationChoice;
	await until(choice);
	assert.deepEqual(received, []);
	assert.equal(choice().value, "");
	assert.equal(
		document.querySelector('[name="location_label"]').matches(":disabled"),
		false,
	);
	assert.equal(
		choice().options.length,
		2,
		"the preliminary request stays on its own entry",
	);
	assert.equal(document.body.textContent.includes("Roof request"), false);
	await chooseCreation();
	assert.deepEqual(received, []);
	const retryRoof = () =>
		Array.from(document.querySelectorAll("button")).find(
			(button) => button.textContent === "Retry project creation",
		);
	await until(retryRoof);
	await act(async () => retryRoof().click());
	await until(() => destinations.length === 1);
	assert.deepEqual(received, [roof.body]);
	assert.deepEqual(destinations, ["design"]);
	assert.deepEqual(pending, [preliminary]);
	await render(true);
	await chooseCreation();
	assert.deepEqual(received, [roof.body]);
	const retry = () =>
		Array.from(document.querySelectorAll("button")).find(
			(button) =>
				button.textContent === "Retry project creation" && !button.disabled,
		);
	await until(retry);
	await act(async () => retry().click());
	await until(() => destinations.length === 2);
	assert.deepEqual(received, [roof.body, preliminary.body]);
	assert.deepEqual(destinations, ["design", "preliminary-review"]);
});

async function pendingCreation(t, { write, replace, send }) {
	const dom = setupDom();
	const { createRoot } = await import("react-dom/client");
	const { NewProject } = await import("../src/components/NewProject.tsx");
	const { emptyBrief } = await import("../src/domain/brief.ts");
	const root = createRoot(dom.element);
	const cache = new QueryClient({
		defaultOptions: { queries: { retry: false } },
	});
	t.after(async () => {
		await dom.dispose(root);
		cache.clear();
	});
	const scope = "1".repeat(64),
		owner = "2".repeat(64);
	const session = {
		query_scope: scope,
		kind: "user",
		runtime: { limits: { max_json_depth: 32, max_body_bytes: 1000000 } },
	};
	const key = crypto.randomUUID(),
		title = "Westhalle";
	const body = JSON.stringify({
		schema_version: 1,
		title,
		key,
		inputs: { brief: emptyBrief() },
	});
	const saved = { key, title, body, destination: "equipment", createdAt: 1 };
	const records = [saved],
		writes = [],
		cleared = [],
		sent = [],
		created = [];
	let active = true;
	const client = {
		isCurrentScope: (s) => s === scope && active,
		async send(path, wire, auth) {
			assert.equal(path, "projects/create");
			assert.equal(auth, scope);
			sent.push(wire);
			await send?.(sent, () => {
				active = false;
			});
			return {
				id: "3".repeat(32),
				title,
				revision: 1,
				input_sha256: "4".repeat(64),
				inputs: JSON.parse(wire).inputs,
			};
		},
	};
	const store = {
		async readCreations(s) {
			return s === owner ? records : [];
		},
		async writeCreation(s, wire, destination) {
			assert.equal(s, owner);
			assert.equal(destination, "equipment");
			writes.push(wire);
			await write?.();
			if (!records.some((r) => r.body === wire))
				records.push({ ...saved, body: wire, key: JSON.parse(wire).key });
		},
		async replaceCreation(s, oldWire, newWire, destination) {
			assert.equal(s, owner);
			assert.equal(destination, "equipment");
			await replace?.(oldWire, newWire);
			const at = records.findIndex((r) => r.body === oldWire);
			assert.notEqual(at, -1);
			records[at] = {
				...records[at],
				body: newWire,
				key: JSON.parse(newWire).key,
			};
		},
		async clearCreation(s, wire) {
			assert.equal(s, owner);
			cleared.push(wire);
			const at = records.findIndex((r) => r.body === wire);
			if (at !== -1) records.splice(at, 1);
		},
	};
	const render = (recoveryScopes) =>
		act(async () =>
			root.render(
				React.createElement(
					QueryClientProvider,
					{ client: cache },
					React.createElement(NewProject, {
						session,
						store,
						client,
						recoveryScopes,
						created: (project, destination) => {
							created.push({ project, destination });
							return true;
						},
						recheck() {},
					}),
				),
			),
		);
	await render([scope, owner]);
	await until(creationChoice);
	assert.equal(document.querySelector("input").value, "");
	assert.equal(document.body.textContent.includes(title), false);
	await chooseCreation();
	assert.equal(document.querySelector("input").value, title);
	assert.deepEqual(sent, []);
	const submit = async () =>
		act(async () =>
			document
				.querySelector("form")
				.dispatchEvent(
					new window.Event("submit", { bubbles: true, cancelable: true }),
				),
		);
	return {
		sent,
		writes,
		cleared,
		created,
		records,
		body,
		submit,
		revoke: () => render([scope]),
	};
}

test("a failed receipt replacement retries the same atomic change before sending a fresh creation", async (t) => {
	const { ApiError } = await import("../src/data/protocol.ts");
	const swaps = [];
	const app = await pendingCreation(t, {
		replace(oldWire, newWire) {
			swaps.push([oldWire, newWire]);
			if (swaps.length === 1) throw new Error("temporary storage interruption");
		},
		send(sent) {
			if (sent.length === 1) throw new ApiError(404, "not_found");
		},
	});
	await app.submit();
	assert.deepEqual(app.sent, [app.body]);
	assert.deepEqual(
		app.records.map((v) => v.body),
		[app.body],
	);
	await app.submit();
	assert.equal(swaps.length, 2);
	assert.deepEqual(swaps[0], swaps[1]);
	const replacement = swaps[0][1];
	assert.notEqual(JSON.parse(replacement).key, JSON.parse(app.body).key);
	assert.deepEqual(app.sent, [app.body, replacement]);
	assert.deepEqual(app.cleared, [replacement]);
	assert.deepEqual(app.records, []);
	assert.equal(app.created[0].destination, "equipment");
});

test("losing account admission while awaiting create keeps the exact recovery request", async (t) => {
	const app = await pendingCreation(t, {
		send(_sent, expire) {
			expire();
		},
	});
	await app.submit();
	assert.deepEqual(app.sent, [app.body]);
	assert.deepEqual(app.cleared, []);
	assert.deepEqual(app.created, []);
	assert.equal(app.records[0].body, app.body);
});

test("a competing tab's changed profile cannot be overwritten by a stale creation", async (t) => {
	const app = await pendingCreation(t, {
		write() {
			throw new Error("creation_intent_conflict");
		},
	});
	await app.submit();
	assert.deepEqual(app.sent, []);
	assert.deepEqual(app.cleared, []);
	assert.equal(app.records[0].body, app.body);
});

test("discarding a recovered request requires an explicit confirmation and sends nothing", async (t) => {
	const app = await pendingCreation(t, {});
	const button = (label) =>
		[...document.querySelectorAll("button")].find(
			(b) => b.textContent.trim() === label,
		);
	await act(async () => button("Discard stored request").click());
	assert.deepEqual(app.cleared, []);
	await act(async () => button("Cancel").click());
	assert.equal(document.querySelector("input").value, "Westhalle");
	await act(async () => button("Discard stored request").click());
	await act(async () => button("Discard stored request").click());
	await until(() => !creationChoice());
	assert.deepEqual(app.cleared, [app.body]);
	assert.deepEqual(app.sent, []);
	assert.equal(document.querySelector("input").value, "");
});

test("a withdrawn previous-session grant hides the selected creation and stops a delayed retry", async (t) => {
	const gate = deferred();
	const app = await pendingCreation(t, { write: () => gate.promise });
	await app.submit();
	await until(() => app.writes.length === 1);
	await app.revoke();
	assert.ok(!document.body.innerHTML.includes("Westhalle"));
	assert.equal(creationChoice(), null);
	await act(async () => gate.resolve());
	assert.deepEqual(app.sent, []);
	assert.deepEqual(app.cleared, []);
	assert.equal(app.records[0].body, app.body);
});
test("returning to a new project leaves the selected local request intact", async (t) => {
	const app = await pendingCreation(t, {});
	await chooseCreation(0);
	assert.equal(document.querySelector("input").value, "");
	assert.deepEqual(app.cleared, []);
	assert.equal(app.records[0].body, app.body);
	await chooseCreation(1);
	assert.equal(document.querySelector("input").value, "Westhalle");
	assert.deepEqual(app.sent, []);
});
