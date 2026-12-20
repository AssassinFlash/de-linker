/** Exercise the native streaming transport and the real Shadow DOM editor. */
import { createHash } from 'node:crypto';
import { expect, test, type Page } from '@playwright/test';
const story = '/iframe.html?id=genie-surface--english&viewMode=story';
const reply = ( messageId: string ) => [
	{ type: 'start', messageId },
	{ type: 'text-start', id: 'text' },
	{ type: 'text-delta', id: 'text', delta: 'A hybrid inverter covers that.' },
	{ type: 'text-end', id: 'text' },
	{ type: 'finish' },
];
const events = ( frames: object[] ) =>
	frames
		.map( ( frame ) => 'data: ' + JSON.stringify( frame ) + '\n\n' )
		.join( '' );

async function interruptAndRetry(
	page: Page,
	mode: 'cut' | 'network' | 'unavailable' | 'different-reply'
) {
	const requests: {
		messages: {
			id: string;
			role: string;
			parts: {
				type: string;
				url?: string;
				filename?: string;
				text?: string;
			}[];
		}[];
	}[] = [];
	await page.route( '**/wp-json/linker/v1/genie/session-cap', ( route ) =>
		route.fulfill( {
			json: {
				cap: 'signed',
				conversation_id: 8,
				stream_url: '/wp-json/linker/v1/genie/chat',
				expires_at: Date.now() / 1000 + 600,
				messages: [
					{
						id: 'question-1',
						role: 'user',
						parts: [ { type: 'text', text: 'saj' } ],
					},
					{
						id: 'answer-1',
						role: 'assistant',
						parts: [
							{
								type: 'tool-search_ci_products',
								toolCallId: 'catalogue',
								state: 'output-available',
								input: {},
								output: {
									items: [
										{
											sku: 'SAJ',
											title: 'CHS2-50K',
											product_id: 1,
											url: '/product/chs2/',
										},
									],
								},
							},
						],
					},
				],
			},
		} )
	);
	await page.route( '**/wp-json/linker/v1/genie/chat', ( route ) => {
		const request = route.request();
		expect( request.headers()[ 'x-linker-chat-cap' ] ).toBe( 'signed' );
		requests.push( request.postDataJSON() );
		const question = requests.at( -1 )?.messages.at( -1 );
		expect( question?.role ).toBe( 'user' );

		if ( requests.length === 1 && mode === 'network' ) {
			return route.abort( 'failed' );
		}
		if ( requests.length === 1 && mode === 'unavailable' ) {
			return route.fulfill( {
				status: 502,
				body: 'Backend unavailable',
			} );
		}
		const chunks = reply(
			mode === 'different-reply'
				? 'answer-2'
				: 'genie-' +
						createHash( 'sha256' )
							.update( '8:' + question?.id )
							.digest( 'hex' )
							.slice( 0, 32 )
		);
		if ( requests.length === 1 ) {
			return route.fulfill( {
				contentType: 'text/event-stream',
				body: events( chunks.slice( 0, 3 ) ),
			} );
		}
		return route.fulfill( {
			contentType: 'text/event-stream',
			body: events( chunks ) + 'data: [DONE]\n\n',
		} );
	} );
	// The editor and upload flow are local. Storybook's optional preview font
	// must not turn a simulated transport failure into a real network wait.
	await page.route(
		/^https:\/\/fonts\.(?:googleapis|gstatic)\.com\//,
		( route ) => route.abort()
	);
	await page.goto( story, { waitUntil: 'domcontentloaded' } );
	await page.getByRole( 'button', { name: 'Open', exact: true } ).click();
	const editor = page.getByRole( 'textbox', { name: 'Ask Genie' } );
	await expect( editor ).toBeVisible();
	await expect(
		page.getByRole( 'link', { name: 'CHS2-50K' } )
	).toBeVisible();
	await editor.fill( 'Can you check this list?' );
	await page.locator( 'input[type=file]' ).setInputFiles( {
		name: 'parts.csv',
		mimeType: 'text/csv',
		buffer: Buffer.from( 'model,quantity\nCHS2,1' ),
	} );
	await expect(
		page.getByRole( 'button', { name: /parts.csv/ } )
	).toBeVisible();
	await page.locator( '.g-comp-btn' ).click();
	const fault = page.getByRole( 'alert' );
	if ( mode === 'different-reply' ) {
		await expect( fault ).toBeVisible();
	} else {
		// A transient stream cut is recovered once automatically. The explicit
		// fault remains the second-attempt fallback, so wait for either outcome.
		await expect(
			page.getByText( 'A hybrid inverter covers that.' )
		).toBeVisible();
	}
	await expect(
		page.getByRole( 'link', { name: 'CHS2-50K' } )
	).toBeVisible();
	await expect( page.locator( '.g-turn-user' ) ).toHaveCount( 2 );
	await editor.fill( 'Keep this next question' );
	if ( mode === 'different-reply' ) {
		await fault.getByRole( 'button', { name: 'Try again' } ).click();
	}
	return { fault, editor, requests };
}

test( 'A different reply cannot authorize a repeat upload', async ( {
	page,
} ) => {
	const { fault, editor, requests } = await interruptAndRetry(
		page,
		'different-reply'
	);
	await expect( fault ).toContainText( 'We could not confirm receipt.' );
	expect( requests ).toHaveLength( 1 );
	await expect( editor ).toHaveValue( 'Keep this next question' );
} );

for ( const mode of [ 'cut', 'unavailable', 'network' ] as const ) {
	test(
		mode +
			' preserves the prior card and retries the same message and file once',
		async ( { page } ) => {
			const { fault, editor, requests } = await interruptAndRetry(
				page,
				mode
			);
			await expect( fault ).toHaveCount( 0 );
			await expect(
				page.getByText( 'A hybrid inverter covers that.' )
			).toHaveCount( 1 );
			await expect( editor ).toHaveValue( 'Keep this next question' );
			expect( requests ).toHaveLength( 2 );
			expect( requests[ 1 ].messages.at( -1 ) ).toEqual(
				requests[ 0 ].messages.at( -1 )
			);
			expect( requests[ 1 ].messages.at( -1 )?.parts ).toEqual(
				expect.arrayContaining( [
					expect.objectContaining( {
						type: 'file',
						filename: 'parts.csv',
						url: expect.stringContaining( 'data:text/csv;base64,' ),
					} ),
				] )
			);
			await expect( page.locator( '.g-turn-user' ) ).toHaveCount( 2 );
			await page.getByRole( 'button', { name: 'Close' } ).click();
			await page
				.getByRole( 'button', { name: 'Open', exact: true } )
				.click();
			await expect(
				page.getByText( 'A hybrid inverter covers that.' )
			).toBeVisible();
			expect( requests ).toHaveLength( 2 );
		}
	);
}
