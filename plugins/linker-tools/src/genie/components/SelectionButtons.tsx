import { useState } from 'react';
import { __ } from '@wordpress/i18n';
import type { SavedList } from '../useSelectionActions';

export function SelectionButtons( {
	add,
	canAdd = true,
	save,
	busy,
	inDraft,
	call,
	productId,
}: {
	call: string;
	canAdd?: boolean;
	productId?: number;
	inDraft: boolean;
	busy: boolean;
	add: ( call: string, productId?: number ) => Promise< void >;
	save: ( call: string, productId?: number ) => Promise< SavedList >;
} ) {
	const [ saved, setSaved ] = useState< SavedList >();
	const [ saving, setSaving ] = useState< 'ready' | 'saving' | 'error' >(
		'ready'
	);
	const [ state, setState ] = useState<
		'ready' | 'added' | 'adding' | 'error'
	>( 'ready' );
	const done = state === 'added' || inDraft;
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
							await add( call, productId );
							setState( 'added' );
						} catch {
							setState( 'error' );
						}
					} }
				>
					{ done ? '✓ ' : '+ ' }
					{ productId
						? __( 'Solution draft', 'linker-tools' )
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
							setSaved( await save( call, productId ) );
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
