import {
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';

export function Retry( {
	retry,
	retryAt,
	checking,
	unconfirmed,
	inquiry,
}: {
	retry: () => void;
	retryAt?: number;
	checking?: boolean;
	unconfirmed?: boolean;
	inquiry?: React.ReactNode;
} ) {
	const notice = useRef< HTMLDivElement >( null );
	const [ elapsed, setElapsed ] = useState< number >();
	const waiting = !! retryAt && elapsed !== retryAt;
	useEffect( () => {
		if ( ! retryAt ) {
			return;
		}
		const timer = window.setTimeout(
			() => setElapsed( retryAt ),
			Math.max( 0, retryAt - Date.now() )
		);
		return () => window.clearTimeout( timer );
	}, [ retryAt ] );
	useLayoutEffect( () => {
		const content = notice.current?.parentElement;
		const thread = content?.closest< HTMLElement >( '.g-stream' );
		if ( ! content || ! thread ) {
			return;
		}

		// Resizing a short thread can emit scroll before ResizeObserver.
		// Only treat scrolls within the same layout as a change of reading position.
		let pinned = true;
		let width = 0;
		let height = 0;
		let total = 0;
		const align = () => {
			width = thread.clientWidth;
			height = thread.clientHeight;
			total = thread.scrollHeight;
			if ( pinned && height ) {
				thread.scrollTop = total;
			}
		};
		const track = () => {
			if (
				height &&
				width === thread.clientWidth &&
				height === thread.clientHeight &&
				total === thread.scrollHeight
			) {
				pinned = total - height - thread.scrollTop <= 1;
			}
		};
		align();
		const observer = window.ResizeObserver
			? new window.ResizeObserver( align )
			: undefined;
		observer?.observe( thread );
		observer?.observe( content );
		thread.addEventListener( 'scroll', track );
		return () => {
			observer?.disconnect();
			thread.removeEventListener( 'scroll', track );
		};
	}, [] );

	return (
		<div ref={ notice } className="g-fault" role="alert">
			{ waiting && (
				<span>
					{ __(
						'Please wait a minute before trying again.',
						'linker-tools'
					) }
				</span>
			) }
			{ ! retryAt && (
				<span>
					{ unconfirmed
						? __(
								'We could not confirm receipt. Please try again.',
								'linker-tools'
							)
						: __(
								'Connection interrupted. Your earlier replies are still here.',
								'linker-tools'
							) }
				</span>
			) }
			<button
				className="g-fault-btn"
				type="button"
				disabled={ checking || waiting }
				aria-busy={ checking }
				onClick={ retry }
			>
				{ __( 'Try again', 'linker-tools' ) }
			</button>
			{ inquiry }
		</div>
	);
}
