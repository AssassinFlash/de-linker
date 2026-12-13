import { LayoutRulesForm } from "../design/LayoutRulesForm.tsx";
import { RoofInspector } from "../design/RoofInspector.tsx";
import type { ReactNode } from "react";
import { ringArea } from "../../domain/geometryEditing.ts";
import { formatComputedDecimal, formatDecimal } from "../../domain/decimal.ts";
import { __, sprintf } from "../../i18n.ts";

import type { RoofState } from "./useRoofState.ts";
import type { RoofCommands } from "./roofCommands.ts";
export function RoofControls({
	state,
	commands,
	field,
	moduleChoice,
	roofDimensions,
	moduleLayout,
	continueToEnergy,
}: {
	state: RoofState;
	commands: RoofCommands;
	field: (
		key: keyof RoofState["sketch"]["fields"],
		label: string,
		unit?: string,
	) => ReactNode;
	moduleChoice: ReactNode;
	roofDimensions: ReactNode;
	moduleLayout: ReactNode;
	continueToEnergy: ReactNode;
}) {
	const { commit } = state.project;
	const { config, annualGenerationKwh, site, geometry } = state.setup;
	const {
		map,
		inspector,
		setInspector,
		calibrationOpen,
		editingRules,
		setEditingRules,
	} = state.display;
	const {
		selected,
		select,
		roof,
		tool,
		firstMapRoof,
		mapToolUnavailable,
		fields,
		setFields,
		confirmed,
		setConfirmed,
	} = state.sketch;
	const { module } = state.panels;
	const {
		format,
		roofPropertyInvalid,
		roofPropertiesPanel,
		selectedProperties,
		edgeClearance,
		editablePlane,
		clearRoofPropertyError,
		applyRoofProperty,
	} = state.dimensions;
	const {
		confirmMapReference,
		addRoof,
		addObstacle,
		placeModules,
		startTool,
		tracingRoof,
		placingOnMap,
	} = commands;
	return (
		<RoofInspector
			tab={inspector}
			foot={continueToEnergy}
			change={setInspector}
			locked={roofPropertyInvalid || calibrationOpen || editingRules}
			geometry={
				<>
					<label className="sc-field">
						<span>{__("Selected roof", "linker-tools")}</span>
						<select
							value={roof?.id ?? ""}
							disabled={roofPropertyInvalid || editingRules}
							onChange={(e) => select(e.currentTarget.value)}
						>
							<option value="">{__("Choose a roof", "linker-tools")}</option>
							{geometry.roofs.map((r) => (
								<option key={r.id} value={r.id}>
									{r.name}
								</option>
							))}
						</select>
					</label>
					{roof && selectedProperties && (
						<div
							className="sc-selected-roof-properties"
							ref={roofPropertiesPanel}
						>
							{(
								[
									["pitch", __("Selected roof pitch", "linker-tools"), "°"],
									["azimuth", __("Selected roof azimuth", "linker-tools"), "°"],
									["height", __("Selected roof height", "linker-tools"), "m"],
								] as const
							).map(([key, label, unit]) => (
								<label
									className="sc-field"
									key={`${roof.id}:${key}:${selectedProperties[key]}`}
								>
									<span>
										{key === "pitch"
											? __("Pitch", "linker-tools")
											: key === "azimuth"
												? __("Azimuth", "linker-tools")
												: __("Height", "linker-tools")}{" "}
										({unit})
									</span>
									<input
										type="text"
										inputMode="decimal"
										aria-label={label}
										defaultValue={formatDecimal(
											Math.round(selectedProperties[key] * 100) / 100,
											config.locale,
										)}
										readOnly={!editablePlane}
										onBlur={(event) =>
											applyRoofProperty(key, event.currentTarget)
										}
										onKeyDown={(event) => {
											if (event.key === "Escape") {
												event.stopPropagation();
												event.currentTarget.value = formatDecimal(
													Math.round(selectedProperties[key] * 100) / 100,
													config.locale,
												);
												clearRoofPropertyError(event.currentTarget);
											} else if (event.key === "Enter") {
												event.preventDefault();
												event.currentTarget.blur();
											}
										}}
									/>
								</label>
							))}
							<div className="sc-field sc-edge-rule">
								<span>{__("Edge clearance", "linker-tools")}</span>
								<button
									type="button"
									aria-expanded={editingRules}
									onClick={() => setEditingRules(!editingRules)}
								>
									{edgeClearance == null
										? __("Set clearance", "linker-tools")
										: format(edgeClearance) + " m"}
								</button>
							</div>
						</div>
					)}
					{editingRules && roof && (
						<LayoutRulesForm
							key={roof.id}
							roofId={roof.id}
							document={geometry}
							locale={config.locale}
							commit={commit}
							cancel={() => setEditingRules(false)}
							onValidity={(valid) => setEditingRules(!valid)}
						/>
					)}
					{tracingRoof && (
						<>
							<p className="sc-field-help">
								{__(
									"Enter your roof measurements, then trace around the roof in one drag. You can also tap each corner and finish the outline.",
									"linker-tools",
								)}
							</p>
							{roofDimensions}
						</>
					)}
					{!tracingRoof && (
						<details open={!roof || tool === "roof" || tool === "obstacle"}>
							<summary>
								{__("Add a measured roof face", "linker-tools")}
							</summary>
							{field("width", __("Width", "linker-tools"))}
							{field("depth", __("Depth", "linker-tools"))}
							{roofDimensions}
							{field("originU", __("Origin east / U", "linker-tools"))}
							{field("originV", __("Origin north / V", "linker-tools"))}
							<label className="sc-field">
								<span>{__("Drawing source", "linker-tools")}</span>
								<input
									value={fields.source}
									onChange={(e) => {
										const value = e.currentTarget.value;
										setFields((previous) => ({
											...previous,
											source: value,
										}));
									}}
								/>
							</label>
							<label className="sc-check">
								<input
									type="checkbox"
									checked={confirmed}
									onChange={(e) => setConfirmed(e.currentTarget.checked)}
								/>
								{__(
									"I confirm these dimensions and permission to use this drawing.",
									"linker-tools",
								)}
							</label>
							{!(map && firstMapRoof) &&
								!geometry.coordinate_system.anchor &&
								site.coordinate_basis === "user_entered" &&
								site.latitude !== null &&
								site.longitude !== null && (
									<button
										type="button"
										disabled={!confirmed || !fields.source.trim()}
										onClick={confirmMapReference}
									>
										{__(
											"Confirm site coordinates as map origin and use true north",
											"linker-tools",
										)}
									</button>
								)}
							<button
								type="button"
								disabled={!confirmed || !fields.source.trim()}
								onClick={() => addRoof()}
							>
								{__("Add rectangular roof", "linker-tools")}
							</button>
						</details>
					)}
					<details className="sc-studio-obstacle">
						<summary>{__("Raised obstacle", "linker-tools")}</summary>
						<button
							type="button"
							disabled={!roof || mapToolUnavailable("obstacle")}
							aria-pressed={tool === "obstacle"}
							onClick={() => startTool("obstacle")}
						>
							{__("Obstacle", "linker-tools")}
						</button>
						{field(
							"obstacleHeight",
							__("Obstacle height above roof", "linker-tools"),
						)}
						<button
							type="button"
							disabled={!roof}
							onClick={() => addObstacle()}
						>
							{__("Add obstacle", "linker-tools")}
						</button>
					</details>
				</>
			}
			modules={
				<>
					<p className="sc-field-help">
						{module
							? sprintf(
									__(
										"Generic %s W PV module (reference only — not supplied by Linker)",
										"linker-tools",
									),
									formatComputedDecimal(module.stc_power_w, config.locale),
								)
							: __(
									"PV modules are design references and are not supplied by Linker.",
									"linker-tools",
								)}
					</p>
					{moduleChoice}
					<button
						type="button"
						disabled={!roof || mapToolUnavailable("modules")}
						aria-pressed={tool === "modules"}
						onClick={() => startTool("modules")}
					>
						{__("Place modules", "linker-tools")}
					</button>
					{moduleLayout}
					{!placingOnMap && (
						<div className="sc-fields">
							{field("originU", __("Origin east / U", "linker-tools"))}
							{field("originV", __("Origin north / V", "linker-tools"))}
						</div>
					)}

					<button
						type="button"
						disabled={!module || !roof}
						onClick={() => placeModules()}
					>
						{__("Place module group", "linker-tools")}
					</button>

					{geometry.arrays.some((a) => a.id === selected) && (
						<div className="sc-actions">
							{(
								[
									[-0.1, 0, "←"],
									[0, -0.1, "↑"],
									[0, 0.1, "↓"],
									[0.1, 0, "→"],
								] as const
							).map(([u, v, label]) => (
								<button
									type="button"
									key={label}
									aria-label={`${__("Move selected", "linker-tools")} ${label}`}
									onClick={() =>
										commit({
											type: "move_arrays",
											ids: [selected!],
											delta_uv: [u, v],
										})
									}
								>
									{label}
								</button>
							))}
							<button
								type="button"
								onClick={() =>
									commit({
										type: "rotate_arrays",
										ids: [selected!],
										delta_deg: 90,
									})
								}
							>
								{__("Rotate selected", "linker-tools")}
							</button>
						</div>
					)}
				</>
			}
			summary={
				<>
					<h3>{__("Roof summary", "linker-tools")}</h3>
					{geometry.roofs.map((face) => (
						<div className="sc-roof-face-summary" key={face.id}>
							<strong>{face.name}</strong>
							<span>
								{format(
									ringArea(face.boundary_uv) -
										face.holes_uv.reduce(
											(sum, ring) => sum + ringArea(ring),
											0,
										),
								) + " m²"}
							</span>
						</div>
					))}
					<p>
						{annualGenerationKwh === null
							? __(
									"Calculate annual yield from the roof layout and site in the energy step.",
									"linker-tools",
								)
							: __(
									"Annual yield uses the project’s calculated solar profile.",
									"linker-tools",
								)}
					</p>
				</>
			}
		/>
	);
}
