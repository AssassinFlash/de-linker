import {
	ElectricalChoice,
	electricalText,
} from "./ElectricalConditionFields.tsx";
import {
	CableReferenceFacts,
	cableReferenceLabel,
} from "./CableReferenceFacts.tsx";
import type { CableReference } from "../../data/cableReferences.ts";
import {
	ReferenceCurrentFields,
	selectedReferenceCurrent,
} from "./ReferenceCurrentFields.tsx";
import type { ReferenceCurrentChoice } from "./ReferenceCurrentFields.tsx";
import type { CoreRole } from "../../domain/installationElectrical.ts";
import { referenceCurrentContext } from "../../domain/installationReferenceCurrent.ts";
import { useRef, useState } from "react";
import type { CableRun } from "../../domain/installation.ts";
import { installationId } from "../../domain/installation.ts";
import { parseDecimal } from "../../domain/decimal.ts";
import type { EquipmentProduct } from "../../data/equipmentProducts.ts";
import {
	GeometryForm,
	GeometryText,
	GeometryNumber,
} from "../design/GeometryForm.tsx";
import { __ } from "../../i18n.ts";

import { type NetworkFields } from "./NetworkFields.tsx";
import { useConductorSource } from "./useConductorSource.tsx";
export function CableForm({
	locale,
	plan,
	cancel,
	onValidity,
	cable,
	cableReferences = [],
	products = [],
	submit,
}: {
	cable: CableRun | null;
	cableReferences?: readonly CableReference[];
	products?: readonly EquipmentProduct[];
	submit: (value: CableRun) => boolean;
} & NetworkFields) {
	const declared = cable?.conductor ?? null;
	const t = (en: string, de: string) => electricalText(locale, en, de);
	const [circuitId, setCircuitId] = useState(cable?.circuit_id ?? "");
	const source = useConductorSource({
		cable,
		circuitId,
		plan,
		products,
		locale,
	});
	const savedReference = declared?.cable_reference;
	const savedReferenceKey = savedReference
		? String(savedReference.product_id) + ":" + savedReference.product_revision
		: "";
	const [referenceKey, setReferenceKey] = useState(savedReferenceKey);
	const [referenceCurrent, setReferenceCurrent] =
		useState<ReferenceCurrentChoice>(() =>
			cable?.reference_current_installation
				? { kind: "saved", declaration: cable.reference_current_installation }
				: { kind: "none" },
		);
	const [currentConfirmed, setCurrentConfirmed] = useState(
		cable?.reference_current_installation?.conditions_confirmed ?? false,
	);
	const [confirmationNeedsReview, setConfirmationNeedsReview] = useState(false);
	const [confirmedThisEdit, setConfirmedThisEdit] = useState(false);
	const lastCrossSection = useRef<number | null | undefined>(
		declared?.cross_section_mm2 ?? null,
	);
	const invalidateCurrentConfirmation = () => {
		setCurrentConfirmed(false);
		setConfirmedThisEdit(false);
		setConfirmationNeedsReview(true);
		source.clearConfirmation();
	};
	const [roles, setRoles] = useState(() =>
		(cable?.core_roles ?? []).map((role) => ({
			id: installationId("core"),
			role,
		})),
	);
	const [rolesTouched, setRolesTouched] = useState(false);
	const selectedReference = cableReferences.find(
		(r) =>
			String(r.canonical_product_id) + ":" + r.product_revision ===
			referenceKey,
	);

	return (
		<GeometryForm
			title={__("Physical cable or conductor", "linker-tools")}
			locale={locale}
			cancel={cancel}
			onValidity={onValidity}
			submit={(v) => {
				// A declared section and its basis are one declaration: neither
				// half is stored without the other, and neither is invented.
				const conductor = v.paired("cross_section", "conductor_note", {
					positive: true,
				});
				if (referenceKey && !conductor)
					throw new Error("cable_reference_requires_declaration");
				const reference = selectedReference
					? {
							product_id: selectedReference.canonical_product_id,
							product_revision: selectedReference.product_revision,
						}
					: savedReference &&
						  referenceKey ===
								String(savedReference.product_id) +
									":" +
									savedReference.product_revision
						? savedReference
						: null;
				if (referenceKey && !reference)
					throw new Error("cable_reference_unavailable");
				const current = selectedReferenceCurrent(
					referenceCurrent,
					selectedReference,
					referenceKey,
					savedReferenceKey,
					v,
					currentConfirmed,
				);
				const next = {
					...(cable ?? {}),
					...(rolesTouched || cable?.core_roles !== undefined
						? { core_roles: roles.map((r) => v.text(r.id) as CoreRole) }
						: {}),
					id: cable?.id ?? installationId("cable"),
					name: v.text("name"),
					circuit_id: v.text("circuit"),
					route_id: v.text("route"),
					construction: v.text("construction") as CableRun["construction"],
					...(conductor
						? {
								conductor: {
									cross_section_mm2: conductor.value,
									source_note: conductor.basis,
									...(reference ? { cable_reference: reference } : {}),
								},
							}
						: {}),
				};
				if (!conductor) delete next.conductor;
				source.attachTo(next);
				if (current) {
					next.reference_current_installation = current;
					if (currentConfirmed && confirmedThisEdit) {
						const cableRuns = cable
							? plan.cable_runs.map((row) => (row.id === cable.id ? next : row))
							: [...plan.cable_runs, next];
						current.confirmation_context = referenceCurrentContext(
							{ ...plan, cable_runs: cableRuns },
							next,
							current,
						);
					}
				} else delete next.reference_current_installation;
				return submit(next);
			}}
		>
			<GeometryText
				name="name"
				label={__("Name", "linker-tools")}
				value={cable?.name ?? ""}
			/>
			<label className="sc-field">
				<span>{__("Circuit", "linker-tools")}</span>
				<select
					name="circuit"
					required
					defaultValue={cable?.circuit_id ?? ""}
					onChange={(event) => {
						setCircuitId(event.currentTarget.value);
						invalidateCurrentConfirmation();
					}}
				>
					<option value="">{__("Choose a circuit", "linker-tools")}</option>
					{plan.circuits.map((c) => (
						<option key={c.id} value={c.id}>
							{c.name}
						</option>
					))}
				</select>
			</label>
			<label className="sc-field">
				<span>{__("Recorded route", "linker-tools")}</span>
				<select
					name="route"
					required
					defaultValue={cable?.route_id ?? ""}
					onChange={invalidateCurrentConfirmation}
				>
					<option value="">{__("Choose a route", "linker-tools")}</option>
					{plan.routes.map((r) => (
						<option key={r.id} value={r.id}>
							{r.name}
						</option>
					))}
				</select>
			</label>
			<label className="sc-field">
				<span>{__("Physical construction", "linker-tools")}</span>
				<select
					name="construction"
					required
					defaultValue={cable?.construction ?? ""}
					onChange={invalidateCurrentConfirmation}
				>
					<option value="">{__("Choose construction", "linker-tools")}</option>
					<option value="single_conductor">
						{__("One separate conductor", "linker-tools")}
					</option>
					<option value="multicore_cable">
						{__("One multicore cable", "linker-tools")}
					</option>
					<option value="unspecified">
						{__("Not yet specified", "linker-tools")}
					</option>
				</select>
			</label>
			<p className="sc-field-help">
				{__(
					"Add one row for each physical length. Two separate DC conductors need two rows; one multicore cable needs one row.",
					"linker-tools",
				)}
			</p>
			<div
				onInput={(event) => {
					const input = event.target;
					if (!(input instanceof window.HTMLInputElement)) return;
					try {
						const value = parseDecimal(input.value, locale);
						if (value !== lastCrossSection.current)
							invalidateCurrentConfirmation();
						lastCrossSection.current = value;
					} catch {
						lastCrossSection.current = undefined;
						invalidateCurrentConfirmation();
					}
				}}
			>
				<GeometryNumber
					name="cross_section"
					label={__("Declared cross-section", "linker-tools")}
					locale={locale}
					unit="mm²"
					value={declared?.cross_section_mm2 ?? null}
					optional
					help={__(
						"Leave empty while the cross-section is still open. This is the project's own declaration, not a sizing result.",
						"linker-tools",
					)}
				/>
			</div>
			<div
				onInput={() => {
					source.clearConfirmation();
				}}
			>
				<GeometryText
					name="conductor_note"
					label={__("Basis for the declared cross-section", "linker-tools")}
					value={declared?.source_note ?? ""}
					optional
					multiline
					help={__(
						"Required together with the cross-section, for example the project cable list or the installer's instruction.",
						"linker-tools",
					)}
				/>
			</div>
			<label className="sc-field">
				<span>
					{t(
						"Cable manufacturer reference (optional)",
						"Kabelherstellerreferenz (optional)",
					)}
				</span>
				<select
					name="cable_reference"
					value={referenceKey}
					onChange={(e) => {
						setReferenceKey(e.currentTarget.value);
						invalidateCurrentConfirmation();
					}}
				>
					<option value="">
						{t(
							"No manufacturer reference selected",
							"Keine Herstellerreferenz ausgewählt",
						)}
					</option>
					{savedReference &&
						!cableReferences.some(
							(r) =>
								r.canonical_product_id === savedReference.product_id &&
								r.product_revision === savedReference.product_revision,
						) && (
							<option
								value={
									String(savedReference.product_id) +
									":" +
									savedReference.product_revision
								}
							>
								{t(
									"Saved reference · current data unavailable",
									"Gespeicherte Referenz · aktuelle Daten nicht verfügbar",
								)}
							</option>
						)}
					{cableReferences.map((r) => (
						<option
							key={r.canonical_product_id}
							value={String(r.canonical_product_id) + ":" + r.product_revision}
						>
							{cableReferenceLabel(r, locale)}
						</option>
					))}
				</select>
			</label>
			<p className="sc-field-help">
				{t(
					"Selecting a reference does not change your declared cross-section or construction. They must match the manufacturer's facts. A saved revision is retained until you explicitly select a current one.",
					"Die Auswahl ändert Ihren erklärten Querschnitt oder Aufbau nicht. Beide müssen den Herstellerdaten entsprechen. Eine gespeicherte Revision bleibt erhalten, bis Sie ausdrücklich eine aktuelle auswählen.",
				)}
			</p>
			{selectedReference && (
				<CableReferenceFacts reference={selectedReference} locale={locale} />
			)}
			{source.fields}
			<ReferenceCurrentFields
				locale={locale}
				plan={plan}
				cable={cable}
				reference={selectedReference}
				referenceKey={referenceKey}
				savedReferenceKey={savedReferenceKey}
				choice={referenceCurrent}
				setChoice={setReferenceCurrent}
				confirmed={currentConfirmed}
				confirmationNeedsReview={confirmationNeedsReview}
				invalidateConfirmation={invalidateCurrentConfirmation}
				confirmedThisEdit={confirmedThisEdit}
				setConfirmed={(value) => {
					setCurrentConfirmed(value);
					setConfirmedThisEdit(value);
					if (value) setConfirmationNeedsReview(false);
				}}
			/>
			<fieldset>
				<legend>
					{t("Physical core roles", "Funktionen der physischen Adern")}
				</legend>
				<p>
					{t(
						"Assign every physical core explicitly. Each row is one core; PE and unused cores carry no current in this calculation. Core count never multiplies purchased cable length.",
						"Ordnen Sie jede physische Ader ausdrücklich zu. Jede Zeile steht für eine Ader; PE und unbenutzte Adern führen in dieser Berechnung keinen Strom. Die Aderzahl vervielfacht die Kabellänge nicht.",
					)}
				</p>
				{roles.map((r) => (
					<div key={r.id}>
						<ElectricalChoice
							name={r.id}
							label={t("Core role", "Aderfunktion")}
							value={r.role}
							onChange={invalidateCurrentConfirmation}
							options={[
								["dc_positive", "DC +"],
								["dc_negative", "DC −"],
								["line", t("Line", "Außenleiter")],
								["neutral", t("Neutral", "Neutralleiter")],
								["l1", "L1"],
								["l2", "L2"],
								["l3", "L3"],
								["pe", "PE"],
								["unused", t("Unused", "Unbenutzt")],
							]}
						/>
						<button
							type="button"
							className="sc-text-button"
							onClick={() => {
								invalidateCurrentConfirmation();
								setRolesTouched(true);
								setRoles((old) => old.filter((row) => row.id !== r.id));
							}}
						>
							{t("Remove core", "Ader entfernen")}
						</button>
					</div>
				))}
				<button
					type="button"
					className="sc-text-button"
					onClick={() => {
						invalidateCurrentConfirmation();
						setRolesTouched(true);
						setRoles((old) => [
							...old,
							{ id: installationId("core"), role: "" as CoreRole },
						]);
					}}
				>
					{t("Add core", "Ader hinzufügen")}
				</button>
			</fieldset>
		</GeometryForm>
	);
}
