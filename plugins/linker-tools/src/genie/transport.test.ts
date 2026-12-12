import { expect, it, vi } from 'vitest';
import { streamTransport, siteLink } from './transport';

it( 'sends prior tools, no old files and WordPress credentials only to the same-origin stream', async () => {
	const fetcher = vi.fn< typeof fetch >(
		async () =>
			new Response( 'data: {"type":"finish"}\n\ndata: [DONE]\n\n' )
	);
	const transport = streamTransport(
		{
			current: async () => ( {
				stream_url: '/wp-json/linker/v1/genie/chat',
				cap: 'chat-signature',
			} ),
		},
		'de',
		{ current: { page: { type: 'product', product_id: 42 } } },
		'rest-token',
		fetcher
	);
	const tool = {
		type: 'tool-search_ci_products' as const,
		toolCallId: 'abc',
		state: 'output-available' as const,
		input: {},
		output: { items: [ { product_id: 1 } ] },
	};
	const file = {
		type: 'file' as const,
		mediaType: 'text/csv',
		filename: 'list.csv',
		url: 'data:text/csv;base64,YQ==',
	};
	const messages = [
		{
			id: 'a',
			role: 'user' as const,
			parts: [ { type: 'text' as const, text: 'saj' }, file ],
		},
		{ id: 'b', role: 'assistant' as const, parts: [ tool ] },
		{ id: 'c', role: 'user' as const, parts: [ file ] },
	];
	await transport.sendMessages( {
		chatId: '5',
		trigger: 'submit-message',
		messages,
		messageId: undefined,
		abortSignal: undefined,
	} );
	const [ url, request ] = fetcher.mock.calls[ 0 ];
	expect( url ).toBe( '/wp-json/linker/v1/genie/chat' );
	expect( request?.credentials ).toBe( 'same-origin' );
	const headers = new Headers( request?.headers );
	expect( headers.get( 'X-Linker-Chat-Cap' ) ).toBe( 'chat-signature' );
	expect( headers.get( 'X-WP-Nonce' ) ).toBe( 'rest-token' );
	const body = JSON.parse( String( request?.body ) );
	expect( body.page_context ).toEqual( { type: 'product', product_id: 42 } );
	expect( body.messages[ 0 ].parts ).toHaveLength( 1 );
	expect( body.messages[ 1 ].parts ).toEqual( [ tool ] );
	expect( body.messages[ 2 ].parts ).toEqual( [ file ] );
} );
it( 'allows same-site Markdown and PDF anchors only, excluding the campaign pages', () => {
	expect( siteLink( '/manual.pdf#page=5' ) ).toBe( '/manual.pdf#page=5' );
	expect( siteLink( 'https://de-linker.com/product/chs2/' ) ).toBe(
		'https://de-linker.com/product/chs2/'
	);
	for ( const href of [
		'javascript:alert(1)',
		'//tracking.test/x',
		'https://de-linker.com.example.org',
		'/commercial-energy-storage/',
		'/de/gewerbespeicher-systeme/',
	] ) {
		expect( siteLink( href ) ).toBe( '' );
	}
} );
