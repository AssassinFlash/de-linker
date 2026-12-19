import { useSavedProjects } from "./useSavedProjects.ts";
import { SavedProjects } from "./SavedProjects.tsx";
import { isPublicIntakeLocation } from "../data/publicIntake.ts";
import {
	lazy,
	Suspense,
	useCallback,
	useEffect,
	useRef,
	useState,
} from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import type { Configuration } from "../data/config.ts";
import type { PlannerClient } from "../data/PlannerClient.ts";
import type { CreationDestination, DraftStore } from "../data/DraftStore.ts";
import type { Project, Session } from "../data/protocol.ts";
import { ApiError } from "../data/protocol.ts";
import { readProject } from "../data/readProtocol.ts";
import { useSiteIntegration } from "../data/useSiteIntegration.ts";
import {
	guidedInquiryRetry,
	pendingInquiryRevision,
} from "../data/inquiryRecovery.ts";
import { recoveryScopes } from "../data/recoveryScopes.ts";
import { __ } from "../i18n.ts";
import { projectEquipmentScope } from "../domain/currentCalculation.ts";
import { needsPreliminaryComparison } from "./configurator/HomepageDemand.tsx";
import { NewProject } from "./NewProject.tsx";
import { projectBriefId } from "../domain/projectBrief.ts";
import { savedSolutionId } from "../domain/savedSolution.ts";
import {
	InquiryStages,
	ProjectHeading,
} from "./configurator/ProjectHeading.tsx";
import { Notice } from "./Notice.tsx";
import { ENTRY_QUERY_KEYS, readEntryHints } from "../domain/entryHints.ts";
import {
	PLANNER_NAVIGATION,
	publicProjectView,
	replacePlannerLocation,
} from "../data/plannerLocation.ts";
const ProjectBriefStart = lazy(() => import("./ProjectBriefStart.tsx"));
const SavedSolutionStart = lazy(() => import("./SavedSolutionStart.tsx"));
const ProjectWorkbench = lazy(
	() => import("./configurator/ProjectWorkbench.tsx"),
);
// Start loading the first saved-project view with the configurator shell. The
// promise is created only in the browser lifecycle so Node's test loader does
// not keep an unrelated module import alive while importing Workspace.
let preliminaryProjectModule:
	Promise<typeof import("./configurator/PreliminaryProject.tsx")> | undefined;
function loadPreliminaryProject() {
	return (preliminaryProjectModule ??=
		import("./configurator/PreliminaryProject.tsx"));
}
const PreliminaryProject = lazy(loadPreliminaryProject);

function currentEntryHints() {
	return readEntryHints(
		new URL(location.href).searchParams,
		__("Utility-scale storage", "linker-tools"),
	);
}

