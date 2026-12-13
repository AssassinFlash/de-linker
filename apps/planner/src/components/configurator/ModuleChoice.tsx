import {
	emptyPanelFields,
	panelFields,
	panelLabel,
} from "../../domain/panelParameters.ts";
import { PanelMeasurementFields } from "../PanelMeasurementFields.tsx";
import { __ } from "../../i18n.ts";

import { solarId as id } from "./solarSetup.ts";
import type { RoofState } from "./useRoofState.ts";
import type { RoofCommands } from "./roofCommands.ts";
export function ModuleChoice({
	state,
	commands,
}: {
	state: RoofState;
	commands: RoofCommands;
}) {
	const { geometry, config } = state.setup;
	const {
		module,
		savedPanel,
		editingPanel,
		setEditingPanel,
		measurements,
		setMeasurements,
		setNewPanelId,
		setModuleId,
	} = state.panels;
	const { applyPanelChanges } = commands;
	return (
		<>
			{geometry.module_specs.length > 0 && (
				<label className="sc-field">
					<span>{__("Panel dimensions for this layout", "linker-tools")}</span>
					<select
						value={savedPanel?.id ?? ""}
						onChange={(e) => {
							setModuleId(e.currentTarget.value);
							setEditingPanel(false);
							setMeasurements(emptyPanelFields());
							setNewPanelId(id());
						}}
					>
						{geometry.module_specs.map((spec) => (
							<option key={spec.id} value={spec.id}>
								{panelLabel(spec, config.locale)}
							</option>
						))}
						<option value="">
							{__("Enter different panel dimensions", "linker-tools")}
						</option>
					</select>
				</label>
			)}
			{savedPanel?.source.note ===
				"declared_reference — Parameters retained from an earlier design." && (
				<p className="sc-muted">
					{__(
						"These measurements come from the earlier layout. Check them against your panel data sheet.",
						"linker-tools",
					)}
				</p>
			)}
			{savedPanel && !editingPanel && (
				<button
					type="button"
					className="sc-button"
					onClick={() => {
						setMeasurements(panelFields(savedPanel));
						setEditingPanel(true);
					}}
				>
					{__("Edit panel parameters", "linker-tools")}
				</button>
			)}
			{(!savedPanel || editingPanel) && (
				<PanelMeasurementFields
					locale={config.locale}
					fields={measurements}
					change={setMeasurements}
				/>
			)}
			{editingPanel && savedPanel && (
				<div className="sc-actions">
					<button
						type="button"
						className="sc-button"
						disabled={!module}
						onClick={applyPanelChanges}
					>
						{__("Apply panel parameters", "linker-tools")}
					</button>
					<button
						type="button"
						className="sc-button"
						onClick={() => setEditingPanel(false)}
					>
						{__("Cancel", "linker-tools")}
					</button>
				</div>
			)}
		</>
	);
}
