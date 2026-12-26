/**
 * The inquiry confirmation card (#250): a guest gives the request page's own
 * details, a signed-in customer's come from the account, the card sends exactly
 * the lines it showed, and the sent card states the record's number and status.
 */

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
import { afterEach, expect, test, vi } from 'vitest';

/**
 * Internal dependencies
 */
import type { InquiryState, SentInquiry } from '../api/inquiry';
import { InquiryCard } from './InquiryCard';
import { InquirySent } from './InquiryReceipt';

const URL = '/wp-json/linker-ai/v1/genie/inquiry';

interface Call {
	method: string;
	body: Record< string, unknown > | null;
}

function state( overrides: Partial< InquiryState > = {} ): InquiryState {
	return {
		source: '7:2',
		conversation: 7,
		account: null,
		lines: [
			{
				product_id: 4107,
				name: 'SAJ H2-10K-T3',
				sku: 'H2-10K-T3',
				quantity: 2,
				price_html: '<span>1.234,00&nbsp;€</span>',
				url: 'https://de-linker.test/product/saj-h2-10k-t3/',
			},
		],
		linesDigest: 'digest-1',
		message: 'We need two units this quarter.',
		summary: 'Two inverters for a three-phase rooftop.',
		sent: null,
		pageUrl: 'https://de-linker.test/inquiry/',
		...overrides,
	};
}

const SENT: SentInquiry = {
	order: 123,
	number: '123',
	status: 'inquiry-received',
	receipt: true,
	email: 'maria@example.test',
	url: '/checkout/order-received/123/?key=abc',
};

afterEach( () => {
	delete window.linkerTrack;
} );

test( 'the quotation stage names the document once it has been issued', () => {
	const inquiry = { ...SENT, status: 'quotation-issued' };
	const { rerender } = render( <InquirySent inquiry={ inquiry } /> );
	expect( screen.getByText( /Quotation in preparation/ ) ).toBeVisible();
	rerender( <InquirySent inquiry={ { ...inquiry, issued: true } } /> );
	expect( screen.getByText( /Quotation issued/ ) ).toBeVisible();
} );

/**
 * The route's wire shape (InquiryRequest::state()): snake_case keys.
 *
 * @param value The card's state.
 */
function wire( value: InquiryState ) {
	return {
		source: value.source,
		conversation: value.conversation,
		account: value.account,
		lines: value.lines,
		lines_digest: value.linesDigest,
		message: value.message,
		summary: value.summary,
		sent: value.sent,
		page_url: value.pageUrl,
		prefill_nonce: 'card-only',
	};
}

/**
 * A route double: GET answers the states in order (the last one repeats), POST
 * answers `reply` with `status`.
 *
 * @param states The GET answers, in order.
 * @param reply  The POST answer.
 * @param status The POST status.
 */
function route(
	states: InquiryState[],
	reply: Record< string, unknown > = {
		sent: true,
		inquiry: SENT,
	},
	status = 200
) {
	const calls: Call[] = [];
	let reads = 0;
	const fetcher = async ( _url: RequestInfo | URL, init?: RequestInit ) => {
		const method = init?.method ?? 'GET';
		calls.push( {
			method,
			body: init?.body ? JSON.parse( String( init.body ) ) : null,
		} );
		if ( 'GET' === method ) {
			const answer = states[ Math.min( reads, states.length - 1 ) ];
			reads += 1;
			return new Response( JSON.stringify( wire( answer ) ), {
				status: 200,
			} );
		}
		return new Response( JSON.stringify( reply ), {
			status,
			headers: { 'Content-Type': 'application/json' },
		} );
	};
	return { calls, fetcher: fetcher as typeof fetch };
}

function card( fetcher: typeof fetch, onSent = vi.fn() ) {
	return {
		onSent,
		...render(
			<InquiryCard
				inquiryUrl={ URL }
				nonce="n"
				locale="en"
				onSent={ onSent }
				fetcher={ fetcher }
			/>
		),
	};
}

async function guestDetails() {
	fireEvent.change( await screen.findByLabelText( 'Name' ), {
		target: { value: ' Maria Weber ' },
	} );
	fireEvent.change( screen.getByLabelText( 'Reply email' ), {
		target: { value: 'maria@example.test' },
	} );
	fireEvent.click(
		screen.getByLabelText(
			'I agree that my details may be used to respond to this message.'
		)
	);
}

