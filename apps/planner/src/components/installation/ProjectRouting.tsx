import {
	applyGeometryCommand,
	emptyGeometry,
} from "../../domain/geometryCommands.ts";
import { readGeometry } from "../../domain/validateGeometry.ts";
import { invalidateEnergyReplay } from "../../domain/energyScenario.ts";
import policy from "../../contracts/geometry-policy.json" with { type: "json" };
import { electricalText } from "./ElectricalConditionFields.tsx";
import { useEffect, useState } from "react";
import type { Vec3 } from "../../domain/geometry.ts";
import type { GeometryCommand } from "../../domain/geometryCommands.ts";
import type { InstallationInputs } from "../../domain/installation.ts";
import { readInstallation } from "../../domain/installation.ts";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { JsonObject, Session } from "../../data/protocol.ts";
import { readObject } from "../../data/readProtocol.ts";
import { useEquipmentProducts } from "../../data/equipmentProducts.ts";
import { panelPoses } from "../../domain/panelPoses.ts";
import { __ } from "../../i18n.ts";
import { Notice } from "../Notice.tsx";
import { NetworkViewport } from "./NetworkViewport.tsx";
import { InstanceForm } from "./InstanceForm.tsx";
import { CircuitForm } from "./CircuitForm.tsx";
import { RouteForm } from "./RouteForm.tsx";
import { CableForm } from "./CableForm.tsx";
import { LazySceneViewport } from "../design/LazySceneViewport.tsx";
import { PvStringLinks } from "./PvStringLinks.tsx";
import { InstallationProtection } from "./InstallationProtection.tsx";
import { InstallationMaterials } from "./InstallationMaterials.tsx";
import { hasTerminalFeature } from "../../domain/installationTerminals.ts";

