import { useEffect, useRef, useState } from "react";
import type { SourceSlot } from "./landing";
import { canAutoOpen, shouldDock } from "./inquiryPrompt";
export type PopupTriggerReason =
	"exit_intent" | "scroll_depth" | "active_dwell" | "spec_interest" | "manual";

export type SideState = "docked" | "card" | "capture" | "done";
export function useInquiryPrompts(
	unavailable: boolean,
	hasOtherModalOpen: boolean,
	shortlistCount: number,
	externalOpenFullCounter: number,
) {
	const [scrollPct, setScrollPct] = useState(0);
	const [activeSecId, setActiveSecId] = useState<string>("top");

	const [sideState, setSideState] = useState<SideState>("docked");
	const [sideTriggerReason, setSideTriggerReason] =
		useState<PopupTriggerReason>("active_dwell");
	const sideAutoShownRef = useRef(false);

	const [fullModalOpen, setFullModalOpen] = useState(false);
	const [fullTriggerReason, setFullTriggerReason] =
		useState<PopupTriggerReason>("manual");
	const [fullSource, setFullSource] = useState<SourceSlot>("exit_modal");
	const exitAutoShownRef = useRef(false);

	useEffect(() => {
		if (externalOpenFullCounter > 0) {
			setFullSource("exit_modal");
			setFullTriggerReason("manual");
			setFullModalOpen(true);
		}
	}, [externalOpenFullCounter]);
	useEffect(() => {
		const chapterIds = [
			"top",
			"linker-standard",
			"einsatzfelder",
			"systemportfolio",
			"praxis",
			"projektkontakt",
		];
		let raf = 0;

		const updateScroll = () => {
			raf = 0;
			const docH = Math.max(
				1,
				document.documentElement.scrollHeight - window.innerHeight,
			);
			const pct = Math.min(
				100,
				Math.max(0, Math.round((window.scrollY / docH) * 100)),
			);
			setScrollPct(pct);

			let current = "top";
			for (const id of chapterIds) {
				const el = document.getElementById(id);
				if (!el) continue;
				const rect = el.getBoundingClientRect();
				if (rect.top <= window.innerHeight * 0.42) {
					current = id;
				}
			}
			setActiveSecId(current);

			const allowed = canAutoOpen();
			if (shouldDock(sideState, sideTriggerReason, allowed)) {
				setSideState("docked");
			}
			if (
				pct >= 46 &&
				pct < 84 &&
				allowed &&
				sideState === "docked" &&
				!sideAutoShownRef.current &&
				!unavailable &&
				!hasOtherModalOpen &&
				!fullModalOpen
			) {
				sideAutoShownRef.current = true;
				setSideTriggerReason("scroll_depth");
				setSideState("card");
			}
		};

		const onScroll = () => {
			if (!raf) raf = window.requestAnimationFrame(updateScroll);
		};
		window.addEventListener("scroll", onScroll, { passive: true });
		window.addEventListener("resize", onScroll);
		document.addEventListener("focusin", onScroll);
		updateScroll();
		return () => {
			window.removeEventListener("scroll", onScroll);
			window.removeEventListener("resize", onScroll);
			document.removeEventListener("focusin", onScroll);
			if (raf) window.cancelAnimationFrame(raf);
		};
	}, [
		unavailable,
		hasOtherModalOpen,
		fullModalOpen,
		sideState,
		sideTriggerReason,
	]);

	useEffect(() => {
		if (
			unavailable ||
			sideState !== "docked" ||
			sideAutoShownRef.current ||
			fullModalOpen ||
			hasOtherModalOpen
		)
			return;
		let last = Date.now();
		let accMs = 0;
		const iv = window.setInterval(() => {
			const now = Date.now();
			if (document.visibilityState === "visible") {
				accMs += now - last;
				const secs = Math.floor(accMs / 1000);

				if (
					secs >= 14 &&
					canAutoOpen() &&
					!sideAutoShownRef.current &&
					activeSecId !== "projektkontakt"
				) {
					sideAutoShownRef.current = true;
					setSideTriggerReason("active_dwell");
					setSideState("card");
				}
			}
			last = now;
		}, 500);

		return () => window.clearInterval(iv);
	}, [unavailable, hasOtherModalOpen, fullModalOpen, activeSecId, sideState]);

	const bootAtRef = useRef(Date.now());
	useEffect(() => {
		if (
			unavailable ||
			sideState === "capture" ||
			hasOtherModalOpen ||
			fullModalOpen ||
			exitAutoShownRef.current
		)
			return;
		const ARM_DELAY_MS = 4000;

		const triggerExit = (
			clientY: number,
			relatedTarget: EventTarget | null,
		) => {
			if (relatedTarget || clientY > 12) return;
			if (!canAutoOpen()) return;
			if (Date.now() - bootAtRef.current < ARM_DELAY_MS) return;
			if (exitAutoShownRef.current) return;

			exitAutoShownRef.current = true;
			setFullSource("exit_modal");
			setFullTriggerReason("exit_intent");
			setFullModalOpen(true);
		};

		const onMouseOut = (e: MouseEvent) =>
			triggerExit(e.clientY, e.relatedTarget);
		const onMouseLeave = (e: MouseEvent) => triggerExit(e.clientY, null);

		document.addEventListener("mouseout", onMouseOut);
		document.documentElement.addEventListener("mouseleave", onMouseLeave);
		return () => {
			document.removeEventListener("mouseout", onMouseOut);
			document.documentElement.removeEventListener("mouseleave", onMouseLeave);
		};
	}, [unavailable, hasOtherModalOpen, fullModalOpen, sideState]);

	useEffect(() => {
		if (
			shortlistCount >= 2 &&
			sideState === "docked" &&
			canAutoOpen() &&
			!sideAutoShownRef.current &&
			!unavailable &&
			!hasOtherModalOpen &&
			!fullModalOpen
		) {
			sideAutoShownRef.current = true;
			setSideTriggerReason("spec_interest");
			setSideState("card");
		}
	}, [
		shortlistCount,
		sideState,
		unavailable,
		hasOtherModalOpen,
		fullModalOpen,
	]);
	useEffect(() => {
		if (sideState === "done" && !unavailable) setSideState("docked");
	}, [sideState, unavailable]);
	return {
		scrollPct,
		activeSecId,
		sideState,
		setSideState,
		sideTriggerReason,
		fullModalOpen,
		fullTriggerReason,
		fullSource,
		showCard() {
			setSideTriggerReason("manual");
			setSideState("card");
		},
		expandCard() {
			setSideState("docked");
			setFullSource("side_card");
			setFullTriggerReason(sideTriggerReason);
			setFullModalOpen(true);
		},
		openContact() {
			setFullSource("concierge_popover");
			setFullTriggerReason("manual");
			setFullModalOpen(true);
		},
		closeModal() {
			setFullModalOpen(false);
		},
	};
}
