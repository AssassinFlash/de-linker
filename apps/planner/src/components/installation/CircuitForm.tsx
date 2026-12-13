import {
	ElectricalConditionFields,
	operatingCondition,
	electricalText,
} from "./ElectricalConditionFields.tsx";
import { useState } from "react";
import type {
	InstallationCircuit,
	InstallationInputs,
	Endpoint,
} from "../../domain/installation.ts";
import { installationId } from "../../domain/installation.ts";
import { GeometryForm, GeometryText } from "../design/GeometryForm.tsx";
import { __ } from "../../i18n.ts";

import { type NetworkFields } from "./NetworkFields.tsx";
const endpointValue = (e: Endpoint) => e.instance_id + ":" + e.port_id;
function EndpointChoice({
	plan,
	name,
	value,
}: {
	plan: InstallationInputs;
	name: string;
	value?: Endpoint;
}) {
	return (
		<label className="sc-field">
			<span>
				{name === "start"
					? __("From connection point", "linker-tools")
					: __("To connection point", "linker-tools")}
			</span>
			<select
				required
				name={name}
				defaultValue={value ? endpointValue(value) : ""}
			>
				<option value="">
					{__("Choose a connection point", "linker-tools")}
				</option>
				{plan.instances.flatMap((d) =>
					d.ports.map((p) => (
						<option key={d.id + ":" + p.id} value={d.id + ":" + p.id}>
							{d.name} · {p.name}
						</option>
					)),
				)}
			</select>
		</label>
	);
}
export function CircuitForm({
	locale,
	plan,
	cancel,
	onValidity,
	circuit,
	submit,
}: {
	circuit: InstallationCircuit | null;
	submit: (value: InstallationCircuit) => boolean;
} & NetworkFields) {
	const [kind, setKind] = useState<InstallationCircuit["kind"] | "">(
		circuit?.kind ?? "",
	);
	const [communicationUse, setCommunicationUse] = useState<
		NonNullable<InstallationCircuit["communication_use"]> | ""
	>(circuit?.communication_use ?? "");
	const [communicationTouched, setCommunicationTouched] = useState(false);
	const [conditions, setConditions] = useState<
		{
			id: string;
			before:
				| import("../../domain/installationElectrical.ts").CircuitOperatingCondition
				| null;
		}[]
	>(
		() =>
			circuit?.operating_conditions?.map((before) => ({
				id: before.id,
				before,
			})) ?? [],
	);
	const [conditionsTouched, setConditionsTouched] = useState(false);
	const t = (en: string, de: string) => electricalText(locale, en, de);
	return (
		<GeometryForm
			title={__("Circuit", "linker-tools")}
			locale={locale}
			cancel={cancel}
			onValidity={onValidity}
			submit={(v) => {
				const a = v.text("start").split(":"),
					b = v.text("end").split(":");
				if (a.length !== 2 || b.length !== 2) return false;
				const next: InstallationCircuit = {
					...(circuit ?? {}),
					...(conditionsTouched || circuit?.operating_conditions !== undefined
						? {
								operating_conditions: conditions.map((row) =>
									operatingCondition(v, row.id),
								),
							}
						: {}),
					id: circuit?.id ?? installationId("circuit"),
					name: v.text("name"),
					kind: kind as InstallationCircuit["kind"],
					start: { instance_id: a[0]!, port_id: a[1]! },
					end: { instance_id: b[0]!, port_id: b[1]! },
				};
				if (kind !== "control" && next.communication_use != null)
					delete next.communication_use;
				else if (kind === "control" && communicationTouched) {
					if (communicationUse) next.communication_use = communicationUse;
					else delete next.communication_use;
				}
				return submit(next);
			}}
		>
			<GeometryText
				name="name"
				label={__("Name", "linker-tools")}
				value={circuit?.name ?? ""}
			/>
			<label className="sc-field">
				<span>{__("Connection type", "linker-tools")}</span>
				<select
					name="kind"
					value={kind}
					onChange={(event) =>
						setKind(
							event.currentTarget.value as InstallationCircuit["kind"] | "",
						)
					}
					required
				>
					<option value="">
						{__("Choose connection type", "linker-tools")}
					</option>
					{[
						["pv_dc", __("PV DC", "linker-tools")],
						["battery_dc", __("Battery DC", "linker-tools")],
						["ac", __("AC", "linker-tools")],
						["control", __("Control / communication", "linker-tools")],
						["protective_earth", __("Protective earthing", "linker-tools")],
						["other", __("Other", "linker-tools")],
					].map(([key, label]) => (
						<option key={key} value={key}>
							{label}
						</option>
					))}
				</select>
			</label>
			{kind === "control" && (
				<label className="sc-field">
					<span>
						{t(
							"Communication use (optional)",
							"Kommunikationszweck (optional)",
						)}
					</span>
					<select
						name="communication_use"
						value={communicationUse}
						onChange={(event) => {
							setCommunicationTouched(true);
							setCommunicationUse(
								event.currentTarget.value as typeof communicationUse,
							);
						}}
					>
						<option value="">{t("Not declared", "Nicht angegeben")}</option>
						<option value="external_communication">
							{t("External communication", "Externe Kommunikation")}
						</option>
						<option value="internal_communication">
							{t("Internal communication", "Interne Kommunikation")}
						</option>
					</select>
				</label>
			)}
			<EndpointChoice
				plan={plan}
				name="start"
				{...(circuit ? { value: circuit.start } : {})}
			/>
			<EndpointChoice
				plan={plan}
				name="end"
				{...(circuit ? { value: circuit.end } : {})}
			/>
			<p className="sc-field-help">
				{t(
					"Operating conditions are optional. Enter the actual current, voltage, temperature and source. No electrical assumptions are supplied.",
					"Betriebsbedingungen sind optional. Geben Sie tatsächlichen Strom, Spannung, Temperatur und Quelle an. Elektrische Annahmen werden nicht ergänzt.",
				)}
			</p>
			{conditions.map((row) => (
				<div key={row.id}>
					<ElectricalConditionFields
						id={row.id}
						before={row.before}
						locale={locale}
					/>
					<button
						type="button"
						className="sc-text-button"
						onClick={() => {
							setConditionsTouched(true);
							setConditions((old) => old.filter((r) => r.id !== row.id));
						}}
					>
						{t("Remove operating condition", "Betriebszustand entfernen")}
					</button>
				</div>
			))}
			<button
				type="button"
				className="sc-button"
				onClick={() => {
					setConditionsTouched(true);
					setConditions((old) => [
						...old,
						{ id: installationId("condition"), before: null },
					]);
				}}
			>
				{t("Add operating condition", "Betriebszustand hinzufügen")}
			</button>
		</GeometryForm>
	);
}
