import { useEffect, useState } from "react";
import type { ComponentProps } from "react";
import type { GeometryDocument, Source, Vec2 } from "../../domain/geometry.ts";
import { canAnchorFirstMapRoof } from "../../domain/mapDrawingBase.ts";
import {
	mapPolygon,
	newMapShapeCommand,
	quantizeMapPosition,
} from "../../domain/mapDrawingGeometry.ts";
import { applyGeometryCommand } from "../../domain/geometryCommands.ts";
import type {
	GeometryCommand,
	GeometryEdit,
} from "../../domain/geometryCommands.ts";
import { manualSource } from "../../domain/geometryEditing.ts";
import { formatDecimal, parseDecimal } from "../../domain/decimal.ts";
import { readGeometry } from "../../domain/validateGeometry.ts";
import { sameJson } from "../../domain/draft.ts";
import policy from "../../contracts/geometry-policy.json" with { type: "json" };
import type { PlannerClient } from "../../data/PlannerClient.ts";
import { ApiError } from "../../data/protocol.ts";
import type { Session } from "../../data/protocol.ts";
import { readObject } from "../../data/readProtocol.ts";
import { readLayoutReview } from "../../data/geometryReview.ts";
import { __, sprintf } from "../../i18n.ts";
import { Notice } from "../Notice.tsx";
import { LazyMapViewport } from "./LazyMapViewport.tsx";

function openUniqueRing(raw: readonly (readonly [number, number])[]): Vec2[] {
	const seen = new Set<string>();
	const ring: Vec2[] = [];
	for (const point of raw) {
		const quantized = quantizeMapPosition(point);
		const key = `${quantized[0]},${quantized[1]}`;
		if (!seen.has(key)) {
			seen.add(key);
			ring.push(quantized);
		}
	}
	return ring;
}

