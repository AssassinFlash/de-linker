import {
	useCallback,
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from "react";
import type { Configuration } from "../../data/config.ts";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { DraftStore } from "../../data/DraftStore.ts";
import type { Project, Session } from "../../data/protocol.ts";
import {
	measurePlannerChrome,
	revealHashTarget,
} from "../../data/measurePlannerChrome.ts";
import { useProjectDraft } from "../../data/useProjectDraft.ts";
import { usePlanningOperations } from "../../data/usePlanningOperations.ts";
import type { ReportOptions } from "../../data/planningReport.ts";
import { isDirty, projectInputContract } from "../../domain/draft.ts";
import { authoredCalculationInputs } from "../../domain/currentCalculation.ts";
import { emptyBrief, readBrief } from "../../domain/brief.ts";
import { equipmentDraft } from "../../domain/equipment.ts";
import { hasPlant, readPlantDraft } from "../../domain/equipmentPlant.ts";
import { takeRoofImageryConsent } from "../../data/roofImageryConsent.ts";
import { readPvPlantStringPlan } from "../../domain/pvPlantStrings.ts";
import {
	PLANNER_NAVIGATION,
	replacePlannerLocation,
} from "../../data/plannerLocation.ts";
import { hasStorageToExclude } from "../../domain/storageScope.ts";
import { SavedProjectDetails } from "./SavedProjectDetails.tsx";
import type { SystemComparison } from "./SystemOptions.tsx";
import { SolarInstallation } from "./SolarInstallation.tsx";
import { PlantPvStringSetup } from "../equipment/PlantPvStringSetup.tsx";
import {
	PvStringSetup,
	type StringEditBlock,
} from "../equipment/PvStringSetup.tsx";
import { confirmedBatteries } from "../energy/calculation.ts";
import { ProjectEnergy } from "./ProjectEnergy.tsx";
import { activePvGeometry, checkPvWeather } from "../../domain/solarSetup.ts";
import { __, sprintf } from "../../i18n.ts";
import {
	isRoofLocation,
	projectChapter,
	type ProjectChapter as Step,
} from "./ProjectNavigation.tsx";
import { useProjectResults } from "./useProjectResults.ts";
import { useProjectEdits } from "./useProjectEdits.ts";
import { useProjectComparison } from "./useProjectComparison.ts";
import { useProposalPreparation } from "./useProposalPreparation.ts";
import { ProjectControls } from "./ProjectControls.tsx";
import { ProjectReview } from "./ProjectReview.tsx";
import { ProjectSystems } from "./ProjectSystems.tsx";
import { ProjectSummary } from "./ProjectSummary.tsx";
import { projectRecovery } from "./projectRecovery.ts";
import type { ProjectEditor } from "./workbench.ts";
import type { ProjectPage } from "./projectPage.ts";
import { isStorageOnly, isPvOnly } from "../../domain/energyScenario.ts";

function initialStep(): Step {
	return projectChapter(new URL(location.href));
}

export default function ProjectWorkbench({
	project,
	session,
	client,
	store,
	config,
	recheck,
	close,
	comparePreliminary,
	recoveryScopes,
	recoveryChecking = false,
	recoveryFailed = false,
}: {
	project: Project;
	session: Session;
	client: PlannerClient;
	store: DraftStore;
	config: Configuration;
	recheck: () => void;
	close: () => boolean;
	comparePreliminary?: (project: Project) => void;
	recoveryScopes?: readonly string[] | undefined;
	recoveryChecking?: boolean;
	recoveryFailed?: boolean;
}) {
	const controller = useProjectDraft(project, session, client, store, recheck);
	const { draft, acknowledgeProject } = controller;
	const params = new URL(location.href).searchParams;
	const guided =
		params.get("guided") === "inquiry" && params.get("project") === project.id;
	const [editingEquipment, setEditingEquipment] = useState(false);

	const [requestedStep, setStep] = useState<Step>(initialStep);
	const currentInputs = draft?.history.current;
	const step =
		currentInputs &&
		isPvOnly(currentInputs) &&
		hasStorageToExclude(currentInputs)
			? "project"
			: requestedStep === "solar" &&
				  currentInputs &&
				  isStorageOnly(currentInputs)
				? "energy"
				: requestedStep;
	const [systemRequest, setSystemRequest] = useState<
		"existing" | "navigation" | null
	>(() => (step === "system" ? "existing" : null));
	const checkingSystem = systemRequest !== null;
	useEffect(() => {
		if (!guided) return;
		const restore = () => {
			if (new URL(location.href).searchParams.get("project") === project.id) {
				const restored = initialStep();
				setSystemRequest(restored === "system" ? "existing" : null);
				setStep(restored);
			}
		};
		window.addEventListener("popstate", restore);
		return () => window.removeEventListener("popstate", restore);
	}, [guided, project.id]);
	const main = useRef<HTMLElement>(null);
	const energyReady = Boolean(draft && step === "energy");
	useEffect(() => {
		if (!energyReady || location.hash !== "#sc-energy") return;
		const root = main.current?.closest<HTMLElement>("[data-linker-planner]");
		if (root) {
			measurePlannerChrome(root);
			revealHashTarget(root);
		}
	}, [energyReady]);
	const workbench = useRef<HTMLDivElement>(null);
	const [assessmentPending, setAssessmentPending] = useState(false);
	const [energyValid, setEnergyValid] = useState(true);
	const [installationValid, setInstallationValid] = useState(true);
	const [coordinatesValid, setCoordinatesValid] = useState(true);

	// Keep an opened editor mounted for pending file reads and partially entered
	// values. Roof-only visits must not read private interval assets.
	const [energyOpened, setEnergyOpened] = useState(false);
	useEffect(() => {
		if (step === "energy") setEnergyOpened(true);
	}, [step]);
	const [roofEditing, setRoofEditing] = useState(false);
	const [importOpen, setImportOpen] = useState(false);
	const [navigationRefused, setNavigationRefused] = useState(false);
	const [sharedDcValid, setSharedDcValid] = useState(true);
	const profileGuard = useRef<() => boolean>(() => true);
	const registerProfileGuard = useCallback((guard: () => boolean) => {
		profileGuard.current = guard;
	}, []);
	const [wiringValidity, setWiringValidity] = useState<
		Record<string, "ready" | "invalid" | NonNullable<StringEditBlock>>
	>({});
	const wiringInputs = draft?.history.current;
	const wiringPlant =
		step === "solar" && wiringInputs && hasPlant(wiringInputs)
			? readPlantDraft(wiringInputs)
			: null;
	const wiringIds = wiringPlant?.units.map((unit) => unit.id).join(",") ?? "";
	const wiringCallbacks = useMemo(
		() =>
			Object.fromEntries(
				["", ...wiringIds.split(",").filter(Boolean)].map((id) => [
					id,
					(canLeave: boolean, editBlock: StringEditBlock) => {
						const status = canLeave ? "ready" : (editBlock ?? "invalid");
						setWiringValidity((state) =>
							state[id] === status ? state : { ...state, [id]: status },
						);
					},
				]),
			),
		[wiringIds],
	);
	const wiringStates = (wiringPlant?.units.map((unit) => unit.id) ?? [""]).map(
		(id) => wiringValidity[id],
	);
	const invalidInput =
		!installationValid ||
		!energyValid ||
		!sharedDcValid ||
		wiringStates.includes("invalid");
	const missingModules = wiringStates.includes("selection");
	const navigationBlocked =
		invalidInput ||
		missingModules ||
		wiringStates.includes("pending") ||
		roofEditing ||
		importOpen;
	function mayLeave() {
		if (assessmentPending) return false;
		if (!client.isCurrentScope(session.query_scope) || !profileGuard.current())
			return false;
		if (!navigationBlocked) return true;
		setNavigationRefused(true);
		const target = main.current?.querySelector<HTMLElement>(
			invalidInput
				? '[aria-invalid="true"]:not(summary)'
				: missingModules
					? 'summary[aria-invalid="true"]'
					: '[aria-invalid="true"]',
		);
		for (
			let details = target?.parentElement?.closest("details");
			details;
			details = details.parentElement?.closest("details")
		)
			details.open = true;
		target?.focus();
		return false;
	}
	// Opening a saved project is a chapter transition too. Its editor mounts
	// only after the local draft has loaded and replaced the project list.
	const ready = Boolean(draft);
	const lastStep = useRef<Step | null>(
		location.hash === "#sc-project" ? null : step,
	);
	useLayoutEffect(() => {
		if (!ready || lastStep.current === step) return;
		const opening = lastStep.current === null;
		lastStep.current = step;
		main.current?.focus({ preventScroll: true });
		workbench.current?.scrollIntoView?.({
			block: "start",
			behavior: opening ? "instant" : "auto",
		});
	}, [ready, step]);
	const [error, setError] = useState<unknown>(null);
	const [selecting, setSelecting] = useState(false);
	const [preparingReport, setPreparingReport] = useState(false);
	const [comparison, setComparison] = useState<SystemComparison | null>(null);
	const latest = useRef(draft);
	latest.current = draft;
	const lifetime = useRef(0);

	useEffect(() => {
		lifetime.current++;
		return () => {
			lifetime.current++;
		};
	}, [project.id, session.query_scope]);
	const operations = usePlanningOperations({
		projectId: project.id,
		session,
		client,
		recheck,
		recoveryScopes,
		recoveryChecking,
		confirmedBatteryIds: confirmedBatteries(
			draft?.baseline.inputs ?? project.inputs,
		),
		acknowledgeProject,
	});

	const editor: ProjectEditor = {
		project,
		config,
		client,
		session,
		recheck,
		guided,
		step,
		controller,
		operations,
		latest,
		lifetime,
		setError,
	};
	const results = useProjectResults(editor, checkingSystem, setStep);
	const {
		admitted,
		olderHistory,
		firstCursor,
		energy,
		latestRuns,
		comparisonInputs,
		modelsUnavailable,
		accepted,
		setViewedReport,
		setGenieReportId,
		roofGeneration,
		submittedDc,
	} = results;
	const projectWritesBlocked =
		!admitted ||
		recoveryChecking ||
		recoveryFailed ||
		controller.busy ||
		selecting ||
		preparingReport ||
		operations.busy ||
		operations.checking ||
		operations.storageFailed ||
		controller.recoveries.length > 0 ||
		Boolean(draft?.conflict);
	const unconfirmedOperation = operations.records.some(
		(r) => r.resultId === null,
	);
	const independentlyBlocked = projectWritesBlocked || Boolean(draft?.pending);
	const blocked = independentlyBlocked || unconfirmedOperation;

	const { edit, editHistory, editWiring, requestedRoofSave } = useProjectEdits(
		editor,
		comparisonInputs,
		projectWritesBlocked,
		unconfirmedOperation,
	);
	function navigate(next: Step) {
		if (!mayLeave()) return;
		showStep(next);
	}
	async function closeProject() {
		if (mayLeave() && (await controller.flush())) close();
	}
	function openChapter(next: Step) {
		setEditingEquipment(false);
		const current = latest.current;
		if (!current || !mayLeave()) return;
		if (next === "system" && !coordinatesValid) {
			showStep("solar");
			return;
		}
		showStep(next);
	}
	function showStep(next: Step) {
		if (next === "review" && step !== "review")
			window.linkerTrack?.("configurator_complete");
		if (next !== step)
			setSystemRequest(next === "system" ? "navigation" : null);
		setGenieReportId(null);
		const url = new URL(location.href);
		const previous = url.hash;
		url.hash = "sc-" + next;
		if (previous === "#sc-energy" || (step === "energy" && next !== "energy")) {
			url.searchParams.delete("run");
			url.searchParams.delete("compare");
			url.searchParams.delete("energy_view");
		}
		if (previous === "#sc-review" && next !== "review") {
			setViewedReport(null);
			url.searchParams.delete("run");
			url.searchParams.delete("energy_view");
			url.searchParams.delete("retry_revision");
			url.searchParams.delete("linker_inquiry_retry");
		}
		if (guided && previous === "#sc-system" && next === "review") {
			window.history.pushState(null, "", url);
			window.dispatchEvent(new Event(PLANNER_NAVIGATION));
		} else if (url.href !== location.href) replacePlannerLocation(url);

		setStep(next);
		setNavigationRefused(false);
	}

	const actions = useProjectComparison(editor, results, {
		blocked,
		coordinatesValid,
		systemRequest,
		setSystemRequest,
		comparePreliminary,
		edit,
		navigate,
		showStep,
		setSelecting,
	});
	const proposal = useProposalPreparation(
		editor,
		results,
		projectWritesBlocked,
		unconfirmedOperation,
		setPreparingReport,
	);
	async function startSharedDc(
		path: "runs/calculate" | "runs/weather" | "runs/pv",
	) {
		if (
			blocked ||
			modelsUnavailable ||
			!latest.current ||
			!profileGuard.current()
		)
			return;
		const instance = lifetime.current;
		setError(null);
		try {
			const current = latest.current;
			if (path === "runs/pv") checkPvWeather(current.baseline.inputs);
			const reply = await operations.start(path, {
				expected_revision: current.baseline.revision,
				...(path === "runs/calculate"
					? {
							input_contract: projectInputContract,
							inputs: authoredCalculationInputs(current.history.current),
						}
					: {}),
			});
			if (reply && "run" in reply && instance === lifetime.current && admitted)
				accepted(reply.run);
		} catch (cause) {
			if (
				instance === lifetime.current &&
				client.isCurrentScope(session.query_scope)
			)
				setError(cause);
		}
	}
	async function generateComparison(options: ReportOptions) {
		if (blocked || !latest.current || isDirty(latest.current)) return;
		const reply = await operations.start("runs/report", {
			expected_revision: latest.current.baseline.revision,
			options,
		});
		if (
			reply?.path === "runs/report" &&
			client.isCurrentScope(session.query_scope)
		) {
			accepted(reply.run);
			navigate("review");
		}
	}
	if (!draft)
		return <p role="status">{__("Opening the project…", "linker-tools")}</p>;
	const inputs = draft.history.current;
	const brief =
		inputs.brief === undefined ? emptyBrief() : readBrief(inputs.brief);

	const recovery = projectRecovery(
		editor,
		results,
		proposal,
		draft,
		error,
		navigate,
	);
	const page: ProjectPage = {
		editor,
		results,
		recovery,
		draft,
		brief,
		blocked,
		projectWritesBlocked,
		unconfirmedOperation,
	};
	const inverterId = equipmentDraft(inputs).inverter_product_id;
	const plantWiring =
		wiringPlant && inputs.pv_plant_string_plan != null
			? readPvPlantStringPlan(inputs.pv_plant_string_plan).units
			: [];
	const hasRoofModules =
		wiringPlant &&
		inputs.geometry !== undefined &&
		activePvGeometry(inputs.geometry).arrays.length > 0;
	const activeStep = step;
	const sidebarStep = activeStep === "project" || activeStep === "solar";
	return (
		<div
			className={
				guided
					? "sc-configurator sc-project-workbench sc-intake"
					: "sc-configurator sc-project-workbench"
			}
			ref={workbench}
		>
			<ProjectControls
				page={page}
				recoveryFailed={recoveryFailed}
				roofEditing={roofEditing}
				importOpen={importOpen}
				navigationRefused={navigationRefused}
				invalidInput={invalidInput}
				missingModules={missingModules}
				navigationBlocked={navigationBlocked}
				preparingReport={preparingReport}
				editHistory={editHistory}
				closeProject={closeProject}
				openChapter={openChapter}
			/>
			<div className={sidebarStep ? "sc-layout" : undefined}>
				<main
					id={"sc-" + activeStep}
					ref={main}
					tabIndex={-1}
					className="sc-main"
				>
					{activeStep === "project" && (
						<SavedProjectDetails
							equipmentFirst={editingEquipment}
							saved={draft.baseline}
							client={client}
							session={session}
							comparisonInputs={comparisonInputs}
							onValidity={setInstallationValid}
							inputs={inputs}
							config={config}
							disabled={blocked || modelsUnavailable}
							edit={edit}
							next={() =>
								navigate(
									brief.system_scope === "storage_only" ? "energy" : "solar",
								)
							}
						/>
					)}
					{(activeStep === "solar" || !coordinatesValid) && (
						<div hidden={activeStep !== "solar"}>
							<SolarInstallation
								active={activeStep === "solar"}
								annualGenerationKwh={
									roofGeneration?.model_role ===
										"official_calendar_year_roof_ac_reference" &&
									typeof roofGeneration.energy_kwh === "number"
										? roofGeneration.energy_kwh
										: null
								}
								onCoordinateValidity={setCoordinatesValid}
								inputs={inputs}
								config={config}
								client={client}
								session={session}
								disabled={blocked || modelsUnavailable}
								edit={edit}
								onLayoutChange={() => {
									requestedRoofSave.current =
										latest.current?.history.current ?? null;
								}}
								next={() => navigate("energy")}
								wiring={
									wiringPlant
										? wiringPlant.units.map((unit, index) => {
												const hasPlan = plantWiring.some(
													(row) => row.unit_id === unit.id,
												);
												if (
													!hasPlan &&
													(!hasRoofModules ||
														typeof equipmentDraft(unit.inputs)
															.inverter_product_id !== "number")
												)
													return null;
												return (
													<fieldset className="sc-card" key={unit.id}>
														<legend>
															{unit.name ||
																sprintf(
																	__("System %d", "linker-tools"),
																	index + 1,
																)}
														</legend>
														<PlantPvStringSetup
															draft={draft}
															unit={unit}
															units={wiringPlant.units}
															edit={editWiring}
															locale={config.locale}
															disabled={blocked || modelsUnavailable}
															onValidity={wiringCallbacks[unit.id]!}
															checkedInReport
														/>
													</fieldset>
												);
											})
										: (typeof inverterId === "number" ||
												inputs.pv_string_plan != null) && (
												<PvStringSetup
													draft={draft}
													edit={editWiring}
													inverterId={
														typeof inverterId === "number" ? inverterId : null
													}
													locale={config.locale}
													disabled={blocked || modelsUnavailable}
													onValidity={wiringCallbacks[""]!}
													checkedInReport
												/>
											)
								}
								initialMap={isRoofLocation(location.hash)}
								initialPlan={location.hash === "#sc-roof-plan"}
								takeImageryConsent={(source) =>
									takeRoofImageryConsent(project.id, source)
								}
								onEditing={setRoofEditing}
								geometryImport={{
									projectId: project.id,
									recheck,
									confirmedInputs: draft.baseline.inputs,
									onActivity: setImportOpen,
									recoveryScopes,
									recoveryChecking,
								}}
							/>
						</div>
					)}

					{(energyOpened || activeStep === "energy") && (
						<ProjectEnergy
							draft={draft}
							client={client}
							session={session}
							locale={config.locale}
							recheck={recheck}
							active={activeStep === "energy"}
							edit={edit}
							operations={operations}
							route={energy}
							blocked={independentlyBlocked}
							modelsUnavailable={modelsUnavailable}
							coordinatesInvalid={!coordinatesValid}
							mayLeave={mayLeave}
							flush={controller.flush}
							onValidity={setEnergyValid}
							openDesign={() => navigate("solar")}
							sceneModuleUrl={config.sceneModuleUrl}
							compare={() => void actions.compare()}
							shared={{
								store,
								save: controller.save,
								openEquipment: () => navigate("project"),
								onValidity: setSharedDcValid,
								registerProfileGuard,
								recoveryScopes,
								recoveryChecking,
								runs: [
									...(latestRuns ?? []),
									...(olderHistory.data?.pages.flatMap((page) => page.items) ??
										[]),
								],
								moreRuns:
									(olderHistory.data
										? olderHistory.hasNextPage
										: firstCursor) && !olderHistory.isFetching
										? () => void olderHistory.fetchNextPage()
										: undefined,
								submitted: submittedDc,
								start: (path) => void startSharedDc(path),
								generateComparison,
								operationError: error ?? operations.error,
							}}
						/>
					)}

					{activeStep === "system" && (
						<ProjectSystems
							page={page}
							actions={actions}
							error={error}
							navigate={navigate}
							assessmentPending={assessmentPending}
							setAssessmentPending={setAssessmentPending}
							checkingSystem={checkingSystem}
							setSystemRequest={setSystemRequest}
							comparison={comparison}
							setComparison={setComparison}
						/>
					)}
					{activeStep === "review" && (
						<ProjectReview
							page={page}
							proposal={proposal}
							navigate={navigate}
							edit={edit}
							independentlyBlocked={independentlyBlocked}
							editEquipment={() => {
								if (mayLeave()) {
									setEditingEquipment(true);
									showStep("project");
								}
							}}
						/>
					)}
				</main>
				{activeStep !== "review" && (
					<ProjectSummary
						editor={editor}
						results={results}
						inputs={inputs}
						brief={brief}
						sidebarStep={sidebarStep}
					/>
				)}
			</div>
		</div>
	);
}
