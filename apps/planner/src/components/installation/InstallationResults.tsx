import { ElectricalResults } from "./ElectricalResults.tsx";
import { ConductorManufacturerResults } from "./ConductorManufacturerResults.tsx";
import { ReferenceCurrentResults } from "./ReferenceCurrentResults.tsx";
import type {
	InstallationInputs,
	InstallationReview,
} from "../../domain/installation.ts";
import { formatComputedDecimal } from "../../domain/decimal.ts";
import { __ } from "../../i18n.ts";
import { conductorLabel } from "./installationLabels.ts";
import { TerminalResults } from "./TerminalResults.tsx";

const reason = (code: string) =>
	(
		({
			layout_confirmation_required: __(
				"Confirm against the current layout",
				"linker-tools",
			),
			source_missing: __(
				"Measurement or drawing source missing",
				"linker-tools",
			),
			source_export_unconfirmed: __(
				"Source export permission unconfirmed",
				"linker-tools",
			),
			route_endpoints_differ: __(
				"Route endpoints differ from the saved connection points",
				"linker-tools",
			),
			height_missing: __("Elevation missing", "linker-tools"),
			extra_length_unconfirmed: __(
				"Extra length or its basis is missing",
				"linker-tools",
			),
			route_length_not_positive: __(
				"A positive route length is required",
				"linker-tools",
			),
		}) as Record<string, string>
	)[code] ?? __("Input needs attention", "linker-tools");
export function InstallationResults({
	shown,
	plan,
	locale,
}: {
	shown: InstallationReview;
	plan: InstallationInputs;
	locale: string;
}) {
	return (
		<>
			{shown.terminal_assessment && (
				<TerminalResults
					review={shown.terminal_assessment}
					plan={plan}
					locale={locale}
				/>
			)}
			{shown.electrical && (
				<>
					<ElectricalResults review={shown.electrical} locale={locale} />
					<ReferenceCurrentResults
						review={shown.electrical}
						cables={shown.cables}
						locale={locale}
					/>
				</>
			)}

			<ConductorManufacturerResults cables={shown.cables} locale={locale} />
			{shown.cables.length > 0 && (
				<div className="sc-table-scroll" tabIndex={0}>
					<table className="sc-data-table">
						<thead>
							<tr>
								<th>{__("Name", "linker-tools")}</th>
								<th>{__("Calculated length (m)", "linker-tools")}</th>
								<th>{__("Quantity basis", "linker-tools")}</th>
								<th>{__("Conductor", "linker-tools")}</th>
							</tr>
						</thead>
						<tbody>
							{shown.cables.map((c) => (
								<tr key={c.id}>
									<td>{c.name}</td>
									<td>
										{c.quantity === null
											? "—"
											: formatComputedDecimal(c.quantity, locale)}
									</td>
									<td>
										{c.reasons.length
											? c.reasons.map(reason).join("; ")
											: `${formatComputedDecimal(c.route_length_m, locale)} + ${formatComputedDecimal(c.extra_length_m, locale)}`}
									</td>
									<td>{conductorLabel(c.conductor, locale)}</td>
								</tr>
							))}
						</tbody>
					</table>
				</div>
			)}
		</>
	);
}
