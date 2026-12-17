import { matchingCreations } from "./creationOptions.ts";
import {
	readComparisonDraft,
	type ComparisonDraft,
} from "../data/comparisonDraft.ts";
import { useCallback, useEffect, useRef, useState } from "react";
import type { JsonObject } from "../data/protocol.ts";
import type { CreationDestination } from "../data/DraftStore.ts";
import { creationIntents } from "../data/recoveryIntents.ts";
import type { ScopedCreation } from "../data/recoveryIntents.ts";
import { readObject } from "../data/readProtocol.ts";
import { blankBrief, emptyBrief, readBrief } from "../domain/brief.ts";
import { changeEquipment, equipmentDraft } from "../domain/equipment.ts";
import { issueLabel } from "./ProfileLabels.ts";
import type { HomepageProfileUpload } from "../data/homepageProfile.ts";
import {
	emptyHomepageProfile,
	restoreHomepageProfile,
} from "./configurator/HomepageLoadProfile.tsx";
import type { HomepageProfileForm } from "./configurator/HomepageLoadProfile.tsx";
import { hasPlant } from "../domain/equipmentPlant.ts";
import { __ } from "../i18n.ts";
import { useEquipmentProducts } from "../data/equipmentProducts.ts";
import { entryInputs, placedProduct } from "../domain/entryHints.ts";
import type { PlaceImagery } from "../domain/place.ts";
import { changeEnergyGoal } from "../domain/energyGoal.ts";

