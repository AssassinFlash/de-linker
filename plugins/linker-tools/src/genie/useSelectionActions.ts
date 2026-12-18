import { useState } from 'react';
import type { GenieConfig } from './config';
import { post, siteLink, type Session } from './transport';

export interface SavedList {
	id: number;
	url: string;
}

/**
 * Card actions send only a reference. The server reads the committed selection.
 *
 * @param config Storefront URLs and locale.
 * @param auth   Current conversation.
 */
export function useSelectionActions( config: GenieConfig, auth: Session ) {
	const [ draft, setDraft ] = useState( auth.draft ?? [] );
	const [ adding, setAdding ] = useState( false );
	async function apply< T >(
		path: 'draft' | 'solution',
		call: string,
		productId?: number
	) {
		setAdding( true );
		try {
			const cart = await fetch( config.restUrl + 'wc/store/v1/cart', {
				credentials: 'same-origin',
				cache: 'no-store',
			} );
			const nonce = cart.headers.get( 'Nonce' );
			if ( ! cart.ok || ! nonce ) {
				throw new Error( 'Cart unavailable' );
			}
			return await post< T >(
				config,
				path,
				{
					conversation_id: auth.conversation_id,
					tool_call_id: call,
					product_id: productId,
					lang: config.locale,
				},
				{ Nonce: nonce }
			);
		} finally {
			setAdding( false );
		}
	}
	// The offer is a minimum for checking the receipt. Only the server's
	// verified tool reference decides what is written to Woo.
	async function add(
		call: string,
		offer?: { product_id: number; quantity: number }
	) {
		const result = await apply< {
			items: { id: number; quantity: number; name?: string }[];
		} >( 'draft', call, offer?.product_id );
		if (
			! result.items?.length ||
			( offer &&
				! result.items.some(
					( item ) =>
						item.id === offer.product_id &&
						item.quantity >= offer.quantity
				) )
		) {
			throw new Error( 'Unconfirmed draft' );
		}
		setDraft(
			result.items.map( ( item ) => ( {
				product_id: item.id,
				quantity: item.quantity,
				name: item.name,
			} ) )
		);
		document.body.dispatchEvent(
			new CustomEvent( 'wc-blocks_added_to_cart', { bubbles: true } )
		);
	}
	async function save( call: string, productId?: number ) {
		const result = await apply< SavedList >( 'solution', call, productId );
		if (
			! Number.isInteger( result.id ) ||
			result.id < 0 ||
			! siteLink( result.url )
		) {
			throw new Error( 'Unconfirmed list' );
		}
		return result;
	}
	function submitted() {
		// Woo consumed the reviewed draft. The header reads the new count from Woo.
		setDraft( [] );
		document.body.dispatchEvent(
			new CustomEvent( 'wc-blocks_removed_from_cart', { bubbles: true } )
		);
	}
	return { draft, setDraft, adding, add, save, submitted };
}

export type SelectionHandlers = Pick<
	ReturnType< typeof useSelectionActions >,
	'add' | 'save'
>;
