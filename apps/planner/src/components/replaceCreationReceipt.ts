import type { NewProjectState } from "./useNewProjectState.ts";

export async function replaceCreationReceipt(
	state: NewProjectState,
	instance: number,
) {
	const { store, client, scope } = state.entry;
	const {
		replacement,
		stored,
		intent,
		intentScope,
		destination,
		lifetime,
		setRequests,
	} = state.pending;
	const { setRecoveryFailed, setFailed } = state.feedback;
	const swap = replacement.current;
	if (!swap) return true;
	const originScope = intentScope.current;
	if (intent.current !== swap.dead || !client.isCurrentScope(scope))
		return false;
	if (stored.current) {
		try {
			await store.replaceCreation(
				originScope,
				swap.dead,
				swap.body,
				destination.current,
			);
		} catch {
			if (lifetime.current === instance) {
				setRecoveryFailed(true);
				setFailed(true);
			}
			return false;
		}
	}
	if (lifetime.current !== instance) return false;
	intent.current = swap.body;
	replacement.current = null;
	setRequests((records) =>
		records.map((record) =>
			record.scope === originScope && record.body === swap.dead
				? { ...record, key: swap.key, body: swap.body }
				: record,
		),
	);
	if (stored.current) setRecoveryFailed(false);
	return client.isCurrentScope(scope);
}
