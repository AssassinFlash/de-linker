import { SolarEnergySetup } from "./SolarEnergySetup.tsx";
import { plantEnergyInputs } from "../../domain/plantEnergy.ts";
import type { PlantEnergyDraft } from "../../domain/plantEnergy.ts";
import { PlantEnergyForm } from "./PlantEnergyForm.tsx";
import { REFERENCE_CAPACITY } from "../../domain/dcEnergy.ts";
import { useEffect, useRef, useState } from "react";
import { projectInputContract } from "../../domain/draft.ts";
import { scenarioInputs } from "../../domain/energyScenario.ts";
import type { ScenarioDraft } from "../../domain/energyScenario.ts";
import { ApiError } from "../../data/protocol.ts";
import { authoredCalculationInputs } from "../../domain/currentCalculation.ts";
import { __ } from "../../i18n.ts";
import { Notice } from "../Notice.tsx";
import { measurementLabel } from "../ProfileLabels.ts";
import { ScenarioForm } from "./ScenarioForm.tsx";

import type { CalculationPanel } from "./calculation.ts";
import type { Scenario } from "./useScenario.ts";
import { useProfileRange } from "./useProfileRange.ts";
export function ScenarioSettings(
	props: CalculationPanel & {
		scenario: Scenario;
		actionError: unknown;
		onValidity: (valid: boolean) => void;
		showEquipment: () => void;
		openProfiles: () => void;
	},
) {
	const {
		scenario,
		actionError,
		showEquipment,
		openProfiles,
		client,
		session,
		draft,
		edit,
		active,
		locale,
		blocked,
		syntaxValid,
		view,
		operations,
		setError,
		submit,
		route,
	} = props;
	const {
		storageOnly,
		pvOnly,
		joint,
		jointContext,
		jointAvailable,
		parsed,
		converterIds,
		equipmentForEditing,
		setup,
		currentSetup,
		selections,
		sharedDc,
		pvInactive,
	} = scenario;
	const { rangeBusy, applyRange } = useProfileRange(props, scenario);
	const { onValidity } = props;
	const [section, setSection] = useState<"storage" | "initial" | "operation">(
		() =>
			!joint &&
			!pvOnly &&
			!equipmentForEditing &&
			setup?.coupling !== "shared_dc" &&
			setup?.schedule.length === 1 &&
			setup.battery.usable_window_kwh === null
				? "operation"
				: "storage",
	);
	const schedulePath = joint
			? "energy_plant_setup.schedule"
			: "energy_scenario.schedule",
		scenarioErrors =
			actionError instanceof ApiError
				? actionError.fields.filter((path) =>
						path.startsWith(schedulePath + "["),
					)
				: [],
		scenarioTarget = useRef<HTMLDivElement>(null);
	useEffect(() => {
		if (!scenarioErrors.length || !active || blocked || operations.busy) return;
		if (view !== "scenario") route.chooseView("scenario");
		setSection("operation");
		const frame = window.requestAnimationFrame(() => {
			if (!client.isCurrentScope(session.query_scope)) return;
			const field = [
				...(scenarioTarget.current?.querySelectorAll<HTMLInputElement>(
					"input[name]",
				) ?? []),
			].find(
				(node) =>
					scenarioErrors.includes(node.name) && !node.closest("[hidden]"),
			);
			if (!field) return;
			let ancestor = field.parentElement;
			while (ancestor && ancestor !== scenarioTarget.current) {
				if (ancestor.tagName === "DETAILS")
					(ancestor as HTMLDetailsElement).open = true;
				ancestor = ancestor.parentElement;
			}
			field.focus();
			field.scrollIntoView({ block: "center" });
		});
		return () => window.cancelAnimationFrame(frame);
	}, [
		actionError,
		active,
		blocked,
		schedulePath,
		operations.busy,
		client,
		session.query_scope,
	]);

	const canCalculate =
		Boolean(currentSetup) &&
		(!joint || jointAvailable) &&
		!blocked &&
		syntaxValid &&
		!rangeBusy;
	function clearScheduleErrors(next: ScenarioDraft | PlantEnergyDraft) {
		const changed = scenarioErrors.filter((path) => {
			const [index, field] = path.slice(schedulePath.length + 1).split("].");
			return (
				next.schedule[Number(index)]?.[field!] !==
				currentSetup?.schedule[Number(index)]?.[field!]
			);
		});
		if (changed.length) operations.clearError(changed);
	}
	function change(next: ScenarioDraft) {
		if (blocked || !client.isCurrentScope(session.query_scope)) return;
		clearScheduleErrors(next);
		edit((inputs) => scenarioInputs(inputs, next));
		setError(null);
	}
	function changeJoint(next: PlantEnergyDraft) {
		if (blocked || !client.isCurrentScope(session.query_scope)) return;
		clearScheduleErrors(next);
		edit((inputs) => plantEnergyInputs(inputs, next));
		setError(null);
	}

	async function calculate() {
		if (!canCalculate) return;
		await submit("runs/calculate", {
			input_contract: projectInputContract,
			inputs: authoredCalculationInputs(draft.history.current),
		});
	}
	return (
		<div hidden={view !== "scenario"} ref={scenarioTarget}>
			{Boolean(joint ? jointContext.error : parsed.error) && (
				<Notice error>
					{joint
						? __(
								"Review the equipment plan and storage settings for each unit.",
								"linker-tools",
							)
						: __(
								"This scenario-settings format cannot be edited here. Its saved input and calculation history remain available.",
								"linker-tools",
							)}
				</Notice>
			)}
			{currentSetup && (
				<>
					<div className="sc-setup-layout">
						<aside className="sc-setup-nav">
							<nav aria-label={__("Scenario settings", "linker-tools")}>
								<ol className="sc-scenario-steps">
									{(pvOnly
										? (["storage", "operation"] as const)
										: (["storage", "initial", "operation"] as const)
									).map((step, index) => (
										<li
											key={step}
											aria-current={
												section === step ||
												(pvOnly && section === "initial" && step === "storage")
													? "step"
													: undefined
											}
										>
											<button
												type="button"
												disabled={!syntaxValid}
												aria-current={
													section === step ||
													(pvOnly &&
														section === "initial" &&
														step === "storage")
														? "step"
														: undefined
												}
												aria-controls="sc-energy-chapter"
												onClick={() => setSection(step)}
											>
												<span>{String(index + 1).padStart(2, "0")}</span>
												{step === "storage"
													? pvOnly
														? __("Solar-only energy flows", "linker-tools")
														: __("Storage", "linker-tools")
													: step === "initial"
														? __("Starting state", "linker-tools")
														: __("Operation", "linker-tools")}
											</button>
										</li>
									))}
								</ol>
							</nav>
							<section className="sc-scenario-sources sc-work-panel">
								<h3 className="sc-work-panel-heading">
									{__("Interval sources", "linker-tools")}
								</h3>
								<ul>
									{(
										[
											"gross_load",
											...(currentSetup.schedule.some(
												(period) => period.mode === "outage",
											)
												? ["critical_load" as const]
												: []),
											joint && sharedDc ? "pv_reference" : "pv_available_ac",
											"aux_ac",
										] as const
									)
										.filter(
											(role) =>
												(role !== "gross_load" ||
													currentSetup.schedule.some(
														(period) => period.mode !== "outage",
													)) &&
												(!pvInactive ||
													(role !== "pv_available_ac" &&
														role !== "pv_reference")) &&
												(role !== "aux_ac" || currentSetup.aux_ac_kw == null),
										)
										.map((role) => (
											<li key={role}>
												<span>
													{role === "pv_available_ac" && !joint && sharedDc
														? __("PV generation", "linker-tools")
														: measurementLabel(role)}
												</span>
												<strong>
													{selections.selected[role]
														? __("Selected in this draft", "linker-tools")
														: __("Required", "linker-tools")}
												</strong>
											</li>
										))}
								</ul>
								<button
									type="button"
									className="sc-text-button"
									onClick={openProfiles}
									disabled={!syntaxValid}
								>
									{__("Review energy inputs", "linker-tools")}
								</button>
							</section>
						</aside>
						<div
							className="sc-setup-content sc-work-main"
							id="sc-energy-chapter"
						>
							{pvOnly ? (
								<SolarEnergySetup
									section={section === "operation" ? "operation" : "storage"}
									inputPath={schedulePath}
									value={currentSetup}
									hasAuxiliaryProfile={Boolean(selections.selected.aux_ac)}
									locale={locale}
									disabled={blocked}
									onChange={(changes) => {
										if (joint && jointContext.value)
											changeJoint({
												...jointContext.value.setup,
												...changes,
											});
										else if (setup) change({ ...setup, ...changes });
									}}
									onValidity={onValidity}
									useProfileRange={() => void applyRange()}
									rangeBusy={rangeBusy}
									inputErrors={scenarioErrors}
								/>
							) : (
								<>
									{joint && jointContext.value ? (
										<PlantEnergyForm
											storageOnly={storageOnly}
											referenceCapacitySupported={
												session.runtime.models.capacity_reference ===
												REFERENCE_CAPACITY
											}
											value={jointContext.value.setup}
											plant={jointContext.value.plant}
											converters={converterIds}
											section={section}
											locale={locale}
											disabled={blocked}
											onChange={changeJoint}
											onValidity={onValidity}
											useProfileRange={() => void applyRange()}
											rangeBusy={rangeBusy}
											inputErrors={scenarioErrors}
											openEquipment={showEquipment}
											client={client}
											scope={session.query_scope}
											active={active && view === "scenario"}
										/>
									) : (
										setup && (
											<ScenarioForm
												storageOnly={storageOnly}
												referenceCapacitySupported={
													session.runtime.models.capacity_reference ===
													REFERENCE_CAPACITY
												}
												client={client}
												scope={session.query_scope}
												active={active && view === "scenario"}
												equipmentSelection={equipmentForEditing}
												converters={converterIds}
												key={setup.coupling ?? "independent_ac"}
												openEquipment={showEquipment}
												value={setup}
												section={section}
												locale={locale}
												disabled={blocked}
												onChange={change}
												onValidity={onValidity}
												useProfileRange={() => void applyRange()}
												rangeBusy={rangeBusy}
												inputErrors={scenarioErrors}
											/>
										)
									)}
								</>
							)}
							{joint && !jointAvailable && (
								<Notice>
									{__(
										"Joint storage calculation is unavailable in this service version. Your equipment plan remains available.",
										"linker-tools",
									)}
								</Notice>
							)}
							<div className="sc-energy-submit sc-work-panel sc-work-toolbar">
								<p>
									{__(
										"Calculate using the current project inputs. The result retains its inputs and sources.",
										"linker-tools",
									)}
								</p>
								<button
									type="button"
									className="sc-button sc-primary"
									disabled={!canCalculate}
									onClick={() => void calculate()}
								>
									{operations.busy
										? __("Confirming request…", "linker-tools")
										: __("Calculate energy flows", "linker-tools")}
								</button>
							</div>
						</div>
					</div>
				</>
			)}
		</div>
	);
}
