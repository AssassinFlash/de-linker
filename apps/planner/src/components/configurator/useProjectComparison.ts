import { BuyerTrace, cancelled } from "../../data/buyerOutcome.ts";
import { useEffect, useEffectEvent, useRef } from "react";
import { ApiError, type Project } from "../../data/protocol.ts";
import {
	readRunInputs,
	type PlanningRun,
} from "../../data/planningProtocol.ts";
import { readEquipmentProducts } from "../../data/equipmentProducts.ts";
import type { EquipmentCandidate } from "../../data/equipmentSearch.ts";
import { isDirty, projectInputContract, sameJson } from "../../domain/draft.ts";
import {
	authoredDiscoveryInputs,
	needsComparisonModels,
	restoreComparisonModels,
	sameEquipmentDemand,
} from "../../domain/currentCalculation.ts";
import { projectCandidate } from "../../data/projectCandidate.ts";
import { needsPreliminaryComparison } from "./HomepageDemand.tsx";
import type {
	ProjectEditor,
	ChangeProject,
	Navigate,
	SystemRequest,
} from "./workbench.ts";
import type { ProjectResults } from "./useProjectResults.ts";

/** Reuse saved comparisons only while their demand and model preferences still match. */
export function useProjectComparison(
	editor: ProjectEditor,
	results: ProjectResults,
	{
		blocked,
		coordinatesValid,
		systemRequest,
		setSystemRequest,
		comparePreliminary,
		edit,
		navigate,
		showStep,
		setSelecting,
	}: {
		blocked: boolean;
		coordinatesValid: boolean;
		systemRequest: SystemRequest;
		setSystemRequest: (request: SystemRequest) => void;
		comparePreliminary: ((project: Project) => void) | undefined;
		edit: ChangeProject;
		navigate: Navigate;
		showStep: Navigate;
		setSelecting: (busy: boolean) => void;
	},
) {
	const {
		project,
		session,
		client,
		controller,
		guided,
		step,
		latest,
		lifetime,
		operations,
		setError,
	} = editor;
	const { draft } = controller;
	const {
		history,
		searchId,
		search,
		oldRevision,
		recordedInputs,
		comparisonInputs,
		accepted,
		modelsUnavailable,
		setReplacedSearch,
		setSubmittedSearch,
		setSubmittedReport,
	} = results;
	const checkingSystem = systemRequest !== null;
	const failedRevision = useRef<BuyerTrace | null>(null);
	useEffect(
		() => () => {
			failedRevision.current = null;
		},
		[project.id, session.query_scope],
	);
	const checkCurrentComparison = useEffectEvent(async () => {
		const current = latest.current;
		if (!current) return;
		const run = search.data;
		const frozen = oldRevision ? recordedInputs.data : current.baseline.inputs;
		if (run && !frozen) return;
		setSystemRequest(null);
		if (!run && systemRequest === "existing") return;
		const inputs = current.history.current;
		if (run) {
			if (run.revision === current.baseline.revision && !isDirty(current)) {
				setReplacedSearch(null);
				return;
			}
			const saved = frozen!;
			const authored =
				comparisonInputs && needsComparisonModels(inputs)
					? restoreComparisonModels(inputs, comparisonInputs)
					: inputs;
			const settingsChanged =
				!authored.equipment_candidate &&
				["equipment_setup", "equipment_plant_setup"].some(
					(key) => !sameJson(authored[key] ?? null, saved[key] ?? null),
				);
			if (!settingsChanged && sameEquipmentDemand(authored, saved)) {
				setReplacedSearch(null);
				return;
			}
			setReplacedSearch(run.id);
		}
		if (comparePreliminary && needsPreliminaryComparison(inputs)) {
			const instance = lifetime.current;
			const saved = await controller.save();
			if (
				saved &&
				instance === lifetime.current &&
				location.hash === "#sc-system" &&
				client.isCurrentScope(session.query_scope)
			)
				comparePreliminary(saved);
		} else if (run) await compare();
	});
	useEffect(() => {
		if (
			step === "system" &&
			checkingSystem &&
			history.isSuccess &&
			(!searchId || search.isSuccess) &&
			(!oldRevision || recordedInputs.isSuccess) &&
			!modelsUnavailable &&
			!blocked
		)
			void checkCurrentComparison();
	}, [
		step,
		checkingSystem,
		history.isSuccess,
		searchId,
		search.isSuccess,
		oldRevision,
		recordedInputs.isSuccess,
		modelsUnavailable,
		blocked,
	]);

	async function saveGuidedSelection(attempt?: BuyerTrace) {
		const instance = lifetime.current;
		const retry = !attempt && failedRevision.current;
		const trace =
			attempt || retry || new BuyerTrace(client, session.query_scope);
		if (retry) trace.record("revision", "retry");
		let failure: unknown;
		const saved = await controller.save((cause) => {
			failure = cause;
		});
		if (
			instance !== lifetime.current ||
			!client.isCurrentScope(session.query_scope) ||
			cancelled(failure)
		)
			return false;
		if (!saved) {
			failedRevision.current = trace;
			trace.record("revision", "failed", failure);
			trace.record("selection", "failed", failure);
			return false;
		}
		failedRevision.current = null;
		if (retry) {
			trace.record("revision", "recovered");
			trace.record("selection", "recovered");
		} else if (!attempt) trace.record("selection", "ok");
		setSubmittedReport(null);
		showStep("review");
		return true;
	}
	async function compare() {
		if (blocked || modelsUnavailable || !latest.current || !coordinatesValid)
			return;
		setError(null);
		const instance = lifetime.current;
		const fromChapter = location.hash;
		const reply = await operations.start("runs/find-equipment", {
			expected_revision: latest.current.baseline.revision,
			input_contract: projectInputContract,
			inputs: authoredDiscoveryInputs(latest.current.history.current),
		});
		if (
			reply?.path === "runs/find-equipment" &&
			instance === lifetime.current &&
			client.isCurrentScope(session.query_scope)
		) {
			accepted(reply.run);
			if (step !== "system" && location.hash === fromChapter)
				navigate("system");
		}
	}
	const startGuidedComparison = useEffectEvent(() => {
		void compare();
	});
	const guidedComparisonStarted = useRef(false);
	useEffect(() => {
		if (
			!guided ||
			step !== "system" ||
			!draft ||
			blocked ||
			modelsUnavailable ||
			!history.isSuccess ||
			searchId !== null ||
			guidedComparisonStarted.current
		)
			return;
		guidedComparisonStarted.current = true;
		startGuidedComparison();
	}, [
		guided,
		step,
		draft,
		blocked,
		modelsUnavailable,
		history.isSuccess,
		searchId,
	]);

	async function select(
		candidate: EquipmentCandidate,
		run: PlanningRun,
		trace: BuyerTrace,
	) {
		if (
			blocked ||
			modelsUnavailable ||
			!latest.current ||
			run.project_id !== project.id
		)
			return false;
		setSelecting(true);
		setError(null);
		const snapshot = latest.current.history.current,
			instance = lifetime.current;
		let checkedReads = false;
		try {
			const [products, frozen] = await Promise.all([
				trace.check("products", () =>
					client
						.query(
							"products/current",
							{ schema_version: 1 },
							session.query_scope,
							undefined,
							trace,
						)
						.then(readEquipmentProducts),
				),
				trace.check("inputs", () =>
					client
						.query(
							"runs/inputs",
							{ schema_version: 1, project_id: project.id, run_id: run.id },
							session.query_scope,
							undefined,
							trace,
						)
						.then((raw) => readRunInputs(raw, run)),
				),
			]);
			if (
				instance !== lifetime.current ||
				!client.isCurrentScope(session.query_scope)
			)
				return false;
			checkedReads = true;
			const authoredSnapshot =
				comparisonInputs && needsComparisonModels(snapshot)
					? restoreComparisonModels(snapshot, comparisonInputs)
					: snapshot;
			const next = projectCandidate(
				authoredSnapshot,
				frozen,
				products,
				candidate,
				run.id,
			);
			if (
				!latest.current ||
				!sameJson(latest.current.history.current, snapshot)
			)
				throw new ApiError(409, "equipment_selection_changed");
			if (!edit(() => next))
				throw new ApiError(409, "equipment_selection_changed");
			setSubmittedSearch(run.id);
			if (guided) return await saveGuidedSelection(trace);
			return true;
		} catch (cause) {
			if (
				instance === lifetime.current &&
				client.isCurrentScope(session.query_scope) &&
				!cancelled(cause)
			) {
				if (
					checkedReads &&
					cause instanceof ApiError &&
					cause.code === "product_evidence_changed"
				)
					trace.record("products", "failed", cause);
				setError(cause);
				throw cause;
			}
			return false;
		} finally {
			if (instance === lifetime.current) setSelecting(false);
		}
	}

	return { saveGuidedSelection, compare, select };
}
export type ProjectComparison = ReturnType<typeof useProjectComparison>;
