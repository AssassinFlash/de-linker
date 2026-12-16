import { EquipmentDeclarations } from "./EquipmentDeclarations.tsx";
import { ProductCard } from "../shared/ProductCard.tsx";
import { CatalogStatus } from "../shared/CatalogStatus.tsx";
import { useProductCards } from "../../data/productCards.ts";
import { useState } from "react";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import { useEquipmentProducts } from "../../data/equipmentProducts.ts";
import type { JsonObject } from "../../data/protocol.ts";
import {
	changeEquipment,
	equipmentDraft,
	factoryEquipment,
} from "../../domain/equipment.ts";
import {
	applyEquipmentContext,
	beginPlant,
	equipmentContext,
	hasPlant,
	plantIdentity,
	plantInputs,
	readPlantDraft,
	singleSystem,
} from "../../domain/equipmentPlant.ts";
import { invalidateEnergyReplay } from "../../domain/energyScenario.ts";
import { readPvPlantStringPlan } from "../../domain/pvPlantStrings.ts";
import { readBrief } from "../../domain/brief.ts";
import { __, sprintf } from "../../i18n.ts";

import {
	retainsUnverifiedInverter,
	editInverterIntent,
	existingSystem,
	changeExistingSystem,
	type ExistingSystem,
} from "../../domain/existingSystem.ts";

