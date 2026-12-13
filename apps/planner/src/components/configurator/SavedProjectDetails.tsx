import { Icon } from "../Icon.tsx";
import { lazy, Suspense, useCallback, useMemo, useState } from "react";
import type { Configuration } from "../../data/config.ts";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { JsonObject, Project, Session } from "../../data/protocol.ts";
import { restoreComparisonModels } from "../../domain/currentCalculation.ts";
import { __ } from "../../i18n.ts";
import { ViewportBoundary } from "../design/ViewportBoundary.tsx";
import { ProjectDetails } from "./ProjectDetails.tsx";
import { ProjectEquipment } from "./ProjectEquipment.tsx";

export function SavedProjectDetails({
	inputs,
	saved,
	config,
	client,
	session,
	comparisonInputs,
	equipmentFirst,
	edit,
	disabled,
	next,
	onValidity,
}: {
	inputs: JsonObject;
	saved: Project;
	config: Configuration;
	client: PlannerClient;
	session: Session;
	comparisonInputs: JsonObject | undefined;
	equipmentFirst: boolean;
	edit: (operation: (current: JsonObject) => JsonObject) => boolean;
	disabled: boolean;
	next: () => void;
	onValidity: (valid: boolean) => void;
}) {
	const [open, setOpen] = useState(false);
	const [valid, setValid] = useState(true);
	const [attempt, retry] = useState(0);
	const Routing = useMemo(
		() => lazy(() => import("../installation/ProjectRouting.tsx")),
		[attempt],
	);
	const validity = useCallback(
		(canLeave: boolean) => {
			setValid(canLeave);
			onValidity(canLeave);
		},
		[onValidity],
	);
	return (
		<ProjectDetails
			equipmentFirst={equipmentFirst}
			existingEquipment={
				<ProjectEquipment
					initiallyOpen={equipmentFirst}
					inputs={
						comparisonInputs
							? restoreComparisonModels(inputs, comparisonInputs)
							: inputs
					}
					client={client}
					scope={session.query_scope}
					disabled={disabled}
					edit={edit}
				/>
			}
			routing={
				<>
					<button
						type="button"
						className="sc-button sc-routing-toggle"
						disabled={!valid || disabled}
						aria-expanded={open}
						aria-controls="sc-project-routing"
						onClick={() => setOpen((value) => !value)}
					>
						<Icon name="route" />
						{__("Installation routing", "linker-tools")}
					</button>
					<div id="sc-project-routing" hidden={!open} inert={disabled}>
						{open && (
							<ViewportBoundary
								key={attempt}
								failure={__(
									"The saved inputs could not be loaded in this session.",
									"linker-tools",
								)}
								retryLabel={__("Try again", "linker-tools")}
								retry={() => retry((n) => n + 1)}
							>
								<Suspense
									fallback={
										<span role="status">
											{__("Opening your workspace…", "linker-tools")}
										</span>
									}
								>
									<Routing
										inputs={inputs}
										savedInputs={saved.inputs}
										savedRevision={saved.revision}
										client={client}
										session={session}
										projectId={saved.id}
										locale={config.locale}
										sceneModuleUrl={config.sceneModuleUrl ?? null}
										onValidity={validity}
										edit={edit}
									/>
								</Suspense>
							</ViewportBoundary>
						)}
					</div>
				</>
			}
			inputs={inputs}
			config={config}
			disabled={disabled}
			edit={edit}
			next={next}
		/>
	);
}
