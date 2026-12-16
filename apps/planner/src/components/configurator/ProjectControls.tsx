import { ApiError } from "../../data/protocol.ts";
import { isDirty, undoDraft, redoDraft } from "../../domain/draft.ts";
import { ProjectHeading } from "./ProjectHeading.tsx";
import { energyErrorText } from "../energy/EnergyError.tsx";
import { __, sprintf } from "../../i18n.ts";
import { ProjectNavigation } from "./ProjectNavigation.tsx";
import type { ProjectPage } from "./projectPage.ts";
import type { Navigate } from "./workbench.ts";

export function ProjectControls({
	page,
	recoveryFailed,
	roofEditing,
	importOpen,
	navigationRefused,
	invalidInput,
	missingModules,
	navigationBlocked,
	preparingReport,
	editHistory,
	closeProject,
	openChapter,
}: {
	page: ProjectPage;
	recoveryFailed: boolean;
	roofEditing: boolean;
	importOpen: boolean;
	navigationRefused: boolean;
	invalidInput: boolean;
	missingModules: boolean;
	navigationBlocked: boolean;
	preparingReport: boolean;
	editHistory: (operation: typeof undoDraft) => void;
	closeProject: () => Promise<void>;
	openChapter: Navigate;
}) {
	const {
		editor,
		results,
		recovery,
		draft,
		brief,
		projectWritesBlocked,
		unconfirmedOperation,
	} = page;
	const {
		project,
		config,
		controller,
		guided,
		operations,
		step: activeStep,
	} = editor;
	const { admitted, energy, setGenieReportId } = results;
	const {
		failedRead,
		findingEquipment,
		failure,
		retryPrevious,
		otherUnconfirmed,
	} = recovery;
	const country = brief.site.country_code
		? (config.countries[brief.site.country_code] ?? brief.site.country_code)
		: "";
	const siteLabel = [brief.site.location_label, country]
		.filter(Boolean)
		.join(" · ");
	const guidedReview = guided && activeStep === "review";
	const guidedView = guidedReview || (guided && activeStep === "system");

	return (
		<>
			<ProjectHeading
				mobileAssistant={guidedView}
				title={project.title}
				location={siteLabel}
				actions={
					guidedView ? null : (
						<div className="sc-actions">
							<span className="sc-muted" role="status">
								{controller.busy
									? __("Saving…", "linker-tools")
									: draft.pending
										? __("Save not confirmed", "linker-tools")
										: isDirty(draft)
											? __("Unsaved changes", "linker-tools")
											: sprintf(
													__("Saved · revision %d", "linker-tools"),
													draft.baseline.revision,
												)}
							</span>
							<button
								type="button"
								className="sc-button"
								data-linker-genie-open
								data-linker-genie-planning=""
								disabled={!admitted}
								onClick={() => setGenieReportId(null)}
							>
								{__("Ask Genie", "linker-tools")}
							</button>
							<button
								className="sc-button"
								disabled={
									controller.busy ||
									preparingReport ||
									navigationBlocked ||
									Boolean(draft.pending || draft.conflict) ||
									!draft.history.past.length
								}
								onClick={() => editHistory(undoDraft)}
							>
								{__("Undo", "linker-tools")}
							</button>
							<button
								className="sc-button"
								disabled={
									controller.busy ||
									navigationBlocked ||
									Boolean(draft.pending || draft.conflict) ||
									!draft.history.future.length
								}
								onClick={() => editHistory(redoDraft)}
							>
								{__("Redo", "linker-tools")}
							</button>
							<button
								className="sc-button"
								disabled={
									projectWritesBlocked ||
									unconfirmedOperation ||
									(!draft.pending && navigationBlocked)
								}
								onClick={() => void controller.save()}
							>
								{draft.pending && !draft.conflict && !controller.busy
									? __("Retry save", "linker-tools")
									: __("Save snapshot", "linker-tools")}
							</button>
							<button
								className="sc-button"
								onClick={() => {
									void closeProject();
								}}
							>
								{__("Projects", "linker-tools")}
							</button>
						</div>
					)
				}
			/>
			<ProjectNavigation
				current={activeStep}
				storageOnly={brief.system_scope === "storage_only"}
				comparing={guided && activeStep === "system"}
				open={openChapter}
			/>
			{navigationRefused &&
				navigationBlocked &&
				(!missingModules || invalidInput || roofEditing || importOpen) && (
					<p role="alert">
						{roofEditing || importOpen
							? __(
									"Finish or cancel roof editing before leaving this workspace.",
									"linker-tools",
								)
							: invalidInput
								? __(
										"Correct the highlighted input before leaving this project.",
										"linker-tools",
									)
								: __(
										"Save or cancel your string changes before continuing.",
										"linker-tools",
									)}
					</p>
				)}
			{Boolean(failure) && (
				<div className="sc-card" role="alert">
					<p>
						{failure instanceof ApiError &&
						[
							"equipment_selection_changed",
							"preparation_source_changed",
						].includes(failure.code)
							? __(
									"The project has changed. Compare systems again to update the choices.",
									"linker-tools",
								)
							: failure instanceof ApiError &&
								  failure.code === "report_wiring_check_failed"
								? __(
										"The wiring check could not finish. Review the equipment and PV strings, then generate the report again.",
										"linker-tools",
									)
								: failure instanceof ApiError &&
									  failure.fields.some((field) =>
											/^(?:pvgis_reference|brief\.site\.(?:latitude|longitude))/.test(
												field,
											),
									  )
									? __(
											"Complete the site coordinates, array details and PVGIS settings to compare systems.",
											"linker-tools",
										)
									: energyErrorText(failure)}
					</p>
					{failure instanceof ApiError &&
						failure.code === "report_source_export_required" &&
						activeStep !== "solar" && (
							<button
								type="button"
								className="sc-button"
								onClick={() => openChapter("solar")}
							>
								{__("Review source permissions", "linker-tools")}
							</button>
						)}
					{failedRead && (
						<button
							className="sc-button"
							onClick={() => void failedRead.refetch()}
						>
							{__("Try again", "linker-tools")}
						</button>
					)}
				</div>
			)}
			{(controller.failed ||
				controller.recoveryFailed ||
				recoveryFailed ||
				operations.storageFailed) && (
				<p className="sc-card" role="alert">
					{__(
						"The project could not be saved or recovered. Keep this page open and try again.",
						"linker-tools",
					)}
				</p>
			)}
			{draft.conflict && (
				<div className="sc-card" role="alert">
					<p>
						{__(
							"This project was changed elsewhere. Choose which inputs to continue with.",
							"linker-tools",
						)}
					</p>
					<div className="sc-actions">
						<button
							className="sc-button"
							disabled={controller.busy}
							onClick={() => void controller.resolveConflict("local")}
						>
							{__("Keep my changes", "linker-tools")}
						</button>
						<button
							className="sc-button"
							disabled={controller.busy}
							onClick={() => void controller.resolveConflict("saved")}
						>
							{__("Use saved project", "linker-tools")}
						</button>
					</div>
				</div>
			)}
			{controller.recoveries.map((candidate) => (
				<button
					className="sc-button"
					key={candidate.scope}
					onClick={() => controller.restore(candidate)}
				>
					{__("Restore local changes", "linker-tools")}
				</button>
			))}
			{findingEquipment && (
				<p className="sc-card" role="status">
					{__("Finding equipment for your project…", "linker-tools")}
				</p>
			)}
			{!(activeStep === "energy" && energy.view) &&
				otherUnconfirmed.map((record) => (
					<div className="sc-card" key={record.key}>
						<p>
							{__(
								"Confirm the result of your previous request before continuing.",
								"linker-tools",
							)}
						</p>
						<button
							className="sc-button"
							disabled={operations.busy}
							onClick={() => retryPrevious(record)}
						>
							{__("Check previous request", "linker-tools")}
						</button>
					</div>
				))}
		</>
	);
}
