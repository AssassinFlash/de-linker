import { useInfiniteQuery, useQuery } from "@tanstack/react-query";
import type { PlannerClient } from "./PlannerClient.ts";
import type { Session } from "./protocol.ts";
import { readRunPage, type RunPage } from "./planningProtocol.ts";

export function historyPage(
	client: PlannerClient,
	session: Session,
	projectId: string,
	cursor: RunPage["next"],
	signal: AbortSignal,
) {
	return client
		.query(
			"projects/runs",
			{
				schema_version: 1,
				project_id: projectId,
				page_size: session.runtime.limits.max_page_size,
				before_created_at: cursor?.before_created_at ?? null,
				before_id: cursor?.before_id ?? null,
			},
			session.query_scope,
			signal,
		)
		.then((raw) => readRunPage(raw, projectId));
}
export function historyKey(scope: string, projectId: string) {
	return [scope, "configurator-history", projectId] as const;
}
export function useProjectHistory(
	client: PlannerClient,
	session: Session,
	projectId: string,
	admitted: boolean,
) {
	const readHistoryPage = (cursor: RunPage["next"], signal: AbortSignal) =>
		historyPage(client, session, projectId, cursor, signal);
	const history = useQuery({
		queryKey: historyKey(session.query_scope, projectId),
		enabled: admitted,
		queryFn: ({ signal }) => readHistoryPage(null, signal),
	});
	const firstCursor = history.data?.next ?? null;
	const olderHistory = useInfiniteQuery({
		queryKey: [
			session.query_scope,
			"configurator-older-history",
			projectId,
			firstCursor,
		],
		enabled: false,
		initialPageParam: firstCursor,
		queryFn: ({ signal, pageParam }) => readHistoryPage(pageParam, signal),
		getNextPageParam: (page) => page.next,
	});

	return { history, olderHistory, firstCursor };
}
