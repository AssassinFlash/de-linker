import { useState } from 'react';
import { __ } from '@wordpress/i18n';
import type { SavedList, SelectionHandlers } from '../useSelectionActions';
import type { Session } from '../transport';
import type { Product } from './ProductCard';

function quantityLabel( held: number, requested?: number ) {
	if ( ! requested || ( requested === 1 && held <= 1 ) ) {
		return '';
	}
	if ( held > 0 && held < requested ) {
		return ' · ' + held + ' → ' + requested;
	}
	return ' × ' + Math.max( held, requested );
}

export function SelectionButtons( {
	add,
	save,
	busy,
	draft,
	call,
	item,
}: SelectionHandlers & {
	call: string;
	item?: Product;
	draft: Session[ 'draft' ];
	busy: boolean;
} ) {
	const [ saved, setSaved ] = useState< SavedList >();
	const [ saving, setSaving ] = useState< 'ready' | 'saving' | 'error' >(
		'ready'
	);
	const [ state, setState ] = useState<
		'ready' | 'added' | 'adding' | 'error'
	>( 'ready' );
	// A parts list has no individual offer. Its previous add expires with the draft.
	if ( state === 'added' && ! draft.length ) {
		setState( 'ready' );
	}
	const offer = item?.draft_action_payload;
	if (
		item &&
		( ! offer ||
			offer.product_id !== item.product_id ||
			! Number.isSafeInteger( offer.quantity ) ||
			offer.quantity < 1 )
	) {
		return null;
	}
	const held =
		draft.find( ( line ) => line.product_id === item?.product_id )
			?.quantity ?? 0;
	const done = offer ? held >= offer.quantity : state === 'added';
	const canAdd = ! item || item.in_stock === true;
	const quantity = quantityLabel( held, offer?.quantity );

	return (
		<>
			{ canAdd && (
				<button
					type="button"
					className={
						'g-pcard-draft' + ( done ? ' g-pcard-draft--on' : '' )
					}
					disabled={ busy || done || state === 'adding' }
					onClick={ async () => {
						setState( 'adding' );
						try {
							await add( call, offer );
							setState( offer ? 'ready' : 'added' );
						} catch {
							setState( 'error' );
						}
					} }
				>
					{ done ? '✓ ' : '+ ' }
					{ item
						? __( 'Solution draft', 'linker-tools' ) + quantity
						: __(
								'Add all matches to solution draft',
								'linker-tools'
							) }
				</button>
			) }
			{ saved ? (
				<a className="g-pcard-save" href={ saved.url }>
					{ saved.id
						? __( 'Open saved list', 'linker-tools' )
						: __( 'Sign in to keep this list', 'linker-tools' ) }
				</a>
			) : (
				<button
					type="button"
					className="g-pcard-save"
					disabled={ busy || saving === 'saving' }
					onClick={ async () => {
						setSaving( 'saving' );
						try {
							setSaved( await save( call, item?.product_id ) );
							setSaving( 'ready' );
						} catch {
							setSaving( 'error' );
						}
					} }
				>
					{ saving === 'saving'
						? __( 'Saving…', 'linker-tools' )
						: __( 'Save list', 'linker-tools' ) }
				</button>
			) }
			{ saving === 'error' && (
				<span role="alert">
					{ __( 'Not saved. Try again.', 'linker-tools' ) }
				</span>
			) }
			{ state === 'error' && (
				<span role="alert">
					{ __(
						'Check your solution draft before trying again.',
						'linker-tools'
					) }
				</span>
			) }
		</>
	);
}
