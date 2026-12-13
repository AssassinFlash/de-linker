import { sameJson } from "../domain/draft.ts";
import type {
	CreationIntent,
	DraftStore,
	ProfileImportIntent,
} from "./DraftStore.ts";

export interface ScopedCreation extends CreationIntent {
	readonly scope: string;
}
export interface ScopedProfileImport extends ProfileImportIntent {
	readonly scope: string;
}

/** These scopes must come from the current native account grant read.
 * Aggregate resource bounds match DraftStore's single-scope policies. Hitting
 * one reports an error; stored records are never truncated or deleted.
 */
export async function creationIntents(
	store: DraftStore,
	scopes: readonly string[],
): Promise<readonly ScopedCreation[]> {
	const records: ScopedCreation[] = [];
	let bytes = 0;
	for (const scope of new Set(scopes)) {
		for (const intent of await store.readCreations(scope)) {
			bytes += new TextEncoder().encode(intent.body).length;
			if (records.length >= 128 || bytes > 8 * 1024 * 1024)
				throw new Error("recovery_storage_limit");
			records.push({ ...intent, scope });
		}
	}
	return records.sort(
		(a, b) =>
			a.createdAt - b.createdAt || intentId(a).localeCompare(intentId(b)),
	);
}

export async function profileIntents(
	store: DraftStore,
	scopes: readonly string[],
	projectId: string,
): Promise<readonly ScopedProfileImport[]> {
	const records: ScopedProfileImport[] = [];
	let bytes = 0;
	for (const scope of new Set(scopes)) {
		for (const intent of await store.readProfileImports(scope, projectId)) {
			bytes += new TextEncoder().encode(intent.body).length;
			if (records.length >= 32 || bytes > 32 * 1024 * 1024)
				throw new Error("recovery_storage_limit");
			records.push({ ...intent, scope });
		}
	}
	return records.sort(
		(a, b) =>
			a.createdAt - b.createdAt || intentId(a).localeCompare(intentId(b)),
	);
}

export function intentId(intent: {
	readonly scope: string;
	readonly key: string;
}): string {
	return intent.scope + ":" + intent.key;
}

/** A title alone cannot distinguish two different unconfirmed projects.
 * Legacy and claimed copies may represent the same inputs under different
 * keys. Only clear equivalent copies after the full list was checked. */
export async function clearCreationsForTitle(
	store: DraftStore,
	scopes: readonly string[],
	title: string,
	remainingTitles: readonly string[],
): Promise<void> {
	if (remainingTitles.includes(title)) return;
	const matches = (await creationIntents(store, scopes)).filter(
		(intent) => intent.title === title,
	);
	if (!matches.length) return;
	function content(request: ScopedCreation) {
		const { key: _key, ...command } = JSON.parse(request.body);
		return {
			command,
			destination: request.destination,
			profile: request.profile,
			issue: request.profileIssue,
		};
	}
	const basis = content(matches[0]!);
	if (matches.some((request) => !sameJson(content(request), basis))) return;
	for (const intent of matches)
		await store.clearCreation(intent.scope, intent.body);
}
