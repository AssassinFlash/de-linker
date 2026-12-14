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
		const align = () => {
			if ( ! viewport.clientHeight ) {
				return;
			}
			const last = inner.lastElementChild;
			const end = viewport.scrollHeight - viewport.clientHeight;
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
		};
		function track() {
			if (
				viewport?.clientHeight &&
				Math.abs( viewport.scrollTop - position ) > 1
			) {
				stop();
			}
		}
		align();
		observer?.observe( viewport );
		observer?.observe( inner );
		viewport.addEventListener( 'scroll', track );
		return stop;
	}, [ question, failed ] );
	return content;
}
