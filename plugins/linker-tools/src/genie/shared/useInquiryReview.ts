import { useEffect, useRef } from '@wordpress/element';

/**
 * Start a new review at the items when the form is taller than the chat.
 *
 * @param revision Digest of the current draft, or empty outside an active review.
 */
export function useInquiryReview( revision: string ) {
	const card = useRef< HTMLElement >( null );
	useEffect( () => {
		const node = card.current;
		const stream = node?.closest< HTMLElement >( '.g-stream' );
		if ( ! revision || ! node || ! stream ) {
			return;
		}
		// The thread follows the last message as it grows. Let that layout
		// settle, then adjust just this viewport once. Never move keyboard focus.
		let frame = requestAnimationFrame( () => {
			frame = requestAnimationFrame( () => {
				const turns = stream.querySelectorAll(
					'.g-turn-ai, .g-turn-user'
				);
				const latest = turns[ turns.length - 1 ];
				if (
					! latest?.contains( node ) ||
					node.matches( ':focus-within' )
				) {
					return;
				}
				const top =
					node.getBoundingClientRect().top -
					stream.getBoundingClientRect().top;
				if ( top < 0 ) {
					stream.scrollTop += top - 8;
				}
			} );
		} );
		return () => cancelAnimationFrame( frame );
	}, [ revision ] );
	return card;
}
