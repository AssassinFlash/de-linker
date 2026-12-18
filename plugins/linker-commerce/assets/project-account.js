/* Resume a guest inquiry on the same site. The native form owns identity and consent. */
( () => {
	'use strict';
	function inquiryPayload( link ) {
		const form = link.closest( 'form.linker-inquiry-form' );
		if ( ! form ) {
			// Switch account forms without submitting identity, password or consent.
			const ticket = link.closest( '.linker-auth-card' )?.querySelector( 'input[name="linker_inquiry_resume"]' );
			return ticket?.value ? { linker_inquiry_resume: ticket.value } : null;
		}
		const message = form.elements.namedItem( 'message' )?.value || '';
		const project = form.dataset.resumeProject;
		const nonce = project ? form.dataset.resumeNonce : form.elements.namedItem( 'linker_inquiry_nonce' )?.value;
		if ( ! nonce || ( ! project && ! message ) ) return null;
		const payload = { linker_resume_message: message, linker_resume_nonce: nonce };
		if ( project ) payload.linker_resume_project = project;
		return payload;
	}

	const actions = [
		'.linker-inquiry-guest a[href]',
		'.linker-auth-create a[href]',
		'[data-linker-register] [data-pane="1"] .linker-auth-links a[href]',
	].join( ', ' );
	document.addEventListener( 'click', ( event ) => {
		if ( event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey ) return;
		const link = event.target.closest?.( actions );
		if ( ! link || link.origin !== location.origin || link.hasAttribute( 'download' ) || ( link.target && link.target !== '_self' ) ) return;
		if ( ! new URL( link.href ).searchParams.has( 'redirect_to' ) ) return;
		const payload = inquiryPayload( link );
		if ( ! payload ) return;
		event.preventDefault();
		const post = document.createElement( 'form' );
		post.method = 'post';
		post.action = link.href;
		for ( const [ name, value ] of Object.entries( payload ) ) {
			const field = document.createElement( 'input' );
			field.type = 'hidden';
			field.name = name;
			field.value = value;
			post.append( field );
		}
		document.body.append( post );
		post.submit();
		post.remove();
	} );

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
