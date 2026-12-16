import assert from "node:assert/strict";
import { test } from "node:test";
import fixture from "../../../../fixtures/planning/geometry-flat.json" with { type: "json" };
import { readObject } from "../data/readProtocol.ts";
import { activePvGeometry } from "./solarSetup.ts";
import { applyGeometryCommand } from "./geometryCommands.ts";
import { needsRoofExport, sourceAccess, sourceEdit } from "./roofExport.ts";

test("retaining measurements never authorizes a module list for an adopted roof", () => {
	const { geometry } = activePvGeometry(fixture);
	const source = geometry.sources[0]!;
	const inputs = {
		brief: { system_scope: "pv_only" },
		equipment_candidate: { run_id: "selected" },
		geometry: readObject(geometry),
	};
	assert.equal(needsRoofExport(inputs), false);
	for (const status of ["unknown", "prohibited"] as const) {
		const changed = applyGeometryCommand(geometry, sourceEdit(source, status));
		const saved = { ...inputs, geometry: readObject(changed) };
		assert.equal(needsRoofExport(saved), true);
		assert.equal(
			needsRoofExport({ ...saved, equipment_candidate: null }),
			false,
		);
		assert.equal(
			needsRoofExport({ ...saved, brief: { system_scope: "storage_only" } }),
			false,
		);
		assert.equal(changed.sources[0]!.permissions.retain, "permitted");
		assert.equal(changed.sources[0]!.permissions.export, status);
		assert.equal(source.permissions.export, "permitted");
	}
});

test("imported geometry keeps its declared permissions and identifies the source", () => {
	const { geometry } = activePvGeometry(fixture);
	const [row] = sourceAccess(
		{
			geometry_imports: {
				schema_version: 1,
				selected: { survey: "a".repeat(32) },
			},
		},
		geometry,
	);
	assert.equal(row!.locked, true);
	assert.ok(row!.names.includes("Fixture roof"));
	assert.equal(sourceAccess({}, geometry)[0]!.locked, false);
});
