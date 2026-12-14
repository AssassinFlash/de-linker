import { motion, useIsPresent } from "framer-motion";
import {
	type KeyboardEvent,
	type ReactNode,
	useLayoutEffect,
	useRef,
} from "react";

interface Props {
	children: ReactNode;
	className: string;
	labelledBy: string;
	close: () => void;
	returnId?: string;
	testId?: string;
}

// Native modal focus excludes the background, but the browser toolbar is
// still in the tab order. Wrap only at the edges so embedded controls keep
// their own keyboard navigation and disabled/hidden form fields are skipped.
function wrapTab(event: KeyboardEvent<HTMLDialogElement>) {
	if (event.key !== "Tab" || event.defaultPrevented) return;
	const dialog = event.currentTarget;
	const stops = Array.from(
		dialog.querySelectorAll<HTMLElement>(
			"button, a[href], input, textarea, select, video[controls], iframe, [tabindex]",
		),
	).filter(
		(el) =>
			el.tabIndex >= 0 &&
			!el.matches(":disabled") &&
			!el.closest("[inert]") &&
			el.getClientRects().length &&
			getComputedStyle(el).visibility === "visible",
	);
	const first = stops[0];
	const last = stops.at(-1);
	if (
		event.target === dialog ||
		event.target === (event.shiftKey ? first : last)
	) {
		event.preventDefault();
		(event.shiftKey ? last : first)?.focus();
	}
}

export function LandingDialog({
	children,
	className,
	labelledBy,
	close,
	returnId,
	testId,
}: Props) {
	const ref = useRef<HTMLDialogElement>(null);
	const present = useIsPresent();
	useLayoutEffect(() => {
		const dialog = ref.current!;
		dialog.showModal();
		// A scrollable body can otherwise receive initial focus before its controls.
		dialog.querySelector("button")?.focus({ preventScroll: true });
		return () => {
			// Keep the rest of the page inert until the exit animation ends.
			// close() restores the original opener if it is still connected.
			dialog.close();
			// Opening from a transient panel removes its button. Wait until
			// the dialog is detached before focusing the remounted launcher.
			if (returnId)
				queueMicrotask(() => {
					if (document.activeElement === document.body)
						document.getElementById(returnId)?.focus({ preventScroll: true });
				});
		};
	}, [returnId]);
	return (
		<motion.dialog
			ref={ref}
			aria-modal="true"
			aria-labelledby={labelledBy}
			data-testid={testId}
			initial={{ opacity: 0 }}
			animate={{ opacity: 1 }}
			exit={{ opacity: 0 }}
			className={`lk-landing-dialog fixed inset-0 z-50 flex ${className}`}
			onCancel={(event) => {
				event.preventDefault();
				if (present) close();
			}}
			onKeyDownCapture={(event) => {
				if (!present) {
					event.preventDefault();
					event.stopPropagation();
				}
			}}
			onKeyDown={wrapTab}
			onClick={(event) => {
				if (present && event.currentTarget === event.target) close();
			}}
		>
			{children}
		</motion.dialog>
	);
}
