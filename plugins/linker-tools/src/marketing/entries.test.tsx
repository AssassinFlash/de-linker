import {
	act,
	fireEvent,
	render,
	screen,
	waitFor,
} from '@testing-library/react';
import { afterEach, expect, test, vi } from 'vitest';
import { Surface } from '../genie/Surface';
import { readConfig } from '../genie/config';
import { bindMarketingEntries } from './entries';

let stop: () => void;
afterEach( () => {
	stop?.();
	document.body.innerHTML = '';
	vi.unstubAllGlobals();
	delete window.linkerFunctionalConsent;
} );
function setup() {
	const fetcher = vi.fn< typeof fetch >( async ( url ) => {
		if ( String( url ).endsWith( '/entry-context' ) ) {
			return Response.json( { scope: 'a'.repeat( 64 ) } );
		}
		if ( String( url ).endsWith( '/session-cap' ) ) {
			return Response.json( {
				conversation_id: 7,
				messages: [],
				stream_url: '/wp-json/linker/v1/genie/chat',
				cap: 'signed',
				expires_at: Date.now() / 1000 + 600,
			} );
		}
		return new Response(
			'data: {"type":"text-start","id":"t"}\n\ndata: {"type":"text-delta","id":"t","delta":"A grounded answer."}\n\ndata: {"type":"text-end","id":"t"}\n\ndata: {"type":"finish"}\n\ndata: [DONE]\n\n'
		);
	} );
	vi.stubGlobal( 'fetch', fetcher );
	vi.stubGlobal(
		'ResizeObserver',
		class {
			observe() {}
			unobserve() {}
			disconnect() {}
		}
	);
	document.body.innerHTML =
		'<section id="system-search"><textarea class="lk-dialog-prompt"></textarea><a href="/genie/" class="lk-send-btn">Send query</a><button data-linker-assistant-open="attach" disabled>Attach</button><button data-linker-assistant-open="voice">Voice</button></section>';
	const mount = document.createElement( 'div' );
	const config = readConfig( mount );
	render( <Surface config={ config } /> );
	stop = bindMarketingEntries( document, config );
	const send = () =>
		fireEvent.click( document.querySelector( '.lk-send-btn' )! );
	const source =
		document.querySelector< HTMLTextAreaElement >( '.lk-dialog-prompt' )!;
	const deliver = async () => {
		// Same dock routing as production; lazy script boot itself is a separate fixture.
		window.addEventListener( 'linker-genie-ask', forward );
	};
	function forward( event: Event ) {
		window.dispatchEvent(
			new CustomEvent( 'linker-genie-open', {
				detail: ( event as CustomEvent ).detail,
			} )
		);
	}
	window.addEventListener( 'linker-genie-ask', forward );
	const unbind = stop;
	stop = () => {
		unbind();
		window.removeEventListener( 'linker-genie-ask', forward );
	};
	return {
		fetcher,
		send,
		source,
		deliver,
		composer: () =>
			screen.getByRole< HTMLTextAreaElement >( 'textbox', {
				name: 'Ask Genie',
			} ),
	};
}
test( 'unlabelled marketing prompt adopts its trimmed placeholder as aria-label', () => {
	document.body.innerHTML =
		'<section id="system-search"><textarea class="lk-dialog-prompt" placeholder="Search outdoor cabinets, peak-shaving, or datasheets..."></textarea><a href="/genie/" class="lk-send-btn">Send query</a></section>';
	const mount = document.createElement( 'div' );
	stop = bindMarketingEntries( document, readConfig( mount ) );
	const prompt =
		document.querySelector< HTMLTextAreaElement >( '.lk-dialog-prompt' )!;
	expect( prompt.getAttribute( 'aria-label' ) ).toBe(
		'Search outdoor cabinets, peak-shaving, or datasheets'
	);
} );

test( 'a first visit can send from the page to the dock entirely in memory', async () => {
	delete window.linkerFunctionalConsent;
	const write = vi.spyOn( Storage.prototype, 'setItem' );
	const { source, send, fetcher } = setup();
	source.value = 'Which battery works with SAJ H2?';
	await act( async () => send() );
	await screen.findByText( 'A grounded answer.' );
	await waitFor( () =>
		expect(
			fetcher.mock.calls.filter( ( [ url ] ) =>
				String( url ).endsWith( '/chat' )
			)
		).toHaveLength( 1 )
	);
	expect( source.value ).toBe( '' );
	expect( write ).not.toHaveBeenCalled();
	expect( sessionStorage.length ).toBe( 0 );
} );
