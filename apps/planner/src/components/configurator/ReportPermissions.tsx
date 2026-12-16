import { useState } from "react";
import { readObject } from "../../data/readProtocol.ts";
import { activePvGeometry } from "../../domain/solarSetup.ts";
import { applyGeometryCommand } from "../../domain/geometryCommands.ts";
import { invalidateEnergyReplay } from "../../domain/energyScenario.ts";
import {
	sourceAccess,
	sourceEdit,
	type ExportRight,
} from "../../domain/roofExport.ts";
import { __ } from "../../i18n.ts";
import type { ProjectPage } from "./projectPage.ts";
import type { ChangeProject, Navigate } from "./workbench.ts";
import { RoofSources, SourceReminder } from "./RoofSources.tsx";

export function ReportPermissions({
	page,
	edit,
	navigate,
}: {
	page: ProjectPage;
	edit: ChangeProject;
	navigate: Navigate;
}) {
	const { draft, editor, blocked, results } = page;
	const inputs = draft.history.current;
	const { geometry } = activePvGeometry(inputs.geometry);
	const [choices, setChoices] = useState(new Map<string, ExportRight>());
	const disabled = blocked || results.modelsUnavailable;
	const sources = sourceAccess(inputs, geometry);
	const permitted = sources.every(
		({ source, locked }) =>
			(locked
				? source.permissions.export
				: (choices.get(source.id) ?? source.permissions.export)) ===
			"permitted",
	);
	function save() {
		if (disabled || !permitted) return;
		const edits = sources.flatMap(({ source, locked }) => {
			const choice = choices.get(source.id);
			return !locked && choice && choice !== source.permissions.export
				? [sourceEdit(source, choice)]
				: [];
		});
		if (!edits.length) return;
		try {
			const applied = edit((current) => ({
				...invalidateEnergyReplay(current),
				geometry: readObject(
					applyGeometryCommand(activePvGeometry(current.geometry).geometry, {
						type: "group",
						before: geometry,
						edits,
					}),
				),
			}));
			if (!applied) return;
			editor.setError(null);
			editor.operations.clearError();
			navigate("system");
		} catch (error) {
			editor.setError(error);
		}
	}
	return (
		<section className="sc-card sc-product-filter sc-source-review">
			<h2>{__("Review source permissions", "linker-tools")}</h2>
			<SourceReminder />
			<RoofSources
				sources={sources}
				locale={editor.config.locale}
				disabled={disabled}
				choices={choices}
				change={(source, choice) =>
					setChoices((previous) => new Map(previous).set(source.id, choice))
				}
			/>
			<p>
				{__(
					"After saving, choose your configuration again to update the report for this layout.",
					"linker-tools",
				)}
			</p>
			<div className="sc-actions">
				<button
					type="button"
					className="sc-button sc-primary"
					disabled={disabled || !permitted || !choices.size}
					onClick={save}
				>
					{__("Save and compare again", "linker-tools")}
				</button>
				<button
					type="button"
					className="sc-button"
					disabled={disabled}
					onClick={() => navigate("solar")}
				>
					{__("Back to roof layout", "linker-tools")}
				</button>
			</div>
			{editor.config.inquiryUrl && (
				<p>
					<a
						href={editor.config.inquiryUrl}
						target="_blank"
						rel="noopener noreferrer"
					>
						{__("Open an inquiry without this roof layout", "linker-tools")}
					</a>
				</p>
			)}
		</section>
	);
}
