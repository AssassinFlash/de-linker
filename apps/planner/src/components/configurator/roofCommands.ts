import { imagerySourceKey } from "../../domain/place.ts";
import type { Vec2 } from "../../domain/geometry.ts";
import {
	applyGeometryCommand,
	roofDependents,
} from "../../domain/geometryCommands.ts";
import type { GeometryCommand } from "../../domain/geometryCommands.ts";
import {
	manualSource,
	rectangularRoof,
	roofPlane,
} from "../../domain/geometryEditing.ts";
import policy from "../../contracts/geometry-policy.json" with { type: "json" };
import { readBrief } from "../../domain/brief.ts";
import {
	mapPolygon,
	newMapShapeCommand,
	readMapPolygon,
} from "../../domain/mapDrawingGeometry.ts";
import type { MapInteraction } from "../../data/mapInteraction.ts";
import { __ } from "../../i18n.ts";

import { solarId as id } from "./solarSetup.ts";
import type { RoofState } from "./useRoofState.ts";
export function roofCommands(state: RoofState) {
	const { imagery, viewOnly } = state.location;
	const { commit } = state.project;
	const { inputs, geometry } = state.setup;
	const { map, mapReferenced, view, setView, setInspector } = state.display;
	const {
		selected,
		select,
		roof,
		tool,
		setTool,
		setError,
		firstMapRoof,
		vertices,
		setVertices,
		setRuler,
		readyAerial,
		tracedAerial,
		drawingKey,
		setDrawingKey,
		fields,
		confirmed,
		numeric,
	} = state.sketch;
	const { module, savedPanel, editingPanel, setEditingPanel, setModuleId } =
		state.panels;
	function confirmMapReference() {
		try {
			const site = readBrief(inputs.brief).site;
			if (
				site.coordinate_basis !== "user_entered" ||
				site.latitude === null ||
				site.longitude === null ||
				geometry.coordinate_system.anchor
			)
				return;
			if (!confirmed || !fields.source.trim())
				throw new Error(
					__(
						"Confirm the drawing source before setting the map reference.",
						"linker-tools",
					),
				);
			const source = manualSource(
				id(),
				fields.source.trim(),
				fields.source.trim(),
			);
			commit({
				type: "group",
				before: geometry,
				edits: [
					{ type: "put_source", before: null, value: source },
					{
						type: "set_coordinate_system",
						before: geometry.coordinate_system,
						value: {
							...geometry.coordinate_system,
							anchor: {
								latitude_deg: site.latitude,
								longitude_deg: site.longitude,
								source_id: source.id,
								datum: "EPSG:4326",
							},
							north_reference: "true_north",
							north_source_id: source.id,
						},
					},
				],
			});
		} catch (cause) {
			setError(
				cause instanceof Error
					? cause.message
					: __("Check the project coordinates.", "linker-tools"),
			);
		}
	}
	function addRoof(
		points?: readonly Vec2[],
		aerial = map && points ? tracedAerial.current : null,
	) {
		if (
			map &&
			points &&
			(!aerial ||
				!readyAerial ||
				imagerySourceKey(readyAerial) !== imagerySourceKey(aerial))
		)
			return;
		try {
			if (!aerial && (!confirmed || !fields.source.trim()))
				throw new Error(
					__(
						"Confirm the drawing source before adding a roof.",
						"linker-tools",
					),
				);
			const declared = aerial
				? {
						...manualSource(
							id(),
							aerial.credit,
							`${aerial.licence} (${aerial.licence_url})`,
						),
						reference_url: aerial.licence_url,
						rights_basis: "referenced_licence" as const,
					}
				: manualSource(id(), fields.source.trim(), fields.source.trim());
			const source = points
				? { ...declared, kind: "user_drawing" as const }
				: declared;
			const frame = geometry.coordinate_system;
			const coordinateEdit =
				aerial && points && firstMapRoof
					? {
							type: "set_coordinate_system" as const,
							before: frame,
							value: {
								...frame,
								anchor: {
									longitude_deg: points[0]![0],
									latitude_deg: points[0]![1],
									datum: "EPSG:4326" as const,
									source_id: source.id,
								},
								north_reference: "true_north" as const,
								north_source_id: source.id,
							},
						}
					: null;
			const identity = {
				id: id(),
				name: `${__("Roof", "linker-tools")} ${geometry.roofs.length + 1}`,
				source_id: source.id,
			};
			const sourceEdits = [
				{ type: "put_source" as const, before: null, value: source },
				...(coordinateEdit ? [coordinateEdit] : []),
			];
			const withSource = applyGeometryCommand(geometry, {
				type: "group",
				before: geometry,
				edits: sourceEdits,
			});
			const command: GeometryCommand =
				aerial && points
					? newMapShapeCommand(
							withSource,
							{
								kind: "roof",
								identity,
								pitch_deg: numeric("pitch"),
								bearing_deg: numeric("azimuth"),
								height_reference_position: points[0]!,
								reference_height_m: numeric("height"),
							},
							mapPolygon(points),
						)
					: {
							type: "put_roof",
							before: null,
							value: points
								? {
										...identity,
										...roofPlane(numeric("pitch"), numeric("azimuth"), [
											numeric("originU"),
											numeric("originV"),
											numeric("height"),
										]),
										boundary_uv: points,
										holes_uv: [],
									}
								: rectangularRoof(identity, {
										width: numeric("width"),
										slopeLength: numeric("depth"),
										pitch: numeric("pitch"),
										bearing: numeric("azimuth"),
										origin: [
											numeric("originU"),
											numeric("originV"),
											numeric("height"),
										],
									}),
						};
			const edits = command.type === "group" ? command.edits : [command];
			if (
				commit({
					type: "group",
					before: geometry,
					edits: [...sourceEdits, ...edits],
				})
			) {
				select(identity.id);
				setVertices([]);
				setTool(points ? "modules" : "select");
				if (points) setInspector("modules");
			}
		} catch (cause) {
			setError(
				cause instanceof Error
					? cause.message
					: __("Check the roof inputs.", "linker-tools"),
			);
		}
	}
	function addKeepout() {
		if (!roof || vertices.length < 3) return;
		const value = {
			id: id(),
			roof_id: roof.id,
			name: __("Keep-out", "linker-tools"),
			reason: __("Keep clear of modules", "linker-tools"),
			source_id: roof.source_id,
		};
		try {
			const command: GeometryCommand = map
				? newMapShapeCommand(
						geometry,
						{ kind: "keepout", value },
						mapPolygon(vertices),
					)
				: {
						type: "put_keepout",
						before: null,
						value: { ...value, footprint_uv: vertices },
					};
			if (commit(command)) {
				select(value.id);
				startTool("select");
			}
		} catch {
			setError(__("Check the drawn outline.", "linker-tools"));
		}
	}
	function addObstacle(points?: readonly Vec2[]) {
		try {
			if (!roof) return;
			const u = points ? 0 : numeric("originU"),
				v = points ? 0 : numeric("originV"),
				width = points ? 0 : numeric("width"),
				depth = points ? 0 : numeric("depth");
			const value = {
				id: id(),
				name: __("Obstacle", "linker-tools"),
				roof_id: roof.id,
				source_id: roof.source_id,
				height_m: numeric("obstacleHeight"),
				extrusion_axis_enu: [0, 0, 1] as const,
			};
			const command: GeometryCommand =
				map && points
					? newMapShapeCommand(
							geometry,
							{ kind: "obstacle", value },
							mapPolygon(points),
						)
					: {
							type: "put_obstacle",
							before: null,
							value: {
								...value,
								footprint_uv: points ?? [
									[u, v],
									[u + width, v],
									[u + width, v + depth],
									[u, v + depth],
								],
							},
						};
			if (commit(command)) {
				select(value.id);
				setTool("select");
				setVertices([]);
			}
		} catch (cause) {
			setError(
				cause instanceof Error
					? cause.message
					: __("Check the obstacle inputs.", "linker-tools"),
			);
		}
	}
	function applyPanelChanges() {
		if (!editingPanel && (savedPanel || !module)) return true;
		if (
			!module ||
			!commit({ type: "put_module", before: savedPanel ?? null, value: module })
		)
			return false;
		setModuleId(module.id);
		setEditingPanel(false);
		return true;
	}
	function placeModules(point?: Vec2) {
		try {
			if (!roof || !module) return;
			const value = {
				id: id(),
				name: __("Module group", "linker-tools"),
				source_id: roof.source_id,
				roof_id: roof.id,
				module_spec_id: module.id,
				origin_uv: point ?? ([numeric("originU"), numeric("originV")] as Vec2),
				rotation_deg: 0,
				mount_tilt_deg: 0,
				lower_edge_clearance_m: 0,
				rows: numeric("rows"),
				columns: numeric("columns"),
				column_gap_m: numeric("gap"),
				row_gap_m: numeric("gap"),
				excluded_slots: [],
				mounting_note: __(
					"Modules follow the roof plane at the declared spacing.",
					"linker-tools",
				),
			};
			const arrayEdit = { type: "put_array" as const, before: null, value };
			if (
				commit(
					savedPanel && !editingPanel
						? arrayEdit
						: {
								type: "group",
								edits: [
									{
										type: "put_module",
										before: savedPanel ?? null,
										value: module,
									},
									arrayEdit,
								],
							},
				)
			) {
				setModuleId(module.id);
				setEditingPanel(false);
				select(value.id);
				setTool("select");
			}
		} catch (cause) {
			setError(
				cause instanceof Error
					? cause.message
					: __("Check the module group inputs.", "linker-tools"),
			);
		}
	}
	function removeSelected() {
		if (!selected) return;
		commit(
			geometry.roofs.some((r) => r.id === selected)
				? {
						type: "delete_roof",
						id: selected,
						expected_dependents: roofDependents(geometry, selected),
					}
				: { type: "delete_object", id: selected },
		);
		select(null);
	}
	const mapDrawing: MapInteraction | null =
		map &&
		((tool === "roof" && (firstMapRoof || mapReferenced)) ||
			((tool === "obstacle" || tool === "keepout") && roof && mapReferenced))
			? {
					key: drawingKey,
					phase: "collecting",
					requiresAerial: tool === "roof",
					...(tool === "roof" &&
					readyAerial &&
					!vertices.length &&
					fields.pitch &&
					fields.azimuth &&
					fields.height
						? {
								trace: (corners: readonly Vec2[]) => {
									tracedAerial.current = readyAerial;
									setVertices(corners);
									addRoof(corners, readyAerial);
								},
							}
						: {}),
					vertices,
					referencePosition: vertices[0] ?? null,
					append: (point) => {
						if (tool === "roof") {
							if (!readyAerial) return;
							const previousSource = tracedAerial.current;
							if (
								previousSource &&
								imagerySourceKey(previousSource) !==
									imagerySourceKey(readyAerial)
							)
								setVertices([]);
							tracedAerial.current = readyAerial;
						}
						setVertices((previous) => {
							if (
								previous.length >= policy.max_vertices ||
								previous.some(
									([lng, lat]) => lng === point[0] && lat === point[1],
								)
							)
								return previous;
							return [...previous, point];
						});
					},
					transaction: (change) => {
						try {
							const last = change.steps.at(-1);
							if (last) setVertices(readMapPolygon(last.geometry));
						} catch {
							setError(__("Check the drawn outline.", "linker-tools"));
						}
					},
					failed: () =>
						setError(__("The drawing could not be updated.", "linker-tools")),
					interrupted: () => setTool("select"),
				}
			: null;
	function startTool(value: typeof tool) {
		tracedAerial.current = null;
		setRuler([]);
		setTool(value);
		if (value !== "select")
			setInspector(value === "modules" ? "modules" : "geometry");
		setVertices([]);
		setDrawingKey(crypto.randomUUID());
		setError("");
		if (
			value === "measure" ||
			(map && roof && !mapReferenced && value !== "select")
		)
			setView("plan");
		else if (
			(value === "roof" || value === "obstacle") &&
			mapReferenced &&
			view !== "plan"
		)
			setView("map");
		else if (view === "scene" && value !== "select") setView("plan");
	}
	const interaction =
		viewOnly || (mapDrawing?.requiresAerial && !imagery.data?.imagery)
			? null
			: mapDrawing;
	const tracingRoof =
		interaction?.requiresAerial && Boolean(imagery.data?.imagery);
	const placingOnMap = map && tool === "modules" && !viewOnly;
	return {
		confirmMapReference,
		addRoof,
		addKeepout,
		addObstacle,
		applyPanelChanges,
		placeModules,
		removeSelected,
		startTool,
		interaction,
		tracingRoof,
		placingOnMap,
	};
}
export type RoofCommands = ReturnType<typeof roofCommands>;
