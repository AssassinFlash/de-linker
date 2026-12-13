import type { Session } from "../../data/protocol.ts";
import type { EnergyView } from "../../data/plannerLocation.ts";
import { __ } from "../../i18n.ts";

export function CalculationNavigation({
	view,
	storageOnly,
	session,
	chooseView,
	showEquipment,
}: {
	view: EnergyView;
	storageOnly: boolean;
	session: Session;
	chooseView: (view: EnergyView) => void;
	showEquipment: () => void;
}) {
	return (
		<div
			className="sc-energy-switch sc-energy-sections"
			role="group"
			aria-label={__("Calculation workspace view", "linker-tools")}
		>
			<button
				className="sc-button"
				type="button"
				hidden={storageOnly}
				aria-pressed={view === "weather"}
				onClick={() => chooseView("weather")}
			>
				{__("Weather source", "linker-tools")}
			</button>
			<button
				className="sc-button"
				type="button"
				hidden={storageOnly}
				aria-pressed={
					view === "pv" || view === "pvgis-reference" || view === "geometric-pv"
				}
				onClick={() =>
					chooseView(
						view === "pvgis-reference" || view === "geometric-pv" ? view : "pv",
					)
				}
			>
				{__("PV generation", "linker-tools")}
			</button>
			<button
				className="sc-button"
				type="button"
				hidden={storageOnly}
				aria-pressed={view === "direct-beam"}
				onClick={() => chooseView("direct-beam")}
			>
				{__("Direct-beam visibility", "linker-tools")}
			</button>
			<button
				className="sc-button"
				type="button"
				aria-pressed={view === "scenario"}
				onClick={() => chooseView("scenario")}
			>
				{__("Scenario settings", "linker-tools")}
			</button>
			<button
				className="sc-button"
				type="button"
				aria-pressed={view === "equipment"}
				onClick={showEquipment}
			>
				{__("Equipment", "linker-tools")}
			</button>
			<button
				className="sc-button"
				type="button"
				aria-pressed={view === "comparison"}
				disabled={
					session.runtime.models.comparison !== "frozen_energy_comparison_v1"
				}
				onClick={() => chooseView("comparison")}
			>
				{__("Compare calculations", "linker-tools")}
			</button>
			<button
				className="sc-button"
				type="button"
				aria-pressed={view === "reports"}
				disabled={!session.runtime.models.report}
				onClick={() => chooseView("reports")}
			>
				{__("Planning report", "linker-tools")}
			</button>
			<button
				className="sc-button"
				type="button"
				aria-pressed={view === "runs"}
				onClick={() => chooseView("runs")}
			>
				{__("Saved calculations", "linker-tools")}
			</button>
		</div>
	);
}
