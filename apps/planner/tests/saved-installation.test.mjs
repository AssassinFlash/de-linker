import test from "node:test";
import assert from "node:assert/strict";
import { act } from "react";
import { enter, until } from "./dom-fixture.mjs";
import { savedProject } from "./saved-project.mjs";
import { emptyInstallation } from "../src/domain/installation.ts";
import flat from "../../../fixtures/planning/geometry-flat.json" with { type: "json" };

const material = {
	id: "existing",
	name: "Old mounting rail",
	kind: "mounting",
	circuit_id: null,
	quantity: 2,
	unit: "piece",
	specification: "Synthetic rail",
	source_note: "Archived drawing",
};
test("storage projects reopen their material records, block leaving a pending form and recover an interrupted save", async (t) => {
	const state = await savedProject(t, {
		step: "sc-project",
		system_scope: "storage_only",
		initial: {
			installation: { ...emptyInstallation(), materials: [material] },
		},
	});
	const { render, button, click, requests } = state;
	await render();
	await until(() => button("Installation routing"));
	await click("Installation routing");
	// Let Node finish compiling the same lazy chunk requested by the page.
	await act(async () => {
		await import("../src/components/installation/ProjectRouting.tsx");
	});
	await until(() => document.body.textContent.includes(material.name));
	await click("Add installation material");
	assert.equal(button("Save snapshot").disabled, true);
	await click("Continue with storage");
	assert.equal(location.hash, "#sc-project");
	const fields = document.querySelector("#sc-installation form").elements;
	await enter(fields.namedItem("name"), "Service disconnector");
	await act(async () => {
		fields.namedItem("kind").value = "protection";
		fields
			.namedItem("kind")
			.dispatchEvent(new window.Event("change", { bubbles: true }));
	});
	await enter(fields.namedItem("quantity"), "3");
	await enter(fields.namedItem("specification"), "Project device");
	await enter(fields.namedItem("source"), "Site record");
	await click("Apply properties");
	state.interruptSave();
	await click("Save snapshot");
	await click("Retry save");
	await until(() => document.body.textContent.includes("Saved · revision 2"));
	assert.equal(requests.length, 2);
	assert.equal(requests[0], requests[1]);
	assert.deepEqual(state.current.inputs.installation.materials[0], material);
	assert.equal(state.current.inputs.installation.materials[1].quantity, 3);
	assert.deepEqual(state.current.inputs.geometry, flat);
	await render();
	await click("Installation routing");
	await until(() => document.body.textContent.includes("Service disconnector"));
	assert.match(document.body.textContent, /Old mounting rail/);
});
test("roof project reopens a precise array edit through the ordinary project revision", async (t) => {
	const state = await savedProject(t);
	const { click, render } = state;
	await render();
	await click("Open roof layout");
	await click("Design objects and properties");
	await act(async () => {
		await import("../src/components/design/LayoutInspector.tsx");
	});
	await click(flat.arrays[0].name);
	await click("Edit numeric properties");
	await enter(document.querySelector('[name="rows"]'), "1");
	await click("Apply properties");
	await until(() => document.body.textContent.includes("Saved · revision 2"));
	assert.equal(state.current.inputs.geometry.arrays[0].rows, 1);
	assert.equal(state.current.inputs.geometry.arrays[0].id, flat.arrays[0].id);
	await render();
	await click("Open roof layout");
	await click("Design objects and properties");
	await click(flat.arrays[0].name);
	await click("Edit numeric properties");
	assert.equal(document.querySelector('[name="rows"]').value, "1");
});

test("a conflicting installation review hides the superseded quantities and preserves the declared materials", async (t) => {
	const { ApiError } = await import("../src/data/protocol.ts");
	const installation = { ...emptyInstallation(), materials: [material] };
	let conflict = false;
	const state = await savedProject(t, {
		step: "sc-project",
		initial: { installation },
		review(body) {
			if (conflict) throw new ApiError(409, "conflict");
			const hash = "a".repeat(64);
			return {
				schema_version: 1,
				method: "installation_route_takeoff_v1",
				project_id: body.project_id,
				project_revision: body.expected_revision,
				qualified: false,
				geometry_sha256: hash,
				prepared_inputs: { ...body.installation, geometry_sha256: hash },
				cables: [],
				material_review: {
					method: "project_declared_installation_materials_v1",
					qualified: false,
					complete_bos: false,
					rows: [
						{
							...material,
							circuit_status: "not_linked",
							verification: "not_assessed",
						},
					],
				},
			};
		},
	});
	await state.render();
	await state.click("Installation routing");
	const review = () => state.click("Review routes and circuit conditions");
	await review();
	const result = () =>
		document.body.textContent.includes("Material entries reviewed.");
	await until(result);
	conflict = true;
	await review();
	await until(() =>
		document.body.textContent.includes("The saved project changed."),
	);
	assert.equal(result(), false);
	assert.match(document.body.textContent, /Old mounting rail/);
	assert.equal(state.requests.length, 0);
	assert.deepEqual(state.current.inputs.installation, installation);
});
