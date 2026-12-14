import { useLayoutEffect, useRef, useState, type RefObject } from "react";
import { onMapConsentChange } from "../../data/roofImageryConsent.ts";
import type { SiteOutline, SurveyPlane } from "../../domain/siteOutline.ts";
import type { ComponentProps } from "react";
import type { GeometryDocument, Source } from "../../domain/geometry.ts";
import { canAnchorFirstMapRoof } from "../../domain/mapDrawingBase.ts";
import {
	mapPolygon,
	newMapShapeCommand,
} from "../../domain/mapDrawingGeometry.ts";
import { applyGeometryCommand } from "../../domain/geometryCommands.ts";
import type {
	GeometryCommand,
	GeometryEdit,
} from "../../domain/geometryCommands.ts";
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

export function OutlineAdoption({
	outline,
	selectedPlane,
	choosePlane,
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
	outline: SiteOutline;
	selectedPlane: SurveyPlane | null;
	choosePlane: (plane: SurveyPlane | null) => void;
	geometry: GeometryDocument;
	client: PlannerClient;
	session: Session;
	locale: string;
	projectId: string;
	commit: (command: GeometryCommand) => boolean;
	busy: boolean;
	setBusy: (busy: boolean) => void;
	recheck: () => void;
	mapProps: Pick<ComponentProps<typeof LazyMapViewport>, "disabled" | "select">;
	flight: RefObject<AbortController | null>;
	mounted: RefObject<boolean>;
	current: RefObject<{ geometry: GeometryDocument }>;
	setCompletedApplications: (update: (count: number) => number) => void;
}) {
	const [outlinePitch, setOutlinePitch] = useState(""),
		[outlineBearing, setOutlineBearing] = useState(""),
		[confirmed, setConfirmed] = useState(false),
		[adoptError, setAdoptError] = useState<string | null>(null);
	const request = useRef<AbortController | null>(null);
	const outlinePlanes = outline.planes;
	useLayoutEffect(() => {
		const cancel = () => {
			const pending = request.current;
			if (!pending) return;
			pending.abort();
			if (flight.current === pending) {
				flight.current = null;
				setBusy(false);
			}
			request.current = null;
		};
		const revoke = () => {
			cancel();
			setConfirmed(false);
		};
		setAdoptError(null);
		setOutlinePitch("");
		setOutlineBearing("");
		setConfirmed(false);
		const stop = onMapConsentChange(revoke);
		window.addEventListener("pagehide", revoke);
		return () => {
			stop();
			window.removeEventListener("pagehide", revoke);
			cancel();
		};
	}, [projectId, session.query_scope, outline, selectedPlane, flight, setBusy]);
	async function adoptSiteOutline() {
		if (
			!outline.reference ||
			!confirmed ||
			(outlinePlanes.length > 0 && !selectedPlane) ||
			mapProps.disabled ||
			busy ||
			flight.current ||
			!client.isCurrentScope(session.query_scope)
		)
			return;
		setAdoptError(null);
		let ring: SiteOutline["ring"];
		let pitch: number;
		let bearing: number;
		let roofName: string;
		let calibrationNote: string;
		if (selectedPlane) {
			ring = selectedPlane.polygon;
			pitch = selectedPlane.tilt_deg;
			bearing = selectedPlane.azimuth_deg;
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
			ring = outline.ring;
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
		let command: GeometryCommand;
		let resultDoc: GeometryDocument;
		const id = crypto.randomUUID().replaceAll("-", "");
		const roofId = "roof_" + id;
		try {
			const source: Source = {
				id: "source_" + id,
				kind: "licensed_dataset",
				note: outline.source,
				rights_note: outline.licence,
				rights_basis: "referenced_licence",
				reference_url: outline.reference.url,
				reference_sha256: outline.reference.sha256,
				acquired_at_utc: null,
				spatial_precision_m: null,
				permissions: {
					derive: "permitted",
					retain: "permitted",
					export: "unknown",
				},
				calibration_note: calibrationNote,
			};
			const coord = geometry.coordinate_system;
			let nextCoord = coord;
			let coordEdit: GeometryEdit | null = null;
			if (canAnchorFirstMapRoof(geometry)) {
				const anchorPoint = ring[0]!;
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
					height_reference_position: ring[0]!,
					reference_height_m: 0,
				},
				mapPolygon(ring),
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
		request.current = controller;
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
			setConfirmed(false);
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
			if (request.current === controller) request.current = null;
			if (mounted.current && flight.current === controller) {
				flight.current = null;
				setBusy(false);
			}
		}
	}

	if (!outline.reference) {
		return (
			<div className="sc-site-outline-card">
				<p className="sc-field-help">
					{outline.source} · {outline.licence}
				</p>
				<p className="sc-field-help" role="status">
					{__(
						"This source could not be prepared. Your project inputs remain unchanged.",
						"linker-tools",
					)}
				</p>
			</div>
		);
	}
	return (
		<div className="sc-site-outline-card">
			<p className="sc-field-help">
				{sprintf(__("Detected building: %s", "linker-tools"), outline.source)}
			</p>
			<p className="sc-field-help">
				<a
					href={outline.reference.url}
					target="_blank"
					rel="noopener noreferrer"
				>
					{outline.licence}
				</a>
			</p>
			{outlinePlanes.length > 0 ? (
				<>
					<label className="sc-field">
						<span>{__("Measured roof plane", "linker-tools")}</span>
						<select
							value={selectedPlane?.id ?? ""}
							disabled={busy}
							onChange={(event) =>
								choosePlane(
									outlinePlanes.find(
										(face) => String(face.id) === event.currentTarget.value,
									) ?? null,
								)
							}
						>
							<option value="">
								{__("Select a roof face", "linker-tools")}
							</option>
							{outlinePlanes.map((plane) => (
								<option key={plane.id} value={plane.id}>
									{sprintf(__("Roof plane %d", "linker-tools"), plane.id)} ·{" "}
									{formatDecimal(plane.area_m2, locale)} m²
								</option>
							))}
						</select>
					</label>
					{selectedPlane && (
						<p className="sc-field-help">
							<output>
								{sprintf(
									__(
										"Plane %1$d · %2$s m² · %3$s° tilt · %4$s° azimuth",
										"linker-tools",
									),
									selectedPlane.id,
									formatDecimal(selectedPlane.area_m2, locale),
									formatDecimal(selectedPlane.tilt_deg, locale),
									formatDecimal(selectedPlane.azimuth_deg, locale),
								)}
							</output>
						</p>
					)}
				</>
			) : (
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
							onChange={(event) => setOutlineBearing(event.currentTarget.value)}
						/>
					</label>
				</div>
			)}
			<label className="sc-geometry-check">
				<input
					type="checkbox"
					required
					checked={confirmed}
					disabled={busy || (outlinePlanes.length > 0 && !selectedPlane)}
					onChange={(event) => setConfirmed(event.currentTarget.checked)}
				/>
				{__(
					"I have permission to retain these measurements and derive an editable design from them.",
					"linker-tools",
				)}
			</label>
			<div className="sc-actions">
				<button
					type="button"
					className="sc-button sc-primary"
					disabled={
						busy || !confirmed || (outlinePlanes.length > 0 && !selectedPlane)
					}
					onClick={() => void adoptSiteOutline()}
				>
					{outlinePlanes.length
						? __("Use selected roof plane", "linker-tools")
						: __("Use building outline", "linker-tools")}
				</button>
			</div>
			{adoptError && <Notice error>{adoptError}</Notice>}
		</div>
	);
}
