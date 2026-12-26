/** Catalogue model selection. The server owns the eligible buttons and each article's URLs. */
( function ( window, document ) {
	'use strict';

	const families = new WeakMap();

	function busy( card, pending ) {
		if ( pending ) card.setAttribute( 'aria-busy', 'true' );
		else card.removeAttribute( 'aria-busy' );
		// Keep model choices active, but prevent actions for the previous SKU.
		card.querySelectorAll( 'a, [data-compare-product]' ).forEach( function ( action ) {
			action.toggleAttribute( 'inert', pending );
		} );
	}

	function setText( node, value ) {
		if ( node ) {
			node.textContent = value === null || value === undefined ? '' : String( value );
		}
	}

	function setHref( node, value ) {
		if ( node && value ) {
			node.setAttribute( 'href', String( value ) );
		}
	}

	function select( card, member ) {
		if ( ! card || ! member ) {
			return;
		}
		card.setAttribute( 'data-product-id', String( member.id ) );
		card.setAttribute( 'data-sku', String( member.sku || '' ) );

		var image = card.querySelector( '[data-card-image]' );
		if ( image && member.image ) {
			image.setAttribute( 'width', String( member.imageWidth ) );
			image.setAttribute( 'height', String( member.imageHeight ) );
			if ( member.imageSrcset ) {
				image.setAttribute( 'srcset', member.imageSrcset );
			} else {
				image.removeAttribute( 'srcset' );
			}
			image.setAttribute( 'src', String( member.image ) );
			if ( member.name ) {
				image.setAttribute( 'alt', String( member.name ) );
			}
		}
		setHref( card.querySelector( '[data-card-media-link]' ), member.url );

		var title = card.querySelector( '[data-card-title]' );
		setText( title, member.name );
		setHref( title, member.url );
		setText( card.querySelector( '[data-card-sku]' ), member.sku );
		setText( card.querySelector( '[data-card-selection]' ), member.selection );
		setHref( card.querySelector( '[data-card-view]' ), member.url );
		var create = card.querySelector( '.sf-card-actions .linker-create-account' );
		if ( create && member.url ) {
			var registration = new URL( create.href );
			registration.searchParams.set( 'redirect_to', member.url );
			create.href = registration.href;
		}
		setText( card.querySelector( '[data-card-availability]' ), member.availability );
		var draft = card.querySelector( '[data-card-atc]' );
		if ( draft ) {
			draft.hidden = ! member.addToCartUrl;
			if ( draft.hidden ) {
				draft.removeAttribute( 'href' );
			} else {
				setHref( draft, member.addToCartUrl );
			}
		}
		var quote = card.querySelector( '[data-linker-direct-inquiry]' );
		if ( quote ) {
			quote.dataset.linkerDirectInquiry = JSON.stringify( {
				surface: 'product-card', product_id: member.id, sku: member.sku,
				title: member.quoteTitle, thumb_url: member.image, url: member.url
			} );
			setHref( quote, member.quoteUrl );
		}
		setHref( card.querySelector( '.lk-wa-icon' ), member.whatsappUrl );

		var price = card.querySelector( '[data-card-price]' );
		if ( price && member.priceHtml ) {
			price.innerHTML = member.priceHtml;
		}
		var facts = card.querySelector( '[data-card-facts]' );
		if ( facts && member.factsHtml ) {
			facts.innerHTML = member.factsHtml;
		}

		var checkbox = card.querySelector( '[data-compare-product]' );
		if ( checkbox ) {
			checkbox.setAttribute( 'data-compare-product', String( member.compareId || member.id ) );
			checkbox.setAttribute( 'aria-label', String( member.compareLabel || checkbox.getAttribute( 'aria-label' ) || '' ) );
			if ( typeof window.linkerComparePaint === 'function' ) {
				window.linkerComparePaint();
			}
		}
	}

	function applySelection( card, link, rows ) {
		const member = rows.find( row => String( row.id ) === link.dataset.linkerSelectProduct );
		if ( ! member ) {
			// The detail page has its own purchase controls, even if the series API is unavailable.
			if ( link.dataset.linkerModelUrl ) window.location.assign( link.dataset.linkerModelUrl );
			return;
		}
		select( card, member );
		card.querySelectorAll( '[data-linker-select-product]' ).forEach( function ( other ) {
			if ( other === link ) {
				other.setAttribute( 'aria-current', 'true' );
			} else {
				other.removeAttribute( 'aria-current' );
			}
		} );
		var drawer = link.closest( '.sf-card-pills-drawer' );
		if ( drawer ) {
			var more = drawer.parentElement;
			var lastVisible = more.previousElementSibling;
			var ids = rows.map( function ( row ) { return String( row.id ); } );
			var position = ids.indexOf( lastVisible.dataset.linkerSelectProduct );
			var next = Array.from( drawer.children ).find( function ( pill ) {
				return ids.indexOf( pill.dataset.linkerSelectProduct ) > position;
			} );
			drawer.insertBefore( lastVisible, next || null );
			more.before( link );
			link.focus( { preventScroll: true } );
		}
		card.querySelectorAll( '.card-product-picker, .sf-card-pills-more' ).forEach( function ( picker ) {
			picker.open = false;
		} );
	}

	document.addEventListener( 'click', function ( event ) {
		if ( event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) return;
		var link = event.target.closest?.( '[data-linker-select-product]' );
		var card = link?.closest( '[data-linker-family-card]' );
		if ( ! card ) return;
		const url = card.dataset.linkerFamilyUrl;
		if ( ! url ) return;
		event.preventDefault();
		const family = families.get( card );
		if ( family ) {
			if ( family.rows ) applySelection( card, link, family.rows );
			else family.choice = link;
			return;
		}
		const current = { choice: link };
		families.set( card, current );
		busy( card, true );
		window.fetch( url, { credentials: 'same-origin' } )
			.then( response => response.ok ? response.json() : [] )
			.catch( () => [] )
			.then( function ( data ) {
				const rows = Array.isArray( data ) ? data : [];
				if ( rows.length ) current.rows = rows;
				else families.delete( card );
				busy( card, false );
				if ( card.isConnected ) applySelection( card, current.choice, rows );
			} );
	} );
} )( window, document );
