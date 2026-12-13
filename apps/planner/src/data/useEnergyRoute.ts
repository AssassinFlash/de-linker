import { useEffect, useState } from "react";
import type { PlannerClient } from "./PlannerClient.ts";
import type { Session } from "./protocol.ts";
import {
	energyLocation,
	replacePlannerLocation,
	PLANNER_NAVIGATION,
	type EnergyView,
} from "./plannerLocation.ts";
import { usePlanningRuns } from "./usePlanningRuns.ts";

/** The project owns both the quick estimate and the saved calculation URL. */
export function useEnergyRoute({
	projectId,
	session,
	client,
	recheck,
	active,
}: {
	projectId: string;
	session: Session;
	client: PlannerClient;
	recheck: () => void;
	active: boolean;
}) {
	const [view, setView] = useState(() =>
		energyLocation(new URL(window.location.href)),
	);
	const runs = usePlanningRuns({
		projectId,
		session,
		client,
		recheck,
		active:
			active &&
			(view === "runs" || view === "comparison" || view === "reports"),
		readSelected: view === "runs",
	});
	useEffect(() => {
		const sync = () => {
			const url = new URL(window.location.href);
			if (
				url.searchParams.get("project") !== projectId ||
				!client.isCurrentScope(session.query_scope)
			)
				return;
			setView(energyLocation(url));
		};
		window.addEventListener(PLANNER_NAVIGATION, sync);
		window.addEventListener("popstate", sync);
		return () => {
			window.removeEventListener(PLANNER_NAVIGATION, sync);
			window.removeEventListener("popstate", sync);
		};
	}, [projectId, session.query_scope, client]);
	function chooseView(next: EnergyView | null) {
		if (!client.isCurrentScope(session.query_scope)) return;
		const url = new URL(window.location.href);
		if (url.searchParams.get("project") !== projectId) return;
		url.hash = "sc-energy";
		if (next) url.searchParams.set("energy_view", next);
		else url.searchParams.delete("energy_view");
		url.searchParams.delete("run");
		if (next !== "comparison") url.searchParams.delete("compare");
		replacePlannerLocation(url);
	}
	return { view, chooseView, runs };
}
