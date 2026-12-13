import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { JsonObject } from "../../data/protocol.ts";
import type { EquipmentCandidate } from "../../data/equipmentSearch.ts";
import { isPlantCandidate } from "../../data/equipmentSearch.ts";
import { readObject } from "../../data/readProtocol.ts";
import type { EquipmentSelection } from "../../domain/equipment.ts";
import { ProductCard } from "../shared/ProductCard.tsx";
import { CatalogStatus } from "../shared/CatalogStatus.tsx";
import { useProductCards } from "../../data/productCards.ts";
import { __ } from "../../i18n.ts";
import { productName } from "./candidatePresentation.ts";

export function CandidateMaterials({
	client,
	scope,
	candidate,
	assessment,
	locale,
}: {
	client: PlannerClient;
	scope: string;
	candidate: EquipmentCandidate;
	assessment: JsonObject;
	locale: string;
}) {
	const format = (value: number) => new Intl.NumberFormat(locale).format(value);
	const selectedProducts = new Map(
		((assessment?.selected_products ?? []) as JsonObject[]).map((product) => [
			product.product_id,
			product,
		]),
	);
	const useLabel = (use: string) =>
		use === "retain"
			? __("Retained on site", "linker-tools")
			: use === "replace"
				? __("Replacement equipment", "linker-tools")
				: __("New equipment", "linker-tools");
	const selection = isPlantCandidate(candidate) ? null : candidate.selection;
	const part = assessment;
	const lines = part.provisional_bill_of_materials as JsonObject[];
	const cards = useProductCards(
		client,
		scope,
		locale,
		lines.map((row) => Number(row.product_id)),
	);
	return (
		<>
			<CatalogStatus
				pending={cards.isPending && lines.length > 0}
				failed={cards.isError}
				retry={() => void cards.refetch()}
			/>
			{lines.map((line, index) => {
				let use = "new";
				if (selection) {
					if (line.product_id === selection.inverter_product_id)
						use = selection.equipment_use?.inverter ?? "new";
					else if (line.product_id === selection.battery_product_id)
						use = selection.equipment_use?.battery ?? "new";
				}
				const controllerGroups =
					candidate && isPlantCandidate(candidate)
						? candidate.plant.parallel_groups.filter(
								(group) => group.controller_product_id === line.product_id,
							)
						: [];
				const allocations =
					!selection && Array.isArray(part.systems)
						? (part.systems as JsonObject[]).flatMap((system) => {
								const unitSelection = readObject(
									system.selection,
								) as EquipmentSelection;
								const unitBill = readObject(system.assessment)
									.provisional_bill_of_materials as JsonObject[];
								return unitBill
									.filter((unitLine) => unitLine.product_id === line.product_id)
									.map((unitLine) => ({
										name: String(system.name),
										quantity: unitLine.quantity,
										use:
											line.product_id === unitSelection.inverter_product_id
												? (unitSelection.equipment_use?.inverter ?? "new")
												: line.product_id === unitSelection.battery_product_id
													? (unitSelection.equipment_use?.battery ?? "new")
													: "new",
									}));
							})
						: [];
				const product = { ...selectedProducts.get(line.product_id), ...line };
				const card = cards.isSuccess
					? cards.data.get(Number(line.product_id))
					: undefined;
				return (
					<div className="sc-equipment sc-material-row" key={index}>
						<ProductCard
							{...card}
							label={productName(product)}
							quantity={
								line.quantity === null
									? __("Quantity to confirm", "linker-tools")
									: `× ${format(Number(line.quantity))}`
							}
						>
							{cards.isSuccess && !card && (
								<small>{__("Saved product unavailable", "linker-tools")}</small>
							)}
							{typeof product.sku === "string" && (
								<p className="sc-muted">{product.sku}</p>
							)}
							{allocations.map((allocation, i) => (
								<p key={i}>
									{allocation.name} · {useLabel(allocation.use)} ·{" "}
									{allocation.quantity === null
										? __("Quantity to confirm", "linker-tools")
										: `× ${format(Number(allocation.quantity))}`}
								</p>
							))}
							{controllerGroups.map((group) => (
								<p key={group.id}>
									{__("Shared controller", "linker-tools")} ·{" "}
									{useLabel(group.controller_use ?? "new")}
								</p>
							))}
							{!allocations.length && !controllerGroups.length && (
								<p>{useLabel(use)}</p>
							)}
						</ProductCard>
					</div>
				);
			})}
		</>
	);
}
