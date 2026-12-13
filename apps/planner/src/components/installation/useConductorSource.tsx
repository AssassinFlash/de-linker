import { electricalText } from "./ElectricalConditionFields.tsx";
import { RevisionCode } from "./CableReferenceFacts.tsx";
import { conductorCandidates } from "../../domain/installationConductorComparison.ts";
import type { ConductorCandidate } from "../../domain/installationConductorComparison.ts";
import { useEffect, useState } from "react";
import type { CableRun } from "../../domain/installation.ts";
import type { EquipmentProduct } from "../../data/equipmentProducts.ts";

import { type NetworkFields } from "./NetworkFields.tsx";
function conductorCandidateKey(candidate: ConductorCandidate): string {
	return `candidate:${JSON.stringify([
		candidate.instanceId,
		candidate.product.id,
		candidate.product.product_revision,
		candidate.factId,
		candidate.documentId,
		candidate.documentRevision,
	])}`;
}

export function useConductorSource({
	cable,
	circuitId,
	plan,
	products,
	locale,
}: {
	cable: CableRun | null;
	circuitId: string;
	plan: NetworkFields["plan"];
	products: readonly EquipmentProduct[];
	locale: string;
}) {
	const t = (en: string, de: string) => electricalText(locale, en, de);
	const [manufacturerChoice, setManufacturerChoice] = useState(
		cable?.manufacturer_comparison ? "saved" : "none",
	);
	const [manufacturerConfirmed, setManufacturerConfirmed] = useState(
		cable?.manufacturer_comparison?.conditions_confirmed ?? false,
	);
	const [manufacturerConfirmedHere, setManufacturerConfirmedHere] =
		useState(false);
	const candidates = conductorCandidates(plan, products, locale);
	const eligible = candidates.filter((candidate) => {
		const circuit = plan.circuits.find((item) => item.id === circuitId);
		return (
			circuit?.kind === candidate.kind &&
			[circuit.start.instance_id, circuit.end.instance_id].includes(
				candidate.instanceId,
			)
		);
	});
	const activeManufacturer =
		manufacturerChoice === "saved"
			? eligible.find(
					(candidate) =>
						candidate.instanceId ===
							cable?.manufacturer_comparison?.instance_id &&
						candidate.product.id === cable.manufacturer_comparison.product_id &&
						candidate.product.product_revision ===
							cable.manufacturer_comparison.product_revision &&
						candidate.factId === cable.manufacturer_comparison.fact_id &&
						candidate.documentId ===
							cable.manufacturer_comparison.document_id &&
						candidate.documentRevision ===
							cable.manufacturer_comparison.document_revision,
				)
			: manufacturerChoice.startsWith("candidate:")
				? eligible.find(
						(candidate) =>
							conductorCandidateKey(candidate) === manufacturerChoice,
					)
				: undefined;
	const manufacturerAvailable = activeManufacturer !== undefined;
	useEffect(() => {
		if (manufacturerChoice !== "none" && !manufacturerAvailable) {
			setManufacturerConfirmed(false);
			setManufacturerConfirmedHere(false);
		}
	}, [manufacturerChoice, manufacturerAvailable]);

	function clearConfirmation() {
		setManufacturerConfirmed(false);
		setManufacturerConfirmedHere(false);
	}
	function attachTo(next: CableRun) {
		if (manufacturerChoice === "none") delete next.manufacturer_comparison;
		else {
			const saved =
				manufacturerChoice === "saved"
					? cable?.manufacturer_comparison
					: undefined;
			const selected = manufacturerChoice.startsWith("candidate:")
				? activeManufacturer
				: undefined;
			const circuit = plan.circuits.find((item) => item.id === next.circuit_id);
			if (!saved && (!selected || !circuit || !next.conductor))
				throw new Error("manufacturer_comparison_requires_conductor");
			if (
				selected &&
				(!circuit ||
					circuit.kind !== selected.kind ||
					![circuit.start.instance_id, circuit.end.instance_id].includes(
						selected.instanceId,
					))
			)
				throw new Error("manufacturer_comparison_requires_circuit");
			const identity = saved ?? {
				instance_id: selected!.instanceId,
				product_id: selected!.product.id,
				product_revision: selected!.product.product_revision,
				fact_id: selected!.factId,
				document_id: selected!.documentId,
				document_revision: selected!.documentRevision,
			};
			let context = saved?.confirmation_context;
			if (!context || manufacturerConfirmedHere) {
				if (!next.conductor || !circuit)
					throw new Error("manufacturer_comparison_requires_conductor");
				context = {
					circuit: {
						id: circuit.id,
						kind: circuit.kind,
						start: circuit.start,
						end: circuit.end,
					},
					construction: next.construction,
					conductor: {
						...next.conductor,
						cable_reference: next.conductor.cable_reference ?? null,
					},
					core_roles: next.core_roles ?? [],
				};
			}
			next.manufacturer_comparison = {
				...identity,
				conditions_confirmed: manufacturerConfirmed && manufacturerAvailable,
				confirmation_context: context,
			};
		}
	}
	return {
		attachTo,
		clearConfirmation,
		fields: (
			<>
				<label className="sc-field">
					<span>
						{t(
							"Equipment manufacturer cross-section instruction (optional)",
							"Herstellerangabe zum Leiterquerschnitt (optional)",
						)}
					</span>
					<select
						name="manufacturer_conductor"
						value={manufacturerChoice}
						onChange={(event) => {
							setManufacturerChoice(event.currentTarget.value);
							setManufacturerConfirmed(false);
							setManufacturerConfirmedHere(false);
						}}
					>
						<option value="none">
							{t("No manufacturer comparison", "Kein Herstellervergleich")}
						</option>
						{cable?.manufacturer_comparison && (
							<option value="saved">
								{t("Saved selection", "Gespeicherte Auswahl")} ·{" "}
								{cable.manufacturer_comparison.fact_id}
							</option>
						)}
						{manufacturerChoice.startsWith("candidate:") &&
							!activeManufacturer && (
								<option value={manufacturerChoice}>
									{t(
										"Selected source unavailable",
										"Ausgewählte Quelle nicht verfügbar",
									)}
								</option>
							)}
						{eligible.map((candidate) => (
							<option
								key={conductorCandidateKey(candidate)}
								value={conductorCandidateKey(candidate)}
							>
								{candidate.product.brand} {candidate.product.model} ·{" "}
								{candidate.label} · p. {candidate.page}
							</option>
						))}
					</select>
				</label>
				{manufacturerChoice !== "none" && (
					<>
						{activeManufacturer ? (
							<details open>
								<summary>
									{t("Manufacturer source", "Herstellerquelle")}
								</summary>
								<a
									href={`${activeManufacturer.url}#page=${activeManufacturer.page}`}
									target="_blank"
									rel="noreferrer"
								>
									{t("Document · page", "Dokument · Seite")}{" "}
									{activeManufacturer.page}
								</a>
								<blockquote>{activeManufacturer.quote}</blockquote>
								<p>
									{t("Document revision", "Dokumentrevision")}:{" "}
									<RevisionCode value={activeManufacturer.documentRevision} />
								</p>
							</details>
						) : (
							<p>
								{t(
									"The saved manufacturer source is unavailable. Select a current source or remove the comparison.",
									"Die gespeicherte Herstellerquelle ist nicht verfügbar. Wählen Sie eine aktuelle Quelle oder entfernen Sie den Vergleich.",
								)}
							</p>
						)}
						<p>
							{t(
								"Check that the manufacturer's instruction applies to this device and circuit, then compare the conductor cross-section.",
								"Prüfen Sie, ob die Herstellerangabe für dieses Gerät und diesen Stromkreis gilt. Vergleichen Sie anschließend den Leiterquerschnitt.",
							)}
						</p>
						<label>
							<input
								type="checkbox"
								name="manufacturer_confirmed"
								disabled={!activeManufacturer}
								checked={manufacturerConfirmed && manufacturerAvailable}
								onChange={(event) => {
									setManufacturerConfirmed(event.currentTarget.checked);
									setManufacturerConfirmedHere(event.currentTarget.checked);
								}}
							/>{" "}
							{t(
								"I confirm that this manufacturer instruction applies to this conductor and circuit.",
								"Ich bestätige, dass diese Herstellerangabe für diesen Leiter und Stromkreis gilt.",
							)}
						</label>
					</>
				)}
			</>
		),
	};
}
