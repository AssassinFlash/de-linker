import { panelLabel } from "../../domain/panelParameters.ts";
import type { GeometryDocument, PanelArray } from "../../domain/geometry.ts";
import type { GeometryCommand } from "../../domain/geometryCommands.ts";
import { __, sprintf } from "../../i18n.ts";
import { Icon } from "../Icon.tsx";

import type { FormKind } from "./LayoutObjectForm.tsx";
import type { PanelPose, RoofFace } from "../../domain/geometry.ts";
export function LayoutObjects({
	geometry,
	selected,
	choose,
	open,
	edit,
	roof,
	locale,
	panel,
	array,
}: {
	geometry: GeometryDocument;
	selected: string | null;
	choose: (id: string) => void;
	open: (kind: FormKind, id?: string | null, forRoof?: string | null) => void;
	edit: (command: GeometryCommand) => boolean;
	roof: RoofFace | null;
	locale: string;
	panel: PanelPose | undefined;
	array: PanelArray | undefined;
}) {
	const object = [
		...geometry.roofs,
		...geometry.arrays,
		...geometry.obstacles,
		...geometry.keepouts,
	].find((item) => item.id === selected);
	const source = geometry.sources.find((source) => source.id === selected);
	const module = geometry.module_specs.find((module) => module.id === selected);
	return (
		<>
			<h3>{__("Design objects", "linker-tools")}</h3>
			<div
				className="sc-object-tree sc-roof-props"
				role="group"
				aria-label={__("Select a design object", "linker-tools")}
			>
				{geometry.roofs.map((face) => (
					<div key={face.id} className="sc-object-branch sc-actions">
						<button
							type="button"
							aria-pressed={selected === face.id}
							onClick={() => choose(face.id)}
						>
							<Icon name="layers" />
							{face.name}
						</button>
						{[...geometry.arrays, ...geometry.obstacles, ...geometry.keepouts]
							.filter((object) => object.roof_id === face.id)
							.map((object) => (
								<button
									type="button"
									className="sc-object-child"
									key={object.id}
									aria-pressed={
										selected === object.id || panel?.array_id === object.id
									}
									onClick={() => choose(object.id)}
								>
									{object.name}
								</button>
							))}
					</div>
				))}
				{geometry.module_specs.map((module) => (
					<button
						type="button"
						key={module.id}
						aria-pressed={selected === module.id}
						onClick={() => choose(module.id)}
					>
						{panelLabel(module, locale)}
					</button>
				))}
			</div>
			{roof && (
				<div className="sc-object-actions sc-actions">
					<button
						type="button"
						className="sc-text-button"
						disabled={!geometry.module_specs.length}
						onClick={() => open("array")}
					>
						{__("Add module array", "linker-tools")}
						<Icon name="plus" />
					</button>
					<button
						type="button"
						className="sc-text-button"
						onClick={() => open("obstacle")}
					>
						{__("Add obstacle", "linker-tools")}
						<Icon name="plus" />
					</button>
					<button
						type="button"
						className="sc-text-button"
						onClick={() => open("keepout")}
					>
						{__("Add keep-out area", "linker-tools")}
						<Icon name="plus" />
					</button>
					<button
						type="button"
						className="sc-text-button"
						onClick={() => open("rules")}
					>
						{__("Layout clearances", "linker-tools")}
					</button>
					{!geometry.module_specs.length && (
						<p className="sc-field-help">
							{__(
								"A module specification is needed before an array can be placed.",
								"linker-tools",
							)}
						</p>
					)}
				</div>
			)}
			{(object || module || source || array) && (
				<div className="sc-object-inspector">
					<h3>
						{object?.name ??
							(module ? panelLabel(module, locale) : null) ??
							source?.note ??
							array?.name}
					</h3>
					{panel && (
						<p>
							{sprintf(
								__("Module row %1$d, column %2$d", "linker-tools"),
								panel.row + 1,
								panel.column + 1,
							)}{" "}
							·{" "}
							{panel.included
								? __("Included", "linker-tools")
								: __("Excluded", "linker-tools")}
						</p>
					)}
					{panel && (
						<button
							type="button"
							className="sc-button"
							onClick={() =>
								edit({
									type: "toggle_panel",
									array_id: panel.array_id,
									row: panel.row,
									column: panel.column,
								})
							}
						>
							{panel.included
								? __("Exclude module", "linker-tools")
								: __("Restore module", "linker-tools")}
						</button>
					)}
					<div className="sc-actions">
						<button
							type="button"
							className="sc-text-button"
							onClick={() => {
								if (array) open("array", array.id, array.roof_id);
								else if (module) open("module", module.id);
								else if (source) open("source", source.id);
								else if (object)
									open(
										"boundary_uv" in object
											? "roof"
											: "reason" in object
												? "keepout"
												: "obstacle",
										object.id,
										"roof_id" in object ? object.roof_id : object.id,
									);
							}}
						>
							{__("Edit numeric properties", "linker-tools")}
						</button>
						{object && (
							<button
								type="button"
								className="sc-text-button"
								onClick={() =>
									"boundary_uv" in object
										? open("delete_roof", object.id, object.id)
										: edit({ type: "delete_object", id: object.id })
								}
							>
								{__("Remove object", "linker-tools")}
							</button>
						)}
					</div>
					{object && (
						<button
							type="button"
							className="sc-text-button"
							onClick={() => open("source", object.source_id)}
						>
							{__("Source properties", "linker-tools")}
						</button>
					)}
				</div>
			)}
			<button
				type="button"
				className="sc-text-button"
				disabled={!geometry.sources.length}
				onClick={() => open("coordinates")}
			>
				{__("Coordinate references", "linker-tools")}
			</button>
			<details className="sc-disclosure">
				<summary>{__("Sources", "linker-tools")}</summary>
				{geometry.sources.map((source) => (
					<button
						type="button"
						className="sc-text-button"
						key={source.id}
						onClick={() => open("source", source.id)}
					>
						{source.note}
					</button>
				))}
			</details>
		</>
	);
}
