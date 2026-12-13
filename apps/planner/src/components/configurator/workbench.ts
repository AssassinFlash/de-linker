import type { Configuration } from "../../data/config.ts";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { JsonObject, Project, Session } from "../../data/protocol.ts";
import type { useProjectDraft } from "../../data/useProjectDraft.ts";
import type { usePlanningOperations } from "../../data/usePlanningOperations.ts";
import type { ProjectChapter as Step } from "./ProjectNavigation.tsx";
import type { RefObject } from "react";
import type { Draft } from "../../domain/draft.ts";

export type ProjectEditor = {
	project: Project;
	config: Configuration;
	client: PlannerClient;
	session: Session;
	recheck: () => void;
	guided: boolean;
	step: Step;
	controller: ReturnType<typeof useProjectDraft>;
	operations: ReturnType<typeof usePlanningOperations>;
	latest: RefObject<Draft | null>;
	lifetime: RefObject<number>;
	setError: (cause: unknown) => void;
};
export type ChangeProject = (
	apply: (inputs: JsonObject) => JsonObject,
) => boolean;
export type SystemRequest = "existing" | "navigation" | null;
export type Navigate = (next: Step) => void;
