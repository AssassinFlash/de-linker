import { useState, useCallback } from "react";
import { __ } from "../i18n.ts";
import type { StandardProfileCommand } from "../domain/profiles.ts";
import { ScenarioNumber } from "./energy/ScenarioNumber.tsx";

export interface TypicalProfile {
	annual: number | null;
	year: number | null;
	pattern: string;
	standardZone: string;
}
export type TypicalInput = Pick<
	StandardProfileCommand,
	"edition" | "profile" | "year" | "annual_kwh" | "timezone"
>;

export function TypicalProfileForm({
	source,
	locale,
	busy,
	onChange,
	onImport,
	onCancel,
}: {
	source: TypicalProfile;
	locale: string;
	busy: boolean;
	onChange: (source: TypicalProfile) => void;
	onImport: (input: TypicalInput) => void;
	onCancel: () => void;
}) {
	const { annual, year, pattern, standardZone } = source;
	const [invalidStandard, setInvalidStandard] = useState<ReadonlySet<string>>(
		new Set(),
	);
	const reportStandard = useCallback(
		(field: string, valid: boolean) =>
			setInvalidStandard((previous) => {
				const next = new Set(previous);
				if (valid) next.delete(field);
				else next.add(field);
				return next;
			}),
		[],
	);

	const input: TypicalInput | null =
		annual !== null &&
		annual > 0 &&
		year !== null &&
		standardZone.trim() !== "" &&
		invalidStandard.size === 0
			? {
					edition: pattern.endsWith("25") ? 2025 : 1999,
					profile: pattern,
					year,
					annual_kwh: annual,
					timezone: standardZone.trim(),
				}
			: null;
	return (
		<fieldset disabled={busy} className="sc-brief-fields">
			<h3>{__("Annual consumption and daily pattern", "linker-tools")}</h3>
			<p>
				{__(
					"BDEW/VDEW standard profiles use a German calendar. For other European sites, use them as an explicit template or import local meter data. The preview shows the actual annual total and time zone.",
					"linker-tools",
				)}
			</p>
			<div className="grid gap-5 md:grid-cols-2">
				<ScenarioNumber
					field="annual"
					label={__("Annual consumption", "linker-tools")}
					value={annual}
					unit="kWh"
					locale={locale}
					onChange={(annual) => onChange({ ...source, annual })}
					report={reportStandard}
				/>
				<ScenarioNumber
					field="year"
					label={__("Profile year", "linker-tools")}
					value={year}
					unit=""
					locale={locale}
					min={2000}
					max={2100}
					integer
					onChange={(year) => onChange({ ...source, year })}
					report={reportStandard}
				/>
				<label className="sc-field">
					<span>{__("Typical usage pattern", "linker-tools")}</span>
					<select
						value={pattern}
						onChange={(e) =>
							onChange({ ...source, pattern: e.currentTarget.value })
						}
					>
						<option value="H0">{__("Household · H0", "linker-tools")}</option>
						<option value="G0">
							{__("General business · G0", "linker-tools")}
						</option>
						<option value="G1">
							{__("Business on weekdays · G1", "linker-tools")}
						</option>
						<option value="G2">
							{__("Evening business · G2", "linker-tools")}
						</option>
						<option value="G3">
							{__("Continuous operation · G3", "linker-tools")}
						</option>
						<option value="G4">{__("Retail · G4", "linker-tools")}</option>
						<option value="G5">{__("Bakery · G5", "linker-tools")}</option>
						<option value="G6">
							{__("Weekend business · G6", "linker-tools")}
						</option>
						<option value="H25">
							{__("Household · H25 (2025)", "linker-tools")}
						</option>
						<option value="G25">
							{__("Business · G25 (2025)", "linker-tools")}
						</option>
						<option value="L25">
							{__("Agriculture · L25 (2025)", "linker-tools")}
						</option>
					</select>
				</label>
				<label className="sc-field">
					<span>{__("Time zone", "linker-tools")}</span>
					<input
						value={standardZone}
						onChange={(e) =>
							onChange({ ...source, standardZone: e.currentTarget.value })
						}
						placeholder="Europe/Berlin"
					/>
				</label>
			</div>
			<div className="sc-actions">
				<button
					type="button"
					className="sc-button sc-primary"
					disabled={!input}
					onClick={() => {
						if (input) onImport(input);
					}}
				>
					{__("Create and review load profile", "linker-tools")}
				</button>
				<button type="button" className="sc-text-button" onClick={onCancel}>
					{__("Cancel", "linker-tools")}
				</button>
			</div>
		</fieldset>
	);
}
