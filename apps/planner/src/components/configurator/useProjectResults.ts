import { useEffect, useState } from "react";
import { useGenieContext } from "../../data/useGenieContext.ts";
import { useQueryClient } from "@tanstack/react-query";
import {
	readPlanningOperation,
	runTask,
	type PlanningRun,
	type TaskKind,
} from "../../data/planningProtocol.ts";
import { REPORT_TASK, reportFromRun } from "../../data/planningReport.ts";
import { WEATHER_TASK, PV_TASK } from "../../data/readPreparationResult.ts";
import { DC_PLANT_ENERGY_TASK } from "../../domain/plantEnergy.ts";
import { readObject } from "../../data/readProtocol.ts";
import {
	SEARCH_TASK,
	type EquipmentCandidate,
} from "../../data/equipmentSearch.ts";
import { isDirty } from "../../domain/draft.ts";
import {
	projectEquipmentScope,
	needsComparisonModels,
} from "../../domain/currentCalculation.ts";
import { replacePlannerLocation } from "../../data/plannerLocation.ts";
import type { SharedDcTask } from "./SharedDcEnergy.tsx";
import { useCandidateAssessment } from "./useCandidateAssessment.ts";
import { isEnergyTask } from "../../data/readEnergyResult.ts";
import { useEnergyRoute } from "../../data/useEnergyRoute.ts";
import { useProjectHistory } from "../../data/useProjectHistory.ts";
import { PVGIS_REFERENCE_TASK } from "../../domain/pvgisReference.ts";
import { guidedInquiryRetry } from "../../data/inquiryRecovery.ts";
import type { ProjectEditor, Navigate } from "./workbench.ts";
import { useProjectResult, useSearchInputs } from "./useResultInputs.ts";

/** Resolve the current comparison, frozen reports and historical links against
 * this project's own query scope. No calculation or save originates here. */
