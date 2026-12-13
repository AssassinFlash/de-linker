import type { ReactNode } from "react";
import { Icon } from "../Icon.tsx";
import { KNOWN_PV_MODEL } from "../../domain/pvgisReference.ts";
import { formatComputedDecimal } from "../../domain/decimal.ts";
import { revealActionResult } from "../revealActionResult.ts";
import { __ } from "../../i18n.ts";

import type { RoofState } from "./useRoofState.ts";
import type { RoofCommands } from "./roofCommands.ts";
export function SolarOverview({
	state,
	commands,
	moduleChoice,
}: {
	state: RoofState;
	commands: RoofCommands;
	moduleChoice: ReactNode;
}) {
	const {
		known,
		knownPanels,
		knownTotal,
		typedPower,
		knownChange,
		panelPowerChange,
		referenceChange,
	} = state.project;
	const { config, reference, geometry, blocked } = state.setup;
	const {
		setShowObjects,
		editingLayout,
		setLayoutOpen,
		setMode,
		mode,
		layoutHeading,
		openLayout,
		choicesId,
		coordinatesValid,
		setKeepCoordinates,
		calibrationOpen,
		importOpen,
	} = state.display;
	const { roof, vertices } = state.sketch;
	const { poses, summary } = state.panels;
	const { minU, minV, width, depth, roofPath, roofPropertyInvalid } =
		state.dimensions;
	const { applyPanelChanges, startTool } = commands;
	return (
		<fieldset disabled={blocked || calibrationOpen} hidden={editingLayout}>
			<div className="sc-option-row sc-solar-methods">
				{(
					[
						[
							"known",
							__("Use module details", "linker-tools"),
							__("Quantity, power and orientation", "linker-tools"),
						],
						[
							"roof",
							__("Place modules on the roof", "linker-tools"),
							__("Roof outline, obstacles and layout", "linker-tools"),
						],
					] as const
				).map(([value, label, help]) => (
					<button
						type="button"
						className="sc-option-card"
						aria-label={label}
						aria-describedby={`${choicesId}-${value}-help`}
						aria-pressed={mode === value}
						disabled={importOpen || roofPropertyInvalid || vertices.length > 0}
						key={value}
						onClick={() => {
							if (value === mode || (mode === "roof" && !applyPanelChanges()))
								return;
							if (
								(value === "known" && reference.model !== KNOWN_PV_MODEL) ||
								(value === "roof" &&
									geometry.roofs.length > 0 &&
									reference.model === KNOWN_PV_MODEL)
							)
								referenceChange({}, value);
							setKeepCoordinates(value === "roof" && !coordinatesValid);
							setMode(value);
							setShowObjects(false);
							setLayoutOpen(false);
							startTool("select");
						}}
					>
						<Icon
							name={value === "known" ? "solar" : "layers"}
							className="sc-method-icon"
						/>
						<span className="sc-method-label">{label}</span>
						<span aria-hidden="true" className="sc-method-check">
							{mode === value && <Icon name="check" />}
						</span>
						<small
							className="sc-solar-choice-note"
							id={`${choicesId}-${value}-help`}
						>
							{help}
						</small>
					</button>
				))}
			</div>
			<div className="sc-card sc-solar-inputs">
				{mode === "known" ? (
					<>
						<p className="sc-muted">
							{__(
								"Enter the total solar capacity if you know it, or enter the number of panels and their rated power. Leave unknown values blank.",
								"linker-tools",
							)}
						</p>
						<div className="sc-fields">
							<label className="sc-field">
								<span>{__("Solar capacity", "linker-tools")} (kWp)</span>
								<input
									type="number"
									min="0"
									step="any"
									value={typedPower ?? ""}
									placeholder={
										knownPanels?.count &&
										knownPanels.power_w &&
										known?.peak_power_kwp
											? String(known.peak_power_kwp)
											: undefined
									}
									onChange={(e) => {
										const power = e.currentTarget.valueAsNumber;
										panelPowerChange(
											"system_kwp",
											Number.isFinite(power) && power > 0 ? power : null,
										);
									}}
								/>
							</label>
							<label className="sc-field">
								<span>{__("Power per panel", "linker-tools")} (Wp)</span>
								<input
									type="number"
									name="known_panel_power_w"
									min="0"
									step="any"
									value={knownPanels?.power_w ?? ""}
									onChange={(e) => {
										const power = e.currentTarget.valueAsNumber;
										const watts =
											Number.isFinite(power) && power > 0 ? power : null;
										panelPowerChange("power_w", watts);
									}}
								/>
							</label>
							<label className="sc-field">
								<span>{__("Number of modules", "linker-tools")}</span>
								<input
									type="number"
									name="known_panel_count"
									min="1"
									step="1"
									value={knownPanels?.count ?? ""}
									onChange={(e) => {
										const n = e.currentTarget.valueAsNumber;
										const number = Number.isSafeInteger(n) && n > 0 ? n : null;
										panelPowerChange("count", number);
									}}
								/>
							</label>

							{(["tilt_deg", "azimuth_north_clockwise_deg"] as const).map(
								(key) => (
									<label className="sc-field" key={key}>
										<span>
											{key === "tilt_deg"
												? __("Roof pitch", "linker-tools")
												: __("Azimuth (north = 0°)", "linker-tools")}{" "}
											(°)
										</span>
										<input
											type="number"
											step="any"
											value={known?.[key] ?? ""}
											onChange={(e) =>
												knownChange({
													[key]: e.currentTarget.value
														? Number(e.currentTarget.value)
														: null,
												})
											}
										/>
									</label>
								),
							)}
							<label className="sc-field">
								<span>{__("Source of module details", "linker-tools")}</span>
								<input
									value={known?.source_note ?? ""}
									onChange={(e) =>
										knownChange({ source_note: e.currentTarget.value })
									}
								/>
							</label>
						</div>
					</>
				) : (
					<>
						{!editingLayout && roof && (
							<svg
								className="sc-roof-board sc-roof-preview"
								viewBox={`${minU - 1} ${minV - 1} ${width + 2} ${depth + 2}`}
								role="img"
								aria-label={__("Roof layout preview", "linker-tools")}
							>
								<path
									className="sc-roof-shape"
									fillRule="evenodd"
									d={roofPath}
								/>
								{geometry.obstacles
									.filter((obstacle) => obstacle.roof_id === roof.id)
									.map((obstacle) => (
										<polygon
											key={obstacle.id}
											className="sc-obstacle-shape"
											points={obstacle.footprint_uv
												.map((point) => point.join(","))
												.join(" ")}
										/>
									))}
								{poses
									.filter((pose) => pose.roof_id === roof.id && pose.included)
									.map((pose) => (
										<polygon
											key={pose.id}
											className="sc-panel-shape"
											points={pose.footprint_uv
												.map((point) => point.join(","))
												.join(" ")}
										/>
									))}
							</svg>
						)}
						{!editingLayout && (
							<button
								type="button"
								className="sc-button sc-primary sc-open-layout"
								ref={openLayout}
								onClick={() => {
									setLayoutOpen(true);
									window.requestAnimationFrame(() =>
										revealActionResult(layoutHeading.current),
									);
								}}
							>
								<Icon name="layers" />
								{__("Open roof layout", "linker-tools")}
							</button>
						)}
					</>
				)}
				{mode === "roof" && !editingLayout && (
					<div className="sc-layout-panels">{moduleChoice}</div>
				)}
				<div className="sc-solar-total">
					<Icon name="solar" />
					<div>
						<span>{__("Solar capacity", "linker-tools")}</span>
						<strong>
							{mode === "roof" && geometry.roofs.length > 0
								? `${summary.count} ${__("placed modules", "linker-tools")} · ${formatComputedDecimal(summary.stc_kwp, config.locale)} kWp`
								: mode === "known" && knownTotal != null
									? `${formatComputedDecimal(knownTotal, config.locale)} kWp`
									: __("Not specified", "linker-tools")}
						</strong>
					</div>
				</div>
			</div>
		</fieldset>
	);
}
