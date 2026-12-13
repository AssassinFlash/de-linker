import { LanguageFallback } from "./LanguageFallback.tsx";
import { lazy, useEffect, useEffectEvent } from "react";
import { intentId } from "../data/recoveryIntents.ts";
import type { ScopedCreation } from "../data/recoveryIntents.ts";
import { readObject } from "../data/readProtocol.ts";
import { emptyBrief, readBrief } from "../domain/brief.ts";
import { equipmentDraft } from "../domain/equipment.ts";
import {
	emptyHomepageProfile,
	HomepageLoadProfile,
} from "./configurator/HomepageLoadProfile.tsx";
import { __ } from "../i18n.ts";
import { Notice } from "./Notice.tsx";
import { RoofMapAction } from "./RoofMapAction.tsx";
import { RoofStart } from "./RoofStart.tsx";
import { ProjectHeading } from "./configurator/ProjectHeading.tsx";
import { ProjectSummary, projectFacts } from "./configurator/ProjectFacts.tsx";
import {
	AnnualElectricityUse,
	HomepageDemand,
} from "./configurator/HomepageDemand.tsx";
const ProjectDetails = lazy(() => import("./configurator/ProjectDetails.tsx"));
const ProjectEquipment = lazy(
	() => import("./configurator/ProjectEquipment.tsx"),
);

import {
	PreliminaryOptions,
	systemNames,
} from "./configurator/PreliminaryOptions.tsx";

import { ProjectDirections } from "./configurator/ProjectDirections.tsx";