export function ProjectEquipment({
	inputs,
	client,
	scope,
	disabled,
	edit,
	initiallyOpen = false,
}: {
	inputs: JsonObject;
	client: PlannerClient;
	scope: string;
	disabled: boolean;
	edit: (operation: (inputs: JsonObject) => JsonObject) => boolean;
	initiallyOpen?: boolean;
}) {
	const authorized = client.isCurrentScope(scope);
	const catalog = useEquipmentProducts(client, scope, authorized);
	const [transitionError, setTransitionError] = useState(false);
	const plant = hasPlant(inputs) ? readPlantDraft(inputs) : null;
	const existing = existingSystem(inputs);
	const wiring =
		inputs.pv_plant_string_plan === undefined
			? []
			: readPvPlantStringPlan(inputs.pv_plant_string_plan).units;
	const canReturn =
		plant?.units.length === 1 &&
		!plant.parallel_groups.length &&
		wiring.every(
			(unit) =>
				unit.unit_id === plant.units[0]?.id &&
				unit.inverter_instance_id === null,
		);
	const productData =
		authorized && !catalog.isError && catalog.data?.prepared
			? catalog.data
			: undefined;
	const scopeOfWork =
		inputs.brief === undefined ? null : readBrief(inputs.brief).system_scope;
	const solarOnly = scopeOfWork === "pv_only";
	const productIds = (
		plant ? plant.units.map((unit) => unit.inputs) : [inputs]
	).flatMap((source) => {
		const setup = equipmentDraft(source);
		return [
			setup.inverter_product_id,
			setup.battery_product_id,
			...(setup.accessory_product_ids as number[]),
		].filter((id): id is number => typeof id === "number");
	});
	const locale = document.documentElement.lang || "en";
	const cards = useProductCards(client, scope, locale, productIds);
	function changeExisting(patch: Partial<ExistingSystem> | null) {
		if (disabled || !client.isCurrentScope(scope)) return;
		edit((current) =>
			patch === null || patch.keep_inverter !== undefined
				? editInverterIntent(
						current,
						patch === null ? null : patch.keep_inverter ? "retain" : "new",
						true,
					)
				: changeExistingSystem(current, patch),
		);
	}

	function update(transform: (current: JsonObject) => JsonObject) {
		if (disabled || !client.isCurrentScope(scope)) return;
		setTransitionError(false);
		edit((current) =>
			invalidateEnergyReplay(
				applyEquipmentContext(current, equipmentContext(transform(current))),
			),
		);
	}
	function unitName(index: number) {
		return sprintf(__("System %d", "linker-tools"), index);
	}
	function newUnit(index: number) {
		return { id: plantIdentity("system"), name: unitName(index) };
	}
	function changeArrangement(multiple: boolean) {
		if (multiple === Boolean(plant)) return;
		if (multiple) {
			const first = newUnit(1),
				second = newUnit(2);
			update((current) => beginPlant(current, first, second));
		} else {
			try {
				update(singleSystem);
			} catch {
				setTransitionError(true);
			}
		}
	}
	function updateUnit(
		id: string,
		patch: { name: string } | { hardware: JsonObject },
	) {
		update((current) => {
			const existing = readPlantDraft(current);
			return plantInputs(current, {
				...existing,
				units: existing.units.map((unit) =>
					unit.id !== id
						? unit
						: "name" in patch
							? { ...unit, name: patch.name }
							: {
									...unit,
									inputs: updateHardware(unit.inputs, patch.hardware),
								},
				),
			});
		});
	}
	function updateHardware(source: JsonObject, patch: JsonObject) {
		const amended = changeEquipment(source, patch);
		return changeEquipment(
			amended,
			factoryEquipment(equipmentDraft(amended), productData!.assemblies),
		);
	}
	const capacityField = (
		label: string,
		setup: JsonObject,
		change: (kw: number | null) => void,
	) =>
		scopeOfWork !== "storage_only" && (
			<label className="sc-field">
				<span>{label} (kWp)</span>
				<input
					type="number"
					min="0"
					step="any"
					disabled={disabled || !productData}
					value={String(setup.pv_dc_kw ?? "")}
					onChange={(event) => {
						const input = event.currentTarget;
						if (input.validity.valid)
							change(input.value === "" ? null : input.valueAsNumber);
					}}
				/>
			</label>
		);
	const declarations = (
		source: JsonObject,
		primary: boolean,
		change: (patch: JsonObject) => void,
	) => (
		<EquipmentDeclarations
			client={client}
			scope={scope}
			locale={locale}
			source={source}
			products={productData?.products ?? []}
			assemblies={productData?.assemblies ?? {}}
			disabled={disabled || !productData}
			solarOnly={solarOnly}
			keepInverter={primary && existing?.keep_inverter === true}
			{...(primary &&
				existing && {
					changeInverterUse: (value) => {
						if (disabled || !client.isCurrentScope(scope)) return;
						edit((current) => editInverterIntent(current, value));
					},
				})}
			change={change}
		/>
	);
	return (
		<section
			className="sc-existing-system"
			aria-label={__("System arrangement", "linker-tools")}
		>
			<label className="sc-check">
				<input
					type="checkbox"
					checked={Boolean(existing)}
					disabled={disabled || !authorized}
					onChange={(event) =>
						changeExisting(event.currentTarget.checked ? {} : null)
					}
				/>{" "}
				{__("There is an existing system", "linker-tools")}
			</label>
			{existing && (
				<div className="sc-fields">
					<label className="sc-field">
						<span>{__("Existing system name", "linker-tools")}</span>
						<input
							maxLength={256}
							value={existing.name}
							disabled={disabled || !authorized}
							onChange={(event) =>
								changeExisting({ name: event.currentTarget.value })
							}
						/>
					</label>
					<label className="sc-field">
						<span>{__("Existing inverter power (kW)", "linker-tools")}</span>
						<input
							type="number"
							min="0"
							step="any"
							value={existing.inverter_power_kw ?? ""}
							disabled={disabled || !authorized}
							onChange={(event) => {
								const kw = event.currentTarget.valueAsNumber;
								changeExisting({
									inverter_power_kw: Number.isFinite(kw) && kw > 0 ? kw : null,
								});
							}}
						/>
					</label>
					<label className="sc-check sc-field-wide">
						<input
							type="checkbox"
							checked={existing.keep_inverter}
							disabled={disabled || !authorized}
							onChange={(event) =>
								changeExisting({ keep_inverter: event.currentTarget.checked })
							}
						/>{" "}
						{__("Keep the existing inverter", "linker-tools")}
					</label>
				</div>
			)}
			{retainsUnverifiedInverter(inputs) && (
				<p className="sc-muted">
					{__(
						"You can continue with the existing inverter. Confirm its model to check equipment compatibility.",
						"linker-tools",
					)}
				</p>
			)}
			{productIds.length > 0 && (
				<section className="sc-selected-products" data-selected-equipment>
					<h3>{__("Selected products", "linker-tools")}</h3>
					<CatalogStatus
						pending={cards.isPending}
						failed={cards.isError}
						retry={() => void cards.refetch()}
					/>
					<div className="linker-product-list">
						{[...new Set(productIds)].map((id) => {
							const card = cards.isSuccess ? cards.data.get(id) : undefined;
							const known = productData?.products.find(
								(item) => item.id === id,
							);
							if (!known && !card && !cards.isSuccess) return null;
							const label =
								card?.label ||
								(known
									? [known.brand, known.model].filter(Boolean).join(" ")
									: __("Saved product unavailable", "linker-tools"));
							return (
								<ProductCard key={id} {...card} label={label}>
									{cards.isSuccess && !card && known
										? __("Saved product unavailable", "linker-tools")
										: null}
								</ProductCard>
							);
						})}
					</div>
				</section>
			)}
			<details
				className="sc-project-equipment"
				open={plant || initiallyOpen ? true : undefined}
			>
				<summary>
					{__("Equipment and system arrangement", "linker-tools")}
				</summary>
				<div className="sc-actions">
					<button
						type="button"
						className="sc-button"
						aria-pressed={!plant}
						disabled={disabled || !authorized || Boolean(plant && !canReturn)}
						onClick={() => changeArrangement(false)}
					>
						{__("Single system", "linker-tools")}
					</button>
					<button
						type="button"
						className="sc-button"
						aria-pressed={Boolean(plant)}
						disabled={disabled || !authorized}
						onClick={() => changeArrangement(true)}
					>
						{__("Multiple systems", "linker-tools")}
					</button>
				</div>
				{plant && !canReturn && (
					<p className="sc-muted">
						{__(
							"To switch to a single system, keep one system and resolve its wiring and coordination groups.",
							"linker-tools",
						)}
					</p>
				)}
				{transitionError && (
					<p role="alert">
						{__(
							"This system arrangement could not be changed.",
							"linker-tools",
						)}
					</p>
				)}

				{catalog.isError ? (
					<p role="alert">
						{__("Product data could not be loaded.", "linker-tools")}{" "}
						<button
							type="button"
							className="sc-button"
							disabled={!authorized}
							onClick={() => void catalog.refetch()}
						>
							{__("Try again", "linker-tools")}
						</button>
					</p>
				) : authorized && catalog.isPending ? (
					<p role="status">{__("Loading product data…", "linker-tools")}</p>
				) : authorized && catalog.data && !productData ? (
					<p role="status">
						{__("Current product data is being prepared.", "linker-tools")}
					</p>
				) : null}
				{plant ? (
					<>
						{capacityField(
							__("Total PV nameplate rating", "linker-tools"),
							plant.requirements,
							(pv_dc_kw) =>
								update((current) => {
									const draft = readPlantDraft(current);
									return plantInputs(current, {
										...draft,
										requirements: { ...draft.requirements, pv_dc_kw },
									});
								}),
						)}
						{plant.units.map((unit, index) => (
							<fieldset
								key={unit.id}
								data-project-system={unit.id}
								className="sc-card"
								disabled={disabled || !authorized}
							>
								<legend>{unit.name || unitName(index + 1)}</legend>
								<label className="sc-field">
									<span>{__("System name", "linker-tools")}</span>
									<input
										required
										maxLength={256}
										value={unit.name}
										onChange={(event) =>
											updateUnit(unit.id, { name: event.currentTarget.value })
										}
									/>
								</label>
								{capacityField(
									__("Allocated PV nameplate rating", "linker-tools"),
									equipmentDraft(unit.inputs),
									(pv_dc_kw) => updateUnit(unit.id, { hardware: { pv_dc_kw } }),
								)}
								{declarations(unit.inputs, index === 0, (hardware) =>
									updateUnit(unit.id, { hardware }),
								)}
								<button
									className="sc-button"
									type="button"
									disabled={
										plant.units.length === 1 ||
										(existing?.keep_inverter && index === 0) ||
										wiring.some((row) => row.unit_id === unit.id) ||
										plant.parallel_groups.some((group) =>
											group.unit_ids.includes(unit.id),
										)
									}
									onClick={() =>
										update((current) => {
											const existing = readPlantDraft(current);
											return plantInputs(current, {
												...existing,
												units: existing.units.filter(
													(item) => item.id !== unit.id,
												),
											});
										})
									}
								>
									{__("Remove system", "linker-tools")}
								</button>
							</fieldset>
						))}
						<button
							className="sc-button"
							type="button"
							disabled={disabled || !authorized}
							onClick={() => {
								const unit = newUnit(plant.units.length + 1);
								update((current) => {
									const existing = readPlantDraft(current);
									return plantInputs(current, {
										...existing,
										units: [
											...existing.units,
											{
												...unit,
												inputs: { equipment_setup: equipmentDraft({}) },
											},
										],
									});
								});
							}}
						>
							{__("Add system", "linker-tools")}
						</button>
					</>
				) : (
					declarations(inputs, true, (patch) =>
						update((current) => updateHardware(current, patch)),
					)
				)}
			</details>
		</section>
	);
}

export default ProjectEquipment;
