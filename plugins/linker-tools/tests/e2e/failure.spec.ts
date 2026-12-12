/** Exercise the native streaming transport and the real Shadow DOM editor. */
import { expect, test } from '@playwright/test';
const story = '/iframe.html?id=genie-surface--english&viewMode=story';
const chunks = [
	{ type: 'start', messageId: 'answer-2' },
	{ type: 'text-start', id: 'text' },
	{ type: 'text-delta', id: 'text', delta: 'A hybrid inverter covers that.' },
	{ type: 'text-end', id: 'text' },
	{ type: 'finish' },
];
const events = ( frames: object[] ) =>
	frames
		.map( ( frame ) => 'data: ' + JSON.stringify( frame ) + '\n\n' )
		.join( '' );

for ( const mode of [ 'cut', 'unavailable', 'network' ] as const ) {
	test(
		mode +
			' preserves the prior card and retries the same message and file once',
		async ( { page } ) => {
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
			await page.route(
				'**/wp-json/linker/v1/genie/session-cap',
				( route ) =>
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
				expect( request.headers()[ 'x-linker-chat-cap' ] ).toBe(
					'signed'
				);
				requests.push( request.postDataJSON() );
				if ( requests.length === 1 ) {
					if ( mode === 'network' ) {
						return route.abort( 'failed' );
					}
					if ( mode === 'unavailable' ) {
						return route.fulfill( {
							status: 502,
							body: 'Backend unavailable',
						} );
					}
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
			await page.goto( story );
			await page
				.getByRole( 'button', { name: 'Open', exact: true } )
				.click();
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
			await expect( fault ).toBeVisible();
			await expect(
				page.getByRole( 'link', { name: 'CHS2-50K' } )
			).toBeVisible();
			await expect( page.locator( '.g-turn-user' ) ).toHaveCount( 2 );
			await editor.fill( 'Keep this next question' );
			await fault.getByRole( 'button', { name: 'Try again' } ).click();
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