test( 'the card shows every line it will send and the one-business-day promise', async () => {
	const { fetcher } = route( [ state() ] );
	card( fetcher );
	expect( await screen.findByText( 'SAJ H2-10K-T3' ) ).toBeTruthy();
	expect( screen.getByText( '× 2' ) ).toBeTruthy();
	expect( screen.getByText( 'H2-10K-T3' ) ).toBeTruthy();
	expect( screen.getByText( '1.234,00 €' ) ).toBeTruthy();
	expect(
		screen.getByText( 'We reply within one business day.' )
	).toBeTruthy();
	expect(
		screen.getByLabelText( 'Attach the conversation summary' )
	).toBeTruthy();
} );

test( 'a guest fills name, address and consent, and the send carries the card', async () => {
	const track = vi.fn();
	window.linkerTrack = track;
	const { calls, fetcher } = route( [ state() ] );
	const { onSent } = card( fetcher );
	await guestDetails();
	expect( track ).not.toHaveBeenCalled();
	fireEvent.click( screen.getByRole( 'button', { name: 'Send inquiry' } ) );
	expect(
		await screen.findByText( 'Inquiry #123 · Inquiry received' )
	).toBeTruthy();
	expect( screen.getByText( 'View your inquiry' ) ).toHaveAttribute(
		'href',
		SENT.url
	);
	expect(
		screen.getByText( 'The team replies within one business day.' )
	).toBeTruthy();
	expect( onSent ).toHaveBeenCalledWith( SENT );
	expect( track.mock.calls ).toEqual( [
		[ 'generate_lead', { lead_surface: 'genie_inquiry' } ],
	] );
	const post = calls.find( ( call ) => 'POST' === call.method );
	expect( post?.body ).toEqual( {
		source: '7:2',
		'cf-turnstile-response': 'native-test-response',
		name: 'Maria Weber',
		email: 'maria@example.test',
		company: '',
		message: 'We need two units this quarter.',
		attach_summary: '1',
		lines: 'digest-1',
		website: '',
		consent: '1',
		locale: 'en',
	} );
} );

test( 'a signed-in customer is not asked for details', async () => {
	const { calls, fetcher } = route( [
		state( {
			account: {
				email: 'partner@example.test',
				name: 'Maria Weber',
				company: 'Weber Solar',
			},
		} ),
	] );
	card( fetcher );
	expect( await screen.findByText( 'SAJ H2-10K-T3' ) ).toBeTruthy();
	expect( screen.queryByLabelText( 'Name' ) ).toBeNull();
	expect( screen.queryByLabelText( 'Reply email' ) ).toBeNull();
	fireEvent.click( screen.getByRole( 'button', { name: 'Send inquiry' } ) );
	await screen.findByText( 'Inquiry #123 · Inquiry received' );
	const post = calls.find( ( call ) => 'POST' === call.method );
	expect( post?.body ).toMatchObject( {
		name: '',
		email: '',
		message: 'We need two units this quarter.',
		attach_summary: '1',
		lines: 'digest-1',
		consent: '',
	} );
} );

test( 'the summary switch off sends without the summary', async () => {
	const { calls, fetcher } = route( [ state() ] );
	card( fetcher );
	await guestDetails();
	fireEvent.click(
		screen.getByLabelText( 'Attach the conversation summary' )
	);
	fireEvent.click( screen.getByRole( 'button', { name: 'Send inquiry' } ) );
	await screen.findByText( 'Inquiry #123 · Inquiry received' );
	const post = calls.find( ( call ) => 'POST' === call.method );
	expect( post?.body?.attach_summary ).toBe( '' );
} );

test( 'an empty draft sends nothing and names the inquiry page', async () => {
	const { calls, fetcher } = route( [ state( { lines: [], message: '' } ) ] );
	card( fetcher );
	expect(
		await screen.findByText( 'No products in your solution draft.' )
	).toBeTruthy();
	expect(
		screen.getByText(
			'Add a product to your solution draft or write a message.'
		)
	).toBeTruthy();
	expect(
		screen
			.getByRole( 'button', { name: 'Send inquiry' } )
			.hasAttribute( 'disabled' )
	).toBe( true );
	expect(
		screen.getByRole( 'link', { name: 'Open the inquiry page' } )
	).toBeTruthy();
	expect( calls.some( ( call ) => 'POST' === call.method ) ).toBe( false );
} );

