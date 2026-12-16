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

		function covered() {
			return body.classList.contains( 'product-filter-open' ) || Boolean( body.querySelector( popup ) ) ||
				Array.from( body.querySelectorAll( notice ) ).some( visible );
		}

		function browsingModels() {
			if ( ! models ) return false;
			const bounds = models.getBoundingClientRect();
			return bounds.top < window.innerHeight && bounds.bottom > 0;
		}

		let priceInBar = false;
		function syncCoverage() {
			const blocked = priceInBar || covered();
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
			const price = body.querySelector( '#tv-storefront-pdp .pdp-purchase .pdp-price' );
			let observer;
			function measure() {
				const { height, top, bottom } = bar.getBoundingClientRect();
				if ( height ) body.style.setProperty( '--lk-mobile-action-h', height + 'px' );
				if ( ! price ) return;
				observer?.disconnect();
				if ( ! phone.matches || ! height ) {
					priceInBar = false;
					syncCoverage();
					return;
				}

				// Watch only the strip occupied by the three actions, including
				// when images or fonts move the price without a scroll.
				observer = new IntersectionObserver( ( entries ) => {
					priceInBar = entries.at( -1 ).isIntersecting;
					syncCoverage();
				}, {
					rootMargin: `${ -Math.floor( top ) }px 0px ${ Math.ceil( bottom ) - window.innerHeight }px 0px`,
				} );
				observer.observe( price );
			}
			new ResizeObserver( measure ).observe( bar );
			if ( price ) window.addEventListener( 'resize', measure, { passive: true } );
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
