import { ModuleChoice } from "./ModuleChoice.tsx";
import { measurement } from "./solarSetup.ts";
import { Suspense, useMemo } from "react";
import { ViewportBoundary } from "../design/ViewportBoundary.tsx";
import { SolarReferenceFields } from "./SolarReferenceFields.tsx";
import { Icon } from "../Icon.tsx";
import { SiteCoordinates } from "./SiteCoordinates.tsx";
import { emptyGeometry } from "../../domain/geometryCommands.ts";
import { readGeometry } from "../../domain/validateGeometry.ts";
import {
	attachGeometryImport,
	readGeometryImports,
} from "../../domain/geometryImports.ts";
import { ImageCalibrationWorkspace } from "../design/ImageCalibrationWorkspace.tsx";
import { SourceMeasurements } from "../design/MapSourceDetails.tsx";
import { GeometryIntake } from "../design/GeometryIntake.tsx";
import { GeometryExportPermission } from "../design/GeometryForm.tsx";
import policy from "../../contracts/geometry-policy.json" with { type: "json" };
import { referenceDraft, KNOWN_PV_MODEL } from "../../domain/pvgisReference.ts";
import { invalidateEnergyReplay } from "../../domain/energyScenario.ts";
import { formatDecimal } from "../../domain/decimal.ts";
import { revealActionResult } from "../revealActionResult.ts";
import { __ } from "../../i18n.ts";

