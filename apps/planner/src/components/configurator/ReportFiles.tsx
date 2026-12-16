import {
	useCallback,
	useEffect,
	useId,
	useRef,
	useState,
	type ReactNode,
} from "react";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { PlanningRun } from "../../data/planningProtocol.ts";
import type { PlanningReport } from "../../data/planningReport.ts";
import { ApiError } from "../../data/protocol.ts";
import { readObject } from "../../data/readProtocol.ts";
import { readReportFile } from "../../data/readReportFile.ts";
import { __ } from "../../i18n.ts";
import { ReportBody } from "./ReportSections.tsx";

function recheckReportAccess(cause: unknown, recheck: () => void) {
	if (
		cause instanceof ApiError &&
		([401, 403].includes(cause.status) || cause.code === "session_changed")
	)
		recheck();
}

export function ReportPreview({
	report,
	allowed,
	disabled = false,
	recheck,
	loadPdf,
}: {
	report: PlanningReport;
	allowed: boolean;
	disabled?: boolean;
	recheck: () => void;
	loadPdf: (signal: AbortSignal) => Promise<Blob | null>;
}) {
	const dialog = useRef<HTMLDialogElement>(null);
	const request = useRef<AbortController | null>(null);
	const objectUrl = useRef<string | null>(null);
	const [pdfUrl, setPdfUrl] = useState<string | null>(null);
	const [pdfFailed, setPdfFailed] = useState(false);
	const [open, setOpen] = useState(false);
	const name = useId();

	const releasePdf = useCallback(() => {
		request.current?.abort();
		request.current = null;
		if (objectUrl.current) URL.revokeObjectURL(objectUrl.current);
		objectUrl.current = null;
	}, []);
	useEffect(() => releasePdf, [releasePdf]);

	async function preparePdf() {
		if (request.current) return;
		const controller = new AbortController();
		request.current = controller;
		setPdfFailed(false);
		try {
			const blob = await loadPdf(controller.signal);
			if (controller.signal.aborted) return;
			if (blob) {
				objectUrl.current = URL.createObjectURL(blob);
				setPdfUrl(objectUrl.current);
			} else {
				setPdfFailed(true);
			}
		} catch (cause) {
			if (!controller.signal.aborted) {
				recheckReportAccess(cause, recheck);
				setPdfFailed(true);
			}
		} finally {
			if (request.current === controller) request.current = null;
		}
	}
	return (
		<>
			<button
				type="button"
				className="sc-button sc-report-preview-button"
				disabled={!allowed || disabled}
				onClick={() => {
					dialog.current?.showModal();
					setOpen(true);
					void preparePdf();
				}}
			>
				{__("Preview report", "linker-tools")}
			</button>
			<dialog
				ref={dialog}
				className="sc-report-dialog"
				aria-labelledby={name}
				onClose={() => {
					releasePdf();
					setOpen(false);
					setPdfUrl(null);
					setPdfFailed(false);
				}}
			>
				<header className="sc-section-head">
					<h2 id={name} lang={report.locale}>
						{report.title}
					</h2>
					<button
						type="button"
						className="sc-button"
						onClick={() => dialog.current?.close()}
					>
						{__("Close", "linker-tools")}
					</button>
				</header>
				<div className="sc-report-pdf">
					{pdfUrl && allowed ? (
						<>
							<a
								className="sc-button"
								href={pdfUrl}
								onClick={() =>
									window.linkerTrack?.("configurator_export_pdf", {
										export_type: "pdf",
									})
								}
								target="_blank"
								rel="noopener noreferrer"
							>
								{__("Open report PDF", "linker-tools")}
							</a>
							<p className="sc-muted">
								{__(
									"The PDF shows the original layout and any logo saved with this report.",
									"linker-tools",
								)}
							</p>
						</>
					) : pdfFailed || !allowed ? (
						<>
							<p role="alert">
								{__("The report PDF could not be opened.", "linker-tools")}
							</p>
							{allowed && (
								<button
									type="button"
									className="sc-button"
									onClick={() => void preparePdf()}
								>
									{__("Try again", "linker-tools")}
								</button>
							)}
						</>
					) : (
						<p role="status">{__("Preparing PDF…", "linker-tools")}</p>
					)}
				</div>
				<section
					className="sc-report-readable"
					aria-label={__("Report details", "linker-tools")}
				>
					<div className="sc-report-preview" lang={report.locale}>
						<p className="sc-muted">{report.subtitle}</p>
						{open && <ReportBody report={report} />}
					</div>
				</section>
			</dialog>
		</>
	);
}

