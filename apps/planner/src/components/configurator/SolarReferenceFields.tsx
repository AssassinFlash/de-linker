import type { ReactNode } from "react";
import {
	REFERENCE_DATABASES,
	REFERENCE_TECHNOLOGIES,
	type PvgisReferenceDraft,
} from "../../domain/pvgisReference.ts";
import { __ } from "../../i18n.ts";

export function SolarReferenceFields({
	reference,
	referenceChange,
	disabled,
	children,
}: {
	reference: PvgisReferenceDraft;
	referenceChange: (value: Partial<PvgisReferenceDraft>) => void;
	disabled: boolean;
	children: ReactNode;
}) {
	return (
		<details className="sc-card sc-product-filter">
			<summary>{__("Solar generation estimate", "linker-tools")}</summary>
			<fieldset disabled={disabled}>
				<p className="sc-muted">
					{__(
						"Compare systems uses JRC PVGIS to estimate AC generation from the location, array details and settings below. Energy comparisons use the period covered by both the solar and energy use profiles.",
						"linker-tools",
					)}
				</p>
				<div className="sc-fields">
					{children}
					<label className="sc-field">
						<span>{__("Calendar year", "linker-tools")}</span>
						<input
							type="number"
							min="1"
							max="9998"
							step="1"
							value={reference.year ?? ""}
							onChange={(e) =>
								referenceChange({
									year:
										e.currentTarget.validity.valid && e.currentTarget.value
											? e.currentTarget.valueAsNumber
											: null,
								})
							}
						/>
					</label>
					<label className="sc-field">
						<span>{__("Radiation database", "linker-tools")}</span>
						<select
							value={reference.radiation_database ?? ""}
							onChange={(e) =>
								referenceChange({
									radiation_database: (e.currentTarget.value ||
										null) as PvgisReferenceDraft["radiation_database"],
								})
							}
						>
							<option value="">
								{__("Choose a radiation database", "linker-tools")}
							</option>
							{REFERENCE_DATABASES.map((database) => (
								<option key={database}>{database}</option>
							))}
						</select>
					</label>
					<label className="sc-field">
						<span>{__("PV reference technology", "linker-tools")}</span>
						<select
							value={reference.pv_technology ?? ""}
							onChange={(e) =>
								referenceChange({
									pv_technology: (e.currentTarget.value ||
										null) as PvgisReferenceDraft["pv_technology"],
								})
							}
						>
							<option value="">
								{__("Choose a reference technology", "linker-tools")}
							</option>
							{REFERENCE_TECHNOLOGIES.map((technology) => (
								<option key={technology}>{technology}</option>
							))}
						</select>
					</label>
					<label className="sc-field">
						<span>{__("Mounting place", "linker-tools")}</span>
						<select
							value={reference.mounting_place ?? ""}
							onChange={(e) =>
								referenceChange({
									mounting_place: (e.currentTarget.value ||
										null) as PvgisReferenceDraft["mounting_place"],
								})
							}
						>
							<option value="">
								{__("Choose the mounting place", "linker-tools")}
							</option>
							<option value="free">
								{__("Freestanding or ventilated", "linker-tools")}
							</option>
							<option value="building">
								{__("Building-integrated", "linker-tools")}
							</option>
						</select>
					</label>
					<label className="sc-field">
						<span>{__("System loss (%)", "linker-tools")}</span>
						<input
							type="number"
							step="any"
							min="0"
							max="100"
							value={reference.system_loss_percent ?? ""}
							onChange={(e) =>
								referenceChange({
									system_loss_percent:
										e.currentTarget.validity.valid && e.currentTarget.value
											? e.currentTarget.valueAsNumber
											: null,
								})
							}
						/>
					</label>
					<label className="sc-field">
						<span>{__("Terrain horizon", "linker-tools")}</span>
						<select
							value={
								reference.use_terrain_horizon === null
									? ""
									: String(reference.use_terrain_horizon)
							}
							onChange={(e) =>
								referenceChange({
									use_terrain_horizon: e.currentTarget.value
										? e.currentTarget.value === "true"
										: null,
								})
							}
						>
							<option value="">
								{__("Choose a horizon setting", "linker-tools")}
							</option>
							<option value="true">
								{__("Include PVGIS terrain horizon", "linker-tools")}
							</option>
							<option value="false">
								{__("Omit terrain horizon", "linker-tools")}
							</option>
						</select>
					</label>
					<label className="sc-field">
						<span>{__("Source of the model settings", "linker-tools")}</span>
						<input
							maxLength={4096}
							value={reference.source_note ?? ""}
							onChange={(e) =>
								referenceChange({ source_note: e.currentTarget.value })
							}
						/>
					</label>
				</div>
			</fieldset>
		</details>
	);
}
