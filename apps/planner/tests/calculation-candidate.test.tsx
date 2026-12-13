import assert from "node:assert/strict";
import test from "node:test";
import { act } from "react";
import { createRoot } from "react-dom/client";
import { setupDom } from "./dom-fixture.mjs";
import { beginDraft } from "../src/domain/draft.ts";
import { useCalculationCandidate } from "../src/components/energy/useCalculationCandidate.ts";
import fixture from "./fixtures/dc-plant-energy-run.json" with { type: "json" };

test("a historical equipment choice rechecks site demand and product evidence before applying its capacity", async (t) => {
	const dom = setupDom();
	const root = createRoot(dom.element);
	t.after(() => dom.dispose(root));
	const selection = fixture.project.inputs.equipment_plant.units[0].selection;
	const candidate = {
		selection,
		usable_energy_kwh: 12,
		id: "b".repeat(64),
		assessment_sha256: "c".repeat(64),
	};
	const inputs = { brief: { site: { country_code: "NL" } } };
	const draft = beginDraft({ ...fixture.project, inputs });
	const run = {
		project_id: fixture.project.id,
		id: "a".repeat(32),
		manifest_sha256: "d".repeat(64),
	};
	const products = Object.entries(selection.product_revisions).map(
		([id, revision]) => ({
			id: Number(id),
			canonical_product_id: Number(id),
			model: "Fixture",
			product_revision: revision,
			brand: "Test",
			device_class: "hybrid_inverter",
			figures: {},
		}),
	);
	let apply,
		updated,
		frozen = { brief: { site: { country_code: "DE" } } },
		prepared = true;
	const views = [];
	function ControlledSearch() {
		apply = useCalculationCandidate({
			session: { query_scope: "e".repeat(64) },
			draft,
			blocked: false,
			route: {
				runs: { run: { data: run }, runId: run.id },
				chooseView: (view) => views.push(view),
			},
			edit(operation) {
				updated = operation(inputs);
				return true;
			},
			setError: () => {},
			client: {
				isCurrentScope: () => true,
				async query(path) {
					if (path === "products/current")
						return {
							schema_version: 1,
							provider: "woocommerce",
							products,
							figure_projection_version: prepared ? 2 : 1,
							compatibility_origin: "woocommerce",
						};
					assert.equal(path, "runs/inputs");
					return {
						schema_version: 1,
						run_id: run.id,
						project_id: run.project_id,
						manifest_sha256: run.manifest_sha256,
						inputs: frozen,
					};
				},
			},
		});
		return null;
	}
	await act(async () => root.render(<ControlledSearch />));
	await assert.rejects(() => apply(candidate), {
		code: "equipment_selection_changed",
	});
	assert.equal(updated, undefined);
	frozen = structuredClone(inputs);
	prepared = false;
	await assert.rejects(() => apply(candidate), {
		code: "product_evidence_changed",
	});
	assert.equal(updated, undefined);
	prepared = true;
	await apply(candidate);
	assert.equal(updated.energy_scenario.battery.usable_window_kwh, 12);
	assert.equal(
		updated.equipment_selection.inverter_product_id,
		selection.inverter_product_id,
	);
	assert.deepEqual(views, ["scenario"]);
});
