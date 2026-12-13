import { emptyHomepageProfile } from "./configurator/HomepageLoadProfile.tsx";
import { useState, useRef, useEffect } from "react";
import { __ } from "../i18n.ts";
import type { NewProjectState } from "./useNewProjectState.ts";
import type { ScopedCreation } from "../data/recoveryIntents.ts";

/** Project titles can be street addresses. Show only local dates and
 * sequence numbers until the account holder chooses a specific request. */
export function useCreationRecovery(
	state: NewProjectState,
	retiredProjects?: readonly string[],
) {
	const {
		locale,
		client,
		scope,
		store,
		recoveryChecking,
		recoveryDiscoveryFailed,
		creationPending,
	} = state.entry;
	const {
		requests,
		intent,
		intentScope,
		restoreCreation,
		canRead,
		checking,
		lifetime,
		setRequests,
		stored,
		replacement,
		destination,
	} = state.pending;
	const {
		busy,
		setBusy,
		setFailed,
		setRecoveryFailed,
		setInputContractRequired,
		setProjectGone,
	} = state.feedback;
	const priorTitle = useRef(state.draft.title);
	const [confirm, setConfirm] = useState<ScopedCreation | null>(null);
	const currentProject = state.pending.confirmedProject.current;
	const retired = Boolean(
		currentProject && retiredProjects?.includes(currentProject),
	);
	const withdrawn = Boolean(
		intent.current &&
		state.pending.admitted &&
		!recoveryChecking &&
		!recoveryDiscoveryFailed &&
		!canRead(intentScope.current),
	);
	useEffect(() => {
		if (!busy && (retired || withdrawn)) closeSelection();
	}, [busy, retired, withdrawn]);
	const available = requests.filter(
		(record) =>
			canRead(record.scope) &&
			!(record.projectId && retiredProjects?.includes(record.projectId)),
	);
	if (
		!available.length ||
		recoveryChecking ||
		recoveryDiscoveryFailed ||
		checking
	)
		return null;
	const selected = available.find(
		(record) =>
			record.body === intent.current && record.scope === intentScope.current,
	);
	const disabled = busy || Boolean(creationPending);
	function closeSelection() {
		intent.current = null;
		state.pending.confirmedProject.current = undefined;
		replacement.current = null;
		stored.current = false;
		destination.current = null;
		state.load.profile.current = undefined;
		state.load.setProfileForm(emptyHomepageProfile());
		state.load.setProfileError("");
		state.load.setProfileCorrection(false);
		state.load.setEditedCorrection(false);
		state.draft.setRecoveredInputs(null);
		state.draft.setTitle(priorTitle.current);
		setInputContractRequired(false);
		setProjectGone(false);
		setFailed(false);
		setConfirm(null);
	}
	async function discard(record: ScopedCreation) {
		if (
			disabled ||
			!canRead(record.scope) ||
			record !== selected ||
			record !== confirm
		)
			return;
		const instance = lifetime.current;
		setBusy(true);
		try {
			await store.clearCreation(record.scope, record.body);
			if (lifetime.current !== instance || !client.isCurrentScope(scope))
				return;
			setRequests((rows) =>
				rows.filter(
					(item) => item.scope !== record.scope || item.body !== record.body,
				),
			);
			closeSelection();
		} catch {
			if (lifetime.current === instance) setRecoveryFailed(true);
		} finally {
			if (lifetime.current === instance) setBusy(false);
		}
	}
	const timestamp = new Intl.DateTimeFormat(locale, {
		dateStyle: "medium",
		timeStyle: "short",
	});
	return (
		<>
			<label className="sc-field">
				<span>{__("Unconfirmed project creations", "linker-tools")}</span>
				<select
					name="stored_creation"
					disabled={disabled}
					value={selected ? String(available.indexOf(selected) + 1) : ""}
					onChange={(event) => {
						if (!event.currentTarget.value) {
							closeSelection();
							return;
						}
						const record = available[Number(event.currentTarget.value) - 1];
						if (!record || !canRead(record.scope)) return;
						if (!selected) priorTitle.current = state.draft.title;
						setConfirm(null);
						restoreCreation(record);
					}}
				>
					<option value="" disabled={!selected}>
						{selected
							? __("New project", "linker-tools")
							: __("Restore local changes", "linker-tools")}
					</option>
					{available.map((record, i) => (
						<option key={record.scope + record.key} value={String(i + 1)}>
							{i + 1}.{" "}
							{record.createdAt > 0 && record.createdAt <= 8640000000000000
								? timestamp.format(record.createdAt)
								: __("Restore local changes", "linker-tools")}
						</option>
					))}
				</select>
			</label>
			{selected && (
				<div className="sc-actions">
					{confirm === selected && (
						<button
							type="button"
							className="sc-button"
							disabled={disabled}
							onClick={() => setConfirm(null)}
						>
							{__("Cancel", "linker-tools")}
						</button>
					)}
					<button
						type="button"
						className={
							confirm === selected
								? "sc-button sc-button-danger"
								: "sc-text-button"
						}
						disabled={disabled}
						onClick={() =>
							confirm === selected
								? void discard(selected)
								: setConfirm(selected)
						}
					>
						{__("Discard stored request", "linker-tools")}
					</button>
				</div>
			)}
		</>
	);
}
