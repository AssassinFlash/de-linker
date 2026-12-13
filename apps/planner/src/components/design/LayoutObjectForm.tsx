import type {
	GeometryDocument,
	PanelArray,
	Vec2,
} from "../../domain/geometry.ts";
import type { GeometryImportSelections } from "../../domain/geometryImports.ts";
import type { GeometryCommand } from "../../domain/geometryCommands.ts";
import { roofDependents } from "../../domain/geometryCommands.ts";
import { revealActionResult } from "../revealActionResult.ts";
import { __, sprintf } from "../../i18n.ts";
import { RoofForm } from "./RoofForm.tsx";
import { ArrayForm } from "./ArrayForm.tsx";
import { ModuleForm } from "./ModuleForm.tsx";
import { ShapeForm } from "./ShapeForm.tsx";
import { SourceForm } from "./SourceForm.tsx";
import { LayoutRulesForm } from "./LayoutRulesForm.tsx";
import { CoordinatesForm } from "./CoordinatesForm.tsx";

export type FormKind =
	| "roof"
	| "array"
	| "module"
	| "obstacle"
	| "keepout"
	| "source"
	| "rules"
	| "coordinates"
	| "delete_roof";
export interface FormState {
	kind: FormKind;
	id: string | null;
	roofId: string | null;
	snapshot: GeometryDocument;
}

export function LayoutObjectForm({
	form,
	edit,
	closeForm,
	onValidity,
	geometryImports,
	locale,
	arrayPosition,
	setArrayPreview,
}: {
	form: FormState;
	edit: (command: GeometryCommand) => boolean;
	closeForm: () => void;
	onValidity: (valid: boolean) => void;
	geometryImports: GeometryImportSelections;
	locale: string;
	arrayPosition: Vec2 | null;
	setArrayPreview: (array: PanelArray | null) => void;
}) {
	const formProps = {
		document: form.snapshot,
		locale,
		commit: edit,
		cancel: closeForm,
		onValidity,
	};
	const model = form.snapshot;
	const formRoof = model?.roofs.find((roof) => roof.id === form.id) ?? null;
	const formArray = model?.arrays.find((array) => array.id === form.id) ?? null;
	return (
		<>
			{form.kind === "roof" && (
				<RoofForm
					{...formProps}
					roof={formRoof}
					imported={
						formRoof !== null &&
						Object.hasOwn(geometryImports.selected, formRoof.source_id)
					}
				/>
			)}
			{form.kind === "coordinates" && <CoordinatesForm {...formProps} />}
			{form.kind === "array" && form.roofId && (
				<ArrayForm
					{...formProps}
					array={formArray}
					roofId={form.roofId}
					position={arrayPosition}
					preview={setArrayPreview}
					choosePosition={() =>
						revealActionResult(
							globalThis.document.getElementById("sc-array-canvas"),
						)
					}
				/>
			)}
			{form.kind === "module" && (
				<ModuleForm
					{...formProps}
					module={
						model?.module_specs.find((module) => module.id === form.id) ?? null
					}
				/>
			)}
			{(form.kind === "obstacle" || form.kind === "keepout") && form.roofId && (
				<ShapeForm
					{...formProps}
					kind={form.kind}
					roofId={form.roofId}
					object={
						[...model.obstacles, ...model.keepouts].find(
							(object) => object.id === form.id,
						) ?? null
					}
				/>
			)}
			{form.kind === "source" && (
				<SourceForm
					{...formProps}
					referenceLocked={
						form.id !== null && Object.hasOwn(geometryImports.selected, form.id)
					}
					source={model.sources.find((source) => source.id === form.id)!}
				/>
			)}
			{form.kind === "rules" && form.roofId && (
				<LayoutRulesForm {...formProps} roofId={form.roofId} />
			)}
			{form.kind === "delete_roof" && formRoof && (
				<div>
					<h3>{__("Remove this roof face?", "linker-tools")}</h3>
					<p>
						{sprintf(
							__(
								"Removing %1$s also removes %2$d dependent arrays, obstacles and keep-out areas, together with this roof face's clearance settings. Undo restores this edit.",
								"linker-tools",
							),
							formRoof.name,
							roofDependents(model, formRoof.id).length,
						)}
					</p>
					<div className="sc-actions">
						<button
							type="button"
							className="sc-button sc-primary"
							onClick={() => {
								if (
									edit({
										type: "delete_roof",
										id: formRoof.id,
										expected_dependents: roofDependents(model, formRoof.id),
									})
								)
									closeForm();
							}}
						>
							{__("Remove roof and dependent objects", "linker-tools")}
						</button>
						<button
							type="button"
							className="sc-text-button"
							onClick={closeForm}
						>
							{__("Cancel", "linker-tools")}
						</button>
					</div>
				</div>
			)}
		</>
	);
}
