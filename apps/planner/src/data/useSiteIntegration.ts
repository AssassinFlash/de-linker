import { savedSolutionId } from "../domain/savedSolution.ts";
import { projectBriefId } from "../domain/projectBrief.ts";
import { useEffect } from "react";
import {
	initialEnergyView,
	PLANNER_NAVIGATION,
	publicProjectView,
} from "./plannerLocation.ts";
import {
	armHashReveal,
	disarmHashReveal,
	measurePlannerChrome,
	revealHashTarget,
} from "./measurePlannerChrome.ts";
import { ENTRY_QUERY_KEYS, readEntryHints } from "../domain/entryHints.ts";
import { projectTitleSearch } from "./projectIndex.ts";
import { guidedInquiryRetry } from "./inquiryRecovery.ts";

const workspaceHashes = new Set([
	"#sc-project",
	"#sc-solar",
	"#sc-roof",
	"#sc-roof-plan",
	"#sc-energy",
	"#sc-system",
	"#sc-review",
	"#sc-preliminary-options",
	"#sc-preliminary-review",
	"#sc-map-roof-properties",
	"#sc-map-ring-properties",
	"#sc-map-feature-properties",
]);
/** Keep native Polylang destinations and the same owned project/result view.
 * Current-page credentials and arbitrary query/hash content never travel. */
export function projectLanguageUrl(
	href: string,
	current: string,
	id: string | null,
): string {
	const page = new URL(current);
	const target = new URL(href, page);
	if (
		target.origin !== page.origin ||
		!["http:", "https:"].includes(target.protocol)
	)
		return href;
	if (id !== null && !/^[a-f0-9]{32}$/.test(id))
		throw new Error("invalid_project_reference");
	if (id) target.searchParams.set("project", id);
	else target.searchParams.delete("project");
	target.searchParams.delete("projects");
	target.searchParams.delete("project_search");
	if (page.searchParams.get("projects") === "1") {
		target.searchParams.set("projects", "1");
		const query = projectTitleSearch(page.searchParams.get("project_search"));
		if (query) target.searchParams.set("project_search", query);
	}
	target.searchParams.delete("run");
	target.searchParams.delete("compare");
	target.searchParams.delete("energy_view");
	target.searchParams.delete("brief");
	target.searchParams.delete("guided");
	target.searchParams.delete("retry_revision");
	target.searchParams.delete("linker_inquiry_retry");
	for (const key of ENTRY_QUERY_KEYS) target.searchParams.delete(key);
	const saved = id === null ? savedSolutionId(page.searchParams) : null;
	if (saved !== null) target.searchParams.set("saved_solution", String(saved));
	const brief = id === null ? projectBriefId(page.searchParams) : null;
	if (brief !== null && brief !== "") target.searchParams.set("brief", brief);
	const publicView = id === null ? publicProjectView(page.searchParams) : null;
	if (publicView) target.searchParams.set("view", publicView);
	const hints = id === null ? readEntryHints(page.searchParams) : null;
	if (hints?.invalid) {
		for (const key of ENTRY_QUERY_KEYS) {
			if (key === "saved_solution") continue;
			for (const value of page.searchParams.getAll(key))
				target.searchParams.append(key, value);
		}
	} else if (hints)
		for (const [key, value] of Object.entries({
			home_selection: hints.home?.code ?? null,
			scope: hints.projectScope ?? null,
			application: hints.commercial ? "commercial" : null,
			goal: hints.commercialGoal ?? null,
			pv_kwp: hints.pvKw,
			annual_kwh: hints.annualKwh,
			phase: hints.phase,
			backup: hints.backup,
			plz: hints.postalCode,
			step: hints.roof ? "roof" : hints.equipment ? "equipment" : null,
			product_id: hints.productId,
		}))
			if (value !== null) target.searchParams.set(key, String(value));
	if (!id && page.searchParams.get("compare") === "preliminary")
		target.searchParams.set("compare", "preliminary");
	target.hash =
		id === null &&
		["#sc-preliminary-options", "#sc-project"].includes(page.hash)
			? page.hash
			: "";
	if (id && page.searchParams.get("project") === id) {
		if (page.searchParams.get("guided") === "inquiry")
			target.searchParams.set("guided", "inquiry");
		const view = page.searchParams.get("energy_view");
		if (view && initialEnergyView(page) === view)
			target.searchParams.set("energy_view", view);
		const run = page.searchParams.get("run");
		if (run && /^[a-f0-9]{32}$/.test(run)) target.searchParams.set("run", run);
		const comparison = page.searchParams.get("compare");
		if (
			comparison &&
			/^[a-f0-9]{32},[a-f0-9]{32}$/.test(comparison) &&
			comparison.slice(0, 32) !== comparison.slice(33)
		) {
			target.searchParams.delete("run");
			target.searchParams.set("compare", comparison);
		}
		const retry = guidedInquiryRetry(page);
		if (retry && target.searchParams.has("run")) {
			target.searchParams.set("retry_revision", String(retry.revision));
			if (retry.handle !== null)
				target.searchParams.set("linker_inquiry_retry", retry.handle);
		}
		if (workspaceHashes.has(page.hash)) target.hash = page.hash;
		else if (
			!page.hash &&
			!(run && /^[a-f0-9]{32}$/.test(run)) &&
			page.searchParams.getAll("step").length === 1 &&
			(page.searchParams.get("step") === "roof" ||
				page.searchParams.get("step") === "equipment")
		)
			target.hash =
				page.searchParams.get("step") === "equipment"
					? "#sc-system"
					: "#sc-solar";
	}
	return target.href;
}

/** Native site chrome stays owned by LC; this app adapts to its live geometry. */
export function useSiteIntegration(projectId: string | null): void {
	useEffect(() => {
		const root = document.querySelector<HTMLElement>("[data-linker-planner]");
		if (!root) return;
		const header = document.getElementById("lc-header");
		armHashReveal();
		const measure = () => {
			measurePlannerChrome(root);
			revealHashTarget(root);
		};
		const observer = new ResizeObserver(measure);
		if (header) observer.observe(header);
		measure();
		const disarm = () => disarmHashReveal();
		window.addEventListener("wheel", disarm, { passive: true });
		window.addEventListener("touchstart", disarm, { passive: true });
		const originals = new Map<HTMLAnchorElement, string>();
		const updateLinks = () => {
			for (const link of document.querySelectorAll<HTMLAnchorElement>(
				"header a[hreflang][lang], footer a[hreflang][lang]",
			)) {
				const href = link.getAttribute("href");
				if (href === null || originals.has(link)) continue;
				originals.set(link, href);
			}

			for (const [link, href] of originals)
				link.href = projectLanguageUrl(href, location.href, projectId);
		};
		updateLinks();
		document.addEventListener("DOMContentLoaded", updateLinks);
		window.addEventListener(PLANNER_NAVIGATION, updateLinks);
		window.addEventListener("hashchange", updateLinks);
		window.addEventListener("popstate", updateLinks);
		// A native language-link click also covers links updated by a nested view.
		document.addEventListener("click", updateLinks, true);
		return () => {
			document.removeEventListener("DOMContentLoaded", updateLinks);
			window.removeEventListener(PLANNER_NAVIGATION, updateLinks);
			window.removeEventListener("hashchange", updateLinks);
			window.removeEventListener("popstate", updateLinks);
			window.removeEventListener("wheel", disarm);
			window.removeEventListener("touchstart", disarm);
			document.removeEventListener("click", updateLinks, true);
			observer.disconnect();
			root.style.removeProperty("--sc-header-height");
			for (const [link, href] of originals) link.setAttribute("href", href);
		};
	}, [projectId]);
}
