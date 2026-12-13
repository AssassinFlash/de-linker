import {
	writeComparisonDraft,
	type ComparisonDraft,
} from "../data/comparisonDraft.ts";
import { useEffect, useEffectEvent } from "react";
import { flushSync } from "react-dom";

import type { NewProjectState } from "./useNewProjectState.ts";
import type { LanguageIssue } from "./creationOptions.ts";
export function useComparisonHandoff(state: NewProjectState) {
	const {
		session,
		ensureSession,
		client,
		entryHints,
		compareOnLoad,
		directComparison,
		scope,
	} = state.entry;
	const {
		draftEntry,
		source,
		restored,
		draftId,
		scene,
		savedDraft,
		setDraftUnavailable,
		setLanguagePage,
		setLanguageIssue,
		languageNotice,
		projectForm,
		useHints,
		title,
		draft,
		carriedProduct,
		inputs,
	} = state.draft;
	const { profileForm, profileCorrection, editedCorrection, invalidDemand } =
		state.load;
	const { intent, admitted } = state.pending;
	const currentDraft = useEffectEvent(
		(owner: string): ComparisonDraft | null =>
			intent.current
				? null
				: {
						id: (draftId.current ??= crypto.randomUUID()),
						scope: owner,
						source,
						scene,
						title,
						inputs: directComparison ? inputs : draft,
						useHints,
						carriedProduct,
					},
	);
	const currentLanguageIssue = useEffectEvent((): LanguageIssue | null => {
		if (!directComparison) return null;
		if (profileForm.file) return "csv";
		if (
			invalidDemand.size ||
			projectForm.current?.querySelector(
				'[aria-invalid="true"], input:out-of-range',
			)
		)
			return "number";
		return null;
	});
	useEffect(() => {
		if (
			!draftEntry ||
			(intent.current && !(profileCorrection && editedCorrection)) ||
			(!admitted && (session !== null || !ensureSession)) ||
			(!draft &&
				!title &&
				useHints &&
				!draftId.current &&
				!profileForm.file &&
				!invalidDemand.size &&
				!entryHints)
		)
			return;
		function save(
			draft: ComparisonDraft,
			languageUrl = savedDraft.current?.languageUrl,
		) {
			const usePvAddress =
				projectForm.current?.querySelector<HTMLInputElement>(
					'input[name="pvgis_use_address"]',
				)?.checked ?? false;
			const next = {
				...draft,
				usePvAddress,
				...(languageUrl && { languageUrl }),
			};
			writeComparisonDraft(next, languageUrl);
			savedDraft.current = next;
		}
		const record = currentDraft(scope);
		if (record && admitted) {
			try {
				save(record);
				setDraftUnavailable(false);
			} catch {
				setDraftUnavailable(true);
			}
		}
		function showLanguageIssue(event: MouseEvent, reason: LanguageIssue) {
			event.preventDefault();
			flushSync(() => {
				setLanguageIssue(reason);
				if (reason === "storage") setDraftUnavailable(true);
			});
			const notice = languageNotice.current;
			notice?.focus({ preventScroll: true });
			notice?.scrollIntoView({ block: "center", behavior: "instant" });
		}
		async function handoff(event: MouseEvent) {
			if (
				event.defaultPrevented ||
				event.button !== 0 ||
				event.altKey ||
				event.ctrlKey ||
				event.metaKey ||
				event.shiftKey
			)
				return;
			const target = event.target;
			if (!(target instanceof window.Element)) return;
			const link = target.closest<HTMLAnchorElement>(
				"header a[hreflang][lang], footer a[hreflang][lang]",
			);
			if (
				!link ||
				(link.target && link.target.toLowerCase() !== "_self") ||
				new URL(link.href).origin !== location.origin
			)
				return;
			const destination = link.href;
			const issue = currentLanguageIssue();
			if (issue) {
				showLanguageIssue(event, issue);
				return;
			}
			if (!record) return;
			if (window.linkerFunctionalConsent?.() !== true) {
				setLanguagePage(destination);
				showLanguageIssue(event, "storage");
				return;
			}
			let owner = scope;
			if (!admitted) {
				if (!ensureSession) return;
				event.preventDefault();
				try {
					owner = (await ensureSession()).query_scope;
				} catch {
					return;
				}
				if (!client.isCurrentScope(owner)) return;
				const latestIssue = currentLanguageIssue();
				if (latestIssue) {
					showLanguageIssue(event, latestIssue);
					return;
				}
			}
			const latest = currentDraft(owner);
			if (!latest) return;
			if (window.linkerFunctionalConsent?.() !== true) {
				setLanguagePage(destination);
				showLanguageIssue(event, "storage");
				return;
			}
			try {
				save(latest, destination);
			} catch {
				setLanguagePage(destination);
				showLanguageIssue(event, "storage");
				return;
			}
			if (!admitted) window.location.assign(destination);
		}
		document.addEventListener("click", handoff, true);
		return () => document.removeEventListener("click", handoff, true);
	}, [
		scene,
		draftEntry,
		compareOnLoad,
		directComparison,
		carriedProduct,
		entryHints,
		profileForm.file,
		profileCorrection,
		editedCorrection,
		invalidDemand.size,
		admitted,
		draft,
		title,
		useHints,
		scope,
		session,
		ensureSession,
		client,
		source,
	]);
	useEffect(() => {
		if (directComparison && restored?.languageUrl === location.href)
			projectForm.current?.scrollIntoView({ block: "start" });
	}, [directComparison, restored]);
}
