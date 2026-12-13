import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { Session } from "../../data/protocol.ts";
import { useQuery } from "@tanstack/react-query";
import {
	readRunInputs,
	readRun,
	runPending,
	type PlanningRun,
	type TaskKind,
} from "../../data/planningProtocol.ts";

export function useProjectResult(
	client: PlannerClient,
	session: Session,
	projectId: string,
	task: TaskKind | undefined,
	id: string | null,
) {
	return useQuery({
		queryKey: [session.query_scope, "configurator-result", projectId, task, id],
		enabled:
			id !== null &&
			!session.claim_pending &&
			client.isCurrentScope(session.query_scope),
		queryFn: async ({ signal }) =>
			readRun(
				await client.query(
					"runs/read",
					{ schema_version: 1, run_id: id },
					session.query_scope,
					signal,
				),
				projectId,
				id!,
				task,
			),
		refetchIntervalInBackground: true,
		refetchInterval: (query) =>
			query.state.data && runPending(query.state.data.state) ? 1000 : false,
	});
}

export function useSearchInputs(
	client: PlannerClient,
	scope: string,
	projectId: string,
	run: PlanningRun | null,
) {
	return useQuery({
		queryKey: [
			scope,
			"configurator-comparison-models",
			projectId,
			run?.id ?? null,
		],
		enabled: !!run && client.isCurrentScope(scope),
		queryFn: async ({ signal }) =>
			readRunInputs(
				await client.query(
					"runs/inputs",
					{ schema_version: 1, project_id: projectId, run_id: run!.id },
					scope,
					signal,
				),
				run!,
			),
	});
}
