import { forgetComparisonDraft } from "../data/comparisonDraft.ts";
import { ApiError } from "../data/protocol.ts";
import { readObject, readProject, wire } from "../data/readProtocol.ts";
import type { Brief } from "../domain/brief.ts";
import { readBrief } from "../domain/brief.ts";
import { readScenarioDraft } from "../domain/energyScenario.ts";
import { issueLabel } from "./ProfileLabels.ts";
import {
	attachHomepageProfile,
	prepareHomepageProfile,
} from "../data/homepageProfile.ts";
import {
	emptyHomepageProfile,
	homepageProfileFile,
	restoreHomepageProfile,
} from "./configurator/HomepageLoadProfile.tsx";
import { hasPlant } from "../domain/equipmentPlant.ts";
import { projectInputContract } from "../domain/draft.ts";
import { __ } from "../i18n.ts";
import {
	allowRoofImagery,
	clearRoofImageryConsent,
} from "../data/roofImageryConsent.ts";
import { locateProjectSite } from "../data/googleMaps.ts";
import { MAX_PROJECT_TITLE_LENGTH } from "../data/projectIndex.ts";
import { changeExistingSystem } from "../domain/existingSystem.ts";
import {
	isHomepagePvReferenceReady,
	prepareHomepagePvReference,
} from "./configurator/HomepagePvReference.tsx";
import { energyGoal } from "../domain/energyGoal.ts";

