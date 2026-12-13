import type { Vec2, RoofFace } from "../../domain/geometry.ts";
import {
	pixelToUv,
	type ImageCalibration,
} from "../../domain/imageCalibration.ts";
import type { GeometryValues } from "./GeometryForm.tsx";
import { roofPlane } from "../../domain/geometryEditing.ts";
import type { GeometryEdit } from "../../domain/geometryCommands.ts";
export type CalibrationCommand = {
	type: "group";
	edits: readonly [
		Extract<GeometryEdit, { type: "put_source" }>,
		Extract<GeometryEdit, { type: "put_roof" }>,
	];
};

export function calibratedRoof(
	trace: readonly Vec2[],
	calibration: ImageCalibration,
	targetRoof: RoofFace | null,
	values: GeometryValues,
): CalibrationCommand {
	const ring = trace.map((point) => pixelToUv(point, calibration));
	// Drawing datum: the outline's own lower-left corner becomes UV (0, 0).
	const minU = Math.min(...ring.map(([u]) => u)),
		minV = Math.min(...ring.map(([, v]) => v));
	const boundary = ring.map(([u, v]) => [u - minU, v - minV] as const);
	const name = targetRoof ? targetRoof.name : values.text("roof").trim();
	const source = {
		id: "source_" + crypto.randomUUID().replaceAll("-", ""),
		kind: "user_drawing" as const,
		note: values.text("source"),
		rights_note: values.text("rights"),
		reference_url: null,
		reference_sha256: null,
		acquired_at_utc: null,
		spatial_precision_m: values.number("precision", {
			optional: true,
			min: 0,
		}),
		calibration,
		calibration_note: values.text("note"),
		rights_basis: "user_attestation" as const,
		permissions: {
			derive: "permitted" as const,
			retain: "permitted" as const,
			export: values.text("export") as "permitted" | "unknown" | "prohibited",
		},
	};
	// The one authoritative face constructor: U is cross-slope, V runs
	// down-slope and the upward normal's horizontal direction is the
	// declared bearing. The drawing's page-down is that same down-slope
	// direction, so the traced ring enters the frame unchanged.
	const plane = roofPlane(
		calibration.applied_pitch_deg ?? 0,
		calibration.downslope_bearing_deg,
		targetRoof?.origin_enu ?? [0, 0, 0],
	);
	const roof: RoofFace = {
		id: targetRoof?.id ?? "roof_" + crypto.randomUUID().replaceAll("-", ""),
		name,
		source_id: source.id,
		origin_enu: plane.origin_enu,
		u_axis_enu: plane.u_axis_enu,
		v_axis_enu: plane.v_axis_enu,
		boundary_uv: boundary,
		holes_uv: targetRoof?.holes_uv ?? [],
	};
	const edits: CalibrationCommand["edits"] = [
		{ type: "put_source", before: null, value: source },
		{ type: "put_roof", before: targetRoof, value: roof },
	];
	return { type: "group", edits };
}
