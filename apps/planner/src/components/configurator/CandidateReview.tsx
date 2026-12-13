import { CountryRuleResult } from "../equipment/CountryRuleResult.tsx";
import { useState } from "react";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { JsonObject } from "../../data/protocol.ts";
import type { EquipmentCandidate } from "../../data/equipmentSearch.ts";
import { readObject } from "../../data/readProtocol.ts";
import { sameJson } from "../../domain/draft.ts";
import {
	equipmentCheckLabel,
	equipmentReason,
	equipmentStatus,
} from "../equipment/equipmentLabels.ts";
import { AssessmentSources } from "../equipment/AssessmentSources.tsx";
import { Icon } from "../Icon.tsx";
import { __ } from "../../i18n.ts";
import { systems, productName } from "./candidatePresentation.ts";
import { CandidateMaterials } from "./CandidateMaterials.tsx";
import type { useCandidateAssessment } from "./useCandidateAssessment.ts";
import type { ReactNode } from "react";

const adjustmentFields = [
	"inverter_product_id",
	"battery_product_id",
	"modules_per_stack",
	"parallel_stacks",
] as const;

type AdjustmentField = (typeof adjustmentFields)[number];

function adjustmentOptions(
	candidates: EquipmentCandidate[],
	current: EquipmentCandidate,
	unitIndex: number,
	field: AdjustmentField,
) {
	const units = systems(current);
	const unit = units[unitIndex]!;
	const options = new Map([[String(unit.selection[field] ?? ""), current]]);
	const fixed =
		field === "inverter_product_id"
			? []
			: field === "battery_product_id"
				? (["inverter_product_id"] as const)
				: adjustmentFields.filter((key) => key !== field);
	for (const candidate of candidates) {
		const alternatives = systems(candidate);
		if (alternatives.length !== units.length) continue;
		const sameOtherUnits = alternatives.every(
			(alternative, index) =>
				alternative.id === units[index]!.id &&
				(index === unitIndex ||
					sameJson(alternative.selection, units[index]!.selection)),
		);
		if (!sameOtherUnits) continue;
		const alternative = alternatives[unitIndex]!.selection;
		if (!fixed.every((key) => alternative[key] === unit.selection[key]))
			continue;
		const value = String(alternative[field] ?? "");
		if (!options.has(value)) options.set(value, candidate);
	}
	return options;
}

function readCountryReview(assessment: JsonObject): JsonObject | undefined {
	const units = Array.isArray(assessment.systems) ? assessment.systems : [];
	const first = units.length
		? readObject(readObject(units[0]).assessment)
		: assessment;
	const country = first.country_assessment;
	if (!country) return undefined;
	const review = readObject(country).rule_review;
	return review ? readObject(review) : undefined;
}

