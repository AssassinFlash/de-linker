import { ApiError } from "../../data/protocol.ts";
import { runPending } from "../../data/planningProtocol.ts";
import { isDirty } from "../../domain/draft.ts";
import { SystemOptions, type SystemComparison } from "./SystemOptions.tsx";
import { __ } from "../../i18n.ts";
import type { ProjectPage } from "./projectPage.ts";
import type { Navigate, SystemRequest } from "./workbench.ts";
import type { ProjectComparison } from "./useProjectComparison.ts";

export function ProjectSystems({
	page,
	actions,
	error,
	navigate,
	assessmentPending,
	setAssessmentPending,
	checkingSystem,
	setSystemRequest,
	comparison,
	setComparison,
}: {
	page: ProjectPage;
	actions: ProjectComparison;
	error: unknown;
	navigate: Navigate;
	assessmentPending: boolean;
	setAssessmentPending: (pending: boolean) => void;
	checkingSystem: boolean;
	setSystemRequest: (request: SystemRequest) => void;
	comparison: SystemComparison | null;
	setComparison: (value: SystemComparison | null) => void;
}) {
	const { editor, draft, brief, blocked, results, recovery } = page;
	const { client, session, config, controller, guided, operations } = editor;
	const { replacedSearch, choice, systemRead, searchRun, modelsUnavailable } =
		results;
	const { saveGuidedSelection, compare, select } = actions;
	const { failedRead, awaitingComparison, findingEquipment } = recovery;
	const canKeepInstalled = Boolean(
		draft &&
		searchRun?.state === "succeeded" &&
		searchRun.result?.retained_inverter &&
		searchRun.manifest.input_sha256 === draft.baseline.input_sha256 &&
		!isDirty(draft),
	);
	const searchFailed = searchRun?.state === "failed";
	const hasError = Boolean(error ?? operations.error);
	const showRetry =
		(guided || replacedSearch) &&
		((searchRun && !runPending(searchRun.state)) || hasError);
	const showEnergy = !guided || hasError || searchFailed;
	const guidedChoiceNeedsSave = guided && choice && draft.pending;
	const outdatedOption =
		guided &&
		error instanceof ApiError &&
		["equipment_selection_changed", "product_evidence_changed"].includes(
			error.code,
		);

	return (
		<>
			{guidedChoiceNeedsSave && (
				<button
					className="sc-button sc-primary"
					disabled={controller.busy}
					onClick={() => void saveGuidedSelection()}
				>
					{__("Try again", "linker-tools")}
				</button>
			)}
			{outdatedOption && (
				<button
					className="sc-button sc-primary"
					disabled={blocked || modelsUnavailable}
					onClick={() => void compare()}
				>
					{__("Compare systems", "linker-tools")}
				</button>
			)}
			{awaitingComparison ? null : findingEquipment && guided ? (
				<p className="sc-card" role="status">
					{__("Finding equipment for your project…", "linker-tools")}
				</p>
			) : findingEquipment ? null : searchRun?.state === "succeeded" &&
			  searchRun.result ? (
				<SystemOptions
					solarOnly={brief.system_scope === "pv_only"}
					guided={guided}
					run={searchRun}
					client={client}
					scope={session.query_scope}
					locale={config.locale}
					disabled={blocked || modelsUnavailable}
					selectedId={
						!guided && choice?.run_id === searchRun.id
							? String(choice.candidate_id)
							: null
					}
					comparison={comparison}
					{...(!guided && {
						onReview: () => navigate("review"),
						onSaveComparison: setComparison,
						onEditEquipment: () => navigate("project"),
					})}
					onSelectionPending={setAssessmentPending}
					onSelect={select}
				/>
			) : !searchRun &&
			  !failedRead &&
			  (checkingSystem || systemRead.isPending) ? (
				<p className="sc-card" role="status">
					{__("Reading saved calculation results…", "linker-tools")}
				</p>
			) : !searchRun && failedRead ? null : (
				<section className="sc-card">
					{searchRun && runPending(searchRun.state) ? (
						<p role="status">
							{__("Finding equipment for your project…", "linker-tools")}
						</p>
					) : (
						<>
							<p role={searchFailed ? "alert" : undefined}>
								{searchFailed
									? searchRun.error?.code === "comparison_pv_no_common_period"
										? __(
												"The solar year does not overlap the energy use profile. Choose a matching year in Solar or change the energy use profile.",
												"linker-tools",
											)
										: searchRun.error?.code?.toString().startsWith("weather_")
											? __(
													"PVGIS could not estimate generation. Check the site coordinates, array orientation and reference settings, then compare systems again.",
													"linker-tools",
												)
											: __(
													"The equipment search could not finish. Your inputs are saved.",
													"linker-tools",
												)
									: guided && !hasError
										? __("Finding equipment for your project…", "linker-tools")
										: __(
												"Enter your energy needs to compare equipment for this project.",
												"linker-tools",
											)}
							</p>
							{(showRetry || showEnergy) && (
								<footer className="sc-footer">
									<div className="sc-actions">
										{showRetry && (
											<button
												className="sc-button sc-primary"
												disabled={blocked || modelsUnavailable}
												onClick={() =>
													replacedSearch
														? setSystemRequest("navigation")
														: void compare()
												}
											>
												{__("Try again", "linker-tools")}
											</button>
										)}
										{showEnergy && (
											<button
												className={
													guided ? "sc-button" : "sc-button sc-primary"
												}
												onClick={() => navigate("energy")}
											>
												{__("Energy use", "linker-tools")}
											</button>
										)}
									</div>
								</footer>
							)}
						</>
					)}
				</section>
			)}
			{guided ? (
				canKeepInstalled && (
					<footer className="sc-footer">
						<button
							className="sc-button sc-primary"
							disabled={blocked}
							onClick={() => navigate("review")}
						>
							{__("Use this configuration", "linker-tools")}
						</button>
					</footer>
				)
			) : (
				<footer className="sc-footer">
					<button className="sc-button" onClick={() => navigate("energy")}>
						{__("Back", "linker-tools")}
					</button>
					<button
						className="sc-button"
						disabled={
							blocked || assessmentPending || (!choice && !canKeepInstalled)
						}
						onClick={() => navigate("review")}
					>
						{__("Review the proposal", "linker-tools")}
					</button>
				</footer>
			)}
		</>
	);
}