test( 'the card refuses a send without a name, an address or consent', async () => {
	const track = vi.fn();
	window.linkerTrack = track;
	const { calls, fetcher } = route( [ state() ] );
	card( fetcher );
	await screen.findByText( 'SAJ H2-10K-T3' );
	fireEvent.click( screen.getByRole( 'button', { name: 'Send inquiry' } ) );
	expect( await screen.findByText( 'Please add your name.' ) ).toBeTruthy();
	fireEvent.change( screen.getByLabelText( 'Name' ), {
		target: { value: 'Maria Weber' },
	} );
	fireEvent.click( screen.getByRole( 'button', { name: 'Send inquiry' } ) );
	expect(
		await screen.findByText(
			'Please add an email address we can reply to.'
		)
	).toBeTruthy();
	fireEvent.change( screen.getByLabelText( 'Reply email' ), {
		target: { value: 'maria@example.test' },
	} );
	fireEvent.click( screen.getByRole( 'button', { name: 'Send inquiry' } ) );
	expect(
		await screen.findByText(
			'Please agree to the use of your details for the reply.'
		)
	).toBeTruthy();
	expect( calls.some( ( call ) => 'POST' === call.method ) ).toBe( false );
	expect( track ).not.toHaveBeenCalled();
} );

test( 'a draft that changed is shown again and the send is refused once', async () => {
	const changed = state( {
		lines: [
			{
				product_id: 4108,
				name: 'SAJ H2-8K-T3',
				sku: 'H2-8K-T3',
				quantity: 1,
				price_html: '<span>999,00&nbsp;€</span>',
				url: 'https://de-linker.test/product/saj-h2-8k-t3/',
			},
		],
		linesDigest: 'digest-2',
	} );
	const { calls, fetcher } = route(
		[ state(), changed ],
		{ sent: false, code: 'linker_genie_inquiry_changed' },
		409
	);
	card( fetcher );
	await guestDetails();
	fireEvent.click( screen.getByRole( 'button', { name: 'Send inquiry' } ) );
	expect(
		await screen.findByText(
			'Your solution draft changed. Check the lines and send the inquiry again.'
		)
	).toBeTruthy();
	expect( screen.getByText( 'SAJ H2-8K-T3' ) ).toBeTruthy();
	expect( calls.filter( ( call ) => 'GET' === call.method ).length ).toBe(
		2
	);
} );

