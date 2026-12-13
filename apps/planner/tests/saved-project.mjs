import assert from "node:assert/strict";
import { IDBFactory } from "fake-indexeddb";
import React, { act } from "react";
import { setupDom, until } from "./dom-fixture.mjs";
import knownPv from "./fixtures/known-pv-reference.json" with { type: "json" };
import flatRoof from "../../../fixtures/planning/geometry-flat.json" with { type: "json" };

export async function savedProject(
	t,
	{
		step = "sc-solar",
		system_scope = "new_pv_storage",
		initial = {},
		review = () => {
			throw new Error("unexpected review");
		},
	} = {},
) {
	const dom = setupDom();
	globalThis.indexedDB = new IDBFactory();
	const { createRoot } = await import("react-dom/client");
	const { QueryClient, QueryClientProvider } =
		await import("@tanstack/react-query");
	const { default: Configurator } =
		await import("../src/components/configurator/ProjectWorkbench.tsx");
	const { emptyBrief } = await import("../src/domain/brief.ts");
	const cache = new QueryClient({
		defaultOptions: { queries: { retry: false } },
	});
	const root = createRoot(dom.element);
	t.after(async () => {
		await dom.dispose(root);
		cache.clear();
		delete globalThis.indexedDB;
	});
	let saved = {
		...knownPv.project,
		inputs: {
			brief: { ...emptyBrief(), system_scope },
			geometry: flatRoof,
			...initial,
		},
	};
	window.history.replaceState(null, "", `?project=${saved.id}#${step}`);
	let dropNextReply = false;
	const requests = [];
	const revisions = new Map();
	const { DraftStore } = await import("../src/data/DraftStore.ts");
	const props = {
		config: { locale: "en", countries: {} },
		session: {
			kind: "guest",
			query_scope: "3".repeat(64),
			claim_pending: false,
			runtime: {
				limits: {
					max_page_size: 30,
					max_json_depth: 32,
					max_body_bytes: 1000000,
				},
				models: {},
			},
		},
		client: {
			isCurrentScope: () => true,
			query: async (path, body) =>
				path === "installation/review"
					? review(body)
					: path === "projects/runs"
						? { items: [], next: null }
						: { schema_version: 1, provider: "woocommerce", products: [] },
			send: async (path, raw) => {
				assert.equal(path, "projects/revise");
				requests.push(raw);
				if (revisions.has(raw)) return revisions.get(raw);
				const { inputs, project_id, expected_revision } = JSON.parse(raw);
				assert.equal(project_id, saved.id);
				assert.equal(expected_revision, saved.revision);
				saved = {
					...saved,
					inputs,
					revision: saved.revision + 1,
					input_sha256: "2".repeat(64),
				};
				revisions.set(raw, saved);
				if (dropNextReply) {
					dropNextReply = false;
					throw new TypeError("connection interrupted");
				}
				return saved;
			},
		},
		store: new DraftStore(),
		recheck() {},
		close: () => true,
	};
	const render = () =>
		act(async () =>
			root.render(
				React.createElement(
					QueryClientProvider,
					{ client: cache },
					React.createElement(Configurator, {
						...props,
						key: saved.revision,
						project: saved,
					}),
				),
			),
		);
	const button = (text, parent = dom.element) =>
		[...parent.querySelectorAll("button")].find(
			(b) => b.textContent.trim() === text,
		);
	const click = async (text, parent) => {
		await until(
			() =>
				button(text, parent)?.matches(":enabled") &&
				!button(text, parent).closest("fieldset[disabled]"),
		);
		await act(async () => button(text, parent).click());
	};
	return {
		button,
		click,
		render,
		dom,
		requests,
		get current() {
			return saved;
		},
		interruptSave() {
			dropNextReply = true;
		},
	};
}
