import {
	act,
	render,
	fireEvent,
	screen,
	waitFor,
} from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import { createHash } from 'node:crypto';
import { Surface } from './Surface';
import { readConfig, readConversationConfig } from './config';

function committedId( question: string ) {
	return (
		'genie-' +
		createHash( 'sha256' )
			.update( '3:' + question )
			.digest( 'hex' )
			.slice( 0, 32 )
	);
}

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
it( 'renders attachment names without a blank bubble or file data', async () => {
	const parts = [ 'system.csv', 'storage.xlsx' ].map( ( filename ) => ( {
		type: 'file',
		filename,
		mediaType: 'text/csv',
		url: 'data:text/csv;base64,bW9kZWwsOA==',
	} ) );
	vi.stubGlobal(
		'fetch',
		vi.fn().mockResolvedValueOnce(
			Response.json( {
				...auth,
				messages: [
					{ role: 'user', id: 'files', parts },
					{
						role: 'assistant',
						id: 'answer',
						parts: [ { type: 'text', text: 'List received' } ],
					},
				],
			} )
		)
	);
	vi.stubGlobal(
		'ResizeObserver',
		class {
			observe() {}
			disconnect() {}
			unobserve() {}
		}
	);
	const view = render(
		<Surface config={ readConfig( document.createElement( 'div' ) ) } />
	);
	open( '' );
	await screen.findByText( 'List received' );
	const question = view.container.querySelector( '.g-turn-user' );
	for ( const part of parts ) {
		expect( question ).toHaveTextContent( part.filename );
		expect( question?.innerHTML ).not.toContain( part.url );
	}
} );

it( 'does not render an empty assistant bubble from a blank streamed text part', async () => {
	vi.stubGlobal(
		'fetch',
		vi.fn().mockResolvedValueOnce(
			Response.json( {
				...auth,
				messages: [
					{
						role: 'assistant',
						id: 'empty-answer',
						parts: [ { type: 'text', text: '' } ],
					},
				],
			} )
		)
	);
	mockResizeObserver();
	const view = render(
		<Surface config={ readConfig( document.createElement( 'div' ) ) } />
	);
	open( '' );
	await waitFor( () =>
		expect(
			view.container.querySelector( '.g-turn-ai .g-ai-card' )
		).toBeNull()
	);
} );

it( 'shows one button when a streamed answer repeats a follow-up', async () => {
	vi.stubGlobal(
		'fetch',
		vi
			.fn< typeof fetch >()
			.mockResolvedValueOnce( Response.json( auth ) )
			.mockResolvedValueOnce(
				stream( 'search_ci_products', {
					items: [],
					follow_ups: [ 'Built-in backup', 'Built-in backup' ],
				} )
			)
	);
	mockResizeObserver();
	render(
		<Surface config={ readConfig( document.createElement( 'div' ) ) } />
	);
	open( 'Which batteries work with my inverter?' );
	await waitFor( () =>
		expect(
			screen.getAllByRole( 'button', { name: 'Built-in backup' } )
		).toHaveLength( 1 )
	);
} );

