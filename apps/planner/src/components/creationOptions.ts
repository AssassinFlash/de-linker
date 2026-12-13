import type { ScopedCreation } from "../data/recoveryIntents.ts";
import type { PlannerClient } from "../data/PlannerClient.ts";
import type { JsonObject, Project, Session } from "../data/protocol.ts";
import type { CreationDestination, DraftStore } from "../data/DraftStore.ts";
import type { Brief } from "../domain/brief.ts";
import type { EntryHints } from "../domain/entryHints.ts";
import type { Configuration } from "../data/config.ts";

export interface NewProjectProps {
	session: Session | null;
	ensureSession?: (() => Promise<Session>) | undefined;
	client: PlannerClient;
	store: DraftStore;
	created: (
		project: Project,
		destination?: CreationDestination | "energy",
		openResult?: boolean,
	) => boolean;
	recheck: () => void;
	recoveryScopes?: readonly string[] | undefined;
	recoveryChecking?: boolean;
	recoveryDiscoveryFailed?: boolean;
	entryHints?: EntryHints | null;
	initialProject?: { title: string; inputs: JsonObject } | null;
	cancelled?: () => void;
	locale?: string;
	config?: Configuration;
	openOnLoad?: boolean;
	compareOnLoad?: boolean;
	directComparison?: boolean;
	workspaceHeading?: boolean;
	equipmentFirst?: boolean;
	opened?: () => void;
	enterDetails?: () => void;
	returnToComparison?: () => void;
	creationPending?: boolean;
	beginCreation?: () => (() => void) | null;
}
export type CreationOptions = {
	discardProfile?: boolean;
	useAddress?: boolean;
	openRoof?: boolean;
	useRoofPlan?: boolean;
	compareRoofSite?: boolean;
	keepInverter?: boolean;
};
export type CreationSubmit = [
	direction?: NonNullable<Brief["system_scope"]>,
	options?: CreationOptions,
];
export type LanguageIssue = "csv" | "number" | "storage";

export function matchingCreations(
	records: readonly ScopedCreation[],
	{
		roofEntry,
		directComparison,
		compareOnLoad,
	}: { roofEntry: boolean; directComparison: boolean; compareOnLoad: boolean },
) {
	const matching = records.filter((record) => {
		if (record.destination === "roof-comparison") return roofEntry;
		if (
			directComparison &&
			(record.destination === "guided-comparison" ||
				record.destination === "roof")
		)
			return true;
		if (roofEntry)
			return (
				!record.profile &&
				(record.destination === "roof" ||
					record.destination === "roof-plan" ||
					record.destination === "design")
			);
		if (record.destination === "roof" || record.destination === "roof-plan")
			return false;
		return (
			record.destination !== "guided-comparison" &&
			(record.destination === "preliminary-review") === compareOnLoad
		);
	});

	// Earlier roof entries and the regular project form both stored "design".
	// Offer those receipts by title until the customer chooses one.
	const resume = roofEntry
		? matching.find((record) => record.destination !== "design")
		: matching[0];
	return { matching, resume };
}
