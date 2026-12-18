/* Woo owns the draft. Confirm its response before a handoff or inquiry. */
( () => {
	'use strict';

	// The inquiry consumes Woo's server-side cart. Resume only when Woo returns
	// the requested quantities, including the absence of rows removed with zero.
	const inquiry = document.querySelector( '.linker-inquiry' );
	const draftSurface = document.querySelector( '.linker-inquiry, #tv-storefront-cart' );
	if ( ! draftSurface ) return;
	const draftForm = () => draftSurface.querySelector( '.woocommerce-cart-form' );
	const quantities = ( form ) => Array.from( form?.querySelectorAll( 'input.qty' ) || [] );
	const send = inquiry?.querySelector( '.linker-inquiry-form button[type="submit"]' );
	const notice = draftSurface.querySelector( '[data-inquiry-draft-pending]' );
	let continuation;
	let saveTimer;
	const changed = ( input ) => input.value !== input.defaultValue;
	const warnBeforeLeaving = ( event ) => {
		event.preventDefault();
		event.returnValue = true;
	};
	function finishEdit() {
		clearTimeout( saveTimer );
		window.removeEventListener( 'beforeunload', warnBeforeLeaving );
	}

	function queueSave() {
		finishEdit();
		const rows = quantities( draftForm() );
		if ( ! rows.some( changed ) && ! continuation ) return;
		window.addEventListener( 'beforeunload', warnBeforeLeaving );
		// Removing a line with zero still requires an explicit update or handoff.
		if ( rows.every( ( input ) => input.valueAsNumber > 0 && input.validity.valid ) ) {
			saveTimer = setTimeout( () => saveBeforeContinuing(), 600 );
		}
	}

	const initialCart = draftForm();
	if ( initialCart && typeof window.jQuery === 'function' && ! window.jQuery.isReady ) {
		let updateRequested = false;
		const holdUpdate = ( event ) => {
			// The standalone draft also has a native Proceed submission.
			// A pending handoff needs its update to wait for Woo.
			if ( ! inquiry && ( ! continuation || event.submitter?.name === 'proceed' ) ) return;
			event.preventDefault();
			event.stopPropagation();
			updateRequested = true;
		};
		initialCart.addEventListener( 'submit', holdUpdate );
		// The deferred Woo cart script binds its update handler on jQuery ready.
		document.addEventListener( 'DOMContentLoaded', () => window.jQuery( () => {
			initialCart.removeEventListener( 'submit', holdUpdate );
			const edited = quantities( initialCart ).find( changed );
			if ( edited ) {
				edited.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				if ( updateRequested ) initialCart.querySelector( '[name="update_cart"]' ).click();
			}
		} ), { once: true } );
	}
	// Reviewed transfers and pending retries must keep their original submission binding.
	const locked = inquiry?.querySelector(
		'[data-linker-retry-pending="true"], [name="linker_inquiry_receipt_only"], [name="linker_report_transfer"], [name="linker_planner_handoff_id"]'
	);
	const binding = ! locked && inquiry?.querySelector( '.linker-inquiry-form [name="linker_draft_hash"]' );
	let renderedCart = initialCart;
	function syncDraftState() {
		const form = draftForm();
		if ( binding && form !== renderedCart ) {
			// Use only the version delivered with the rows on this page, never another tab's cookie.
			const version = form?.querySelector( '[data-inquiry-draft-hash]' );
			if ( version ) binding.value = version.value;
			renderedCart = form;
		}
		const busy = Boolean( form?.classList.contains( 'processing' ) );
		form?.querySelectorAll( '[data-quantity-step][hidden]' ).forEach( ( button ) => { button.hidden = false; } );
		if ( send ) {
			send.disabled = busy;
		}
		draftSurface.querySelectorAll( '.wc-proceed-to-checkout button[name="proceed"]' ).forEach( ( link ) => {
			link.disabled = busy;
			link.setAttribute( 'aria-disabled', String( busy ) );
		} );
		if ( ! continuation ) {
			if ( ! busy && ! quantities( form ).some( changed ) ) finishEdit();
			return;
		}
		const attempt = continuation;
		if ( form === attempt.form ) {
			if ( busy ) {
				attempt.processing = true;
			} else if ( attempt.processing ) {
				// Woo unblocked the original form after a failed request.
				continuation = null;
				if ( notice ) notice.hidden = false;
			}
			return;
		}
		continuation = null;
		const rows = quantities( form );
		// Woo replaces the form. Keep typing possible without taking focus back from another control.
		if ( attempt.focused && document.activeElement === document.body ) {
			rows.find( ( input ) => input.name === attempt.focused )?.focus( { preventScroll: true } );
		}
		const saved = new Map( rows.map( ( input ) => [ input.name, Number( input.defaultValue ) ] ) );
		// The customer can still edit quantities while draft verification runs.
		const values = new Map( quantities( attempt.form ).map( ( input ) => [ input.name, input.value ] ) );
		const matches = Array.from( values ).every( ( [ name, value ] ) =>
			value !== '' && ( Number( value ) === 0 ? ! saved.has( name ) : saved.get( name ) === Number( value ) )
		);
		if ( ( form || draftSurface.querySelector( '.wc-empty-cart-message' ) ) && matches &&
			rows.every( ( input ) => values.has( input.name ) ) ) {
			finishEdit();
			attempt.resume?.();
		} else {
			for ( const input of rows ) {
				if ( values.has( input.name ) ) {
					input.value = values.get( input.name );
				}
			}
			if ( attempt.editedAgain ) {
				queueSave();
			} else {
				if ( notice ) notice.hidden = false;
				const update = form?.querySelector( '[name="update_cart"]' );
				if ( update ) update.disabled = false;
			}
		}
	}

	function saveBeforeContinuing( event, resume ) {
		const form = draftForm();
		if ( ! form ) return;
		if ( continuation || form.classList.contains( 'processing' ) ) {
			event?.preventDefault();
			// A click during autosave should continue once the existing request succeeds.
			if ( continuation && ! continuation.resume ) continuation.resume = resume;
			return;
		}
		const rows = quantities( form );
		if ( ! rows.some( changed ) ) return;
		event?.preventDefault();
		clearTimeout( saveTimer );
		for ( const input of rows ) {
			input.required = true;
			if ( ! input.validity.valid ) {
				if ( event ) input.reportValidity();
				return;
			}
		}
		// Woo records the clicked update button before routing a verified submit to AJAX.
		const update = form.querySelector( 'button[name="update_cart"], input[type="submit"][name="update_cart"]' );
		if ( ! update ) {
			if ( notice ) notice.hidden = false;
			return;
		}
		const focused = ! event && rows.find( ( input ) => input === document.activeElement )?.name;
		continuation = { form, resume, focused };
		if ( notice ) notice.hidden = true;
		update.disabled = false;
		update.click();
		syncDraftState();
	}

	if ( inquiry ) {
		document.addEventListener( 'submit', ( event ) => {
			const form = event.target;
			if ( ! event.defaultPrevented && form.matches( '.linker-inquiry-form' ) && form.checkValidity() ) {
				saveBeforeContinuing( event, () => form.requestSubmit( send ) );
			}
		}, true );
	} else {
		draftSurface.addEventListener( 'input', ( event ) => {
			if ( ! event.target.matches( '.woocommerce-cart-form input.qty' ) ) return;
			if ( continuation ) continuation.editedAgain = true;
			queueSave();
		} );
		draftSurface.addEventListener( 'submit', ( event ) => {
			if ( event.submitter?.name === 'proceed' ) finishEdit();
			else clearTimeout( saveTimer );
		}, true );
		// Woo scrolls to alerts on every update. Keep confirmations quiet and errors visible.
		const quietConfirmation = () => {
			draftSurface.querySelectorAll( '.woocommerce-message[role="alert"]' ).forEach( ( message ) => {
				message.setAttribute( 'role', 'status' );
			} );
		};
		quietConfirmation();
		if ( window.jQuery?.fn ) {
			window.jQuery( document.body ).on( 'updated_wc_div', quietConfirmation );
		}
	}
	window.addEventListener( 'pageshow', ( event ) => {
		if ( event.persisted ) syncDraftState();
	} );
	new MutationObserver( syncDraftState ).observe( draftSurface, {
		childList: true,
		subtree: true,
		attributes: true,
		attributeFilter: [ 'class' ],
	} );
	draftSurface.addEventListener( 'linker:protection', ( event ) => {
		if ( continuation?.form.contains( event.target ) && [ 'failed', 'expired' ].includes( event.detail.state ) ) {
			continuation = null;
		}
	} );
	const removeSelector = '.woocommerce-cart-form .product-remove > a[href]';
	const removeKey = ( link ) => new URL( link.href ).searchParams.get( 'remove_item' );
	draftSurface.addEventListener( 'click', ( event ) => {
		const step = event.target.closest?.( 'button[data-quantity-step]' );
		if ( step ) {
			const input = step.closest( '.linker-inquiry-stepper' )?.querySelector( 'input.qty' );
			if ( ! input ) return;
			if ( step.dataset.quantityStep === '1' ) input.stepUp();
			else input.stepDown();
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			return;
		}
		const remove = event.target.closest?.( removeSelector );
		if ( ! remove || event.defaultPrevented ) return;
		const key = removeKey( remove );
		if ( ! key ) return;
		// Woo replaces the entire form on removal. Save edits first, then use
		// the new link for the same cart key so Woo still owns remove and undo.
		saveBeforeContinuing( event, () => {
			Array.from( draftSurface.querySelectorAll( removeSelector ) )
				.find( ( link ) => removeKey( link ) === key )?.click();
		} );
		// Woo's delegated click handler would issue a GET even with preventDefault.
		if ( event.defaultPrevented ) event.stopPropagation();
	} );
	// Continue only the unsent note through the account form. Never send guest contact or consent.
	function resumeInquiry( link ) {
		const fields = inquiry.querySelector( '.linker-inquiry-form' )?.elements;
		const message = fields?.namedItem( 'message' )?.value;
		const nonce = fields?.namedItem( 'linker_inquiry_nonce' )?.value;
		if ( ! message || ! nonce ) {
			window.location.assign( link.href );
			return;
		}
		const post = document.createElement( 'form' );
		post.method = 'post';
		post.action = link.href;
		for ( const [ name, value ] of Object.entries( { linker_resume_message: message, linker_resume_nonce: nonce } ) ) {
			const field = document.createElement( 'input' );
			field.type = 'hidden';
			field.name = name;
			field.value = value;
			post.append( field );
		}
		document.body.append( post );
		post.submit();
		post.remove();
	}
	// Confirm quantity edits before leaving the shared draft.
	const draftSelector = [
		'a[data-linker-language-choice]',
		'a[data-linker-draft-configure]',
		'.linker-price-login',
		'.footer-account-entries > a',
		'.linker-inquiry-guest > a',
		'.linker-create-account',
		'#tv-header-v2 .tv-b2b-acct-link:not(.is-out)',
		'#tv-header-v2 .tv-b2b-mobile-portal-link',
		'#tv-header-v2 .tv-header-cart-link',
	].join( ', ' );
	document.addEventListener( 'click', ( event ) => {
		if ( event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey ) {
			return;
		}
		const link = event.target.closest?.( 'a[href]' );
		if ( ! link || link.hasAttribute( 'download' ) ||
			( link.target && link.target !== '_self' ) || link.origin !== window.location.origin ) {
			return;
		}
		if ( link.matches( '.is-out, [href*="customer-logout"]' ) ) {
			finishEdit();
			return;
		}
		if ( inquiry && link.matches( '.linker-inquiry-guest a' ) && new URL( link.href ).searchParams.has( 'redirect_to' ) ) {
			saveBeforeContinuing( event, () => resumeInquiry( link ) );
			if ( ! event.defaultPrevented ) {
				event.preventDefault();
				resumeInquiry( link );
			}
		} else if ( inquiry && link.matches( '[data-inquiry-edit], a[lang], a[hreflang]' ) ) {
			// Replay the click so the account script can retain the unsent inquiry.
			saveBeforeContinuing( event, () => ( link.isConnected ? link : inquiry.querySelector( '[data-inquiry-edit]' ) )?.click() );
		} else if ( link.matches( draftSelector ) || ( ! inquiry && link.pathname !== location.pathname &&
			! link.matches( '.remove, .restore-item, [href*="add-to-cart="]' ) ) ) {
			saveBeforeContinuing( event, () => window.location.assign( link.href ) );
		}
	} );
	syncDraftState();
} )();
