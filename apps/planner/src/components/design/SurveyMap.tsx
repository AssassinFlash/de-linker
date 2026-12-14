import { useState } from "react";
import type { SiteOutline, SurveyPlane } from "../../domain/siteOutline.ts";
import { mapDrawingVertices } from "../../domain/mapDrawingDraft.ts";
import { mapPolygon, readMapPolygon } from "../../domain/mapDrawingGeometry.ts";
import { __, sprintf } from "../../i18n.ts";
import { Notice } from "../Notice.tsx";
import { LazyMapViewport } from "./LazyMapViewport.tsx";
import { MapRoofProperties } from "./MapRoofProperties.tsx";
import { MapRingProperties } from "./MapRingProperties.tsx";
import { MapRingSelector } from "./MapRingSelector.tsx";
import { MapFeatureSelector } from "./MapFeatureSelector.tsx";
import { MapFeatureProperties } from "./MapFeatureProperties.tsx";
import { mapDrawingName, mapFeatureContext } from "./mapDrawingLabels.ts";

import { OutlineAdoption } from "./OutlineAdoption.tsx";
import { useSurveyDrawing } from "./useSurveyDrawing.ts";
export function SurveyMap(props: Parameters<typeof useSurveyDrawing>[0]) {
	const {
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
	} = useSurveyDrawing(props);
	const outline =
		!drawing &&
		!active &&
		!mapProps.disabled &&
		!mapProps.viewOnly &&
		!journal.storageFailed
			? mapProps.siteOutline
			: null;
	const [choice, setChoice] = useState<{
		outline: SiteOutline;
		plane: SurveyPlane | null;
	} | null>(null);
	const selectedPlane =
		choice && choice.outline === outline
			? choice.plane
			: (outline?.planes.find(
					(plane) => plane.id === outline.preferredPlaneId,
				) ?? null);
	return (
		<div className="sc-map-workspace">
			<section
				ref={result}
				tabIndex={-1}
				className="sc-map-drawing sc-focus-target"
				aria-label={__("Map drawing", "linker-tools")}
			>
				<div className="sc-actions">
					<h3>
						{drawing?.schema_version === 2
							? __("Edit an existing boundary", "linker-tools")
							: drawing?.schema_version === 3
								? __("Draw a roof feature", "linker-tools")
								: drawing
									? __("Draw a roof face", "linker-tools")
									: __("Map drawing", "linker-tools")}
					</h3>
					{!active && !drawing && (
						<button
							className="sc-button sc-primary"
							type="button"
							disabled={!canStartDrawing}
							onClick={() => begin({ kind: "new_roof" })}
						>
							{__("Start roof drawing", "linker-tools")}
						</button>
					)}
				</div>
				{drawing?.schema_version === 3 && (
					<p className="sc-field-help">{mapFeatureContext(drawing)}</p>
				)}
				<p className="sc-field-help">
					{drawing?.schema_version === 3
						? __(
								"The outline lies in the selected roof plane. Check the source details and feature properties before adding it to the project draft.",
								"linker-tools",
							)
						: drawing?.schema_version === 2
							? __(
									"The roof plane stays fixed while you edit this boundary. Applied changes appear in this project's map, plan and 3D views.",
									"linker-tools",
								)
							: __("Draw one roof face at a time.", "linker-tools")}
				</p>
				{outline && (
					<OutlineAdoption
						outline={outline}
						selectedPlane={selectedPlane}
						choosePlane={(plane) => setChoice({ outline, plane })}
						{...{
							geometry,
							client,
							session,
							locale,
							projectId,
							commit,
							busy: busy || journal.checking,
							setBusy,
							recheck,
							mapProps,
							flight,
							mounted,
							current,
							setCompletedApplications,
						}}
					/>
				)}
				{!drawing && geometry.roofs.length > 0 && (
					<details
						className="sc-map-edit-tools"
						open={Boolean(mapProps.selected)}
					>
						<summary>
							{__("Edit boundaries and roof features", "linker-tools")}
						</summary>
						<MapRingSelector
							geometry={geometry}
							selected={mapProps.selected}
							disabled={!canStartDrawing || !geographicReady}
							begin={(target) => begin({ kind: "edit_ring", target })}
						/>
						<MapFeatureSelector
							geometry={geometry}
							selected={mapProps.selected}
							disabled={!canStartDrawing || !geographicReady}
							begin={(target) => begin({ kind: "new_feature", target })}
						/>
					</details>
				)}
				{!drawing && unchanged && (
					<p className="sc-drawing-status" role="status">
						{__(
							"The boundary is unchanged. No project change was made.",
							"linker-tools",
						)}
					</p>
				)}
				{journal.checking && (
					<p role="status">{__("Checking saved drawings…", "linker-tools")}</p>
				)}
				{journal.storageFailed && (
					<Notice error>
						<p>
							{drawing
								? __(
										"The browser recovery copy could not be updated. The drawing remains open in this tab. Retrying keeps a different version saved by another tab.",
										"linker-tools",
									)
								: __(
										"Saved drawings could not be read from this browser. Retry to check for an unfinished drawing.",
										"linker-tools",
									)}
						</p>
						{drawing && (
							<div className="sc-actions">
								<button
									className="sc-button"
									type="button"
									disabled={journal.writing || busy}
									onClick={() => void journal.retry()}
								>
									{__("Retry local save", "linker-tools")}
								</button>
								<button
									className="sc-button"
									type="button"
									disabled={journal.writing || busy}
									onClick={journal.fork}
								>
									{__("Save as separate drawing", "linker-tools")}
								</button>
							</div>
						)}
						{!drawing && (
							<button
								type="button"
								className="sc-button"
								disabled={journal.checking}
								onClick={journal.reload}
							>
								{__("Retry reading saved drawings", "linker-tools")}
							</button>
						)}
					</Notice>
				)}
				{!active && !drawing && journal.records.length > 0 && (
					<ul className="sc-drawing-recoveries">
						{journal.records.map((record) => (
							<li key={record.scope + record.drawing.key}>
								<span>
									{mapDrawingName(record.drawing)}
									<small>
										{sprintf(
											__("Recorded corners: %d", "linker-tools"),
											record.drawing.vertices.length,
										)}
									</small>
								</span>
								<button
									type="button"
									className="sc-button"
									disabled={mapProps.disabled || journal.checking}
									onClick={() => begin({ kind: "restore", record })}
								>
									{__("Open saved drawing", "linker-tools")}
								</button>
							</li>
						))}
					</ul>
				)}
				{drawing && (
					<>
						<p className="sc-drawing-status" role="status">
							{drawingStatus()}
						</p>
						{stale && !protectedResult && (
							<Notice error>
								{__(
									"The project geometry has changed since this drawing began. The original drawing is retained; it cannot be applied to this changed geometry.",
									"linker-tools",
								)}
							</Notice>
						)}
						{active && !stale && drawing.phase === "collecting" && (
							<>
								<p>
									{__(
										"Each map click records one corner. Panning and zooming keep the recorded points. At least three corners are needed before closing the outline.",
										"linker-tools",
									)}
								</p>
								<div className="sc-actions">
									<button
										type="button"
										className="sc-button sc-primary"
										disabled={drawing.vertices.length < 3 || busy}
										onClick={() => {
											try {
												readMapPolygon(mapPolygon(drawing.vertices));
												change({ ...drawing, phase: "staged" });
											} catch {
												inputFailure();
											}
										}}
									>
										{__("Close outline and review", "linker-tools")}
									</button>
									<button
										type="button"
										className="sc-button"
										disabled={!drawing.vertices.length || busy}
										onClick={() =>
											change(
												mapDrawingVertices(
													drawing,
													drawing.vertices.slice(0, -1),
												),
											)
										}
									>
										{__("Remove last corner", "linker-tools")}
									</button>
								</div>
							</>
						)}

						<div className="sc-actions">
							{active && drawing.phase === "staged" && !stale && (
								<a
									className="sc-button"
									href={
										drawing.schema_version === 1
											? "#sc-map-roof-properties"
											: drawing.schema_version === 3
												? "#sc-map-feature-properties"
												: "#sc-map-ring-properties"
									}
								>
									{drawing.schema_version === 1
										? __("Roof properties", "linker-tools")
										: drawing.schema_version === 3
											? __("Feature properties", "linker-tools")
											: __("Boundary properties", "linker-tools")}
								</a>
							)}
							{active ? (
								<button
									type="button"
									className="sc-button"
									disabled={busy || journal.writing}
									onClick={() => void journal.pause()}
								>
									{__("Pause drawing", "linker-tools")}
								</button>
							) : (
								!protectedResult && (
									<button
										type="button"
										className="sc-button"
										disabled={busy || stale || mapProps.disabled}
										onClick={journal.resume}
									>
										{__("Resume drawing", "linker-tools")}
									</button>
								)
							)}
							<button
								type="button"
								className="sc-text-button"
								disabled={busy || journal.writing}
								onClick={() =>
									protectedResult ? journal.hide() : void journal.discard()
								}
							>
								{protectedResult
									? __("Close drawing preview", "linker-tools")
									: __("Discard drawing", "linker-tools")}
							</button>
						</div>
					</>
				)}
				{error &&
					!(active && drawing && drawing.phase === "staged" && !stale) && (
						<Notice error>{error}</Notice>
					)}
			</section>
			<LazyMapViewport
				{...mapProps}
				focusedPlane={selectedPlane}
				document={previewGeometry ?? geometry}
				interaction={interaction}
				onAerialReady={setReadyAerial}
			/>
			{active &&
				drawing &&
				drawing.phase === "staged" &&
				!stale &&
				(drawing.schema_version === 1 ? (
					<MapRoofProperties
						drawing={drawing}
						sourceProvided={Boolean(
							mapProps.imagery &&
							drawing.fields.source === mapProps.imagery.credit &&
							drawing.fields.rights ===
								`${mapProps.imagery.licence} (${mapProps.imagery.licence_url})`,
						)}
						locale={locale}
						busy={busy}
						invalidField={invalidField}
						error={error}
						field={field}
						submit={() => void apply()}
						continueDrawing={() =>
							change({
								...drawing,
								phase: "collecting",
								prepared_geometry: null,
							})
						}
					/>
				) : drawing.schema_version === 3 ? (
					<MapFeatureProperties
						drawing={drawing}
						locale={locale}
						busy={busy}
						invalidField={invalidField}
						error={error}
						field={featureField}
						submit={() => void apply()}
						continueDrawing={() =>
							change({
								...drawing,
								phase: "collecting",
								fields: { ...drawing.fields, source_confirmed: false },
								prepared_geometry: null,
							})
						}
					/>
				) : (
					<MapRingProperties
						drawing={drawing}
						locale={locale}
						busy={busy}
						invalidField={invalidField}
						error={error}
						confirm={(confirmed) =>
							change({
								...drawing,
								source_confirmed: confirmed,
								prepared_geometry: null,
							})
						}
						submit={() => void apply()}
					/>
				))}
		</div>
	);
}
