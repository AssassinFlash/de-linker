import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { FileUIPart } from 'ai';
import {
	ACCEPT,
	prepare,
	MAX_FILES,
	MAX_TURN_BYTES,
} from './attachments/prepare';
import { startDictation, type DictationSession } from './shared/dictation';
import type { Locale } from './types';
import type { EntryMode } from './shared/entryDraft';

interface Pick {
	file: FileUIPart;
	size: number;
}
export interface Prompt {
	text: string;
	mode: EntryMode;
}

export function Composer( {
	visible,
	busy,
	send,
	locale,
	prompt,
}: {
	busy: boolean;
	send: ( text: string, files: FileUIPart[] ) => void;
	locale: Locale;
	prompt: Prompt;
	visible: boolean;
} ) {
	const [ text, setText ] = useState( '' );
	const [ files, setFiles ] = useState< Pick[] >( [] );
	const [ preparing, setPreparing ] = useState( false );
	const [ error, setError ] = useState( '' );
	const picker = useRef< HTMLInputElement >( null );
	const input = useRef< HTMLTextAreaElement >( null );
	const chooseButton = useRef< HTMLButtonElement >( null );
	const voice = useRef< DictationSession | null >( null );
	const [ listening, setListening ] = useState( false );
	useEffect( () => {
		if ( prompt.mode === 'compose' ) {
			input.current?.focus( { preventScroll: true } );
			return;
		}
		if ( prompt.text ) {
			setText( prompt.text );
		}
		if ( prompt.mode === 'voice' ) {
			const fail = () =>
				setError(
					__(
						'Voice input is unavailable. Type your question instead.',
						'linker-tools'
					)
				);
			voice.current = startDictation(
				window,
				locale,
				( value ) =>
					setText( ( prev ) => ( prev + ' ' + value ).trim() ),
				() => setListening( false ),
				fail
			);
			if ( ! voice.current ) {
				fail();
			}
			setListening( !! voice.current );
		} else {
			chooseButton.current?.focus( { preventScroll: true } );
		}
		return () => {
			voice.current?.stop();
			setListening( false );
		};
	}, [ prompt, locale ] );
	useEffect( () => {
		if ( ! visible ) {
			voice.current?.stop();
			setListening( false );
		}
	}, [ visible ] );
	async function choose( list: File[] ) {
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
	}
	const ready =
		! busy && ! preparing && ( !! text.trim() || files.length > 0 );
	const attach = __( 'Attach / CSV', 'linker-tools' );
	return (
		<footer className="g-foot">
			{ files.map( ( pick, index ) => (
				<button
					type="button"
					className="g-opt-btn"
					key={ index }
					disabled={ preparing }
					onClick={ () =>
						setFiles( files.filter( ( item ) => item !== pick ) )
					}
				>
					{ pick.file.filename } ×
				</button>
			) ) }
			{ error && (
				<div className="g-fault" role="alert">
					{ error }
				</div>
			) }
			{ listening && (
				<button
					type="button"
					className="g-opt-btn"
					onClick={ () => {
						voice.current?.stop();
						setListening( false );
					} }
				>
					{ __( 'Stop dictation', 'linker-tools' ) }
				</button>
			) }
			<form
				className="g-comp"
				onSubmit={ ( event ) => {
					event.preventDefault();
					if ( ! ready ) {
						return;
					}
					voice.current?.stop();
					setListening( false );
					send(
						text.trim(),
						files.map( ( pick ) => pick.file )
					);
					setText( '' );
					setFiles( [] );
					setError( '' );
				} }
			>
				<button
					type="button"
					ref={ chooseButton }
					className="g-attach-btn"
					disabled={ preparing }
					onClick={ () => picker.current?.click() }
				>
					+ { attach }
				</button>
				<input
					hidden
					type="file"
					ref={ picker }
					accept={ ACCEPT }
					multiple
					onChange={ ( event ) => {
						void choose(
							Array.from( event.currentTarget.files ?? [] )
						);
						event.currentTarget.value = '';
					} }
				/>
				<textarea
					rows={ 1 }
					ref={ input }
					maxLength={ 8000 }
					className="g-comp-in"
					aria-label={ __( 'Ask Genie', 'linker-tools' ) }
					placeholder={ __( 'Ask Genie', 'linker-tools' ) }
					value={ text }
					onChange={ ( event ) => setText( event.target.value ) }
					onKeyDown={ ( event ) => {
						if (
							event.key === 'Enter' &&
							! event.shiftKey &&
							! event.nativeEvent.isComposing
						) {
							event.preventDefault();
							event.currentTarget.form?.requestSubmit();
						}
					} }
				/>
				<button
					className="g-comp-btn"
					type="submit"
					disabled={ ! ready }
				>
					{ __( 'Send', 'linker-tools' ) } ↑
				</button>
			</form>
			<div className="g-legal">
				{ __(
					'You are chatting with AI. Check technical details against the datasheets.',
					'linker-tools'
				) }
			</div>
		</footer>
	);
}