import type {
	NewProjectProps,
	LanguageIssue,
	CreationSubmit,
} from "./creationOptions.ts";
export function useNewProjectState({
	session,
	ensureSession,
	client,
	store,
	created,
	recheck,
	recoveryScopes,
	recoveryChecking = false,
	recoveryDiscoveryFailed = false,
	entryHints = null,
	initialProject = null,
	cancelled,
	locale = "en",
	config,
	openOnLoad = false,
	compareOnLoad = false,
	directComparison = false,
	workspaceHeading = false,
	equipmentFirst = false,
	opened,
	enterDetails,
	returnToComparison,
	creationPending = false,
	beginCreation,
}: NewProjectProps) {
	const scope = session?.query_scope ?? "";
	const startedWithoutSession = useRef(session === null);
	const roofPermission = useRef<PlaceImagery | null>(null);
	const roofEntry = Boolean(
		config &&
		entryHints?.roof &&
		!initialProject &&
		!directComparison &&
		!compareOnLoad,
	);
	const [open, setOpen] = useState(
		Boolean(entryHints || initialProject || openOnLoad || compareOnLoad),
	);
	const openedOnLoad = useRef(openOnLoad);
	const comparisonStarted = useRef(false);
	function trackStart() {
		if (!comparisonStarted.current)
			comparisonStarted.current = Boolean(
				window.linkerTrack?.("configurator_start"),
			);
	}
	const draftEntry =
		directComparison || compareOnLoad || Boolean(returnToComparison);
	const source = JSON.stringify(entryHints);
	const [restored] = useState(() =>
		draftEntry && scope ? readComparisonDraft(scope, source) : null,
	);
	const draftId = useRef(restored?.id);
	const [scene, setScene] = useState<NonNullable<
		ComparisonDraft["scene"]
	> | null>(restored?.scene ?? null);
	const savedDraft = useRef<ComparisonDraft | null>(null);
	const [draftUnavailable, setDraftUnavailable] = useState(false);
	const [languagePage, setLanguagePage] = useState("");
	const [languageIssue, setLanguageIssue] = useState<LanguageIssue | null>(
		null,
	);
	const languageNotice = useRef<HTMLDivElement>(null);
	const preliminaryHeading = useRef<HTMLHeadingElement>(null);
	const projectForm = useRef<HTMLFormElement>(null);
	const [useHints, setUseHints] = useState(restored?.useHints ?? true);
	const [title, setTitle] = useState(
		restored?.title ?? initialProject?.title ?? "",
	);
	const [busy, setBusy] = useState(false);
	const [failed, setFailed] = useState(false);
	const [inputContractRequired, setInputContractRequired] = useState(false);
	const [projectGone, setProjectGone] = useState(false);
	const [recoveryFailed, setRecoveryFailed] = useState(false);
	const [demandError, setDemandError] = useState(false);
	const [referenceError, setReferenceError] = useState<
		"settings" | "location" | "addressService" | null
	>(null);
	const [profileForm, setProfileForm] = useState(emptyHomepageProfile);
	const [profileError, setProfileError] = useState("");
	const [profileCorrection, setProfileCorrection] = useState(false);
	const [editedCorrection, setEditedCorrection] = useState(false);
	const profile = useRef<HomepageProfileUpload | undefined>(undefined);
	const changeProfile = useCallback(
		(patch: Partial<HomepageProfileForm>) => {
			// Permission and mapping belong to one file, including during a correction.
			setProfileForm((current) => ({
				...(patch.file ? emptyHomepageProfile() : current),
				...patch,
			}));
			if (patch.mappingValid === undefined) setProfileError("");
			if (profileCorrection && patch.mappingValid !== true)
				setEditedCorrection(true);
		},
		[profileCorrection],
	);
	const [invalidDemand, setInvalidDemand] = useState<ReadonlySet<string>>(
		new Set(),
	);
	const reportDemand = useCallback((field: string, valid: boolean) => {
		setInvalidDemand((before) => {
			if (before.has(field) === !valid) return before;
			const next = new Set(before);
			if (valid) next.delete(field);
			else next.add(field);
			return next;
		});
	}, []);
	const catalog = useEquipmentProducts(
		client,
		scope,
		Boolean(scope && entryHints?.productId),
	);
	const [draft, setDraft] = useState<JsonObject | null>(
		restored?.inputs ?? null,
	);
	const [carriedProduct, setCarriedProduct] = useState(
		restored?.carriedProduct ?? true,
	);
	const [recoveredInputs, setRecoveredInputs] = useState<JsonObject | null>(
		null,
	);
	const proposed = catalog.data?.prepared
		? catalog.data.products.find((item) => item.id === entryHints?.productId)
		: undefined;
	const product = proposed ? placedProduct([proposed], proposed.id) : null;
	const seed =
		initialProject?.inputs ??
		(entryHints && useHints
			? entryInputs(
					entryHints,
					__(
						"Values carried from a tool link. Review them for this project.",
						"linker-tools",
					),
					__(
						"Backup supply requested; accessories may be considered.",
						"linker-tools",
					),
				)
			: { brief: blankBrief });
	const seedBrief =
		seed.brief === undefined ? blankBrief : readBrief(seed.brief);
	const needsDefaultScope =
		!compareOnLoad &&
		!returnToComparison &&
		!directComparison &&
		!roofEntry &&
		seedBrief.system_scope === null;
	const initialInputs = {
		...seed,
		brief: needsDefaultScope
			? { ...seedBrief, system_scope: "new_pv_storage" }
			: seedBrief,
	};
	const goal = useHints ? entryHints?.commercialGoal : undefined;
	const commercialInputs =
		goal === "ev_buffer"
			? {
					...initialInputs,
					brief: {
						...initialInputs.brief,
						project_note: __("Buffer peaks from EV charging.", "linker-tools"),
					},
				}
			: initialInputs;
	const seeded = goal
		? changeEnergyGoal(
				commercialInputs,
				goal === "backup"
					? "backup"
					: goal === "self_consumption"
						? "self"
						: "peak",
			)
		: useHints && entryHints?.backup && entryHints.backup !== "none"
			? changeEnergyGoal(initialInputs, "backup")
			: initialInputs;
	const draftInputs = draft ?? seeded;
	const inputs: JsonObject =
		recoveredInputs ??
		(product && useHints && carriedProduct && !hasPlant(draftInputs)
			? withProduct(draftInputs, product)
			: draftInputs);
	const brief =
		inputs.brief === undefined ? emptyBrief() : readBrief(inputs.brief);
	function edit(operation: (inputs: JsonObject) => JsonObject) {
		if (busy || intent.current || (session && !client.isCurrentScope(scope)))
			return false;
		const changed = operation(inputs);
		if (
			product &&
			useHints &&
			carriedProduct &&
			changed.equipment_setup !== inputs.equipment_setup
		)
			setCarriedProduct(false);
		setDraft(changed);
		setLanguageIssue(null);
		setDemandError(false);
		setReferenceError(null);
		return true;
	}
	const [waitingAction, setWaitingAction] = useState<
		"details" | "submit" | null
	>(null);
	const pendingSubmit = useRef<CreationSubmit>([]);
	const [checking, setChecking] = useState(true);
	const [requests, setRequests] = useState<readonly ScopedCreation[]>([]);
	const intent = useRef<string | null>(null);
	const intentScope = useRef(scope);
	const destination = useRef<CreationDestination | null>(null);
	const lifetime = useRef(0);
	const sending = useRef(false);
	const admitted = Boolean(scope && client.isCurrentScope(scope));
	const grants = useRef(recoveryScopes);
	grants.current =
		recoveryChecking || recoveryDiscoveryFailed ? undefined : recoveryScopes;
	const canRead = (owner: string) =>
		Boolean(
			scope &&
			client.isCurrentScope(scope) &&
			(scope === owner || grants.current?.includes(owner)),
		);

	// A failed IndexedDB replacement must not turn one creation into two live receipts.
	const stored = useRef(false);
	const confirmedProject = useRef<string | undefined>(undefined);
	const replacement = useRef<{
		dead: string;
		body: string;
		key: string;
	} | null>(null);
	const waitingForProduct = Boolean(
		!intent.current && useHints && entryHints?.productId && catalog.isPending,
	);
	const hasCarriedValues =
		entryHints &&
		[
			entryHints.annualKwh,
			entryHints.pvKw,
			entryHints.phase,
			entryHints.backup,
			entryHints.postalCode,
			entryHints.productId,
		].some((v) => v !== null);
	useEffect(() => {
		if (openOnLoad && !openedOnLoad.current) {
			openedOnLoad.current = true;
			setOpen(true);
		}
	}, [openOnLoad]);
	useEffect(() => {
		lifetime.current++;
		return () => {
			lifetime.current++;
		};
	}, [scope]);
	useEffect(() => {
		if (recoveryChecking || !admitted) return;
		let active = true;
		setChecking(true);
		void creationIntents(store, recoveryScopes ?? [scope])
			.then((records) => {
				if (!active || !client.isCurrentScope(scope)) return;
				const matching = matchingCreations(records, {
					roofEntry,
					directComparison,
					compareOnLoad,
				});
				setRequests(matching);
				if (matching.length) setOpen(true);
			})
			.catch(() => {
				if (active) setRecoveryFailed(true);
			})
			.finally(() => {
				if (active) setChecking(false);
			});
		return () => {
			active = false;
		};
	}, [
		admitted,
		client,
		scope,
		store,
		recoveryScopes,
		recoveryChecking,
		compareOnLoad,
		directComparison,
		roofEntry,
	]);

	function restoreCreation(record: ScopedCreation) {
		if (
			busy ||
			recoveryChecking ||
			recoveryDiscoveryFailed ||
			!canRead(record.scope)
		)
			return;
		setWaitingAction(null);
		intent.current = record.body;
		confirmedProject.current = record.projectId;
		stored.current = true;
		replacement.current = null;
		const { profile: savedProfile, profileIssue: issue } = record;
		profile.current = savedProfile;
		setProfileForm(
			savedProfile && issue
				? restoreHomepageProfile(savedProfile)
				: emptyHomepageProfile(),
		);
		setProfileCorrection(Boolean(issue));
		setEditedCorrection(false);
		setProfileError(issue ? issueLabel(issue.issue) : "");
		intentScope.current = record.scope;
		destination.current = record.destination;
		setTitle(record.title);
		setRecoveredInputs(readObject(JSON.parse(record.body).inputs));
		setProjectGone(false);
		setInputContractRequired(false);
		setOpen(true);
		setFailed(!issue);
	}
	return {
		entry: {
			session,
			ensureSession,
			client,
			store,
			created,
			recheck,
			recoveryChecking,
			recoveryDiscoveryFailed,
			entryHints,
			initialProject,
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
			beginCreation,
			scope,
			startedWithoutSession,
			roofPermission,
			roofEntry,
			setOpen,
			open,
			trackStart,
		},
		draft: {
			draftEntry,
			source,
			restored,
			draftId,
			scene,
			setScene,
			savedDraft,
			setDraftUnavailable,
			draftUnavailable,
			setLanguagePage,
			languagePage,
			setLanguageIssue,
			languageIssue,
			languageNotice,
			preliminaryHeading,
			projectForm,
			useHints,
			setUseHints,
			title,
			setTitle,
			catalog,
			draft,
			setDraft,
			carriedProduct,
			setCarriedProduct,
			setRecoveredInputs,
			proposed,
			product,
			inputs,
			brief,
			edit,
			waitingForProduct,
			hasCarriedValues,
		},
		feedback: {
			setBusy,
			busy,
			setFailed,
			failed,
			setInputContractRequired,
			inputContractRequired,
			setProjectGone,
			projectGone,
			setRecoveryFailed,
			recoveryFailed,
			setDemandError,
			demandError,
			setReferenceError,
			referenceError,
		},
		load: {
			profileForm,
			setProfileForm,
			setProfileError,
			profileError,
			profileCorrection,
			setProfileCorrection,
			editedCorrection,
			setEditedCorrection,
			profile,
			changeProfile,
			invalidDemand,
			reportDemand,
		},
		pending: {
			setWaitingAction,
			waitingAction,
			pendingSubmit,
			checking,
			setRequests,
			requests,
			intent,
			intentScope,
			destination,
			lifetime,
			sending,
			admitted,
			canRead,
			restoreCreation,
			confirmedProject,
			stored,
			replacement,
		},
	};
}
export type NewProjectState = ReturnType<typeof useNewProjectState>;

function withProduct(
	inputs: JsonObject,
	product: NonNullable<ReturnType<typeof placedProduct>>,
): JsonObject {
	const setup = equipmentDraft(inputs);
	if (product.field === "accessory") {
		const ids = setup.accessory_product_ids as readonly number[];
		return ids.includes(product.id)
			? inputs
			: changeEquipment(inputs, {
					accessory_product_ids: [...ids, product.id],
				});
	}
	const field =
		product.field === "inverter" ? "inverter_product_id" : "battery_product_id";
	return setup[field] === null
		? changeEquipment(inputs, { [field]: product.id })
		: inputs;
}
