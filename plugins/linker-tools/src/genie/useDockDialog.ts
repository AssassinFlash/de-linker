import { useCallback, useLayoutEffect, useRef } from '@wordpress/element';

interface DockState {
	visible: boolean;
	workspace: boolean;
	inset: number;
	loading: boolean;
	error: boolean;
}

// Keep the mounted dialog and its unsent draft across rotations and reopenings.
export function useDockDialog( {
	visible,
	workspace,
	inset,
	loading,
	error,
}: DockState ) {
	const opener = useRef< HTMLElement >();
	const dialog = useRef< HTMLDialogElement >( null );
	const dismiss = useRef< HTMLButtonElement >( null );
	const focusDock = useCallback( ( opened = false ) => {
		const panel = dialog.current;
		if ( ! opener.current || ! panel?.open ) {
			return;
		}
		const { activeElement, body } = panel.ownerDocument;
		// Late replies must not take focus from another field on the page.
		if (
			! opened &&
			activeElement !== opener.current &&
			activeElement !== body
		) {
			return;
		}
		const input =
			panel.querySelector< HTMLTextAreaElement >( '.g-comp-in' );
		( input ?? dismiss.current )?.focus( { preventScroll: true } );
	}, [] );
	const available = visible && ! workspace;
	const allowModal = ! inset;
	useLayoutEffect( () => {
		const panel = dialog.current;
		if ( ! available || ! panel ) {
			return;
		}
		const media = window.matchMedia?.( '(max-width: 859px)' );
		const present = () => {
			const modal = allowModal && media?.matches && !! panel.showModal;
			if ( panel.open && panel.matches( ':modal' ) === !! modal ) {
				return;
			}
			const held = panel.querySelector< HTMLElement >( ':focus' );
			if ( panel.open ) {
				panel.close?.();
			}
			if ( modal ) {
				panel.showModal();
			} else {
				panel.setAttribute( 'open', '' );
			}
			// showModal() can focus the first header link inside the shadow root.
			// Restore editing position and any other control the visitor chose.
			if ( held?.isConnected ) {
				held.focus( { preventScroll: true } );
			} else {
				focusDock( !! modal );
			}
		};
		present();
		media?.addEventListener( 'change', present );
		return () => media?.removeEventListener( 'change', present );
	}, [ available, allowModal, focusDock ] );
	useLayoutEffect( () => {
		const panel = dialog.current;
		if ( ! available || ! panel ) {
			return;
		}
		return () => {
			panel.close?.();
			panel.removeAttribute( 'open' );
		};
	}, [ available ] );
	useLayoutEffect( () => {
		if ( available ) {
			focusDock();
		}
	}, [ available, loading, error, focusDock ] );
	function closeDock() {
		const panel = dialog.current;
		const active = panel?.ownerDocument.activeElement;
		const restore =
			! active ||
			active === panel?.ownerDocument.body ||
			panel?.matches( ':focus-within' );
		panel?.close?.();
		if ( restore && opener.current?.isConnected ) {
			opener.current.focus( { preventScroll: true } );
		}
		opener.current = undefined;
	}
	return { dialog, opener, dismiss, focusDock, closeDock };
}
