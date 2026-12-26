import { profileDateFormat } from "../ProfileCurve.tsx";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { PlanningRun, RunSummary } from "../../data/planningProtocol.ts";
import { reportFromRun } from "../../data/planningReport.ts";
import { __, sprintf } from "../../i18n.ts";
import { ReportDownloads } from "./ReportFiles.tsx";
import { isReportItemSection, ReportItemSections } from "./ReportSections.tsx";

export interface ReportHistory {
	items: readonly RunSummary[];
	selected: string | null;
	select: (id: string | null) => void;
	run: PlanningRun | null;
	reading: boolean;
	readFailed: boolean;
	unavailable: boolean;
	retryRead: () => void;
	hasMore: boolean;
	loading: boolean;
	loadFailed: boolean;
	loadMore: () => void;
}

/** A report id identifies the frozen calculation even when two runs share a project revision. */
export function selectedHistoryRun(
	history: ReportHistory | undefined,
	projectId: string,
) {
	const run = history?.run;
	return run?.state === "succeeded" &&
		run.result &&
		run.id === history?.selected &&
		run.project_id === projectId
		? run
		: null;
}

export function ReportTime({ at, locale }: { at: string; locale: string }) {
	return (
		<time dateTime={at}>
			{profileDateFormat(locale).format(new Date(at))} UTC
		</time>
	);
}

export function ReportHistoryPanel({
	history,
	earlierRun,
	client,
	scope,
	locale,
	recheck,
	askGenie,
}: {
	history: ReportHistory;
	earlierRun: PlanningRun | null;
	client: PlannerClient;
	scope: string;
	locale: string;
	recheck: () => void;
	askGenie: (run: PlanningRun) => void;
}) {
	const selected = history.selected !== null;
	const earlierReport = earlierRun ? reportFromRun(earlierRun) : null;
	return (
		(selected ||
			history.items.length > 0 ||
			history.hasMore ||
			history.loading ||
			history.loadFailed) && (
			<section
				className="sc-card sc-report-history"
				aria-label={__("Calculation history", "linker-tools")}
			>
				<h2>{__("Calculation history", "linker-tools")}</h2>
				<div className="sc-report-versions">
					{history.items.map((item) => (
						<button
							type="button"
							className="sc-button"
							key={item.id}
							aria-pressed={history.selected === item.id}
							disabled={!client.isCurrentScope(scope)}
							onClick={() =>
								history.select(history.selected === item.id ? null : item.id)
							}
						>
							<strong>
								{sprintf(__("Revision %d", "linker-tools"), item.revision)}
							</strong>
							<ReportTime
								at={new Date(item.created_at * 1000).toISOString()}
								locale={locale}
							/>
						</button>
					))}
					{selected && (
						<button
							type="button"
							className="sc-button"
							disabled={!client.isCurrentScope(scope)}
							onClick={() => history.select(null)}
						>
							{__("Close", "linker-tools")}
						</button>
					)}
					{history.hasMore && !history.loadFailed && (
						<button
							type="button"
							className="sc-button"
							disabled={history.loading || !client.isCurrentScope(scope)}
							onClick={history.loadMore}
						>
							{__("Earlier calculations", "linker-tools")}
						</button>
					)}
				</div>
				{history.loading && (
					<p role="status">
						{__("Reading saved calculation results…", "linker-tools")}
					</p>
				)}
				{history.loadFailed && (
					<div role="alert">
						<p>
							{__(
								"Saved calculation history could not be refreshed.",
								"linker-tools",
							)}
						</p>
						<button
							type="button"
							className="sc-button"
							disabled={history.loading || !client.isCurrentScope(scope)}
							onClick={history.loadMore}
						>
							{__("Try again", "linker-tools")}
						</button>
					</div>
				)}
				{history.reading && (
					<p role="status">
						{__("Reading the saved calculation…", "linker-tools")}
					</p>
				)}
				{selected &&
					(history.unavailable ||
						(history.run &&
							!earlierRun &&
							!history.reading &&
							!history.readFailed)) && (
						<p role="alert">
							{__(
								"The saved calculation details could not be verified for this response.",
								"linker-tools",
							)}
						</p>
					)}
				{history.readFailed && (
					<div role="alert">
						<p>
							{__(
								"The selected calculation could not be refreshed. Any visible state is the last confirmed response.",
								"linker-tools",
							)}
						</p>
						<button
							type="button"
							className="sc-button"
							disabled={!client.isCurrentScope(scope)}
							onClick={history.retryRead}
						>
							{__("Refresh calculation status", "linker-tools")}
						</button>
					</div>
				)}
				{earlierRun && earlierReport && (
					<>
						<h3 lang={earlierReport.locale}>{earlierReport.title}</h3>
						<p className="sc-report-meta">
							{sprintf(__("Revision %d", "linker-tools"), earlierRun.revision)}{" "}
							· <ReportTime at={earlierReport.generated_at} locale={locale} />
						</p>
						<ReportDownloads
							run={earlierRun}
							report={earlierReport}
							client={client}
							scope={scope}
							recheck={recheck}
							askGenie={() => askGenie(earlierRun)}
						>
							{({ actions, materials, error }) => (
								<>
									<ReportItemSections
										report={earlierReport}
										heading="h4"
										materials={materials}
									/>
									<div className="sc-actions">
										{actions}
										{!earlierReport.sections.some(isReportItemSection) &&
											materials}
									</div>
									{error}
								</>
							)}
						</ReportDownloads>
					</>
				)}
			</section>
		)
	);
}
