import {
	act,
	fireEvent,
	render,
	screen,
	waitFor,
} from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import { Surface } from './Surface';
import { readConversationConfig } from './config';

const product = {
	product_id: 42,
	title: 'GW50K-ET-10',
	sku: 'GW50K',
	url: '/product/gw50k/',
	key_specs: [],
	in_stock: true,
	price_visible: false,
	draft_action_payload: { product_id: 42, quantity: 3 },
};
const receipt = {
	order: 123,
	number: '123',
	status: 'inquiry-received',
	receipt: true,
	email: 'buyer@example.test',
	url: '/my-account/view-order/123/',
};

function conversation( historical: boolean ) {
	const line = { product_id: 42, quantity: 3, name: product.title };
	const session = {
		cap: 'signed',
		expires_at: Date.now() / 1000 + 600,
		conversation_id: 3,
		stream_url: '/wp-json/linker/v1/genie/chat',
		email: receipt.email,
		draft: [ line ],
		messages: [
			{
				role: 'user',
				id: 'request',
				parts: [ { type: 'text', text: 'Please quote three' } ],
			},
			{
				role: 'assistant',
				id: 'reply',
				parts: [
					{
						type: 'tool-search_ci_products',
						state: 'output-available',
						input: {},
						toolCallId: 'offer',
						output: { items: [ product ] },
					},
					{
						type: 'tool-open_b2b_handoff_or_draft_inquiry',
						state: 'output-available',
						input: {},
						toolCallId: 'quote',
						output: { kind: 'inquiry' },
					},
				],
			},
		],
	};
	const preview = {
		conversation: 3,
		source: '3:2',
		lines_digest: 'digest',
		lines: [ { ...line, sku: product.sku, url: product.url } ],
		account: { name: 'Buyer', email: receipt.email },
		sent: historical ? receipt : null,
	};
	const requests = vi
		.fn< typeof fetch >()
		.mockResolvedValueOnce( Response.json( session ) )
		.mockResolvedValueOnce( Response.json( preview ) )
		.mockResolvedValueOnce(
			Response.json( { sent: true, inquiry: receipt } )
		);
	vi.stubGlobal( 'fetch', requests );
	vi.stubGlobal(
		'ResizeObserver',
		class {
			observe() {}
			unobserve() {}
			disconnect() {}
		}
	);
	render(
		<Surface
			config={ readConversationConfig( document.createElement( 'div' ) ) }
		/>
	);
	act( () => {
		window.dispatchEvent(
			new CustomEvent( 'linker-genie-open', { detail: { message: '' } } )
		);
	} );
	return requests;
}

const changed = vi.fn();
afterEach( () => {
	document.removeEventListener( 'wc-blocks_removed_from_cart', changed );
	changed.mockClear();
	vi.unstubAllGlobals();
} );

it.each( [ false, true ] )(
	'only the current submission releases the offer and notifies the header (history %s)',
	async ( historical ) => {
		document.addEventListener( 'wc-blocks_removed_from_cart', changed );
		const requests = conversation( historical );
		const offer = await screen.findByRole( 'button', {
			name: /Solution draft/,
		} );
		expect( offer ).toBeDisabled();
		if ( ! historical ) {
			fireEvent.click(
				await screen.findByRole( 'button', { name: 'Send inquiry' } )
			);
		}
		expect(
			await screen.findByText( 'Inquiry #123 · Inquiry received' )
		).toBeVisible();
		await waitFor( () =>
			expect( offer ).toHaveProperty( 'disabled', historical )
		);
		expect( changed ).toHaveBeenCalledTimes( historical ? 0 : 1 );
		expect( requests ).toHaveBeenCalledTimes( historical ? 2 : 3 );
	}
);
