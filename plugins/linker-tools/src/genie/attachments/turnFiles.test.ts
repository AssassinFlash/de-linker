import { afterEach, expect, test, vi } from 'vitest';
import {
	keepJobFiles,
	keepPickedFile,
	readJobDraft,
	restorePickedFiles,
} from './turnFiles';

afterEach( () => vi.unstubAllGlobals() );

test( 'a guest can pick and send a file without opening IndexedDB or reading a previous journal', async () => {
	const file = {
		name: 'equipment.csv',
		type: 'text/csv' as const,
		data: 'c2Fq',
	};
	const open = vi.fn( () => {
		throw new Error( 'unexpected persistence' );
	} );
	vi.stubGlobal( 'indexedDB', { open } );
	const read = vi.spyOn( Storage.prototype, 'getItem' );
	await keepPickedFile( 'scope', file );
	await keepJobFiles( 'job', [ file ], Date.now() + 1000, 'SAJ', 'scope' );
	await restorePickedFiles( 'scope' );
	expect( await readJobDraft( 'job' ) ).toBeUndefined();
	expect( open ).not.toHaveBeenCalled();
	expect( read ).not.toHaveBeenCalled();
} );
