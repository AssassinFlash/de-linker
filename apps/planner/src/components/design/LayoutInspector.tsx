import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import type {
	GeometryDocument,
	PanelArray,
	Vec2,
} from "../../domain/geometry.ts";
import type { GeometryImportSelections } from "../../domain/geometryImports.ts";
import type { PlaceImagery } from "../../domain/place.ts";
import type { GeometryCommand } from "../../domain/geometryCommands.ts";
import { applyGeometryCommand } from "../../domain/geometryCommands.ts";
import type { ArrayPlacement } from "../../data/mapInteraction.ts";
import { revealActionResult } from "../revealActionResult.ts";
import { moduleSummary, panelPoses } from "../../domain/panelPoses.ts";
import { selectedRoofId } from "../../domain/geometrySelection.ts";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { Session } from "../../data/protocol.ts";
import { __ } from "../../i18n.ts";
import { formatDecimal } from "../../domain/decimal.ts";
import { Icon } from "../Icon.tsx";
import { Notice } from "../Notice.tsx";
import { LayoutReviewPanel } from "./LayoutReviewPanel.tsx";
import { PlanViewport } from "./PlanViewport.tsx";
import { LazySceneViewport } from "./LazySceneViewport.tsx";
import { SurveyMap } from "./SurveyMap.tsx";
import type { MapCamera } from "./MapViewport.tsx";
import type { SceneViewState } from "../../domain/sceneCamera.ts";

