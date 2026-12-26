import { useEffect, useEffectEvent, useRef, useState } from "react";
import { ApiError } from "../../data/protocol.ts";
import {
	configuratorReportSources,
	hasReportWiring,
	sharedDcReportRun,
} from "../../data/configuratorReportSources.ts";
import {
	readRun,
	runPending,
	waitForRunPoll,
	RUN_OPERATIONS,
	type PlanningRun,
} from "../../data/planningProtocol.ts";
import { readObject } from "../../data/readProtocol.ts";
import { isDirty, projectInputContract } from "../../domain/draft.ts";
import {
	authoredDiscoveryInputs,
	projectEquipmentScope,
} from "../../domain/currentCalculation.ts";
import { needsRoofExport } from "../../domain/roofExport.ts";
import { useReportLogo } from "./ReportLogo.tsx";
import type { ProjectEditor } from "./workbench.ts";
import type { ProjectResults } from "./useProjectResults.ts";

/** Bind an export to its saved revision, checking equipment and wiring before
 * allowing the report task. Reading history never starts a new report. */
export function useProposalPreparation(
	editor: ProjectEditor,
	results: ProjectResults,
	projectWritesBlocked: boolean,
	unconfirmedOperation: boolean,
	setPreparingReport: (busy: boolean) => void,
) {
	const {
		project,
		session,
		client,
		config,
		recheck,
		controller,
		step,
		setError,
		latest,
		operations,
	} = editor;
	const { draft } = controller;
	const {
		viewedReport,
		history,
		olderHistory,
		reportLocale,
		moreCurrentReports,
		reportId,
		reportRun,
		accepted,
		modelsUnavailable,
		admitted,
	} = results;
	const reportPreparation = useRef<AbortController | null>(null);
	const reportLogo = useRef<{
		project: string;
		runId: string;
		data: string | null;
	} | null>(null);
	const [noteOnlyRevision, setNoteOnlyRevision] = useState<number | null>(null);

	useEffect(() => {
		setPreparingReport(false);
		return () => {
			reportPreparation.current?.abort();
			reportPreparation.current = null;
		};
	}, [project.id, session.query_scope, setPreparingReport]);
	const branding = useReportLogo(!admitted, reportLogo.current?.data);
	async function generate(logo: string | null, showResult = true) {
		if (
			projectWritesBlocked ||
			unconfirmedOperation ||
			modelsUnavailable ||
			reportPreparation.current ||
			!latest.current
		)
			return;
		setError(null);
		const request = new AbortController();
		reportPreparation.current = request;
		setPreparingReport(true);
		const current = () =>
			!request.signal.aborted && client.isCurrentScope(session.query_scope);
		try {
			let saved = await controller.save();
			if (!saved || !current()) return;
			const { options: sources, pendingEquipmentCheck } =
				await configuratorReportSources({
					project: saved,
					pageSize: session.runtime.limits.max_page_size,
					query: (path, body, signal) =>
						client.query(path, body, session.query_scope, signal),
					signal: request.signal,
				});
			if (!current()) return;
			if (sharedDcReportRun(saved.inputs) && !sources.energy_run_id)
				throw new ApiError(409, "report_inputs_changed");
			const wiring = hasReportWiring(saved.inputs);
			const equipment = projectEquipmentScope(saved.inputs);
			let checkManualEquipment =
				!saved.inputs.equipment_candidate &&
				equipment === "system" &&
				!sources.equipment_run_id;
			if (checkManualEquipment && !wiring && sources.energy_run_id) {
				const energy = readRun(
					await client.query(
						"runs/read",
						{ schema_version: 1, run_id: sources.energy_run_id },
						session.query_scope,
						request.signal,
					),
					project.id,
					sources.energy_run_id,
				);
				checkManualEquipment = !energy.result?.equipment_binding;
			}
			if (
				((wiring && equipment !== "products") || checkManualEquipment) &&
				!sources.equipment_run_id
			) {
				const readCheck = async (id: string) =>
					readRun(
						await client.query(
							"runs/read",
							{ schema_version: 1, run_id: id },
							session.query_scope,
							request.signal,
						),
						project.id,
						id,
						RUN_OPERATIONS["runs/check-equipment"],
					);
				let run: PlanningRun;
				if (pendingEquipmentCheck) {
					run = await readCheck(pendingEquipmentCheck);
				} else {
					const checked = await operations.start("runs/check-equipment", {
						expected_revision: saved.revision,
						input_contract: projectInputContract,
						inputs: authoredDiscoveryInputs(saved.inputs),
					});
					if (!current() || checked?.path !== "runs/check-equipment") return;
					saved = checked.project;
					run = checked.run;
				}
				while (runPending(run.state)) {
					await waitForRunPoll(request.signal);
					run = await readCheck(run.id);
				}
				if (!current()) return;
				if (
					run.revision !== saved.revision ||
					run.manifest.input_sha256 !== saved.input_sha256 ||
					run.state !== "succeeded" ||
					!run.result ||
					(wiring && readObject(run.result.assessment).pv_electrical == null)
				)
					throw new ApiError(
						422,
						wiring
							? "report_wiring_check_failed"
							: "equipment_selection_changed",
					);
				sources.equipment_run_id = run.id;
			}
			if (
				!readObject(saved.inputs.brief ?? {}).system_scope &&
				equipment === "none" &&
				!sources.energy_run_id &&
				!sources.pv_run_id &&
				!sources.equipment_run_id
			) {
				setNoteOnlyRevision(saved.revision);
				return;
			}
			const reply = await operations.start("runs/report", {
				expected_revision: saved.revision,
				options: {
					locale: config.locale.startsWith("de") ? "de" : "en",
					...sources,
					logo,
				},
			});
			if (reply?.path === "runs/report" && current()) {
				reportLogo.current = {
					project: project.id,
					runId: reply.run.id,
					data: logo,
				};
				if (showResult) accepted(reply.run);
				return reply.run;
			}
		} catch (cause) {
			if (!current()) return;
			if (
				cause instanceof ApiError &&
				([401, 403].includes(cause.status) || cause.code === "session_changed")
			)
				recheck();
			else setError(cause);
		} finally {
			if (reportPreparation.current === request) {
				reportPreparation.current = null;
				setPreparingReport(false);
			}
		}
	}
	const reviewPermissions = Boolean(
		step === "review" &&
		viewedReport === null &&
		draft &&
		needsRoofExport(draft.history.current),
	);
	const prepareReviewReport = useEffectEvent(() => {
		void generate(branding.logo?.data ?? null);
	});
	const reviewAttempt = useRef<string | null>(null);
	const reviewRevision = draft
		? draft.baseline.revision + Number(isDirty(draft))
		: null;

	useEffect(() => {
		if (
			reviewPermissions ||
			step !== "review" ||
			viewedReport !== null ||
			!draft ||
			reviewRevision === null ||
			projectWritesBlocked ||
			unconfirmedOperation ||
			modelsUnavailable ||
			controller.failed ||
			!history.isSuccess ||
			(reportId !== null &&
				!isDirty(draft) &&
				(!reportRun || reportRun.revision === draft.baseline.revision)) ||
			reviewAttempt.current === reportLocale + ":" + reviewRevision
		)
			return;
		if (!isDirty(draft) && moreCurrentReports) {
			if (!olderHistory.isFetching && !olderHistory.isError)
				void olderHistory.fetchNextPage();
			return;
		}
		reviewAttempt.current = reportLocale + ":" + reviewRevision;
		prepareReviewReport();
	}, [
		reviewPermissions,
		step,
		viewedReport,
		reviewRevision,
		reportLocale,
		moreCurrentReports,
		olderHistory.isFetching,
		olderHistory.isError,
		history.data,
		projectWritesBlocked,
		unconfirmedOperation,
		modelsUnavailable,
		controller.failed,
		history.isSuccess,
		reportId,
		reportRun,
		draft,
	]);

	return {
		reviewPermissions,
		generate,
		branding,
		reviewAttempt,
		reportLogo,
		noteOnlyRevision,
	};
}
export type ProposalPreparation = ReturnType<typeof useProposalPreparation>;
