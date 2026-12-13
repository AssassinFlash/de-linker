import { imagerySourceKey } from "../../domain/place.ts";
import { SiteCoordinates } from "./SiteCoordinates.tsx";
import policy from "../../contracts/geometry-policy.json" with { type: "json" };
import { LazySceneViewport } from "../design/LazySceneViewport.tsx";
import { LazyMapViewport } from "../design/LazyMapViewport.tsx";
import { revealActionResult } from "../revealActionResult.ts";
import { __, sprintf } from "../../i18n.ts";

import type { RoofState } from "./useRoofState.ts";
import type { RoofCommands } from "./roofCommands.ts";
import { usePlanDrag } from "./usePlanDrag.ts";
export function RoofCanvas({
	state,
	commands,
}: {
	state: RoofState;
	commands: RoofCommands;
}) {
	const {
		imagery,
		viewingImagery,
		planImagery,
		requestedImagery,
		takeMapConsent,
		viewOnly,
		noAerial,
		siteCentre,
		manualLocation,
		setManualLocation,
		locating,
		locationError,
		positioned,
		showLocation,
		findAddress,
		outline,
	} = state.location;
	const { undo, commit, undoRoofEdit, coordinateChange } = state.project;
	const { config, site, geometry, blocked } = state.setup;
	const {
		map,
		mapReferenced,
		view,
		setView,
		camera,
		choicesId,
		setCoordinatesValid,
		coordinatesValid,
	} = state.display;
	const {
		selected,
		selectObject,
		roof,
		tool,
		setError,
		firstMapRoof,
		mapToolUnavailable,
		vertices,
		setVertices,
		ruler,
		setRuler,
		setReadyAerial,
		canConfirmAerial,
	} = state.sketch;
	const { module, moduleRows, poses } = state.panels;
	const { minU, minV, width, depth, roofPath, format, metrics } =
		state.dimensions;
	const {
		addRoof,
		addKeepout,
		addObstacle,
		placeModules,
		removeSelected,
		startTool,
		interaction,
		placingOnMap,
	} = commands;
	const { drag, planPoint, startDrag, endDrag } = usePlanDrag(state);
	return (
		<div className="sc-studio-canvas">
			<div
				className="sc-studio-tools"
				role="group"
				aria-label={__("Drawing tools", "linker-tools")}
			>
				{(
					[
						["select", __("Select plane", "linker-tools")],
						["roof", __("Draw polygon", "linker-tools")],
						["keepout", __("Keep-out", "linker-tools")],
						["measure", __("Measure", "linker-tools")],
					] as const
				).map(([value, label]) => (
					<button
						type="button"
						key={value}
						aria-pressed={tool === value && !mapToolUnavailable(value)}
						disabled={
							((value === "measure" || value === "keepout") && !roof) ||
							(value !== "measure" && mapToolUnavailable(value))
						}
						onClick={() => startTool(value)}
					>
						{label}
					</button>
				))}
			</div>
			{showLocation && (
				<div className="sc-studio-location">
					{!positioned &&
						config.googleMapsApiKey &&
						site.country_code &&
						site.location_label.trim() && (
							<button
								className="sc-button"
								type="button"
								disabled={locating}
								onClick={() => void findAddress()}
							>
								{locating
									? __("Finding the site…", "linker-tools")
									: __("Find this address with Google Maps", "linker-tools")}
							</button>
						)}
					{locationError && (
						<p role="alert">
							{__(
								"The address could not be located. Enter the coordinates to position the map.",
								"linker-tools",
							)}
						</p>
					)}
					{manualLocation ? (
						<div className="sc-fields">
							<SiteCoordinates
								site={site}
								locale={config.locale}
								change={coordinateChange}
								onValidity={setCoordinatesValid}
							/>
						</div>
					) : (
						<button
							type="button"
							className="sc-button"
							disabled={locating}
							onClick={() => setManualLocation(true)}
						>
							{__("Enter map coordinates", "linker-tools")}
						</button>
					)}
				</div>
			)}
			{view === "plan" && positioned && coordinatesValid && planImagery && (
				<div className="sc-map-consent">
					<span id={choicesId + "-provider"}>
						{sprintf(
							__(
								"Allow %s to load the map using your IP address and the area shown.",
								"linker-tools",
							),
							planImagery.credit,
						)}
					</span>
					<button
						type="button"
						className="sc-button btn-secondary"
						disabled={vertices.length > 0}
						aria-describedby={choicesId + "-provider"}
						onClick={() => {
							setManualLocation(false);
							requestedImagery.current = imagerySourceKey(planImagery);
							startTool("select");
							setView("map");
						}}
					>
						{__("Allow aerial map", "linker-tools")}
					</button>
				</div>
			)}
			{map && imagery.isError && (
				<div role="alert">
					<p>
						{__(
							"Aerial imagery is not available. You can upload a roof plan or retry loading the map.",
							"linker-tools",
						)}
					</p>
					<button type="button" onClick={() => void imagery.refetch()}>
						{__("Try again", "linker-tools")}
					</button>
				</div>
			)}
			{map && positioned ? (
				<LazyMapViewport
					mapModuleUrl={config.mapModuleUrl ?? null}
					mapStyleUrl={config.mapStyleUrl ?? null}
					imagery={imagery.data?.imagery ?? viewingImagery}
					viewOnly={viewOnly}
					onAerialReady={setReadyAerial}
					takeImageryConsent={takeMapConsent}
					siteOutline={outline.data ?? null}
					document={geometry}
					poses={poses}
					selected={selected}
					select={selectObject}
					disabled={blocked}
					openReferences={() =>
						setError(
							__(
								"Confirm the geographic origin and true-north basis in the project before drawing on the map.",
								"linker-tools",
							),
						)
					}
					camera={camera}
					siteCentre={siteCentre}
					interaction={interaction}
					placement={
						placingOnMap && roof && module && mapReferenced
							? {
									roofId: roof.id,
									place: placeModules,
									review: () => revealActionResult(moduleRows.current),
								}
							: null
					}
				/>
			) : view === "scene" && roof ? (
				<LazySceneViewport
					sceneModuleUrl={config.sceneModuleUrl ?? null}
					document={geometry}
					poses={poses}
					selected={selected}
					select={selectObject}
					commit={commit}
					disabled={blocked}
				/>
			) : (
				<svg
					className="sc-roof-board"
					viewBox={`${minU - 1} ${minV - 1} ${width + 2} ${depth + 2}`}
					aria-label={__("Editable roof plan", "linker-tools")}
					role="img"
					onPointerUp={endDrag}
					onPointerCancel={() => {
						drag.current = null;
					}}
					onClick={(e) => {
						if (
							blocked ||
							!["roof", "keepout", "obstacle", "measure", "modules"].includes(
								tool,
							)
						)
							return;
						const point = planPoint(e.currentTarget, e.clientX, e.clientY);
						if (!point) return;
						if (tool === "modules") {
							if (roof) placeModules(point);
						} else if (tool === "measure")
							setRuler((points) =>
								points.length === 1 ? [...points, point] : [point],
							);
						else if (vertices.length < policy.max_vertices)
							setVertices((points) => [...points, point]);
					}}
				>
					{roof && (
						<path
							className="sc-roof-shape"
							fillRule="evenodd"
							d={roofPath}
							onClick={() => {
								if (tool === "select") selectObject(roof.id);
							}}
						/>
					)}
					{geometry.obstacles
						.filter((o) => o.roof_id === roof?.id)
						.map((o) => (
							<polygon
								key={o.id}
								onPointerDown={(e) => startDrag(e, o.id, "obstacle")}
								points={o.footprint_uv.map((p) => p.join(",")).join(" ")}
								className="sc-obstacle-shape"
								onClick={(e) => {
									if (tool !== "select") return;
									e.stopPropagation();
									selectObject(o.id);
								}}
							/>
						))}
					{poses
						.filter((p) => p.roof_id === roof?.id && p.included)
						.map((p) => (
							<polygon
								key={p.id}
								onPointerDown={(e) => startDrag(e, p.array_id, "array")}
								points={p.footprint_uv.map((v) => v.join(",")).join(" ")}
								className="sc-panel-shape"
								data-selected={selected === p.array_id || undefined}
								onClick={(e) => {
									if (tool !== "select") return;
									e.stopPropagation();
									selectObject(p.array_id);
								}}
							/>
						))}
					{geometry.keepouts
						.filter((zone) => zone.roof_id === roof?.id)
						.map((zone) => (
							<polygon
								key={zone.id}
								className="sc-keepout-shape"
								data-selected={selected === zone.id || undefined}
								points={zone.footprint_uv.map((p) => p.join(",")).join(" ")}
								onClick={() => {
									if (tool === "select") selectObject(zone.id);
								}}
							/>
						))}
					{(tool === "measure" || vertices.length > 0) && (
						<g className="sc-studio-draft" pointerEvents="none">
							<polyline
								points={(tool === "measure" ? ruler : vertices)
									.map((p) => p.join(","))
									.join(" ")}
							/>
							{(tool === "measure" ? ruler : vertices).map(([u, v], index) => (
								<circle
									key={index}
									cx={u}
									cy={v}
									r={Math.max(width, depth) * 0.009}
								/>
							))}
						</g>
					)}
					{tool === "select" &&
						roof?.boundary_uv.map(([u, v], index) => (
							<circle
								key={`corner-${index}`}
								cx={u}
								cy={v}
								r={Math.max(width, depth) * 0.012}
								className="sc-roof-vertex"
								onPointerDown={(e) => startDrag(e, roof.id, "vertex", index)}
							/>
						))}
				</svg>
			)}
			{(interaction ||
				(!map &&
					(tool === "roof" || tool === "keepout" || tool === "obstacle"))) &&
				vertices.length >= 3 && (
					<button
						type="button"
						disabled={!!interaction?.requiresAerial && !canConfirmAerial}
						onClick={() => {
							if (tool === "keepout") addKeepout();
							else if (tool === "roof") addRoof(vertices);
							else addObstacle(vertices);
						}}
					>
						{__("Finish outline", "linker-tools")}
					</button>
				)}
			{tool === "measure" && (
				<p className="sc-studio-measurement" role="status">
					{ruler.length === 2
						? format(
								Math.hypot(
									ruler[1]![0] - ruler[0]![0],
									ruler[1]![1] - ruler[0]![1],
								),
							) + " m"
						: __(
								"Tap two points on the roof plan to measure the distance.",
								"linker-tools",
							)}
				</p>
			)}
			{tool === "keepout" && (
				<p className="sc-hint">
					{__(
						"Mark the corners of the area to leave clear, then finish the outline.",
						"linker-tools",
					)}
				</p>
			)}
			{!noAerial && tool !== "measure" && tool !== "keepout" && (
				<p className="sc-hint">
					{map && viewOnly
						? __(
								"Use the plan view or a roof image you have permission to use to create the layout.",
								"linker-tools",
							)
						: interaction?.requiresAerial && firstMapRoof
							? __(
									"Mark each roof corner on the aerial map. The first corner sets the origin with true north.",
									"linker-tools",
								)
							: interaction
								? __(
										"Click each corner on the map, then finish the outline.",
										"linker-tools",
									)
								: tool === "roof" && !mapReferenced
									? __(
											"Enter the roof dimensions or confirm the map origin to draw on the map.",
											"linker-tools",
										)
									: __(
											"The plan uses metres in the recorded roof plane.",
											"linker-tools",
										)}
				</p>
			)}
			<div
				className="sc-roof-tools"
				role="group"
				aria-label={__("Plan view controls", "linker-tools")}
			>
				<button type="button" disabled={!undo.length} onClick={undoRoofEdit}>
					{__("Undo", "linker-tools")}
				</button>
				<button type="button" disabled={!selected} onClick={removeSelected}>
					{__("Remove selected", "linker-tools")}
				</button>
				{(
					[
						["plan", __("Plan view", "linker-tools")],
						["scene", __("3D view", "linker-tools")],
						["map", __("Aerial map", "linker-tools")],
					] as const
				).map(([value, label]) => (
					<button
						type="button"
						key={value}
						aria-pressed={view === value}
						disabled={(value === "scene" && !roof) || vertices.length > 0}
						onClick={() => {
							setView(value);
							if (
								value === "scene" ||
								tool === "measure" ||
								(value === "map" && roof && !mapReferenced)
							)
								startTool("select");
						}}
					>
						{label}
					</button>
				))}
			</div>
			<dl className="sc-roof-metrics">
				{metrics.map(([label, value]) => (
					<div key={label}>
						<dt>{label}</dt>
						<dd>{value}</dd>
					</div>
				))}
			</dl>
		</div>
	);
}
