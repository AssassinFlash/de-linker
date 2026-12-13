import { useEffect, useRef, useState } from "react";
import type { ComponentProps } from "react";
import type { PlaceImagery } from "../../domain/place.ts";
import type { GeometryDocument } from "../../domain/geometry.ts";
import type { MapRoofFields } from "../../domain/mapRoofDraft.ts";
import type { MapFeatureFields } from "../../domain/mapFeatureDraft.ts";
import type { MapDrawingDraft } from "../../domain/mapDrawingDraft.ts";
import { canAnchorFirstMapRoof } from "../../domain/mapDrawingBase.ts";
import {
	editMapDrawingVertex,
	mapDrawingDraftCommand,
	appendMapDrawingVertex,
	mapDrawingReviewTarget,
} from "../../domain/mapDrawingDraft.ts";
import { drawingBridge } from "../../domain/mapDrawingGeometry.ts";
import { applyGeometryCommand } from "../../domain/geometryCommands.ts";
import type { GeometryCommand } from "../../domain/geometryCommands.ts";
import { sameJson } from "../../domain/draft.ts";
import { useMapDrawingDraft } from "../../data/useMapDrawingDraft.ts";
import type { MapInteraction } from "../../data/mapInteraction.ts";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import { ApiError } from "../../data/protocol.ts";
import type { Session } from "../../data/protocol.ts";
import { readObject } from "../../data/readProtocol.ts";
import { readLayoutReview } from "../../data/geometryReview.ts";
import { __, sprintf } from "../../i18n.ts";
import { revealActionResult } from "../revealActionResult.ts";
import { LazyMapViewport } from "./LazyMapViewport.tsx";

