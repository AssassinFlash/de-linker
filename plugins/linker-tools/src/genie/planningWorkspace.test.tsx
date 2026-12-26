import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import { readConfig } from './config';
import { Surface } from './Surface';
import { expansionUrl, planningPage } from './planningWorkspace';

const report = {
	type: 'other',
	title: 'Private project',
	url: 'https://example.invalid/?title=private',
	planning_project_id: 'a'.repeat( 32 ),
	planning_revision: 8,
	planning_run_ids: [ 'b'.repeat( 32 ) ],
	planning_unsaved: false,
};
const page = { type: 'other' };
afterEach( () => {
	window.history.replaceState( null, '', '/' );
	vi.unstubAllGlobals();
} );

it( 'hands off only references to the same site and accepts only a valid planner selection', () => {
	const link = new URL( expansionUrl( '/de/genie/', report ) );
	expect( link.pathname ).toBe( '/de/genie/' );
	expect( link.search ).toBe( '' );
	expect( link.hash ).toBe(
		'#planning=' +
			report.planning_project_id +
			'.8.0.' +
			report.planning_run_ids[ 0 ]
	);
	expect( planningPage( link, page ) ).toEqual( {
		...report,
		title: undefined,
		url: undefined,
	} );
	expect( expansionUrl( '/genie/', page ) ).toBe( '/genie/' );
	expect( expansionUrl( 'https://example.invalid/', report ) ).toBe(
		'https://example.invalid/'
	);
	link.search = '?q=hello';
	expect( planningPage( link, page ) ).toBe( page );
	link.search = '';
	link.hash += '.' + report.planning_run_ids[ 0 ];
	expect( planningPage( link, page ) ).toBe( page );
} );

it( 'keeps the report through the loader open and detaches it on New conversation', async () => {
	const config = readConfig( document.createElement( 'div' ) );
	config.surface = 'workspace';
	config.conversationsUrl = '/wp-json/linker/v1/genie/conversations';
	window.history.replaceState( null, '', expansionUrl( '/genie/', report ) );
	const caps: RequestInit[] = [];
	const bootstrap: unknown[] = [];
	let current = 3;
	const fetcher = vi.fn< typeof fetch >( async ( url, init ) => {
		if ( String( url ).endsWith( '/planner/bootstrap' ) ) {
			bootstrap.push( init?.body );
			return Response.json( {
				schema_version: 1,
				cookie_confirmed: true,
				nonce: '1234567890',
			} );
		}
		if ( String( url ).endsWith( '/session-cap' ) ) {
			caps.push( init! );
			return Response.json( {
				conversation_id: current,
				cap: 'signed',
				expires_at: Date.now() / 1000 + 600,
				stream_url: '/wp-json/linker/v1/genie/chat',
				messages: [],
				email: '',
				draft: [],
			} );
		}
		if ( init?.method === 'POST' ) {
			current = 4;
		}
		return Response.json( {
			current_id: current,
			conversations: [
				{ id: current, title: 'Genie', updated: '2026-01-01' },
			],
		} );
	} );
	vi.stubGlobal( 'fetch', fetcher );
	vi.stubGlobal(
		'ResizeObserver',
		class {
			observe() {}
			disconnect() {}
			unobserve() {}
		}
	);
	window.addEventListener(
		'linker-genie-ready',
		() =>
			window.dispatchEvent(
				new CustomEvent( 'linker-genie-open', { detail: {} } )
			),
		{ once: true }
	);
	render( <Surface config={ config } /> );
	const next = await screen.findByRole( 'button', {
		name: /New conversation/,
	} );
	expect( caps ).toHaveLength( 1 );
	expect( bootstrap ).toHaveLength( 1 );
	expect( JSON.parse( String( bootstrap[ 0 ] ) ) ).toEqual( {
		schema_version: 1,
		existing_owner_only: true,
	} );

	expect( JSON.parse( String( caps[ 0 ].body ) ).page ).toMatchObject( {
		planning_project_id: report.planning_project_id,
		planning_revision: 8,
		planning_run_ids: report.planning_run_ids,
	} );
	expect(
		new Headers( caps[ 0 ].headers ).get( 'X-Linker-Planner-Nonce' )
	).toBe( '1234567890' );
	expect( window.location.hash ).toBe( '' );
	fireEvent.click( next );
	await waitFor( () => expect( caps ).toHaveLength( 2 ) );
	expect( JSON.parse( String( caps[ 1 ].body ) ).page ).not.toHaveProperty(
		'planning_project_id'
	);
	expect(
		new Headers( caps[ 1 ].headers ).has( 'X-Linker-Planner-Nonce' )
	).toBe( false );
} );
