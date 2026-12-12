/** Native disclosure keyboard behavior; opening makes links visible immediately. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { test } from 'node:test';

const require = createRequire( import.meta.url );
const { JSDOM } = require( '../../../linker-tools/node_modules/jsdom' );

const source = readFileSync( new URL( '../../assets/header-menu.js', import.meta.url ), 'utf8' );

function page() {
	const dom = new JSDOM( `<!doctype html><html lang="en"><body>
		<header id="tv-header-v2">
			<nav class="tv-desktop-nav">
				<div class="tv-nav-item" data-tv-nav-primary="products">
					<button class="tv-nav-link" aria-expanded="false">Products</button>
					<div class="tv-mega-menu" role="menu">
						<a href="/products/a/">A</a>
						<a href="/products/b/">B</a>
					</div>
				</div>
			</nav>
		</header>
	</body></html>`, { runScripts: 'outside-only', pretendToBeVisual: true } );
	const { window } = dom;
	window.eval( source );
	const button = window.document.querySelector( '.tv-nav-link' );
	const menu = window.document.querySelector( '.tv-mega-menu' );
	const first = window.document.querySelector( 'a' );
	button.focus();
	return { window, button, menu, first };
}

function arrow( window, target ) {
	target.dispatchEvent( new window.KeyboardEvent( 'keydown', { key: 'ArrowDown', bubbles: true, cancelable: true } ) );
}

test( 'the first ArrowDown opens the mega menu and focuses its first link', () => {
	const { window, button, first } = page();
	arrow( window, button );
	assert.equal( button.getAttribute( 'aria-expanded' ), 'true' );
	assert.equal( window.document.activeElement, first );
} );

test( 'ArrowUp opens a closed menu at its last link', () => {
	const { window, button, menu } = page();
	button.dispatchEvent( new window.KeyboardEvent( 'keydown', { key: 'ArrowUp', bubbles: true, cancelable: true } ) );
	assert.equal( button.getAttribute( 'aria-expanded' ), 'true' );
	assert.equal( window.document.activeElement, menu.querySelectorAll( 'a' )[ 1 ] );
} );

test( 'a later ArrowDown keeps the next keyboard selection', () => {
	const { window, button, menu, first } = page();
	arrow( window, button );
	arrow( window, first );
	assert.equal( window.document.activeElement, menu.querySelectorAll( 'a' )[ 1 ] );
} );

test( 'Escape closes the menu and returns focus to its disclosure', () => {
	const { window, button } = page();
	arrow( window, button );
	window.document.activeElement.dispatchEvent( new window.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } ) );
	assert.equal( button.getAttribute( 'aria-expanded' ), 'false' );
	assert.equal( window.document.activeElement, button );
} );

test( 'Home and End move to the first and last menu links', () => {
	const { window, button, menu, first } = page();
	button.dispatchEvent( new window.KeyboardEvent( 'keydown', { key: 'End', bubbles: true, cancelable: true } ) );
	assert.equal( window.document.activeElement, menu.querySelectorAll( 'a' )[ 1 ] );
	window.document.activeElement.dispatchEvent( new window.KeyboardEvent( 'keydown', { key: 'Home', bubbles: true, cancelable: true } ) );
	assert.equal( window.document.activeElement, first );
} );

test( 'grouped menus follow the visible cards, then the overview, on pointer and keyboard', () => {
	const dom = new JSDOM( `<header id="tv-header-v2"><div class="tv-nav-item">
		<button class="tv-nav-link" aria-expanded="false">Products</button>
		<div class="tv-mega-menu">
			<div class="tv-mega-footer"><a href="/products/">All products</a></div>
			<div role="tablist">
				<button data-mega-subtab="storage" aria-controls="a" aria-selected="true">Storage</button>
				<button data-mega-subtab="brands" aria-controls="b" aria-selected="false">Brands</button>
			</div>
			<div id="a" role="tabpanel"><a href="/storage/">Storage</a></div>
			<div id="b" role="tabpanel" hidden><a href="/brand/">Brand</a></div>
		</div>
	</div></header>`, { url: 'https://linker.test/', runScripts: 'outside-only' } );
	const { window } = dom;
	try {
		const doc = window.document;
		window.eval( source );
		const primary = doc.querySelector( '.tv-nav-link' );
		const [ storage, brands ] = doc.querySelectorAll( '[data-mega-subtab]' );
		const key = name => doc.activeElement.dispatchEvent( new window.KeyboardEvent( 'keydown', { key: name, bubbles: true, cancelable: true } ) );
		primary.focus();
		key( 'ArrowDown' );
		assert.equal( doc.activeElement.pathname, '/storage/' );
		key( 'ArrowRight' );
		assert.equal( doc.activeElement, brands );
		assert.equal( brands.getAttribute( 'aria-selected' ), 'true' );
		assert.equal( storage.tabIndex, -1 );
		assert.equal( doc.querySelector( '#a' ).hidden, true );
		assert.equal( doc.querySelector( '#b' ).hidden, false );
		key( 'ArrowDown' );
		assert.equal( doc.activeElement.pathname, '/brand/' );
		key( 'ArrowDown' );
		assert.equal( doc.activeElement.pathname, '/products/' );
		key( 'ArrowDown' );
		assert.equal( doc.activeElement.pathname, '/brand/' );
		key( 'ArrowLeft' );
		assert.equal( doc.activeElement, storage );
		brands.click();
		assert.equal( doc.querySelector( '#a' ).hidden, true );
		storage.dispatchEvent( new window.Event( 'pointerenter' ) );
		assert.equal( doc.querySelector( '#a' ).hidden, false );
		assert.equal( doc.querySelector( '#b' ).hidden, true );
		key( 'Escape' );
		assert.equal( doc.activeElement, primary );
		assert.equal( primary.getAttribute( 'aria-expanded' ), 'false' );
	} finally { window.close(); }
} );

test( 'an account menu served without hidden is closed on load', () => {
	const dom = new JSDOM( `<!doctype html><html lang="en"><body>
		<header id="tv-header-v2">
			<div class="tv-b2b-acct">
				<button class="tv-b2b-acct-btn" aria-haspopup="true" aria-expanded="false">Account</button>
				<div class="tv-b2b-acct-menu"><a href="/my-account/">Sign in</a><a href="/my-account/register/">Create account</a></div>
			</div>
		</header>
	</body></html>`, { runScripts: 'outside-only', pretendToBeVisual: true } );
	const { window } = dom;
	window.eval( source );
	const button = window.document.querySelector( '.tv-b2b-acct-btn' );
	const menu = window.document.querySelector( '.tv-b2b-acct-menu' );
	assert.equal( button.getAttribute( 'aria-expanded' ), 'false' );
	assert.equal( menu.hidden, true );
	assert.equal( menu.id, 'linker-menu-account' );
	assert.equal( button.getAttribute( 'aria-controls' ), menu.id );
} );

function mobilePage( open = false ) {
	const dom = new JSDOM( `<!doctype html><html lang="en"><body>
		<header id="tv-header-v2">
			<details class="tv-mobile-navigation" ${ open ? 'open' : '' }>
				<summary id="tv-mobile-toggle" role="button" aria-controls="tv-mobile-panel" aria-label="Open menu">Menu</summary>
				<div id="tv-mobile-panel"><a href="/products/">Products</a></div>
			</details>
		</header><button id="outside">Outside</button>
	</body></html>`, { runScripts: 'outside-only', pretendToBeVisual: true } );
	const { window } = dom;
	window.eval( source );
	return {
		window,
		details: window.document.querySelector( 'details' ),
		toggle: window.document.querySelector( 'summary' ),
		panel: window.document.querySelector( '#tv-mobile-panel' ),
	};
}

test( 'an opening made before the enhancement is retained', () => {
	const { details, toggle, panel } = mobilePage( true );
	assert.equal( details.open, true );
	assert.equal( panel.dataset.open, 'true' );
	assert.equal( toggle.getAttribute( 'aria-label' ), 'Close menu' );
	assert.equal( toggle.hasAttribute( 'aria-expanded' ), false );
	assert.equal( toggle.getAttribute( 'aria-controls' ), panel.id );
} );

test( 'native summary activation is not toggled twice by the enhancement', async () => {
	const { window, details, toggle, panel } = mobilePage();
	toggle.click();
	await new Promise( resolve => window.setTimeout( resolve, 0 ) );
	assert.equal( details.open, true );
	assert.equal( panel.dataset.open, 'true' );
	toggle.click();
	await new Promise( resolve => window.setTimeout( resolve, 0 ) );
	assert.equal( details.open, false );
	assert.equal( panel.dataset.open, 'false' );
} );

test( 'Escape closes the actual native disclosure and returns focus', () => {
	const { window, details, toggle, panel } = mobilePage( true );
	panel.querySelector( 'a' ).focus();
	window.document.activeElement.dispatchEvent( new window.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } ) );
	assert.equal( details.open, false );
	assert.equal( panel.dataset.open, 'false' );
	assert.equal( window.document.activeElement, toggle );
} );

test( 'an outside click closes native open state as well as the CSS state', () => {
	const { window, details, panel } = mobilePage( true );
	window.document.querySelector( '#outside' ).click();
	assert.equal( details.open, false );
	assert.equal( panel.dataset.open, 'false' );
} );

function wideEarlyPage() {
	const dom = new JSDOM( `<!doctype html><html lang="en"><head><style>
		.tv-nav-frame { padding:0; column-gap:0; }
		.tv-mobile-navigation { display:none; }
		#tv-header-v2[data-tv-nav-folded="true"] .tv-mobile-navigation { display:block; }
		#tv-header-v2[data-tv-nav-folded="true"] .tv-desktop-nav,
		#tv-header-v2[data-tv-nav-folded="true"] .tv-header-cta { display:none; }
	</style></head><body><header id="tv-header-v2"><div class="tv-nav-frame">
		<a class="tv-brand" data-fixture-width="100" href="/">Home</a>
		<div class="tv-desktop-nav" data-fixture-width="600"><div class="tv-nav-item">
			<button class="tv-nav-link" aria-expanded="false">Products</button>
			<div class="tv-mega-menu"><a href="/products/">All products</a></div>
		</div></div>
		<div class="tv-desktop-actions" data-fixture-width="200"></div>
		<a class="tv-header-cta" data-fixture-width="100" href="/contact/">Contact</a>
		<details class="tv-mobile-navigation" data-fixture-width="44" open>
			<summary id="tv-mobile-toggle" aria-label="Open menu">Menu</summary>
			<div id="tv-mobile-panel"><a href="/products/">Products</a></div>
		</details>
	</div></header><button id="outside">Outside</button></body></html>`, { runScripts: 'outside-only', pretendToBeVisual: true } );
	const { window } = dom;
	const frame = window.document.querySelector( '.tv-nav-frame' );
	// JSDOM has no layout. These fixture boxes leave room for the normal row,
	// so keeping an early opening cannot pass merely because the row is full.
	Object.defineProperty( frame, 'clientWidth', { value: 1200 } );
	window.HTMLElement.prototype.getBoundingClientRect = function () {
		return { width: Number( this.getAttribute( 'data-fixture-width' ) ) };
	};
	window.matchMedia = () => ( { matches: true } );
	window.ResizeObserver = class { observe() {} };
	Object.defineProperty( window.document, 'fonts', { value: { ready: Promise.resolve() } } );
	const toggle = window.document.querySelector( 'summary' );
	toggle.focus();
	window.eval( source );
	return { window, toggle, details: window.document.querySelector( 'details' ), header: window.document.querySelector( 'header' ), primary: window.document.querySelector( '.tv-nav-link' ) };
}

test( 'an early desktop opening stays usable even when the full row fits', () => {
	const { window, details, header } = wideEarlyPage();
	assert.equal( details.open, true );
	assert.equal( header.dataset.tvNavFolded, 'true' );
	assert.equal( window.getComputedStyle( window.document.querySelector( '.tv-mobile-navigation' ) ).display, 'block' );
	window.close();
} );

test( 'an open drawer tracks a late, resized or dismissed cookie notice without changing it', async () => {
	const { window } = new JSDOM( `<header id="tv-header-v2" class="tv-header-two-tier">
		<details class="tv-mobile-navigation"><summary id="tv-mobile-toggle">Menu</summary>
			<div id="tv-mobile-panel"></div></details></header>`, { runScripts: 'outside-only', pretendToBeVisual: true } );
	try {
		const doc = window.document;
		const header = doc.querySelector( 'header' );
		const toggle = doc.querySelector( 'summary' );
		const settle = () => new Promise( resolve => window.setTimeout( resolve, 0 ) );
		const limit = () => header.style.getPropertyValue( '--tv-menu-bottom' );
		let resize;
		let reads = 0;
		let top = 587.8;
		window.ResizeObserver = class {
			constructor( cb ) { resize = cb; }
			observe() {}
			disconnect() {}
		};
		window.eval( source );
		toggle.click();
		await settle();
		const banner = doc.createElement( 'div' );
		banner.className = 'cky-consent-container';
		banner.getBoundingClientRect = () => { reads++; return { top, height: 210 }; };
		doc.body.append( banner );
		await settle();
		assert.equal( limit(), '579px' );
		top = 241;
		resize();
		assert.equal( limit(), '233px' );
		assert.equal( banner.className, 'cky-consent-container' );
		banner.classList.add( 'cky-hide' );
		await settle();
		assert.equal( limit(), '' );
		banner.classList.remove( 'cky-hide' );
		await settle();
		assert.equal( limit(), '233px' );
		toggle.click();
		await settle();
		assert.equal( limit(), '' );
		const before = reads;
		window.dispatchEvent( new window.Event( 'resize' ) );
		banner.style.bottom = '16px';
		await settle();
		assert.equal( reads, before );
	} finally { window.close(); }
} );

test( 'closing an early desktop opening restores the full row and keyboard focus', async () => {
	const { window, toggle, details, header, primary } = wideEarlyPage();
	assert.equal( details.open, true );
	toggle.click();
	await new Promise( resolve => window.requestAnimationFrame( () => window.requestAnimationFrame( resolve ) ) );
	assert.equal( details.open, false );
	assert.notEqual( header.dataset.tvNavFolded, 'true' );
	assert.equal( window.document.activeElement, primary );
	window.close();
} );

test( 'unfolding after an outside focus change does not take that focus', async () => {
	const { window, details, header } = wideEarlyPage();
	const outside = window.document.querySelector( '#outside' );
	assert.equal( details.open, true );
	outside.focus();
	await new Promise( resolve => window.requestAnimationFrame( () => window.requestAnimationFrame( resolve ) ) );
	assert.equal( details.open, false );
	assert.notEqual( header.dataset.tvNavFolded, 'true' );
	assert.equal( window.document.activeElement, outside );
	window.close();
} );

test( 'the two-tier header measures the main row separately and exposes the full sticky height', async () => {
	const { window } = new JSDOM( `<style>
		.tv-nav-frame, .tv-container { column-gap: 10px; padding: 0; }
		.tv-mobile-navigation { display: none; }
	</style><header id="lc-header"><section id="tv-header-v2" class="tv-header-two-tier">
		<div class="tv-topbar"><div class="tv-container">
			<div data-width="300"></div><div class="tv-desktop-actions" data-width="830"></div>
		</div></div>
		<nav class="tv-nav-frame"><div data-width="90"></div><div class="tv-desktop-nav" data-width="715"></div>
			<div class="tv-primary-ctas" data-width="280"></div><div class="tv-mobile-navigation" data-width="44"></div>
		</nav>
	</section></header>`, { runScripts: 'outside-only', pretendToBeVisual: true } );
	try {
		const doc = window.document;
		const header = doc.querySelector( 'section' );
		let height = 120;
		Object.defineProperty( doc.querySelector( '#lc-header' ), 'offsetHeight', { get: () => height } );
		window.HTMLElement.prototype.getBoundingClientRect = function () { return { width: Number( this.dataset.width ) }; };
		for ( const row of doc.querySelectorAll( '.tv-nav-frame,.tv-container' ) ) {
			Object.defineProperty( row, 'clientWidth', { value: 1200 } );
		}
		window.matchMedia = () => ( { matches: true } );
		window.ResizeObserver = class { observe() {} };
		Object.defineProperty( doc, 'fonts', { value: { ready: Promise.resolve() } } );
		window.eval( source );
		assert.equal( header.dataset.tvActionsCompact, 'false' );
		assert.equal( doc.documentElement.style.getPropertyValue( '--lk-header-h' ), '120px' );
		height = 64;
		window.matchMedia = () => ( { matches: false } );
		window.dispatchEvent( new window.Event( 'resize' ) );
		await new Promise( resolve => window.requestAnimationFrame( () => window.requestAnimationFrame( resolve ) ) );
		assert.equal( doc.documentElement.style.getPropertyValue( '--lk-header-h' ), '64px' );
	} finally { window.close(); }
} );

test( 'both search shortcuts use the same named dialog and recover focus on close', () => {
	const dom = new JSDOM( `<header id="tv-header-v2">
		<div class="tv-topbar"><a href="#search-box" data-tv-header-search>Search</a></div>
		<div class="tv-mobile-actions"><a href="#search-box" data-tv-header-search>Search</a></div>
		<dialog id="tv-site-search" aria-labelledby="tv-search-title">
			<p id="tv-search-title">Search the site</p><button data-tv-search-close>Close</button>
			<form><input type="search" name="s"></form><ul class="tv-search-matches" hidden></ul><p role="status"></p>
		</dialog>
	</header>`, { url: 'https://example.test/', runScripts: 'outside-only' } );
	const { window } = dom;
	try {
		const doc = window.document;
		const dialog = doc.querySelector( 'dialog' );
		dialog.showModal = () => { dialog.open = true; };
		dialog.close = () => { dialog.open = false; dialog.dispatchEvent( new window.Event( 'close' ) ); };
		window.eval( source );
		for ( const trigger of doc.querySelectorAll( '[data-tv-header-search]' ) ) {
			assert.equal( trigger.getAttribute( 'aria-label' ), 'Search the site' );
			assert.equal( trigger.getAttribute( 'aria-controls' ), dialog.id );
			assert.equal( trigger.getAttribute( 'aria-haspopup' ), 'dialog' );
			trigger.click();
			assert.equal( dialog.open, true );
			assert.equal( doc.activeElement, doc.querySelector( 'input' ) );
			doc.querySelector( '[data-tv-search-close]' ).click();
			assert.equal( dialog.open, false );
			assert.equal( doc.activeElement, trigger );
		}
		// JSDOM does not lay out breakpoints. Give only the current shortcut
		// a layout box when the viewport changes while search is open.
		const triggers = [ ...doc.querySelectorAll( '[data-tv-header-search]' ) ];
		let visible = triggers[ 0 ];
		for ( const link of triggers ) link.getClientRects = () => link === visible ? [ {} ] : [];
		for ( const next of [ triggers[ 1 ], triggers[ 0 ] ] ) {
			visible.click();
			visible = next;
			dialog.close();
			assert.equal( doc.activeElement, next );
		}
	} finally { window.close(); }
} );

test( 'site search shows linked model suggestions and preserves native search submission', async () => {
	const dom = new JSDOM( `<html lang="de"><body><header id="tv-header-v2">
		<a href="/de/produkte/#search-box" data-tv-header-search data-search-min="2" data-search-url="/wp-json/linker/v1/catalog-search">Suche</a>
		<dialog id="tv-site-search"><p id="tv-search-title">Website durchsuchen</p><button data-tv-search-close></button><form action="/de/"><input type="search" name="s"></form>
		<ul class="tv-search-matches" hidden></ul><p role="status"></p></dialog></header></body></html>`,
		{ url: 'https://example.test/de/', runScripts: 'outside-only' } );
	try {
		const w = dom.window;
		const doc = w.document;
		const dialog = doc.querySelector( 'dialog' );
		dialog.showModal = () => { dialog.open = true; };
		dialog.close = () => { dialog.open = false; dialog.dispatchEvent( new w.Event( 'close' ) ); };
		let requested;
		w.fetch = async ( url ) => {
			requested = url;
			return { ok: true, json: async () => ( { items: [ { title: 'GoodWe GW80K', sku: 'DLK-GW80K', url: '/de/produkt/gw80k/' } ] } ) };
		};
		w.eval( source );
		const opener = doc.querySelector( '[data-tv-header-search]' );
		opener.click();
		assert( dialog.open );
		const input = doc.querySelector( '[name=s]' );
		assert.equal( doc.activeElement, input );
		input.value = 'GW80K';
		const shown = new Promise( resolve => {
			const observer = new w.MutationObserver( () => { observer.disconnect(); resolve(); } );
			observer.observe( doc.querySelector( '.tv-search-matches' ), { childList: true } );
		} );
		input.dispatchEvent( new w.Event( 'input' ) );
		await shown;
		assert.equal( requested.searchParams.get( 'lang' ), 'de' );
		assert.equal( requested.searchParams.get( 'q' ), 'GW80K' );
		const match = doc.querySelector( '.tv-search-matches a' );
		assert.equal( match.pathname, '/de/produkt/gw80k/' );
		assert.equal( match.querySelector( 'small' ).textContent, 'DLK-GW80K' );
		assert.equal( new w.FormData( input.form ).get( 's' ), 'GW80K' );
		input.dispatchEvent( new w.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true, cancelable: true } ) );
		assert.equal( dialog.open, false );
		assert.equal( doc.activeElement, opener );
		assert.equal( input.value, '' );
	} finally { dom.window.close(); }
} );

test( 'cached headers show the native draft total on both links, and a clean visitor makes no cart request', async () => {
	const link = '<a class="tv-header-cart-link" data-cart-count-url="/wp-json/wc/store/v1/cart" aria-label="Solution draft">Draft</a>';
	const dom = new JSDOM( '<header id="tv-header-v2">' + link + link + '</header>', { url: 'https://linker.test/about/', runScripts: 'outside-only' } );
	const { window } = dom;
	let calls = 0;
	let count = 3;
	window.fetch = async ( url ) => {
		assert.equal( new URL( url ).searchParams.get( '_fields' ), 'items_count' );
		calls++;
		return { ok: true, json: async () => ( { items_count: count } ) };
	};
	window.eval( source );
	assert.equal( calls, 0 );
	window.document.cookie = 'woocommerce_items_in_cart=1; path=/';
	window.dispatchEvent( new window.PageTransitionEvent( 'pageshow', { persisted: true } ) );
	await new Promise( resolve => setTimeout( resolve, 0 ) );
	const badges = () => Array.from( window.document.querySelectorAll( '.tv-b2b-acct-count' ), item => item.textContent );
	assert.deepEqual( badges(), [ '3', '3' ] );
	count = 5;
	window.document.body.dispatchEvent( new window.CustomEvent( 'wc-blocks_added_to_cart', { bubbles: true } ) );
	await new Promise( resolve => setTimeout( resolve, 0 ) );
	assert.deepEqual( badges(), [ '5', '5' ] );
	assert.equal( window.sessionStorage.length, 0 );
	count = 0;
	window.document.cookie = 'woocommerce_items_in_cart=; path=/; max-age=0';
	window.dispatchEvent( new window.PageTransitionEvent( 'pageshow', { persisted: true } ) );
	await new Promise( resolve => setTimeout( resolve, 0 ) );
	assert.deepEqual( badges(), [] );
	dom.window.close();
} );

test( 'a Genie-only guest carries the draft into a fresh cached header, then clears the signal when Woo is empty', async () => {
	const dom = new JSDOM( '<header id="tv-header-v2"></header>', { url: 'https://linker.test/', runScripts: 'outside-only' } );
	const { window } = dom;
	window.linkerFunctionalConsent = () => true;
	let count = 1;
	let calls = 0;
	window.fetch = async () => { calls++; return { ok: true, json: async () => ( { items_count: count } ) }; };
	const settle = () => new Promise( resolve => setTimeout( resolve, 0 ) );
	const header = window.document.querySelector( 'header' );
	const visit = ( serverBadge = '' ) => {
		header.innerHTML = '<a data-cart-count-url="/wp-json/wc/store/v1/cart">' + serverBadge + '</a>';
		window.eval( source );
	};
	const badge = () => header.querySelector( '.tv-b2b-acct-count' )?.textContent;
	try {
		visit();
		assert.equal( calls, 0 );
		window.document.body.dispatchEvent( new window.CustomEvent( 'wc-blocks_added_to_cart', { bubbles: true } ) );
		await settle();
		assert.equal( badge(), '1' );
		visit(); // Cached homepage has no server-rendered badge or readable Woo cookies.
		await settle();
		assert.equal( badge(), '1' );
		visit();
		await settle();
		assert.equal( badge(), '1' );
		count = 0;
		visit();
		await settle();
		assert.equal( badge(), undefined );
		const before = calls;
		visit();
		await settle();
		assert.equal( calls, before );

		count = 2;
		visit( '<span class="tv-b2b-acct-count">2</span>' );
		assert.equal( badge(), '2' );
		await settle();
		assert.equal( badge(), '2' );
	} finally { window.close(); }
} );

function draftPage( referrer, badge = '' ) {
	const link = `<a class="tv-header-cart-link" data-cart-count-url="/wp-json/wc/store/v1/cart" data-draft-count-url="/store/wp-json/linker/v1/draft-count"><span class="tv-header-utility-label">Lösungsentwurf</span>${ badge }</a>`;
	const { window } = new JSDOM( `<header id="tv-header-v2">${ link }${ link }</header>`, {
		url: 'https://linker.test/de/kontakt/', referrer, runScripts: 'outside-only', pretendToBeVisual: true,
	} );
	const links = Array.from( window.document.querySelectorAll( 'a' ) );
	return {
		window,
		badges: () => links.map( node => node.querySelector( '.tv-b2b-acct-count' )?.textContent ),
		labels: () => links.map( node => node.getAttribute( 'aria-label' ) ),
		resume: () => {
			window.dispatchEvent( new window.PageTransitionEvent( 'pageshow', { persisted: true } ) );
			window.document.dispatchEvent( new window.Event( 'visibilitychange' ) );
		},
	};
}

const settleDraft = () => new Promise( resolve => setTimeout( resolve, 0 ) );

test( 'another tab’s Genie changes refresh both badges once on return without sending counts or writing storage', async () => {
	const receiver = draftPage( 'https://linker.test/' );
	const sender = draftPage();
	const channels = new Set();
	const messages = [];
	const requests = [];
	let count = 1;
	class Channel {
		constructor( name ) { this.name = name; channels.add( this ); }
		postMessage( data ) {
			messages.push( data );
			for ( const peer of channels ) {
				if ( peer !== this && peer.name === this.name ) peer.onmessage( { data } );
			}
		}
		close() { channels.delete( this ); }
	}
	const visible = show => {
		const { window } = receiver;
		Object.defineProperty( window.document, 'hidden', { configurable: true, value: ! show } );
		window.document.dispatchEvent( new window.Event( 'visibilitychange' ) );
	};
	const change = event => sender.window.document.body.dispatchEvent( new sender.window.CustomEvent( event, { bubbles: true } ) );
	try {
		for ( const { window } of [ receiver, sender ] ) {
			window.BroadcastChannel = Channel;
			window.fetch = async url => {
				if ( window === receiver.window ) requests.push( url.pathname );
				return { ok: true, json: async () => ( { items_count: count } ) };
			};
			window.eval( source );
		}
		await settleDraft();
		visible( false );
		visible( true );
		assert.equal( requests.length, 1 );
		visible( false );
		count = 2;
		change( 'wc-blocks_added_to_cart' );
		count = 3;
		change( 'wc-blocks_added_to_cart' );
		await settleDraft();
		assert.equal( requests.length, 1 );
		visible( true );
		visible( true );
		await settleDraft();
		assert.deepEqual( receiver.badges(), [ '3', '3' ] );
		count = 0;
		change( 'wc-blocks_removed_from_cart' );
		await settleDraft();
		assert.deepEqual( receiver.badges(), [ undefined, undefined ] );
		assert.deepEqual( messages, [ null, null, null ] );
		assert.deepEqual( requests, [ '/store/wp-json/linker/v1/draft-count', '/wp-json/wc/store/v1/cart', '/wp-json/wc/store/v1/cart' ] );
		assert.equal( receiver.window.sessionStorage.length + sender.window.sessionStorage.length, 0 );
		receiver.window.dispatchEvent( new receiver.window.PageTransitionEvent( 'pagehide', { persisted: true } ) );
		assert.equal( channels.size, 1 );
		receiver.resume();
		await settleDraft();
		assert.equal( channels.size, 2 );
	} finally { receiver.window.close(); sender.window.close(); }
} );

test( 'a rendered quantity, Woo cookie or consented signal uses the regular cart refresh on navigation', async () => {
	for ( const signal of [ 'badge', 'cookie', 'marker' ] ) {
		const { window, badges, resume } = draftPage( 'https://linker.test/', signal === 'badge' ? '<span class="tv-b2b-acct-count">3</span>' : '' );
		if ( signal === 'cookie' ) window.document.cookie = 'woocommerce_cart_hash=active; path=/';
		if ( signal === 'marker' ) {
			window.linkerFunctionalConsent = () => true;
			window.sessionStorage.setItem( 'linker-draft-active', '1' );
		}
		const calls = [];
		window.fetch = async url => {
			calls.push( url.pathname );
			return { ok: true, json: async () => ( { items_count: 2 } ) };
		};
		try {
			window.eval( source );
			await settleDraft();
			resume();
			assert.deepEqual( calls, [ '/wp-json/wc/store/v1/cart' ], signal );
			assert.deepEqual( badges(), [ '2', '2' ] );
		} finally { window.close(); }
	}
} );

test( 'only one private lookup per restored visit, even when Woo signals appear and disappear', async () => {
	const { window, resume } = draftPage( 'https://linker.test/' );
	const calls = [];
	window.fetch = async url => {
		calls.push( url.pathname );
		return { ok: true, json: async () => ( { items_count: 0 } ) };
	};
	try {
		window.eval( source );
		await settleDraft();
		window.document.cookie = 'woocommerce_cart_hash=new; path=/';
		resume();
		await settleDraft();
		window.document.cookie = 'woocommerce_cart_hash=; path=/; max-age=0';
		resume();
		await settleDraft();
		window.dispatchEvent( new window.PageTransitionEvent( 'pagehide', { persisted: true } ) );
		resume();
		await settleDraft();
		resume();
		assert.deepEqual( calls, [
			'/store/wp-json/linker/v1/draft-count', '/wp-json/wc/store/v1/cart',
			'/wp-json/wc/store/v1/cart', '/store/wp-json/linker/v1/draft-count',
		] );
	} finally { window.close(); }
} );

test( 'a same-origin visit after Genie recovers both draft badges once without touching unconsented storage', async () => {
	const { window, badges, labels, resume } = draftPage( 'https://linker.test/de/' );
	const calls = [];
	let storageAccesses = 0;
	Object.defineProperty( window, 'sessionStorage', { get() { storageAccesses++; throw new Error( 'No consent' ); } } );
	window.linkerFunctionalConsent = () => false;
	window.fetch = async ( url, options ) => {
		calls.push( [ url.pathname, options.credentials, options.cache ] );
		return { ok: true, json: async () => ( { items_count: 2 } ) };
	};
	try {
		window.eval( source );
		resume();
		await settleDraft();
		resume();
		assert.deepEqual( calls, [ [ '/store/wp-json/linker/v1/draft-count', 'same-origin', 'no-store' ] ] );
		assert.deepEqual( badges(), [ '2', '2' ] );
		assert.deepEqual( labels(), [ 'Lösungsentwurf (2)', 'Lösungsentwurf (2)' ] );
		assert.equal( storageAccesses, 0 );
	} finally { window.close(); }
} );

test( 'an external arrival without a draft signal makes no automatic request', async () => {
	const { window } = draftPage( 'https://linker.test.example.org/products/' );
	let calls = 0;
	window.fetch = async () => { calls++; };
	try {
		window.eval( source );
		window.document.dispatchEvent( new window.Event( 'visibilitychange' ) );
		await settleDraft();
		assert.equal( calls, 0 );
	} finally { window.close(); }
} );

test( 'an unverified count hides both old numbers without treating the draft as empty or retrying', async () => {
	for ( const result of [ null, -1, 1.5, '2', undefined ] ) {
		const { window, badges, labels, resume } = draftPage( 'https://linker.test/', '<span class="tv-b2b-acct-count">3</span>' );
		window.linkerFunctionalConsent = () => true;
		window.sessionStorage.setItem( 'linker-draft-active', '1' );
		let calls = 0;
		window.fetch = async () => {
			calls++;
			return { ok: result !== undefined, status: 503, json: async () => ( { items_count: result } ) };
		};
		try {
			window.eval( source );
			await settleDraft();
			resume();
			assert.deepEqual( badges(), [ undefined, undefined ] );
			assert.deepEqual( labels(), [ 'Lösungsentwurf', 'Lösungsentwurf' ] );
			assert.equal( window.sessionStorage.getItem( 'linker-draft-active' ), '1' );
			assert.equal( calls, 1 );
		} finally { window.close(); }
	}
} );

test( 'a timed out read drops stale badges and ignores a late response', async () => {
	const { window, badges, resume } = draftPage( 'https://linker.test/', '<span class="tv-b2b-acct-count">4</span>' );
	const pending = Promise.withResolvers();
	let expire;
	let calls = 0;
	window.setTimeout = ( callback, delay ) => {
		if ( delay > 0 ) expire = callback;
	};
	window.fetch = () => { calls++; return pending.promise; };
	try {
		window.eval( source );
		assert.equal( typeof expire, 'function' );
		expire();
		resume();
		pending.resolve( { ok: true, json: async () => ( { items_count: 7 } ) } );
		await settleDraft();
		assert.deepEqual( badges(), [ undefined, undefined ] );
		assert.equal( calls, 1 );
	} finally { window.close(); }
} );

test( 'returning to a previously empty page after adding through Genie checks the restored visit once', async () => {
	const { window, badges, resume } = draftPage();
	let calls = 0;
	window.fetch = async () => { calls++; return { ok: true, json: async () => ( { items_count: 2 } ) }; };
	try {
		window.eval( source );
		assert.equal( calls, 0 );
		window.dispatchEvent( new window.PageTransitionEvent( 'pagehide', { persisted: true } ) );
		resume();
		await settleDraft();
		resume();
		assert.deepEqual( badges(), [ '2', '2' ] );
		assert.equal( calls, 1 );
	} finally { window.close(); }
} );

test( 'a removal supersedes pending adds and navigation reads even if their responses arrive last', async () => {
	const { window, badges, labels, resume } = draftPage( 'https://linker.test/' );
	const calls = [];
	window.fetch = () => {
		const pending = Promise.withResolvers();
		calls.push( items_count => pending.resolve( { ok: true, json: async () => ( { items_count } ) } ) );
		return pending.promise;
	};
	try {
		window.eval( source );
		for ( const event of [ 'wc-blocks_added_to_cart', 'wc-blocks_removed_from_cart' ] ) {
			window.document.body.dispatchEvent( new window.CustomEvent( event, { bubbles: true } ) );
		}
		resume();
		assert.equal( calls.length, 3 );
		calls[ 2 ]( 0 );
		await settleDraft();
		calls[ 1 ]( 4 );
		calls[ 0 ]( 2 );
		await settleDraft();
		assert.deepEqual( badges(), [ undefined, undefined ] );
		assert.deepEqual( labels(), [ 'Lösungsentwurf', 'Lösungsentwurf' ] );
	} finally { window.close(); }
} );

test( 'a delayed intersection notification uses the current product hero bounds', () => {
	const dom = new JSDOM( '<header id="tv-header-v2"></header><main id="tv-storefront-pdp"><section class="pdp-layout"><button data-pdp-ask>Ask Genie</button></section></main>', { runScripts: 'outside-only' } );
	const { window } = dom;
	const hero = window.document.querySelector( '.pdp-layout' );
	let notify;
	let bounds = { top: 153, bottom: 1257 };
	hero.getBoundingClientRect = () => bounds;
	window.innerHeight = 900;
	window.IntersectionObserver = class {
		constructor( callback ) { notify = callback; }
		observe( element ) { assert.equal( element, hero ); }
	};
	try {
		window.eval( source );
		window.document.dispatchEvent( new window.Event( 'DOMContentLoaded' ) );
		const away = () => window.document.body.hasAttribute( 'data-genie-hero-away' );
		notify( [ { isIntersecting: false } ] );
		assert.equal( away(), false );
		bounds = { top: -1104, bottom: 0 };
		notify( [ { isIntersecting: true } ] );
		assert.equal( away(), true );
		bounds = { top: 153, bottom: 1257 };
		notify( [ { isIntersecting: true } ] );
		assert.equal( away(), false );
	} finally {
		dom.window.close();
	}
} );
