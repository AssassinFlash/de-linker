import { ProductPicker } from "../shared/ProductPicker.tsx";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import type {
	BatteryAssemblies,
	EquipmentProduct,
} from "../../data/equipmentProducts.ts";
import type { JsonObject } from "../../data/protocol.ts";
import {
	comparisonModels,
	equipmentDraft,
	type EquipmentUse,
	type PartUse,
} from "../../domain/equipment.ts";
import { __ } from "../../i18n.ts";

export function EquipmentDeclarations({
	client,
	scope,
	locale,
	source,
	products,
	assemblies,
	disabled,
	solarOnly,
	keepInverter,
	changeInverterUse,
	change,
}: {
	client: PlannerClient;
	scope: string;
	locale: string;
	source: JsonObject;
	products: readonly EquipmentProduct[];
	assemblies: BatteryAssemblies;
	disabled: boolean;
	solarOnly: boolean;
	keepInverter: boolean;
	changeInverterUse?: (value: PartUse) => void;
	change: (patch: JsonObject) => void;
}) {
	const setup = equipmentDraft(source);
	const use = (setup.equipment_use as EquipmentUse | null | undefined) ?? {
		inverter: "new",
		battery: "new",
	};
	const partUse = (part: "inverter" | "battery", value: PartUse) => {
		const revised = { ...use, [part]: value };
		return revised.inverter === "new" && revised.battery === "new"
			? null
			: revised;
	};
	const fixedModules =
		assemblies[String(setup.battery_product_id)]?.fixed_modules_per_stack;
	const positiveCount = (
		name: "modules_per_stack" | "parallel_stacks",
		label: string,
	) => (
		<label className="sc-field">
			<span>{label}</span>
			<input
				type="number"
				min={1}
				step={1}
				max={Number.MAX_SAFE_INTEGER}
				disabled={disabled}
				value={String(setup[name] ?? "")}
				onChange={(event) => {
					const count = event.currentTarget.valueAsNumber;
					change({
						[name]: Number.isSafeInteger(count) && count > 0 ? count : null,
					});
				}}
			/>
		</label>
	);
	const choices = (
		part: "inverter" | "battery",
		label: string,
		useLabel: string,
		options: readonly EquipmentProduct[],
	) => {
		const field = `${part}_product_id`;
		const keep = part === "inverter" && keepInverter;
		const selected =
			use[part] === "retain"
				? setup[field]
				: keep
					? null
					: comparisonModels(setup)[field];
		const current = options.some((product) => product.id === selected);
		const chooseModel = (id: number | null) =>
			change({
				[field]: id,
				...(id === null
					? { equipment_use: partUse(part, "new") }
					: keep
						? { equipment_use: partUse(part, "retain") }
						: {}),
				...(part === "battery"
					? { modules_per_stack: null, parallel_stacks: null }
					: {}),
			});
		return (
			<>
				<div className="sc-model-field">
					<label className="sc-field">
						<span>{label}</span>
						<select
							value={String(selected ?? "")}
							disabled={disabled}
							onChange={(event) =>
								chooseModel(
									options.find(
										(p) => String(p.id) === event.currentTarget.value,
									)?.id ?? null,
								)
							}
						>
							<option value="">{__("Not specified", "linker-tools")}</option>
							{selected != null && !current && (
								<option value={String(selected)}>
									{__("Saved product unavailable", "linker-tools")}
								</option>
							)}
							{options.map((product) => (
								<option key={product.id} value={product.id}>
									{`${product.brand} ${product.model}`.trim()}
								</option>
							))}
						</select>
					</label>
					<ProductPicker
						options={options}
						client={client}
						scope={scope}
						locale={locale}
						disabled={disabled}
						selected={selected}
						onSelect={chooseModel}
					/>
				</div>
				<label className="sc-field">
					<span>{useLabel}</span>
					<select
						value={keep ? "retain" : use[part]}
						disabled={disabled}
						onChange={(event) => {
							const value = event.currentTarget.value as PartUse;
							if (value === "retain" && !current) return;
							if (part === "inverter" && changeInverterUse)
								changeInverterUse(value);
							else change({ equipment_use: partUse(part, value) });
						}}
					>
						<option value="new">{__("Buy new", "linker-tools")}</option>
						<option value="retain" disabled={!current && !keep}>
							{__("Keep existing", "linker-tools")}
						</option>
						<option value="replace">
							{__("Replace existing", "linker-tools")}
						</option>
					</select>
				</label>
			</>
		);
	};
	return (
		<>
			<div className="sc-fields">
				{choices(
					"inverter",
					__("Inverter or integrated storage system", "linker-tools"),
					__("Inverter use", "linker-tools"),
					products.filter(
						(product) =>
							product.device_class === "inverters" ||
							Object.hasOwn(product.figures, "ac_output_kw_nominal"),
					),
				)}
				{!solarOnly &&
					choices(
						"battery",
						__("Battery or storage system", "linker-tools"),
						__("Battery use", "linker-tools"),
						products.filter((product) =>
							[
								"system_usable_energy_kwh",
								"system_nominal_energy_kwh",
								"module_energy_kwh_nominal",
								"module_energy_kwh_usable",
							].some((figure) => Object.hasOwn(product.figures, figure)),
						),
					)}
				{!solarOnly && use.battery === "retain" && (
					<>
						{fixedModules == null ? (
							positiveCount(
								"modules_per_stack",
								__("Modules per stack", "linker-tools"),
							)
						) : (
							<label className="sc-field">
								<span>{__("Modules per stack", "linker-tools")}</span>
								<input readOnly value={fixedModules} />
							</label>
						)}
						{positiveCount(
							"parallel_stacks",
							__("Parallel stacks", "linker-tools"),
						)}
					</>
				)}
			</div>
			{Array.isArray(setup.accessory_product_ids) &&
				setup.accessory_product_ids.length > 0 && (
					<ul>
						{setup.accessory_product_ids.map((id) => {
							const accessory = products.find((product) => product.id === id);
							return (
								<li key={String(id)}>
									{accessory
										? `${accessory.brand} ${accessory.model}`.trim()
										: __("Saved product unavailable", "linker-tools")}
								</li>
							);
						})}
					</ul>
				)}
		</>
	);
}
