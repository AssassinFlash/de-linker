import type { BuyerTrace } from "../../data/buyerOutcome.ts";
import { useQuery } from "@tanstack/react-query";
import type { PlanningRun } from "../../data/planningProtocol.ts";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { EquipmentCandidate } from "../../data/equipmentSearch.ts";
import { readEquipmentCandidate } from "../../data/equipmentSearch.ts";

export function assessmentQuery(
	client: PlannerClient,
	scope: string,
	run: PlanningRun | null,
	candidate?: EquipmentCandidate,
	trace?: BuyerTrace,
) {
	return {
		queryKey: [
			"configurator-system-option",
			scope,
			run?.id,
			candidate?.id,
			candidate?.assessment_sha256,
		],
		enabled:
			run?.state === "succeeded" && !!candidate && client.isCurrentScope(scope),
		retry: false as const,
		staleTime: Infinity,
		queryFn: async ({ signal }: { signal: AbortSignal }) =>
			readEquipmentCandidate(
				await client.query(
					"equipment/candidates/read",
					{
						schema_version: 1,
						run_id: run!.id,
						candidate_id: candidate!.id,
					},
					scope,
					signal,
					trace,
				),
				run!.id,
				candidate!,
			),
	};
}

export function useCandidateAssessment(
	client: PlannerClient,
	scope: string,
	run: PlanningRun | null,
	candidate?: EquipmentCandidate,
) {
	return useQuery(assessmentQuery(client, scope, run, candidate));
}
