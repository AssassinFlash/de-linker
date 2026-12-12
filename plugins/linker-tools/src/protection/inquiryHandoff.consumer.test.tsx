import {
	act,
	cleanup,
	fireEvent,
	render,
	screen,
} from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import { Surface } from '../genie/Surface';
import { readConfig } from '../genie/config';

afterEach( () => {
	cleanup();
	sessionStorage.clear();
	delete window.linkerFunctionalConsent;
	vi.unstubAllGlobals();
} );
it( 'keeps a failed first question on screen and never persists it under a different browser identity', async () => {
	const mount = document.createElement( 'div' );
	mount.dataset.requestPageUrl = '/proforma-request/';
	const config = readConfig( mount );
	let principal = 'a';
	window.linkerFunctionalConsent = () => true;
	const fetcher = vi.fn< typeof fetch >( async ( url ) => {
		if ( String( url ).endsWith( '/entry-context' ) ) {
			return Response.json( { scope: principal.repeat( 64 ) } );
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
		return new Response( '', { status: 429 } );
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
	render( <Surface config={ config } /> );
	act( () => {
		window.dispatchEvent(
			new CustomEvent( 'linker-genie-open', {
				detail: { message: 'Private project details' },
			} )
		);
	} );
	const link = await screen.findByRole( 'link', {
		name: 'Open inquiry form',
	} );
	expect( screen.getByText( 'Private project details' ) ).toBeVisible();
	principal = 'b';
	await act( async () => {
		fireEvent.click( link );
	} );
	expect( Object.values( sessionStorage ).join( ' ' ) ).not.toContain(
		'Private project details'
	);
} );
