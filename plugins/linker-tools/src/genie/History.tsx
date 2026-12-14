import {
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { GenieConfig } from './config';
import type { Session } from './transport';
import {
	deleteConversation,
	emailConversation,
	listConversations,
	selectConversation,
	type ConversationList,
	type EmailOutcome,
} from './api/turn';
import { EmailConversation } from './components/EmailConversation';

export function History( {
	closeRail,
	auth,
	config,
	busy,
	open,
	draft,
	reload,
	turns,
}: {
	auth: Session;
	config: GenieConfig;
	busy: boolean;
	open: boolean;
	closeRail: () => void;
	draft: Session[ 'draft' ];
	reload: ( id?: number ) => Promise< void >;
	turns: number;
} ) {
	const [ list, setList ] = useState< ConversationList >();
	const [ confirm, setConfirm ] = useState( 0 );
	const [ working, setWorking ] = useState( false );
	const [ error, setError ] = useState( false );
	const [ mail, setMail ] = useState<
		'idle' | 'form' | 'sending' | EmailOutcome
	>( 'idle' );
	const [ to, setTo ] = useState( '' );
	const { conversationsUrl: url, restNonce: nonce, locale } = config;
	const current = auth.conversation_id;
	const dismiss = useRef< HTMLButtonElement >( null );
	const wasOpen = useRef( false );
	useEffect( () => {
		if ( ! open ) {
			return;
		}
		const desktop = window.matchMedia?.( '(min-width: 980px)' );
		const reset = () => {
			if ( desktop?.matches ) {
				closeRail();
			}
		};
		desktop?.addEventListener( 'change', reset );
		reset();
		return () => desktop?.removeEventListener( 'change', reset );
	}, [ open, closeRail ] );
	useLayoutEffect( () => {
		if ( open ) {
			dismiss.current?.focus( { preventScroll: true } );
		} else if ( wasOpen.current ) {
			dismiss.current
				?.closest( '.g-ws' )
				?.querySelector< HTMLButtonElement >( '.g-head .g-ws-rail-btn' )
				?.focus( { preventScroll: true } );
		}
		wasOpen.current = open;
	}, [ open ] );
	useEffect( () => {
		const rail = dismiss.current?.closest( 'aside' );
		if ( ! open || ! rail ) {
			return;
		}
		const escape = ( event: KeyboardEvent ) => {
			if (
				event.key === 'Escape' &&
				! event.defaultPrevented &&
				! event.isComposing &&
				dismiss.current?.getClientRects().length
			) {
				event.preventDefault();
				closeRail();
			}
		};
		rail.addEventListener( 'keydown', escape );
		return () => rail.removeEventListener( 'keydown', escape );
	}, [ open, closeRail ] );
	useEffect( () => {
		if ( busy ) {
			return;
		}
		let live = true;
		void listConversations( url, nonce ).then( ( value ) => {
			if ( live ) {
				setList( value );
			}
		} );
		return () => {
			live = false;
		};
	}, [ busy, current, turns, url, nonce ] );
	async function select( id?: number, remove = false ) {
		setWorking( true );
		setError( false );
		try {
			const result =
				remove && id
					? await deleteConversation( url, nonce, id )
					: await selectConversation( url, nonce, id );
			setList( result );
			setConfirm( 0 );
			if ( ! remove || current === id ) {
				await reload( result.currentId );
			}
		} catch {
			setError( true );
		} finally {
			setWorking( false );
		}
	}
	async function email( address?: string, website = '' ) {
		setMail( 'sending' );
		const result = await emailConversation(
			url,
			nonce,
			current,
			locale,
			address,
			{ website }
		);
		setMail( result.outcome );
		setTo( result.to );
	}
	return (
		<aside className={ 'g-rail' + ( open ? '' : ' g-rail--closed' ) }>
			<div className="g-rail-route">
				<a
					className="g-rail-back"
					href={ locale === 'de' ? '/de/' : '/' }
				>
					← { __( 'Home', 'linker-tools' ) }
				</a>
				<span className="g-route-pill">Genie</span>
				<button
					type="button"
					className="g-ws-rail-btn g-tdel"
					ref={ dismiss }
					onClick={ closeRail }
				>
					{ __( 'Close', 'linker-tools' ) }
				</button>
			</div>
			<button
				type="button"
				className="g-new-btn"
				disabled={ busy || working }
				onClick={ () => select() }
			>
				+ { __( 'New conversation', 'linker-tools' ) }
			</button>
			<div className="g-rail-sec-lbl">
				{ __( 'Conversations', 'linker-tools' ) }
			</div>
			{ ( error || list?.ok === false ) && (
				<div className="g-fault" role="alert">
					{ __( 'Could not load conversations.', 'linker-tools' ) }
				</div>
			) }
			<div className="g-tlist">
				{ list?.conversations.slice( 0, 40 ).map( ( item ) => (
					<div
						key={ item.id }
						className={
							'g-titem' +
							( item.id === current ? ' g-titem--active' : '' )
						}
					>
						{ confirm === item.id ? (
							<>
								<span>
									{ __(
										'Delete this conversation?',
										'linker-tools'
									) }
								</span>
								<button
									type="button"
									className="g-tdel"
									disabled={ busy || working }
									onClick={ () => select( item.id, true ) }
								>
									{ __( 'Delete', 'linker-tools' ) }
								</button>
								<button
									type="button"
									className="g-tdel"
									onClick={ () => setConfirm( 0 ) }
								>
									{ __( 'Cancel', 'linker-tools' ) }
								</button>
							</>
						) : (
							<>
								<button
									type="button"
									className="g-titem-title"
									disabled={ busy || working }
									aria-current={ item.id === current }
									onClick={ () => select( item.id ) }
								>
									{ item.title }
									<span className="g-titem-meta">
										{ item.updated?.slice( 0, 10 ) }
									</span>
								</button>
								<button
									type="button"
									className="g-tdel"
									onClick={ () => setConfirm( item.id ) }
									aria-label={ sprintf(
										/* translators: %s is the conversation title. */
										__( 'Delete %s', 'linker-tools' ),
										item.title
									) }
								>
									×
								</button>
							</>
						) }
					</div>
				) ) }
			</div>
			<div className="g-draft-box">
				<a
					className="g-link"
					href={ locale === 'de' ? '/de/loesungsentwurf/' : '/cart/' }
				>
					{ __( 'Solution draft', 'linker-tools' ) } (
					{ draft.reduce( ( sum, item ) => sum + item.quantity, 0 ) })
					↗
				</a>
				{ draft.map( ( item ) => (
					<div className="g-draft-row" key={ item.product_id }>
						{ item.name || '#' + item.product_id }{ ' ' }
						<b>× { item.quantity }</b>
					</div>
				) ) }
			</div>
			{ turns > 0 && (
				<fieldset disabled={ busy || working }>
					<EmailConversation
						phase={ mail }
						to={ to }
						onStart={ () =>
							auth.email ? email() : setMail( 'form' )
						}
						onCancel={ () => setMail( 'idle' ) }
						onSend={ email }
					/>
				</fieldset>
			) }
		</aside>
	);
}
