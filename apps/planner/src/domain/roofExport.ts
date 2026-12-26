import type { JsonObject } from "../data/protocol.ts";
import type { GeometryDocument, Source } from "./geometry.ts";
import { readGeometryImports } from "./geometryImports.ts";
import { isStorageOnly } from "./energyScenario.ts";
import { KNOWN_PV_MODEL, referenceDraft } from "./pvgisReference.ts";
import { activePvGeometry } from "./solarSetup.ts";

export type ExportRight = Source["permissions"]["export"];

export function sourceEdit(before: Source, permission: ExportRight) {
	return {
		type: "put_source" as const,
		before,
		value: {
			...before,
			permissions: { ...before.permissions, export: permission },
		},
	};
}

export function sourceAccess(inputs: JsonObject, geometry: GeometryDocument) {
	const locked = readGeometryImports(inputs.geometry_imports).selected;
	return geometry.sources.map((source) => ({
		source,
		locked: Object.hasOwn(locked, source.id),
		location: geometry.coordinate_system.anchor?.source_id === source.id,
		north: geometry.coordinate_system.north_source_id === source.id,
		names: [
			...geometry.roofs,
			...geometry.arrays,
			...geometry.obstacles,
			...geometry.keepouts,
		]
			.filter((item) => item.source_id === source.id)
			.map((item) => item.name),
	}));
}

// An adopted roof design includes the module list in its report. Other report
// types can use a subset of sources; the server decides which ones they need.
export function needsRoofExport(inputs: JsonObject) {
	if (
		!inputs.equipment_candidate ||
		!inputs.geometry ||
		isStorageOnly(inputs) ||
		referenceDraft(inputs).model === KNOWN_PV_MODEL
	)
		return false;
	const { geometry, arrays } = activePvGeometry(inputs.geometry);
	return (
		arrays.length > 0 &&
		geometry.sources.some((s) => s.permissions.export !== "permitted")
	);
}