import { useInstallationReview } from "./useInstallationReview.ts";
import { RoutingRecords, type Kind } from "./RoutingRecords.tsx";
import { InstallationResults } from "./InstallationResults.tsx";
import { MeasurementSource } from "./MeasurementSource.tsx";
export default function ProjectRouting({
	inputs,
	savedInputs,
	savedRevision,
	client,
	session,
	projectId,
	locale,
	sceneModuleUrl,
	edit: update,
	onValidity,
}: {
	inputs: JsonObject;
	savedInputs: JsonObject;
	savedRevision: number;
	client: PlannerClient;
	session: Session;
	projectId: string;
	locale: string;
	sceneModuleUrl: string | null;
	edit: (operation: (current: JsonObject) => JsonObject) => boolean;
	onValidity: (valid: boolean) => void;
}) {
	const geometry =
		inputs.geometry === undefined
			? emptyGeometry()
			: readGeometry(inputs.geometry, policy);
	const change = (plan: InstallationInputs) =>
		update((current) => ({ ...current, installation: readObject(plan) }));
	const editGeometry = (command: GeometryCommand) =>
		update((current) => {
			const document =
				current.geometry === undefined
					? emptyGeometry()
					: readGeometry(current.geometry, policy);
			return {
				...invalidateEnergyReplay(current),
				geometry: readObject(applyGeometryCommand(document, command)),
			};
		});

	const {
		plan,
		savedInstallation,
		savedStrings,
		stringPlanChanged,
		shown,
		mountingRows,
		failed,
		setFailed,
		busy,
		conflicted,
		check,
	} = useInstallationReview({
		inputs,
		savedInputs,
		savedRevision,
		geometry,
		client,
		session,
		projectId,
		change,
	});
	const products = useEquipmentProducts(client, session.query_scope, true);
	const [form, setForm] = useState<{ kind: Kind; id: string | null } | null>(
			null,
		),
		[view, setView] = useState<"plan" | "3d">("plan"),
		[newSource, setNewSource] = useState(false);
	const [linksValid, setLinksValid] = useState(true),
		[materialsValid, setMaterialsValid] = useState(true),
		[protectionValid, setProtectionValid] = useState(true);
	useEffect(() => {
		onValidity(
			form === null &&
				!newSource &&
				linksValid &&
				materialsValid &&
				protectionValid,
		);
		return () => onValidity(true);
	}, [
		form,
		newSource,
		linksValid,
		materialsValid,
		protectionValid,
		onValidity,
	]);
	function edit(kind: Kind, row: unknown): boolean {
		try {
			const id = readObject(row).id;
			const existing = plan[kind].some((old) => old.id === id);
			const next = readInstallation({
				...plan,

				[kind]: existing
					? plan[kind].map((old) => (old.id === id ? row : old))
					: [...plan[kind], row],
			});
			const ok = change(next);
			if (ok) {
				setForm(null);
				setFailed(false);
			}
			return ok;
		} catch {
			setFailed(true);
			return false;
		}
	}
	function remove(kind: Kind, id: string) {
		try {
			change(
				readInstallation({
					...plan,

					[kind]: plan[kind].filter((p) => p.id !== id),
				}),
			);
		} catch {
			setFailed(true);
		}
	}
	const common = {
		locale,
		geometry,
		plan,
		cancel: () => setForm(null),
		onValidity: () => {},
	};
	const paths = plan.routes
		.filter((r) => r.points.every((p) => p.height_m !== null))
		.map((r) =>
			r.points.map((p) => [p.east_m, p.north_m, p.height_m!] as Vec3),
		);
	return (
		<section
			className="sc-focus-target sc-card"
			id="sc-installation"
			tabIndex={-1}
			aria-labelledby="sc-installation-title"
		>
			<header className="sc-section-head">
				<div>
					<h2 id="sc-installation-title">
						{__("Installation routing", "linker-tools")}
					</h2>
					<p>
						{__(
							"Place the devices and connection points, record the routes, then calculate cable and conductor lengths. Save the project to include these inputs in a planning report.",
							"linker-tools",
						)}
					</p>
				</div>
			</header>
			<Notice>
				{electricalText(
					locale,
					"To check a protective device, select its circuit and operating condition and enter the fault-current and device data for that installation point.",
					"Um eine Schutzeinrichtung zu prüfen, wählen Sie den Stromkreis und den Betriebszustand. Tragen Sie die Fehlerstrom- und Gerätedaten für diesen Einbauort ein.",
				)}
			</Notice>
			{!geometry.sources.length && (
				<Notice>
					{__(
						"Add the source of your site measurements or drawing before recording positions. A roof layout is optional.",
						"linker-tools",
					)}
				</Notice>
			)}
			{failed && (
				<Notice error>
					{__(
						"Installation quantities could not be confirmed. Check the device data, sources and route inputs; your recorded work remains available.",
						"linker-tools",
					)}
				</Notice>
			)}
			{conflicted && (
				<Notice error>
					{__(
						"The saved project changed. Your edits remain open. Reopen the project before reviewing routes or string links.",
						"linker-tools",
					)}
				</Notice>
			)}
			{(products.isError || products.isFetching) && (
				<Notice error={products.isError}>
					{electricalText(
						locale,
						products.isFetching
							? "Loading current product and cable data…"
							: "Current product and cable data are unavailable. Saved declarations remain available; reload before choosing new references.",
						products.isFetching
							? "Aktuelle Produkt- und Kabeldaten werden geladen…"
							: "Aktuelle Produkt- und Kabeldaten sind nicht verfügbar. Gespeicherte Angaben bleiben erhalten; laden Sie die Daten vor der Auswahl neuer Referenzen erneut.",
					)}
				</Notice>
			)}
			{products.error && (
				<button
					className="sc-text-button"
					onClick={() => void products.refetch()}
				>
					{__("Reload product data", "linker-tools")}
				</button>
			)}

			{newSource ? (
				<MeasurementSource
					locale={locale}
					editGeometry={editGeometry}
					cancel={() => setNewSource(false)}
				/>
			) : form ? (
				form.kind === "instances" ? (
					<InstanceForm
						{...common}
						instance={plan.instances.find((d) => d.id === form.id) ?? null}
						products={
							products.isError || products.isFetching
								? []
								: (products.data?.products ?? [])
						}
						submit={(v) => edit("instances", v)}
					/>
				) : form.kind === "circuits" ? (
					<CircuitForm
						{...common}
						circuit={plan.circuits.find((d) => d.id === form.id) ?? null}
						submit={(v) => edit("circuits", v)}
					/>
				) : form.kind === "routes" ? (
					<RouteForm
						{...common}
						route={plan.routes.find((d) => d.id === form.id) ?? null}
						submit={(v) => edit("routes", v)}
					/>
				) : (
					<CableForm
						{...common}
						cable={plan.cable_runs.find((d) => d.id === form.id) ?? null}
						products={
							products.isError || products.isFetching
								? []
								: (products.data?.products ?? [])
						}
						cableReferences={
							products.isError || products.isFetching
								? []
								: (products.data?.cableReferences ?? [])
						}
						submit={(v) => edit("cable_runs", v)}
					/>
				)
			) : (
				<>
					<button
						type="button"
						className="sc-text-button"
						disabled={!linksValid || !materialsValid || !protectionValid}
						onClick={() => setNewSource(true)}
					>
						{__("Add measurement or drawing source", "linker-tools")}
					</button>
					<div className="sc-actions sc-routing-views">
						<button
							className="sc-text-button"
							aria-pressed={view === "plan"}
							onClick={() => setView("plan")}
						>
							{__("Plan view", "linker-tools")}
						</button>
						<button
							className="sc-text-button"
							aria-pressed={view === "3d"}
							onClick={() => setView("3d")}
						>
							{__("3D view", "linker-tools")}
						</button>
					</div>
					{view === "plan" ? (
						<NetworkViewport geometry={geometry} plan={plan} />
					) : (
						<LazySceneViewport
							sceneModuleUrl={sceneModuleUrl}
							document={geometry}
							poses={panelPoses(geometry)}
							routes={paths}
							selected={null}
							select={() => {}}
							commit={() => false}
							disabled
						/>
					)}
					<RoutingRecords
						plan={plan}
						geometry={geometry}
						locked={busy || !linksValid || !materialsValid || !protectionValid}
						products={products}
						setForm={setForm}
						remove={remove}
						edit={edit}
					/>
					<InstallationMaterials
						plan={plan}
						geometry={geometry}
						products={products.data?.products ?? []}
						review={
							shown?.material_review ??
							(mountingRows?.length ? { rows: mountingRows } : undefined)
						}
						showReviewSummary={Boolean(shown)}
						locale={locale}
						disabled={busy || !linksValid || !protectionValid}
						change={change}
						onValidity={setMaterialsValid}
					/>
					<InstallationProtection
						plan={plan}
						review={shown?.protection_review}
						locale={locale}
						disabled={busy || !materialsValid || !linksValid}
						change={change}
						onValidity={setProtectionValid}
					/>
					<PvStringLinks
						plan={plan}
						savedInstallation={savedInstallation}
						savedStrings={savedStrings}
						stringPlanChanged={stringPlanChanged}
						review={shown?.pv_string_reconciliation ?? null}
						locale={locale}
						disabled={busy || !materialsValid || !protectionValid}
						change={change}
						onValidity={setLinksValid}
					/>
					<button
						className="sc-button sc-primary"
						disabled={
							busy ||
							!linksValid ||
							!materialsValid ||
							!protectionValid ||
							(!plan.cable_runs.length &&
								!plan.circuits.some((c) => c.operating_conditions?.length) &&
								!hasTerminalFeature(plan) &&
								!plan.materials?.length &&
								!plan.protection_assessments?.length &&
								plan.pv_string_links === undefined &&
								savedInputs.pv_plant_string_plan === undefined) ||
							((plan.pv_string_links !== undefined ||
								savedInputs.pv_plant_string_plan !== undefined) &&
								stringPlanChanged)
						}
						onClick={() => void check()}
					>
						{busy
							? __("Checking…", "linker-tools")
							: hasTerminalFeature(plan)
								? electricalText(
										locale,
										"Review installation",
										"Installation prüfen",
									)
								: plan.pv_string_links !== undefined
									? __("Review routes and string links", "linker-tools")
									: electricalText(
											locale,
											"Review routes and circuit conditions",
											"Strecken und Betriebsbedingungen prüfen",
										)}
					</button>
					{shown && (
						<InstallationResults shown={shown} plan={plan} locale={locale} />
					)}
				</>
			)}
		</section>
	);
}
