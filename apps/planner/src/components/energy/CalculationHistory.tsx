import { readInstallation } from "../../domain/installation.ts";
import { hasReportableInstallation } from "../../domain/installationTerminals.ts";
import { readObject } from "../../data/readProtocol.ts";
import { PlanningReportForm } from "./PlanningReportForm.tsx";
import { PlanningReportResult } from "./PlanningReportResult.tsx";
import { EnergyComparison } from "./EnergyComparison.tsx";
import { REPORT_TASK } from "../../data/planningReport.ts";
import type { ReportOptions } from "../../data/planningReport.ts";
import { useEffect, useRef } from "react";
import { isDirty } from "../../domain/draft.ts";
import { runPending, runTask } from "../../data/planningProtocol.ts";
import { WEATHER_TASK, PV_TASK } from "../../data/readPreparationResult.ts";
import { EQUIPMENT_TASK } from "../../data/readEquipmentResult.ts";
import { hasPlant } from "../../domain/equipmentPlant.ts";
import { EquipmentResult } from "../equipment/EquipmentResult.tsx";
import { CertificateEvidence } from "../equipment/CertificateEvidence.tsx";
import { SEARCH_TASK } from "../../data/equipmentSearch.ts";
import { EquipmentSearchResult } from "../equipment/EquipmentSearchResult.tsx";
import { __, sprintf } from "../../i18n.ts";
import { Notice } from "../Notice.tsx";
import { revealActionResult } from "../revealActionResult.ts";
import { runStateLabel, taskLabel } from "./planningLabels.ts";
import { PreparationResult } from "./PreparationResult.tsx";
import { PvgisReferenceResult } from "./PvgisReferenceResult.tsx";
import { DirectBeamResult } from "./DirectBeamResult.tsx";
import { DIRECT_BEAM_TASK } from "../../domain/directBeam.ts";
import { GEOMETRIC_PV_TASK } from "../../domain/geometricPv.ts";
import { PVGIS_REFERENCE_TASK } from "../../domain/pvgisReference.ts";

import type { CalculationPanel } from "./calculation.ts";
import { EnergyResult } from "./EnergyResult.tsx";
import { useCalculationCandidate } from "./useCalculationCandidate.ts";

