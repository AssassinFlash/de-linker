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
import type { GenieConfig } from './config';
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
	config,
	prompt,
}: {
	busy: boolean;
	send: ( text: string, files: FileUIPart[] ) => void;
	config: GenieConfig;
	prompt: Prompt;
	visible: boolean;
} ) {
	const { locale } = config;
	const [ text, setText ] = useState( '' );
	const [ files, setFiles ] = useState< Pick[] >( [] );
	const [ preparing, setPreparing ] = useState( false );
	const [ error, setError ] = useState( '' );
	const details = useRef< HTMLDetailsElement >( null );
	const picker = useRef< HTMLInputElement >( null );
	const input = useRef< HTMLTextAreaElement >( null );
	const chooseButton = useRef< HTMLButtonElement >( null );
	const voice = useRef< DictationSession | null >( null );
	const [ listening, setListening ] = useState( false );
	useEffect( () => {
		if ( prompt.mode === 'compose' ) {
			if ( config.surface === 'workspace' ) {
				input.current?.focus( { preventScroll: true } );
			}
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
	}, [ prompt, locale, config.surface ] );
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
			{ files.length > 0 && (
				<div className="g-picks">
					{ files.map( ( pick, index ) => (
						<button
							type="button"
							className="g-opt-btn"
							key={ index }
							disabled={ preparing }
							onClick={ () =>
								setFiles(
									files.filter( ( item ) => item !== pick )
								)
							}
						>
							{ pick.file.filename } ×
						</button>
					) ) }
				</div>
			) }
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
					// Restore the transcript before dispatch so progress, replies
					// and failures are visible even on a short landscape screen.
					if ( details.current?.open ) {
						details.current.open = false;
					}
					send(
						text.trim(),
						files.map( ( pick ) => pick.file )
					);
					setText( '' );
					setFiles( [] );
					setError( '' );
				} }
			>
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
				<button
					className="g-comp-btn"
					type="submit"
					disabled={ ! ready }
				>
					{ __( 'Send', 'linker-tools' ) } ↑
				</button>
			</form>
			<div className="g-legal">
				<span className="g-notice">
					{ __(
						'You are chatting with AI. Check technical details against the datasheets.',
						'linker-tools'
					) }
				</span>
				<Help config={ config } details={ details } />
			</div>
		</footer>
	);
}

function Help( {
	config,
	details,
}: {
	config: GenieConfig;
	details: React.RefObject< HTMLDetailsElement >;
} ) {
	const german = config.locale === 'de';
	useEffect( () => {
		const node = details.current;
		function escape( event: KeyboardEvent ) {
			if ( node?.open && event.key === 'Escape' ) {
				event.preventDefault();
				event.stopPropagation();
				node.open = false;
				node.querySelector( 'summary' )?.focus();
			}
		}
		// Opening a summary below the fold can scroll the workspace behind
		// the sticky site header. Only realign the short standalone page.
		const reveal = () => {
			if (
				node?.open &&
				window.matchMedia?.( '(max-height: 500px)' ).matches
			) {
				node.closest( '.g-ws' )?.scrollIntoView?.( {
					block: 'start',
					behavior: 'instant',
				} );
			}
		};
		node?.addEventListener( 'toggle', reveal );
		node?.addEventListener( 'keydown', escape );
		return () => {
			node?.removeEventListener( 'toggle', reveal );
			node?.removeEventListener( 'keydown', escape );
		};
	}, [ details ] );
	return (
		<details ref={ details } className="g-help">
			<summary>{ __( 'Help & privacy', 'linker-tools' ) }</summary>
			<nav>
				{ ! config.signedIn && config.accountUrl && (
					<a href={ config.accountUrl }>
						{ __( 'Sign in', 'linker-tools' ) }
					</a>
				) }
				{ ! config.signedIn && config.registerUrl && (
					<a href={ config.registerUrl }>
						{ __( 'Register', 'linker-tools' ) }
					</a>
				) }
				<a href={ german ? '/de/faq-dokumente/' : '/faq-download/' }>
					{ __( 'FAQ & Downloads', 'linker-tools' ) }
				</a>
				<a href={ german ? '/de/kontakt/' : '/contact/' }>
					{ __( 'Contact Linker', 'linker-tools' ) }
				</a>
				{ config.whatsappUrl && (
					<a
						href={ config.whatsappUrl }
						target="_blank"
						rel="noopener noreferrer"
					>
						WhatsApp
					</a>
				) }
				<a href="mailto:sales@de-linker.com">sales@de-linker.com</a>
				{ config.supportPhone && (
					<a
						href={
							'tel:' + config.supportPhone.replace( /\s/g, '' )
						}
					>
						{ config.supportPhone }
					</a>
				) }
				<a href={ german ? '/de/datenschutz/' : '/privacy-policy/' }>
					{ __( 'Privacy Policy', 'linker-tools' ) }
				</a>
			</nav>
		</details>
	);
}
