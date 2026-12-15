/**
 * The catalogue family cards' model picker (docs/acceptance/2026-10-11/16/
 * working/replica-r4/EVIDENCE.md §6-2: the live shop lists one card per
 * family, the card's picker switches the article it shows).
 *
 * Everything is read from the markup the family grid printed: the card's
 * `data-linker-products` payload holds each member article's values, the
 * picker's links carry the member ids, and the card's own data attributes
 * and elements ([data-card-title], [data-card-sku], [data-card-selection],
 * the media link and image, price, availability) are the fields a switch
 * updates — the same contract the live page's catalogue script reads.
 */
( function ( window, document ) {
	'use strict';

	function memberRows( card ) {
		if ( Array.isArray( card._linkerFamilyRows ) ) {
			return card._linkerFamilyRows;
		}
		var node = card.querySelector( '[data-linker-products]' );
		if ( ! node ) {
			return [];
		}
		try {
			var rows = JSON.parse( node.textContent || '[]' );
			return Array.isArray( rows ) ? rows : [];
		} catch ( error ) {
			return [];
		}
	}

	function memberById( rows, id ) {
		for ( var i = 0; i < rows.length; i += 1 ) {
			if ( String( rows[ i ].id ) === String( id ) ) {
				return rows[ i ];
			}
		}
		return null;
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
		var member = memberById( rows, link.getAttribute( 'data-linker-select-product' ) );
		if ( ! member ) {
			return false;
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
		return true;
	}

	document.addEventListener( 'click', function ( event ) {
		if ( event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) return;
		var link = event.target.closest?.( '[data-linker-select-product]' );
		var card = link?.closest( '[data-linker-family-card]' );
		if ( ! card ) return;
		var id = link.getAttribute( 'data-linker-select-product' );
		var rows = memberRows( card );
		if ( rows.length ) {
			if ( ! memberById( rows, id ) ) return;
			event.preventDefault();
			applySelection( card, link, rows );
			return;
		}
		var url = card.getAttribute( 'data-linker-family-url' );
		if ( ! url ) return;
		event.preventDefault();
		if ( ! card._linkerFamilyPending ) {
			card._linkerFamilyPending = window.fetch( url, { credentials: 'same-origin' } )
				.then( function ( response ) {
					if ( ! response.ok ) {
						throw new Error( 'Family rows request failed.' );
					}
					return response.json();
				} )
				.then( function ( data ) {
					var list = Array.isArray( data ) ? data : [];
					card._linkerFamilyRows = list;
					card._linkerFamilyPending = null;
					return list;
				} )
				.catch( function () {
					card._linkerFamilyPending = null;
					return [];
				} );
		}
		card._linkerFamilyPending.then( function ( list ) {
			if ( ! Array.isArray( list ) || ! memberById( list, id ) ) {
				return;
			}
			var safeId = String( id ).replace( /["\\]/g, '\\$&' );
			var current = card.querySelector( '[data-linker-select-product="' + safeId + '"]' );
			if ( current ) {
				applySelection( card, current, list );
			}
		} );
	} );
} )( window, document );