/** One configuration, including per-unit adjustments, product evidence and country checks. */
export function CandidateReview({
	candidate,
	solarOnly,
	client,
	scope,
	locale,
	disabled,
	selectedId,
	onEditEquipment,
	onReview,
	bounded,
	products,
	selecting,
	selectionError,
	ranked,
	detail,
	format,
	title,
	measure,
	bounds,
	select,
}: {
	candidate: EquipmentCandidate;
	solarOnly: boolean;
	client: PlannerClient;
	scope: string;
	locale: string;
	disabled: boolean;
	selectedId: string | null;
	onEditEquipment: (() => void) | undefined;
	onReview: (() => void) | undefined;
	bounded: boolean;
	products: ReadonlyMap<number, JsonObject>;
	selecting: boolean;
	selectionError: boolean;
	ranked: EquipmentCandidate[];
	detail: ReturnType<typeof useCandidateAssessment>;
	format: (value: number) => string;
	title: (item: EquipmentCandidate) => string;
	measure: (value: unknown, unit: string) => string;
	bounds: (item: EquipmentCandidate) => ReactNode;
	select: (item: EquipmentCandidate) => Promise<void>;
}) {
	const assessment = detail.data;
	const [showSources, setShowSources] = useState(false);
	const countryReview = assessment && readCountryReview(assessment);
	const checks = (part: JsonObject, key: string) =>
		(part.checks as JsonObject[]).map((check, index) => {
			const documents = [
				...((check.documents ?? []) as JsonObject[]),
				...((check.facts ?? []) as JsonObject[]).flatMap((fact) =>
					fact.source ? [readObject(fact.source)] : [],
				),
			];
			const plantBackup = check.id === "plant:backup_runtime";
			const actual = plantBackup ? readObject(check.actual) : {};
			const required = plantBackup ? readObject(check.required) : {};
			const backupRows = plantBackup
				? ([
						[__("Backup load", "linker-tools"), required.load_kw, "kW"],
						[
							__("Required duration", "linker-tools"),
							required.duration_hours,
							"h",
						],
						[
							__("Backup load energy before losses", "linker-tools"),
							required.ac_load_energy_kwh,
							"kWh",
						],
						[
							__("Backup power upper bound", "linker-tools"),
							actual.discharge_upper_bound_kw,
							"kW",
						],
						[
							__("Usable battery capacity", "linker-tools"),
							actual.usable_energy_kwh,
							"kWh",
						],
					] as const)
				: [];
			return (
				<li key={`${key}-${index}`}>
					<strong>
						{plantBackup
							? __("Whole-site backup", "linker-tools")
							: equipmentCheckLabel(String(check.semantic_id ?? check.id))}
					</strong>
					{(check.semantic_id ?? check.id) === "pv_dc_input" &&
						typeof check.required === "number" && (
							<span>{measure(check.required, "kWp")}</span>
						)}
					<span className="sc-check-status" data-status={String(check.status)}>
						{equipmentStatus(String(check.status))}
					</span>
					{plantBackup ? (
						<>
							<dl className="sc-fields">
								{backupRows.map(([label, value, unit]) =>
									typeof value === "number" ? (
										<div key={label}>
											<dt>{label}</dt>
											<dd>
												{format(value)} {unit}
											</dd>
										</div>
									) : null,
								)}
							</dl>
							{check.status === "unresolved" && (
								<p>
									{__(
										"Confirm shared backup transfer, starting charge and discharge losses.",
										"linker-tools",
									)}
								</p>
							)}
						</>
					) : (
						<p>{equipmentReason(String(check.reason))}</p>
					)}
					{documents.some((source) => source.kind === "user_declared") && (
						<p>
							{__("Panel parameters entered for this project", "linker-tools")}
						</p>
					)}
				</li>
			);
		});

	return (
		<section className="sc-card sc-system-overview">
			<header className="sc-section-head">
				<div>
					<h2>
						{candidate.id === selectedId
							? __("Selected equipment", "linker-tools")
							: __("Equipment preview", "linker-tools")}
					</h2>
					<p>{title(candidate)}</p>
				</div>
				<p>{equipmentStatus(candidate.status)}</p>
				{candidate.id === selectedId && onReview && (
					<button
						type="button"
						className="sc-button sc-primary"
						disabled={disabled || selecting}
						onClick={onReview}
					>
						{__("Review the proposal", "linker-tools")}
					</button>
				)}
			</header>
			<div role="group" aria-label={__("System layout", "linker-tools")}>
				{systems(candidate).map(({ id, name, selection }) => (
					<div key={id}>
						{name && <h3>{name}</h3>}
						<dl className="sc-system-diagram">
							{typeof selection.pv_dc_kw === "number" &&
								selection.pv_dc_kw > 0 && (
									<div className="sc-system-node">
										<dt>
											<Icon name="solar" />
											{__("Solar capacity", "linker-tools")}
										</dt>
										<dd>{measure(selection.pv_dc_kw, "kWp")}</dd>
									</div>
								)}
							<div className="sc-system-node">
								<dt>
									<Icon name="system" />
									{__("Inverter model", "linker-tools")}
								</dt>
								<dd>
									{productName(products.get(selection.inverter_product_id))}
								</dd>
							</div>
							{!solarOnly && selection.battery_product_id && (
								<div className="sc-system-node">
									<dt>
										<Icon name="energy" />
										{__("Battery model", "linker-tools")}
									</dt>
									<dd>
										{productName(products.get(selection.battery_product_id))}
									</dd>
								</div>
							)}
						</dl>
					</div>
				))}
			</div>
			<div className="sc-system-adjustment">
				<h3>{__("Adjust configuration", "linker-tools")}</h3>
				{systems(candidate).map(({ id, name, selection }, index) => (
					<div className="sc-fields" key={id}>
						{adjustmentFields.map((field) => {
							if (solarOnly && field !== "inverter_product_id") return null;
							const labels = {
								inverter_product_id: __("Inverter model", "linker-tools"),
								battery_product_id: __("Battery model", "linker-tools"),
								modules_per_stack: __(
									"Battery modules per stack",
									"linker-tools",
								),
								parallel_stacks: __("Battery stacks", "linker-tools"),
							};
							const options = adjustmentOptions(
								ranked,
								candidate,
								index,
								field,
							);
							const model =
								field === "inverter_product_id" ||
								field === "battery_product_id";
							return (
								<label className="sc-field" key={field}>
									<span>
										{name ? `${name} · ${labels[field]}` : labels[field]}
									</span>
									<select
										value={String(selection[field] ?? "")}
										disabled={disabled || selecting || options.size === 1}
										onChange={(event) => {
											const option = options.get(event.currentTarget.value);
											if (option) void select(option);
										}}
									>
										{[...options.keys()].map((value) => (
											<option key={value} value={value}>
												{value === ""
													? "—"
													: model
														? productName(products.get(Number(value)))
														: format(Number(value))}
											</option>
										))}
									</select>
								</label>
							);
						})}
					</div>
				))}
				{onEditEquipment && (
					<div className="sc-actions">
						<button
							type="button"
							className="sc-button"
							disabled={disabled || selecting}
							onClick={onEditEquipment}
						>
							{__("Edit equipment and system count", "linker-tools")}
						</button>
					</div>
				)}
			</div>

			{detail.isPending && (
				<p role="status" className="sc-muted">
					{__("Loading equipment and evidence…", "linker-tools")}
				</p>
			)}
			{detail.error && (
				<div role="alert">
					<p>
						{__("The equipment details could not be loaded.", "linker-tools")}
					</p>
					<button
						type="button"
						className="sc-button"
						onClick={() => void detail.refetch()}
					>
						{__("Try again", "linker-tools")}
					</button>
				</div>
			)}
			{assessment && (
				<>
					<h3>{__("Bill of materials", "linker-tools")}</h3>
					<div className="sc-system-equipment">
						<CandidateMaterials
							client={client}
							scope={scope}
							candidate={candidate}
							assessment={assessment}
							locale={locale}
						/>
					</div>
					<details
						className="sc-selection-evidence"
						onToggle={(event) => setShowSources(event.currentTarget.open)}
					>
						<summary>
							{__("Selection basis and documents", "linker-tools")}
						</summary>
						<p>{equipmentStatus(String(assessment.overall_status))}</p>
						{bounds(candidate)}
						{typeof candidate.demand?.reason === "string" && !bounded && (
							<p>{equipmentReason(candidate.demand.reason)}</p>
						)}
						<ul className="sc-check-list">{checks(assessment, "project")}</ul>
						{showSources && (
							<AssessmentSources
								assessment={assessment}
								client={client}
								scope={scope}
							/>
						)}
						{Array.isArray(assessment.systems) &&
							(assessment.systems as JsonObject[]).map((system) => (
								<section key={String(system.id)}>
									<h3>{String(system.name)}</h3>
									<ul className="sc-check-list">
										{checks(readObject(system.assessment), String(system.id))}
									</ul>
								</section>
							))}
						{countryReview ? (
							<CountryRuleResult review={countryReview} locale={locale} />
						) : (
							<p className="sc-muted">
								{__(
									"Country and grid requirements require separate assessment.",
									"linker-tools",
								)}
							</p>
						)}
					</details>
					{selectionError && (
						<p role="alert">
							{__(
								"This configuration could not be selected. Try again.",
								"linker-tools",
							)}
						</p>
					)}
				</>
			)}
		</section>
	);
}
