import { useCallback, useMemo, useState } from "react";
import { useInfiniteQuery, useQueryClient } from "@tanstack/react-query";
import type { PlannerClient } from "../data/PlannerClient.ts";
import type { DraftStore } from "../data/DraftStore.ts";
import type { JsonObject, Session } from "../data/protocol.ts";
import { ApiError } from "../data/protocol.ts";
import { readProject } from "../data/readProtocol.ts";
import { projectTitleSearch, readProjectPage } from "../data/projectIndex.ts";
import { clearCreationsForTitle } from "../data/recoveryIntents.ts";
import { readObject, wire } from "../data/readProtocol.ts";

/** A delete binds one key to one revision, so a changed revision is a new
 * command and never reuses the key of the attempt that lost the race. */
function deleteCommand(
	projectId: string,
	revision: number,
	maxDepth: number,
	maxBytes: number,
): string {
	return wire(
		{
			schema_version: 1,
			project_id: projectId,
			expected_revision: revision,
			key: crypto.randomUUID(),
		},
		maxDepth,
		maxBytes,
	);
}

export function useSavedProjects({
	session,
	client,
	store,
	recheck,
	selected,
	projectIndex,
	firstVisitComparison,
	recoveryScopes,
}: {
	session: Session | null;
	client: PlannerClient;
	store: DraftStore;
	recheck: () => void;
	selected: string | null;
	projectIndex: boolean;
	firstVisitComparison: boolean;
	recoveryScopes: readonly string[] | undefined;
}) {
	const scope = session?.query_scope ?? "";
	const cache = useQueryClient();
	const [titleQuery, setTitleQuery] = useState(() =>
		projectIndex
			? projectTitleSearch(
					new URL(location.href).searchParams.get("project_search"),
				)
			: "",
	);
	const pageSize = session
		? Math.min(30, session.runtime.limits.max_page_size)
		: 0; // UI page policy, not total project capacity.
	const indexKey = [scope, "projects", session?.claim_pending, titleQuery];
	const index = useInfiniteQuery({
		queryKey: indexKey,
		staleTime: projectIndex ? 0 : Infinity,
		initialPageParam: null as JsonObject | null,
		queryFn: async ({ pageParam, signal }) =>
			readProjectPage(
				await client.query(
					"projects/list",
					{
						schema_version: 1,
						page_size: pageSize,
						after: pageParam,
						...(titleQuery && { title_query: titleQuery }),
					},
					scope,
					signal,
				),
				pageSize,
			),
		getNextPageParam: (page) => page.next ?? undefined,
		enabled:
			session !== null &&
			selected === null &&
			(projectIndex || session.kind === "user" || !firstVisitComparison),
	});
	const projects = useMemo(() => {
		const seen = new Set<string>();
		return (index.data?.pages.flatMap((page) => page.items) ?? []).filter(
			(item) => {
				if (seen.has(item.id)) return false;
				seen.add(item.id);
				return true;
			},
		);
	}, [index.data]);
	const canClean =
		!titleQuery && !index.hasNextPage && index.isSuccess && !index.isFetching;
	const [confirmingDelete, setConfirmingDelete] = useState<string | null>(null);
	const [deleteBusy, setDeleteBusy] = useState(false);
	const [deleteRetry, setDeleteRetry] = useState<{
		id: string;
		revision: number;
		body: string;
	} | null>(null);
	const [deleteFailure, setDeleteFailure] = useState<{
		id: string;
		kind: "handoff" | "changed" | "failed";
	} | null>(null);
	const remove = useCallback(
		async (item: { id: string; title: string; revision: number }) => {
			if (!session || deleteBusy || !client.isCurrentScope(scope)) return;
			// A command key is bound to one canonical command. Repeated transport
			// failures repeat the captured bytes so the engine can replay its
			// receipt; a conflict starts a new command for the current revision.
			const body =
				deleteRetry?.id === item.id && deleteRetry.revision === item.revision
					? deleteRetry.body
					: deleteCommand(
							item.id,
							item.revision,
							session.runtime.limits.max_json_depth,
							session.runtime.limits.max_body_bytes,
						);
			setDeleteRetry({ id: item.id, revision: item.revision, body });
			setDeleteBusy(true);
			try {
				const reply = readObject(
					await client.send("projects/delete", body, scope),
				);
				if (
					reply.project_id !== item.id ||
					reply.deleted !== true ||
					typeof reply.revision !== "number"
				)
					throw new ApiError(502, "invalid_reply");
				setConfirmingDelete(null);
				setDeleteRetry(null);
				setDeleteFailure(null);
				cache.removeQueries({
					queryKey: [scope, "project", item.id],
				});
				// A filtered or incomplete list cannot prove this title is unique.
				if (canClean && recoveryScopes && client.isCurrentScope(scope))
					void clearCreationsForTitle(
						store,
						recoveryScopes,
						item.title,
						projects
							.filter((candidate) => candidate.id !== item.id)
							.map((candidate) => candidate.title),
					).catch(() => undefined);
				void cache.invalidateQueries({
					queryKey: [scope, "projects"],
				});
			} catch (error) {
				if (!(error instanceof ApiError)) {
					setDeleteFailure({ id: item.id, kind: "failed" });
					return;
				}
				if (
					error.status === 401 ||
					error.status === 403 ||
					error.code === "session_changed"
				) {
					recheck();
					return;
				}
				if (error.status === 404 && error.code === "not_found") {
					// Another session already removed it; the list is the truth.
					setConfirmingDelete(null);
					setDeleteRetry(null);
					setDeleteFailure(null);
					void cache.invalidateQueries({
						queryKey: [scope, "projects"],
					});
					return;
				}
				if (error.status === 409) {
					setDeleteRetry(null);
					if (error.code === "inquiry_linked") {
						setDeleteFailure({ id: item.id, kind: "handoff" });
						return;
					}
					try {
						const current = readProject(
							await client.query(
								"projects/read",
								{
									schema_version: 1,
									project_id: item.id,
									revision: null,
								},
								scope,
							),
						);
						setDeleteFailure({
							id: item.id,
							kind: current.revision === item.revision ? "failed" : "changed",
						});
					} catch {
						setDeleteFailure({ id: item.id, kind: "failed" });
					}
					void cache.invalidateQueries({
						queryKey: [scope, "projects"],
					});
					return;
				}
				setDeleteFailure({ id: item.id, kind: "failed" });
			} finally {
				setDeleteBusy(false);
			}
		},
		[
			cache,
			client,
			deleteBusy,
			deleteRetry,
			projects,
			recheck,
			recoveryScopes,
			canClean,
			scope,
			session,
			store,
		],
	);
	function confirm(id: string) {
		if (deleteBusy || cache.isFetching({ queryKey: indexKey, exact: true }))
			return;
		setConfirmingDelete(id);
		setDeleteRetry(null);
		setDeleteFailure(null);
	}
	function cancel() {
		setConfirmingDelete(null);
		setDeleteRetry(null);
		setDeleteFailure(null);
	}
	return {
		projects,
		index,
		titleQuery,
		setTitleQuery,
		confirm,
		cancel,
		confirmingDelete,
		deleteBusy,
		deleteFailure,
		remove,
	};
}
