import { useCallback, useEffect, useRef, useState } from "react";
import { useQueryClient } from "@tanstack/react-query";
import {
	acknowledgeCalculation,
	authoredCalculationInputs,
	authoredDiscoveryInputs,
} from "../domain/currentCalculation.ts";
import type { JsonObject } from "./protocol.ts";
import { readObject } from "./readProtocol.ts";
import type { Draft } from "../domain/draft.ts";
import {
	acknowledgeSave,
	beginDraft,
	isDirty,
	keepLocalAgainst,
	markConflict,
	prepareSave,
	sameJson,
	useRemote,
} from "../domain/draft.ts";
import type { Project, Session } from "./protocol.ts";
import { ApiError } from "./protocol.ts";
import { readProject } from "./readProtocol.ts";
import { isPreMutationInputRefusal } from "./inputRefusal.ts";
import type { PlannerClient } from "./PlannerClient.ts";
import type { DraftStore, RecoveryCandidate } from "./DraftStore.ts";

export function useProjectDraft(
	project: Project,
	session: Session,
	client: PlannerClient,
	store: DraftStore,
	recheck: () => void,
) {
	const [draft, setDraft] = useState<Draft | null>(null);
	const [busy, setBusy] = useState(false);
	const [failed, setFailed] = useState(false);
	const [sourceChanged, setSourceChanged] = useState(false);
	const [inputContractRequired, setInputContractRequired] = useState(false);
	const [recoveryFailed, setRecoveryFailed] = useState(false);
	const [recovered, setRecovered] = useState(false);
	const [recoveries, setRecoveries] = useState<readonly RecoveryCandidate[]>(
		[],
	);
	const latest = useRef<Draft | null>(null);
	const recoverySource = useRef<RecoveryCandidate | null>(null);
	const resolving = useRef(false);
	const active = useRef(true);
	const writes = useRef<Promise<void>>(Promise.resolve());
	const cache = useQueryClient();
	const persist = useCallback(
		(next: Draft) => {
			const operation = writes.current
				.catch(() => undefined)
				.then(() => store.write(session.query_scope, next));
			writes.current = operation;
			void operation.then(
				() => {
					if (active.current) setRecoveryFailed(false);
				},
				() => {
					if (active.current) setRecoveryFailed(true);
				},
			);
			return operation;
		},
		[session.query_scope, store],
	);
	const update = useCallback(
		(operation: (previous: Draft) => Draft): Draft | null => {
			if (!latest.current) return null;
			const next = operation(latest.current);
			latest.current = next;
			setDraft(next);
			void persist(next);
			return next;
		},
		[persist],
	);

	useEffect(() => {
		active.current = true;
		let mounted = true;
		void store
			.read(session.query_scope, project.id)
			.then(async (stored) => {
				if (!mounted) return;
				let next = beginDraft(project);
				if (
					stored &&
					(stored.pending ||
						(isDirty(stored) &&
							!sameJson(stored.history.current, project.inputs)))
				) {
					next = stored;
					if (!stored.pending && project.revision !== stored.baseline.revision)
						next = markConflict(stored, project);
					setRecovered(true);
				} else {
					// The parent has completed the current native owner's server
					// read. Local IDs and query cache do not grant project access.
					const candidates = (
						await store.candidates(session.query_scope, project)
					).filter(
						(candidate) =>
							candidate.draft.pending ||
							(isDirty(candidate.draft) &&
								!sameJson(candidate.draft.history.current, project.inputs)),
					);
					if (!mounted) return;
					if (candidates.length === 1) {
						recoverySource.current = candidates[0]!;
						next = markConflict(candidates[0]!.draft, project);
						setRecovered(true);
					} else setRecoveries(candidates);
				}
				latest.current = next;
				setDraft(next);
			})
			.catch(() => {
				if (!mounted) return;
				const next = beginDraft(project);
				latest.current = next;
				setDraft(next);
				setRecoveryFailed(true);
			});
		return () => {
			mounted = false;
			active.current = false;
		};
		// One editor instance is pinned to one opening snapshot and verified scope.
	}, [project, session.query_scope, store, persist]);

	function restore(candidate: RecoveryCandidate): void {
		if (!recoveries.includes(candidate)) return;
		if (!client.isCurrentScope(session.query_scope)) return;
		const next = markConflict(candidate.draft, project);
		recoverySource.current = candidate;
		latest.current = next;
		setDraft(next);
		setRecoveries([]);
		setRecovered(true);
	}

	async function resolveConflict(choice: "local" | "saved"): Promise<void> {
		const previous = latest.current;
		const isCurrent = () =>
			active.current &&
			!session.claim_pending &&
			latest.current === previous &&
			client.isCurrentScope(session.query_scope);
		if (!previous?.conflict || busy || resolving.current || !isCurrent())
			return;
		const resolve = choice === "local" ? keepLocalAgainst : useRemote;
		const next = resolve(previous);
		resolving.current = true;
		setBusy(true);
		try {
			let source = recoverySource.current;
			if (!source) {
				// Match a conflict copied into the current slot by an older editor.
				const candidates = await store.candidates(session.query_scope, project);
				const matches = candidates.filter(({ draft }) =>
					sameJson({ ...draft, conflict: previous.conflict }, previous),
				);
				if (matches.length === 1) source = matches[0]!;
			}
			if (!isCurrent()) return;
			if (source)
				await store.resolveRecovery(
					session.query_scope,
					next,
					source,
					isCurrent,
				);
			else await persist(next);
			if (!isCurrent()) return;
			recoverySource.current = null;
			latest.current = next;
			setDraft(next);
			setRecoveryFailed(false);
		} catch {
			if (isCurrent()) setRecoveryFailed(true);
		} finally {
			resolving.current = false;
			if (active.current) setBusy(false);
		}
	}

	useEffect(() => {
		const beforeUnload = (event: BeforeUnloadEvent) => {
			if (
				latest.current &&
				(isDirty(latest.current) || latest.current.pending)
			) {
				event.preventDefault();
				event.returnValue = "";
			}
		};
		window.addEventListener("beforeunload", beforeUnload);
		return () => window.removeEventListener("beforeunload", beforeUnload);
	}, []);

	/** The saved project, so a caller that must act on a confirmed revision
	 * (a weather request) does not read a stale baseline from its own render. */
	async function save(
		onFailure?: (error: unknown) => void,
	): Promise<Project | null> {
		if (busy || recoveries.length || !latest.current || latest.current.conflict)
			return null;
		const prepared = prepareSave(latest.current, crypto.randomUUID(), {
			maxDepth: session.runtime.limits.max_json_depth,
			maxBytes: session.runtime.limits.max_body_bytes,
		});
		const intent = prepared.pending;
		if (!intent) return latest.current.baseline;
		latest.current = prepared;
		setDraft(prepared);
		setBusy(true);
		setFailed(false);
		setSourceChanged(false);
		setInputContractRequired(false);
		try {
			// Local recovery failure is reported, and does not make an available
			// server unavailable. The in-memory intent remains frozen for retry.
			await persist(prepared).catch(() => undefined);
			const result = readProject(
				await client.send("projects/revise", intent.body, session.query_scope),
			);
			if (
				!active.current ||
				!latest.current ||
				!client.isCurrentScope(session.query_scope)
			)
				return null;
			const next = acknowledgeSave(latest.current, intent, result);
			latest.current = next;
			setDraft(next);
			void persist(next);
			void cache.invalidateQueries({
				queryKey: [session.query_scope, "projects"],
			});
			return next.baseline;
		} catch (error) {
			if (!active.current) return null;
			setFailed(true);
			setSourceChanged(
				error instanceof ApiError && error.code === "product_evidence_changed",
			);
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
			) {
				recheck();
				return null;
			}
			if (
				error instanceof ApiError &&
				error.status === 409 &&
				!isPreMutationInputRefusal(error)
			) {
				try {
					const remote = readProject(
						await client.query(
							"projects/read",
							{
								schema_version: 1,
								project_id: intent.projectId,
								revision: null,
							},
							session.query_scope,
						),
					);
					if (!active.current || !client.isCurrentScope(session.query_scope))
						return null;
					update((previous) => markConflict(previous, remote));
				} catch {
					/* Local input and exact uncertain intent remain available. */
				}
			}
			onFailure?.(error);
			if (isPreMutationInputRefusal(error)) {
				// These are explicit pre-mutation input refusals, not lost replies.
				update((previous) => ({ ...previous, pending: null }));
			}
			return null;
		} finally {
			if (active.current) setBusy(false);
		}
	}
	const acknowledgeProject = useCallback(
		async (
			accepted: Project,
			command: JsonObject,
			path: "runs/calculate" | "runs/find-equipment" | "runs/check-equipment",
		) => {
			if (
				!active.current ||
				!latest.current ||
				!client.isCurrentScope(session.query_scope)
			)
				return;
			const normalize =
				path === "runs/calculate"
					? authoredCalculationInputs
					: authoredDiscoveryInputs;
			const next = acknowledgeCalculation(
				latest.current,
				Number(command.expected_revision),
				normalize(readObject(command.inputs)),
				accepted,
				normalize,
			);
			latest.current = next;
			if (active.current) setDraft(next);
			await persist(next);
			void cache.invalidateQueries({
				queryKey: [session.query_scope, "projects"],
			});
		},
		[client, session.query_scope, persist, cache],
	);

	async function flush(): Promise<boolean> {
		if (resolving.current) return false;
		// Until the customer chooses, the prior record already holds these edits.
		if (recoverySource.current) return true;
		// Keep editing responsive while storage commits; closing waits for the
		// latest snapshot, including edits made during an earlier IDB write.
		while (latest.current) {
			const snapshot = latest.current;
			try {
				await persist(snapshot);
			} catch {
				return !snapshot.pending && !isDirty(snapshot);
			}
			if (latest.current === snapshot) return true;
		}
		return false;
	}
	return {
		draft,
		update,
		save,
		flush,
		acknowledgeProject,
		busy,
		failed,
		sourceChanged,
		inputContractRequired,
		recoveryFailed,
		recovered,
		recoveries,
		restore,
		resolveConflict,
	};
}
