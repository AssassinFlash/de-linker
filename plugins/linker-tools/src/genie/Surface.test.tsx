import {
	act,
	render,
	fireEvent,
	screen,
	waitFor,
} from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import { Surface } from './Surface';
import { readConfig } from './config';

function stream( toolName: string, output: object, n = 1 ) {
	const toolCallId = 'action-' + n;
	const chunks = [
		{ type: 'start', messageId: 'answer-' + n },
		{ type: 'text-start', id: 'text' },
		{
			type: 'text-delta',
			id: 'text',
			delta: '[SAJ](/product/saj/) [external](https://other.example)',
		},
		{ type: 'text-end', id: 'text' },
		{ type: 'tool-input-available', toolCallId, toolName, input: {} },
		{ type: 'tool-output-available', toolCallId, output },
		{ type: 'finish' },
	];
	return new Response(
		chunks
			.map( ( chunk ) => 'data: ' + JSON.stringify( chunk ) + '\n\n' )
			.join( '' ) + 'data: [DONE]\n\n',
		{
			headers: {
				'Content-Type': 'text/event-stream',
				'x-vercel-ai-ui-message-stream': 'v1',
			},
		}
	);
}
const item = {
	product_id: 42,
	title: 'CHS2-50K',
	sku: 'SAJ-50',
	url: '/product/chs2/',
	key_specs: [ { label: 'AC', value: '50 kW' } ],
	price_visible: false,
	price: '€ 1000',
	draft_action_payload: { product_id: 42, quantity: 1 },
};
const auth = {
	cap: 'signed',
	expires_at: Date.now() / 1000 + 600,
	conversation_id: 3,
	stream_url: '/wp-json/linker/v1/genie/chat',
	email: '',
	draft: [],
	messages: [],
};
function open( message: string ) {
	act( () => {
		window.dispatchEvent(
			new CustomEvent( 'linker-genie-open', { detail: { message } } )
		);
	} );
}
afterEach( () => {
	vi.unstubAllGlobals();
} );
it( 'accepts the cold question, keeps first-turn tools on disconnect, and retries the follow-up in place', async () => {
	const fetcher = vi
		.fn< typeof fetch >()
		.mockResolvedValueOnce( Response.json( auth ) )
		.mockResolvedValueOnce(
			stream( 'search_ci_products', {
				items: [ item ],
				follow_ups: [ 'Built-in backup' ],
			} )
		)
		.mockResolvedValueOnce(
			new Response( 'data: {"type":"start","messageId":"broken"}\n\n' )
		)
		.mockResolvedValueOnce(
			stream(
				'compare_ci_products',
				{
					models: [ { model: 'A' }, { model: 'B' } ],
					rows: [
						{ parameter: 'STS', values: { A: '4P', B: '3P' } },
					],
				},
				2
			)
		);
	vi.stubGlobal( 'fetch', fetcher );
	vi.stubGlobal(
		'ResizeObserver',
		class {
			observe() {}
			disconnect() {}
			unobserve() {}
		}
	);
	render(
		<Surface config={ readConfig( document.createElement( 'div' ) ) } />
	);
	expect( fetcher ).not.toHaveBeenCalled();
	open( 'saj' );
	expect( await screen.findByText( 'CHS2-50K' ) ).toBeVisible();
	expect( screen.getByRole( 'link', { name: 'SAJ' } ) ).toHaveAttribute(
		'href',
		'/product/saj/'
	);
	expect( screen.queryByRole( 'link', { name: 'external' } ) ).toBeNull();
	expect( screen.queryByText( '€ 1000' ) ).toBeNull();
	await waitFor( () =>
		expect( screen.getByText( 'Built-in backup' ) ).toBeEnabled()
	);
	fireEvent.click( screen.getByText( 'Built-in backup' ) );
	const retry = await screen.findByRole( 'button', { name: 'Try again' } );
	expect( screen.getByText( 'CHS2-50K' ) ).toBeVisible();
	fireEvent.click( retry );
	expect( await screen.findByText( '4P' ) ).toBeVisible();
	expect( screen.getByText( 'CHS2-50K' ) ).toBeVisible();
	const payloads = fetcher.mock.calls
		.slice( 1 )
		.map( ( [ , init ] ) => JSON.parse( String( init?.body ) ) );
	expect(
		payloads[ 1 ].messages[ 1 ].parts.at( -1 ).output.items[ 0 ].product_id
	).toBe( 42 );
	expect( payloads[ 2 ].messages.at( -1 ).id ).toBe(
		payloads[ 1 ].messages.at( -1 ).id
	);
	expect( localStorage.length + sessionStorage.length ).toBe( 0 );
} );

it( 'restores the submitted handoff on its own tool call instead of asking again', async () => {
	const fetcher = vi.fn< typeof fetch >().mockResolvedValueOnce(
		Response.json( {
			...auth,
			contacts: [
				{
					tool_call_id: 'contact-1',
					order_number: 'L-241',
					email: 'buyer@example.test',
				},
			],
			messages: [
				{
					role: 'user',
					id: 'u',
					parts: [ { type: 'text', text: 'Speak to a person' } ],
				},
				{
					role: 'assistant',
					id: 'a',
					parts: [
						{
							type: 'tool-open_b2b_handoff_or_draft_inquiry',
							state: 'output-available',
							input: {},
							output: { kind: 'handoff', summary: 'SAJ' },
							toolCallId: 'contact-1',
						},
					],
				},
			],
		} )
	);
	vi.stubGlobal( 'fetch', fetcher );
	vi.stubGlobal(
		'ResizeObserver',
		class {
			observe() {}
			unobserve() {}
			disconnect() {}
		}
	);
	render(
		<Surface config={ readConfig( document.createElement( 'div' ) ) } />
	);
	open( '' );
	expect( await screen.findByText( /L-241/ ) ).toHaveTextContent(
		'buyer@example.test'
	);
	expect( screen.queryByRole( 'checkbox' ) ).toBeNull();
	expect( fetcher ).toHaveBeenCalledTimes( 1 );
} );
