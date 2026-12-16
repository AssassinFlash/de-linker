/**
 * WordPress dependencies
 */
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { AccountCard } from './AccountCard';
import type { Account, Decision } from './types';

interface Props {
	accounts: ReadonlyMap< number, Account >;
	onLoad: (
		id: number,
		status: 'pending' | 'restricted'
	) => Promise< number[] >;
	focusId: number;
	status?: 'pending' | 'restricted';
	onSave: ( id: number, status: Decision, reason: string ) => Promise< void >;
}

// Each surface keeps its own list membership and loading state.
export function AccountsView( {
	accounts,
	onLoad,
	focusId,
	status = 'pending',
	onSave,
}: Props ) {
	const [ ids, setIds ] = useState< number[] >( [] );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );
	const load = useCallback( async () => {
		setLoading( true );
		setError( '' );
		try {
			setIds( await onLoad( focusId, status ) );
		} catch ( failure ) {
			setError(
				failure instanceof Error
					? failure.message
					: __(
							'The request failed. Please try again.',
							'linker-commerce'
						)
			);
		} finally {
			setLoading( false );
		}
	}, [ onLoad, focusId, status ] );
	useEffect( () => {
		void load();
	}, [ load ] );
	useEffect( () => {
		if ( focusId && ! loading && ! error ) {
			document
				.getElementById( 'linker-accounts-focus' )
				?.scrollIntoView( { block: 'start' } );
		}
	}, [ focusId, loading, error ] );
	if ( loading ) {
		return (
			<p role="status">
				{ __( 'Loading accounts…', 'linker-commerce' ) }
			</p>
		);
	}
	if ( error ) {
		return (
			<div className="notice notice-error inline" role="alert">
				<p>{ error }</p>
				<button
					type="button"
					className="button"
					onClick={ () => void load() }
				>
					{ __( 'Try again', 'linker-commerce' ) }
				</button>
			</div>
		);
	}
	// A new restriction joins the follow-up queue without a page reload.
	const listed =
		status === 'restricted' && ! focusId
			? Array.from( accounts.values() ).filter(
					( item ) => item.status === 'restricted'
				)
			: ids.map( ( id ) => accounts.get( id )! );
	return (
		<div className="linker-account-cards">
			{ listed.map( ( item ) => (
				<AccountCard
					key={ item.id }
					account={ item }
					focused={ focusId > 0 }
					onSave={ onSave }
				/>
			) ) }
			{ ! listed.length && (
				<p>
					{ status === 'restricted'
						? __(
								'No restricted accounts are awaiting customer information.',
								'linker-commerce'
							)
						: __(
								'No accounts are waiting for review. New registrations will appear here and in the top bar.',
								'linker-commerce'
							) }
				</p>
			) }
		</div>
	);
}
