import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { test } from 'node:test';

const { JSDOM } = createRequire( import.meta.url )( '../../../linker-tools/node_modules/jsdom' );
const client = readFileSync( new URL( '../../assets/floating-inquiry.js', import.meta.url ), 'utf8' );
const key = 'lk_proactive_inquiry_seen';

function page( { phone = false, seen = false, models = false, catalogue = false, matrix = false, product = false, article = false } = {} ) {
	const dom = new JSDOM( `<main id="linker-products"><input><button data-linker-direct-inquiry>Quote</button></main>
		<dialog></dialog><template id="lk-floating-cta-template"><aside class="lk-glass-dock"></aside>
		<aside class="lk-proactive-advisor" hidden><button data-inq-advisor-close>Close</button></aside>
		<aside class="lk-mobile-cta-bar"></aside></template>`, { url: 'https://linker.test/products/', runScripts: 'outside-only' } );
	const { window } = dom;
	const { document } = window;
	let age = 0;
	let dwell;
	if ( models ) {
		const section = document.createElement( 'section' );
		section.className = 'lk-solution-products';
		section.getBoundingClientRect = () => ( { top: 500 - window.scrollY, bottom: 900 - window.scrollY } );
		document.body.append( section );
	}
	window.matchMedia = () => ( { matches: phone } );
	window.ResizeObserver = class { observe() {} };
	const observed = new Map();
	if ( product ) {
		document.querySelector( 'main' ).outerHTML = `<main id="tv-storefront-pdp">
			<aside class="pdp-purchase"><div class="pdp-buy-inner">
				<div class="pdp-product-tools"><button>Compare</button><a href="#downloads">Documents</a></div>
				<div class="pdp-price">Sign in</div>
				<div class="lk-inquiry-actions"><button>Quote</button></div>
			</div></aside></main>`;
	}
	if ( catalogue || matrix ) {
		document.querySelector( '#linker-products' ).insertAdjacentHTML( 'beforeend', matrix ? `
			<div id="linker-compatibility-matrix"><details open class="lk-matrix-series"><summary>ETR</summary>
			<a data-card-atc href="/manual.pdf">Manual</a></details></div>` : `
			<div class="product-results"><div data-catalog-listing>
				<article class="sf-card"><button data-linker-direct-inquiry>Quote</button><a data-card-atc>Add to draft</a></article>
			</div></div>` );
	}
	if ( article ) {
		document.querySelector( 'main' ).outerHTML = `<article id="tv-blog-single-v1">
			<section class="lk-blog-equipment"><div class="lk-inquiry-actions"><button>Model quote</button></div></section>
			<div class="linker-contact-invitation-actions"><a href="mailto:sales@example.test">Contact</a></div>
			<section class="reader-actions"><a href="/contact/">Project quote</a></section>
		</article>`;
	}
	if ( catalogue || matrix || product || article ) {
		window.ResizeObserver = class {
			constructor( callback ) { this.notify = callback; }
			observe( element ) {
				element.getBoundingClientRect = () => ( { height: 58, top: 930, bottom: 988, left: 12, right: 378 } );
				if ( element.matches( phone ? '.lk-mobile-cta-bar' : '.lk-glass-dock' ) ) this.notify();
			}
		};
		window.IntersectionObserver = class {
			constructor( callback, { rootMargin = '0 0 0 0' } = {} ) {
				this.notify = callback;
				this.margins = rootMargin.split( ' ' ).map( parseFloat );
			}
			observe( element ) { observed.set( element, this ); }
			disconnect() {
				for ( const [ target, observer ] of observed ) {
					if ( observer === this ) observed.delete( target );
				}
			}
		};
	}
	window.performance.now = () => age;
	window.setTimeout = ( callback ) => { dwell = callback; return 1; };
	Object.defineProperty( document.documentElement, 'scrollHeight', { value: 2000 } );
	window.innerHeight = 1000;
	if ( seen ) {
		window.linkerFunctionalConsent = () => true;
		window.sessionStorage.setItem( key, '1' );
	}
	window.eval( client );
	document.dispatchEvent( new window.Event( 'DOMContentLoaded' ) );
	return {
		window, document,
		advisor: document.querySelector( '.lk-proactive-advisor' ),
		at( ms ) { age = ms; },
		scroll( fraction ) { window.scrollY = fraction * 1000; window.dispatchEvent( new window.Event( 'scroll' ) ); },
		exit() { document.dispatchEvent( new window.MouseEvent( 'mouseout', { clientY: 8, relatedTarget: null } ) ); },
		dwell() { dwell(); },
		overlap( intersecting ) {
			const draft = document.querySelector( '[data-card-atc]' );
			for ( const [ target, { notify } ] of observed ) {
				notify( [ { target, isIntersecting: target.contains( draft ) && intersecting } ] );
			}
		},
		position( selector, y ) {
			const target = document.querySelector( selector );
			const { notify, margins: [ top, , bottom ] } = observed.get( target );
			notify( [ { target, isIntersecting: y >= -top && y <= window.innerHeight + bottom } ] );
		},
	};
}

test( 'the scroll trigger needs both 55% depth and 12 seconds and yields to an active field', () => {
	const p = page();
	try {
		p.at( 11999 );
		p.scroll( 0.55 );
		assert.equal( p.advisor.hidden, true );
		p.at( 12000 );
		p.scroll( 0.54 );
		p.dwell();
		assert.equal( p.advisor.hidden, true );
		p.document.querySelector( 'input' ).focus();
		p.scroll( 0.55 );
		assert.equal( p.advisor.hidden, true );
		p.document.activeElement.blur();
		p.scroll( 0.55 );
		assert.equal( p.advisor.hidden, false );
		assert.equal( p.window.sessionStorage.length, 0 );
		p.advisor.querySelector( 'button' ).click();
		p.exit();
		assert.equal( p.advisor.hidden, true );
	} finally { p.window.close(); }
} );