export function useProjectResults(
	editor: ProjectEditor,
	checkingSystem: boolean,
	setStep: Navigate,
) {
	const {
		project,
		session,
		client,
		config,
		recheck,
		guided,
		step,
		operations,
		controller: { draft },
	} = editor;
	const params = new URL(location.href).searchParams;
	const [submittedDc, setSubmittedDc] = useState<{
		id: string;
		task: SharedDcTask;
	} | null>(null);
	const [replacedSearch, setReplacedSearch] = useState<string | null>(null);
	const [submittedSearch, setSubmittedSearch] = useState<string | null>(null);
	const [submittedReport, setSubmittedReport] = useState<PlanningRun | null>(
		null,
	);
	const [viewedReport, setViewedReport] = useState(() => {
		const params = new URL(location.href).searchParams;
		return (!guided || params.get("energy_view") === "reports") &&
			step === "review" &&
			params.get("project") === project.id
			? params.get("run")
			: null;
	});
	const [genieReportId, setGenieReportId] = useState<string | null>(null);
	const cache = useQueryClient();
	const admitted =
		client.isCurrentScope(session.query_scope) && !session.claim_pending;
	const { history, olderHistory, firstCursor } = useProjectHistory(
		client,
		session,
		project.id,
		admitted,
	);
	const energy = useEnergyRoute({
		client,
		session,
		projectId: project.id,
		recheck,
		active: admitted && step === "energy" && Boolean(draft),
	});
	const latestRuns = history.data?.items;
	const choiceInput = draft?.history.current.equipment_candidate;
	const choice = choiceInput == null ? null : readObject(choiceInput);
	const selectedSearch =
		typeof choice?.run_id === "string" ? choice.run_id : null;
	const newest = (kind: TaskKind) =>
		latestRuns?.find((item) => item.task_kind === kind)?.id ?? null;
	const currentSearch = latestRuns?.find(
		(item) => item.task_kind === SEARCH_TASK && item.is_current,
	)?.id;
	const searchId =
		submittedSearch ??
		currentSearch ??
		(guided
			? step === "review"
				? selectedSearch
				: null
			: (selectedSearch ?? newest(SEARCH_TASK)));
	const search = useProjectResult(
		client,
		session,
		project.id,
		SEARCH_TASK,
		searchId,
	);
	const annualRoof = useProjectResult(
		client,
		session,
		project.id,
		PVGIS_REFERENCE_TASK,
		step === "solar" && draft && !isDirty(draft)
			? (latestRuns?.find(
					(item) =>
						item.task_kind === PVGIS_REFERENCE_TASK &&
						item.is_current &&
						item.state === "succeeded",
				)?.id ?? null)
			: null,
	).data;
	const roofGeneration =
		annualRoof?.result &&
		annualRoof.revision === draft?.baseline.revision &&
		annualRoof.manifest.input_sha256 === draft?.baseline.input_sha256
			? readObject(annualRoof.result.profile_summary)
			: null;
	const systemRead = searchId ? search : history;
	const adoptedSearch = useProjectResult(
		client,
		session,
		project.id,
		SEARCH_TASK,
		selectedSearch,
	);
	const reportRuns = [
		...(latestRuns ?? []),
		...(olderHistory.data?.pages.flatMap((page) => page.items) ?? []),
	].filter((item) => item.task_kind === REPORT_TASK);
	const requestedReport = params.get("run");
	const guidedReportId =
		guided &&
		viewedReport === null &&
		step === "review" &&
		requestedReport &&
		/^[a-f0-9]{32}$/.test(requestedReport)
			? requestedReport
			: null;
	const reportLocale = config.locale.startsWith("de") ? "de" : "en";
	const retryReport = guidedInquiryRetry(new URL(location.href))
		? guidedReportId
		: null;
	function matchesReview(id: string) {
		const cached = cache.getQueryData<PlanningRun>([
			session.query_scope,
			"configurator-result",
			project.id,
			REPORT_TASK,
			id,
		]);
		if (cached?.result) {
			if (readObject(cached.result.report).locale !== reportLocale)
				return false;
			const saved = draft?.baseline.inputs;
			if (saved && !saved.equipment_candidate) {
				const equipment = projectEquipmentScope(saved);
				if (equipment !== "none") {
					const requiredSection =
						equipment === "products"
							? "customer-selected-equipment"
							: "equipment";
					return reportFromRun(cached).sections.some(
						(section) => section.id === requiredSection,
					);
				}
			}
			return true;
		}
		const issued = operations.records.find(
			(record) => record.path === "runs/report" && record.resultId === id,
		);
		return (
			!issued ||
			readObject(readPlanningOperation(issued.path, issued.body).options)
				.locale === reportLocale
		);
	}
	const candidateIds = [
		submittedReport?.revision === draft?.baseline.revision
			? submittedReport?.id
			: null,
		guidedReportId,
		...reportRuns
			.filter((item) => item.revision === draft?.baseline.revision)
			.map((item) => item.id),
	];
	const eligibleReports = candidateIds.filter((id): id is string =>
		Boolean(id && matchesReview(id)),
	);
	const historyTail = olderHistory.data?.pages.at(-1) ?? history.data;
	const moreCurrentReports = Boolean(
		draft &&
		historyTail?.next &&
		historyTail.items.some((item) => item.revision >= draft.baseline.revision),
	);
	const reportId =
		retryReport ??
		eligibleReports.find((id) => {
			const cached = cache.getQueryData<PlanningRun>([
				session.query_scope,
				"configurator-result",
				project.id,
				REPORT_TASK,
				id,
			]);
			const status =
				cached?.state ?? reportRuns.find((row) => row.id === id)?.state;
			return status !== "failed" && status !== "cancelled";
		}) ??
		(moreCurrentReports ? null : eligibleReports[0]) ??
		(viewedReport ? reportRuns[0]?.id : null) ??
		null;
	const report = useProjectResult(
		client,
		session,
		project.id,
		REPORT_TASK,
		reportId,
	);
	const earlierReports =
		reportRuns?.filter(
			(item) => item.state === "succeeded" && item.id !== reportId,
		) ?? [];
	const viewedReportId =
		viewedReport !== null && /^[a-f0-9]{32}$/.test(viewedReport)
			? viewedReport
			: null;
	const historicalRunQuery = useProjectResult(
		client,
		session,
		project.id,
		undefined,
		step === "review" ? viewedReportId : null,
	);
	const energyRun = energy.runs.run;
	const historical = admitted ? historicalRunQuery.data : undefined;
	const viewedRun =
		historical && runTask(historical) === REPORT_TASK ? historical : null;
	useEffect(() => {
		const oldSingle =
			step === "review" && historical && runTask(historical) !== REPORT_TASK;
		const oldPair = step === "energy" && energy.view === "comparison";
		if (!oldSingle && !oldPair) return;
		const url = new URL(location.href);
		if (
			url.searchParams.get("project") !== project.id ||
			url.hash === "#sc-energy"
		)
			return;
		url.hash = "sc-energy";
		if (oldSingle) {
			setViewedReport(null);
			setStep("energy");
		}
		replacePlannerLocation(url);
	}, [historical, step, energy.view, project.id]);
	function selectReport(id: string | null) {
		const url = new URL(location.href);
		if (!admitted || url.searchParams.get("project") !== project.id) return;
		setGenieReportId(null);
		setViewedReport(id);
		if (id === null) url.searchParams.delete("run");
		else url.searchParams.set("run", id);
		url.searchParams.delete("compare");
		if (guided && id) {
			url.searchParams.set("energy_view", "reports");
			url.searchParams.delete("retry_revision");
			url.searchParams.delete("linker_inquiry_retry");
		} else url.searchParams.delete("energy_view");
		replacePlannerLocation(url);
	}
	const searchRun =
			checkingSystem || search.data?.id === replacedSearch
				? null
				: (search.data ?? null),
		reportRun = report.data ?? null;
	const reviewedReportId =
		guided &&
		viewedReport === null &&
		step === "review" &&
		draft &&
		reportRun?.state === "succeeded" &&
		reportRun.revision === draft.baseline.revision &&
		!isDirty(draft)
			? reportRun.id
			: null;
	useEffect(() => {
		if (!reviewedReportId) return;
		const url = new URL(location.href);
		if (
			url.searchParams.get("project") !== project.id ||
			url.hash !== "#sc-review" ||
			url.searchParams.get("run") === reviewedReportId
		)
			return;
		url.searchParams.set("run", reviewedReportId);
		replacePlannerLocation(url);
	}, [reviewedReportId, project.id]);
	const genieRun =
		step === "review" && genieReportId !== null
			? [reportRun, viewedRun].find(
					(run) => run?.id === genieReportId && run.state === "succeeded",
				)
			: null;
	const openReport = viewedReport === null ? reportRun : viewedRun;
	useGenieContext(
		draft?.baseline ?? project,
		session,
		!draft || isDirty(draft) || Boolean(draft.pending || draft.conflict),
		{
			client,
			report:
				step === "energy" &&
				energy.view === "runs" &&
				energyRun.data &&
				isEnergyTask(energyRun.data.result?.kind)
					? energyRun.data
					: (genieRun ?? null),
			energyComparison: step === "energy" && energy.view === "comparison",
			openReport:
				step === "review" && openReport?.state === "succeeded"
					? openReport
					: null,
		},
	);
	const adoptedRun = adoptedSearch.data ?? null;
	const legacyModels = draft
		? needsComparisonModels(draft.history.current)
		: false;
	const comparisonSource = useSearchInputs(
		client,
		session.query_scope,
		project.id,
		legacyModels ? adoptedRun : null,
	);
	const oldRevision =
		checkingSystem &&
		search.data &&
		search.data.revision !== draft?.baseline.revision
			? search.data
			: null;
	const recordedInputs = useSearchInputs(
		client,
		session.query_scope,
		project.id,
		oldRevision,
	);

	const comparisonInputs = legacyModels ? comparisonSource.data : undefined;
	const frozenSearch = adoptedRun?.result?.search
		? readObject(adoptedRun.result.search)
		: null;
	const selectedCandidate =
		choice && choice.run_id === adoptedRun?.id
			? (frozenSearch?.candidates as EquipmentCandidate[] | undefined)?.find(
					(item) =>
						item.id === choice.candidate_id &&
						item.assessment_sha256 === choice.assessment_sha256,
				)
			: undefined;
	const selectedDetail = useCandidateAssessment(
		client,
		session.query_scope,
		adoptedRun,
		selectedCandidate,
	);
	function accepted(run: PlanningRun) {
		const task = runTask(run);
		if (
			task !== SEARCH_TASK &&
			task !== REPORT_TASK &&
			task !== DC_PLANT_ENERGY_TASK &&
			task !== WEATHER_TASK &&
			task !== PV_TASK
		)
			return;
		cache.setQueryData(
			[session.query_scope, "configurator-result", project.id, task, run.id],
			run,
		);
		if (task === SEARCH_TASK) {
			setReplacedSearch(null);
			setSubmittedSearch(run.id);
		} else if (task === REPORT_TASK) setSubmittedReport(run);
		else setSubmittedDc({ id: run.id, task });
		void history.refetch();
	}
	const modelsUnavailable = legacyModels && comparisonInputs === undefined;

	return {
		submittedDc,
		replacedSearch,
		setReplacedSearch,
		setSubmittedSearch,
		setSubmittedReport,
		viewedReport,
		setViewedReport,
		setGenieReportId,
		admitted,
		history,
		olderHistory,
		firstCursor,
		energy,
		latestRuns,
		choice,
		searchId,
		search,
		roofGeneration,
		systemRead,
		adoptedSearch,
		reportLocale,
		retryReport,
		moreCurrentReports,
		reportId,
		report,
		earlierReports,
		viewedReportId,
		historicalRunQuery,
		historical,
		viewedRun,
		selectReport,
		searchRun,
		reportRun,
		legacyModels,
		comparisonSource,
		oldRevision,
		recordedInputs,
		comparisonInputs,
		selectedCandidate,
		selectedDetail,
		accepted,
		modelsUnavailable,
	};
}
export type ProjectResults = ReturnType<typeof useProjectResults>;
