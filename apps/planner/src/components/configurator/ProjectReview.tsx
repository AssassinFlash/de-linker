import { ApiError } from "../../data/protocol.ts";
import {
	readPlanningOperation,
	runPending,
} from "../../data/planningProtocol.ts";
import { reportFromRun } from "../../data/planningReport.ts";
import {
	changeInquiryQuantity,
	inquiryPlan,
} from "../../domain/inquiryQuantities.ts";
import { ReportContent } from "./ReportSections.tsx";
import { ReportPermissions } from "./ReportPermissions.tsx";
import { ReviewProposal } from "./ReviewProposal.tsx";
import { ReviewInquiry } from "./ReviewInquiry.tsx";
import type { ProjectPage } from "./projectPage.ts";
import type { Navigate, ChangeProject } from "./workbench.ts";
import type { ProposalPreparation } from "./useProposalPreparation.ts";

export function ProjectReview({
	page,
	proposal,
	navigate,
	edit,
	editEquipment,
	independentlyBlocked,
}: {
	page: ProjectPage;
	proposal: ProposalPreparation;
	navigate: Navigate;
	edit: ChangeProject;
	editEquipment: () => void;
	independentlyBlocked: boolean;
}) {
	const {
		editor,
		results,
		recovery,
		draft,
		brief,
		projectWritesBlocked,
		unconfirmedOperation,
		blocked,
	} = page;
	const { session, client, config, recheck, operations } = editor;
	const {
		viewedReport,
		setGenieReportId,
		admitted,
		history,
		olderHistory,
		firstCursor,
		report,
		earlierReports,
		viewedReportId,
		historicalRunQuery,
		historical,
		viewedRun,
		selectReport,
		reportRun,
		accepted,
		modelsUnavailable,
	} = results;
	const { reportLogo, branding, generate } = proposal;
	const {
		failedRead,
		currentReport,
		activeTransferRunId,
		reviewRequest,
		retryPrevious,
		noteOnly,
		reportReady,
		reviewFailed,
	} = recovery;
	const inputs = draft.history.current;
	const reportSections =
		reportReady && reportRun ? reportFromRun(reportRun).sections : [];
	const selectedProducts = reportSections.find(
		(section) => section.id === "customer-selected-equipment",
	);
	const refresh = async () => {
		await generate(branding.logo?.data ?? null);
	};
	const inlineReview = (
		<ReviewInquiry
			contact={config}
			project={draft.baseline}
			direction={brief.system_scope}
			client={client}
			scope={session.query_scope}
			locale={config.locale}
			active
			ready={admitted}
			submitReady={(reportReady || noteOnly) && !blocked}
			reportWithoutTransfer={reportReady && !noteOnly && !activeTransferRunId}
			equipmentDetails={
				selectedProducts && (
					<details open className="sc-review-details">
						<summary>{selectedProducts.title}</summary>
						<ReportContent section={selectedProducts} />
						{reportSections
							.filter(
								(section) =>
									section.id === "bom" || section.id === "site-materials",
							)
							.map((section) => (
								<ReportContent key={section.id} section={section} />
							))}
					</details>
				)
			}
			changeSelection={() => navigate("system")}

			enterDetails={editEquipment}
			recheck={recheck}
			{...(activeTransferRunId && { reportRunId: activeTransferRunId })}
			quantityEditor={
				activeTransferRunId
					? {
							blocked: modelsUnavailable,
							plan: inquiryPlan(
								inputs,
								reportRun?.result?.inquiry_planned_purchases,
							),
							refresh,
							change: async (productId, planned, next) => {
								if (
									!edit((inputs) =>
										changeInquiryQuantity(inputs, productId, planned, next),
									)
								)
									throw new ApiError(409, "equipment_selection_changed");
								await refresh();
							},
						}
					: undefined
			}
		/>
	);

	return (
		<ReviewProposal
			sourceReview={
				proposal.reviewPermissions &&
				!reviewRequest &&
				!reportReady && (
					<ReportPermissions
						key={draft.baseline.id + ":" + draft.baseline.revision}
						page={page}
						edit={edit}
						navigate={navigate}
					/>
				)
			}
			inquiry={inlineReview}
			recoverTransfer={operations.records.some(
				(record) =>
					record.path === "draft/apply" &&
					readPlanningOperation(record.path, record.body).report_run_id ===
						activeTransferRunId,
			)}
			branding={branding}
			preparationFailed={reviewFailed || Boolean(reviewRequest)}
			noteOnly={noteOnly}
			retryBlocked={
				projectWritesBlocked || (unconfirmedOperation && !reviewRequest)
			}
			retryPreparation={() => {
				if (reviewRequest) retryPrevious(reviewRequest);
				else if (history.isError) void history.refetch();
				else if (olderHistory.isError) void olderHistory.fetchNextPage();
				else if (report.isError) void report.refetch();
				else if (failedRead) void failedRead.refetch();
				else void generate(branding.logo?.data ?? null);
			}}
			project={draft.baseline}
			inputs={inputs}
			run={reportRun}
			history={{
				items: earlierReports,
				selected: viewedReport,
				select: selectReport,
				run: viewedRun,
				reading:
					historicalRunQuery.isLoading ||
					Boolean(viewedRun && runPending(viewedRun.state)),
				readFailed:
					historicalRunQuery.isError || Boolean(historical && !viewedRun),
				unavailable:
					viewedReportId === null ||
					Boolean(
						viewedRun &&
						viewedRun.state !== "succeeded" &&
						!runPending(viewedRun.state),
					),
				retryRead: () => void historicalRunQuery.refetch(),
				hasMore: olderHistory.data
					? olderHistory.hasNextPage
					: firstCursor !== null,
				loading: history.isPending || olderHistory.isFetching,
				loadFailed: history.isError || olderHistory.isError,
				loadMore: history.isError
					? () => void history.refetch()
					: () => void olderHistory.fetchNextPage(),
			}}
			client={client}
			session={session}
			operations={operations}
			locale={config.locale}
			blocked={blocked || modelsUnavailable}
			transferBlocked={independentlyBlocked || modelsUnavailable}
			current={currentReport}
			generate={(logo) => void generate(logo)}
			prepareExport={(logo) => generate(logo, false)}
			runLogo={
				reportLogo.current && reportLogo.current.runId === reportRun?.id
					? reportLogo.current.data
					: undefined
			}
			acceptExport={accepted}
			askGenie={(run) => setGenieReportId(run.id)}
			recheck={recheck}
		/>
	);
}
