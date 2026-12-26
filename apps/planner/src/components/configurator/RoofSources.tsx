import type { Source } from "../../domain/geometry.ts";
import type { sourceAccess, ExportRight } from "../../domain/roofExport.ts";
import { __ } from "../../i18n.ts";
import { GeometryExportPermission } from "../design/GeometryForm.tsx";
import { SourceMeasurements } from "../design/MapSourceDetails.tsx";

export function RoofSources({
	sources,
	locale,
	disabled,
	choices,
	change,
}: {
	sources: ReturnType<typeof sourceAccess>;
	locale: string;
	disabled: boolean;
	choices?: ReadonlyMap<string, ExportRight>;
	change: (source: Source, permission: ExportRight) => void;
}) {
	return (
		<div className="sc-fields sc-roof-sources">
			{sources.map(({ source, locked, names, location, north }) => (
				<fieldset key={source.id}>
					<legend>{source.note}</legend>
					<p>
						{[
							location && __("Location", "linker-tools"),
							north && __("North reference", "linker-tools"),
							...names,
						]
							.filter(Boolean)
							.join(" · ") || __("Drawing source", "linker-tools")}
					</p>
					<GeometryExportPermission
						value={choices?.get(source.id) ?? source.permissions.export}
						disabled={disabled || locked}
						onChange={(permission) => change(source, permission)}
					/>
					{locked && (
						<p>
							{__(
								"This permission comes from the imported file. Check the import settings in the roof layout.",
								"linker-tools",
							)}
						</p>
					)}
					<details open={!choices}>
						<summary>{__("Measurement details", "linker-tools")}</summary>
						<dl className="sc-source-measurements">
							<SourceMeasurements source={source} locale={locale} />
						</dl>
					</details>
				</fieldset>
			))}
		</div>
	);
}

export function SourceReminder() {
	return (
		<p>
			{__(
				"Saving a roof layout and including it in a report need separate permissions. Choose Permitted only for sources you may export.",
				"linker-tools",
			)}
		</p>
	);
}
