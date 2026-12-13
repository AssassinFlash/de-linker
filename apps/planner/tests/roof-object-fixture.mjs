import { until } from "./dom-fixture.mjs";
import React, { act, useState, useRef } from "react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { emptyBrief } from "../src/domain/brief.ts";

/** Exercise the same roof entry and grouped project edit as the workbench. */
export async function openObjectTools(
	t,
	root,
	{
		initial,
		geometryImports,
		siteCentre,
		locale = "en-GB",
		query,
		config = {},
		rejectEdits = false,
	},
) {
	const { SolarInstallation } =
		await import("../src/components/configurator/SolarInstallation.tsx");
	const brief = emptyBrief();
	if (siteCentre)
		Object.assign(brief.site, {
			longitude: siteCentre[0],
			latitude: siteCentre[1],
			coordinate_basis: "user_entered",
		});
	const saved = {
		brief,
		geometry: initial,
		...(geometryImports ? { geometry_imports: geometryImports } : {}),
	};
	const cache = new QueryClient({
		defaultOptions: { queries: { retry: false } },
	});
	t.after(() => cache.clear());
	const state = { current: initial, edits: 0, valid: true };
	const editing = (active) => {
		state.valid = !active;
	};
	const geometryImport = {
		projectId: "1".repeat(32),
		confirmedInputs: saved,
		onActivity() {},
		recheck() {
			throw new Error("No recheck expected");
		},
	};
	const client = { query, isCurrentScope: () => true };
	function Harness() {
		const [inputs, setInputs] = useState(saved);
		const latest = useRef(saved);
		return React.createElement(SolarInstallation, {
			inputs,
			config: { locale, ...config },
			client,
			session: { query_scope: "2".repeat(64) },
			initialPlan: true,
			disabled: false,
			next() {},
			geometryImport,
			onEditing: editing,
			edit(operation) {
				if (rejectEdits) throw new Error("No edit expected");
				const next = operation(latest.current);
				latest.current = next;
				state.current = next.geometry;
				state.edits++;
				setInputs(next);
				return true;
			},
		});
	}
	await act(async () =>
		root.render(
			React.createElement(
				React.StrictMode,
				null,
				React.createElement(
					QueryClientProvider,
					{ client: cache },
					React.createElement(Harness),
				),
			),
		),
	);
	await act(async () => {
		[...document.querySelectorAll("button")]
			.find(
				(node) => node.textContent.trim() === "Design objects and properties",
			)
			.click();
		await import("../src/components/design/LayoutInspector.tsx");
	});
	// Module evaluation can finish before React commits its Suspense boundary.
	await until(() => document.querySelector("#sc-layout-objects"));
	return state;
}
