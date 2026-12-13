import { isDirty, sameJson } from "../../domain/draft.ts";
import { __ } from "../../i18n.ts";
import { WeatherSetup } from "./WeatherSetup.tsx";
import { PvSetup } from "./PvSetup.tsx";
import { PvgisReferenceSetup } from "./PvgisReferenceSetup.tsx";
import { DirectBeamSetup } from "./DirectBeamSetup.tsx";
import {
	DIRECT_BEAM_TASK,
	compileDirectBeam,
	directBeamDraft,
} from "../../domain/directBeam.ts";
import { readDirectBeamLimits } from "../../data/directBeamResult.ts";
import { GeometricPvSetup } from "./GeometricPvSetup.tsx";
import {
	GEOMETRIC_PV_TASK,
	compileGeometricPv,
	geometricPvDraft,
} from "../../domain/geometricPv.ts";
import {
	PVGIS_REFERENCE_TASK,
	KNOWN_PV_MODEL,
	referenceSite,
	referencePrepared,
	referenceDraft,
	referenceRoof,
} from "../../domain/pvgisReference.ts";
import {
	compileWeather,
	compilePv,
	checkPvWeather,
	readSolarSetup,
} from "../../domain/solarSetup.ts";

import type { CalculationPanel } from "./calculation.ts";
export function SourcePreparation({
	view,
	draft,
	session,
	client,
	locale,
	active,
	blocked,
	syntaxValid,
	edit,
	route,
	submit,
	setError,
	openDesign,
	setBeamValid,
	weatherValid,
	setWeatherValid,
	pvValid,
	setPvValid,
}: CalculationPanel & {
	openDesign: (() => void) | undefined;
	setBeamValid: (valid: boolean) => void;
	weatherValid: boolean;
	setWeatherValid: (valid: boolean) => void;
	pvValid: boolean;
	setPvValid: (valid: boolean) => void;
}) {
	const { chooseView } = route;
	const actionsDisabled = blocked || !syntaxValid;
	const common = { draft, edit, locale, disabled: blocked, actionsDisabled };
	async function startSolar(
		path:
			| "runs/weather"
			| "runs/pv"
			| "runs/pvgis-reference"
			| "runs/direct-beam"
			| "runs/geometric-pv",
	) {
		if (
			actionsDisabled ||
			isDirty(draft) ||
			!client.isCurrentScope(session.query_scope)
		)
			return;
		try {
			const inputs = draft.baseline.inputs;
			const setup =
				path === "runs/pvgis-reference" ||
				path === "runs/geometric-pv" ||
				path === "runs/direct-beam"
					? null
					: readSolarSetup(inputs);
			if (path === "runs/geometric-pv") {
				if (
					session.runtime.models.geometric_pv_generation !== GEOMETRIC_PV_TASK
				)
					return;
				compileGeometricPv(geometricPvDraft(inputs), inputs.geometry);
			} else if (path === "runs/direct-beam") {
				if (session.runtime.models.direct_beam_visibility !== DIRECT_BEAM_TASK)
					return;
				const limits = readDirectBeamLimits(
					session.runtime.limits.direct_beam_visibility,
				);
				compileDirectBeam(directBeamDraft(inputs), limits);
			} else if (path === "runs/pvgis-reference") {
				if (
					session.runtime.models.pvgis_roof_reference !== PVGIS_REFERENCE_TASK
				)
					return;
				if (!referencePrepared(inputs)) return;
				if (referenceDraft(inputs).model === KNOWN_PV_MODEL) {
					referenceSite(inputs);
				} else referenceRoof(inputs);
			} else if (path === "runs/weather" && setup) {
				if (
					!sameJson(compileWeather(setup.weather), inputs.weather_acquisition)
				)
					return;
			} else if (setup) {
				if (
					!sameJson(compilePv(setup.pv, inputs.geometry), inputs.pv_generation)
				)
					return;
				checkPvWeather(inputs);
			}

			await submit(path);
		} catch (cause) {
			if (client.isCurrentScope(session.query_scope)) setError(cause);
		}
	}
	return (
		<>
			<div hidden={view !== "direct-beam"}>
				<DirectBeamSetup
					{...common}
					session={session}
					client={client}
					active={active && view === "direct-beam"}
					onValidity={setBeamValid}
					start={() => void startSolar("runs/direct-beam")}
					openWeather={() => chooseView("weather")}
					openDesign={openDesign}
				/>
			</div>
			<div hidden={view !== "weather"}>
				<WeatherSetup
					{...common}
					valid={weatherValid}
					onValidity={setWeatherValid}
					onError={setError}
					start={() => void startSolar("runs/weather")}
				/>
			</div>
			<div
				hidden={
					view !== "pv" && view !== "pvgis-reference" && view !== "geometric-pv"
				}
			>
				<div
					className="sc-energy-switch sc-energy-sections"
					role="group"
					aria-label={__("PV generation method", "linker-tools")}
				>
					<button
						className="sc-button"
						type="button"
						aria-pressed={view === "pv"}
						onClick={() => chooseView("pv")}
					>
						{__("Weather-based PV reference", "linker-tools")}
					</button>
					<button
						className="sc-button"
						type="button"
						aria-pressed={view === "pvgis-reference"}
						onClick={() => chooseView("pvgis-reference")}
					>
						{__("PVGIS annual AC reference", "linker-tools")}
					</button>
					<button
						className="sc-button"
						type="button"
						aria-pressed={view === "geometric-pv"}
						onClick={() => chooseView("geometric-pv")}
					>
						{__("PV reference with roof shading", "linker-tools")}
					</button>
				</div>
				{view === "geometric-pv" ? (
					<GeometricPvSetup
						{...common}
						session={session}
						client={client}
						active={active && view === "geometric-pv"}
						onValidity={setPvValid}
						start={() => void startSolar("runs/geometric-pv")}
						openDesign={openDesign}
						openWeather={() => chooseView("weather")}
					/>
				) : view === "pvgis-reference" ? (
					<PvgisReferenceSetup
						{...common}
						onValidity={setPvValid}
						start={() => void startSolar("runs/pvgis-reference")}
						openDesign={openDesign}
						supported={
							session.runtime.models.pvgis_roof_reference ===
							PVGIS_REFERENCE_TASK
						}
					/>
				) : (
					<PvSetup
						{...common}
						valid={pvValid}
						onValidity={setPvValid}
						onError={setError}
						start={() => void startSolar("runs/pv")}
						openDesign={openDesign}
					/>
				)}
			</div>
		</>
	);
}
