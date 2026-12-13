import { useEffect, useRef, useState } from "react";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { JsonObject, Session } from "../../data/protocol.ts";
import { emptyBrief, readBrief } from "../../domain/brief.ts";
import {
	changeDemandEquipment,
	demandEquipment,
} from "../../domain/equipmentPlant.ts";
import {
	emptyScenario,
	readScenarioDraft,
} from "../../domain/energyScenario.ts";
import { NumberField } from "../NumberField.tsx";
import { __ } from "../../i18n.ts";
import { retainsUnverifiedInverter } from "../../domain/existingSystem.ts";
import {
	energyGoal,
	changeEnergyGoal,
	changePeakDemand,
	changeBackupDemand,
} from "../../domain/energyGoal.ts";
import { useDemandProfile } from "./useDemandProfile.ts";
import { LoadProfileForm } from "./LoadProfileForm.tsx";
import { ConsumptionReadings } from "./ConsumptionReadings.tsx";

/** Customer demand and real interval sources, all attached to the open project. */
export function EnergyDemand({
	active = true,
	projectId,
	inputs,
	locale,
	disabled,
	edit,
	compare,
	modelsUnavailable = false,
	coordinatesInvalid = false,
	client,
	session,
	recheck,
	onValidity,
}: {
	active?: boolean;
	projectId: string;
	inputs: JsonObject;
	locale: string;
	disabled: boolean;
	edit: (operation: (inputs: JsonObject) => JsonObject) => boolean;
	compare: () => void;
	modelsUnavailable?: boolean;
	coordinatesInvalid?: boolean;
	client: PlannerClient;
	session: Session;
	recheck: () => void;
	onValidity?: (valid: boolean) => void;
}) {
	const goal = energyGoal(inputs);
	const brief =
		inputs.brief === undefined ? emptyBrief() : readBrief(inputs.brief);
	const scenario =
		inputs.energy_scenario === undefined
			? emptyScenario()
			: readScenarioDraft(inputs.energy_scenario);
	const equipment = demandEquipment(inputs);
	const backup = inputs.backup_demand as
		{ load_kw: number | null; duration_hours: number | null } | undefined;
	const [invalid, setInvalid] = useState<ReadonlySet<string>>(new Set());
	useEffect(() => onValidity?.(invalid.size === 0), [invalid, onValidity]);
	const validityCallbacks = useRef(new Map<string, (valid: boolean) => void>());
	function report(field: string) {
		let callback = validityCallbacks.current.get(field);
		if (!callback) {
			callback = (valid: boolean) =>
				setInvalid((previous) => {
					if (previous.has(field) === !valid) return previous;
					const next = new Set(previous);
					if (valid) next.delete(field);
					else next.add(field);
					return next;
				});
			validityCallbacks.current.set(field, callback);
		}
		return callback;
	}
	const number = (
		field: string,
		label: string,
		unit: string,
		value: number | null,
		onChange: (value: number | null) => void,
	) => (
		<NumberField
			key={field}
			disabled={modelsUnavailable && field !== "annual"}
			label={label}
			unit={unit}
			value={value}
			locale={locale}
			onChange={onChange}
			onValidity={report(field)}
			min={0}
		/>
	);

	const profile = useDemandProfile({
		active,
		projectId,
		inputs,
		disabled,
		modelsUnavailable,
		edit,
		client,
		session,
		recheck,
	});
	const {
		pattern,
		setPattern,
		profileMethod,
		setProfileMethod,
		content,
		busy,
		error,
		profileHeading,
		pending,
		selected,
		preview,
		blocked,
		demandBlocked,
		run,
		importProfile,
	} = profile;
	function changeDemand(
		field: "load_kw" | "duration_hours",
		value: number | null,
	) {
		edit((current) => changeBackupDemand(current, field, value));
	}
	function changePeak(value: number | null) {
		edit((current) => changePeakDemand(current, value));
	}
	const backupReady =
		goal !== "backup" ||
		(backup?.load_kw !== null &&
			backup?.load_kw !== undefined &&
			backup.load_kw > 0 &&
			backup.duration_hours !== null &&
			backup.duration_hours > 0);
	const solarOnly = brief.system_scope === "pv_only";
	const retainsInverter = retainsUnverifiedInverter(inputs);
	const needsGridPhase = equipment.grid_phase === null && !retainsInverter;
	const needsPeakTarget =
		goal === "peak" &&
		Boolean(selected) &&
		!retainsInverter &&
		inputs.equipment_demand === undefined &&
		scenario.schedule.some((period) => period.import_cap_kw === null);
	const canCompare =
		!coordinatesInvalid &&
		Boolean(goal) &&
		(!solarOnly || goal !== "backup") &&
		!needsGridPhase &&
		!needsPeakTarget &&
		backupReady &&
		invalid.size === 0 &&
		!demandBlocked;
	return (
		<div className="sc-energy-demand" hidden={!active}>
			<header className="sc-section-head">
				<div>
					<h1>{__("What should the system do?", "linker-tools")}</h1>
					<p className="sc-muted">
						{__(
							"The purpose determines which information matters.",
							"linker-tools",
						)}
					</p>
				</div>
			</header>
			<fieldset disabled={blocked} className="sc-card">
				<div className="sc-fields">
					<label className="sc-field">
						<span>{__("Purpose", "linker-tools")}</span>
						<select
							value={goal}
							disabled={modelsUnavailable}
							onChange={(event) => {
								const next = event.currentTarget.value;
								if (next === "self" || next === "backup" || next === "peak") {
									setInvalid(
										(previous) =>
											new Set(
												[...previous].filter(
													(field) =>
														field !== "backup-load" &&
														field !== "backup-hours" &&
														field !== "peak",
												),
											),
									);
									edit((current) => changeEnergyGoal(current, next));
								}
							}}
						>
							<option value="">{__("Choose an option", "linker-tools")}</option>
							<option value="self">
								{__("Use more solar on site", "linker-tools")}
							</option>
							<option value="backup" disabled={solarOnly}>
								{__("Backup supply", "linker-tools")}
							</option>
							<option value="peak">
								{__("Reduce peak demand", "linker-tools")}
							</option>
						</select>
					</label>
					<label className="sc-field">
						<span>{__("Typical use", "linker-tools")}</span>
						<select
							name="load-pattern"
							value={profileMethod === "typical" ? pattern : ""}
							disabled={demandBlocked || pending.current !== null}
							onChange={(event) => {
								const value = event.currentTarget.value;
								setPattern(value);
								setProfileMethod(value ? "typical" : content ? "csv" : null);
							}}
						>
							<option value="">
								{__("Choose a template", "linker-tools")}
							</option>
							{[
								["H0", __("Household", "linker-tools")],
								["G0", __("General business", "linker-tools")],
								["G1", __("Business hours, weekdays", "linker-tools")],
								["G2", __("Evening business", "linker-tools")],
								["G3", __("Continuous operation", "linker-tools")],
								["G4", __("Retail", "linker-tools")],
								["G5", __("Bakery", "linker-tools")],
								["G6", __("Weekend business", "linker-tools")],
								["H25", __("Household (2025)", "linker-tools")],
								["G25", __("Business (2025)", "linker-tools")],
								["L25", __("Agriculture (2025)", "linker-tools")],
							].map(([value, text]) => (
								<option key={value} value={value}>
									{text} · {value}
								</option>
							))}
						</select>
					</label>
					{number(
						"annual",
						__("Annual electricity use", "linker-tools"),
						"kWh",
						brief.annual_load.kwh,
						(value) =>
							edit((current) => {
								const currentBrief =
									current.brief === undefined
										? emptyBrief()
										: readBrief(current.brief);
								return {
									...current,
									brief: {
										...currentBrief,
										annual_load: {
											...currentBrief.annual_load,
											kwh: value,
											basis: value === null ? null : "user_estimate",
										},
									},
								};
							}),
					)}
					<label className="sc-field">
						<span>{__("Grid connection", "linker-tools")}</span>
						<select
							value={String(equipment.grid_phase ?? "")}
							disabled={modelsUnavailable}
							onChange={(event) => {
								const value = event.currentTarget.value;
								edit((current) =>
									changeDemandEquipment(current, {
										grid_phase: value === "" ? null : value === "1" ? 1 : 3,
									}),
								);
							}}
						>
							<option value="">{__("Choose an option", "linker-tools")}</option>
							<option value="1">{__("Single phase", "linker-tools")}</option>
							<option value="3">{__("Three phase", "linker-tools")}</option>
						</select>
					</label>
					{goal === "peak" &&
						number(
							"peak",
							__("Target grid import limit", "linker-tools"),
							"kW",
							scenario.schedule[0]?.import_cap_kw ?? null,
							changePeak,
						)}
				</div>
				{goal === "backup" && (
					<>
						<p className="sc-muted">
							{__(
								"Backup sizing starts with the loads that must keep running.",
								"linker-tools",
							)}
						</p>
						<div className="sc-fields">
							{number(
								"backup-load",
								__("Backup load", "linker-tools"),
								"kW",
								backup?.load_kw ?? null,
								(value) => changeDemand("load_kw", value),
							)}
							{number(
								"backup-hours",
								__("Required duration", "linker-tools"),
								"h",
								backup?.duration_hours ?? null,
								(value) => changeDemand("duration_hours", value),
							)}
						</div>
						{backupReady && (
							<p>
								<strong>
									{new Intl.NumberFormat(locale).format(
										backup!.load_kw! * backup!.duration_hours!,
									)}{" "}
									kWh
								</strong>{" "}
								· {__("Load energy before system losses", "linker-tools")}
							</p>
						)}
					</>
				)}
			</fieldset>
			<section className="sc-card sc-demand-profile">
				<h2 ref={profileHeading}>
					{__("Electricity use over time", "linker-tools")}
				</h2>

				{preview && (
					<ConsumptionReadings
						preview={preview}
						locale={locale}
						showPeak={goal === "peak"}
						target={scenario.schedule[0]?.import_cap_kw}
					/>
				)}
				<LoadProfileForm
					profile={profile}
					brief={brief}
					client={client}
					session={session}
					inputs={inputs}
					projectId={projectId}
					invalid={invalid}
					number={number}
				/>
				{busy && (
					<p role="status">{__("Loading consumption data…", "linker-tools")}</p>
				)}
				{error && <p role="alert">{error}</p>}
				{pending.current && error && (
					<button
						type="button"
						className="sc-button"
						disabled={demandBlocked}
						onClick={() => void run(() => importProfile())}
					>
						{__("Retry profile import", "linker-tools")}
					</button>
				)}
			</section>
			{!solarOnly && (
				<details className="sc-card sc-demand-requirements">
					<summary>
						{__("Required power and capacity already known?", "linker-tools")}
					</summary>
					<p className="sc-muted">
						{__(
							"These optional values set minimum requirements for equipment comparison. Leave unknown values blank.",
							"linker-tools",
						)}
					</p>
					<fieldset disabled={demandBlocked} className="sc-fields">
						{number(
							"power",
							__("Continuous discharge power", "linker-tools"),
							"kW",
							equipment.required_discharge_ac_kw as number | null,
							(value) =>
								edit((current) =>
									changeDemandEquipment(current, {
										required_discharge_ac_kw: value,
									}),
								),
						)}
						{number(
							"capacity",
							__("Usable storage capacity", "linker-tools"),
							"kWh",
							equipment.required_usable_kwh as number | null,
							(value) =>
								edit((current) =>
									changeDemandEquipment(current, {
										required_usable_kwh: value,
									}),
								),
						)}
					</fieldset>
				</details>
			)}
			<footer className="sc-footer">
				{coordinatesInvalid && (
					<p className="sc-muted">
						{__("Check the project coordinates.", "linker-tools")}
					</p>
				)}
				{goal && needsGridPhase && (
					<p className="sc-muted">
						{__(
							"Choose a single-phase or three-phase grid connection.",
							"linker-tools",
						)}
					</p>
				)}
				{needsPeakTarget && (
					<p className="sc-muted">
						{__(
							"Enter a grid import target to compare peak demand.",
							"linker-tools",
						)}
					</p>
				)}
				{canCompare && goal !== "backup" && !selected && (
					<p className="sc-muted">
						{__(
							"You can compare equipment now. Add a load profile to compare energy use over time.",
							"linker-tools",
						)}
					</p>
				)}
				<div className="sc-actions">
					<button
						type="button"
						className="sc-button sc-primary"
						disabled={!canCompare}
						onClick={compare}
					>
						{__("Compare systems", "linker-tools")}
					</button>
				</div>
			</footer>
		</div>
	);
}

export {
	energyGoal,
	changeEnergyGoal,
	changeBackupDemand,
	changePeakDemand,
} from "../../domain/energyGoal.ts";
