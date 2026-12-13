import { readGeometryImports } from "../../domain/geometryImports.ts";
import { lazy, useMemo } from "react";
import { type RoofTab } from "../design/RoofInspector.tsx";
import { imagerySourceKey } from "../../domain/place.ts";
import { useCallback, useEffect, useId, useRef, useState } from "react";
import type { PlaceImagery } from "../../domain/place.ts";
import {
	emptyPanelFields,
	panelSpecification,
} from "../../domain/panelParameters.ts";
import type { RoofFace, Vec2 } from "../../domain/geometry.ts";
import { emptyGeometry } from "../../domain/geometryCommands.ts";
import { ringArea, roofPlane } from "../../domain/geometryEditing.ts";
import { cross } from "../../domain/coordinates.ts";
import { readGeometry } from "../../domain/validateGeometry.ts";
import policy from "../../contracts/geometry-policy.json" with { type: "json" };
import { moduleSummary, panelPoses } from "../../domain/panelPoses.ts";
import { referenceDraft, KNOWN_PV_MODEL } from "../../domain/pvgisReference.ts";
import { readBrief } from "../../domain/brief.ts";
import { formatDecimal } from "../../domain/decimal.ts";
import type { MapCamera } from "../design/MapViewport.tsx";
import { canAnchorFirstMapRoof } from "../../domain/mapDrawingBase.ts";
import { __ } from "../../i18n.ts";

import {
	solarId as id,
	measurement,
	type SolarInstallationProps,
} from "./solarSetup.ts";
import { useSolarLocation } from "./useSolarLocation.ts";
import { useSolarProject } from "./useSolarProject.ts";
function roofProperties(roof: RoofFace) {
	const [east, north, up] = cross(roof.u_axis_enu, roof.v_axis_enu);
	const horizontal = Math.hypot(east, north);
	const pitch = (Math.atan2(horizontal, up) * 180) / Math.PI;
	const bearing = horizontal
		? Math.atan2(east, north)
		: Math.atan2(-roof.u_axis_enu[1], roof.u_axis_enu[0]);
	return {
		pitch,
		azimuth: ((bearing * 180) / Math.PI + 360) % 360,
		height: roof.origin_enu[2],
	};
}

