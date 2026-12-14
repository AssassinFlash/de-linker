import { useLayoutEffect, useRef } from '@wordpress/element';

/**
 * Follow a new turn until its answer fills the viewport or the reader scrolls.
 *
 * @param question Stable question ID across streamed parts and tool results.
 * @param failed   Whether the interruption notice owns the viewport.
 */
export function useReplyPosition(
	question: string | undefined,
	failed: boolean
) {
	const content = useRef< HTMLDivElement >( null );
	useLayoutEffect( () => {
		const inner = content.current;
		const viewport = inner?.parentElement;
		// Retry owns the interruption notice and its recovery actions.
		if ( ! inner || ! viewport || ! question || failed ) {
			return;
		}
		let position = viewport.scrollTop;
		let end = 0;
		const align = () => {
			if ( ! viewport.clientHeight ) {
				return;
			}
			const last = inner.lastElementChild;
			end = viewport.scrollHeight - viewport.clientHeight;
			let target = end;
			if ( last?.classList.contains( 'g-turn-ai' ) ) {
				// Honor the scroll inset. The wider desktop container padding
				// would leave a cropped strip of the previous question.
				const inset =
					parseFloat(
						getComputedStyle( viewport ).scrollPaddingTop
					) || 0;
				const start =
					viewport.scrollTop +
					last.getBoundingClientRect().top -
					viewport.getBoundingClientRect().top -
					inset;
				target = Math.min( start, end );
			}
			viewport.scrollTop = target;
			position = viewport.scrollTop;
		};
		const observer = window.ResizeObserver
			? new window.ResizeObserver( align )
			: undefined;
		const stop = () => {
			observer?.disconnect();
			viewport.removeEventListener( 'scroll', track );
			viewport.removeEventListener( 'wheel', interact );
			viewport.removeEventListener( 'touchmove', interact );
		};
		// A gesture can arrive in the same frame as the next text chunk.
		// Yield before the observer can move the reader back to the answer.
		const interact = ( event: WheelEvent | TouchEvent ) => {
			if ( 'deltaY' in event ) {
				if ( event.ctrlKey || ! event.deltaY ) {
					return;
				}
				if (
					event.deltaY < 0
						? viewport.scrollTop <= 0
						: viewport.scrollTop >= end
				) {
					return;
				}
			}
			if ( end > 0 ) {
				stop();
			}
		};
		function track() {
			// Removing the thinking notice can clamp the scroll offset. The
			// browser may restore it when cards arrive, before ResizeObserver
			// has aligned the new layout. Neither move came from the reader.
			if (
				viewport?.clientHeight &&
				Math.abs( viewport.scrollTop - position ) > 1 &&
				viewport.scrollHeight - viewport.clientHeight === end
			) {
				stop();
			}
		}
		align();
		observer?.observe( viewport );
		observer?.observe( inner );
		viewport.addEventListener( 'scroll', track );
		viewport.addEventListener( 'wheel', interact, { passive: true } );
		viewport.addEventListener( 'touchmove', interact, { passive: true } );
		return stop;
	}, [ question, failed ] );
	return content;
}