import type { NewProjectState } from "./useNewProjectState.ts";
import type { CreationOptions } from "./creationOptions.ts";
import { replaceCreationReceipt } from "./replaceCreationReceipt.ts";
export async function submitCreation(
	state: NewProjectState,
	direction?: NonNullable<Brief["system_scope"]>,
	{
		discardProfile = false,
		useAddress = false,
		openRoof = false,
		useRoofPlan = false,
		compareRoofSite = false,
		keepInverter,
	}: CreationOptions = {},
) {
	const {
		session,
		client,
		store,
		created,
		recheck,
		recoveryChecking,
		recoveryDiscoveryFailed,
		locale,
		config,
		directComparison,
		creationPending,
		beginCreation,
		scope,
		roofPermission,
		roofEntry,
		setOpen,
		trackStart,
	} = state.entry;
	const {
		draftId,
		savedDraft,
		title,
		setTitle,
		setDraft,
		setRecoveredInputs,
		inputs,
		brief,
		waitingForProduct,
	} = state.draft;
	const {
		setBusy,
		setFailed,
		setInputContractRequired,
		setProjectGone,
		setRecoveryFailed,
		setDemandError,
		setReferenceError,
	} = state.feedback;
	const {
		profileForm,
		setProfileForm,
		setProfileError,
		profileCorrection,
		setProfileCorrection,
		setEditedCorrection,
		profile,
		invalidDemand,
	} = state.load;
	const {
		checking,
		setRequests,
		intent,
		intentScope,
		destination,
		lifetime,
		sending,
		stored,
		replacement,
	} = state.pending;
	const roofPlan = useRoofPlan || destination.current === "roof-plan";
	const roof =
		!compareRoofSite &&
		(roofEntry || openRoof || destination.current === "roof");
	if (
		!session ||
		sending.current ||
		creationPending ||
		checking ||
		recoveryChecking ||
		recoveryDiscoveryFailed ||
		waitingForProduct ||
		!client.isCurrentScope(scope) ||
		(intent.current && !state.pending.canRead(intentScope.current)) ||
		(!intent.current &&
			!direction &&
			!compareRoofSite &&
			(roof || roofPlan
				? !roofPlan &&
					(!brief.site.country_code || !brief.site.location_label.trim())
				: !directComparison && (!title.trim() || !brief.system_scope)))
	)
		return;
	if (directComparison && !roof && !intent.current) {
		const goal = energyGoal(inputs);
		const invalidVisible =
			invalidDemand.has("annual") ||
			(invalidDemand.has("pv") &&
				brief.system_scope !== "storage_only" &&
				!hasPlant(inputs)) ||
			(goal === "backup" &&
				(invalidDemand.has("load") || invalidDemand.has("duration"))) ||
			(goal === "peak" && invalidDemand.has("peak"));
		if (invalidVisible) {
			setDemandError(true);
			return;
		}
		if (
			invalidDemand.has("coordinates") ||
			!isHomepagePvReferenceReady(inputs, brief, useAddress)
		) {
			setReferenceError(
				useAddress &&
					(!brief.site.country_code || !brief.site.location_label.trim())
					? "location"
					: "settings",
			);
			return;
		}
	}
	const editableProfile =
		directComparison && (!intent.current || profileCorrection);
	const file =
		editableProfile && !discardProfile
			? homepageProfileFile(profileForm)
			: null;
	if (
		editableProfile &&
		!discardProfile &&
		(profileForm.file || profileCorrection) &&
		!file
	) {
		setProfileError(
			__(
				"Check the profile columns, units and time interval, then try again.",
				"linker-tools",
			),
		);
		return;
	}
	if (
		file &&
		!roof &&
		energyGoal(inputs) === "peak" &&
		readScenarioDraft(inputs.energy_scenario).schedule.some(
			(period) => period.import_cap_kw === null,
		)
	) {
		setProfileError(
			__(
				"Enter your target grid import limit to compare peak reduction.",
				"linker-tools",
			),
		);
		return;
	}
	const releaseCreation = beginCreation?.();
	if (releaseCreation === null) return;
	const instance = lifetime.current;
	const submittedFrom = location.href;
	if (!intent.current) {
		intentScope.current = scope;
		state.pending.confirmedProject.current = undefined;
		stored.current = false;
		replacement.current = null;
	}
	const originScope = intentScope.current;

	sending.current = true;
	setBusy(true);
	setReferenceError(null);
	setFailed(false);
	setProjectGone(false);
	setInputContractRequired(false);
	let creationConfirmed = false;
	try {
		const previousProfile = profileCorrection ? profile.current : undefined;
		let nextProfile = editableProfile ? undefined : profile.current;
		if (file) {
			try {
				nextProfile = await prepareHomepageProfile(
					file,
					session.runtime.limits,
				);
			} catch (error) {
				setProfileError(
					error instanceof ApiError &&
						(error.code === "file_size" || error.code === "body_too_large")
						? __("The file is empty or too large.", "linker-tools")
						: __(
								"Check the profile columns, units and time interval, then try again.",
								"linker-tools",
							),
				);
				return;
			}
		}
		if (lifetime.current !== instance) return;
		if (!intent.current) {
			let submittedInputs =
				keepInverter === undefined
					? inputs
					: changeExistingSystem(inputs, { keep_inverter: keepInverter });
			if ((roof && !roofPlan) || (directComparison && useAddress)) {
				try {
					if (roof && config) {
						if (!config.googleMapsApiKey) {
							setReferenceError("addressService");
							return;
						}
						const site = await locateProjectSite(brief.site, config);
						if (!site) {
							if (lifetime.current === instance) setReferenceError("location");
							return;
						}
						submittedInputs = { ...inputs, brief: { ...brief, site } };
					} else
						submittedInputs = await prepareHomepagePvReference(
							inputs,
							config ?? { locale },
							useAddress,
						);
				} catch {
					if (lifetime.current === instance)
						setReferenceError(roof ? "addressService" : "location");
					return;
				}
				if (lifetime.current !== instance) return;
			}
			const submittedBrief = readBrief(submittedInputs.brief);
			intent.current = wire(
				{
					schema_version: 1,
					input_contract: projectInputContract,
					title:
						title.trim() ||
						(roof && submittedBrief.site.location_label.trim()
							? submittedBrief.site.location_label
									.trim()
									.slice(0, MAX_PROJECT_TITLE_LENGTH)
							: __("New project", "linker-tools")),
					inputs: {
						...submittedInputs,
						brief: {
							...submittedBrief,
							system_scope: direction ?? submittedBrief.system_scope,
							site: {
								...submittedBrief.site,
								location_label: submittedBrief.site.location_label.trim(),
							},
						},
					},
					key: crypto.randomUUID(),
				},
				session.runtime.limits.max_json_depth,
				session.runtime.limits.max_body_bytes,
			);
			destination.current = compareRoofSite
				? "roof-comparison"
				: roofPlan
					? "roof-plan"
					: roof
						? "roof"
						: directComparison && !direction
							? "guided-comparison"
							: direction
								? "preliminary-review"
								: brief.system_scope === "storage_only"
									? null
									: "design";
		}
		if (replacement.current && !(await replaceCreationReceipt(state, instance)))
			return;
		await store
			.writeCreation(
				originScope,
				intent.current,
				destination.current,
				nextProfile,
				previousProfile ? { previous: previousProfile } : undefined,
			)
			.then(() => {
				stored.current = true;
				if (directComparison && savedDraft.current) {
					forgetComparisonDraft(savedDraft.current);
					savedDraft.current = null;
					draftId.current = undefined;
				}
			})
			.catch((error: unknown) => {
				if (lifetime.current === instance) setRecoveryFailed(true);
				if (
					previousProfile ||
					(error instanceof Error &&
						error.message === "creation_intent_conflict")
				)
					throw error;
			});
		if (lifetime.current !== instance) return;
		profile.current = nextProfile;
		setProfileCorrection(false);
		if (!state.pending.canRead(originScope)) {
			setFailed(true);
			return;
		}
		let project = readProject(
			await client.send("projects/create", intent.current, scope),
		);
		if (lifetime.current !== instance) return;
		if (!state.pending.canRead(originScope)) {
			setFailed(true);
			return;
		}
		creationConfirmed = true;
		state.pending.confirmedProject.current = project.id;
		trackStart();
		if (profile.current) {
			if (stored.current) {
				await store.bindCreation(originScope, intent.current, project.id);
				if (
					lifetime.current !== instance ||
					!state.pending.canRead(originScope)
				)
					return;
			}
			try {
				project = await attachHomepageProfile(
					client,
					session,
					project,
					profile.current,
				);
			} catch (error) {
				if (lifetime.current !== instance) return;
				if (!(error instanceof ApiError && error.profileIssue)) throw error;
				const issue = error.profileIssue;
				await store.writeCreation(
					originScope,
					intent.current,
					destination.current,
					profile.current,
					{ previous: profile.current, issue },
				);
				if (lifetime.current !== instance) return;
				setProfileForm(restoreHomepageProfile(profile.current));
				setProfileCorrection(true);
				setEditedCorrection(false);
				setProfileError(issueLabel(issue.issue));
				return;
			}
		}
		if (lifetime.current !== instance) return;
		if (!state.pending.canRead(originScope)) {
			setFailed(true);
			return;
		}
		await store.clearCreation(originScope, intent.current).catch(() => {
			if (lifetime.current === instance) setRecoveryFailed(true);
		});
		if (lifetime.current !== instance) return;
		const createdBrief =
			project.inputs.brief === undefined
				? null
				: readBrief(project.inputs.brief);
		if (
			destination.current === "roof" &&
			location.href === submittedFrom &&
			client.isCurrentScope(scope)
		) {
			if (roofPermission.current)
				allowRoofImagery(project.id, roofPermission.current);
			else clearRoofImageryConsent();
		}
		if (
			!created(
				project,
				destination.current === "roof-comparison"
					? "guided-comparison"
					: (destination.current ??
							(createdBrief?.system_scope === "storage_only"
								? "energy"
								: undefined)),
				location.href === submittedFrom,
			)
		) {
			setFailed(true);
			return;
		}
		if (savedDraft.current) {
			forgetComparisonDraft(savedDraft.current);
			savedDraft.current = null;
			draftId.current = undefined;
		}
		const completed = intent.current;
		setRequests((records) =>
			records.filter(
				(record) => record.scope !== originScope || record.body !== completed,
			),
		);
		state.pending.confirmedProject.current = undefined;
		stored.current = false;
		intent.current = null;
		destination.current = null;
		profile.current = undefined;
		setProfileForm(emptyHomepageProfile());
		setProfileCorrection(false);
		setProfileError("");
		setOpen(false);
		setTitle("");
		setDraft(null);
		setRecoveredInputs(null);
	} catch (error) {
		if (lifetime.current !== instance) return;
		setFailed(true);
		setInputContractRequired(
			error instanceof ApiError &&
				error.status === 422 &&
				error.code === "project_input_contract_required",
		);
		if (
			error instanceof ApiError &&
			(error.status === 401 ||
				error.status === 403 ||
				error.code === "session_changed")
		)
			recheck();
		// A creation receipt names its project. Once that project is deleted
		// the receipt can never replay, so the stored request is dead. Keep
		// the draft's own command and only replace its key, so the next
		// attempt creates the same project content instead of an empty one.
		if (
			error instanceof ApiError &&
			!creationConfirmed &&
			error.status === 404 &&
			error.code === "not_found" &&
			intent.current !== null
		) {
			const dead = intent.current,
				key = crypto.randomUUID();
			const body = wire(
				{ ...readObject(JSON.parse(dead)), key },
				session.runtime.limits.max_json_depth,
				session.runtime.limits.max_body_bytes,
			);
			replacement.current = { dead, body, key };
			setProjectGone(true);
			await replaceCreationReceipt(state, instance);
		}
	} finally {
		releaseCreation?.();
		sending.current = false;
		if (lifetime.current === instance) setBusy(false);
	}
}
