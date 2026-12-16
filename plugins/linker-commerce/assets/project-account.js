/* Preserve only the current project when a guest opens a native account form. */
( () => {
	'use strict';
	const planner = document.querySelector( '[data-linker-planner]' );
	if ( ! planner ) return;

	const entries = [
		'#tv-header-v2 .tv-b2b-acct-menu a.tv-b2b-acct-link',
		'#tv-header-v2 a.tv-b2b-mobile-portal-link',
		'#tv-header-v2 a.linker-create-account',
		'.footer-account-entries a',
		'.linker-inquiry-guest a',
	].join( ', ' );
	// REST-rendered forms can use a different default language. The header
	// already has Woo's localized account and registration endpoints.
	const login = document.querySelector( '#tv-header-v2 .tv-b2b-acct-menu a.tv-b2b-acct-link' );
	const register = document.querySelector( '#tv-header-v2 a.linker-create-account' );
	const update = () => {
		const ids = new URLSearchParams( location.search ).getAll( 'project' );
		const project = ids.length === 1 && /^[a-f0-9]{32}$/.test( ids[ 0 ] ) ? ids[ 0 ] : '';
		for ( const link of document.querySelectorAll( entries ) ) {
			const entry = link.matches( '.linker-create-account' ) ? register : login;
			if ( ! entry || entry.origin !== location.origin ) continue;
			const url = new URL( entry.href );
			url.searchParams.delete( 'redirect_to' );
			if ( project ) url.searchParams.set( 'redirect_to', location.origin + location.pathname + '?project=' + project );
			if ( link.href !== url.href ) link.href = url.href;
		}
	};
	update();
	window.addEventListener( 'linker-planner:navigation', update );
	window.addEventListener( 'popstate', update );
	window.addEventListener( 'pageshow', update );
	planner.addEventListener( 'toggle', event => {
		if ( event.target.matches( '.linker-inquiry-guest[open]' ) ) update();
	}, true );
} )();
