import type { JsonObject } from "../../data/protocol.ts";
import { readObject } from "../../data/readProtocol.ts";
import { isPlantCandidate } from "../../data/equipmentSearch.ts";
import { readBrief } from "../../domain/brief.ts";
import {
	demandEquipment,
	usesSiteArrayForEquipment,
} from "../../domain/equipmentPlant.ts";
import {
	existingSystem,
	retainsUnverifiedInverter,
} from "../../domain/existingSystem.ts";
import { backupFacts } from "./ProjectFacts.tsx";
import { CandidateMaterials } from "./CandidateMaterials.tsx";
import {
	knownArrayCapacity,
	referenceDraft,
	KNOWN_PV_MODEL,
} from "../../domain/pvgisReference.ts";
import { moduleSummary } from "../../domain/panelPoses.ts";
import { activePvGeometry } from "../../domain/solarSetup.ts";
import { __ } from "../../i18n.ts";
import type { ProjectEditor } from "./workbench.ts";
import type { ProjectResults } from "./useProjectResults.ts";

export function ProjectSummary({
	editor,
	results,
	inputs,
	brief,
	sidebarStep,
}: {
	editor: ProjectEditor;
	results: ProjectResults;
	inputs: JsonObject;
	brief: ReturnType<typeof readBrief>;
	sidebarStep: boolean;
}) {
	const { project, session, client, config } = editor;
	const { selectedCandidate, selectedDetail } = results;
	const number = new Intl.NumberFormat(config.locale, {
		maximumFractionDigits: 2,
	});
	const reference = referenceDraft(inputs);
	const pvArrays =
		reference.model === KNOWN_PV_MODEL ? reference.arrays : undefined;
	const selectedUnits = selectedCandidate
		? isPlantCandidate(selectedCandidate)
			? selectedCandidate.plant.units.map((u) => u.selection)
			: [selectedCandidate.selection]
		: [];
	const siteArrayFeedsEquipment = usesSiteArrayForEquipment(inputs);
	const declaredPv = siteArrayFeedsEquipment
		? demandEquipment(inputs).pv_dc_kw
		: null;
	const unitSizes = siteArrayFeedsEquipment
		? selectedUnits.map((u) => u.pv_dc_kw)
		: [];
	const hasUnitSize = unitSizes.some((size) => size != null);
	const roofModules =
		brief.system_scope !== "storage_only" &&
		reference.model !== KNOWN_PV_MODEL &&
		!hasUnitSize &&
		inputs.geometry !== undefined
			? moduleSummary(activePvGeometry(inputs.geometry).geometry)
			: null;
	const pvSizes =
		reference.model === KNOWN_PV_MODEL
			? [knownArrayCapacity(pvArrays) ?? declaredPv]
			: roofModules?.count
				? [roofModules.stc_kwp]
				: hasUnitSize
					? unitSizes
					: [declaredPv];
	const retained =
		!selectedCandidate && retainsUnverifiedInverter(inputs)
			? existingSystem(inputs)
			: undefined;
	const assessment = selectedDetail.data;
	const assessments = assessment?.systems
		? (assessment.systems as JsonObject[]).map((u) => readObject(u.assessment))
		: assessment
			? [assessment]
			: [];
	const powers = assessments.map(
		(a) =>
			(a.checks as JsonObject[]).find(
				(c) => c.id === "converter_identity" && c.status === "satisfied",
			)?.actual,
	);
	const total = (values: unknown[], unit: string) =>
		values.length && values.every((v): v is number => typeof v === "number")
			? `${number.format(values.reduce((a, b) => a + b, 0))} ${unit}`
			: "—";

	return (
		<aside className={sidebarStep ? "sc-sidebar" : "sc-context-summary"}>
			<section className="sc-card">
				<p className="sc-muted">
					{__("Current configuration", "linker-tools")}
				</p>
				<h3>{project.title}</h3>
				<dl>
					{brief.system_scope !== "storage_only" &&
						(!retained || pvSizes.some((v) => v != null)) && (
							<div>
								<dt>{__("Solar capacity", "linker-tools")}</dt>
								<dd>{total(pvSizes, "kWp")}</dd>
							</div>
						)}
					{!retained && brief.system_scope !== "pv_only" && (
						<div>
							<dt>{__("Usable battery capacity", "linker-tools")}</dt>
							<dd>{total([selectedCandidate?.usable_energy_kwh], "kWh")}</dd>
						</div>
					)}
					{(!retained || retained.inverter_power_kw != null) && (
						<div>
							<dt>{__("Inverter power", "linker-tools")}</dt>
							<dd>
								{total(retained ? [retained.inverter_power_kw] : powers, "kW")}
							</dd>
						</div>
					)}
					{retained &&
						backupFacts(inputs, config.locale).map(([label, value]) => (
							<div key={label}>
								<dt>{label}</dt>
								<dd>{value}</dd>
							</div>
						))}
				</dl>
				{selectedCandidate && assessment && (
					<details>
						<summary>{__("View parts list", "linker-tools")}</summary>
						<CandidateMaterials
							client={client}
							scope={session.query_scope}
							candidate={selectedCandidate}
							assessment={assessment}
							locale={config.locale}
						/>
					</details>
				)}
			</section>
		</aside>
	);
}