import type { RefObject } from "react";
export function OutlineAdoption({
	geometry,
	client,
	session,
	locale,
	projectId,
	commit,
	busy,
	setBusy,
	recheck,
	mapProps,
	flight,
	mounted,
	current,
	setCompletedApplications,
}: {
	geometry: GeometryDocument;
	client: PlannerClient;
	session: Session;
	locale: string;
	projectId: string;
	commit: (command: GeometryCommand) => boolean;
	busy: boolean;
	setBusy: (busy: boolean) => void;
	recheck: () => void;
	mapProps: Pick<
		ComponentProps<typeof LazyMapViewport>,
		"siteOutline" | "disabled" | "select"
	>;
	flight: RefObject<AbortController | null>;
	mounted: RefObject<boolean>;
	current: RefObject<{ geometry: GeometryDocument }>;
	setCompletedApplications: (update: (count: number) => number) => void;
}) {
	const [selectedPlaneId, setSelectedPlaneId] = useState<number>(
			mapProps.siteOutline?.planes?.[0]?.id ?? 1,
		),
		[outlinePitch, setOutlinePitch] = useState(""),
		[outlineBearing, setOutlineBearing] = useState(""),
		[adoptError, setAdoptError] = useState<string | null>(null);
	const outlinePlanes = mapProps.siteOutline?.planes ?? [];
	const selectedPlane =
		outlinePlanes.find((plane) => plane.id === selectedPlaneId) ??
		outlinePlanes[0] ??
		null;
	useEffect(() => {
		setSelectedPlaneId(mapProps.siteOutline?.planes?.[0]?.id ?? 1);
		setAdoptError(null);
	}, [mapProps.siteOutline]);
	async function adoptSiteOutline() {
		const outline = mapProps.siteOutline;
		if (
			!outline ||
			mapProps.disabled ||
			busy ||
			flight.current ||
			!client.isCurrentScope(session.query_scope)
		)
			return;
		setAdoptError(null);
		let rawRing: readonly (readonly [number, number])[];
		let pitch: number;
		let bearing: number;
		let roofName: string;
		let calibrationNote: string;
		if (outlinePlanes.length > 0 && selectedPlane) {
			rawRing = selectedPlane.polygon;
			pitch = selectedPlane.tilt_deg;
			bearing = ((selectedPlane.azimuth_deg % 360) + 360) % 360;
			roofName = sprintf(__("Roof plane %d", "linker-tools"), selectedPlane.id);
			calibrationNote = sprintf(
				__(
					"Measured 3D roof plane (%1$s° tilt, %2$s° azimuth)",
					"linker-tools",
				),
				formatDecimal(pitch, locale),
				formatDecimal(bearing, locale),
			);
		} else {
			let parsedPitch: number | null = null;
			let parsedBearing: number | null = null;
			try {
				parsedPitch = parseDecimal(outlinePitch, locale);
				parsedBearing = parseDecimal(outlineBearing, locale);
			} catch {
				parsedPitch = null;
			}
			if (
				parsedPitch === null ||
				parsedBearing === null ||
				parsedPitch < 0 ||
				parsedPitch >= 90 ||
				parsedBearing < 0 ||
				parsedBearing >= 360
			) {
				setAdoptError(
					__(
						"Enter a roof pitch between 0° and 90° and a bearing between 0° and 360°.",
						"linker-tools",
					),
				);
				return;
			}
			rawRing = outline.ring;
			pitch = parsedPitch;
			bearing = parsedBearing;
			roofName = sprintf(
				__("Building roof %d", "linker-tools"),
				geometry.roofs.length + 1,
			);
			calibrationNote = __(
				"Building outline adopted with entered roof pitch and bearing.",
				"linker-tools",
			);
		}
		const cleanRing = openUniqueRing(rawRing);
		if (cleanRing.length < 3) {
			setAdoptError(
				__(
					"This roof boundary could not pass the geometry check. Its points remain available for correction.",
					"linker-tools",
				),
			);
			return;
		}
		let command: GeometryCommand;
		let resultDoc: GeometryDocument;
		const id = crypto.randomUUID().replaceAll("-", "");
		const roofId = "roof_" + id;
		try {
			const source: Source = {
				...manualSource("source_" + id, outline.source, outline.licence),
				kind: "user_drawing",
				calibration_note: calibrationNote,
				permissions: {
					derive: "permitted",
					retain: "permitted",
					export: "unknown",
				},
			};
			const coord = geometry.coordinate_system;
			let nextCoord = coord;
			let coordEdit: GeometryEdit | null = null;
			if (canAnchorFirstMapRoof(geometry)) {
				const anchorPoint = cleanRing[0]!;
				nextCoord = {
					...coord,
					north_reference: "true_north",
					north_source_id: source.id,
					anchor: {
						latitude_deg: anchorPoint[1],
						longitude_deg: anchorPoint[0],
						source_id: source.id,
						datum: "EPSG:4326",
					},
				};
				coordEdit = {
					type: "set_coordinate_system",
					before: coord,
					value: nextCoord,
				};
			} else if (
				coord.anchor === null ||
				coord.north_reference !== "true_north"
			) {
				setAdoptError(
					__(
						"The map needs a geographic origin and a recorded true-north reference for this design.",
						"linker-tools",
					),
				);
				return;
			}
			const withSource = readGeometry(
				{
					...geometry,
					coordinate_system: nextCoord,
					sources: [...geometry.sources, source],
				},
				policy,
			);
			const shape = newMapShapeCommand(
				withSource,
				{
					kind: "roof",
					identity: { id: roofId, name: roofName, source_id: source.id },
					pitch_deg: pitch,
					bearing_deg: bearing,
					height_reference_position: cleanRing[0]!,
					reference_height_m: 0,
				},
				mapPolygon(cleanRing),
			);
			if (shape.type !== "group")
				throw new Error("map_drawing_command_invalid");
			command = {
				type: "group",
				before: geometry,
				edits: [
					{ type: "put_source", before: null, value: source },
					...(coordEdit ? [coordEdit] : []),
					...shape.edits,
				],
			};
			resultDoc = applyGeometryCommand(geometry, command);
		} catch {
			setAdoptError(
				__(
					"This roof boundary could not pass the geometry check. Its points remain available for correction.",
					"linker-tools",
				),
			);
			return;
		}
		const controller = new AbortController();
		flight.current = controller;
		setBusy(true);
		const before = geometry;
		const admitted = () =>
			mounted.current &&
			flight.current === controller &&
			!controller.signal.aborted &&
			client.isCurrentScope(session.query_scope) &&
			sameJson(current.current.geometry, before);
		try {
			const report = readLayoutReview(
				await client.query(
					"geometry/review",
					{
						schema_version: 1,
						project_id: projectId,
						geometry: readObject(resultDoc),
					},
					session.query_scope,
					controller.signal,
				),
			);
			if (!admitted()) return;
			if (
				!report.review_complete ||
				report.diagnostics_truncated ||
				report.issues.some(
					(issue) =>
						(issue.object_id === roofId &&
							issue.kind === "invalid_roof_polygon") ||
						((issue.object_id === roofId || issue.roof_id === roofId) &&
							issue.category === "numerical_limit"),
				)
			) {
				setAdoptError(
					__(
						"This roof boundary could not pass the geometry check. Its points remain available for correction.",
						"linker-tools",
					),
				);
				return;
			}
			if (!commit(command)) {
				setAdoptError(
					__(
						"The project changed before this roof could be added. The drawing has been kept.",
						"linker-tools",
					),
				);
				return;
			}
			mapProps.select(roofId);
			setCompletedApplications((count) => count + 1);
		} catch (cause) {
			if (!mounted.current || controller.signal.aborted) return;
			setAdoptError(
				__(
					"The roof check or local save could not be completed. The drawing and its entered values remain available.",
					"linker-tools",
				),
			);
			if (
				cause instanceof ApiError &&
				([401, 403].includes(cause.status) || cause.code === "session_changed")
			)
				recheck();
		} finally {
			if (mounted.current && flight.current === controller) {
				flight.current = null;
				setBusy(false);
			}
		}
	}

	if (!mapProps.siteOutline) return null;
	return (
		<div className="sc-site-outline-card">
			<p className="sc-field-help">
				{sprintf(
					__("Detected building: %s", "linker-tools"),
					mapProps.siteOutline.source,
				)}
			</p>
			{outlinePlanes.length > 0 ? (
				<div className="sc-actions">
					<label className="sc-field">
						<span>{__("Measured roof plane", "linker-tools")}</span>
						<select
							value={selectedPlane?.id ?? ""}
							disabled={busy}
							onChange={(event) =>
								setSelectedPlaneId(Number(event.currentTarget.value))
							}
						>
							{outlinePlanes.map((plane) => (
								<option key={plane.id} value={plane.id}>
									{sprintf(
										__(
											"Plane %1$d · %2$s m² · %3$s° tilt · %4$s° azimuth",
											"linker-tools",
										),
										plane.id,
										formatDecimal(plane.area_m2, locale),
										formatDecimal(plane.tilt_deg, locale),
										formatDecimal(plane.azimuth_deg, locale),
									)}
								</option>
							))}
						</select>
					</label>
					<button
						type="button"
						className="sc-button sc-primary"
						disabled={busy || !selectedPlane}
						onClick={() => void adoptSiteOutline()}
					>
						{__("Use selected roof plane", "linker-tools")}
					</button>
				</div>
			) : (
				<>
					<div className="sc-geometry-fields">
						<label className="sc-field">
							<span>{__("Roof pitch (°)", "linker-tools")}</span>
							<input
								name="outline_pitch"
								inputMode="decimal"
								value={outlinePitch}
								disabled={busy}
								onChange={(event) => setOutlinePitch(event.currentTarget.value)}
							/>
						</label>
						<label className="sc-field">
							<span>{__("Down-slope bearing (°)", "linker-tools")}</span>
							<input
								name="outline_bearing"
								inputMode="decimal"
								value={outlineBearing}
								disabled={busy}
								onChange={(event) =>
									setOutlineBearing(event.currentTarget.value)
								}
							/>
						</label>
					</div>
					<div className="sc-actions">
						<button
							type="button"
							className="sc-button sc-primary"
							disabled={busy}
							onClick={() => void adoptSiteOutline()}
						>
							{__("Use building outline", "linker-tools")}
						</button>
					</div>
				</>
			)}
			{adoptError && <Notice error>{adoptError}</Notice>}
		</div>
	);
}