function currentProject(): string | null {
	const value = new URL(location.href).searchParams.get("project");
	return value && /^[a-f0-9]{32}$/.test(value) ? value : null;
}
function entryRoute(url: URL): string {
	if (url.hash) return url.hash.slice(1);
	if (url.searchParams.has("project")) return "";
	if (url.searchParams.get("projects") === "1") return "projects";
	if (publicProjectView(url.searchParams)) return "sc-project";
	const standaloneRetrofit =
		url.searchParams.get("scope") === "storage_addition" &&
		!ENTRY_QUERY_KEYS.some(
			(key) => key !== "scope" && url.searchParams.has(key),
		);
	return url.searchParams.get("compare") === "preliminary" || standaloneRetrofit
		? "sc-preliminary-options"
		: "";
}
function preliminaryRoute(route: string): boolean {
	return (
		route === "sc-preliminary-options" || route === "sc-preliminary-review"
	);
}
function currentGuidedRetryRevision(): number | null {
	return guidedInquiryRetry(new URL(location.href))?.revision ?? null;
}
export function Workspace({
	client,
	store,
	config,
	session,
	recheck,
	ensureSession,
}: {
	client: PlannerClient;
	store: DraftStore;
	config: Configuration;
	session: Session | null;
	ensureSession?: (() => Promise<Session>) | undefined;
	recheck: () => void;
}) {
	const scope = session?.query_scope ?? "";
	const [selected, setSelected] = useState<string | null>(currentProject);
	const projectIndex =
		new URL(location.href).searchParams.get("projects") === "1";
	const [opening, setOpening] = useState(false);
	const [newProjectOpen, setNewProjectOpen] = useState(false);
	const [route, setRoute] = useState(() => entryRoute(new URL(location.href)));
	const publicView = publicProjectView(new URL(location.href).searchParams);

	const [guidedRetryRevision, setGuidedRetryRevision] = useState(
		currentGuidedRetryRevision,
	);
	useEffect(() => {
		const update = () => setGuidedRetryRevision(currentGuidedRetryRevision());
		window.addEventListener(PLANNER_NAVIGATION, update);
		window.addEventListener("popstate", update);
		return () => {
			window.removeEventListener(PLANNER_NAVIGATION, update);
			window.removeEventListener("popstate", update);
		};
	}, []);
	const [savedSource, setSavedSource] = useState(() =>
		savedSolutionId(new URL(location.href).searchParams),
	);
	const [briefSource, setBriefSource] = useState(() =>
		projectBriefId(new URL(location.href).searchParams),
	);
	const [entryHints, setEntryHints] = useState(() => currentEntryHints());
	const cache = useQueryClient();
	useEffect(() => {
		void loadPreliminaryProject();
	}, []);
	const recovery = useQuery({
		queryKey: [scope, "recovery-scopes", session?.claim_pending],
		enabled: session !== null,
		queryFn: ({ signal }) =>
			session?.kind === "guest"
				? Promise.resolve([scope])
				: recoveryScopes(client, scope, signal),
	});
	const recoveryAuthError =
		recovery.error instanceof ApiError &&
		([401, 403].includes(recovery.error.status) ||
			recovery.error.code === "session_changed");
	const recoveryRechecked = useRef(false);
	useEffect(() => {
		if (recovery.isSuccess) recoveryRechecked.current = false;
		if (recoveryAuthError && !recoveryRechecked.current) {
			recoveryRechecked.current = true;
			recheck();
		}
	}, [recheck, recovery.isSuccess, recoveryAuthError]);
	function retryRecovery() {
		if (recoveryAuthError || !client.isCurrentScope(scope)) recheck();
		else void recovery.refetch();
	}
	const previousSession = useRef(session);
	useEffect(() => {
		if (previousSession.current !== session) {
			previousSession.current = session;
			// A parallel owned read may have failed when admission was withdrawn.
			// Retry those reads after native confirmation. Successful opening
			// snapshots stay pinned, so revalidation cannot reset an open draft.
			void cache.invalidateQueries({
				predicate: (query) =>
					query.queryKey[0] === scope &&
					(query.queryKey[1] === "recovery-scopes" ||
						query.queryKey[1] === "projects" ||
						query.state.status === "error"),
			});
		}
	}, [cache, session]);
	useEffect(() => {
		const restore = () => {
			const destination = entryRoute(new URL(location.href));
			if (!preliminaryRoute(route) && !preliminaryRoute(destination)) return;
			const id = currentProject();
			if (
				id &&
				!preliminaryRoute(route) &&
				preliminaryRoute(destination) &&
				pendingInquiryRevision(scope, id) === null
			)
				void cache.resetQueries({
					queryKey: [scope, "project", id, session?.claim_pending],
					exact: true,
				});
			setRoute(destination);
			setSelected(id);
			setEntryHints(currentEntryHints());
		};
		window.addEventListener("popstate", restore);
		return () => window.removeEventListener("popstate", restore);
	}, [cache, route, session?.claim_pending, scope]);
	const select = useCallback(
		(
			id: string | null,
			destination = "",
			guided = false,
			expectedScope = scope,
		) => {
			if (!client.isCurrentScope(expectedScope)) return;
			const url = new URL(location.href);
			const from = entryRoute(url);
			if (guided) url.searchParams.set("guided", "inquiry");
			else if (
				id !== url.searchParams.get("project") ||
				(preliminaryRoute(from) && !preliminaryRoute(destination))
			)
				url.searchParams.delete("guided");
			if (
				id &&
				from === "sc-preliminary-review" &&
				destination === "sc-preliminary-options" &&
				window.history.state?.preliminaryProject === id
			) {
				window.history.back();
				return;
			}
			if (id) {
				url.searchParams.set("project", id);
				url.searchParams.delete("projects");
			} else {
				url.searchParams.delete("project");
				url.searchParams.set("projects", "1");
			}
			url.searchParams.delete("run");
			url.searchParams.delete("retry_revision");
			url.searchParams.delete("linker_inquiry_retry");
			url.searchParams.delete("compare");
			url.searchParams.delete("view");
			url.searchParams.delete("energy_view");
			url.searchParams.delete("brief");
			for (const key of ENTRY_QUERY_KEYS) url.searchParams.delete(key);
			url.hash = destination;
			if (
				id &&
				from !== destination &&
				(destination === "sc-preliminary-review" || destination === "sc-review")
			)
				window.linkerTrack?.("configurator_complete");
			setRoute(id ? destination : "projects");
			if (
				id &&
				from === "sc-preliminary-options" &&
				destination === "sc-preliminary-review"
			) {
				// The comparison stays in this project's history after creation.
				// Back can change the choice without losing a filled inquiry.
				const comparison = new URL(url);
				comparison.hash = "sc-preliminary-options";
				window.history.replaceState(null, "", comparison);
				window.history.pushState({ preliminaryProject: id }, "", url);
				window.dispatchEvent(new Event(PLANNER_NAVIGATION));
			} else if (
				id &&
				from === "sc-preliminary-review" &&
				destination === "sc-project"
			) {
				window.history.pushState(null, "", url);
				window.dispatchEvent(new Event(PLANNER_NAVIGATION));
			} else replacePlannerLocation(url);
			setEntryHints(null);
			setNewProjectOpen(false);
			setSavedSource(null);
			setBriefSource(null);
			setSelected(id);
		},
		[client, scope],
	);
	const canCompareDirections =
		!projectIndex &&
		savedSource === null &&
		briefSource === null &&
		!entryHints?.roof &&
		!entryHints?.equipment;

	const bareComparison = canCompareDirections && !route;
	const firstVisitComparison =
		canCompareDirections &&
		(route === "sc-preliminary-options" ||
			(bareComparison &&
				isPublicIntakeLocation(new URL(location.href), entryHints)));
	const list = useSavedProjects({
		session,
		client,
		store,
		recheck,
		selected,
		projectIndex,
		firstVisitComparison,
		recoveryScopes:
			recovery.isSuccess && !recovery.isFetching ? recovery.data : undefined,
	});
	const { index, projects } = list;
	const inquiryRevision =
		guidedRetryRevision ??
		(selected &&
		(preliminaryRoute(route) ||
			(route === "sc-review" &&
				new URL(location.href).searchParams.get("guided") === "inquiry"))
			? pendingInquiryRevision(scope, selected)
			: null);
	const project = useQuery({
		queryKey: [
			scope,
			"project",
			selected,
			session?.claim_pending,
			...(inquiryRevision === null ? [] : [inquiryRevision]),
		],
		queryFn: async ({ signal }) => {
			const authorized = readProject(
				await client.query(
					"projects/read",
					{
						schema_version: 1,
						project_id: selected,
						revision: inquiryRevision,
					},
					scope,
					signal,
				),
			);
			if (
				inquiryRevision !== null &&
				(authorized.id !== selected || authorized.revision !== inquiryRevision)
			)
				throw new Error("inquiry_revision_unavailable");
			return authorized;
		},
		enabled: session !== null && selected !== null && !session.claim_pending,
		initialData: () => {
			if (!selected) return undefined;
			return cache.getQueryData<Project>([
				scope,
				"project",
				selected,
				session?.claim_pending,
				...(inquiryRevision === null ? [] : [inquiryRevision]),
			]);
		},
		staleTime: Infinity,
	});
	const selectedInputs = project.data?.inputs;
	const reviewEquipment = Boolean(
		route === "sc-preliminary-review" &&
		inquiryRevision === null &&
		selectedInputs &&
		projectEquipmentScope(selectedInputs) !== "none",
	);
	useEffect(() => {
		if (reviewEquipment) select(selected, "sc-review");
	}, [reviewEquipment, select, selected]);
	const startPreliminary = Boolean(
		selected &&
		project.data &&
		route === "sc-system" &&
		new URL(location.href).searchParams.get("guided") === "inquiry" &&
		needsPreliminaryComparison(project.data.inputs),
	);
	useEffect(() => {
		if (startPreliminary) select(selected, "sc-preliminary-options");
	}, [startPreliminary, selected, select]);
	useSiteIntegration(selected);
	const creatingProject = useRef<string | null>(null);
	const [creationPending, setCreationPending] = useState(false);
	function beginCreation(entryKey: string) {
		if (creatingProject.current) return null;
		creatingProject.current = entryKey;
		setCreationPending(true);
		return () => {
			creatingProject.current = null;
			setCreationPending(false);
		};
	}
	function created(
		project: Project,
		destination?: CreationDestination | "energy",
		openResult = true,
	) {
		if (!client.isCurrentScope(scope)) return false;
		cache.setQueryData(
			[scope, "project", project.id, session?.claim_pending],
			project,
		);
		if (openResult)
			select(
				project.id,
				destination === "guided-comparison"
					? "sc-system"
					: destination === "preliminary-review"
						? "sc-preliminary-review"
						: destination === "energy"
							? "sc-energy"
							: destination === "equipment"
								? "sc-system"
								: destination === "roof-plan"
									? "sc-roof-plan"
									: destination === "roof"
										? "sc-roof"
										: destination === "design"
											? "sc-solar"
											: "sc-project",
				destination === "guided-comparison",
			);
		// Refresh the account index after the selected project has rendered.
		// Index revalidation is independent of opening the project.
		void cache.invalidateQueries({
			queryKey: [scope, "projects"],
		});
		return true;
	}
	if (
		selected &&
		session &&
		!session.claim_pending &&
		project.data &&
		!reviewEquipment &&
		(preliminaryRoute(route) || startPreliminary)
	)
		return (
			<PreliminaryProject
				contact={config}
				key={scope + ":" + selected}
				project={project.data}
				session={session}
				client={client}
				store={store}
				locale={config.locale}
				guided={new URL(location.href).searchParams.get("guided") === "inquiry"}
				comparing={startPreliminary || route === "sc-preliminary-options"}
				recoveringRevision={inquiryRevision !== null}
				navigate={(destination, confirmed) => {
					if (confirmed)
						cache.setQueryData<Project>(
							[scope, "project", selected, session?.claim_pending],
							(current) =>
								current && current.revision >= confirmed.revision
									? current
									: confirmed,
						);
					if (route !== destination) select(selected, destination);
				}}
				recheck={recheck}
			/>
		);
	if (reviewEquipment)
		return <p role="status">{__("Opening the project…", "linker-tools")}</p>;
	if (selected && session)
		return !session?.claim_pending && project.data ? (
			<Suspense
				fallback={
					<p className="sc-session-state" role="status">
						{__("Opening the project…", "linker-tools")}
					</p>
				}
			>
				<ProjectWorkbench
					key={scope + ":" + selected}
					project={project.data}
					client={client}
					store={store}
					config={config}
					session={session}
					recheck={recheck}
					recoveryScopes={recovery.data}
					recoveryChecking={recovery.isFetching}
					recoveryFailed={recovery.isError}
					comparePreliminary={(saved) => {
						cache.setQueryData(
							[scope, "project", selected, session?.claim_pending],
							saved,
						);
						select(saved.id, "sc-preliminary-options");
					}}
					close={() => {
						if (!client.isCurrentScope(scope)) return false;
						void cache.invalidateQueries({
							queryKey: [scope, "projects"],
						});
						cache.removeQueries({
							queryKey: [scope, "project", selected],
						});
						select(null);
						return true;
					}}
				/>
			</Suspense>
		) : (
			<div className="sc-configurator">
				<button className="sc-button" onClick={() => select(null)}>
					{__("Back to projects", "linker-tools")}
				</button>
				{session?.claim_pending ? (
					<Notice>
						<p role="status">
							{__(
								"Projects from the guest session are still being linked to your account.",
								"linker-tools",
							)}
						</p>
						<button className="sc-button" onClick={recheck}>
							{__("Check session", "linker-tools")}
						</button>
					</Notice>
				) : project.isError ? (
					<Notice error>
						<p>
							{__(
								"This project could not be opened in the current session.",
								"linker-tools",
							)}
						</p>
						<button className="sc-button" onClick={recheck}>
							{__("Check session", "linker-tools")}
						</button>
					</Notice>
				) : (
					<p role="status">{__("Opening project…", "linker-tools")}</p>
				)}
			</div>
		);

	const recoveryNotice = recovery.isError && (
		<Notice error>
			<p>
				{__(
					"Unconfirmed project creations and CSV imports from earlier sessions could not be checked. Any recovery data already stored in this browser remains unchanged.",
					"linker-tools",
				)}
			</p>
			<button className="sc-button" onClick={retryRecovery}>
				{__("Try again", "linker-tools")}
			</button>
		</Notice>
	);
	const directEntry =
		!projectIndex &&
		savedSource === null &&
		briefSource === null &&
		!entryHints?.roof &&
		!firstVisitComparison &&
		(bareComparison ||
			newProjectOpen ||
			route === "sc-project" ||
			Boolean(entryHints) ||
			(index.isSuccess && !projects.length));
	const entryKey =
		canCompareDirections && (firstVisitComparison || route === "sc-project")
			? JSON.stringify(entryHints)
			: "workspace";

	async function openProjects() {
		if (session) return select(null);
		if (!ensureSession) return;
		setOpening(true);
		try {
			const ready = await ensureSession();
			select(null, "", false, ready.query_scope);
		} catch {
			/* SessionBoundary offers the retry. */
		} finally {
			setOpening(false);
		}
	}
	function showCreationPage(anchor: "sc-project" | "sc-preliminary-options") {
		void loadPreliminaryProject();
		const url = new URL(location.href);
		url.searchParams.delete("view");
		url.searchParams.set("compare", "preliminary");
		url.hash = anchor;
		window.history.pushState(window.history.state, "", url);
		setRoute(anchor);
		window.dispatchEvent(new Event(PLANNER_NAVIGATION));
	}

	return (
		<div
			className={
				directEntry || firstVisitComparison
					? "sc-configurator sc-intake"
					: "sc-configurator"
			}
		>
			{firstVisitComparison ? (
				<>
					<ProjectHeading
						anchor="sc-preliminary-options"
						actions={
							<button
								className="sc-button"
								type="button"
								onClick={() => void openProjects()}
							>
								{__("Projects", "linker-tools")}
							</button>
						}
					/>
					<InquiryStages />
					{opening && (
						<p role="status">
							{__("Preparing your workspace…", "linker-tools")}
						</p>
					)}
				</>
			) : (
				<header
					className={directEntry ? "sc-entry-toolbar" : "sc-project-heading"}
				>
					<div>
						<p>{__("Solution Configurator", "linker-tools")}</p>
						{!directEntry && (
							<h1>
								{entryHints?.roof
									? __("Start with your roof", "linker-tools")
									: __("Your projects", "linker-tools")}
							</h1>
						)}
					</div>
					<div className="sc-actions">
						{projectIndex && (
							<a className="sc-button sc-primary" href="?compare=preliminary">
								{__("New project", "linker-tools")}
							</a>
						)}
						{!entryHints && !projectIndex && !savedSource && !briefSource && (
							<a className="sc-button" href="?step=roof">
								{__("Start with your roof", "linker-tools")}
							</a>
						)}
						<button className="sc-button" type="button" data-linker-genie-open>
							{__("Ask Genie", "linker-tools")}
						</button>
					</div>
				</header>
			)}
			{!firstVisitComparison &&
				!projectIndex &&
				(directEntry || savedSource || briefSource || entryHints?.roof) && (
					<InquiryStages current={entryHints?.roof ? 2 : 1} />
				)}
			<div className={firstVisitComparison ? undefined : "sc-main"}>
				<div hidden={projectIndex}>
					{projectIndex && !creationPending ? null : savedSource !== null &&
					  session ? (
						<SavedSolutionStart
							directComparison
							solutionId={savedSource}
							config={config}
							dismiss={() => {
								const url = new URL(location.href);
								url.searchParams.delete("saved_solution");
								replacePlannerLocation(url);
								setSavedSource(null);
							}}
							locale={config.locale}
							session={session}
							client={client}
							store={store}
							created={created}
							recheck={recheck}
							recoveryScopes={recovery.data}
							recoveryChecking={recovery.isFetching}
							recoveryDiscoveryFailed={recovery.isError}
						/>
					) : briefSource !== null && session ? (
						<ProjectBriefStart
							directComparison
							briefId={briefSource}
							config={config}
							entryHints={entryHints}
							dismiss={() => {
								const url = new URL(location.href);
								url.searchParams.delete("brief");
								replacePlannerLocation(url);
								setBriefSource(null);
							}}
							locale={config.locale}
							session={session}
							client={client}
							store={store}
							created={created}
							recheck={recheck}
							recoveryScopes={recovery.data}
							recoveryChecking={recovery.isFetching}
							recoveryDiscoveryFailed={recovery.isError}
						/>
					) : (
						<NewProject
							key={creatingProject.current ?? entryKey}
							retiredProjects={list.retiredProjects}
							compareOnLoad={firstVisitComparison}
							ensureSession={ensureSession}
							directComparison={
								firstVisitComparison ||
								bareComparison ||
								entryHints?.equipment === true ||
								route === "sc-project"
							}
							workspaceHeading={directEntry}
							equipmentFirst={publicView === "equipment"}
							opened={() => setNewProjectOpen(true)}
							enterDetails={() => showCreationPage("sc-project")}
							{...(route === "sc-project" &&
								new URL(location.href).searchParams.get("compare") ===
									"preliminary" && {
									returnToComparison: () =>
										showCreationPage("sc-preliminary-options"),
								})}

							creationPending={creationPending}
							beginCreation={() => beginCreation(entryKey)}
							config={config}
							openOnLoad={
								bareComparison ||
								route === "sc-project" ||
								(index.isSuccess && !projects.length)
							}
							entryHints={entryHints}
							locale={config.locale}
							session={session}
							client={client}
							store={store}
							created={created}
							recheck={recheck}
							recoveryScopes={recovery.data}
							recoveryChecking={recovery.isFetching}
							recoveryDiscoveryFailed={recovery.isError}
						/>
					)}
				</div>
				{recoveryNotice}
				{session?.claim_pending && (
					<Notice>
						{__(
							"Projects from the guest session are still being linked to your account.",
							"linker-tools",
						)}
						<button className="sc-button" onClick={recheck}>
							{__("Check session", "linker-tools")}
						</button>
					</Notice>
				)}
				<SavedProjects
					list={list}
					locale={config.locale}
					projectIndex={projectIndex}
					hidden={firstVisitComparison || Boolean(entryHints?.roof)}
					select={(id) => select(id, "sc-project")}
					recheck={recheck}
				/>
				<footer hidden={firstVisitComparison}>
					<p className="sc-muted">
						{session?.kind === "guest"
							? __(
									"Guest projects are available in this browser session. Signing in links them to the account.",
									"linker-tools",
								)
							: __(
									"Saved projects are linked to your account.",
									"linker-tools",
								)}
					</p>
				</footer>
			</div>
		</div>
	);
}