import { useNewProjectState } from "./useNewProjectState.ts";
import type { NewProjectProps, CreationSubmit } from "./creationOptions.ts";
import { useComparisonHandoff } from "./useComparisonHandoff.ts";
import { submitCreation } from "./submitCreation.ts";
import { CarriedProjectInputs } from "./CarriedProjectInputs.tsx";
export function NewProject(props: NewProjectProps) {
	const state = useNewProjectState(props);
	useComparisonHandoff(state);
	const {
		session,
		ensureSession,
		client,
		recoveryChecking,
		recoveryDiscoveryFailed,
		cancelled,
		locale,
		config,
		compareOnLoad,
		directComparison,
		workspaceHeading,
		equipmentFirst,
		opened,
		enterDetails,
		returnToComparison,
		creationPending,
		scope,
		startedWithoutSession,
		roofPermission,
		roofEntry,
		setOpen,
		open,
		trackStart,
	} = state.entry;
	const {
		restored,
		scene,
		setScene,
		draftUnavailable,
		languagePage,
		setLanguageIssue,
		languageIssue,
		languageNotice,
		preliminaryHeading,
		projectForm,
		title,
		setTitle,
		inputs,
		brief,
		edit,
		waitingForProduct,
	} = state.draft;
	const {
		busy,
		failed,
		inputContractRequired,
		projectGone,
		recoveryFailed,
		demandError,
		referenceError,
	} = state.feedback;
	const {
		profileForm,
		setProfileForm,
		setProfileError,
		profileError,
		profileCorrection,
		profile,
		changeProfile,
		invalidDemand,
		reportDemand,
	} = state.load;
	const {
		setWaitingAction,
		waitingAction,
		pendingSubmit,
		checking,
		requests,
		intent,
		intentScope,
		destination,
		admitted,
		restoreCreation,
	} = state.pending;
	function submit(...args: CreationSubmit) {
		return submitCreation(state, ...args);
	}
	function admittedAction(
		action: "details" | "submit",
		...args: Parameters<typeof submit>
	) {
		if (admitted && !checking && !recoveryChecking) {
			if (action === "details") enterDetails?.();
			else void submit(...args);
			return;
		}
		if (!ensureSession || !startedWithoutSession.current) return;
		pendingSubmit.current = args;
		setWaitingAction(action);
		void ensureSession().catch(() => setWaitingAction(null));
	}
	const continueAction = useEffectEvent(() => {
		if (waitingAction === "details") enterDetails?.();
		if (waitingAction === "submit") void submit(...pendingSubmit.current);
	});
	useEffect(() => {
		if (
			waitingAction &&
			admitted &&
			!checking &&
			!recoveryChecking &&
			!recoveryDiscoveryFailed
		) {
			setWaitingAction(null);
			continueAction();
		}
	}, [
		waitingAction,
		admitted,
		checking,
		recoveryChecking,
		recoveryDiscoveryFailed,
	]);
	const selectedRequest = requests.find(
		(request) =>
			request.body === intent.current && request.scope === intentScope.current,
	);
	const chooseLegacy =
		roofEntry && requests.some((record) => record.destination === "design");
	const pendingRequests = (requests.length > 1 || chooseLegacy) && (
		<label className="sc-field">
			<span>{__("Unconfirmed project creations", "linker-tools")}</span>
			<select
				disabled={busy}
				value={selectedRequest ? intentId(selectedRequest) : ""}
				onChange={(event) => {
					const request = requests.find(
						(candidate) => intentId(candidate) === event.currentTarget.value,
					);
					if (!request) return;
					restoreCreation(request);
				}}
			>
				{chooseLegacy && !selectedRequest && (
					<option value="" disabled>
						{__("New project", "linker-tools")}
					</option>
				)}
				{requests.map((request, index) => (
					<option key={intentId(request)} value={intentId(request)}>
						{index + 1}.{" "}
						{compareOnLoad ? preliminaryRecoveryLabel(request) : request.title}
					</option>
				))}
			</select>
		</label>
	);
	const failureMessage = projectGone
		? __(
				"The project this request belonged to was deleted. Your draft is still here; creating it now starts a new project.",
				"linker-tools",
			)
		: inputContractRequired
			? __(
					"This workspace version cannot safely save all data in this project. Keep your local draft and reload the workspace before saving again.",
					"linker-tools",
				)
			: profile.current
				? __(
						"The project and load profile could not be confirmed. Try again to resume this request.",
						"linker-tools",
					)
				: __(
						"Project creation was not confirmed. Retrying uses the same request.",
						"linker-tools",
					);

	const draftNotice = (draftUnavailable ||
		(languageIssue === "storage" && languagePage)) && (
		<Notice
			error
			focusTarget={languageIssue === "storage" ? languageNotice : undefined}
		>
			<LanguageFallback href={languagePage} />
		</Notice>
	);

	return (
		<>
			{draftNotice}
			{languageIssue === "csv" && profileForm.file && (
				<Notice error focusTarget={languageNotice}>
					<p>
						{profileCorrection
							? __(
									"Your CSV changes are still here. Retry the import or compare without this load profile before switching languages.",
									"linker-tools",
								)
							: __(
									"Your CSV is still here. Finish this comparison or remove the file to switch languages.",
									"linker-tools",
								)}
					</p>
					{!intent.current && (
						<button
							type="button"
							className="sc-button"
							onClick={() => {
								setProfileForm(emptyHomepageProfile());
								setProfileError("");
								setLanguageIssue(null);
								const field =
									projectForm.current?.querySelector<HTMLInputElement>(
										'input[name="load_profile"]',
									);
								if (field) field.value = "";
							}}
						>
							{__("Remove CSV", "linker-tools")}
						</button>
					)}
				</Notice>
			)}
			{languageIssue === "number" && (
				<Notice error focusTarget={languageNotice}>
					{__(
						"Check the highlighted value before switching languages.",
						"linker-tools",
					)}
				</Notice>
			)}
			{renderEntry()}
		</>
	);

	function renderEntry() {
		if (compareOnLoad) {
			const disabled =
				busy ||
				creationPending ||
				(!startedWithoutSession.current && (checking || recoveryChecking)) ||
				recoveryDiscoveryFailed ||
				waitingForProduct ||
				(session !== null && !admitted);
			const retry = Boolean(intent.current);
			return (
				<section className="sc-main sc-direction-entry">
					<ProjectDirections
						selectedScene={scene}
						changeScene={(next) => {
							trackStart();
							setScene(next);
						}}
						inputs={inputs}
						title={title}
						changeTitle={setTitle}
						edit={edit}
						config={config ?? { locale, countries: {} }}
						validity={reportDemand}
						disabled={disabled || retry}
						roof={() =>
							admittedAction("submit", undefined, { useRoofPlan: true })
						}
						compare={() => {
							if (
								brief.system_scope &&
								equipmentDraft(inputs).grid_phase != null
							) {
								admittedAction("submit");
							} else {
								preliminaryHeading.current?.focus();
							}
						}}
						compareDisabled={invalidDemand.size > 0}
						details={() => admittedAction("details")}
					/>
					<PreliminaryOptions
						headingRef={preliminaryHeading}
						locale={locale}
						inputs={inputs}
						disabled={disabled || retry || invalidDemand.size > 0}
						choose={(direction) => admittedAction("submit", direction)}
						chooseRetrofit={(keepInverter) =>
							admittedAction("submit", "storage_addition", { keepInverter })
						}
					/>
					{pendingRequests}
					{waitingAction && (
						<p role="status">
							{__("Preparing your workspace…", "linker-tools")}
						</p>
					)}
					{(busy || creationPending) && (
						<p role="status">{__("Creating…", "linker-tools")}</p>
					)}
					{failed && (
						<Notice error>
							<p>{failureMessage}</p>
							<button
								className="sc-button"
								type="button"
								disabled={disabled || inputContractRequired}
								onClick={() => admittedAction("submit")}
							>
								{__("Retry project creation", "linker-tools")}
							</button>
						</Notice>
					)}
					{recoveryFailed && (
						<Notice error>
							{__(
								"Browser recovery is unavailable. The open request can still be retried here.",
								"linker-tools",
							)}
						</Notice>
					)}
				</section>
			);
		}
		if (!open)
			return (
				<button
					className="sc-button sc-primary"
					disabled={
						creationPending ||
						checking ||
						recoveryChecking ||
						recoveryDiscoveryFailed
					}
					onClick={() => {
						setOpen(true);
						opened?.();
					}}
				>
					{__("New project", "linker-tools")}
				</button>
			);
		const compareLabel = directComparison
			? __("Compare project options", "linker-tools")
			: __("New project", "linker-tools");
		const addressForm =
			roofEntry ||
			(failed && destination.current === "roof" && !profileCorrection);
		const editingDisabled =
			busy ||
			creationPending ||
			checking ||
			recoveryChecking ||
			recoveryDiscoveryFailed ||
			!admitted;
		const mapAction = config &&
			(addressForm ||
				(directComparison &&
					brief.system_scope !== "storage_only" &&
					(!intent.current || destination.current === "roof"))) && (
				<RoofMapAction
					config={config}
					site={brief.site}
					client={client}
					scope={scope}
					disabled={editingDisabled || inputContractRequired}
					locked={Boolean(intent.current)}
					busy={busy}
					permitted={roofPermission}
					{...(!addressForm && {
						open: () => void submit(undefined, { openRoof: true }),
					})}
				/>
			);
		const showSummary = !addressForm && (directComparison || workspaceHeading);
		const projectName = title.trim() || __("New project", "linker-tools");
		const site = [
			brief.site.location_label.trim(),
			brief.site.country_code && config?.countries[brief.site.country_code],
		]
			.filter(Boolean)
			.join(" · ");
		const form = (
			<form
				ref={projectForm}
				className={
					directComparison ? "sc-main sc-comparison-intake" : "sc-main"
				}
				aria-label={compareLabel}
				onSubmit={(event) => {
					event.preventDefault();
					const useAddress =
						event.currentTarget.querySelector<HTMLInputElement>(
							'input[name="pvgis_use_address"]',
						)?.checked ?? false;
					void submit(undefined, { useAddress });
				}}
			>
				<CarriedProjectInputs state={state} />
				{pendingRequests}
				{demandError && (
					<Notice error>
						{__(
							"Choose a project type and purpose. For backup, enter the load and how long it must run.",
							"linker-tools",
						)}
					</Notice>
				)}
				{profileError && <Notice error>{profileError}</Notice>}
				{referenceError && (
					<Notice error>
						{referenceError === "addressService"
							? __(
									"Address search is unavailable right now. Your details are still here; please try again.",
									"linker-tools",
								)
							: referenceError === "location"
								? __(
										"The location could not be found. Check the country and address, then try again.",
										"linker-tools",
									)
								: __(
										"Complete the site coordinates, array details and PVGIS settings to compare systems.",
										"linker-tools",
									)}
					</Notice>
				)}
				{addressForm && config ? (
					<RoofStart
						config={config}
						site={brief.site}
						disabled={editingDisabled || inputContractRequired}
						locked={Boolean(intent.current)}
						action={mapAction}
						compareSite={() =>
							void submit(undefined, { compareRoofSite: true })
						}
						openPlan={() => {
							roofPermission.current = null;
							void submit(undefined, { useRoofPlan: true });
						}}
						change={(site) =>
							edit((current) => ({ ...current, brief: { ...brief, site } }))
						}
					/>
				) : (
					<ProjectDetails
						inputs={inputs}
						config={config ?? { locale, countries: {} }}
						disabled={editingDisabled}
						roofAction={mapAction}
						edit={edit}
						creation={{
							...(returnToComparison &&
								!profileForm.file && {
									returnToComparison,
									comparisonDisabled: invalidDemand.has("annual"),
								}),
							title,
							changeTitle: setTitle,
							locked: Boolean(intent.current),
							submitDisabled: waitingForProduct,
							comparison: directComparison,
							preliminary: directComparison,
							...(busy
								? {
										submitLabel: directComparison
											? __("Preparing comparison…", "linker-tools")
											: __("Creating…", "linker-tools"),
									}
								: failed
									? {
											submitLabel: directComparison
												? __("Try again", "linker-tools")
												: __("Retry project creation", "linker-tools"),
										}
									: directComparison
										? { submitLabel: __("Compare systems", "linker-tools") }
										: {}),
						}}
						demand={
							directComparison ? (
								<HomepageDemand
									inputs={inputs}
									brief={brief}
									locale={locale}
									addressLookup={Boolean(config?.googleMapsApiKey)}
									usePvAddress={restored?.usePvAddress ?? false}
									edit={edit}
									validity={reportDemand}
								/>
							) : returnToComparison ? (
								<div className="sc-fields">
									<AnnualElectricityUse
										brief={brief}
										locale={locale}
										edit={edit}
										validity={reportDemand}
									/>
								</div>
							) : undefined
						}
						profile={
							directComparison &&
							(!intent.current || profileCorrection) && (
								<HomepageLoadProfile
									form={profileForm}
									locale={locale}
									disabled={busy || checking || !admitted}
									change={changeProfile}
									{...(profileCorrection && {
										discard: () =>
											void submit(undefined, { discardProfile: true }),
									})}
								/>
							)
						}
						equipmentFirst={equipmentFirst}
						existingEquipment={
							config && (
								<ProjectEquipment
									inputs={inputs}
									client={client}
									scope={scope}
									disabled={busy || Boolean(intent.current)}
									edit={edit}
									initiallyOpen={equipmentFirst}
								/>
							)
						}
					/>
				)}
				{cancelled && !intent.current && (
					<button
						className="sc-button"
						type="button"
						disabled={busy}
						onClick={cancelled}
					>
						{__("Cancel", "linker-tools")}
					</button>
				)}
				{failed && <Notice error>{failureMessage}</Notice>}

				{recoveryFailed && (
					<Notice error>
						{__(
							"Browser recovery is unavailable. The open request can still be retried here.",
							"linker-tools",
						)}
					</Notice>
				)}
			</form>
		);
		if (!showSummary) return form;
		return (
			<>
				{workspaceHeading && (
					<ProjectHeading title={projectName} location={site} />
				)}
				<div className="sc-layout sc-intake-layout">
					{form}
					<ProjectSummary
						title={projectName}
						facts={[
							[
								__("Planned system", "linker-tools"),
								brief.system_scope
									? systemNames()[brief.system_scope]
									: __("Not specified", "linker-tools"),
							],
							...projectFacts(inputs, locale),
						]}
					/>
				</div>
			</>
		);
	}
}

function preliminaryRecoveryLabel(record: ScopedCreation): string {
	const inputs = readObject(JSON.parse(record.body).inputs);
	const scope = readBrief(inputs.brief ?? emptyBrief()).system_scope;
	return scope ? systemNames()[scope] : record.title;
}