export function useRoofState(props: SolarInstallationProps) {
	const {
		inputs,
		config,
		client,
		session,
		disabled,
		edit,
		next,
		wiring,
		initialMap = false,
		initialPlan = false,
		annualGenerationKwh = null,
		active = true,
		onCoordinateValidity,
		onEditing,
		onLayoutChange,
		geometryImport,
	} = props;
	const geometry =
		inputs.geometry === undefined
			? emptyGeometry()
			: readGeometry(inputs.geometry, policy);
	const reference = referenceDraft(inputs);
	const site = readBrief(inputs.brief).site;
	const recordedCentre =
		site.latitude !== null && site.longitude !== null
			? ([site.longitude, site.latitude] as const)
			: null;
	const mapReferenced =
		geometry.coordinate_system.anchor !== null &&
		geometry.coordinate_system.north_reference === "true_north";
	const [mode, setMode] = useState<"known" | "roof">(
		initialMap ||
			initialPlan ||
			(reference.model !== KNOWN_PV_MODEL && geometry.roofs.length > 0)
			? "roof"
			: "known",
	);
	const [layoutOpen, setLayoutOpen] = useState(initialMap || initialPlan);
	const [inspector, setInspector] = useState<RoofTab>("geometry");
	const choicesId = useId();
	const layoutHeading = useRef<HTMLHeadingElement>(null);
	const openLayout = useRef<HTMLButtonElement>(null);
	const [moduleId, setModuleId] = useState(geometry.module_specs[0]?.id ?? "");
	const [newPanelId, setNewPanelId] = useState(id);
	const savedPanel = geometry.module_specs.find((item) => item.id === moduleId);
	const [measurements, setMeasurements] = useState(emptyPanelFields);
	const [editingPanel, setEditingPanel] = useState(false);
	const module =
		savedPanel && !editingPanel
			? savedPanel
			: panelSpecification(savedPanel?.id ?? newPanelId, measurements);
	const [selected, select] = useState<string | null>(
		geometry.roofs[0]?.id ?? null,
	);
	const [tool, setTool] = useState<
		"select" | "roof" | "keepout" | "measure" | "obstacle" | "modules"
	>(initialMap && !geometry.roofs.length ? "roof" : "select");
	const [error, setError] = useState("");
	const [roofPropertyInvalid, setRoofPropertyInvalid] = useState(false);
	const roofPropertiesPanel = useRef<HTMLDivElement>(null);
	const [view, setView] = useState<"plan" | "map" | "scene">(
		!initialPlan &&
			(initialMap ||
				recordedCentre !== null ||
				mapReferenced ||
				(site.country_code && site.location_label.trim()))
			? "map"
			: "plan",
	);
	const [coordinatesValid, setCoordinatesValid] = useState(true);
	const [keepCoordinates, setKeepCoordinates] = useState(false);
	useEffect(() => {
		onCoordinateValidity?.(coordinatesValid);
	}, [coordinatesValid, onCoordinateValidity]);
	const showCoordinates =
		mode === "known" ||
		!geometry.coordinate_system.anchor ||
		keepCoordinates ||
		!coordinatesValid;
	const editingLayout = active && mode === "roof" && layoutOpen;
	const map = editingLayout && view === "map";
	const blocked = disabled || !client.isCurrentScope(session.query_scope);
	const location = useSolarLocation(props, {
		site,
		recordedCentre,
		mapReferenced,
		view,
		editingLayout,
		map,
		blocked,
	});
	const { viewOnly, noAerial, siteCentre } = location;
	const project = useSolarProject(props, {
		geometry,
		reference,
		mode,
		setMode,
		setLayoutOpen,
		setError,
		blocked,
	});
	const { commit } = project;
	const mapToolUnavailable = (value: typeof tool) =>
		map && value !== "select" && (viewOnly || (noAerial && value === "roof"));
	const usingTool =
		tool !== "select" && tool !== "measure" && !mapToolUnavailable(tool);
	const firstMapRoof = siteCentre !== null && canAnchorFirstMapRoof(geometry);
	const [showObjects, setShowObjects] = useState(false);
	const [objectsValid, setObjectsValid] = useState(true);
	const [attempt, retry] = useState(0);
	const LayoutInspector = useMemo(
		() => lazy(() => import("../design/LayoutInspector.tsx")),
		[attempt],
	);
	const [calibrationOpen, setCalibrationOpen] = useState(false);
	const [editingRules, setEditingRules] = useState(false);
	const [importOpen, setImportOpen] = useState(false);
	const reportImportActivity = geometryImport?.onActivity;
	const geometryImportActivity = useCallback(
		(open: boolean) => {
			setImportOpen(open);
			reportImportActivity?.(open);
		},
		[reportImportActivity],
	);
	useEffect(() => {
		onEditing?.(
			editingLayout &&
				(!objectsValid ||
					calibrationOpen ||
					editingRules ||
					usingTool ||
					roofPropertyInvalid),
		);
		return () => onEditing?.(false);
	}, [
		calibrationOpen,
		objectsValid,
		editingLayout,
		editingRules,
		roofPropertyInvalid,
		usingTool,
		onEditing,
	]);
	const camera = useRef<MapCamera | null>(null);
	const moduleRows = useRef<HTMLInputElement>(null);
	const measuredWidth = useRef<HTMLInputElement>(null);
	const [vertices, setVertices] = useState<readonly Vec2[]>([]);
	const [ruler, setRuler] = useState<readonly Vec2[]>([]);
	const [readyAerial, setReadyAerial] = useState<PlaceImagery | null>(null);
	const tracedAerial = useRef<PlaceImagery | null>(null);
	const canConfirmAerial =
		readyAerial &&
		tracedAerial.current &&
		imagerySourceKey(readyAerial) === imagerySourceKey(tracedAerial.current);
	const [drawingKey, setDrawingKey] = useState(() => crypto.randomUUID());
	const [fields, setFields] = useState({
		width: "",
		depth: "",
		pitch: "",
		azimuth: "",
		height: "",
		source: "",
		rows: "",
		columns: "",
		gap: "",
		obstacleHeight: "",
		originU: "",
		originV: "",
	});
	const [confirmed, setConfirmed] = useState(false);
	const roof =
		geometry.roofs.find((r) => r.id === selected) ??
		geometry.roofs.find(
			(r) =>
				geometry.arrays.some((a) => a.id === selected && a.roof_id === r.id) ||
				geometry.obstacles.some(
					(o) => o.id === selected && o.roof_id === r.id,
				) ||
				geometry.keepouts.some((o) => o.id === selected && o.roof_id === r.id),
		) ??
		geometry.roofs[0];
	const selectedProperties = roof ? roofProperties(roof) : null;
	const edgeClearance = geometry.layout_rules.find(
		(rule) => rule.roof_id === roof?.id,
	)?.edge_clearance_m;
	useEffect(() => {
		if (
			roofPropertyInvalid &&
			!roofPropertiesPanel.current?.querySelector('input[aria-invalid="true"]')
		) {
			setRoofPropertyInvalid(false);
			setError("");
		}
	}, [roof, roofPropertyInvalid]);
	const selectedSource = geometry.sources.find(
		(source) => source.id === roof?.source_id,
	);
	const editablePlane =
		roof?.u_axis_enu[2] === 0 &&
		roof.v_axis_enu[2] <= 0 &&
		selectedSource?.kind === "user_measurement" &&
		selectedSource.reference_sha256 === null &&
		!Object.hasOwn(
			readGeometryImports(inputs.geometry_imports).selected,
			selectedSource.id,
		) &&
		selectedSource.permissions.derive === "permitted";
	function selectObject(value: string) {
		select(value);
		setInspector(
			geometry.arrays.some((a) => a.id === value) ? "modules" : "geometry",
		);
	}
	const poses = panelPoses(geometry);
	const summary = moduleSummary(geometry);
	const area = geometry.roofs.reduce(
		(sum, face) =>
			sum +
			ringArea(face.boundary_uv) -
			face.holes_uv.reduce((holes, ring) => holes + ringArea(ring), 0),
		0,
	);
	const format = (value: number) =>
		new Intl.NumberFormat(config.locale, { maximumFractionDigits: 2 }).format(
			value,
		);
	const metrics = [
		[
			__("Roof area", "linker-tools"),
			geometry.roofs.length ? format(area) + " m²" : "—",
		],
		[
			__("Modules", "linker-tools"),
			format(summary.count) + " " + __("pcs", "linker-tools"),
		],
		[__("PV capacity", "linker-tools"), format(summary.stc_kwp) + " kWp"],
		[
			__("Annual yield", "linker-tools"),
			annualGenerationKwh === null
				? "—"
				: format(annualGenerationKwh / 1000) +
					" " +
					__("MWh/yr", "linker-tools"),
		],
	];
	const numeric = (key: keyof typeof fields) => {
		const value = measurement(fields[key], config.locale);
		if (!Number.isFinite(value))
			throw new Error(
				__(
					"Enter the dimensions, orientation and source for this drawing.",
					"linker-tools",
				),
			);
		return value;
	};
	function clearRoofPropertyError(target: HTMLInputElement) {
		target.removeAttribute("aria-invalid");
		const remaining = Boolean(
			roofPropertiesPanel.current?.querySelector('input[aria-invalid="true"]'),
		);
		setRoofPropertyInvalid(remaining);
		if (!remaining) setError("");
	}
	function applyRoofProperty(
		key: keyof ReturnType<typeof roofProperties>,
		target: HTMLInputElement,
	) {
		if (!roof || !selectedProperties || !editablePlane) return;
		const value = measurement(target.value, config.locale);
		const previous = Math.round(selectedProperties[key] * 100) / 100;
		if (value === previous) {
			target.value = formatDecimal(previous, config.locale);
			if (target.hasAttribute("aria-invalid")) clearRoofPropertyError(target);
			return;
		}
		if (
			!Number.isFinite(value) ||
			(key === "pitch" && (value < 0 || value >= 90)) ||
			(key === "azimuth" && (value < 0 || value >= 360))
		) {
			target.setAttribute("aria-invalid", "true");
			setRoofPropertyInvalid(true);
			setError(__("Check the selected roof and dimensions.", "linker-tools"));
			return;
		}
		const { pitch, azimuth } = selectedProperties;
		const next =
			key === "height"
				? {
						...roof,
						origin_enu: [
							roof.origin_enu[0],
							roof.origin_enu[1],
							value,
						] as const,
					}
				: {
						...roof,
						...roofPlane(
							key === "pitch" ? value : pitch,
							key === "azimuth" ? value : azimuth,
							roof.origin_enu,
						),
					};
		if (commit({ type: "put_roof", before: roof, value: next })) {
			clearRoofPropertyError(target);
		} else {
			target.value = formatDecimal(previous, config.locale);
		}
	}

	const allPoints = roof?.boundary_uv ?? [];
	const roofPath = roof
		? [roof.boundary_uv, ...roof.holes_uv]
				.map((ring) => `M${ring.map((point) => point.join(",")).join(" L")}Z`)
				.join(" ")
		: undefined;
	const minU = allPoints.length ? Math.min(...allPoints.map((p) => p[0])) : 0,
		minV = allPoints.length ? Math.min(...allPoints.map((p) => p[1])) : 0;
	const width = allPoints.length
			? Math.max(...allPoints.map((p) => p[0])) - minU
			: 1,
		depth = allPoints.length
			? Math.max(...allPoints.map((p) => p[1])) - minV
			: 1;

	return {
		location,
		project,
		setup: {
			config,
			inputs,
			client,
			session,
			geometryImport,
			onLayoutChange,
			next,
			wiring,
			annualGenerationKwh,
			edit,
			site,
			reference,
			geometry,
			blocked,
		},
		display: {
			map,
			mapReferenced,
			view,
			setView,
			camera,
			setShowObjects,
			showObjects,
			objectsValid,
			setObjectsValid,
			attempt,
			retry,
			LayoutInspector,
			editingLayout,
			setLayoutOpen,
			setMode,
			mode,
			layoutHeading,
			openLayout,
			choicesId,
			setCoordinatesValid,
			coordinatesValid,
			setKeepCoordinates,
			showCoordinates,
			inspector,
			setInspector,
			calibrationOpen,
			setCalibrationOpen,
			editingRules,
			setEditingRules,
			importOpen,
			geometryImportActivity,
		},
		sketch: {
			selected,
			select,
			selectObject,
			roof,
			tool,
			setTool,
			error,
			setError,
			firstMapRoof,
			mapToolUnavailable,
			usingTool,
			vertices,
			setVertices,
			ruler,
			setRuler,
			readyAerial,
			setReadyAerial,
			tracedAerial,
			canConfirmAerial,
			drawingKey,
			setDrawingKey,
			fields,
			setFields,
			confirmed,
			setConfirmed,
			numeric,
			measuredWidth,
		},
		panels: {
			module,
			savedPanel,
			editingPanel,
			setEditingPanel,
			measurements,
			setMeasurements,
			setNewPanelId,
			setModuleId,
			moduleRows,
			poses,
			summary,
		},
		dimensions: {
			minU,
			minV,
			width,
			depth,
			roofPath,
			format,
			metrics,
			roofPropertyInvalid,
			roofPropertiesPanel,
			selectedProperties,
			edgeClearance,
			editablePlane,
			clearRoofPropertyError,
			applyRoofProperty,
		},
	};
}
export type RoofState = ReturnType<typeof useRoofState>;
