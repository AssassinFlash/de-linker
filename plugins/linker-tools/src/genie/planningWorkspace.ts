import type { PageContext } from './api/turn';
import type { GenieConfig } from './config';
import { genieFetch } from './api/restFetch';
import { resourceFetch } from '../protection/request';

const reference =
	/^#planning=([a-f0-9]{32})\.([1-9][0-9]{0,15})\.([01])((?:\.[a-f0-9]{32}){0,2})$/;

/**
 * Carry public references only. The planner reads the report again for the current owner.
 *
 * @param workspace Workspace link for the active language.
 * @param page      The planner opener's page.
 */
export function expansionUrl( workspace: string, page: PageContext ) {
	if ( ! page.planning_project_id ) {
		return workspace;
	}
	const target = new URL( workspace, window.location.href );
	if ( target.origin !== window.location.origin ) {
		return workspace;
	}
	const fields = [
		page.planning_project_id,
		page.planning_revision,
		page.planning_unsaved ? 1 : 0,
		...( page.planning_run_ids ?? [] ),
	];
	target.hash = 'planning=' + fields.join( '.' );
	return reference.test( target.hash ) ? target.href : workspace;
}

/**
 * Read a single expansion on arrival. Do not keep the reference on the chat URL.
 *
 * @param url  Destination URL.
 * @param page Normal workspace context.
 */
export function planningPage( url: URL, page: PageContext ): PageContext {
	const match = reference.exec( url.hash );
	if ( ! match || url.searchParams.has( 'q' ) ) {
		return page;
	}
	const revision = Number( match[ 2 ] );
	const runs = match[ 4 ].split( '.' ).slice( 1 );
	if (
		! Number.isSafeInteger( revision ) ||
		new Set( runs ).size !== runs.length
	) {
		return page;
	}
	return {
		...page,
		planning_project_id: match[ 1 ],
		planning_revision: revision,
		planning_unsaved: match[ 3 ] === '1',
		planning_run_ids: runs,
	};
}

/**
 * Bind the reference to this browser without creating, transferring or claiming a project.
 *
 * @param config The workspace's native REST settings.
 */
export async function existingPlannerNonce(
	config: GenieConfig
): Promise< string > {
	const url = new URL(
		config.restUrl + 'linker/v1/planner/bootstrap',
		window.location.href
	);
	if ( url.origin !== window.location.origin ) {
		throw new Error( 'Invalid planner origin' );
	}
	const response = await resourceFetch( genieFetch, url.href, {
		method: 'POST',
		credentials: 'same-origin',
		cache: 'no-store',
		headers: {
			'Content-Type': 'application/json',
			...( config.restNonce ? { 'X-WP-Nonce': config.restNonce } : {} ),
		},
		body: JSON.stringify( {
			schema_version: 1,
			existing_owner_only: true,
		} ),
	} );
	const state = response.ok ? await response.json() : null;
	if (
		state?.schema_version !== 1 ||
		state.cookie_confirmed !== true ||
		typeof state.nonce !== 'string' ||
		! /^[a-zA-Z0-9]{10}$/.test( state.nonce )
	) {
		throw new Error( 'Planner session unavailable' );
	}
	return state.nonce;
}
