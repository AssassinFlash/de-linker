import type { GeometryDocument } from "../../domain/geometry.ts";
import type { InstallationInputs } from "../../domain/installation.ts";
import { useEquipmentProducts } from "../../data/equipmentProducts.ts";
import { __ } from "../../i18n.ts";

export type Kind = "instances" | "circuits" | "routes" | "cable_runs";
export function RoutingRecords({
	plan,
	geometry,
	products,
	locked,
	setForm,
	remove,
	edit,
}: {
	plan: InstallationInputs;
	geometry: GeometryDocument;
	products: ReturnType<typeof useEquipmentProducts>;
	locked: boolean;
	setForm: (form: { kind: Kind; id: string | null }) => void;
	remove: (kind: Kind, id: string) => void;
	edit: (kind: Kind, row: unknown) => boolean;
}) {
	const headings: Record<Kind, string> = {
		instances: __("Physical devices and site connections", "linker-tools"),
		circuits: __("Circuits", "linker-tools"),
		routes: __("Recorded routes", "linker-tools"),
		cable_runs: __("Physical cables and conductors", "linker-tools"),
	};
	const addLabels: Record<Kind, string> = {
		instances: __("Add device or site connection", "linker-tools"),
		circuits: __("Add circuit", "linker-tools"),
		routes: __("Add route", "linker-tools"),
		cable_runs: __("Add cable or conductor", "linker-tools"),
	};
	return (
		<>
			{(Object.keys(headings) as Kind[]).map((kind) => (
				<section className="sc-scenario-block" key={kind}>
					<h3>{headings[kind]}</h3>
					{plan[kind].map((row) => {
						const dependent =
							kind === "instances"
								? plan.circuits.some((c) =>
										[c.start.instance_id, c.end.instance_id].includes(row.id),
									)
								: kind === "circuits"
									? plan.cable_runs.some((c) => c.circuit_id === row.id)
									: kind === "routes"
										? plan.cable_runs.some((c) => c.route_id === row.id)
										: false;
						return (
							<div className="sc-selected-profile" key={row.id}>
								<strong>{row.name}</strong>
								<div className="sc-actions">
									<button
										className="sc-text-button"
										disabled={locked}
										onClick={() => setForm({ kind, id: row.id })}
									>
										{__("Edit", "linker-tools")}
									</button>
									<button
										className="sc-text-button"
										disabled={dependent || locked}
										title={
											dependent
												? __("Remove linked connections first", "linker-tools")
												: undefined
										}
										onClick={() => remove(kind, row.id)}
									>
										{__("Remove", "linker-tools")}
									</button>
									{kind === "instances" &&
										"product_id" in row &&
										row.product_id !== null &&
										products.data?.products.some(
											(p) =>
												p.id === row.product_id &&
												p.product_revision !== row.product_revision,
										) && (
											<button
												className="sc-text-button"
												disabled={locked}
												onClick={() => {
													const p = products.data!.products.find(
														(p) => p.id === row.product_id,
													)!;
													edit("instances", {
														...row,
														product_revision: p.product_revision,
													});
												}}
											>
												{__("Use current product data", "linker-tools")}
											</button>
										)}
								</div>
							</div>
						);
					})}
					<button
						className="sc-button"
						disabled={
							locked ||
							!geometry.sources.length ||
							(kind === "instances"
								? products.isFetching || !products.data?.prepared
								: kind === "circuits"
									? plan.instances.length === 0
									: kind === "routes"
										? plan.circuits.length === 0
										: !plan.circuits.length || !plan.routes.length)
						}
						onClick={() => setForm({ kind, id: null })}
					>
						{addLabels[kind]}
					</button>
				</section>
			))}
		</>
	);
}
