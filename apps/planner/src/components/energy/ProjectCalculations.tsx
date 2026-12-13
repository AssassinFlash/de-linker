import { useEffect, useRef, useState } from "react";
import { projectInputContract } from "../../domain/draft.ts";
import { ApiError, clearInputFields } from "../../data/protocol.ts";
import { EquipmentWorkspace } from "../equipment/EquipmentWorkspace.tsx";
import { hasPlant } from "../../domain/equipmentPlant.ts";
import { equipmentDraft, changeEquipment } from "../../domain/equipment.ts";
import { authoredDiscoveryInputs } from "../../domain/currentCalculation.ts";
import { SEARCH_TASK } from "../../data/equipmentSearch.ts";
import { __ } from "../../i18n.ts";
import { revealActionResult } from "../revealActionResult.ts";
import { EnergyError } from "./EnergyError.tsx";

import { CalculationRecovery } from "./CalculationRecovery.tsx";
import { CalculationNavigation } from "./CalculationNavigation.tsx";
import { CalculationHistory } from "./CalculationHistory.tsx";
import { SourcePreparation } from "./SourcePreparation.tsx";
import { ScenarioSettings } from "./ScenarioSettings.tsx";
import { useScenario } from "./useScenario.ts";
import type { ProjectCalculation, CalculationPanel } from "./calculation.ts";