test( 'top exit respects six seconds, an open dialog, mobile and an already engaged session', () => {
	for ( const [ phone, seen ] of [ [ false, false ], [ true, false ], [ false, true ] ] ) {
		const p = page( { phone, seen } );
		try {
			p.at( 5999 );
			p.exit();
			assert.equal( p.advisor.hidden, true );
			p.at( 6000 );
			const dialog = p.document.querySelector( 'dialog' );
			dialog.open = true;
			p.exit();
			assert.equal( p.advisor.hidden, true );
			dialog.open = false;
			p.exit();
			assert.equal( p.advisor.hidden, phone || seen );
		} finally { p.window.close(); }
	}
} );

test( 'an earlier quote click suppresses the prompt on the same page without writing a marker', () => {
	const p = page();
	try {
		p.document.querySelector( '[data-linker-direct-inquiry]' ).click();
		p.at( 13000 );
		p.scroll( 0.8 );
		assert.equal( p.window.sessionStorage.length, 0 );
		assert.equal( p.advisor.hidden, true );
	} finally { p.window.close(); }
} );

test( 'the advisor defers to visible solution cards, including on return after it opens', () => {
	const p = page( { models: true } );
	try {
		p.at( 13000 );
		p.scroll( 0.65 );
		p.dwell();
		p.exit();
		assert.equal( p.advisor.hidden, true );
		p.scroll( 0.95 );
		assert.equal( p.advisor.hidden, false );
		p.scroll( 0.65 );
		assert.equal( p.advisor.hidden, true );
		assert.equal( p.document.body.hasAttribute( 'data-lk-inquiry-covered' ), false );
		p.scroll( 0.95 );
		assert.equal( p.advisor.hidden, true );
	} finally { p.window.close(); }
} );

for ( const phone of [ true, false ] ) {
	test( ( phone ? 'phone' : 'desktop' ) + ' guide buttons keep priority until the last action leaves the dock', () => {
		const p = page( { article: true, phone } );
		try {
			const covered = () => p.document.body.hasAttribute( 'data-lk-inquiry-covered' );
			p.position( '.lk-inquiry-actions', 950 );
			assert.equal( covered(), true );
			p.position( '.linker-contact-invitation-actions', 955 );
			p.position( '.lk-inquiry-actions', 400 );
			assert.equal( covered(), true );
			p.position( '.linker-contact-invitation-actions', 400 );
			assert.equal( covered(), false );
			p.position( '.reader-actions', 950 );
			assert.equal( covered(), true );
			p.position( '.reader-actions', 400 );
			assert.equal( covered(), false );
		} finally { p.window.close(); }
	} );

	test( ( phone ? 'mobile' : 'desktop' ) + ' hides duplicate product actions throughout the viewport', () => {
		const p = page( { phone, product: true } );
		try {
			const covered = () => p.document.body.hasAttribute( 'data-lk-inquiry-covered' );
			p.position( '.lk-inquiry-actions', 950 );
			assert.equal( covered(), true );
			p.position( '.lk-inquiry-actions', 500 );
			assert.equal( covered(), true );
			p.window.dispatchEvent( new p.window.Event( 'resize' ) );
			p.position( '.pdp-price', 300 );
			assert.equal( covered(), true );
			p.position( '.lk-inquiry-actions', -100 );
			assert.equal( covered(), false );
			p.position( '.pdp-price', 950 );
			assert.equal( covered(), true );
			p.position( '.pdp-price', 500 );
			assert.equal( covered(), false );
		} finally { p.window.close(); }
	} );

	test( ( phone ? 'mobile' : 'desktop' ) + ' keeps Compare and Documents clear when the price leaves the dock', () => {
		const p = page( { phone, product: true } );
		try {
			const covered = () => p.document.body.hasAttribute( 'data-lk-inquiry-covered' );
			p.position( '.pdp-price', 950 );
			p.position( '.pdp-product-tools', 950 );
			p.position( '.pdp-price', 500 );
			assert.equal( covered(), true );
			p.position( '.pdp-product-tools', 400 );
			assert.equal( covered(), false );
		} finally { p.window.close(); }
	} );

	test( ( phone ? 'mobile' : 'desktop' ) + ' quick quote yields to catalogue actions before and after an instant search', () => {
		const p = page( { phone, catalogue: true } );
		try {
			const covered = () => p.document.body.hasAttribute( 'data-lk-inquiry-covered' );
			p.overlap( true );
			assert.equal( covered(), true );
			p.at( 13000 );
			p.exit();
			assert.equal( p.advisor.hidden, true );
			p.overlap( false );
			assert.equal( covered(), false );
			const listing = p.document.querySelector( '[data-catalog-listing]' );
			listing.replaceWith( listing.cloneNode( true ) );
			p.overlap( true );
			assert.equal( covered(), true );
			p.overlap( false );
			assert.equal( covered(), false );
			p.exit();
			assert.equal( p.advisor.hidden, phone );
		} finally { p.window.close(); }
	} );
}

test( 'a pairing document at the edge of the phone screen takes priority over the floating bar', () => {
	const p = page( { matrix: true, phone: true } );
	try {
		p.overlap( true );
		assert.ok( p.document.body.hasAttribute( 'data-lk-inquiry-covered' ) );
		p.overlap( false );
		assert.ok( ! p.document.body.hasAttribute( 'data-lk-inquiry-covered' ) );
	} finally { p.window.close(); }
} );
