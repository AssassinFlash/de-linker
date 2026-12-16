import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { FileUIPart } from 'ai';
import { prepare, MAX_FILES, MAX_TURN_BYTES } from './prepare';

interface Pick {
	file: FileUIPart & { filename: string };
	size: number;
}

/**
 * Prepare homepage and composer selections with the same limits.
 *
 * @param takeFiles Consume files from the current homepage action once.
 * @param setError  Present a preparation error in the active composer.
 */
export function useFilePicks(
	takeFiles: ( () => File[] ) | undefined,
	setError: ( message: string ) => void
) {
	const [ files, setFiles ] = useState< Pick[] >( [] );
	const [ preparing, setPreparing ] = useState( false );
	const choose = useCallback(
		async ( list: File[] ) => {
			if ( ! list.length ) {
				return;
			}
			setError( '' );
			setPreparing( true );
			try {
				if ( files.length + list.length > MAX_FILES ) {
					throw new Error( 'count' );
				}
				const picks = files.slice();
				for ( const file of list ) {
					const result = await prepare( file );
					if ( ! result.ok ) {
						throw new Error( result.reason );
					}
					const { name, type, data } = result.upload;
					picks.push( {
						file: {
							type: 'file',
							filename: name,
							mediaType: type,
							url: 'data:' + type + ';base64,' + data,
						},
						size: result.bytes,
					} );
				}
				if (
					picks.reduce( ( size, pick ) => size + pick.size, 0 ) >
					MAX_TURN_BYTES
				) {
					throw new Error( 'size' );
				}
				setFiles( picks );
			} catch {
				setError(
					__(
						'Choose up to 3 photos, PDFs or CSV/XLSX files, 14 MB in total.',
						'linker-tools'
					)
				);
			} finally {
				setPreparing( false );
			}
		},
		[ files, setError ]
	);
	useEffect( () => {
		if ( takeFiles && ! preparing ) {
			void choose( takeFiles() );
		}
	}, [ takeFiles, preparing, choose ] );
	return { files, setFiles, preparing, choose };
}