export function ReportDownloads({
	run,
	report,
	client,
	scope,
	recheck,
	askGenie,
	extraActionsOnly = false,
	suspended = false,
	children,
}: {
	run: PlanningRun;
	report: PlanningReport;
	client: PlannerClient;
	scope: string;
	recheck: () => void;
	askGenie: () => void;
	extraActionsOnly?: boolean;
	suspended?: boolean;
	children?: (files: {
		actions: ReactNode;
		materials: ReactNode;
		error: ReactNode;
	}) => ReactNode;
}) {
	const [busy, setBusy] = useState(false),
		[error, setError] = useState(false);
	const attachments = run.result?.prepared_attachments
		? readObject(run.result.prepared_attachments)
		: null;
	const lifetime = useRef(0),
		flight = useRef<AbortController | null>(null),
		objectUrl = useRef<string | null>(null);
	useEffect(() => {
		lifetime.current++;
		setBusy(false);
		setError(false);
		return () => {
			lifetime.current++;
			flight.current?.abort();
			flight.current = null;
			if (objectUrl.current) URL.revokeObjectURL(objectUrl.current);
			objectUrl.current = null;
		};
	}, [run.id, scope, suspended]);
	function readPdf(signal: AbortSignal) {
		const file = readObject(run.result?.prepared_asset);
		return client.reportPdf(
			run.project_id,
			String(file.id),
			scope,
			signal,
			String(file.content_sha256),
		);
	}
	async function loadPreviewPdf(signal: AbortSignal) {
		const blob = await readPdf(signal);
		return client.isCurrentScope(scope) ? blob : null;
	}
	async function download(format: "pdf" | "materials" | "rules" | "series") {
		if (!run.result || busy || flight.current || !client.isCurrentScope(scope))
			return;
		const controller = new AbortController(),
			instance = lifetime.current;
		flight.current = controller;
		setBusy(true);
		setError(false);
		try {
			const { blob, filename } = await readReportFile(
				client,
				run,
				scope,
				report.locale,
				format,
				controller.signal,
			);
			if (instance !== lifetime.current || !client.isCurrentScope(scope))
				return;
			if (objectUrl.current) URL.revokeObjectURL(objectUrl.current);
			objectUrl.current = URL.createObjectURL(blob);
			const link = document.createElement("a");
			link.href = objectUrl.current;
			link.download = filename;
			link.click();
			if (format === "pdf" || format === "materials")
				window.linkerTrack?.("configurator_export_pdf", {
					export_type: format === "pdf" ? "pdf" : "csv",
				});
		} catch (cause) {
			if (instance !== lifetime.current) return;
			recheckReportAccess(cause, recheck);
			if (client.isCurrentScope(scope)) setError(true);
		} finally {
			if (flight.current === controller) flight.current = null;
			if (instance === lifetime.current) setBusy(false);
		}
	}
	const materials = Boolean(attachments?.bill_of_materials_csv) && (
		<button
			type="button"
			className="sc-button"
			disabled={busy || !client.isCurrentScope(scope)}
			onClick={() => void download("materials")}
		>
			{__("Download bill of materials (CSV)", "linker-tools")}
		</button>
	);
	const actions = (
		<>
			{!extraActionsOnly && (
				<>
					<ReportPreview
						key={`${run.id}:${scope}`}
						report={report}
						allowed={client.isCurrentScope(scope)}
						recheck={recheck}
						loadPdf={loadPreviewPdf}
					/>
					<button
						type="button"
						className="sc-button"
						disabled={busy || !client.isCurrentScope(scope)}
						onClick={() => void download("pdf")}
					>
						{__("Download PDF", "linker-tools")}
					</button>
				</>
			)}
			{Boolean(attachments?.country_rule_review_csv) && (
				<button
					type="button"
					className="sc-button"
					disabled={busy || !client.isCurrentScope(scope)}
					onClick={() => void download("rules")}
				>
					{__("Download country rule review (CSV)", "linker-tools")}
				</button>
			)}
			{Boolean(attachments?.pv_series_csv) && (
				<button
					type="button"
					className="sc-button"
					disabled={busy || !client.isCurrentScope(scope)}
					onClick={() => void download("series")}
				>
					{__("Download PV string intervals (CSV)", "linker-tools")}
				</button>
			)}
			<button
				type="button"
				className="sc-button"
				data-linker-genie-open
				data-linker-genie-planning={run.id}
				disabled={!client.isCurrentScope(scope)}
				onClick={askGenie}
			>
				{__("Ask Genie", "linker-tools")}
			</button>
		</>
	);
	const downloadError = error && (
		<p role="alert">
			{__("The file could not be downloaded. Try again.", "linker-tools")}
		</p>
	);
	return children ? (
		children({ actions, materials, error: downloadError })
	) : (
		<>
			<div className="sc-actions">
				{actions}
				{materials}
			</div>
			{downloadError}
		</>
	);
}
