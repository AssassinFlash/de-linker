import { validate2020 } from "./schemaValidator.ts";
import reportSchema from "../contracts/planning-report.schema.json" with { type: "json" };
import optionsSchema from "../contracts/planning-report-options.schema.json" with { type: "json" };
import type { JsonObject } from "./protocol.ts";
import type { PlanningRun } from "./planningProtocol.ts";
import { ApiError } from "./protocol.ts";
import { readObject } from "./readProtocol.ts";
import { sameJson } from "../domain/draft.ts";

export const REPORT_TASK = "planning_report_v1";
export interface ReportOptions extends JsonObject {
	locale: "en" | "de";
	energy_run_id: string | null;
	pv_run_id: string | null;
	direct_beam_run_id?: string | null;
	equipment_run_id: string | null;
	logo: string | null;
	comparison?: { baseline_run_id: string; candidate_run_id: string } | null;
	include_installation?: boolean;
	inspect_certificate_declarations?: boolean;
}
export interface ReportRow {
	label: string;
	value: string;
	href: string | null;
}
export interface ReportSection {
	tier?: "commercial" | "appendix";
	id: string;
	title: string;
	rows: ReportRow[];
	paragraphs: string[];
	table: {
		columns: string[];
		rows: string[][];
		column_weights?: number[] | null;
	} | null;
}
export interface PlanningReport {
	summary_cards?: { label: string; value: string; note?: string | null }[];
	monthly_chart?: {
		title: string;
		months: string[];
		pv_kwh: number[];
		load_kwh?: number[] | null;
		unit: string;
		source_note: string;
	} | null;
	title: string;
	subtitle: string;
	generated_at: string;
	locale: "en" | "de";
	sections: ReportSection[];
	phase_conflicts?: { unit: string | null; actual: 1 | 3; required: 1 | 3 }[];
}
/** A frozen report keeps its own language; only the surrounding UI follows the site. */
export function reportLanguageDiffers(
	reportLocale: PlanningReport["locale"],
	siteLocale: string,
): boolean {
	return (
		reportLocale !== (siteLocale.toLowerCase().startsWith("de") ? "de" : "en")
	);
}
const validateReport = validate2020<PlanningReport>(reportSchema);
const validateOptions = validate2020<ReportOptions>(optionsSchema);
const hash = (value: unknown): value is string =>
	typeof value === "string" && /^[a-f0-9]{64}$/.test(value);
