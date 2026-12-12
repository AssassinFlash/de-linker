declare global {
	interface Window {
		linkerFunctionalConsent?: () => boolean;
	}
}

type TabState = Pick<
	Storage,
	"length" | "key" | "getItem" | "setItem" | "removeItem"
>;
const pageStates = new WeakMap<Window, TabState>();

/** Keep a draft available to the current planner even before a visitor chooses storage. */
export function tabStorage(): TabState {
	if (window.linkerFunctionalConsent?.() === true) return window.sessionStorage;
	const current = pageStates.get(window);
	if (current) return current;
	const rows = new Map<string, string>();
	const state: TabState = {
		get length() {
			return rows.size;
		},
		key: (i) => [...rows.keys()][i] ?? null,
		getItem: (key) => rows.get(key) ?? null,
		setItem: (key, value) => {
			rows.set(key, value);
		},
		removeItem: (key) => {
			rows.delete(key);
		},
	};
	pageStates.set(window, state);
	return state;
}
