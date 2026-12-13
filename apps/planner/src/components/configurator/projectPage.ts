import type { readBrief } from "../../domain/brief.ts";
import type { Draft } from "../../domain/draft.ts";
import type { ProjectEditor } from "./workbench.ts";
import type { ProjectResults } from "./useProjectResults.ts";
import type { ProjectRecovery } from "./projectRecovery.ts";

export type ProjectPage = {
	editor: ProjectEditor;
	results: ProjectResults;
	recovery: ProjectRecovery;
	draft: Draft;
	brief: ReturnType<typeof readBrief>;
	blocked: boolean;
	projectWritesBlocked: boolean;
	unconfirmedOperation: boolean;
};
