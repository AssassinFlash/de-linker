import { useState } from "react";
import { usePlanningOperations } from "../src/data/usePlanningOperations.ts";
import { useEnergyRoute } from "../src/data/useEnergyRoute.ts";
import { confirmedBatteries } from "../src/components/energy/calculation.ts";
import { ProjectEnergy } from "../src/components/configurator/ProjectEnergy.tsx";

// Compile the lazy TSX graph before timing a DOM interaction. The browser fixture exercises the cold route.
await import("../src/components/energy/ProjectCalculations.tsx");

/** Controlled project boundary for the tests that simulate edits while the server replies. */
export function CalculationFixture(props) {
	const {
		draft,
		session,
		client,
		recheck,
		active,
		recoveryScopes,
		acknowledgeProject,
	} = props;
	const projectId = draft.baseline.id;
	useState(() => {
		const url = new URL(location.href);
		url.searchParams.set("project", projectId);
		if (!url.searchParams.has("energy_view") && !url.searchParams.has("run"))
			url.searchParams.set("energy_view", "scenario");
		url.hash = "sc-energy";
		window.history.replaceState(null, "", url);
		return projectId;
	});
	const route = useEnergyRoute({ projectId, session, client, recheck, active });
	const operations = usePlanningOperations({
		projectId,
		session,
		client,
		recheck,
		recoveryScopes,
		acknowledgeProject,
		confirmedBatteryIds: confirmedBatteries(draft.baseline.inputs),
	});
	return (
		<ProjectEnergy
			{...props}
			route={route}
			operations={operations}
			mayLeave={() => true}
			shared={{}}
		/>
	);
}
