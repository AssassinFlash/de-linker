// Desktop invitations must yield to a buyer's visible form or active input.
export function canAutoOpen() {
	if (!window.matchMedia("(min-width: 64rem)").matches) return false;
	for (const form of document.querySelectorAll(
		'form[data-lp-form="hero"], form[data-lp-form="desk"], form[data-lp-form="drawer"]',
	)) {
		const rect = form.getBoundingClientRect();
		if (
			form.contains(document.activeElement) ||
			(rect.width > 0 && rect.bottom > 0 && rect.top < window.innerHeight)
		)
			return false;
	}
	return true;
}

export function shouldDock(
	state: "docked" | "card" | "capture" | "done",
	trigger: string,
	allowed: boolean,
) {
	return !allowed && state === "card" && trigger !== "manual";
}
