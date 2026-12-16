import { readPlanningOperation } from "../../data/planningProtocol.ts";
import { readObject } from "../../data/readProtocol.ts";
import { isDirty } from "../../domain/draft.ts";
import { reportCanTransfer } from "../../data/planningReport.ts";
import type { Draft } from "../../domain/draft.ts";
import type { ProjectEditor, Navigate } from "./workbench.ts";
import type { ProjectResults } from "./useProjectResults.ts";
import type { ProposalPreparation } from "./useProposalPreparation.ts";

/** Only retries explicitly chosen receipts. A transfer stays with its original report. */
export function projectRecovery(
	editor: ProjectEditor,
	results: ProjectResults,
	proposal: ProposalPreparation,
	draft: Draft,
	error: unknown,
	navigate: Navigate,
) {
	const { step, project, operations, controller } = editor;
	const {
		history,
		olderHistory,
		energy,
		search,
		systemRead,
		adoptedSearch,
		report,
		legacyModels,
		comparisonSource,
		oldRevision,
		recordedInputs,
		reportRun,
		reportLocale,
		retryReport,
		accepted,
	} = results;
	const { reviewAttempt, reportLogo, noteOnlyRevision } = proposal;
	const failedRead = [
		...(legacyModels ? [adoptedSearch, comparisonSource] : []),
		...(step === "system"
			? [systemRead, ...(oldRevision ? [recordedInputs] : [])]
			: []),
	].find((query) => query.isError);
	const confirmedIntent = operations.intent?.resultId
		? operations.intent
		: null;
	const unconfirmed = operations.records.filter(
		(record) =>
			!operations.busy &&
			record.resultId === null &&
			(operations.storageFailed || record.key !== confirmedIntent?.key),
	);
	const awaitingComparison = unconfirmed.some(
		(record) => record.path === "runs/find-equipment",
	);
	const findingEquipment =
		operations.busy && operations.intent?.path === "runs/find-equipment";
	const failure =
		failedRead?.error ??
		error ??
		(step === "energy" && energy.view ? null : operations.error) ??
		history.error ??
		search.error ??
		report.error;
	const currentReport = Boolean(
		reportRun &&
		reportRun.revision === draft.baseline.revision &&
		(!reportRun.result ||
			retryReport === reportRun.id ||
			readObject(reportRun.result.report).locale === reportLocale) &&
		!isDirty(draft),
	);
	const activeTransferRunId =
		step === "review" && currentReport && reportCanTransfer(reportRun)
			? reportRun?.id
			: undefined;
	const reviewRequest =
		step === "review" &&
		unconfirmed.find((record) => {
			if (
				record.path !== "runs/check-equipment" &&
				record.path !== "runs/report"
			)
				return false;
			const command = readPlanningOperation(record.path, record.body);
			return (
				command.expected_revision === draft.baseline.revision &&
				(record.path !== "runs/report" ||
					readObject(command.options).locale === reportLocale)
			);
		});
	function retryPrevious(record: (typeof unconfirmed)[number]) {
		void operations.retry(record).then((reply) => {
			if (reply?.path === "runs/check-equipment") {
				reviewAttempt.current = null;
				void history.refetch();
				navigate("review");
			} else if (
				reply &&
				"run" in reply &&
				reply.path !== "runs/pvgis-reference"
			) {
				accepted(reply.run);
				if (reply.path === "runs/report") {
					const options = readObject(
						readPlanningOperation(record.path, record.body).options,
					);
					reportLogo.current = {
						project: project.id,
						runId: reply.run.id,
						data: typeof options.logo === "string" ? options.logo : null,
					};
					navigate("review");
				} else if (reply.path === "runs/find-equipment") navigate("system");
				else if (
					reply.path === "runs/calculate" ||
					reply.path === "runs/weather" ||
					reply.path === "runs/pv"
				)
					navigate("energy");
			}
		});
	}
	const otherUnconfirmed = unconfirmed.filter(
		(record) =>
			record !== reviewRequest &&
			(record.path !== "draft/apply" ||
				!activeTransferRunId ||
				readPlanningOperation(record.path, record.body).report_run_id !==
					activeTransferRunId),
	);
	const noteOnly =
		noteOnlyRevision === draft.baseline.revision && !isDirty(draft);
	const reportReady = currentReport && reportRun?.state === "succeeded";
	const reviewFailed = Boolean(
		olderHistory.isError ||
		failure ||
		controller.failed ||
		reportRun?.state === "failed" ||
		reportRun?.state === "cancelled",
	);

	return {
		failedRead,
		awaitingComparison,
		findingEquipment,
		failure,
		reviewRequest,
		otherUnconfirmed,
		retryPrevious,
		currentReport,
		reportReady,
		reviewFailed,
		activeTransferRunId,
		noteOnly,
	};
}
export type ProjectRecovery = ReturnType<typeof projectRecovery>;
