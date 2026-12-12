declare global {
	interface Window {
		linkerFunctionalConsent?: () => boolean;
	}
}

/**
 * Commerce owns the CookieYes categories. Check on every access so withdrawal
 * takes effect without a reload. A missing or blocked CMP means memory only.
 *
 * @param win The window hosting Genie.
 */
export function functionalConsent( win: Window = window ): boolean {
	try {
		return win.linkerFunctionalConsent?.() === true;
	} catch {
		return false;
	}
}

type DraftStorage = Pick< Storage, 'getItem' | 'setItem' | 'removeItem' >;

/** The marketing entry and lazy dock are separate bundles sharing this document. */
export function entryStorage(): DraftStorage {
	if ( functionalConsent() ) {
		return window.sessionStorage;
	}
	const page = window as Window & { __linkerGenieEntryMemory?: DraftStorage };
	if ( ! page.__linkerGenieEntryMemory ) {
		const values = new Map< string, string >();
		page.__linkerGenieEntryMemory = {
			getItem: ( key ) => values.get( key ) ?? null,
			setItem: ( key, value ) => values.set( key, value ),
			removeItem: ( key ) => values.delete( key ),
		};
	}
	return page.__linkerGenieEntryMemory;
}