it.each( [
	{
		truncated: false,
		unmatched: [],
		required: [ 'H2-10K-T3' ],
		allow: false,
	},
	{
		truncated: false,
		unmatched: [ 'H2-10K-T3', 'unknown' ],
		required: [ 'H2-10K-T3' ],
		allow: false,
	},
	{ truncated: true, unmatched: [], allow: false },
	{ truncated: undefined, unmatched: [], allow: false },
	{ truncated: false, unmatched: [ 'unknown' ], allow: false },
	{ truncated: false, unmatched: [], allow: true },
] )( 'offers a draft only for a complete parts list %j', async ( sample ) => {
	vi.stubGlobal(
		'fetch',
		vi
			.fn< typeof fetch >()
			.mockResolvedValueOnce( Response.json( auth ) )
			.mockResolvedValueOnce(
				stream( 'match_bom_or_nameplate', {
					items: [ { ...item, quantity: 4 } ],
					summary: 'Check four units',
					truncated: sample.truncated,
					unmatched: sample.unmatched,
					quantity_required: sample.required,
				} )
			)
	);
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
	open( 'Parts' );
	expect( await screen.findByText( 'SAJ-50' ) ).toBeVisible();
	const action = screen.queryByRole( 'button', { name: /Add all matches/ } );
	expect( !! action ).toBe( sample.allow );
	expect( !! screen.queryByRole( 'button', { name: 'Save list' } ) ).toBe(
		sample.allow
	);
	expect(
		screen.queryByText( 'H2-10K-T3' )?.parentElement?.textContent
	).toBe( sample.required ? 'H2-10K-T3× ?' : undefined );
	expect( screen.queryByText( /No match/ )?.textContent ).toBe(
		sample.unmatched.some( ( name ) => name === 'unknown' )
			? 'No match · unknown'
			: undefined
	);
} );
it.each( [ true, false, undefined ] )(
	'uses storefront supply labels and safe draft actions for in_stock=%s',
	async ( flag ) => {
		const host = document.createElement( 'div' );
		host.dataset.projectSupply = 'Projektlieferung — Lieferzeit im Angebot';
		host.dataset.supplyRequest = 'Verfügbarkeit auf Projektanfrage';
		vi.stubGlobal(
			'fetch',
			vi
				.fn< typeof fetch >()
				.mockResolvedValueOnce( Response.json( auth ) )
				.mockResolvedValueOnce(
					stream( 'search_ci_products', {
						items: [ { ...item, in_stock: flag } ],
					} )
				)
		);
		mockResizeObserver();
		render( <Surface config={ readConversationConfig( host ) } /> );
		open( 'saj' );
		await screen.findByText( 'CHS2-50K' );
		expect(
			screen.getByText(
				flag ? host.dataset.projectSupply : host.dataset.supplyRequest
			)
		).toBeVisible();
		expect( screen.queryByText( /in stock|out of stock/i ) ).toBeNull();
		expect(
			screen.getByRole( 'button', { name: 'Save list' } )
		).toBeEnabled();
		const add = screen.queryByRole( 'button', { name: /Solution draft/ } );
		expect( add !== null ).toBe( flag === true );
		expect( add?.hasAttribute( 'disabled' ) ).not.toBe( true );
	}
);
async function threeUnitOffer( held: number, confirmed: number ) {
	const offer = {
		...item,
		in_stock: true,
		draft_action_payload: { product_id: 42, quantity: 3 },
	};
	const request = vi
		.fn< typeof fetch >()
		.mockResolvedValueOnce(
			Response.json( {
				...auth,
				draft: [ { product_id: 42, quantity: held } ],
			} )
		)
		.mockResolvedValueOnce(
			stream( 'search_ci_products', { items: [ offer ] } )
		)
		.mockResolvedValueOnce(
			new Response( '{}', { headers: { Nonce: 'wc-add' } } )
		)
		.mockResolvedValueOnce(
			Response.json( { items: [ { id: 42, quantity: confirmed } ] } )
		);
	vi.stubGlobal( 'fetch', request );
	mockResizeObserver();
	render(
		<Surface
			config={ readConversationConfig( document.createElement( 'div' ) ) }
		/>
	);
	open( 'Three units' );
	const add = await screen.findByRole( 'button', {
		name: /Solution draft/,
	} );
	return { add, request };
}

it.each( [ 3, 4 ] )(
	'keeps an offer satisfied when the draft holds %i units',
	async ( held ) => {
		const { add, request } = await threeUnitOffer( held, held );
		expect( add ).toBeDisabled();
		expect( add ).toHaveTextContent( '× ' + held );
		expect( request ).toHaveBeenCalledTimes( 2 );
	}
);

it( 'requests the verified offer and waits for the full quantity', async () => {
	const { add, request } = await threeUnitOffer( 1, 3 );
	await waitFor( () => expect( add ).toBeEnabled() );
	expect( add ).toHaveTextContent( '1 → 3' );
	fireEvent.click( add );
	await waitFor( () => expect( add ).toHaveTextContent( '× 3' ) );
	expect( add ).toBeDisabled();
	const body = JSON.parse( String( request.mock.calls[ 3 ][ 1 ]?.body ) );
	expect( body ).toMatchObject( {
		product_id: 42,
		tool_call_id: 'action-1',
	} );
	expect( body ).not.toHaveProperty( 'quantity' );
} );

