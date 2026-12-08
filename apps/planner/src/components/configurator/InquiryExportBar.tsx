import { useEffect, useRef, useState, type ReactNode } from "react";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import {
	readRun,
	runPending,
	waitForRunPoll,
	type PlanningRun,
} from "../../data/planningProtocol.ts";
import { REPORT_TASK, reportFromRun } from "../../data/planningReport.ts";
import { readReportFile } from "../../data/readReportFile.ts";
import type { Project } from "../../data/protocol.ts";
import { __ } from "../../i18n.ts";

export function InquiryExportBar({
	project,
	run,
	scope,
	client,
	locale,
	prepare,
	accept,
	logoField,
	logo,
	runLogo,
	blocked,
	preview,
	children,
}: {
	project: Project;
	run?: PlanningRun | null;
	scope: string;
	client: PlannerClient;
	locale: string;
	prepare?:
		((logo: string | null) => Promise<PlanningRun | undefined>) | undefined;
	accept?: ((completed: PlanningRun) => void) | undefined;
	logo: string | null;
	runLogo?: string | null | undefined;
	logoField: ReactNode;
	blocked: boolean;
	preview?: (
		readPdf: (signal: AbortSignal) => Promise<Blob | null>,
		disabled: boolean,
	) => ReactNode;
	children?: ReactNode;
}) {
	const saved = useRef<{
			run: PlanningRun;
			logo: string | null;
			sourceRunId: string | null;
		} | null>(null),
		flight = useRef<AbortController | null>(null),
		objectUrl = useRef<string | null>(null);
	const [busy, setBusy] = useState(false),
		[failed, setFailed] = useState(false);
	useEffect(
		() => () => {
			flight.current?.abort();
			if (objectUrl.current) URL.revokeObjectURL(objectUrl.current);
		},
		[project.id, scope],
	);
	async function readFile(format: "pdf" | "materials", signal: AbortSignal) {
		if (blocked || !client.isCurrentScope(scope)) return null;
		const lang = locale.startsWith("de") ? "de" : "en";
		const cached = saved.current;
		const cachedReview =
			cached &&
			cached.run.project_id === project.id &&
			cached.run.revision === project.revision &&
			reportFromRun(cached.run).locale === lang &&
			(!run || cached.run.id === run.id || cached.sourceRunId === run.id);
		const original =
			run?.revision === project.revision &&
			(runLogo === undefined ? !logo : runLogo === logo) &&
			reportFromRun(run).locale === lang
				? run
				: null;
		let source = cachedReview
			? cached.logo === logo
				? cached.run
				: null
			: original;
		const prepared = !source;
		if (!source) source = (await prepare?.(logo)) ?? null;
		if (
			!source ||
			source.project_id !== project.id ||
			source.revision !== project.revision
		)
			throw Error("report_revision");
		while (runPending(source.state)) {
			await waitForRunPoll(signal);
			source = readRun(
				await client.query(
					"runs/read",
					{ schema_version: 1, run_id: source.id },
					scope,
					signal,
				),
				project.id,
				source.id,
				REPORT_TASK,
			);
		}
		if (source.state !== "succeeded" || !client.isCurrentScope(scope))
			throw Error("report_unavailable");
		const file = await readReportFile(
			client,
			source,
			scope,
			lang,
			format,
			signal,
		);
		if (signal.aborted || !client.isCurrentScope(scope)) return null;
		saved.current = { run: source, logo, sourceRunId: run?.id ?? null };
		if (prepared) accept?.(source);
		return file;
	}
	async function readPreview(signal: AbortSignal) {
		return (await readFile("pdf", signal))?.blob ?? null;
	}
	async function download(format: "pdf" | "materials") {
		if (blocked || flight.current || !client.isCurrentScope(scope)) return;
		const request = new AbortController();
		flight.current = request;
		setBusy(true);
		setFailed(false);
		try {
			const file = await readFile(format, request.signal);
			if (!file) return;
			if (objectUrl.current) URL.revokeObjectURL(objectUrl.current);
			objectUrl.current = URL.createObjectURL(file.blob);
			const link = document.createElement("a");
			link.href = objectUrl.current;
			link.download = file.filename;
			link.click();
		} catch {
			if (!request.signal.aborted) setFailed(true);
		} finally {
			if (flight.current === request) {
				flight.current = null;
				setBusy(false);
			}
		}
	}
	return (
		<section
			className="sc-card sc-export-strip"
			aria-label={__("Project report", "linker-tools")}
		>
			{logoField}
			<div className="sc-actions">
				<button
					type="button"
					className="sc-button btn-secondary"
					disabled={blocked || busy}
					onClick={() => void download("pdf")}
				>
					{__("Download PDF", "linker-tools")}
				</button>
				<button
					type="button"
					className="sc-button btn-secondary"
					disabled={blocked || busy}
					onClick={() => void download("materials")}
				>
					{__("Download bill of materials (CSV)", "linker-tools")}
				</button>
				{preview?.(readPreview, blocked || busy)}
				{children}
				{busy && (
					<p role="status">
						{__("Preparing planning report…", "linker-tools")}
					</p>
				)}
				{failed && (
					<p role="alert">
						{__(
							"The report could not be generated. Please try again.",
							"linker-tools",
						)}
					</p>
				)}
			</div>
		</section>
	);
}
