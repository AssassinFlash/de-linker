import type { ReactNode } from "react";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { PlanningRun } from "../../data/planningProtocol.ts";
import {
	REPORT_TASK,
	reportCanTransfer,
	reportFromRun,
	reportLanguageDiffers,
} from "../../data/planningReport.ts";
import type { JsonObject, Project, Session } from "../../data/protocol.ts";
import type { usePlanningOperations } from "../../data/usePlanningOperations.ts";
import { ReportOverview } from "./ReportOverview.tsx";
import { ProjectFacts, projectFacts } from "./ProjectFacts.tsx";
import { __, sprintf } from "../../i18n.ts";
import type { useReportLogo } from "./ReportLogo.tsx";
import { InquiryExportBar } from "./InquiryExportBar.tsx";
import { Icon } from "../Icon.tsx";
import { DraftTransferButton } from "../energy/DraftTransferButton.tsx";
import { runStateLabel } from "../energy/planningLabels.ts";
import {
	isReportItemSection,
	ReportContent,
	ReportItemSections,
	ReportBody,
} from "./ReportSections.tsx";
import { ReportDownloads, ReportPreview } from "./ReportFiles.tsx";
import {
	ReportHistoryPanel,
	ReportTime,
	selectedHistoryRun,
	type ReportHistory,
} from "./ReportHistory.tsx";