it( 'keeps the offer actionable after an incomplete receipt', async () => {
	const { add } = await threeUnitOffer( 1, 1 );
	await waitFor( () => expect( add ).toBeEnabled() );
	fireEvent.click( add );
	expect(
		await screen.findByText(
			'Check your solution draft before trying again.'
		)
	).toBeVisible();
	expect( add ).toBeEnabled();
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
		.mockImplementationOnce( async ( _url, init ) => {
			const question = JSON.parse( String( init?.body ) ).messages.at(
				-1
			);
			const start = {
				type: 'start',
				messageId: committedId( question.id ),
			};
			return new Response( 'data: ' + JSON.stringify( start ) + '\n\n' );
		} )
		.mockImplementation( async ( url ) =>
			String( url ).endsWith( '/session-cap' )
				? Response.json( auth )
				: stream(
						'compare_ci_products',
						{
							models: [ { model: 'A' }, { model: 'B' } ],
							rows: [
								{
									parameter: 'STS',
									values: { A: '4P', B: '3P' },
								},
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
		.filter( ( [ url ] ) => String( url ).endsWith( '/chat' ) )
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
					url: '/my-account/view-order/241/',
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
	expect(
		screen.getByRole( 'link', { name: 'View your inquiry' } )
	).toHaveAttribute( 'href', '/my-account/view-order/241/' );
	expect( screen.queryByRole( 'checkbox' ) ).toBeNull();
	expect( fetcher ).toHaveBeenCalledTimes( 1 );
} );

it.each( [ 0, 37 ] )(
	'saves a verified list without changing the draft for solution %i',
	async ( id ) => {
		const url =
			'/my-account/saved-solutions/' +
			( id ? '#linker-solution-' + id : '' );
		const request = vi
			.fn< typeof fetch >()
			.mockResolvedValueOnce( Response.json( auth ) )
			.mockResolvedValueOnce(
				stream( 'match_bom_or_nameplate', {
					items: [ { ...item, quantity: 4 } ],
					summary: 'Four units',
					truncated: false,
					unmatched: [],
				} )
			)
			.mockResolvedValueOnce(
				new Response( '{}', { headers: { Nonce: 'wc-save' } } )
			)
			.mockResolvedValueOnce(
				Response.json( { id, url }, { status: id ? 201 : 202 } )
			);
		vi.stubGlobal( 'fetch', request );
		mockResizeObserver();
		render(
			<Surface config={ readConfig( document.createElement( 'div' ) ) } />
		);
		open( 'Parts' );
		fireEvent.click(
			await screen.findByRole( 'button', { name: 'Save list' } )
		);
		expect(
			await screen.findByRole( 'link', {
				name: id ? 'Open saved list' : 'Sign in to keep this list',
			} )
		).toHaveAttribute( 'href', url );
		const [ route, init ] = request.mock.calls[ 3 ];
		expect( route ).toBe( '/wp-json/linker/v1/genie/solution' );
		expect( JSON.parse( String( init?.body ) ) ).toEqual( {
			conversation_id: 3,
			tool_call_id: 'action-1',
			lang: 'en',
		} );
		const headers = new Headers( init?.headers );
		expect( headers.get( 'Nonce' ) ).toBe( 'wc-save' );
		expect( headers.get( 'X-Linker-Operation' ) ).toBeTruthy();
		expect(
			screen.getByRole( 'button', { name: /Add all matches/ } )
		).toBeEnabled();
	}
);

async function submitHandoff( response: Response ) {
	const track = vi.fn();
	vi.stubGlobal( 'linkerTrack', track );
	const fetcher = vi
		.fn< typeof fetch >()
		.mockResolvedValueOnce( Response.json( auth ) )
		.mockResolvedValueOnce(
			stream(
				'open_b2b_handoff_or_draft_inquiry',
				{ kind: 'handoff', summary: 'We can help with your project.' },
				7
			)
		)
		.mockResolvedValueOnce( response );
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
	open( 'Can I talk to an engineer?' );
	const email = await screen.findByRole( 'textbox', {
		name: 'Business email',
	} );
	fireEvent.change( email, {
		target: { value: 'updated@example.test' },
	} );
	const send = screen.getByRole( 'button', { name: 'Send to Linker' } );
	expect( send ).toBeDisabled();
	fireEvent.click( screen.getByRole( 'checkbox' ) );
	fireEvent.click( send );

	await waitFor( () => expect( fetcher ).toHaveBeenCalledTimes( 3 ) );
	const [ , init ] = fetcher.mock.calls[ 2 ];
	const body = JSON.parse( String( init?.body ) );
	expect( body ).toMatchObject( {
		tool_call_id: 'action-7',
		email: 'updated@example.test',
		consent: '1',
	} );
	expect( body ).not.toHaveProperty( 'project_brief' );
	return { send, track };
}

function conflict( code: string ) {
	return Response.json(
		{
			code,
			data: {
				status: 409,
				order_number: 'L-123',
				contact: 'team@example.test',
			},
		},
		{ status: 409 }
	);
}

it( 'reports a lead only for a confirmed handoff', async () => {
	const { track } = await submitHandoff(
		Response.json( {
			ok: true,
			status: 'received',
			order_number: 'L-987',
			url: '/my-account/view-order/987/',
		} )
	);
	expect(
		await screen.findByText( /Inquiry received #L-987/ )
	).toHaveTextContent( 'updated@example.test' );
	expect(
		screen.getByRole( 'link', { name: 'View your inquiry' } )
	).toHaveAttribute( 'href', '/my-account/view-order/987/' );
	expect( track ).toHaveBeenCalledWith( 'generate_lead', {
		lead_surface: 'genie_contact',
	} );
} );

it( 'shows the original reference and team contact without claiming any update', async () => {
	const { track } = await submitHandoff(
		conflict( 'linker_genie_handoff_received' )
	);
	expect(
		await screen.findByText( /already received inquiry #L-123/i )
	).toHaveTextContent( 'Your changes were not saved.' );
	expect(
		screen.getByRole( 'link', { name: 'team@example.test' } )
	).toHaveAttribute( 'href', 'mailto:team@example.test' );
	expect( screen.queryByText( /updated@example.test/ ) ).toBeNull();
	expect(
		screen.queryByRole( 'button', { name: 'Send to Linker' } )
	).toBeNull();
	expect( track ).not.toHaveBeenCalledWith(
		'generate_lead',
		expect.anything()
	);
} );

it( 'keeps unrelated conflicts retryable without displaying a receipt', async () => {
	const { track, send } = await submitHandoff(
		conflict( 'linker_genie_chat_409' )
	);
	expect( await screen.findByRole( 'alert' ) ).toHaveTextContent(
		'We could not confirm receipt.'
	);
	expect( screen.queryByText( /L-123/ ) ).toBeNull();
	expect( send ).toBeEnabled();
	expect( track ).not.toHaveBeenCalledWith(
		'generate_lead',
		expect.anything()
	);
} );

function mockResizeObserver() {
	vi.stubGlobal(
		'ResizeObserver',
		class {
			observe() {}
			disconnect() {}
			unobserve() {}
		}
	);
}

function showDock( opener?: HTMLElement ) {
	opener?.focus();
	act( () => {
		window.dispatchEvent(
			new CustomEvent( 'linker-genie-open', { detail: { opener } } )
		);
	} );
}

it( 'keeps keyboard control through a failed opening, retry and dismissal', async () => {
	const fetcher = vi
		.fn< typeof fetch >()
		.mockRejectedValue( new Error( 'offline' ) );
	vi.stubGlobal( 'fetch', fetcher );
	render(
		<>
			<button>Ask from contact</button>
			<Surface config={ readConfig( document.createElement( 'div' ) ) } />
		</>
	);
	const opener = screen.getByRole( 'button', { name: 'Ask from contact' } );
	showDock( opener );
	const dialog = screen.getByRole( 'dialog' );
	const close = screen.getByRole( 'button', { name: 'Close' } );
	expect( close ).toHaveFocus();
	const retry = await screen.findByRole( 'button', { name: 'Try again' } );
	expect( close ).toHaveFocus();
	retry.focus();
	fireEvent.click( retry );
	expect( close ).toHaveFocus();
	await screen.findByRole( 'button', { name: 'Try again' } );
	expect( fetcher ).toHaveBeenCalledTimes( 2 );
	fireEvent.keyDown( close, { key: 'Escape' } );
	expect( dialog ).not.toHaveAttribute( 'open' );
	expect( opener ).toHaveFocus();
} );

it.each( [ true, false ] )(
	'leaves page input alone when the session finishes (explicit opening: %s)',
	async ( explicit ) => {
		const pending = Promise.withResolvers< Response >();
		vi.stubGlobal( 'fetch', vi.fn().mockReturnValue( pending.promise ) );
		mockResizeObserver();
		render(
			<>
				<button>Ask from contact</button>
				<input aria-label="Contact name" />
				<Surface
					config={ readConfig( document.createElement( 'div' ) ) }
				/>
			</>
		);
		const field = screen.getByLabelText( 'Contact name' );
		field.focus();
		showDock(
			explicit ? screen.getByText( 'Ask from contact' ) : undefined
		);
		expect( field.matches( ':focus' ) ).toBe( ! explicit );
		field.focus();
		pending.resolve( Response.json( auth ) );
		await screen.findByLabelText( 'Ask Genie' );
		expect( field ).toHaveFocus();
		fireEvent.keyDown( field, { key: 'Escape' } );
		expect( screen.getByRole( 'dialog' ) ).toHaveAttribute( 'open' );
	}
);

it( 'returns a second explicit opening to the conversation without clearing the draft', async () => {
	vi.stubGlobal(
		'fetch',
		vi.fn().mockResolvedValue( Response.json( auth ) )
	);
	mockResizeObserver();
	render(
		<>
			<button>Ask from contact</button>
			<button>Ask from header</button>
			<Surface config={ readConfig( document.createElement( 'div' ) ) } />
		</>
	);
	const first = screen.getByText( 'Ask from contact' );
	const second = screen.getByText( 'Ask from header' );
	showDock( first );
	const composer = await screen.findByLabelText( 'Ask Genie' );
	expect( composer ).toHaveFocus();
	fireEvent.change( composer, { target: { value: 'Draft' } } );
	showDock( second );
	expect( composer ).toHaveFocus();
	fireEvent.keyDown( composer, { key: 'Escape' } );
	expect( second ).toHaveFocus();
	showDock( first );
	expect( composer ).toHaveFocus();
	expect( composer ).toHaveValue( 'Draft' );
} );

it( 'restores a committed reply when the stream lost its finish, without a second generation', async () => {
	mockResizeObserver();
	let saved: Omit< typeof auth, 'messages' > & { messages: unknown[] } = auth;
	let chats = 0;
	const fetcher = vi.fn< typeof fetch >( async ( input, init ) => {
		if ( String( input ).endsWith( '/session-cap' ) ) {
			return Response.json( saved );
		}
		++chats;
		const question = JSON.parse( String( init?.body ) ).messages.at( -1 );
		const id = committedId( question.id );
		saved = {
			...auth,
			messages: [
				question,
				{
					role: 'assistant',
					id,
					parts: [ { type: 'text', text: 'The full answer' } ],
				},
			],
		};
		return new Response(
			'data: ' +
				JSON.stringify( { type: 'start', messageId: id } ) +
				'\n\n'
		);
	} );
	vi.stubGlobal( 'fetch', fetcher );
	render(
		<Surface config={ readConfig( document.createElement( 'div' ) ) } />
	);
	open( 'Which size?' );
	expect( await screen.findByText( 'The full answer' ) ).toBeVisible();
	await waitFor( () => expect( screen.queryByRole( 'alert' ) ).toBeNull() );
	expect( chats ).toBe( 1 );
	expect( fetcher ).toHaveBeenCalledTimes( 3 );
	expect(
		JSON.parse( String( fetcher.mock.calls[ 2 ][ 1 ]?.body ) )
			.conversation_id
	).toBe( 3 );
	expect(
		new Headers( fetcher.mock.calls[ 2 ][ 1 ]?.headers ).get(
			'X-Linker-Chat-Cap'
		)
	).toBe( 'signed' );
} );