const protectionMethods = new Set([
	"https://www.electrical-installation.org/enwiki/Verification_of_the_withstand_capabilities_of_cables_under_short-circuit_conditions#Thermal_constraints",
	"https://www.electrical-installation.org/enwiki/Sizing_of_protective_earthing_conductor#Values_of_factor_k_to_be_used_in_the_formulae",
]);
const pvModelMethods = new Set([
	"https://pvlib-python.readthedocs.io/en/v0.16.1/reference/generated/pvlib.ivtools.sdm.fit_desoto_batzelis.html",
	"https://pvlib-python.readthedocs.io/en/v0.16.1/reference/generated/pvlib.ivtools.sdm.fit_desoto.html",
	"https://pvlib-python.readthedocs.io/en/v0.16.1/reference/generated/pvlib.pvsystem.calcparams_desoto.html",
]);
// Managed sources use the fixed identities from PvgisRequest/PvgisTmyRequest.
// Numerical validation belongs to the frozen backend request/parser contract.
const pvgisRequestKeys = new Set([
	"lat",
	"lon",
	"raddatabase",
	"startyear",
	"endyear",
	"pvcalculation",
	"peakpower",
	"loss",
	"pvtechchoice",
	"mountingplace",
	"angle",
	"aspect",
	"trackingtype",
	"usehorizon",
	"components",
	"optimalinclination",
	"optimalangles",
	"outputformat",
]);
const pvgisTmyRequestKeys = new Set([
	"lat",
	"lon",
	"startyear",
	"endyear",
	"usehorizon",
	"outputformat",
]);
function pvgisSourceReference(sectionId: string, url: URL): boolean {
	const tmy = /^(?:pvlib|geometric-pv)-reference-[0-9]+$/.test(sectionId),
		requestKeys = tmy ? pvgisTmyRequestKeys : pvgisRequestKeys,
		keys = [...url.searchParams.keys()];
	return (
		(tmy || /^pvgis-(?:roof|known)-reference-[0-9]+$/.test(sectionId)) &&
		url.origin === "https://re.jrc.ec.europa.eu" &&
		url.pathname === (tmy ? "/api/v5_3/tmy" : "/api/v5_3/seriescalc") &&
		!url.username &&
		!url.password &&
		!url.hash &&
		keys.length === requestKeys.size &&
		new Set(keys).size === keys.length &&
		keys.every((key) => requestKeys.has(key)) &&
		url.searchParams.get("outputformat") === "json"
	);
}
export function readReportOptions(value: unknown): ReportOptions {
	if (!validateOptions(value))
		throw new ApiError(422, "invalid_report_options");
	return value;
}
export function readPlanningReport(value: unknown): PlanningReport {
	if (
		!validateReport(value) ||
		!Number.isFinite(Date.parse(value.generated_at))
	)
		throw new ApiError(502, "invalid_planning_report");
	for (const section of value.sections) {
		const weights = section.table?.column_weights;
		if (
			weights != null &&
			(weights.length !== section.table!.columns.length ||
				weights.some((weight) => !Number.isFinite(weight) || weight <= 0))
		)
			throw new ApiError(502, "invalid_planning_report");
		if (
			section.table?.rows.some(
				(row) => row.length !== section.table!.columns.length,
			)
		)
			throw new ApiError(502, "invalid_planning_report");
		for (const row of section.rows)
			if (row.href) {
				let url: URL;
				try {
					url = new URL(row.href);
				} catch {
					throw new ApiError(502, "invalid_planning_report");
				}
				const methodReference =
					(section.id === "pv-iv-model" && pvModelMethods.has(url.href)) ||
					(section.id === "installation-protection" &&
						protectionMethods.has(url.href)) ||
					pvgisSourceReference(section.id, url);
				if (
					(url.origin !== "https://de-linker.com" && !methodReference) ||
					url.username ||
					url.password
				)
					throw new ApiError(502, "invalid_planning_report");
			}
	}
	return value;
}
export function readReportResult(
	value: unknown,
	run: JsonObject,
	manifest: JsonObject,
): JsonObject {
	const result = readObject(value),
		context = readObject(manifest.context),
		pinned = readObject(result.pinned_assets),
		asset = readObject(result.prepared_asset),
		metadata = readObject(asset.metadata),
		dependencies = readObject(metadata.dependencies);
	if (
		result.kind !== REPORT_TASK ||
		result.project_id !== run.project_id ||
		result.revision !== run.revision ||
		result.input_sha256 !== manifest.input_sha256 ||
		result.manifest_sha256 !== run.manifest_sha256 ||
		result.runtime_sha256 !== context.code_sha256 ||
		!sameJson(pinned, context.assets) ||
		!hash(result.report_sha256) ||
		!hash(pinned["report.source"]) ||
		asset.project_id !== run.project_id ||
		asset.media_type !== "application/pdf" ||
		asset.purpose !== "planning_report_pdf_v1" ||
		!hash(asset.content_sha256) ||
		dependencies.report_model !== result.report_sha256 ||
		dependencies.report_source !== pinned["report.source"] ||
		!Array.isArray(result.source_runs)
	)
		throw new ApiError(502, "invalid_planning_report");
	readPlanningReport(result.report);
	if (result.inquiry_planned_purchases !== undefined) {
		const entries = Object.entries(
			readObject(result.inquiry_planned_purchases),
		);
		if (
			!hash(result.materials_sha256) ||
			result.has_draft_items !== true ||
			!entries.length ||
			entries.some(
				([id, units]) =>
					!/^[1-9][0-9]*$/.test(id) ||
					!Number.isSafeInteger(Number(id)) ||
					typeof units !== "number" ||
					!Number.isSafeInteger(units) ||
					units <= 0,
			)
		)
			throw new ApiError(502, "invalid_planning_report");
	}
	if (
		result.has_report_only_handoff !== undefined &&
		(result.has_report_only_handoff !== true ||
			result.has_draft_items !== false)
	)
		throw new ApiError(502, "invalid_planning_report");
	if (
		result.materials_sha256 !== undefined ||
		result.prepared_attachments !== undefined
	) {
		const csv = readObject(
				readObject(result.prepared_attachments).bill_of_materials_csv,
			),
			csvMetadata = readObject(csv.metadata),
			csvDependencies = readObject(csvMetadata.dependencies),
			resultDependencies = readObject(result.dependencies);
		if (
			!hash(result.materials_sha256) ||
			typeof result.has_draft_items !== "boolean" ||
			typeof csv.id !== "string" ||
			!csv.id ||
			csv.project_id !== run.project_id ||
			(csv.purpose !== "planning_materials_csv_v1" &&
				csv.purpose !== "planning_materials_csv_v2" &&
				csv.purpose !== "planning_materials_csv_v3") ||
			csv.media_type !== "text/csv" ||
			!hash(csv.content_sha256) ||
			!hash(csv.metadata_sha256) ||
			!sameJson(csvDependencies, dependencies) ||
			dependencies.materials_model !== result.materials_sha256 ||
			resultDependencies.materials_model !== result.materials_sha256 ||
			resultDependencies[
				"prepared_attachment.bill_of_materials_csv.content"
			] !== csv.content_sha256 ||
			resultDependencies[
				"prepared_attachment.bill_of_materials_csv.metadata"
			] !== csv.metadata_sha256 ||
			csvMetadata.locale !== readObject(result.report).locale
		)
			throw new ApiError(502, "invalid_planning_report");
		const ruleValue = readObject(
			result.prepared_attachments,
		).country_rule_review_csv;
		if (ruleValue !== undefined) {
			const rules = readObject(ruleValue),
				ruleMetadata = readObject(rules.metadata);
			if (
				typeof rules.id !== "string" ||
				!rules.id ||
				rules.id === csv.id ||
				rules.id === asset.id ||
				rules.project_id !== run.project_id ||
				rules.purpose !== "planning_country_rule_review_csv_v1" ||
				rules.media_type !== "text/csv" ||
				!hash(rules.content_sha256) ||
				!hash(rules.metadata_sha256) ||
				!sameJson(ruleMetadata.dependencies, dependencies) ||
				ruleMetadata.locale !== readObject(result.report).locale ||
				resultDependencies[
					"prepared_attachment.country_rule_review_csv.content"
				] !== rules.content_sha256 ||
				resultDependencies[
					"prepared_attachment.country_rule_review_csv.metadata"
				] !== rules.metadata_sha256
			)
				throw new ApiError(502, "invalid_planning_report");
		}
	}
	const attachments =
		result.prepared_attachments === undefined
			? null
			: readObject(result.prepared_attachments);
	if (attachments?.pv_series_csv !== undefined) {
		const csv = readObject(attachments.pv_series_csv),
			meta = readObject(csv.metadata),
			materials = readObject(attachments.bill_of_materials_csv),
			rules =
				attachments.country_rule_review_csv === undefined
					? null
					: readObject(attachments.country_rule_review_csv),
			resultDependencies = readObject(result.dependencies);
		if (
			typeof csv.id !== "string" ||
			!csv.id ||
			csv.id === asset.id ||
			csv.id === materials.id ||
			csv.id === rules?.id ||
			csv.project_id !== run.project_id ||
			csv.purpose !== "planning_pv_series_csv_v1" ||
			csv.media_type !== "text/csv" ||
			!hash(csv.content_sha256) ||
			!hash(csv.metadata_sha256) ||
			!sameJson(readObject(meta.dependencies), dependencies) ||
			meta.locale !== readObject(result.report).locale ||
			resultDependencies["prepared_attachment.pv_series_csv.content"] !==
				csv.content_sha256 ||
			resultDependencies["prepared_attachment.pv_series_csv.metadata"] !==
				csv.metadata_sha256
		)
			throw new ApiError(502, "invalid_planning_report");
	}
	return result;
}
export function reportFromRun(run: PlanningRun): PlanningReport {
	if (!run.result) throw new ApiError(502, "invalid_planning_report");
	return readPlanningReport(run.result.report);
}

/** A native handoff decision takes precedence over legacy report rows. */
export function reportCanTransfer(run: PlanningRun | null): boolean {
	if (run?.state !== "succeeded" || !run.result) return false;
	if (run.result.has_report_only_handoff === true) return true;
	if (typeof run.result.has_draft_items === "boolean")
		return run.result.has_draft_items;
	return reportFromRun(run).sections.some(
		(section) => section.id === "bom" && section.table?.rows.length,
	);
}
