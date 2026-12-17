( function () {
	'use strict';

	function mount() {
		const template = document.getElementById( 'lk-floating-cta-template' );
		if ( ! template ) return;
		template.replaceWith( template.content.cloneNode( true ) );

		const body = document.body;
		const advisor = body.querySelector( '.lk-proactive-advisor' );
		const models = body.querySelector( '.lk-solution-products' );
		const bar = body.querySelector( '.pdp-mobile-action, .lk-mobile-cta-bar' );
		const phone = matchMedia( '(max-width: 860px)' );
		const popup = 'dialog[open], .cky-modal-open, .linker-genie-hero--open, #tv-header-v2 .tv-mobile-navigation[open], .linker-genie-open[aria-expanded="true"]';
		const notice = '.cky-consent-container:not(.cky-hide), .linker-genie-peek:not([hidden])';

		function visible( element ) {
			return element.getBoundingClientRect().height > 0 && getComputedStyle( element ).visibility === 'visible';
		}

		const overlaps = new Set();
		function covered() {
			return overlaps.size > 0 || body.classList.contains( 'product-filter-open' ) || Boolean( body.querySelector( popup ) ) ||
				Array.from( body.querySelectorAll( notice ) ).some( visible );
		}

		function browsingModels() {
			if ( ! models ) return false;
			const bounds = models.getBoundingClientRect();
			return bounds.top < window.innerHeight && bounds.bottom > 0;
		}

		function syncCoverage() {
			const blocked = covered();
			body.toggleAttribute( 'data-lk-inquiry-covered', blocked );
			if ( ! advisor.hidden && ( blocked || phone.matches || browsingModels() ) ) advisor.hidden = true;
		}

		syncCoverage();
		new MutationObserver( syncCoverage ).observe( body, {
			subtree: true,
			childList: true,
			attributes: true,
			attributeFilter: [ 'class', 'style', 'hidden', 'open', 'aria-expanded', 'data-genie-hero-away', 'data-in-view' ],
		} );
		window.addEventListener( 'resize', syncCoverage, { passive: true } );

		if ( bar ) {
			function trackCoverage( entries ) {
				for ( const entry of entries ) {
					if ( entry.isIntersecting ) overlaps.add( entry.target );
					else overlaps.delete( entry.target );
				}
				syncCoverage();
			}

			// Only the current product's actions duplicate the dock across the viewport.
			const primary = body.querySelector( '#tv-storefront-pdp .pdp-buy-inner > .lk-inquiry-actions' );
			if ( primary ) new IntersectionObserver( trackCoverage ).observe( primary );
			const targets = Array.from( body.querySelectorAll(
				'#tv-storefront-pdp .pdp-purchase :is(.pdp-price, .pdp-product-tools, .lk-inquiry-actions), #linker-products .product-results,' +
				' #linker-compatibility-matrix :is(.lk-matrix-filters, .lk-matrix-series, .lk-matrix-handoff),' +
				' #tv-blog-single-v1 .lk-blog-equipment .lk-inquiry-actions,' +
				' #tv-blog-single-v1 :is(.linker-contact-invitation-actions, .reader-actions)'
			) ).filter( ( target ) => target !== primary );
			const dock = targets.length ? body.querySelector( '.lk-glass-dock' ) : null;
			let observer;
			function measure() {
				const row = ( phone.matches ? bar : dock )?.getBoundingClientRect();
				if ( phone.matches && row.height ) body.style.setProperty( '--lk-mobile-action-h', row.height + 'px' );
				if ( ! targets.length ) return;
				observer?.disconnect();
				targets.forEach( ( target ) => overlaps.delete( target ) );
				if ( ! row?.height ) {
					syncCoverage();
					return;
				}

				// The phone controls share a row with Genie. On desktop only
				// the centered dock competes with the product's own actions.
				const margins = [
					-row.top,
					phone.matches ? 0 : row.right - document.documentElement.clientWidth,
					row.bottom - window.innerHeight,
					phone.matches ? 0 : -row.left,
				];
				observer = new IntersectionObserver( trackCoverage, {
					rootMargin: margins.map( ( margin ) => Math.ceil( margin ) + 'px' ).join( ' ' ),
				} );
				targets.forEach( ( target ) => observer.observe( target ) );
			}
			const resize = new ResizeObserver( measure );
			resize.observe( bar );
			if ( dock ) resize.observe( dock );
			if ( targets.length ) window.addEventListener( 'resize', measure, { passive: true } );
		}

		const key = 'lk_proactive_inquiry_seen';
		let seen = false;
		try {
			seen = window.linkerFunctionalConsent?.() && window.sessionStorage.getItem( key ) === '1';
		} catch { /* Keep the page-local limit. */ }
		function markSeen() {
			seen = true;
			if ( ! window.linkerFunctionalConsent?.() ) return;
			try { window.sessionStorage.setItem( key, '1' ); } catch { /* Page-local only. */ }
		}
		document.addEventListener( 'click', ( event ) => {
			if ( event.target.closest( '[data-inq-advisor-close], [data-linker-direct-inquiry], .linker-whatsapp, .tv-header-whatsapp, [data-inq-wa-launch]' ) ) {
				advisor.hidden = true;
				markSeen();
				if ( event.target.closest( '[data-inq-advisor-close]' ) ) {
					body.querySelector( '.lk-glass-dock .lk-quote-pill' )?.focus( { preventScroll: true } );
				}
			}
		} );

		const commercial = '#tv-storefront-pdp, #linker-products, #tv-solution-v1, #tv-rs-page-v1, #tv-cs-page-v1, #tv-utility-page-v1, #tv-solutions-developers-v1, #installer-journal, #linker-compatibility-matrix, #linker-compliance-hub';
		if ( ! document.querySelector( commercial ) ) return;
		function show() {
			if ( seen || phone.matches || browsingModels() || covered() || document.activeElement?.matches( 'input, textarea, select, [contenteditable="true"]' ) ) return;
			markSeen();
			advisor.hidden = false;
		}
		function afterScroll() {
			if ( ! advisor.hidden && browsingModels() ) advisor.hidden = true;
			if ( seen || phone.matches || performance.now() < 12000 ) return;
			const travel = document.documentElement.scrollHeight - window.innerHeight;
			if ( travel > 0 && window.scrollY >= travel * 0.55 ) show();
		}
		window.addEventListener( 'scroll', afterScroll, { passive: true } );
		window.setTimeout( afterScroll, Math.max( 0, 12000 - performance.now() ) );
		document.addEventListener( 'mouseout', ( event ) => {
			if ( event.relatedTarget === null && event.clientY <= 8 && performance.now() >= 6000 ) show();
		} );
	}

	if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', mount, { once: true } );
	else mount();
} )();
