import {
	lazy,
	useCallback,
	useEffect,
	Suspense,
	useState,
	type ComponentProps,
} from "react";
import { isPvOnly, isStorageOnly } from "../../domain/energyScenario.ts";
import { hasPlant } from "../../domain/equipmentPlant.ts";
import { __ } from "../../i18n.ts";
import type { ProjectCalculation } from "../energy/calculation.ts";
import { SharedDcEnergy } from "./SharedDcEnergy.tsx";
import { EnergyDemand } from "./EnergyDemand.tsx";

const ProjectCalculations = lazy(
	() => import("../energy/ProjectCalculations.tsx"),
);

type Shared = Pick<
	ComponentProps<typeof SharedDcEnergy>,
	| "store"
	| "save"
	| "openEquipment"
	| "onValidity"
	| "registerProfileGuard"
	| "recoveryScopes"
	| "recoveryChecking"
	| "runs"
	| "moreRuns"
	| "submitted"
	| "start"
	| "generateComparison"
	| "operationError"
>;

/** Keep the standard estimate first. Calculations open only on request or a saved project link. */
export function ProjectEnergy(
	props: ProjectCalculation & {
		shared: Shared;
		mayLeave: () => boolean;
		compare: () => void;
		openDesign: () => void;
		sceneModuleUrl: string | null | undefined;
		flush: () => Promise<boolean>;
		onValidity: (valid: boolean) => void;
		coordinatesInvalid: boolean;
		modelsUnavailable: boolean;
	},
) {
	const {
		draft,
		client,
		session,
		route,
		operations,
		locale,
		recheck,
		active,
		blocked,
		shared,
		edit,
		mayLeave,
		onValidity,
		coordinatesInvalid,
		modelsUnavailable,
		compare,
		openDesign,
	} = props;
	const [valid, setValid] = useState(true);
	const reportValidity = useCallback(
		(value: boolean) => {
			setValid(value);
			onValidity(value);
		},
		[onValidity],
	);
	const inputs = draft.history.current;
	const disabled =
		blocked || operations.records.some((r) => r.resultId === null);
	const detail = route.view !== null;
	// A CSV and its mapping stay in this project's memory while the user
	// checks calculation settings. A direct result link never opens the form.
	const profilesActive = active && !detail;
	const [profilesOpened, setProfilesOpened] = useState(false);
	useEffect(() => {
		if (profilesActive) setProfilesOpened(true);
	}, [profilesActive]);
	const changeMode = () => {
		if (!mayLeave()) return;
		route.chooseView(detail ? null : "scenario");
	};
	const common = {
		draft,
		client,
		session,
		locale,
		recheck,
		edit,
		openDesign,
		active,
	};
	return (
		<div hidden={!active}>
			<div className="sc-actions">
				<button type="button" className="sc-button" onClick={changeMode}>
					{detail
						? __("Energy profile & CSV", "linker-tools")
						: __("Energy calculation", "linker-tools")}
				</button>
			</div>
			{detail && (
				<Suspense
					fallback={
						<p role="status">{__("Opening the project…", "linker-tools")}</p>
					}
				>
					<ProjectCalculations
						{...common}
						blocked={blocked || modelsUnavailable}
						route={route}
						operations={operations}
						flush={props.flush}
						onValidity={onValidity}
						openProfiles={changeMode}
						sceneModuleUrl={props.sceneModuleUrl}
					/>
				</Suspense>
			)}
			{(profilesActive || profilesOpened) && (
				<EnergyDemand
					key={draft.baseline.id + ":" + session.query_scope}
					active={profilesActive}
					coordinatesInvalid={coordinatesInvalid}
					projectId={draft.baseline.id}
					inputs={inputs}
					locale={locale}
					client={client}
					session={session}
					recheck={recheck}
					disabled={disabled || !profilesActive}
					edit={edit}
					modelsUnavailable={modelsUnavailable}
					compare={compare}
					onValidity={reportValidity}
				/>
			)}
			{!detail &&
				hasPlant(inputs) &&
				!isStorageOnly(inputs) &&
				!isPvOnly(inputs) && (
					<SharedDcEnergy
						{...common}
						{...shared}
						disabled={disabled || modelsUnavailable || !valid}
					/>
				)}
		</div>
	);
}