export function useSurveyDrawing({
	geometry,
	previewGeometry,
	confirmedGeometry,
	projectId,
	locale,
	session,
	client,
	recheck,
	recoveryScopes,
	recoveryChecking,
	commit,
	onActivity,
	...mapProps
}: Omit<ComponentProps<typeof LazyMapViewport>, "document" | "interaction"> & {
	geometry: GeometryDocument;
	previewGeometry?: GeometryDocument;
	confirmedGeometry: GeometryDocument | null;
	projectId: string;
	locale: string;
	session: Session;
	client: PlannerClient;
	recheck: () => void;
	recoveryScopes?: readonly string[] | undefined;
	recoveryChecking?: boolean | undefined;
	commit: (command: GeometryCommand) => boolean;
	onActivity: (active: boolean) => void;
}) {
	const journal = useMapDrawingDraft({
		projectId,
		geometry,
		confirmedGeometry,
		locale,
		session,
		client,
		recoveryScopes,
		recoveryChecking,
	});
	const { drawing, active } = journal;
	const [readyAerial, setReadyAerial] = useState<PlaceImagery | null>(null);
	const [error, setError] = useState<string | null>(null),
		[invalidField, setInvalidField] = useState<string | null>(null),
		[busy, setBusy] = useState(false),
		[unchanged, setUnchanged] = useState(false),
		[completedApplications, setCompletedApplications] = useState(0);
	const flight = useRef<AbortController | null>(null),
		mounted = useRef(true),
		result = useRef<HTMLElement>(null);
	const current = useRef({ geometry, active, drawing });
	current.current = { geometry, active, drawing };
	const stale = drawing !== null && !sameJson(drawing.before, geometry);
	const protectedResult =
		drawing?.prepared_geometry && sameJson(drawing.prepared_geometry, geometry);
	let geographicReady = true;
	try {
		drawingBridge(geometry);
	} catch {
		geographicReady = false;
	}
	const firstMapRoof = canAnchorFirstMapRoof(geometry);
	const canStartDrawing =
		!mapProps.disabled &&
		!journal.checking &&
		!journal.storageFailed &&
		(geographicReady ||
			(firstMapRoof && mapProps.siteCentre != null && readyAerial !== null));
	useEffect(() => {
		onActivity(active || busy || (journal.writing && drawing !== null));
		return () => onActivity(false);
	}, [active, busy, journal.writing, drawing !== null, onActivity]);
	useEffect(() => {
		mounted.current = true;
		return () => {
			mounted.current = false;
			flight.current?.abort();
		};
	}, []);
	useEffect(() => {
		if (completedApplications > 0) revealActionResult(result.current);
	}, [completedApplications]);
	useEffect(
		() => setUnchanged(false),
		[geometry, projectId, session.query_scope, mapProps.selected],
	);
	function begin(input: Parameters<typeof journal.begin>[0]) {
		if (input.kind === "new_roof" && !canStartDrawing) return;
		setError(null);
		setInvalidField(null);
		setUnchanged(false);
		try {
			if (!journal.begin(input)) return;
			const started = journal.latest.current;
			if (input.kind === "new_roof" && started?.schema_version === 1) {
				const imagery = readyAerial;
				void journal
					.update({
						...started,
						fields: {
							...started.fields,
							name: sprintf(
								__("Roof face %d", "linker-tools"),
								geometry.roofs.length + 1,
							),
							// This is the chosen local origin, not a measured building height.
							height: canAnchorFirstMapRoof(geometry) ? "0" : "",
							...(imagery
								? {
										source: imagery.credit,
										rights: `${imagery.licence} (${imagery.licence_url})`,
										// The editing lookup returns only sources permitting derived geometry.
										permission: true,
										calibration: __(
											"Manually traced on aerial imagery; pitch and direction entered by the user.",
											"linker-tools",
										),
									}
								: {}),
						},
					})
					.catch(() => undefined);
			}
		} catch {
			setError(
				__(
					"This boundary cannot be edited on the map. Numeric properties remain available.",
					"linker-tools",
				),
			);
		}
	}
	function change(next: MapDrawingDraft) {
		if (busy || !client.isCurrentScope(session.query_scope)) return;
		setError(null);
		setInvalidField(null);
		setUnchanged(false);
		void journal.update(next).catch(() => undefined);
	}
	function field<K extends keyof MapRoofFields>(
		name: K,
		value: MapRoofFields[K],
	) {
		if (drawing?.schema_version === 1)
			change({
				...drawing,
				prepared_geometry: null,
				fields: {
					...drawing.fields,
					[name]: value,
					...(name === "source" || name === "rights"
						? { permission: false }
						: {}),
				},
			});
	}
	function inputFailure() {
		setError(
			__(
				"The point or edit could not be accepted. Your previous drawing is still available.",
				"linker-tools",
			),
		);
	}
	function featureField<K extends keyof MapFeatureFields>(
		name: K,
		value: MapFeatureFields[K],
	) {
		if (drawing?.schema_version === 3)
			change({
				...drawing,
				prepared_geometry: null,
				fields: {
					...drawing.fields,
					[name]: value,
					source_confirmed: name === "source_confirmed" && value === true,
				},
			});
	}
	const matchesAerial =
		drawing?.schema_version === 1 &&
		readyAerial !== null &&
		drawing.fields.source === readyAerial.credit &&
		drawing.fields.rights ===
			`${readyAerial.licence} (${readyAerial.licence_url})`;
	const requiresAerial = firstMapRoof && drawing?.schema_version === 1;
	const interaction: MapInteraction | null =
		active && drawing && !stale && !busy && (!requiresAerial || matchesAerial)
			? {
					key: drawing.key,
					requiresAerial,
					phase: drawing.phase,
					vertices: drawing.vertices,
					referencePosition:
						drawing.schema_version === 1
							? drawing.height_reference_position
							: null,
					append(point) {
						try {
							const value = journal.latest.current;
							if (!value) throw new Error("unexpected_append");
							change(appendMapDrawingVertex(value, point));
						} catch {
							inputFailure();
						}
					},
					transaction(transaction) {
						try {
							let value = journal.latest.current!;
							for (const step of transaction.steps) {
								if (step.action === "draw")
									throw new Error("unexpected_draw_transaction");
								value = editMapDrawingVertex(value, step.geometry, step.action);
							}
							change(value);
						} catch {
							inputFailure();
							void journal.pause();
						}
					},
					failed() {
						inputFailure();
						void journal.pause();
					},
					interrupted() {
						void journal.pause();
					},
				}
			: null;
	async function apply() {
		const value = journal.latest.current;
		if (
			!value ||
			flight.current ||
			stale ||
			!client.isCurrentScope(session.query_scope)
		)
			return;
		const controller = new AbortController();
		flight.current = controller;
		setBusy(true);
		setError(null);
		setInvalidField(null);
		if (!(await journal.flush())) {
			flight.current = null;
			setBusy(false);
			return;
		}
		let command: GeometryCommand, result: GeometryDocument;
		try {
			command = mapDrawingDraftCommand(value);
			result = applyGeometryCommand(value.before, command);
		} catch (cause) {
			const field = (cause as { field?: unknown } | null)?.field;
			setInvalidField(typeof field === "string" ? field : null);
			setError(
				value.schema_version === 3
					? __(
							"Some feature or source details are missing or invalid. Your entries have been kept.",
							"linker-tools",
						)
					: value.schema_version === 2
						? __(
								"Review the boundary and its recorded source details. Your edits have been kept.",
								"linker-tools",
							)
						: __(
								"Some roof or source details are missing or invalid. Review the roof properties and source permissions. Your entries have been kept.",
								"linker-tools",
							),
			);
			flight.current = null;
			setBusy(false);
			return;
		}
		const admitted = (expected: MapDrawingDraft = value) =>
			mounted.current &&
			flight.current === controller &&
			!controller.signal.aborted &&
			client.isCurrentScope(session.query_scope) &&
			current.current.active &&
			current.current.drawing?.key === value.key &&
			sameJson(current.current.geometry, value.before) &&
			sameJson(journal.latest.current, expected);
		try {
			if (!admitted()) return;
			const changed = !sameJson(result, value.before);
			if (changed) {
				const report = readLayoutReview(
					await client.query(
						"geometry/review",
						{
							schema_version: 1,
							project_id: projectId,
							geometry: readObject(result),
						},
						session.query_scope,
						controller.signal,
					),
				);
				if (!admitted()) return;
				const target = mapDrawingReviewTarget(value);
				if (
					!report.review_complete ||
					report.diagnostics_truncated ||
					report.issues.some(
						(issue) =>
							(issue.object_id === target.id &&
								issue.kind === target.invalid) ||
							// An invalid parent roof makes the service skip its shapes.
							// Absence of a target diagnostic cannot validate that shape.
							(issue.object_id === target.roof &&
								issue.kind === "invalid_roof_polygon") ||
							((issue.object_id === target.id ||
								issue.roof_id === target.roof) &&
								issue.category === "numerical_limit"),
					)
				) {
					setError(
						value.schema_version !== 1
							? __(
									"The geometry check could not validate this boundary. Your edits remain available for correction.",
									"linker-tools",
								)
							: __(
									"This roof boundary could not pass the geometry check. Its points remain available for correction.",
									"linker-tools",
								),
					);
					return;
				}
			}
			// Protect both sides of the commit/persist boundary before exposing a
			// project change. Unknown storage outcomes never discard raw vertices.
			const prepared = { ...value, prepared_geometry: result };
			await journal.update(prepared);
			if (!admitted(prepared)) return;
			if (changed && !commit(command)) {
				setError(
					value.schema_version !== 1
						? __(
								"The project changed before this boundary edit could be applied. Your edit has been kept.",
								"linker-tools",
							)
						: __(
								"The project changed before this roof could be added. The drawing has been kept.",
								"linker-tools",
							),
				);
				return;
			}
			setUnchanged(!changed);
			journal.deactivate();
			setCompletedApplications((count) => count + 1);
		} catch (cause) {
			if (!mounted.current || controller.signal.aborted) return;
			setError(
				value.schema_version !== 1
					? __(
							"The boundary check or browser save could not be completed. Your edits remain available.",
							"linker-tools",
						)
					: __(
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
	function drawingStatus(): string {
		if (!drawing) return "";
		if (busy)
			return drawing.schema_version === 1
				? __("Checking roof geometry…", "linker-tools")
				: __("Checking boundary geometry…", "linker-tools");
		if (journal.writing)
			return __("Saving drawing in this browser…", "linker-tools");
		if (active)
			return sprintf(
				__("Recorded corners: %d", "linker-tools"),
				drawing.vertices.length,
			);
		if (!protectedResult)
			return __("Drawing paused and retained in this browser.", "linker-tools");
		if (drawing.schema_version === 1)
			return __(
				"Roof added to the project draft. Save project stores it with the project.",
				"linker-tools",
			);
		if (drawing.schema_version === 3)
			return __(
				"Feature added to the project draft. Choose Save project to save it.",
				"linker-tools",
			);
		return sameJson(drawing.prepared_geometry, drawing.before)
			? __(
					"The boundary is unchanged. No project change was made.",
					"linker-tools",
				)
			: __(
					"Boundary changes applied to the project draft. Choose Save project to save them.",
					"linker-tools",
				);
	}
	return {
		result,
		drawing,
		active,
		canStartDrawing,
		begin,
		mapProps,
		geometry,
		client,
		session,
		locale,
		projectId,
		commit,
		busy,
		setBusy,
		recheck,
		flight,
		mounted,
		current,
		setCompletedApplications,
		geographicReady,
		unchanged,
		journal,
		drawingStatus,
		stale,
		protectedResult,
		change,
		inputFailure,
		error,
		previewGeometry,
		interaction,
		setReadyAerial,
		invalidField,
		field,
		apply,
		featureField,
	};
}
