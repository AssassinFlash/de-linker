import type { GeometryCommand } from "../../domain/geometryCommands.ts";
import { __ } from "../../i18n.ts";
import {
	GeometryForm,
	GeometryText,
	GeometryNumber,
} from "../design/GeometryForm.tsx";
import { manualSource } from "../../domain/geometryEditing.ts";
import { installationId } from "../../domain/installation.ts";

export function MeasurementSource({
	locale,
	editGeometry,
	cancel,
}: {
	locale: string;
	editGeometry: (command: GeometryCommand) => boolean;
	cancel: () => void;
}) {
	return (
		<GeometryForm
			title={__("Measurement or drawing source", "linker-tools")}
			locale={locale}
			cancel={cancel}
			onValidity={() => {}}
			submit={(v) => {
				if (!v.checked("rights")) return false;
				const source = {
					...manualSource(
						installationId("source"),
						v.text("note"),
						v.text("rights_note"),
					),
					kind: v.text("kind") as "user_measurement" | "user_drawing",
					spatial_precision_m: v.number("precision", {
						optional: true,
						min: 0,
					}),
					calibration_note:
						v.text("conditions") || __("Not recorded.", "linker-tools"),
					permissions: {
						derive: "permitted" as const,
						retain: "permitted" as const,
						export: "permitted" as const,
					},
				};
				if (!editGeometry({ type: "put_source", before: null, value: source }))
					return false;

				return true;
			}}
		>
			<GeometryText
				name="note"
				label={__("Source reference", "linker-tools")}
				value=""
				multiline
			/>
			<label className="sc-field">
				<span>{__("Source type", "linker-tools")}</span>
				<select name="kind" required defaultValue="">
					<option value="">{__("Choose a source type", "linker-tools")}</option>
					<option value="user_measurement">
						{__("Site measurement", "linker-tools")}
					</option>
					<option value="user_drawing">
						{__("Project drawing", "linker-tools")}
					</option>
				</select>
			</label>
			<GeometryNumber
				name="precision"
				label={__("Declared spatial precision", "linker-tools")}
				locale={locale}
				optional
			/>
			<GeometryText
				name="conditions"
				label={__("Calibration and measurement conditions", "linker-tools")}
				value=""
				optional
				multiline
			/>
			<GeometryText
				name="rights_note"
				label={__("Permission or licence basis", "linker-tools")}
				value=""
				multiline
			/>
			<label className="sc-check">
				<input name="rights" type="checkbox" required />
				{__(
					"I may save, use and export these project measurements or drawing data.",
					"linker-tools",
				)}
			</label>
		</GeometryForm>
	);
}