test( 'two invitations show a receipt only on the one the customer confirmed', async () => {
	const fetcher: typeof fetch = async ( url ) => {
		const query = new URLSearchParams( String( url ).split( '?' )[ 1 ] );
		const sent = query.get( 'tool_call_id' ) === 'call:B' ? SENT : null;
		return Response.json( wire( state( { sent } ) ) );
	};
	const invitations = [ 'call:A', 'call:B' ].map( ( toolCallId ) =>
		render(
			<InquiryCard
				inquiryUrl={ URL }
				nonce="n"
				locale="en"
				conversation={ 7 }
				toolCallId={ toolCallId }
				fetcher={ fetcher }
			/>
		)
	);
	const [ first, second ] = invitations.map( ( { container } ) =>
		within( container )
	);
	expect( await second.findByText( /Inquiry #123/ ) ).toBeVisible();
	expect( first.queryByText( /Inquiry #123/ ) ).toBeNull();
	expect(
		first.getByRole( 'button', { name: 'Send inquiry' } )
	).toBeVisible();
} );

test.each( [
	[ 'call:A', 0 ],
	[ 'call:B', 1 ],
] as const )(
	'after a conflict only the submitted invitation adopts its receipt when rereading %s',
	async ( toolCallId, receipts ) => {
		let submitted = false;
		const fetcher: typeof fetch = async ( url, init ) => {
			if ( init?.method === 'POST' ) {
				submitted = true;
				return Response.json(
					{ code: 'linker_genie_inquiry_changed' },
					{ status: 409 }
				);
			}
			const query = new URLSearchParams(
				String( url ).split( '?' )[ 1 ]
			);
			const sent =
				submitted && query.get( 'tool_call_id' ) === 'call:B'
					? SENT
					: null;
			return Response.json(
				wire(
					state( {
						sent,
						lines: submitted ? [] : state().lines,
						account: {
							name: 'Maria',
							email: SENT.email,
							company: '',
						},
					} )
				)
			);
		};
		const onSent = vi.fn();
		render(
			<InquiryCard
				inquiryUrl={ URL }
				nonce="n"
				locale="en"
				conversation={ 7 }
				toolCallId={ toolCallId }
				fetcher={ fetcher }
				onSent={ onSent }
			/>
		);
		await screen.findByText( 'SAJ H2-10K-T3' );
		fireEvent.click(
			screen.getByRole( 'button', { name: 'Send inquiry' } )
		);
		await waitFor( () =>
			expect( screen.queryByText( 'SAJ H2-10K-T3' ) ).toBeNull()
		);
		expect( screen.queryAllByText( /Inquiry #123/ ) ).toHaveLength(
			receipts
		);
		expect(
			screen.queryAllByText( /Your solution draft changed/ )
		).toHaveLength( 1 - receipts );
		expect( onSent ).toHaveBeenCalledTimes( receipts );
	}
);

test( 'a historical receipt displays without consuming another draft', async () => {
	const { fetcher } = route( [ state( { sent: SENT } ) ] );
	const onSent = vi.fn();
	card( fetcher, onSent );
	expect(
		await screen.findByText( 'Your inquiry is with the Linker team' )
	).toBeTruthy();
	expect(
		screen.getByText( 'Inquiry #123 · Inquiry received' )
	).toBeTruthy();
	expect( onSent ).not.toHaveBeenCalled();
} );

test( 'the same SKU keeps its own project on each line and after a draft change', async () => {
	const product = state().lines[ 0 ];
	const first = {
		...product,
		line_id: 'a',
		project: 'Roof · input revision 2',
	};
	const second = {
		...product,
		line_id: 'b',
		project: 'Garage · input revision 4',
	};
	const { calls, fetcher } = route(
		[
			state( { lines: [ first, second ] } ),
			state( { lines: [ second ], linesDigest: 'digest-2' } ),
		],
		{ sent: false, code: 'linker_genie_inquiry_changed' },
		409
	);
	card( fetcher );
	await guestDetails();
	expect( screen.getByText( first.project ) ).toBeVisible();
	expect( screen.getByText( second.project ) ).toBeVisible();
	expect( screen.getAllByText( product.name ) ).toHaveLength( 2 );
	fireEvent.click( screen.getByRole( 'button', { name: 'Send inquiry' } ) );
	await waitFor( () =>
		expect( screen.queryByText( first.project ) ).toBeNull()
	);
	expect( screen.getByText( second.project ) ).toBeVisible();
	expect( screen.getAllByText( product.name ) ).toHaveLength( 1 );
	expect(
		calls.find( ( call ) => 'POST' === call.method )?.body?.lines
	).toBe( 'digest-1' );
} );

test.each( [ '2 × ET\nBy 30 June', '' ] )(
	'opening the full page posts only the edited note %j and a preview nonce',
	async ( message ) => {
		const { fetcher, calls } = route( [
			state( { pageUrl: '/inquiry/' } ),
		] );
		const submit = vi
			.spyOn( HTMLFormElement.prototype, 'submit' )
			.mockImplementation( function ( this: HTMLFormElement ) {
				expect( this.method ).toBe( 'post' );
				expect( this.action ).toBe(
					window.location.origin + '/inquiry/'
				);
				expect( Object.fromEntries( new FormData( this ) ) ).toEqual( {
					linker_genie_message: message,
					linker_genie_prefill_nonce: 'card-only',
				} );
			} );
		try {
			card( fetcher );
			await guestDetails();
			fireEvent.change( screen.getByLabelText( 'Message' ), {
				target: { value: message },
			} );
			fireEvent.click(
				screen.getByLabelText( 'Attach the conversation summary' )
			);
			fireEvent.click(
				screen.getByRole( 'link', { name: 'Open the inquiry page' } )
			);
			expect( submit ).toHaveBeenCalledTimes( 1 );
			expect( calls.map( ( call ) => call.method ) ).toEqual( [ 'GET' ] );
		} finally {
			submit.mockRestore();
		}
	}
);
