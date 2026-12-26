/**
 * External dependencies
 */
import {
	fireEvent,
	render,
	screen,
	waitFor,
	within,
} from '@testing-library/react';
import { expect, test, vi } from 'vitest';

/**
 * Internal dependencies
 */
import { AccountCard } from './AccountCard';
import { AccountsApp } from './AccountsApp';
import { AccountsApi } from './api';
import type { Account, Collection } from './types';

const account: Account = {
	id: 17,
	company: 'Review Solar GmbH',
	country: 'Germany',
	businessType: 'Installer',
	contact: 'Maria Example',
	email: 'maria@example.test',
	registered: '2026-10-17 12:00',
	status: 'pending',
	statusLabel: 'Pending review',
	reason: '',
	audit: '',
	fields: [
		{
			key: 'company_website',
			label: 'Company website',
			value: 'https://example.test/legal/',
			website: true,
		},
	],
	signals: [],
	links: [],
	switchUrl: '',
	switchNote: 'User Switching is not active.',
};

test( 'restriction preserves the customer reason after a failure and can be retried', async () => {
	const save = vi
		.fn()
		.mockRejectedValueOnce( new Error( 'Network unavailable' ) )
		.mockResolvedValueOnce( undefined );
	render( <AccountCard account={ account } onSave={ save } /> );
	fireEvent.click( screen.getByRole( 'button', { name: 'Restrict' } ) );
	const reason = screen.getByRole( 'textbox', {
		name: 'Reason for the customer',
	} );
	fireEvent.change( reason, {
		target: { value: 'Please provide the company website.' },
	} );
	fireEvent.click(
		screen.getByRole( 'button', { name: 'Restrict and notify customer' } )
	);
	await screen.findByText( 'Network unavailable' );
	expect( reason ).toHaveValue( 'Please provide the company website.' );
	fireEvent.click(
		screen.getByRole( 'button', { name: 'Restrict and notify customer' } )
	);
	await screen.findByText( 'Decision saved. You can change it at any time.' );
	expect( save ).toHaveBeenLastCalledWith(
		17,
		'restricted',
		'Please provide the company website.'
	);
} );

test( 'approval sends immediately without a countdown, and controls remain available', async () => {
	const save = vi.fn().mockResolvedValue( undefined );
	render(
		<AccountCard
			account={ {
				...account,
				status: 'rejected',
				reason: 'Old explanation',
			} }
			focused
			onSave={ save }
		/>
	);
	fireEvent.click( screen.getByRole( 'button', { name: 'Approve' } ) );
	await waitFor( () =>
		expect( save ).toHaveBeenCalledWith( 17, 'approved', '' )
	);
	await screen.findByText( 'Decision saved. You can change it at any time.' );
	expect( screen.getByRole( 'button', { name: 'Reject' } ) ).toBeEnabled();
	expect(
		screen.getByRole( 'link', { name: 'https://example.test/legal/' } )
	).toBeVisible();
} );

test( 'blank restriction reason never reaches the save callback', async () => {
	const save = vi.fn();
	render( <AccountCard account={ account } onSave={ save } /> );
	fireEvent.click( screen.getByRole( 'button', { name: 'Reject' } ) );
	fireEvent.submit( screen.getByRole( 'textbox' ).closest( 'form' )! );
	await screen.findByRole( 'alert' );
	expect( save ).not.toHaveBeenCalled();
} );

const counts = { pending: 0, restricted: 1, approved: 0, rejected: 0 };
const restricted: Account = {
	...account,
	status: 'restricted',
	statusLabel: 'Restricted',
	reason: 'Please confirm the billing company.',
};

function reviewPage( api: AccountsApi ) {
	render(
		<>
			<span data-linker-account-count="restricted" data-testid="count" />
			<div id="linker-accounts-restricted" data-testid="queue" />
			<table>
				<tbody>
					<tr id="linker-account-row-17">
						<td>
							<strong>
								<a href="?focus=17" data-linker-account="17">
									{ account.company }
								</a>
							</strong>
						</td>
					</tr>
				</tbody>
			</table>
		</>
	);
	const { container } = render( <AccountsApp api={ api } focusId={ 0 } /> );
	const dialog = container.querySelector( 'dialog' )!;
	dialog.showModal = () => {
		dialog.open = true;
	};
	dialog.close = () => {
		dialog.open = false;
	};
	const entry = screen.getByRole( 'link', { name: account.company } );
	return {
		entry,
		card: within( dialog ),
		queue: within( screen.getByTestId( 'queue' ) ),
	};
}

test( 'reopening a restricted account reads the corrected company across the same review page', async () => {
	const api = new AccountsApi( 'https://example.test/accounts', 'staff' );
	const current = { ...restricted, company: 'Review Solar GmbH & Co. KG' };
	const before = { ...counts, pending: 1, restricted: 0 };
	vi.spyOn( api, 'list' )
		.mockResolvedValueOnce( { accounts: [], counts: before } )
		.mockResolvedValueOnce( { accounts: [ account ], counts: before } )
		.mockResolvedValueOnce( { accounts: [ current ], counts } );
	const save = vi
		.spyOn( api, 'decide' )
		.mockResolvedValue( { account: restricted, counts } );
	const { card, entry, queue } = reviewPage( api );
	fireEvent.click( entry );
	fireEvent.click( await card.findByRole( 'button', { name: 'Restrict' } ) );
	fireEvent.change( card.getByRole( 'textbox' ), {
		target: { value: restricted.reason },
	} );
	fireEvent.click(
		card.getByRole( 'button', { name: 'Restrict and notify customer' } )
	);
	await queue.findByText( restricted.reason );
	fireEvent.click( card.getByRole( 'button', { name: 'Close' } ) );
	fireEvent.click( entry );
	await card.findByRole( 'heading', { name: current.company } );
	expect( queue.getByRole( 'heading' ) ).toHaveTextContent( current.company );
	expect( entry ).toHaveTextContent( current.company );
	expect( save ).toHaveBeenCalledTimes( 1 );
} );

test( 'a slow restricted list cannot restore a previous decision or overwrite the counts', async () => {
	const api = new AccountsApi( 'https://example.test/accounts', 'staff' );
	const delayed = Promise.withResolvers< Collection >();
	vi.spyOn( api, 'list' )
		.mockReturnValueOnce( delayed.promise )
		.mockResolvedValueOnce( { accounts: [ restricted ], counts } );
	vi.spyOn( api, 'decide' ).mockResolvedValue( {
		account: { ...account, status: 'approved', statusLabel: 'Approved' },
		counts: { ...counts, approved: 1 },
	} );
	const { card, entry, queue } = reviewPage( api );
	fireEvent.click( entry );
	fireEvent.click( await card.findByRole( 'button', { name: 'Approve' } ) );
	await card.findByText( 'Approved' );
	const other = { ...restricted, id: 18, company: 'A separate buyer' };
	delayed.resolve( {
		accounts: [ restricted, other ],
		counts: { ...counts, restricted: 2 },
	} );
	await queue.findByText( other.company );
	expect( queue.queryByText( restricted.company ) ).not.toBeInTheDocument();
	expect( card.getByText( 'Approved' ) ).toBeVisible();
	expect( screen.getByTestId( 'count' ) ).toHaveTextContent( '1' );
} );