import {
	LayoutObjectForm,
	type FormKind,
	type FormState,
} from "./LayoutObjectForm.tsx";
import { LayoutObjects } from "./LayoutObjects.tsx";
import { ArraySlots } from "./ArraySlots.tsx";
export default function LayoutInspector({
	geometry,
	confirmedGeometry = null,
	geometryImports = { schema_version: 1, selected: {} },
	sceneModuleUrl = null,
	mapModuleUrl = null,
	mapStyleUrl = null,
	googleMapsApiKey = null,
	initialMapView = false,
	commit,
	locale,
	projectId,
	session,
	client,
	recheck,
	imagery = null,
	siteCentre = null,
	siteOutline = null,
	onValidity,
	viewOnly,
	takeImageryConsent,
	recoveryScopes,
	recoveryChecking,
}: {
	geometry: GeometryDocument;
	confirmedGeometry?: GeometryDocument | null;
	geometryImports?: GeometryImportSelections;
	imagery?: PlaceImagery | null;
	siteCentre?: readonly [number, number] | null;
	siteOutline?: {
		ring: [number, number][];
		source: string;
		licence: string;
		planes?: readonly {
			id: number;
			polygon: readonly [number, number][];
			tilt_deg: number;
			azimuth_deg: number;
			area_m2: number;
		}[];
	} | null;
	sceneModuleUrl?: string | null;
	mapModuleUrl?: string | null;
	mapStyleUrl?: string | null;
	googleMapsApiKey?: string | null;
	initialMapView?: boolean;
	commit: (command: GeometryCommand) => boolean;
	locale: string;
	projectId: string;
	session: Session;
	client: PlannerClient;
	recheck: () => void;
	onValidity: (valid: boolean) => void;
	viewOnly: boolean;
	takeImageryConsent: (source: PlaceImagery) => boolean;
	recoveryScopes?: readonly string[] | undefined;
	recoveryChecking?: boolean | undefined;
}) {
	const canShowGoogle3D = Boolean(
		googleMapsApiKey &&
		(siteCentre !== null ||
			(geometry.coordinate_system.anchor !== null &&
				geometry.coordinate_system.north_reference === "true_north")),
	);
	const canShowMap = Boolean(
		siteCentre !== null ||
		imagery !== null ||
		siteOutline !== null ||
		(geometry.coordinate_system.anchor !== null &&
			geometry.coordinate_system.north_reference === "true_north"),
	);
	const userPickedView = useRef(initialMapView);
	const [selected, setSelected] = useState<string | null>(null),
		[roofId, setRoofId] = useState<string | null>(
			geometry.roofs[0]?.id ?? null,
		),
		[view, setView] = useState<"plan" | "map" | "3d">(() =>
			initialMapView || canShowMap ? "map" : "plan",
		);
	useEffect(() => {
		if (userPickedView.current || view !== "plan") return;
		if (canShowMap) setView("map");
	}, [canShowMap, view]);
	const mapCamera = useRef<MapCamera | null>(null);
	const sceneCamera = useRef<SceneViewState | null>(null);
	const [drawingOpen, setDrawingOpen] = useState(false);
	const [form, setForm] = useState<FormState | null>(null),
		[error, setError] = useState(false);
	const [arrayPosition, setArrayPosition] = useState<Vec2 | null>(null);
	const [arrayPreview, setArrayPreview] = useState<PanelArray | null>(null);
	const displayGeometry = useMemo(() => {
		if (form?.kind !== "array" || !arrayPreview) return geometry;
		return applyGeometryCommand(form.snapshot, {
			type: "put_array",
			before:
				form.snapshot.arrays.find((array) => array.id === form.id) ?? null,
			value: arrayPreview,
		});
	}, [arrayPreview, form, geometry]);
	const displayPoses = useMemo(
		() => panelPoses(displayGeometry),
		[displayGeometry],
	);
	const placement = useMemo<ArrayPlacement | null>(
		() =>
			form?.kind === "array" && form.roofId
				? {
						roofId: form.roofId,
						place: setArrayPosition,
						review: () =>
							revealActionResult(
								document.querySelector<HTMLElement>(
									"#sc-array-properties input, #sc-array-properties select",
								),
							),
					}
				: null,
		[form],
	);
	const poses = useMemo(() => panelPoses(geometry), [geometry]),
		summary = useMemo(() => moduleSummary(displayGeometry), [displayGeometry]);
	const roof =
		geometry.roofs.find((roof) => roof.id === roofId) ??
		geometry.roofs[0] ??
		null;
	const panel = poses.find((pose) => pose.id === selected);
	const array = geometry.arrays.find(
		(array) => array.id === (panel?.array_id ?? selected),
	);
	const closeForm = useCallback(() => {
		setForm(null);
		setArrayPreview(null);
		setArrayPosition(null);
		setError(false);
	}, []);
	useEffect(() => {
		onValidity(form === null && !drawingOpen);
		return () => onValidity(true);
	}, [form, drawingOpen, onValidity]);
	const edit = useCallback(
		(command: GeometryCommand) => {
			const accepted = commit(command);
			setError(!accepted);
			if (accepted) {
				const edits = command.type === "group" ? command.edits : [command];
				for (const edit of edits) {
					if (edit.type === "put_roof") {
						setRoofId(edit.value.id);
						setSelected(edit.value.id);
					} else if (edit.type === "put_array") {
						setRoofId(edit.value.roof_id);
						setSelected(edit.value.id);
					} else if (
						edit.type === "put_module" ||
						edit.type === "put_obstacle" ||
						edit.type === "put_keepout"
					)
						setSelected(edit.value.id);
				}
			}
			return accepted;
		},
		[commit],
	);
	function choose(id: string) {
		if (form || drawingOpen) return;
		if (id === "coordinate_system") {
			open("coordinates");
			return;
		}
		setSelected(id);
		const selectedRoof = selectedRoofId(geometry, id, poses);
		if (selectedRoof !== null) setRoofId(selectedRoof);
	}
	function open(
		kind: FormKind,
		id: string | null = null,
		forRoof: string | null = roof?.id ?? null,
	) {
		if (form || drawingOpen) return;
		setError(false);
		if (kind === "array") {
			setArrayPreview(null);
			setArrayPosition(
				geometry.arrays.find((array) => array.id === id)?.origin_uv ?? null,
			);
			if (
				!geometry.coordinate_system.anchor ||
				geometry.coordinate_system.north_reference !== "true_north"
			) {
				userPickedView.current = true;
				setView("plan");
			} else if (view === "3d") setView("map");
		}
		setForm({ kind, id, roofId: forRoof, snapshot: geometry });
	}
	const roofPicker = roof && (
		<div className="sc-roof-picker">
			<label>
				{__("Active roof face", "linker-tools")}
				<select
					value={roof.id}
					disabled={!!form || drawingOpen}
					onChange={(event) => {
						setRoofId(event.currentTarget.value);
						setSelected(event.currentTarget.value);
					}}
				>
					{geometry.roofs.map((roof) => (
						<option key={roof.id} value={roof.id}>
							{roof.name}
						</option>
					))}
				</select>
			</label>
			<span className="sc-eyebrow">
				{geometry.coordinate_system.north_reference === "unreferenced"
					? __("North unreferenced", "linker-tools")
					: __("North reference recorded", "linker-tools")}
			</span>
		</div>
	);
	return (
		<section
			className="sc-section sc-design-section"
			id="sc-layout-objects"
			tabIndex={-1}
			aria-label={__("Roof design", "linker-tools")}
		>
			<div className="sc-actions sc-layout-toolbar">
				<div className="sc-actions">
					<button
						type="button"
						className="sc-button"
						disabled={!!form || drawingOpen}
						onClick={() => open("roof")}
					>
						<Icon name="plus" />
						{__("Add roof face", "linker-tools")}
					</button>
					{roof && (
						<button
							type="button"
							className="sc-button"
							disabled={!!form || drawingOpen}
							onClick={() => open("module")}
						>
							{__("Add module specification", "linker-tools")}
						</button>
					)}
				</div>
				<div
					className="sc-roof-tools sc-actions"
					role="group"
					aria-label={__("Design view", "linker-tools")}
				>
					<button
						type="button"
						aria-pressed={view === "3d"}
						disabled={drawingOpen || form?.kind === "array"}
						onClick={() => {
							userPickedView.current = true;
							setView("3d");
						}}
					>
						3D
					</button>
					<button
						type="button"
						aria-pressed={view === "map"}
						disabled={
							drawingOpen ||
							(form?.kind === "array" &&
								(!geometry.coordinate_system.anchor ||
									geometry.coordinate_system.north_reference !== "true_north"))
						}
						onClick={() => {
							userPickedView.current = true;
							setView("map");
						}}
					>
						{__("Map", "linker-tools")}
					</button>
					<button
						type="button"
						aria-pressed={view === "plan"}
						disabled={drawingOpen}
						onClick={() => {
							userPickedView.current = true;
							setView("plan");
						}}
					>
						{__("Plan", "linker-tools")}
					</button>
				</div>
			</div>
			{error && (
				<Notice error>
					{__(
						"This edit could not be applied. Some values or references may be invalid or may have changed. The current design is unchanged.",
						"linker-tools",
					)}
				</Notice>
			)}
			<div className="sc-roof-layout">
				<div className="sc-studio-canvas" id="sc-array-canvas" tabIndex={-1}>
					{view === "map" ? (
						<SurveyMap
							imagery={imagery}
							viewOnly={viewOnly}
							takeImageryConsent={takeImageryConsent}
							siteCentre={siteCentre}
							siteOutline={siteOutline}
							mapModuleUrl={mapModuleUrl}
							mapStyleUrl={mapStyleUrl}
							geometry={geometry}
							previewGeometry={displayGeometry}
							placement={placement}
							confirmedGeometry={confirmedGeometry}
							projectId={projectId}
							locale={locale}
							session={session}
							client={client}
							recheck={recheck}
							recoveryScopes={recoveryScopes}
							recoveryChecking={recoveryChecking}
							commit={edit}
							onActivity={setDrawingOpen}
							poses={displayPoses}
							selected={arrayPreview?.id ?? selected}
							select={choose}
							disabled={!!form || viewOnly}
							openReferences={() => open("coordinates")}
							camera={mapCamera}
						/>
					) : view === "3d" && (roof || canShowGoogle3D) ? (
						<>
							{roofPicker}
							<LazySceneViewport
								sceneModuleUrl={sceneModuleUrl}
								document={geometry}
								poses={poses}
								selected={selected}
								select={choose}
								commit={edit}
								disabled={!!form || drawingOpen}
								camera={sceneCamera}
								googleMapsApiKey={googleMapsApiKey}
								siteCentre={siteCentre}
								siteOutline={siteOutline}
								onSwitchToMap={() => {
									userPickedView.current = true;
									setView("map");
								}}
							/>
						</>
					) : roof ? (
						<>
							{roofPicker}
							<PlanViewport
								key={roof.id}
								document={displayGeometry}
								roof={roof}
								poses={displayPoses}
								selected={arrayPreview?.id ?? selected}
								placement={placement}
								locale={locale}
								select={choose}
								commit={edit}
								disabled={(!!form && form.kind !== "array") || drawingOpen}
							/>
						</>
					) : (
						<div className="sc-design-empty">
							<Icon name="layers" width={42} height={42} />
							<h3>
								{__(
									"The roof layout starts with roof geometry",
									"linker-tools",
								)}
							</h3>
							<p>
								{__(
									"A roof face needs surface dimensions, pitch, orientation and a measurement reference. Module dimensions and mounting parameters then determine the layout. Missing dimensions are left empty.",
									"linker-tools",
								)}
							</p>
							<button
								type="button"
								className="sc-text-button"
								disabled={!!form || drawingOpen}
								onClick={() => open("roof")}
							>
								{__("Add the first roof face", "linker-tools")}
								<Icon name="arrow" />
							</button>
						</div>
					)}
					<dl className="sc-roof-metrics">
						<div>
							<dt>{__("Included modules", "linker-tools")}</dt>
							<dd>{summary.count}</dd>
						</div>
						<div>
							<dt>{__("Declared DC nameplate power", "linker-tools")}</dt>
							<dd>
								{formatDecimal(summary.stc_kwp, locale)} <small>kWp</small>
							</dd>
						</div>
						<div>
							<dt>{__("Roof faces", "linker-tools")}</dt>
							<dd>{geometry.roofs.length}</dd>
						</div>
					</dl>
				</div>
				<aside
					className="sc-card sc-roof-inspector"
					inert={drawingOpen}
					aria-label={__("Design objects and properties", "linker-tools")}
				>
					{form ? (
						<LayoutObjectForm
							{...{
								form,
								edit,
								closeForm,
								onValidity,
								geometryImports,
								locale,
								arrayPosition,
								setArrayPreview,
							}}
						/>
					) : (
						<LayoutObjects
							{...{
								geometry,
								selected,
								choose,
								open,
								edit,
								roof,
								locale,
								panel,
								array,
							}}
						/>
					)}
				</aside>
			</div>
			{array && !form && (
				<ArraySlots key={array.id} {...{ array, poses, choose, edit }} />
			)}
			<LayoutReviewPanel
				geometry={geometry}
				projectId={projectId}
				client={client}
				session={session}
				locale={locale}
				recheck={recheck}
				select={choose}
				disabled={!!form || drawingOpen}
			/>
		</section>
	);
}