export function CalculationHistory(
	props: CalculationPanel & { sceneModuleUrl: string | null },
) {
	const {
		view,
		route,
		active,
		locale,
		draft,
		session,
		client,
		edit,
		recheck,
		blocked,
		syntaxValid,
		submit,
		sceneModuleUrl,
		operations,
		setError,
	} = props;
	const { runs } = route;
	const projectId = draft.baseline.id;
	const dirty = isDirty(draft);
	const reportDisabled =
		blocked || !syntaxValid || dirty || !session.runtime.models.report;
	const applyEquipment = useCalculationCandidate(props);
	async function generateReport(options: ReportOptions) {
		if (!reportDisabled) await submit("runs/report", { options });
	}
	const runTarget = useRef<HTMLDivElement>(null),
		visibleRunId = runs.run.data?.id;
	useEffect(() => {
		if (
			!active ||
			view !== "runs" ||
			!visibleRunId ||
			visibleRunId !== runs.runId
		)
			return;
		// Let the parent/native bar layout commit before restoring a result route.
		const frame = window.requestAnimationFrame(() =>
			revealActionResult(
				runTarget.current?.querySelector<HTMLElement>(".sc-run-result h3") ??
					null,
				() => client.isCurrentScope(session.query_scope),
			),
		);
		return () => window.cancelAnimationFrame(frame);
		// Changing a selected calculation reveals its heading. Polling the same
		// calculation never takes focus back from the reader's current control.
	}, [view, visibleRunId, runs.runId, active, client, session.query_scope]);

	if (!client.isCurrentScope(session.query_scope)) return null;
	const pagination = (
		<div className="sc-actions">
			{runs.hasPrevious && (
				<button
					type="button"
					className="sc-text-button"
					disabled={runs.page.isFetching}
					onClick={runs.first}
				>
					{__("Latest calculations", "linker-tools")}
				</button>
			)}
			{runs.page.data?.next && (
				<button
					type="button"
					className="sc-text-button"
					disabled={runs.page.isFetching}
					onClick={runs.next}
				>
					{__("Earlier calculations", "linker-tools")}
				</button>
			)}
		</div>
	);
	return (
		<>
			{runs.page.error && (
				<Notice error>
					<p>
						{__(
							"Saved calculation history could not be refreshed.",
							"linker-tools",
						)}
					</p>
					<button
						type="button"
						className="sc-text-button"
						onClick={() => void runs.page.refetch()}
					>
						{__("Refresh calculation history", "linker-tools")}
					</button>
				</Notice>
			)}
			{!runs.page.data && !runs.page.error && (
				<p role="status">{__("Reading saved calculations…", "linker-tools")}</p>
			)}

			<div hidden={view !== "comparison"}>
				{pagination}
				<EnergyComparison
					key={`${projectId}:${session.query_scope}`}
					projectId={projectId}
					runs={runs.page.data?.items ?? []}
					client={client}
					session={session}
					active={active && view === "comparison"}
					locale={locale}
					recheck={recheck}
					reportDisabled={!!reportDisabled}
					generateReport={generateReport}
					openRun={runs.select}
				/>
			</div>
			<div hidden={view !== "reports"}>
				{pagination}
				<PlanningReportForm
					runs={runs.page.data?.items ?? []}
					locale={locale}
					hasCandidate={Boolean(draft.baseline.inputs.equipment_candidate)}
					hasWiring={Boolean(
						draft.baseline.inputs.pv_string_plan ||
						draft.baseline.inputs.pv_plant_string_plan,
					)}
					hasInstallation={hasReportableInstallation(
						readInstallation(draft.baseline.inputs.installation),
					)}
					disabled={!!reportDisabled}
					generate={generateReport}
				/>
			</div>
			{view === "runs" && (
				<div className="sc-energy-runs">
					<div className="sc-work-grid">
						{runs.page.data && (
							<aside className="sc-run-history sc-work-aside sc-work-panel">
								<h3 className="sc-work-panel-heading">
									{__("Calculation history", "linker-tools")}
								</h3>
								{!runs.page.data.items.length && (
									<p>
										{__(
											"No saved calculation is available on this page.",
											"linker-tools",
										)}
									</p>
								)}
								{runs.page.data.items.map((run) => (
									<button
										type="button"
										key={run.id}
										aria-pressed={runs.runId === run.id}
										onClick={() => runs.select(run.id)}
									>
										<strong>
											{sprintf(__("Revision %d", "linker-tools"), run.revision)}
										</strong>
										{run.task_kind && <span>{taskLabel(run.task_kind)}</span>}
										<span>{runStateLabel(run.state, run.task_kind)}</span>
										<small>
											{new Intl.DateTimeFormat(locale, {
												dateStyle: "short",
												timeStyle: "short",
											}).format(run.created_at * 1000)}
										</small>
									</button>
								))}
								{pagination}
							</aside>
						)}
						<div ref={runTarget} className="sc-run-content sc-work-main">
							{runs.run.error && (
								<Notice error>
									<p>
										{__(
											"The selected calculation could not be refreshed. Any visible state is the last confirmed response.",
											"linker-tools",
										)}
									</p>
									<button
										type="button"
										className="sc-text-button"
										onClick={() => void runs.run.refetch()}
									>
										{__("Refresh calculation status", "linker-tools")}
									</button>
								</Notice>
							)}
							{runs.runId && !runs.run.data && !runs.run.error && (
								<p role="status">
									{__("Reading the saved calculation…", "linker-tools")}
								</p>
							)}
							{runs.run.data && (
								<>
									{runTask(runs.run.data) === DIRECT_BEAM_TASK ? (
										<DirectBeamResult
											key={runs.run.data.id}
											run={runs.run.data}
											session={session}
											client={client}
											locale={locale}
											sceneModuleUrl={sceneModuleUrl}
										/>
									) : runTask(runs.run.data) === PVGIS_REFERENCE_TASK ? (
										<PvgisReferenceResult
											key={runs.run.data.id}
											run={runs.run.data}
											inputs={draft.history.current}
											edit={edit}
											session={session}
											client={client}
											recheck={recheck}
											locale={locale}
											blocked={blocked || !syntaxValid}
											active={active && view === "runs"}
										/>
									) : [WEATHER_TASK, PV_TASK, GEOMETRIC_PV_TASK].includes(
											runTask(runs.run.data) ?? "",
									  ) ? (
										<PreparationResult
											key={runs.run.data.id}
											run={runs.run.data}
											inputs={draft.history.current}
											edit={edit}
											session={session}
											client={client}
											recheck={recheck}
											locale={locale}
											blocked={blocked || !syntaxValid}
											active={active && view === "runs"}
										/>
									) : runTask(runs.run.data) === REPORT_TASK ? (
										<PlanningReportResult
											key={runs.run.data.id}
											run={runs.run.data}
											client={client}
											scope={session.query_scope}
											recheck={recheck}
											operations={operations}
											current={
												!dirty &&
												!draft.pending &&
												runs.run.data.revision === draft.baseline.revision
											}
											blocked={blocked}
											locale={locale}
										/>
									) : runTask(runs.run.data) === SEARCH_TASK ? (
										<EquipmentSearchResult
											key={runs.run.data.id}
											run={runs.run.data}
											locale={locale}
											dirty={dirty || Boolean(draft.pending)}
											confirmedRevision={draft.baseline.revision}
											client={client}
											scope={session.query_scope}
											disabled={
												blocked ||
												!!draft.pending ||
												!!draft.conflict ||
												operations.busy ||
												!syntaxValid
											}
											apply={applyEquipment}
											plantActive={hasPlant(draft.history.current)}
											projectCandidate={readObject(
												draft.history.current.equipment_candidate ?? {},
											)}
											onError={setError}
										/>
									) : runTask(runs.run.data) === EQUIPMENT_TASK ? (
										<EquipmentResult
											run={runs.run.data}
											locale={locale}
											dirty={dirty || Boolean(draft.pending)}
											confirmedRevision={draft.baseline.revision}
											certificateSources={
												<CertificateEvidence
													client={client}
													scope={session.query_scope}
													run={runs.run.data}
												/>
											}
										/>
									) : (
										<EnergyResult
											key={runs.run.data.id}
											run={runs.run.data}
											draft={draft}
											client={client}
											session={session}
											recheck={recheck}
											locale={locale}
											active={active}
										/>
									)}
									{runPending(runs.run.data.state) && (
										<button
											type="button"
											className="sc-button"
											disabled={runs.cancelPending}
											onClick={() => void runs.cancel()}
										>
											{runs.cancelBusy
												? __("Confirming cancellation…", "linker-tools")
												: __("Cancel calculation", "linker-tools")}
										</button>
									)}
									{runs.cancelError && (
										<Notice error>
											{__(
												"Cancellation could not be confirmed. The calculation may still be running; its server status can be refreshed.",
												"linker-tools",
											)}
										</Notice>
									)}
								</>
							)}
						</div>
					</div>
				</div>
			)}
		</>
	);
}
