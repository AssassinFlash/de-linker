/** Execute the actual bootstrap while its external app is unavailable. */
import { JSDOM } from 'jsdom';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
const code = readFileSync( process.argv[ 2 ], 'utf8' );
async function scenario( width, workspace, recover = false ) {
	const dom = new JSDOM(
		'<body style="overflow:clip"><main id="background"><button id="opener" data-linker-genie-open>Open Genie</button><textarea id="source">Original source question</textarea></main><div><div data-linker-genie-mount hidden role="region" aria-label="Prior label" aria-modal="false"><div><a href="/account">Account</a></div></div></div><script data-linker-genie-loader></script></body>',
		{
			runScripts: 'outside-only',
			pretendToBeVisual: true,
			url: 'https://fixture.test/',
		}
	);
	const win = dom.window,
		doc = win.document,
		panel = doc.querySelector( '[data-linker-genie-mount]' ),
		opener = doc.getElementById( 'opener' );
	Object.defineProperty( win, 'innerWidth', { value: width } );
	win.HTMLElement.prototype.getClientRects = function () {
		return this.closest( '[hidden]' ) ? [] : [ { width: 44, height: 44 } ];
	};
	doc.querySelector( '[data-linker-genie-loader]' ).setAttribute(
		'data-linker-genie-boot-payload',
		JSON.stringify( {
			src: 'genie.js?ver=abc123',
			deps: [],
			translations: [],
			error: 'Genie could not load.',
			retry: 'Try again',
			title: "Genie - Linker's AI assistant",
			close: 'Close',
			open: workspace,
		} )
	);
	const scripts = [];
	const append = doc.body.appendChild.bind( doc.body );
	doc.body.appendChild = function ( node ) {
		if ( node.tagName === 'SCRIPT' ) {
			scripts.push( node );
			return node;
		}
		return append( node );
	};
	const delivered = [];
	win.addEventListener( 'linker-genie-open', ( event ) =>
		delivered.push( event.detail )
	);
	win.eval( code );
	if ( ! workspace ) {
		opener.focus();
		win.dispatchEvent(
			new win.CustomEvent( 'linker-genie-ask', {
				detail: { message: 'Original pending legacy question', opener },
			} )
		);
		win.dispatchEvent(
			new win.CustomEvent( 'linker-genie-ask', {
				detail: { entry: { id: 'entry-a' }, opener },
			} )
		);
	}
	if ( doc.readyState === 'loading' ) {
		assert.equal( scripts.length, 0 );
		await new Promise( ( resolve ) =>
			doc.addEventListener( 'DOMContentLoaded', resolve, { once: true } )
		);
	}
	await new Promise( ( resolve ) => setImmediate( resolve ) );
	scripts.at( -1 ).dispatchEvent( new win.Event( 'error' ) );
	await new Promise( ( resolve ) => setImmediate( resolve ) );
	assert.equal(
		scripts.length,
		2,
		'one interrupted application transfer must retry'
	);
	assert.equal( scripts[ 1 ].src, scripts[ 0 ].src );
	assert.equal( delivered.length, 0 );
	assert.equal( doc.querySelector( '[data-linker-genie-load-error]' ), null );
	if ( recover ) {
		win.dispatchEvent( new win.CustomEvent( 'linker-genie-ready' ) );
		scripts[ 1 ].dispatchEvent( new win.Event( 'load' ) );
		await new Promise( ( resolve ) => setImmediate( resolve ) );
		assert.equal( scripts.length, 2 );
		assert.equal(
			doc.querySelector( '[data-linker-genie-load-error]' ),
			null
		);
		assert.equal( panel.hidden, false );
		assert.deepEqual(
			delivered.map( ( item ) => item.entry?.id ?? item.message ),
			workspace
				? [ '' ]
				: [ 'entry-a', 'Original pending legacy question' ]
		);
		dom.window.close();
		return;
	}
	scripts[ 1 ].dispatchEvent( new win.Event( 'error' ) );
	await new Promise( ( resolve ) => setImmediate( resolve ) );
	assert.equal( scripts.length, 2, 'exhaustion waits for manual retry' );
	await new Promise( ( resolve ) => win.requestAnimationFrame( resolve ) );
	const failure = doc.querySelector( '[data-linker-genie-load-error]' );
	assert( failure );
	assert.equal(
		failure.querySelector( '.linker-genie-load-error__actions button' )
			.className,
		'linker-genie-app__prompt'
	);
	if ( workspace ) {
		assert.equal(
			failure.querySelector( '.linker-genie-load-error__header button' ),
			null
		);
		doc.dispatchEvent(
			new win.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } )
		);
		assert.equal( panel.hidden, false );
		assert.equal( doc.body.style.overflow, 'clip' );
		assert.equal( panel.getAttribute( 'role' ), 'region' );
	} else {
		assert.equal( panel.getAttribute( 'role' ), 'dialog' );
		assert.equal(
			panel.getAttribute( 'aria-modal' ),
			width <= 860 ? 'true' : null
		);
		assert.equal(
			Boolean( doc.getElementById( 'background' ).inert ),
			width <= 860
		);
		const retry = failure.querySelector(
			'.linker-genie-load-error__actions button'
		);
		assert.equal( doc.activeElement, retry );
		if ( width <= 860 ) {
			doc.dispatchEvent(
				new win.KeyboardEvent( 'keydown', {
					key: 'Tab',
					bubbles: true,
					cancelable: true,
				} )
			);
			assert.equal( doc.activeElement, panel.querySelector( 'a' ) );
		}
		retry.click();
		assert.equal( panel.getAttribute( 'role' ), 'region' );
		assert.equal( doc.body.style.overflow, 'clip' );
		await new Promise( ( resolve ) => setImmediate( resolve ) );
		scripts.at( -1 ).dispatchEvent( new win.Event( 'error' ) );
		await new Promise( ( resolve ) => setImmediate( resolve ) );
		await new Promise( ( resolve ) =>
			win.requestAnimationFrame( resolve )
		);
		assert.equal( scripts.length, 3, 'manual retry gets one new transfer' );
		assert.ok( doc.querySelector( '[data-linker-genie-load-error]' ) );
		doc.dispatchEvent(
			new win.KeyboardEvent( 'keydown', {
				key: 'Escape',
				bubbles: true,
				cancelable: true,
			} )
		);
		assert.equal( panel.hidden, true );
		assert.equal( doc.activeElement, opener );
		assert.equal( panel.getAttribute( 'role' ), 'region' );
		assert.equal( panel.getAttribute( 'aria-label' ), 'Prior label' );
		assert.equal( panel.getAttribute( 'aria-modal' ), 'false' );
		assert.equal( doc.body.style.overflow, 'clip' );
		assert.equal(
			Boolean( doc.getElementById( 'background' ).inert ),
			false
		);
		assert.equal(
			doc.getElementById( 'source' ).value,
			'Original source question'
		);
		win.dispatchEvent( new win.CustomEvent( 'linker-genie-ready' ) );
		assert.equal( panel.hidden, true );
		assert.equal( delivered.length, 0 );
		opener.click();
		assert.equal( delivered.length, 1 );
		assert.equal( delivered[ 0 ].message, '' );
		assert.equal( delivered[ 0 ].opener, opener );
		win.dispatchEvent(
			new win.CustomEvent( 'linker-genie-ask', {
				detail: { entry: { id: 'entry-b' }, opener },
			} )
		);
		assert.deepEqual(
			delivered
				.filter( ( item ) => item.entry )
				.map( ( item ) => item.entry.id ),
			[ 'entry-b' ]
		);
		assert( delivered.every( ( item ) => item.opener === opener ) );
	}
	dom.window.close();
	return { width, workspace, ok: true };
}
// The closed launcher yields to actions, matrix cards and account totals.
for ( const [ region, action ] of [
	[ 'tv-blog-search-v1', '.journal-card a' ],
	[ 'tv-storefront-cart', 'button' ],
	[ 'order', '.linker-account-detail .amount' ],
	[ 'account', '.linker-account-status' ],
	[ 'lookup', '.linker-account-panel-heading' ],
	[ 'lookup', 'label' ],
	[ 'lookup', 'input' ],
	[ 'lookup', 'button' ],
	[ 'inquiries', '.linker-account-row' ],
	[ 'recovery', '#linker-recover-inquiry' ],
	[ 'footer', '#tv-footer-v2' ],
	[ 'footer-only', '#tv-footer-v2' ],
	[ 'no-results', '.linker-account-empty-inquiries p' ],
	[ 'saved', '.linker-account-products' ],
	[ 'saved', '.linker-account-solution' ],
	[ 'linker-compare', '.lk-cmp-panel-intro' ],
	[ 'linker-compare', '.linker-compare-picker' ],
	[ 'linker-compare', '.linker-compare-scroll' ],
	[ 'receipt', '.woocommerce-customer-details address' ],
	[ 'receipt', '.linker-unpriced-note' ],
	[ 'receipt', '.woocommerce-order-details tbody tr' ],
	[ 'receipt', '.woocommerce-order-details tfoot tr' ],
	[ 'receipt', '.linker-inquiry-success' ],
	[ 'receipt', '.linker-receipt-action' ],
	[ 'contact', '.linker-contact-receipt' ],
	[ 'channels', '.linker-contact-rail-card' ],
	[ 'linker-compatibility-matrix', '.lk-matrix-brand-card' ],
] ) {
	const dom = new JSDOM(
		`<body class="woocommerce-account"><main id="${ region }" class="woocommerce">
		<section class="lk-matrix-brand-card"><button>Choose</button></section>
		<div class="linker-account-detail"><span class="amount">€1,999.20</span></div>
		<section class="linker-account-status">Under review</section>
		<div class="linker-account-row"><span class="linker-account-row-date">14 November 2026</span></div>
		<section id="linker-recover-inquiry"><h3>Guest inquiry</h3><p>Open the link in your inquiry confirmation.</p></section>
		<ul><li class="linker-account-empty linker-account-empty-inquiries"><p>No matching inquiries.</p></li></ul>
		<div class="woocommerce-customer-details"><address>Customer email</address></div>
		<article class="linker-account-solution">Review before adding</article>
		<ul class="linker-account-products"><li>8 × SAJ</li></ul></main>
		<div class="linker-genie"><button class="linker-genie-open" aria-expanded="false">Ask</button></div>
		<script data-linker-genie-loader>{}</script>`,
		{ runScripts: 'outside-only', pretendToBeVisual: true }
	);
	const win = dom.window;
	const doc = win.document;
	if ( region === 'tv-blog-search-v1' ) {
		doc.body.className = 'search';
		const results = doc.querySelector( 'main' );
		results.className = 'linker-journal';
		results.innerHTML =
			'<article class="journal-card"><a href="/product/inverter/">10 kW inverter</a></article>';
	}
	if ( region === 'footer' || region === 'footer-only' ) {
		doc.body.insertAdjacentHTML(
			'beforeend',
			'<footer id="tv-footer-v2"><nav>Contact</nav><div class="tv-footer-bar">Privacy and support</div></footer>'
		);
		if ( region === 'footer-only' ) {
			doc.querySelector( 'main' ).remove();
		}
	}
	if ( region === 'receipt' ) {
		doc.body.className = 'woocommerce-order-received';
		const receipt = doc.querySelector( 'main' );
		receipt.className = 'woocommerce-order';
		receipt.insertAdjacentHTML(
			'afterbegin',
			`<section class="linker-inquiry-success">
				<div class="linker-receipt-next">Check your email</div>
				<a class="linker-receipt-action" href="/register/">Create account</a>
			</section>
			<section class="woocommerce-order-details">
				<table class="woocommerce-table--order-details">
					<tbody><tr><td>GoodWe × 3</td><td>Price after sign-in</td></tr></tbody>
					<tfoot><tr><th>Note</th><td>Confirm lead time</td></tr></tfoot>
				</table>
				<p class="linker-unpriced-note">See quotation for pricing.</p>
			</section>`
		);
	}
	if ( region === 'lookup' ) {
		doc.querySelector( 'main' ).innerHTML =
			`<section class="linker-account-lookup">
			<header class="linker-account-panel-heading"><h2>Anfrage finden</h2></header>
			<form role="search">
				<label for="number">Anfrage- oder Angebotsnummer</label>
				<input id="number" type="search"><button>Suchen</button>
			</form>
		</section>`;
		// Keep the list wrapper in view as the search fields scroll clear.
		doc.querySelector( '.linker-account-lookup' ).getBoundingClientRect =
			() => new win.DOMRect( 16, 0, 358, 1100 );
	}
	if ( region === 'linker-compare' ) {
		doc.body.className = '';
		const compare = doc.querySelector( 'main' );
		compare.className = 'linker-compare';
		compare.innerHTML = `<div class="linker-compare-picker">Search by model</div>
			<header class="lk-cmp-panel-intro">Compare two inverters</header>
			<div class="linker-compare-scroll">Item number</div>`;
	}
	if ( region === 'contact' || region === 'channels' ) {
		doc.body.className = '';
		const card = doc.querySelector( 'main' );
		card.className = 'linker-contact-card';
		card.innerHTML = `
			<div class="linker-contact-receipt">Inquiry received</div>
			<aside class="linker-contact-rail">
				<div class="linker-contact-rail-card"><a href="tel:123">Call us</a></div>
			</aside>`;
	}
	const dock = doc.querySelector( '.linker-genie' );
	dock.firstElementChild.getBoundingClientRect = () =>
		new win.DOMRect( 268, 690, 100, 44 );
	let top = 710;
	doc.querySelector( action ).getBoundingClientRect = () =>
		new win.DOMRect( 20, top, 350, 72 );
	win.eval( code );
	await new Promise( ( resolve ) => win.requestAnimationFrame( resolve ) );
	assert.equal( dock.hasAttribute( 'data-genie-overlap' ), true, action );
	top = 400;
	win.dispatchEvent( new win.Event( 'scroll' ) );
	await new Promise( ( resolve ) => win.requestAnimationFrame( resolve ) );
	assert.equal( dock.hasAttribute( 'data-genie-overlap' ), false, action );
	dom.window.close();
}
// The library replaces its search results and opens answers without scrolling.
{
	const dom = new JSDOM(
		`<main id="linker-faq-page"><div data-library-results>
			<div data-library-item><a href="/file.pdf"><span>Certificate</span></a></div>
		</div></main>
		<div class="linker-genie"><button class="linker-genie-open" aria-expanded="false">Ask</button></div>
		<script data-linker-genie-loader>{}</script>`,
		{ runScripts: 'outside-only', pretendToBeVisual: true }
	);
	const win = dom.window;
	const doc = win.document;
	const results = doc.querySelector( '[data-library-results]' );
	const dock = doc.querySelector( '.linker-genie' );
	const button = dock.firstElementChild;
	button.getBoundingClientRect = () => new win.DOMRect( 268, 690, 100, 44 );
	let probes = 0;
	doc.elementsFromPoint = ( x, y ) => {
		probes++;
		// A link ending just above the left corner still needs breathing room.
		const hit =
			x < 280 &&
			y < 690 &&
			y > 680 &&
			results.querySelector( 'span, details[open] p' );
		return hit ? [ button, hit, results ] : [ button, results ];
	};
	const check = async ( expected ) => {
		await new Promise( ( resolve ) =>
			win.requestAnimationFrame( resolve )
		);
		assert.equal( dock.hasAttribute( 'data-genie-overlap' ), expected );
		assert( probes > 0 && probes <= 9 );
		probes = 0;
	};
	win.eval( code );
	await check( true );
	results.innerHTML = '<div>Nothing here</div>';
	await check( false );
	results.innerHTML =
		'<details data-library-item><summary><span>Question</span></summary></details>';
	await check( true );
	// With the summary above the launcher only the expanded answer overlaps.
	results.innerHTML =
		'<details data-library-item><summary>Question</summary><p>Answer</p></details>';
	await check( false );
	results.firstElementChild.open = true;
	await check( true );
	results.firstElementChild.open = false;
	await check( false );
	results.innerHTML =
		'<nav class="linker-library-pager"><button><span>Next</span></button></nav>';
	await check( true );
	results.replaceChildren();
	await check( false );
	dom.window.close();
}
const results = [];
for ( const width of [ 1440, 390 ] ) {
	for ( const workspace of [ false, true ] ) {
		await scenario( width, workspace, true );
		results.push( await scenario( width, workspace ) );
	}
}
process.stdout.write( JSON.stringify( results ) );
