/* LC owns the header markup. This file only drives its disclosure states. */
( () => {
	'use strict';
	const header = document.getElementById( 'tv-header-v2' );
	if ( ! header ) return;
	const cartLinks = Array.from( header.querySelectorAll( '[data-cart-count-url]' ) );
	if ( cartLinks.length ) {
		let read;
		const draftMarker = 'linker-draft-active';
		function draftActive() {
			if ( ! window.linkerFunctionalConsent?.() ) return false;
			try { return window.sessionStorage.getItem( draftMarker ) === '1'; }
			catch { return false; } // Browser storage can be disabled for this visit.
		}
		function rememberDraft( active ) {
			if ( ! window.linkerFunctionalConsent?.() ) return;
			try {
				if ( active ) window.sessionStorage.setItem( draftMarker, '1' );
				else window.sessionStorage.removeItem( draftMarker );
			} catch { /* Woo still owns the count on this page. */ }
		}
		function showCount( count ) {
			cartLinks.forEach( link => {
				let badge = link.querySelector( '.tv-b2b-acct-count' );
				const label = link.querySelector( '.tv-header-utility-label' )?.textContent;
				if ( label ) link.setAttribute( 'aria-label', count ? label + ' (' + count + ')' : label );
				if ( ! count ) {
					badge?.remove();
					return;
				}
				if ( ! badge ) {
					badge = document.createElement( 'span' );
					badge.className = 'tv-b2b-acct-count';
					link.append( badge );
				}
				badge.textContent = String( count );
			} );
		}
		// A cached page may have only an HttpOnly Woo cookie, including after a Genie add.
		const { cartCountUrl, draftCountUrl } = cartLinks[ 0 ].dataset;
		let internalVisit = document.referrer && new URL( document.referrer ).origin === location.origin;
		let lastSignal;
		let pendingChange = false;
		async function syncCart( changed = false ) {
			const cookies = document.cookie;
			const signal = cookies.match( /(?:^|;\s*)woocommerce_cart_hash=([^;]+)/ )?.[ 1 ] || /(?:^|;\s*)woocommerce_items_in_cart=/.test( cookies );
			if ( ! changed && lastSignal === signal ) return;
			// Once checked, only a Woo change can trigger another refresh during this visit.
			const refresh = changed || lastSignal !== undefined || signal || draftActive() || cartLinks.some( link => link.querySelector( '.tv-b2b-acct-count' ) );
			if ( ! refresh && ! ( internalVisit && draftCountUrl ) ) return;
			pendingChange = false;
			lastSignal = signal;
			read?.abort();
			const controller = new AbortController();
			read = controller;
			const url = new URL( refresh ? cartCountUrl : draftCountUrl, document.baseURI );
			url.searchParams.set( '_fields', 'items_count' );
			const timeout = setTimeout( () => {
				if ( controller.signal.aborted ) return;
				controller.abort();
				showCount( null );
			}, 5000 );
			try {
				const response = await fetch( url, { credentials: 'same-origin', cache: 'no-store', referrerPolicy: 'strict-origin', signal: controller.signal } );
				if ( ! response.ok ) throw new Error( String( response.status ) );
				const { items_count: count } = await response.json();
				if ( controller.signal.aborted ) return;
				if ( Number.isSafeInteger( count ) && count >= 0 ) {
					showCount( count );
					rememberDraft( count > 0 );
				} else showCount( null );
			} catch {
				if ( ! controller.signal.aborted ) showCount( null );
			} finally {
				clearTimeout( timeout );
			}
		}
		// Announce a mutation only. Every tab reads its own authenticated Woo result.
		let channel;
		function listenForChanges() {
			if ( ! window.BroadcastChannel || channel ) return;
			try { channel = new BroadcastChannel( 'linker-draft-changed' ); }
			catch { return; } // Browser policy may block cross-tab messages.
			channel.onmessage = () => {
				if ( document.hidden ) {
					read?.abort();
					pendingChange = true;
				} else syncCart( true );
			};
		}
		listenForChanges();
		syncCart();
		window.addEventListener( 'pagehide', event => {
			channel?.close();
			channel = undefined;
			read?.abort();
			if ( ! event.persisted ) return;
			lastSignal = undefined;
			internalVisit = true;
		} );
		window.addEventListener( 'pageshow', event => {
			if ( ! event.persisted ) return;
			listenForChanges();
			syncCart( pendingChange );
		} );
		document.addEventListener( 'visibilitychange', () => { if ( ! document.hidden ) syncCart( pendingChange ); } );
		const changed = () => {
			rememberDraft( true );
			syncCart( true );
			channel?.postMessage( null );
		};
		document.addEventListener( 'wc-blocks_added_to_cart', changed );
		document.addEventListener( 'wc-blocks_removed_from_cart', changed );
		window.jQuery?.( document.body ).on( 'added_to_cart removed_from_cart updated_cart_totals', changed );
	}

	const items = [ ...header.querySelectorAll( '.tv-nav-item' ) ];
	const account = header.querySelector( '.tv-b2b-acct' );
	const toggle = header.querySelector( '#tv-mobile-toggle' );
	const panel = header.querySelector( '#tv-mobile-panel' );
	const mobile = toggle?.closest( '.tv-mobile-navigation' );
	const frame = header.querySelector( '.tv-nav-frame' );
	const nav = header.querySelector( '.tv-desktop-nav' );
	const german = document.documentElement.lang.startsWith( 'de' );
	const searchLinks = header.querySelectorAll( '[data-tv-header-search]' );
	const dialog = header.querySelector( '#tv-site-search' );
	const form = dialog?.querySelector( 'form' );
	const input = form?.elements.s;
	const matches = dialog?.querySelector( '.tv-search-matches' );
	const status = dialog?.querySelector( '[role="status"]' );
	const closeSearch = dialog?.querySelector( '[data-tv-search-close]' );
	if ( searchLinks.length && typeof dialog?.showModal === 'function' && input && matches && status && closeSearch ) {
		let searchLink = searchLinks[ 0 ];
		let request;
		let timer;
		function resetMatches() {
			clearTimeout( timer );
			request?.abort();
			matches.replaceChildren();
			matches.hidden = true;
			status.textContent = '';
		}
		const heading = dialog.querySelector( '#tv-search-title' );
		searchLinks.forEach( link => {
			if ( heading ) link.setAttribute( 'aria-label', heading.textContent );
			link.setAttribute( 'aria-haspopup', 'dialog' );
			link.setAttribute( 'aria-controls', dialog.id );
			link.addEventListener( 'click', event => {
				if ( event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) return;
				event.preventDefault();
				searchLink = link;
				dialog.showModal();
				input.focus();
			} );
		} );
		closeSearch.addEventListener( 'click', () => dialog.close() );
		dialog.addEventListener( 'keydown', event => {
			if ( event.key === 'Escape' ) {
				event.preventDefault();
				event.stopPropagation();
				dialog.close();
			}
		} );
		dialog.addEventListener( 'close', () => {
			resetMatches();
			form.reset();
			// A viewport change can replace the visible shortcut while search is open.
			const visible = [ ...searchLinks ].find( link => link.getClientRects().length );
			( visible || searchLink ).focus();
		} );
		input.addEventListener( 'input', () => {
			resetMatches();
			const term = input.value.trim();
			if ( term.length < Number( searchLink.dataset.searchMin ) ) return;
			timer = setTimeout( async () => {
				const controller = new AbortController();
				request = controller;
				const url = new URL( searchLink.dataset.searchUrl, document.baseURI );
				url.searchParams.set( 'q', term );
				url.searchParams.set( 'lang', german ? 'de' : 'en' );
				try {
					const response = await fetch( url, { signal: controller.signal } );
					if ( ! response.ok ) throw new Error( String( response.status ) );
					const { items } = await response.json();
					if ( controller.signal.aborted ) return;
					for ( const item of items ) {
						const li = document.createElement( 'li' );
						const link = document.createElement( 'a' );
						const sku = document.createElement( 'small' );
						link.href = item.url;
						link.textContent = item.title;
						sku.textContent = item.sku;
						link.append( sku );
						li.append( link );
						matches.append( li );
					}
					matches.hidden = ! items.length;
					status.textContent = items.length
						? ( german ? 'Passende Modelle: ' : 'Matching models: ' ) + items.length
						: ( german ? 'Kein passendes Modell. Suchen Sie auf der gesamten Website.' : 'No matching model. Search the whole site for more results.' );
				} catch ( error ) {
					if ( ! controller.signal.aborted ) status.textContent = german
						? 'Modellvorschläge sind gerade nicht verfügbar. Sie können die Website durchsuchen.'
						: 'Model suggestions are unavailable. You can still search the site.';
				}
			}, 180 );
		} );
	}

	const disclosures = items.concat( account ? [ account ] : [] ).filter( item =>
		buttonFor( item ) && item.querySelector( '.tv-mega-menu, .tv-b2b-acct-menu' )
	);
	function buttonFor( item ) {
		return item.querySelector( '.tv-nav-link, .tv-b2b-acct-btn' );
	}
	function setOpen( item, open ) {
		buttonFor( item ).setAttribute( 'aria-expanded', String( open ) );
		const menu = item.querySelector( '.tv-b2b-acct-menu' );
		if ( menu ) menu.hidden = ! open;
	}
	function closeOthers( current ) {
		disclosures.forEach( item => { if ( item !== current ) setOpen( item, false ); } );
	}
	function bindGroups( item, menu ) {
		const tabs = [ ...menu.querySelectorAll( '[data-mega-subtab]' ) ].filter( tab => {
			const panel = document.getElementById( tab.getAttribute( 'aria-controls' ) );
			tab.hidden = ! panel?.querySelector( 'a[href]' );
			return ! tab.hidden;
		} );
		if ( ! tabs.length ) return;
		// The source template renders the supply overview shortcode first.
		// Match reading and keyboard order to its visible position below the cards.
		const overview = menu.querySelector( ':scope > .tv-mega-footer' );
		if ( overview ) menu.append( overview );
		let active = tabs.find( tab => tab.getAttribute( 'aria-selected' ) === 'true' ) || tabs[ 0 ];
		function select( next ) {
			active = next;
			for ( const tab of tabs ) {
				const selected = tab === next;
				tab.setAttribute( 'aria-selected', String( selected ) );
				tab.tabIndex = selected ? 0 : -1;
				const panel = document.getElementById( tab.getAttribute( 'aria-controls' ) );
				if ( ! selected && panel.contains( document.activeElement ) ) next.focus();
				panel.hidden = ! selected;
			}
		}
		select( active );
		for ( const tab of tabs ) {
			tab.addEventListener( 'pointerenter', event => {
				if ( event.pointerType !== 'touch' ) select( tab );
			} );
			tab.addEventListener( 'click', () => select( tab ) );
		}
		item.addEventListener( 'keydown', event => {
			if ( ! [ 'ArrowLeft', 'ArrowRight' ].includes( event.key ) ) return;
			event.preventDefault();
			closeOthers( item );
			setOpen( item, true );
			const step = event.key === 'ArrowRight' ? 1 : -1;
			select( tabs[ ( tabs.indexOf( active ) + step + tabs.length ) % tabs.length ] );
			active.focus();
		} );
	}
	disclosures.forEach( item => {
		const button = buttonFor( item );
		const isOpen = () => button.getAttribute( 'aria-expanded' ) === 'true';
		const menu = item.querySelector( '.tv-mega-menu, .tv-b2b-acct-menu' );
		// `.tv-b2b-acct` carries no data-tv-nav-primary; the account menu is
		// the one other disclosure.
		if ( ! menu.id ) menu.id = 'linker-menu-' + ( item.dataset.tvNavPrimary || 'account' );
		button.setAttribute( 'aria-controls', menu.id );
		bindGroups( item, menu );
		// Account visibility follows `hidden`; mega-menu display follows
		// aria-expanded through WindPress. Keep the initial account state
		// consistent even when its markup arrives without `hidden`.
		if ( menu.classList.contains( 'tv-b2b-acct-menu' ) ) setOpen( item, false );
		let hovered = false;
		item.addEventListener( 'pointerenter', event => {
			if ( event.pointerType === 'touch' ) return;
			hovered = true;
			closeOthers( item );
			setOpen( item, true );
		} );
		item.addEventListener( 'pointerleave', () => {
			hovered = false;
			if ( ! item.contains( document.activeElement ) ) setOpen( item, false );
		} );
		button.addEventListener( 'click', event => {
			const open = hovered && event.detail > 0 || ! isOpen();
			hovered = false;
			closeOthers( item );
			setOpen( item, open );
		} );
		item.addEventListener( 'focusout', event => {
			if ( ! item.contains( event.relatedTarget ) ) setOpen( item, false );
		} );
		item.addEventListener( 'keydown', event => {
			if ( ! [ 'ArrowDown', 'ArrowUp', 'Home', 'End' ].includes( event.key ) ) return;
			event.preventDefault();
			closeOthers( item );
			setOpen( item, true );
			const links = [ ...menu.querySelectorAll( 'a[href]' ) ].filter( link => ! link.closest( '[hidden]' ) );
			if ( ! links.length ) return;
			const at = links.indexOf( document.activeElement );
			const next = event.key === 'Home' ? 0 : event.key === 'End' ? links.length - 1 : event.key === 'ArrowDown' ? ( at + 1 ) % links.length : ( at <= 0 ? links.length : at ) - 1;
			// Focus synchronously so a subsequent key or close always wins.
			links[ next ].focus();
		} );
	} );
	function setPanel( open ) {
		if ( ! toggle || ! panel ) return;
		if ( mobile ) mobile.open = open;
		panel.dataset.open = String( open );
		// A native summary exposes the details element's actual expanded state.
		// Retain the button contract while an existing LC partial is replaced.
		if ( ! mobile ) toggle.setAttribute( 'aria-expanded', String( open ) );
		toggle.setAttribute( 'aria-label', german ? ( open ? 'Menü schließen' : 'Menü öffnen' ) : ( open ? 'Close menu' : 'Open menu' ) );
	}
	if ( toggle && panel ) {
		toggle.setAttribute( 'aria-controls', panel.id );
		// Native tabbing can stop once just part of a link appears above
		// the drawer actions. Reveal its full focus ring in the list.
		panel.querySelector( '.tv-mobile-scroll' )?.addEventListener( 'focusin', event => {
			if ( event.target.matches( ':focus-visible' ) ) {
				event.target.scrollIntoView( { block: 'nearest', inline: 'nearest' } );
			}
		} );
		if ( mobile ) {
			// Adopt an opening made before this enhancement arrived. The browser
			// already owns summary activation and the panel's first disclosure.
			setPanel( mobile.open );
			mobile.addEventListener( 'toggle', () => setPanel( mobile.open ) );
		}
		toggle.addEventListener( 'click', () => {
			closeOthers( null );
			if ( ! mobile ) setPanel( panel.dataset.open !== 'true' );
		} );
	}
	document.addEventListener( 'click', event => {
		disclosures.forEach( item => { if ( ! item.contains( event.target ) ) setOpen( item, false ); } );
		if ( panel && panel.dataset.open === 'true' && ! panel.contains( event.target ) && ! toggle?.contains( event.target ) ) {
			setPanel( false );
		}
	} );
	document.addEventListener( 'focusout', event => {
		if ( ! panel || panel.dataset.open !== 'true' ) return;
		const next = event.relatedTarget;
		if ( next && ( panel.contains( next ) || toggle?.contains( next ) ) ) return;
		setPanel( false );
	} );
	document.addEventListener( 'keydown', event => {
		if ( event.key !== 'Escape' ) return;
		const open = disclosures.find( item => buttonFor( item ).getAttribute( 'aria-expanded' ) === 'true' );
		if ( open ) {
			setOpen( open, false );
			buttonFor( open ).focus();
		} else if ( panel && panel.dataset.open === 'true' && ! document.querySelector( 'dialog[open]' ) ) {
			setPanel( false );
			toggle?.focus();
		}
	} );
	// CookieYes owns the fixed notice. Only an open navigation surface needs
	// its upper edge, including when the notice arrives after the first tap.
	if ( header.classList.contains( 'tv-header-two-tier' ) ) {
		let notice;
		let watching = false;
		function measureNotice() {
			const rect = notice?.getBoundingClientRect();
			if ( rect?.height && rect.top < window.innerHeight && getComputedStyle( notice ).visibility === 'visible' ) {
				header.style.setProperty( '--tv-menu-bottom', Math.max( 0, Math.floor( rect.top ) - 8 ) + 'px' );
				header.toggleAttribute( 'data-tv-menu-tight', rect.top < 164 );
			} else {
				header.style.removeProperty( '--tv-menu-bottom' );
				header.removeAttribute( 'data-tv-menu-tight' );
			}
		}
		const size = new ResizeObserver( measureNotice );
		const changes = new MutationObserver( connectNotice );
		function connectNotice() {
			changes.disconnect();
			changes.observe( document.body, { childList: true } );
			const container = document.querySelector( '.cky-consent-container' );
			if ( container ) changes.observe( container, { attributes: true, attributeFilter: [ 'class', 'style', 'hidden' ] } );
			notice = container?.matches( ':not(.cky-hide):not([hidden])' ) ? container : null;
			size.disconnect();
			if ( notice ) size.observe( notice );
			measureNotice();
		}
		function watchMenu() {
			const open = mobile?.open || disclosures.some( item => buttonFor( item ).getAttribute( 'aria-expanded' ) === 'true' );
			if ( open === watching ) return;
			watching = open;
			if ( open ) {
				connectNotice();
				window.addEventListener( 'resize', measureNotice, { passive: true } );
			} else {
				window.removeEventListener( 'resize', measureNotice );
				size.disconnect();
				changes.disconnect();
				notice = null;
				measureNotice();
			}
		}
		new MutationObserver( watchMenu ).observe( header, { subtree: true, attributes: true, attributeFilter: [ 'open', 'aria-expanded' ] } );
		watchMenu();
	}
	if ( frame && nav ) {
		const topbar = header.querySelector( '.tv-topbar > .tv-container' );
		const sticky = topbar && header.closest( '#lc-header' );
		// The initial CSS offers the native panel before this enhancement can
		// measure the row. Do not dismiss a desktop opening made in that gap.
		let keepEarlyDesktopPanel = Boolean( mobile?.open ) && matchMedia( '(min-width:1280px)' ).matches;
		function fits( row ) {
			const style = getComputedStyle( row );
			const children = [ ...row.children ].filter( child => getComputedStyle( child ).display !== 'none' );
			const required = children.reduce( ( sum, child ) => sum + child.getBoundingClientRect().width + ( parseFloat( getComputedStyle( child ).marginRight ) || 0 ), 0 ) + ( children.length - 1 ) * ( parseFloat( style.columnGap ) || 0 );
			return Math.ceil( required ) <= Math.floor( row.clientWidth - parseFloat( style.paddingLeft ) - parseFloat( style.paddingRight ) );
		}
		function rowsFit() {
			return fits( frame ) && ( ! topbar || fits( topbar ) );
		}
		let pending = false;
		function fit() {
			pending = false;
			const restorePrimaryFocus = keepEarlyDesktopPanel && ! mobile.open && document.activeElement === toggle;
			if ( ! mobile?.open ) keepEarlyDesktopPanel = false;
			header.removeAttribute( 'data-tv-nav-folded' );
			header.dataset.tvActionsCompact = 'false';
			if ( keepEarlyDesktopPanel && matchMedia( '(min-width:1280px)' ).matches ) {
				header.dataset.tvActionsCompact = 'true';
				header.dataset.tvNavFolded = 'true';
			} else if ( matchMedia( '(min-width:1280px)' ).matches && ! rowsFit() ) {
				header.dataset.tvActionsCompact = 'true';
				if ( ! rowsFit() ) header.dataset.tvNavFolded = 'true';
			}
			// Share the same measured offset as the product and planner navigation.
			if ( sticky ) document.documentElement.style.setProperty( '--lk-header-h', sticky.offsetHeight + 'px' );
			if ( getComputedStyle( nav ).display === 'none' ) closeOthers( account );
			else if ( panel ) setPanel( false );
			if ( restorePrimaryFocus && getComputedStyle( mobile ).display === 'none' ) {
				const primary = items[ 0 ] && buttonFor( items[ 0 ] );
				primary?.focus();
			}
		}
		function schedule() { if ( ! pending ) { pending = true; requestAnimationFrame( fit ); } }
		const observer = new ResizeObserver( schedule );
		observer.observe( frame );
		if ( sticky ) observer.observe( sticky );
		const actions = header.querySelector( '.tv-desktop-actions' );
		if ( actions ) observer.observe( actions );
		if ( mobile ) mobile.addEventListener( 'toggle', schedule );
		window.addEventListener( 'resize', schedule, { passive: true } );
		document.fonts.ready.then( schedule );
		fit();
	}

	function observeGenieHero() {
		const hero = document.querySelector( '#home-a .hero-cinematic, #tv-storefront-pdp .pdp-layout:has([data-pdp-ask]), #tv-cs-page-v1 .lk-hero-cinematic:has(.lk-hero-dialog)' );
		if ( ! hero ) return;
		new IntersectionObserver( () => {
			const bounds = hero.getBoundingClientRect();
			document.body.toggleAttribute( 'data-genie-hero-away', bounds.bottom <= 0 || bounds.top >= window.innerHeight );
		} ).observe( hero );
	}
	if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', observeGenieHero, { once: true } );
	else observeGenieHero();
} )();
