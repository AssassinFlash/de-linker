import { ProfilePeriod } from "./ProfilePeriod.tsx";
import type { JsonObject } from "../../data/protocol.ts";
import { readRetainedInverter } from "../../data/equipmentSearch.ts";
import { __ } from "../../i18n.ts";

/** An unverified retained inverter has measurements but no equipment candidate. */
export function RetainedInverter({
	source,
	format,
	locale,
}: {
	locale: string;
	source: unknown;
	format: (n: number) => string;
}) {
	const { existing, requirements, units, profile } =
		readRetainedInverter(source);
	const demandRows = (values: JsonObject) =>
		[
			[__("Installed PV power", "linker-tools"), values.pv_dc_kw, "kWp"],
			[
				__("Required usable storage", "linker-tools"),
				values.required_usable_kwh,
				"kWh",
			],
			[
				__("Required discharge power", "linker-tools"),
				values.required_discharge_ac_kw,
				"kW",
			],
		].flatMap(([label, value, unit]) =>
			typeof value === "number"
				? [
						<div key={String(label)}>
							<dt>{String(label)}</dt>
							<dd>
								{format(value)} {String(unit)}
							</dd>
						</div>,
					]
				: [],
		);
	const connectionRows = (values: JsonObject) => (
		<>
			{typeof values.grid_phase === "number" && (
				<div>
					<dt>{__("Grid phases", "linker-tools")}</dt>
					<dd>{values.grid_phase}</dd>
				</div>
			)}
			{values.operating_mode && (
				<div>
					<dt>{__("Operating mode", "linker-tools")}</dt>
					<dd>
						{values.operating_mode === "backup"
							? __("Backup", "linker-tools")
							: __("Grid-connected", "linker-tools")}
					</dd>
				</div>
			)}
		</>
	);
	return (
		<section className="sc-card sc-retained-inverter">
			<h2>{__("Keep the existing inverter", "linker-tools")}</h2>
			<p>
				{[
					existing.name,
					typeof existing.inverter_power_kw === "number"
						? `${format(existing.inverter_power_kw)} kW`
						: null,
				]
					.filter(Boolean)
					.join(" · ")}
			</p>
			<h3>{__("Declared project requirements", "linker-tools")}</h3>
			<dl className="sc-equipment">
				{demandRows(requirements)}
				{connectionRows(requirements)}
			</dl>
			{units.map((unit) => (
				<div key={unit.id}>
					<h4>{unit.name}</h4>
					<dl className="sc-equipment">{demandRows(unit.requirements)}</dl>
				</div>
			))}
			{profile && (
				<>
					<h3>{__("Your demand profile", "linker-tools")}</h3>
					<ProfilePeriod demand={profile.demand} locale={locale} />
					<dl className="sc-fields">
						{(
							[
								[__("Electricity use", "linker-tools"), "load_kwh", "kWh"],
								[
									__("Direct solar use", "linker-tools"),
									"direct_pv_use_kwh",
									"kWh",
								],
								[
									__("Grid import without storage", "linker-tools"),
									"grid_import_kwh",
									"kWh",
								],
								[
									__("Grid import peak without storage", "linker-tools"),
									"peak_grid_import_kw",
									"kW",
								],
							] as const
						).map(([label, key, unit]) => {
							const value = profile.baseline[key];
							return typeof value === "number" ? (
								<div key={key}>
									<dt>{label}</dt>
									<dd>
										{format(value)} {unit}
									</dd>
								</div>
							) : null;
						})}
					</dl>
				</>
			)}

			<p>
				{__(
					"Confirm the inverter model to check battery, grid and backup compatibility.",
					"linker-tools",
				)}
			</p>
		</section>
	);
}
