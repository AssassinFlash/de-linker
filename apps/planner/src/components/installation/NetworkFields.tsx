import type { GeometryDocument } from "../../domain/geometry.ts";
import type {
	InstallationInputs,
	RoutePoint,
} from "../../domain/installation.ts";
import { GeometryNumber } from "../design/GeometryForm.tsx";
import type { GeometryValues } from "../design/GeometryForm.tsx";
import { __ } from "../../i18n.ts";

export interface NetworkFields {
	locale: string;
	geometry: GeometryDocument;
	plan: InstallationInputs;
	cancel: () => void;
	onValidity: (valid: boolean) => void;
}
export function SourceChoice({
	geometry,
	value,
}: {
	geometry: GeometryDocument;
	value?: string;
}) {
	return (
		<label className="sc-field">
			<span>{__("Source reference", "linker-tools")}</span>
			<select name="source" defaultValue={value ?? ""} required>
				<option value="">{__("Choose a source", "linker-tools")}</option>
				{geometry.sources.map((s) => (
					<option key={s.id} value={s.id}>
						{s.note}
					</option>
				))}
			</select>
		</label>
	);
}
export function Position({
	prefix,
	value,
	locale,
}: {
	prefix: string;
	value: RoutePoint | null;
	locale: string;
}) {
	return (
		<div className="sc-scenario-fields">
			<GeometryNumber
				name={prefix + "east"}
				label={__("East", "linker-tools")}
				locale={locale}
				value={value?.east_m ?? null}
			/>
			<GeometryNumber
				name={prefix + "north"}
				label={__("North", "linker-tools")}
				locale={locale}
				value={value?.north_m ?? null}
			/>
			<GeometryNumber
				name={prefix + "height"}
				label={__("Height above project origin", "linker-tools")}
				locale={locale}
				value={value?.height_m ?? null}
				optional
			/>
		</div>
	);
}
export function position(values: GeometryValues, prefix: string): RoutePoint {
	return {
		east_m: values.metric(prefix + "east"),
		north_m: values.metric(prefix + "north"),
		height_m: values.number(prefix + "height", { optional: true }),
	};
}
