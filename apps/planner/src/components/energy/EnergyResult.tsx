import type { Draft } from "../../domain/draft.ts";
import { isDirty } from "../../domain/draft.ts";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { Session } from "../../data/protocol.ts";
import { CertificateEvidence } from "../equipment/CertificateEvidence.tsx";
import { RunResult } from "./RunResult.tsx";
import { TraceExplorer } from "./TraceExplorer.tsx";
import { RunBasis } from "./RunBasis.tsx";

import type { PlanningRun } from "../../data/planningProtocol.ts";

export function EnergyResult({
	run,
	draft,
	session,
	client,
	locale,
	recheck,
	active,
}: {
	run: PlanningRun;
	draft: Draft;
	session: Session;
	client: PlannerClient;
	locale: string;
	recheck: () => void;
	active: boolean;
}) {
	if (!client.isCurrentScope(session.query_scope)) return null;
	return (
		<>
			<RunResult
				run={run}
				locale={locale}
				dirty={isDirty(draft) || Boolean(draft.pending)}
				confirmedRevision={draft.baseline.revision}
				certificateSources={
					<CertificateEvidence
						client={client}
						scope={session.query_scope}
						run={run}
					/>
				}
			/>
			{run.state === "succeeded" &&
				typeof run.result?.trace_sha256 === "string" && (
					<TraceExplorer
						run={run}
						client={client}
						session={session}
						locale={locale}
						active={active}
					/>
				)}
			<RunBasis
				run={run}
				session={session}
				client={client}
				recheck={recheck}
				locale={locale}
			/>
		</>
	);
}
