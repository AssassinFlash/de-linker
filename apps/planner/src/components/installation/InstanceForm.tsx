import { electricalText } from "./ElectricalConditionFields.tsx";
import { CableSource, RevisionCode } from "./CableReferenceFacts.tsx";
import { useState } from "react";
import type {
	DeviceInstance,
	ConnectionPoint,
} from "../../domain/installation.ts";
import { installationId } from "../../domain/installation.ts";
import { sameJson } from "../../domain/draft.ts";
import { terminalCandidates } from "../../domain/installationTerminals.ts";
import type { TerminalBinding } from "../../domain/installationTerminals.ts";
import {
	communicationUseLabel,
	terminalDomainLabel,
} from "./installationLabels.ts";
import type { EquipmentProduct } from "../../data/equipmentProducts.ts";
import { GeometryForm, GeometryText } from "../design/GeometryForm.tsx";
import { __ } from "../../i18n.ts";

import {
	SourceChoice,
	Position,
	position,
	type NetworkFields,
} from "./NetworkFields.tsx";
export function InstanceForm({
	locale,
	geometry,
	plan,
	cancel,
	onValidity,
	instance,
	products,
	submit,
}: {
	instance: DeviceInstance | null;
	products: readonly EquipmentProduct[];
	submit: (value: DeviceInstance) => boolean;
} & NetworkFields) {
	const [instanceId] = useState(
		() => instance?.id ?? installationId("instance"),
	);
	const [productId, setProductId] = useState(
		instance
			? instance.product_id === null
				? "site"
				: String(instance.product_id)
			: "",
	);
	const [bindingEdits, setBindingEdits] = useState<
		Record<string, TerminalBinding | null>
	>({});
	const [ports, setPorts] = useState<
		{ id: string; before: ConnectionPoint | null }[]
	>(
		instance?.ports.map((p) => ({ id: p.id, before: p })) ?? [
			{ id: installationId("point"), before: null },
		],
	);
	const locked = new Set(
		plan.circuits
			.flatMap((c) => [c.start, c.end])
			.filter((p) => p.instance_id === instance?.id)
			.map((p) => p.port_id),
	);
	const selectedProduct = products.find((p) => String(p.id) === productId);
	const sameProduct =
		instance?.product_id != null && String(instance.product_id) === productId;
	const revision = sameProduct
		? instance!.product_revision
		: selectedProduct?.product_revision;
	const candidates =
		selectedProduct?.product_revision === revision
			? terminalCandidates(selectedProduct, instanceId)
			: [];
	const t = (en: string, de: string) => electricalText(locale, en, de);
	return (
		<GeometryForm
			title={__("Device instance or site connection", "linker-tools")}
			locale={locale}
			cancel={cancel}
			onValidity={onValidity}
			submit={(v) => {
				const raw = v.text("product");
				if (!raw) return false;
				const selected = products.find((p) => String(p.id) === raw);
				const same =
					instance?.product_id !== null && String(instance?.product_id) === raw;
				if (raw !== "site" && !selected && !same) return false;
				return submit({
					...(instance ?? {}),
					id: instanceId,
					name: v.text("name"),
					product_id:
						raw === "site" ? null : same ? instance!.product_id : selected!.id,
					product_revision:
						raw === "site"
							? null
							: same
								? instance!.product_revision
								: selected!.product_revision,
					source_id: v.text("source"),
					ports: ports.map((p) => {
						const port: ConnectionPoint = {
							...(p.before ?? {}),
							id: p.id,
							name: v.text(p.id + "name"),
							position: position(v, p.id),
						};
						if (Object.hasOwn(bindingEdits, p.id)) {
							const binding = bindingEdits[p.id];
							if (binding) port.terminal_binding = binding;
							else delete port.terminal_binding;
						}
						return port;
					}),
				});
			}}
		>
			<GeometryText
				name="name"
				label={__("Name", "linker-tools")}
				value={instance?.name ?? ""}
			/>
			<label className="sc-field">
				<span>{__("Device or site connection", "linker-tools")}</span>
				<select
					name="product"
					required
					value={productId}
					onChange={(event) => setProductId(event.currentTarget.value)}
				>
					<option value="">
						{__("Choose a product or site connection", "linker-tools")}
					</option>
					<option value="site">{__("Site connection", "linker-tools")}</option>
					{instance?.product_id &&
						!products.some((p) => p.id === instance.product_id) && (
							<option value={instance.product_id}>
								{__("Saved device · current data unavailable", "linker-tools")}
							</option>
						)}
					{products.map((p) => (
						<option key={p.id} value={p.id}>
							{p.brand} {p.model}
						</option>
					))}
				</select>
			</label>
			<SourceChoice
				geometry={geometry}
				{...(instance ? { value: instance.source_id } : {})}
			/>
			<p className="sc-field-help">
				{__(
					"Give each physical device its own name. Connection point names and positions describe your site; manufacturer ratings remain in the product data.",
					"linker-tools",
				)}
			</p>
			{ports.map((p) => {
				const binding = Object.hasOwn(bindingEdits, p.id)
					? (bindingEdits[p.id] ?? null)
					: (p.before?.terminal_binding ?? null);
				const candidate = candidates.find((c) => sameJson(c.binding, binding));
				const candidateIndex = candidates.findIndex((c) =>
					sameJson(c.binding, binding),
				);
				const choice =
					binding === null
						? "none"
						: sameJson(binding, p.before?.terminal_binding)
							? "saved"
							: candidateIndex >= 0
								? `candidate:${candidateIndex}`
								: "retained";
				return (
					<fieldset key={p.id}>
						<GeometryText
							name={p.id + "name"}
							label={__("Connection point name", "linker-tools")}
							value={p.before?.name ?? ""}
						/>
						<Position
							prefix={p.id}
							value={p.before?.position ?? null}
							locale={locale}
						/>
						<label className="sc-field">
							<span>
								{t(
									"Manufacturer terminal (optional)",
									"Herstelleranschluss (optional)",
								)}
							</span>
							<select
								name={p.id + "terminal"}
								value={choice}
								onChange={(event) => {
									const value = event.currentTarget.value;
									const next =
										value === "saved"
											? (p.before?.terminal_binding ?? null)
											: value.startsWith("candidate:")
												? (candidates[Number(value.slice(10))]?.binding ?? null)
												: null;
									setBindingEdits((old) => ({ ...old, [p.id]: next }));
								}}
							>
								<option value="none">
									{t(
										"No manufacturer terminal selected",
										"Kein Herstelleranschluss ausgewählt",
									)}
								</option>
								{p.before?.terminal_binding && (
									<option value="saved">
										{t("Saved selection", "Gespeicherte Auswahl")} ·{" "}
										{p.before.terminal_binding.terminal} ·{" "}
										{p.before.terminal_binding.fact_id}
									</option>
								)}
								{choice === "retained" && binding && (
									<option value="retained">
										{t(
											"Selection kept from another product",
											"Auswahl eines anderen Produkts beibehalten",
										)}{" "}
										· {binding.terminal} · {binding.fact_id}
									</option>
								)}
								{candidates.map((c, index) => (
									<option
										key={JSON.stringify(c.binding)}
										value={`candidate:${index}`}
									>
										{c.binding.terminal} ·{" "}
										{locale.startsWith("de")
											? c.fact.label.de
											: c.fact.label.en}
									</option>
								))}
							</select>
						</label>
						{!candidates.length && (
							<p className="sc-field-help">
								{t(
									"No documented terminal choices are available for the selected product revision. A saved selection remains until you change or clear it.",
									"Für die ausgewählte Produktrevision sind keine dokumentierten Anschlussoptionen verfügbar. Eine gespeicherte Auswahl bleibt erhalten, bis Sie sie ändern oder entfernen.",
								)}
							</p>
						)}
						{binding && !candidate && (
							<p className="sc-field-help">
								{t("Saved source", "Gespeicherte Quelle")}:{" "}
								<RevisionCode value={binding.document_id} /> ·{" "}
								<RevisionCode value={binding.document_revision} />
							</p>
						)}
						{candidate && (
							<>
								<p>
									{t(
										"Documented terminal domain",
										"Dokumentierter Anschlussbereich",
									)}
									:{" "}
									{terminalDomainLabel(
										candidate.fact.specification.terminal_domain,
										locale,
									)}{" "}
									· {t("Documented use", "Dokumentierter Verwendungszweck")}:{" "}
									{candidate.fact.specification.terminal_use
										? communicationUseLabel(
												candidate.fact.specification.terminal_use,
												locale,
											)
										: t("Not documented", "Nicht dokumentiert")}
								</p>
								<CableSource source={candidate.fact.source} locale={locale} />
							</>
						)}
						<button
							type="button"
							className="sc-text-button"
							disabled={ports.length === 1 || locked.has(p.id)}
							onClick={() =>
								setPorts((old) => old.filter((row) => row.id !== p.id))
							}
						>
							{__("Remove connection point", "linker-tools")}
						</button>
					</fieldset>
				);
			})}
			<button
				type="button"
				className="sc-button"
				onClick={() =>
					setPorts((old) => [
						...old,
						{ id: installationId("point"), before: null },
					])
				}
			>
				{__("Add connection point", "linker-tools")}
			</button>
		</GeometryForm>
	);
}