export function ReviewProposal({
	branding,
	sourceReview,
	preparationFailed,
	noteOnly,
	retryBlocked,
	retryPreparation,
	inquiry,
	recoverTransfer,
	project,
	inputs,
	run,
	history,
	client,
	session,
	operations,
	locale,
	blocked,
	transferBlocked = blocked,
	current,
	generate,
	prepareExport,
	runLogo,
	acceptExport,
	askGenie,
	recheck,
}: {
	inquiry?: ReactNode;
	recoverTransfer?: boolean;
	branding: ReturnType<typeof useReportLogo>;
	sourceReview?: ReactNode;
	preparationFailed?: boolean;
	noteOnly?: boolean;
	retryBlocked?: boolean;
	retryPreparation?: () => void;
	project: Project;
	inputs: JsonObject;
	run: PlanningRun | null;
	history?: ReportHistory;
	client: PlannerClient;
	session: Session;
	operations: ReturnType<typeof usePlanningOperations>;
	locale: string;
	blocked: boolean;
	transferBlocked?: boolean;
	current: boolean;
	generate: (logo: string | null) => void;
	runLogo?: string | null | undefined;
	prepareExport?: (logo: string | null) => Promise<PlanningRun | undefined>;
	acceptExport?: (run: PlanningRun) => void;
	askGenie: (run: PlanningRun) => void;
	recheck: () => void;
}) {
	const scope = session.query_scope;
	const report = run?.result ? reportFromRun(run) : null;
	const selected = history?.selected != null;
	const earlierRun = selectedHistoryRun(history, project.id);
	const { logo, logoField, logoPending } = branding;
	const waiting = Boolean(
		run && ["queued", "running", "retry_wait"].includes(run.state),
	);
	const disabled =
		blocked || operations.busy || operations.checking || waiting || logoPending;
	const reportOnly = run?.result?.has_report_only_handoff === true;
	const transferable =
		(!selected || (earlierRun && !history?.readFailed && !history?.reading)) &&
		reportCanTransfer(run);

	const facts = selected ? [] : projectFacts(inputs, locale);
	const overviewSections =
		current && report
			? report.sections.filter(
					(section) =>
						[
							"pv",
							"energy",
							"existing-system",
							"retained-energy-baseline",
						].includes(section.id) ||
						section.id.startsWith("declared-equipment-demand"),
				)
			: [];
	const reportDescription = __(
		"Project inputs, layout, equipment and selection basis.",
		"linker-tools",
	);
	const showInquiry = Boolean(inquiry) && !selected;
	const inlineInquiry = showInquiry && !reportOnly;
	const draftTransfer = transferable && run && (
		<section className="sc-draft-transfer">
			{inlineInquiry ? (
				<h3>{__("Solution draft", "linker-tools")}</h3>
			) : (
				<h2>{__("Request a quotation", "linker-tools")}</h2>
			)}
			{!reportOnly && (
				<p className="sc-muted">
					{inlineInquiry
						? __(
								"Add these devices to your draft if you want to include other products in your inquiry.",
								"linker-tools",
							)
						: __(
								"The selected equipment and project details are included.",
								"linker-tools",
							)}
				</p>
			)}
			{selected && current && report && (
				<p className="sc-transfer-version">
					<strong>
						{sprintf(
							__(
								"Your inquiry uses the current report (revision %d).",
								"linker-tools",
							),
							run.revision,
						)}
					</strong>
					<ReportTime at={report.generated_at} locale={locale} />
				</p>
			)}
			<DraftTransferButton
				key={`${run.id}:${scope}`}
				run={run}
				client={client}
				scope={scope}
				operations={operations}
				reportOnly={reportOnly}
				reviewedSelection={inlineInquiry}
				current={current}
				blocked={transferBlocked}
				locale={locale}
				recheck={recheck}
			/>
		</section>
	);
	const historyPanel = history && (
		<ReportHistoryPanel
			history={history}
			earlierRun={earlierRun}
			client={client}
			scope={scope}
			locale={locale}
			recheck={recheck}
			askGenie={askGenie}
		/>
	);
	if (sourceReview && !selected) {
		return (
			<article
				className="sc-review sc-report-workspace"
				aria-label={project.title}
			>
				{sourceReview}
				{historyPanel}
			</article>
		);
	}
	if (showInquiry) {
		const ready = current && run?.state === "succeeded" && report !== null;
		return (
			<article
				className="sc-review sc-report-workspace"
				aria-label={project.title}
			>
				<InquiryExportBar
					client={client}
					scope={scope}
					project={project}
					locale={locale}
					run={ready ? run : null}
					prepare={prepareExport}
					runLogo={runLogo}
					accept={acceptExport}
					blocked={!ready || blocked || logoPending}
					logo={logo?.data ?? null}
					logoField={logoField}
					preview={(readPdf, disabled) =>
						ready && (
							<ReportPreview
								key={`${project.id}:${run.revision}:${scope}`}
								report={report}
								allowed={client.isCurrentScope(scope)}
								disabled={disabled}
								recheck={recheck}
								loadPdf={readPdf}
							/>
						)
					}
				>
					{ready ? (
						<ReportDownloads
							run={run}
							report={report}
							client={client}
							scope={scope}
							recheck={recheck}
							askGenie={() => askGenie(run)}
							extraActionsOnly
						>
							{({ actions, error }) => (
								<>
									{actions}
									{error}
								</>
							)}
						</ReportDownloads>
					) : noteOnly ? (
						<p>
							{__(
								"Choose a project direction to download a report.",
								"linker-tools",
							)}
						</p>
					) : preparationFailed ? (
						<div role="alert">
							<p>
								{__(
									"The report could not be generated. Please try again.",
									"linker-tools",
								)}
							</p>
							<button
								type="button"
								className="sc-button"
								disabled={retryBlocked}
								onClick={retryPreparation}
							>
								{__("Try again", "linker-tools")}
							</button>
						</div>
					) : (
						<p role="status">
							{__(
								"You can fill in your inquiry below while your PDF is being prepared.",
								"linker-tools",
							)}
						</p>
					)}
				</InquiryExportBar>
				{inquiry}
				{ready && (!reportOnly || recoverTransfer) && draftTransfer}
				<details className="sc-card sc-review-details">
					<summary>{__("Project report", "linker-tools")}</summary>

					{ready && <ReportBody report={report} />}
				</details>
				{historyPanel}
			</article>
		);
	}
	return (
		<article
			className="sc-review sc-report-workspace"
			aria-label={project.title}
		>
			<header className="sc-section-head">
				<div>
					<h1>{__("Ready to discuss", "linker-tools")}</h1>
					<p>
						{__(
							"The selected configuration stays with the report and inquiry.",
							"linker-tools",
						)}
					</p>
				</div>
			</header>
			{!selected &&
			(facts.length > 0 ||
				overviewSections.length > 0 ||
				report?.summary_cards?.length ||
				report?.monthly_chart) ? (
				<section className="sc-card sc-report-overview">
					<h2>{__("Project overview", "linker-tools")}</h2>
					{report && <ReportOverview report={report} />}
					{facts.length > 0 && <ProjectFacts facts={facts} />}
					{overviewSections.length > 0 && (
						<div lang={report?.locale}>
							{overviewSections.map((section) => (
								<details key={section.id} className="sc-review-details">
									<summary>{section.title}</summary>
									<ReportContent section={section} />
								</details>
							))}
						</div>
					)}
				</section>
			) : null}
			{!selected && run && !current && (
				<p className="sc-card sc-muted" role="status" data-report-outdated="">
					{__(
						"This report describes an earlier version of the project.",
						"linker-tools",
					)}
				</p>
			)}
			{!selected && (!report || !run) && (
				<section className="sc-card sc-report-create">
					<h2>
						<Icon name="report" />
						{__("Project report", "linker-tools")}
					</h2>
					<p className="sc-muted">{reportDescription}</p>
					{run && <p role="status">{runStateLabel(run.state, REPORT_TASK)}</p>}
					{run?.error && (
						<p role="alert">
							{__(
								"The report could not be generated. Please try again.",
								"linker-tools",
							)}
						</p>
					)}
					{logoField}
					<div className="sc-actions">
						<button
							type="button"
							className="sc-button sc-primary"
							disabled={disabled}
							onClick={() => generate(logo?.data ?? null)}
						>
							{__("Generate project report", "linker-tools")}
						</button>
					</div>
				</section>
			)}
			{selected && historyPanel}
			{report && run && (
				<ReportDownloads
					run={run}
					report={report}
					client={client}
					scope={scope}
					recheck={recheck}
					askGenie={() => askGenie(run)}
					suspended={selected}
				>
					{({ actions, materials, error }) => (
						<>
							{!selected && (
								<ReportItemSections report={report} materials={materials} />
							)}
							{(!selected || draftTransfer) && (
								<div
									className={selected ? "sc-card" : "sc-card sc-report-actions"}
								>
									{!selected && (
										<section className="sc-report-files">
											<h2>
												<Icon name="report" />
												{__("Project report", "linker-tools")}
											</h2>
											<p className="sc-muted">{reportDescription}</p>
											<div className="sc-report-file-info">
												<span className="sc-report-filetype" aria-hidden="true">
													PDF
												</span>
												<div>
													<p
														lang={report.locale}
														className="sc-report-filename"
													>
														{report.title}
													</p>
													<p className="sc-report-meta">
														{sprintf(
															__("Revision %d", "linker-tools"),
															run.revision,
														)}
													</p>
													{reportLanguageDiffers(report.locale, locale) && (
														<p className="sc-muted">
															{report.locale === "de"
																? __("Report language: German", "linker-tools")
																: __(
																		"Report language: English",
																		"linker-tools",
																	)}
														</p>
													)}
													<span className="sc-muted">
														<ReportTime
															at={report.generated_at}
															locale={locale}
														/>
													</span>
												</div>
											</div>
											<div className="sc-actions">
												{actions}
												{!report.sections.some(isReportItemSection) &&
													materials}
											</div>
											{error}
											{logoField}
											<button
												type="button"
												className="sc-button"
												disabled={disabled}
												onClick={() => generate(logo?.data ?? null)}
											>
												{reportLanguageDiffers(report.locale, locale)
													? locale.startsWith("de")
														? __("Generate report in German", "linker-tools")
														: __("Generate report in English", "linker-tools")
													: __("Update project report", "linker-tools")}
											</button>
										</section>
									)}
									{draftTransfer}
								</div>
							)}
						</>
					)}
				</ReportDownloads>
			)}
			{!selected && historyPanel}
		</article>
	);
}
