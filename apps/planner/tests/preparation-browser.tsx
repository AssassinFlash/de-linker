/** Browser tests enter the same project and calculation routes as the configurator. */
import ProjectWorkbench from "../src/components/configurator/ProjectWorkbench.tsx";
import { DraftStore } from "../src/data/DraftStore.ts";
import { createRoot } from "react-dom/client";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { ToolIdentity } from "../src/components/ToolIdentity.tsx";

import type { JsonObject, Session } from "../src/data/protocol.ts";
import type { PlannerClient } from "../src/data/PlannerClient.ts";
import fixture from "./fixtures/preparation-flow-linux-x86_64.json";
import german from "../../../plugins/linker-tools/languages/linker-tools-de_DE_formal-cf89287c9001d7518d0d20e58c3eb721.json";
import "../../../plugins/linker-commerce/content/windpress/tokens.css";
import "../../../plugins/linker-commerce/content/windpress/planner.css";
import "../../../plugins/linker-commerce/content/windpress/planner-site-energy.css";
import "../../../plugins/linker-commerce/content/windpress/planner-equipment.css";
import "../../../plugins/linker-commerce/content/windpress/planner-report.css";

const options = new URLSearchParams(window.location.search),
	de = options.get("lang") === "de",
	weather = options.get("task") === "weather",
	raw = structuredClone(weather ? fixture.weather_run : fixture.pv_run),
	project = weather ? fixture.weather_project : fixture.pv_project,
	scope = "a".repeat(64),
	status = structuredClone(fixture.weather_status);
const setupMode = options.get("view") === "setup";
const dictionary = german.locale_data.messages as Record<string, unknown>;
document.documentElement.lang = de ? "de" : "en";
window.wp = {
	i18n: {
		__(message) {
			const entry = dictionary[message];
			return de && Array.isArray(entry) && typeof entry[0] === "string"
				? entry[0]
				: message;
		},
		sprintf(format, ...values) {
			let index = 0;
			return format.replace(
				/%(?:(\d+)\$)?[sd]/g,
				(_match, position: string | undefined) =>
					String(
						values[position === undefined ? index++ : Number(position) - 1],
					),
			);
		},
	},
};
for (const weight of [400, 600] as const) {
	const font = new FontFace(
		"Plus Jakarta Sans",
		`url(${new URL(`../../../plugins/linker-commerce/assets/fonts/plus-jakarta-sans-${weight}.ttf`, import.meta.url).href})`,
		{ weight: String(weight) },
	);
	document.fonts.add(await font.load());
}
const unknown = weather && options.get("status") === "unknown";
const response: JsonObject = unknown
	? { ...raw, state: "failed", result: null, result_sha256: null }
	: raw;
const observed = unknown
	? {
			...status,
			task_state: "failed",
			acquisition_state: "fetching",
			observation: null,
			capture_sha256: null,
		}
	: status;
const session: Session = {
	schema_version: 1,
	kind: "guest",
	claim_pending: false,
	cookie_confirmed: true,
	expires_at: 2147483647,
	nonce: "fixture",
	query_scope: scope,
	runtime: {
		schema_version: 1,
		runtime_sha256: "d".repeat(64),
		models: {
			report: "planning_report_v1",
			comparison: "frozen_energy_comparison_v1",
		},
		limits: {
			max_json_depth: 32,
			max_body_bytes: 16777216,
			max_csv_bytes: 1048576,
			max_page_size: 100,
		},
	},
};
let setupRun: JsonObject | null = setupMode ? null : response;
const client = {
	isCurrentScope: (value: string) => value === scope,
	async query(path: string, body: JsonObject) {
		if (path === "projects/runs")
			return {
				items: setupRun
					? [
							{
								id: setupRun.id,
								project_id: project.id,
								revision: setupRun.revision,
								manifest_sha256: setupRun.manifest_sha256,
								result_sha256: setupRun.result_sha256,
								state: setupRun.state,
								is_current: true,
								created_at: 1700000000,
								task_kind: weather
									? "acquire_pvgis_tmy_weather_v1"
									: "prepare_roof_pv_reference_v1",
							},
						]
					: [],
				next: null,
			};
		if (path === "runs/read") return setupRun;
		if (path === "projects/read") return project;
		if (path === "assets/read")
			return body.asset_id === fixture.weather_run.result.prepared_asset.id
				? fixture.weather_run.result.prepared_asset
				: raw.result.prepared_asset;
		if (path === "runs/weather/status")
			return setupMode
				? {
						...observed,
						task_state: "queued",
						acquisition_state: "not_started",
						observation: null,
						capture_sha256: null,
					}
				: observed;
		throw new Error("unexpected_fixture_query");
	},
	send(path: string, serialized: string) {
		if (path === "projects/revise") {
			const command = JSON.parse(serialized);
			return Promise.resolve({
				...project,
				revision: command.expected_revision + 1,
				input_sha256: "e".repeat(64),
				inputs: command.inputs,
			});
		}
		if (setupMode && path === (weather ? "runs/weather" : "runs/pv")) {
			const body = JSON.parse(serialized) as JsonObject;
			const template = weather ? fixture.weather_run : fixture.pv_run;
			setupRun = {
				...template,
				state: "queued",
				result: null,
				result_sha256: null,
				revision: body.expected_revision!,
				manifest: {
					...template.manifest,
					revision: body.expected_revision!,
				},
			};
			return Promise.resolve(setupRun);
		}
		throw new Error("fixture_has_no_mutation_transport");
	},
} as unknown as PlannerClient;

const initial =
	options.get("blank") === "1"
		? { ...project, inputs: { geometry: project.inputs.geometry } }
		: project;
const url = new URL(location.href);
url.searchParams.set("project", project.id);
if (!setupMode) url.searchParams.set("run", String(raw.id));
else if (!url.searchParams.has("energy_view") && !url.searchParams.has("run"))
	url.searchParams.set("energy_view", weather ? "weather" : "pv");
url.hash = "sc-energy";
window.history.replaceState(null, "", url);
const store = new DraftStore();
const target = document.querySelector<HTMLElement>("[data-linker-planner]");
if (!target) throw new Error("missing_fixture_root");
const fixtureRoot = createRoot(target);
fixtureRoot.render(
	<QueryClientProvider
		client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}
	>
		<ProjectWorkbench
			project={initial}
			client={client}
			session={session}
			store={store}
			close={() => true}
			config={{
				locale: de ? "de-DE" : "en-GB",
				baseUrl: "/",
				nonceUrl: "/",
				countries: {},
			}}
			recheck={() => {
				throw new Error("fixture_identity_changed");
			}}
		/>
		<ToolIdentity />
	</QueryClientProvider>,
);
// The standalone development entry can be replaced before Vite reloads it.
// Release its former React root before a refreshed module mounts another one.
import.meta.hot?.dispose(() => fixtureRoot.unmount());