/** Detailed controls use the open project's draft, mutation journal and selected result. */
export default function ProjectCalculations(
	props: ProjectCalculation & {
		flush: () => Promise<boolean>;
		onValidity: (valid: boolean) => void;
		openProfiles: () => void;
		openDesign?: (() => void) | undefined;
		sceneModuleUrl?: string | null | undefined;
	},
) {
	const {
		draft,
		session,
		client,
		active,
		blocked,
		operations,
		edit,
		route,
		onValidity,
		openProfiles,
		openDesign,
		locale,
		flush,
		sceneModuleUrl = null,
	} = props;
	const { view: selectedView, chooseView, runs } = route;
	const scenario = useScenario(draft, session);
	const { joint, storageOnly, setup, setupDocument } = scenario;
	const [scenarioValid, setScenarioValid] = useState(true),
		[weatherValid, setWeatherValid] = useState(true),
		[pvValid, setPvValid] = useState(true),
		[equipmentValid, setEquipmentValid] = useState(true),
		[beamValid, setBeamValid] = useState(true),
		[error, setError] = useState<unknown>(null);
	const view =
		storageOnly &&
		[
			"weather",
			"pv",
			"pvgis-reference",
			"geometric-pv",
			"direct-beam",
		].includes(selectedView ?? "")
			? "scenario"
			: (selectedView ?? "scenario");
	useEffect(() => {
		// Undo/redo and profile edits also change the effective scenario, without
		// passing through this form's onChange handler.
		setError(null);
	}, [
		setupDocument,
		draft.history.current.profile_selections,
		draft.history.current.equipment_plant,
	]);

	const lifetime = useRef(0);
	useEffect(
		() => () => {
			lifetime.current++;
		},
		[draft.baseline.id, session.query_scope],
	);
	const admitted = client.isCurrentScope(session.query_scope);
	const syntaxValid =
		scenarioValid &&
		equipmentValid &&
		(storageOnly || (weatherValid && pvValid && beamValid));
	useEffect(() => {
		onValidity(syntaxValid);
		return () => onValidity(true);
	}, [syntaxValid, onValidity]);
	const actionError =
			error ??
			(operations.intent?.path === "draft/apply" ? null : operations.error),
		errorTarget = useRef<HTMLDivElement>(null);
	useEffect(() => {
		if (actionError && active)
			revealActionResult(errorTarget.current, () =>
				client.isCurrentScope(session.query_scope),
			);
	}, [actionError, active, client, session.query_scope]);

	const locked =
		blocked ||
		!admitted ||
		Boolean(draft.pending || draft.conflict) ||
		operations.busy ||
		operations.checking ||
		operations.storageFailed;
	const waiting = operations.records.some((record) => record.resultId === null);
	const disabled = locked || waiting;
	const submit: CalculationPanel["submit"] = async (path, fields = {}) => {
		if (disabled || !syntaxValid || !client.isCurrentScope(session.query_scope))
			return;
		const instance = lifetime.current;
		setError(null);
		try {
			const reply = await operations.start(path, {
				expected_revision: draft.baseline.revision,
				...fields,
			});
			if (
				reply &&
				"run" in reply &&
				instance === lifetime.current &&
				client.isCurrentScope(session.query_scope)
			)
				runs.accepted(reply.run);
		} catch (cause) {
			if (
				instance === lifetime.current &&
				client.isCurrentScope(session.query_scope)
			)
				setError(cause);
		}
	};
	const panel: CalculationPanel = {
		...props,
		view,
		syntaxValid,
		blocked: disabled,
		setError,
		submit,
	};
	function showEquipment() {
		if (
			!disabled &&
			!joint &&
			setup &&
			equipmentDraft(draft.history.current).operating_mode === null
		) {
			const mode = setup.schedule.some((period) => period.mode === "outage")
				? "backup"
				: setup.schedule.some((period) => period.mode === "connected")
					? "grid_connected"
					: null;
			if (mode)
				edit((inputs) => changeEquipment(inputs, { operating_mode: mode }));
		}

		chooseView("equipment");
	}
	const submitEquipment = (
		path: "runs/find-equipment" | "runs/check-equipment",
	) =>
		submit(path, {
			input_contract: projectInputContract,
			inputs: authoredDiscoveryInputs(draft.history.current),
		});
	if (!admitted) return null;
	return (
		<section
			className="sc-section sc-energy-workspace"
			aria-labelledby="sc-calculations-heading"
		>
			<div className="sc-section-heading">
				<div>
					<h2 id="sc-calculations-heading">
						{__("Energy calculation", "linker-tools")}
					</h2>
					<p>
						{__(
							"Calculate this project's energy flows over the selected periods. Each saved result keeps the inputs, sources and model used.",
							"linker-tools",
						)}
					</p>
				</div>
			</div>

			<CalculationNavigation
				view={view}
				storageOnly={storageOnly}
				session={session}
				chooseView={chooseView}
				showEquipment={showEquipment}
			/>
			{Boolean(actionError) && (
				<div ref={errorTarget} className="sc-focus-target" tabIndex={-1}>
					<EnergyError
						error={actionError}
						openEquipment={showEquipment}
						openScenario={() => chooseView("scenario")}
					/>
				</div>
			)}

			<CalculationRecovery
				{...panel}
				blocked={blocked}
				scenario={scenario}
				flush={flush}
			/>
			{!storageOnly && (
				<SourcePreparation
					{...panel}
					openDesign={openDesign}
					weatherValid={weatherValid}
					pvValid={pvValid}
					setWeatherValid={setWeatherValid}
					setPvValid={setPvValid}
					setBeamValid={setBeamValid}
				/>
			)}
			<div
				hidden={view !== "equipment"}
				className="sc-focus-target"
				tabIndex={-1}
			>
				<EquipmentWorkspace
					draft={draft}
					edit={edit}
					client={client}
					session={session}
					scope={session.query_scope}
					active={active && view === "equipment"}
					locale={locale}
					disabled={disabled}
					actionsDisabled={disabled || !syntaxValid}
					onValidity={setEquipmentValid}
					inputErrors={
						actionError instanceof ApiError ? actionError.fields : []
					}
					onError={(cause, changed) => {
						if (cause !== null) setError(cause);
						else {
							setError((previous: unknown) =>
								clearInputFields(previous, changed),
							);
							operations.clearError(changed);
						}
					}}
					search={() => void submitEquipment("runs/find-equipment")}
					check={() => void submitEquipment("runs/check-equipment")}
					searchEnabled={
						hasPlant(draft.history.current)
							? session.runtime.models.equipment_plant_search ===
								"declared_plant_v1"
							: session.runtime.models.equipment_search === SEARCH_TASK
					}
				/>
			</div>

			<ScenarioSettings
				{...panel}
				scenario={scenario}
				actionError={actionError}
				onValidity={setScenarioValid}
				showEquipment={showEquipment}
				openProfiles={openProfiles}
			/>
			<div hidden={!["runs", "reports", "comparison"].includes(view)}>
				<CalculationHistory {...panel} sceneModuleUrl={sceneModuleUrl} />
			</div>
		</section>
	);
}