import { type SolarInstallationProps } from "./solarSetup.ts";
import { useRoofState } from "./useRoofState.ts";
import { roofCommands } from "./roofCommands.ts";
import { SolarOverview } from "./SolarOverview.tsx";
import { RoofCanvas } from "./RoofCanvas.tsx";
import { RoofControls } from "./RoofControls.tsx";
export function SolarInstallation(props: SolarInstallationProps) {
	const state = useRoofState(props);
	const commands = roofCommands(state);
	const {
		planImagery,
		takeMapConsent,
		viewOnly,
		noAerial,
		siteCentre,
		manualLocation,
		showLocation,
		siteOutline,
	} = state.location;
	const { commit, roofReferenceInputs, referenceChange, coordinateChange } =
		state.project;
	const {
		config,
		inputs,
		client,
		session,
		geometryImport,
		onLayoutChange,
		next,
		wiring,
		edit,
		site,
		reference,
		geometry,
		blocked,
	} = state.setup;
	const {
		map,
		setView,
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
		showCoordinates,
		calibrationOpen,
		setCalibrationOpen,
		editingRules,
		importOpen,
		geometryImportActivity,
	} = state.display;
	// Keep the confirmed document stable while the inspector starts or finishes a review.
	const savedGeometry = geometryImport?.confirmedInputs.geometry;
	const confirmedGeometry = useMemo(
		() =>
			!showObjects
				? null
				: savedGeometry === undefined
					? emptyGeometry()
					: readGeometry(savedGeometry, policy),
		[savedGeometry, showObjects],
	);
	const {
		select,
		roof,
		error,
		usingTool,
		vertices,
		fields,
		setFields,
		measuredWidth,
	} = state.sketch;
	const { module, editingPanel, moduleRows } = state.panels;
	const { roofPropertyInvalid } = state.dimensions;
	const { applyPanelChanges, startTool } = commands;
	const field = (key: keyof typeof fields, label: string, unit = "m") => (
		<label className="sc-field">
			<span>
				{label}
				{unit ? ` (${unit})` : ""}
			</span>
			<input
				ref={
					key === "rows"
						? moduleRows
						: key === "width"
							? measuredWidth
							: undefined
				}
				type="text"
				inputMode="decimal"
				value={fields[key]}
				onBlur={() => {
					const value = measurement(fields[key], config.locale);
					if (Number.isFinite(value))
						setFields((previous) => ({
							...previous,
							[key]: formatDecimal(value, config.locale),
						}));
				}}
				onChange={(e) => {
					const value = e.currentTarget.value;
					setFields((previous) => ({ ...previous, [key]: value }));
				}}
			/>
		</label>
	);
	const moduleChoice = <ModuleChoice state={state} commands={commands} />;
	const roofDimensions = (
		<div className="sc-fields">
			{field("pitch", __("Pitch", "linker-tools"), "°")}
			{field("azimuth", __("Azimuth", "linker-tools"), "°")}
			{field("height", __("Relative roof height", "linker-tools"))}
		</div>
	);
	const moduleLayout = (
		<div className="sc-fields">
			{field("rows", __("Rows", "linker-tools"), "")}
			{field("columns", __("Columns", "linker-tools"), "")}
			{field("gap", __("Module gap", "linker-tools"))}
		</div>
	);
	const continueToEnergy = (
		<footer className="sc-next sc-site-next">
			<button
				type="button"
				disabled={
					!coordinatesValid ||
					blocked ||
					calibrationOpen ||
					editingRules ||
					importOpen ||
					roofPropertyInvalid ||
					(editingPanel && !module) ||
					vertices.length > 0
				}
				onClick={() => {
					if (mode !== "roof" || applyPanelChanges()) next();
				}}
			>
				{__("Continue with energy use", "linker-tools")} <Icon name="arrow" />
			</button>
		</footer>
	);
	return (
		<section className="sc-solar" data-solar-method={mode}>
			<header className="sc-section-head" hidden={editingLayout}>
				<h1>{__("Define the solar installation", "linker-tools")}</h1>
				<p>
					{__(
						"A roof layout or the module details can provide the starting point.",
						"linker-tools",
					)}
				</p>
			</header>
			<SolarOverview
				state={state}
				commands={commands}
				moduleChoice={moduleChoice}
			/>
			{editingLayout && (
				<section
					className="sc-card sc-roof-editor sc-roof-studio"
					aria-labelledby={`${choicesId}-roof-editor`}
				>
					<header className="sc-section-head sc-solar-layout-header">
						<h2 ref={layoutHeading} id={`${choicesId}-roof-editor`}>
							{__("Roof studio", "linker-tools")}
						</h2>
						{geometryImport && (
							<button
								type="button"
								className="sc-button btn-secondary"
								aria-pressed={showObjects}
								disabled={
									blocked ||
									calibrationOpen ||
									importOpen ||
									editingRules ||
									roofPropertyInvalid ||
									vertices.length > 0 ||
									!objectsValid
								}
								onClick={() => {
									if (!applyPanelChanges()) return;
									startTool("select");
									setShowObjects(!showObjects);
								}}
							>
								{__("Design objects and properties", "linker-tools")}
							</button>
						)}
						<button
							type="button"
							className="sc-button btn-secondary"
							disabled={
								!objectsValid ||
								calibrationOpen ||
								importOpen ||
								roofPropertyInvalid ||
								vertices.length > 0
							}
							onClick={() => {
								if (!applyPanelChanges()) return;
								startTool("select");
								setShowObjects(false);
								setLayoutOpen(false);
								window.requestAnimationFrame(() =>
									revealActionResult(openLayout.current),
								);
							}}
						>
							{geometry.roofs.length
								? __("Use this layout", "linker-tools")
								: __("Back", "linker-tools")}
						</button>
					</header>
					{showObjects && geometryImport ? (
						<div inert={blocked || calibrationOpen || importOpen}>
							<ViewportBoundary
								key={attempt}
								retry={() => retry((n) => n + 1)}
								failure={__(
									"The saved inputs could not be loaded in this session.",
									"linker-tools",
								)}
								retryLabel={__("Try again", "linker-tools")}
							>
								<Suspense
									fallback={
										<p role="status">
											{__("Opening your workspace…", "linker-tools")}
										</p>
									}
								>
									<LayoutInspector
										geometry={geometry}
										geometryImports={readGeometryImports(
											inputs.geometry_imports,
										)}
										confirmedGeometry={confirmedGeometry}
										sceneModuleUrl={config.sceneModuleUrl ?? null}
										mapModuleUrl={config.mapModuleUrl ?? null}
										mapStyleUrl={config.mapStyleUrl ?? null}
										googleMapsApiKey={config.googleMapsApiKey ?? null}
										initialMapView={map}
										imagery={planImagery}
										viewOnly={viewOnly}
										takeImageryConsent={takeMapConsent}
										siteCentre={siteCentre}
										siteOutline={siteOutline}
										projectId={geometryImport.projectId}
										recheck={geometryImport.recheck}
										recoveryScopes={geometryImport.recoveryScopes}
										recoveryChecking={geometryImport.recoveryChecking}
										client={client}
										session={session}
										locale={config.locale}
										commit={commit}
										onValidity={setObjectsValid}
									/>
								</Suspense>
							</ViewportBoundary>
						</div>
					) : (
						<>
							{noAerial && (
								<div>
									<p>
										{__(
											"No aerial image is available for this location. Use your own roof plan or enter the roof measurements.",
											"linker-tools",
										)}
									</p>
									<button
										type="button"
										className="sc-button"
										onClick={() => {
											startTool("roof");
											setView("plan");
											window.requestAnimationFrame(() =>
												revealActionResult(measuredWidth.current),
											);
										}}
									>
										{__("Enter roof measurements", "linker-tools")}
									</button>
								</div>
							)}
							<fieldset
								className="sc-roof-editor-fields"
								disabled={blocked || calibrationOpen}
							>
								<div className="sc-roof-layout">
									<RoofCanvas state={state} commands={commands} />
									<RoofControls
										{...{
											state,
											commands,
											field,
											moduleChoice,
											roofDimensions,
											moduleLayout,
											continueToEnergy,
										}}
									/>
								</div>
							</fieldset>
						</>
					)}
					<ImageCalibrationWorkspace
						geometry={geometry}
						roofId={showObjects ? (roof?.id ?? null) : null}
						locale={config.locale}
						disabled={
							blocked || !objectsValid || importOpen || vertices.length > 0
						}
						onActivity={setCalibrationOpen}
						commit={(command) => {
							if (!commit({ calibration: command })) return false;
							setView("plan");
							startTool("select");
							select(command.edits[1].value.id);
							return true;
						}}
					/>
					{error && <p role="alert">{error}</p>}
				</section>
			)}
			<SolarReferenceFields
				disabled={blocked || calibrationOpen || !objectsValid}
				reference={reference}
				referenceChange={referenceChange}
			>
				{showCoordinates && !(showLocation && manualLocation) && (
					<SiteCoordinates
						site={site}
						locale={config.locale}
						change={coordinateChange}
						onValidity={setCoordinatesValid}
					/>
				)}
			</SolarReferenceFields>
			{mode === "roof" && geometry.sources.length > 0 && (
				<details className="sc-card sc-product-filter">
					<summary>{__("Source properties", "linker-tools")}</summary>
					<div className="sc-fields">
						{geometry.sources.map((source) => (
							<fieldset key={source.id}>
								<legend>{source.note}</legend>
								<dl className="sc-source-measurements">
									<SourceMeasurements source={source} locale={config.locale} />
								</dl>
								<GeometryExportPermission
									value={source.permissions.export}
									disabled={
										blocked ||
										Object.hasOwn(
											readGeometryImports(inputs.geometry_imports).selected,
											source.id,
										)
									}
									onChange={(permission) =>
										commit({
											type: "put_source",
											before: source,
											value: {
												...source,
												permissions: {
													...source.permissions,
													export: permission,
												},
											},
										})
									}
								/>
							</fieldset>
						))}
					</div>
				</details>
			)}
			{geometryImport && (
				<div hidden={!editingLayout}>
					<GeometryIntake
						geometry={geometry}
						projectId={geometryImport.projectId}
						session={session}
						client={client}
						locale={config.locale}
						recheck={geometryImport.recheck}
						disabled={blocked || !objectsValid || calibrationOpen || usingTool}
						onActivity={geometryImportActivity}
						attach={(before, asset) => {
							try {
								if (
									!edit((current) => {
										const attached = attachGeometryImport(
											invalidateEnergyReplay(current),
											before,
											asset,
										);
										return referenceDraft(current).model === KNOWN_PV_MODEL
											? roofReferenceInputs(attached)
											: attached;
									})
								)
									return false;
							} catch {
								return false;
							}
							onLayoutChange?.();
							setMode("roof");
							select(asset.geometry.roofs[0]!.id);
							return true;
						}}
						currentAssetIds={Object.values(
							readGeometryImports(inputs.geometry_imports).selected,
						)}
						confirmedAssetIds={Object.values(
							readGeometryImports(
								geometryImport.confirmedInputs.geometry_imports,
							).selected,
						)}
						recoveryScopes={geometryImport.recoveryScopes}
						recoveryChecking={geometryImport.recoveryChecking}
					/>
				</div>
			)}
			{wiring}
			{!editingLayout && continueToEnergy}
		</section>
	);
}
