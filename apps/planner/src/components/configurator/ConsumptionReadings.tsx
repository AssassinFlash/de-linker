import { useMemo } from "react";
import type { ProfilePreview } from "../../domain/profiles.ts";
import { ProfileCurve, profileDateFormat } from "../ProfileCurve.tsx";
import { __ } from "../../i18n.ts";

export function ConsumptionReadings({
	preview,
	locale,
	showPeak,
	target,
}: {
	preview: ProfilePreview;
	locale: string;
	showPeak: boolean;
	target: number | null | undefined;
}) {
	const format = useMemo(() => new Intl.NumberFormat(locale).format, [locale]);
	const dates = useMemo(() => profileDateFormat(locale), [locale]);
	return (
		<>
			<ProfileCurve
				preview={preview}
				locale={locale}
				title={__("Electricity demand", "linker-tools")}
			/>
			<p>
				<strong>{format(preview.summary.energy_kwh)} kWh</strong> ·{" "}
				{preview.summary.interval_count} {__("readings", "linker-tools")} ·{" "}
				{dates.formatRange(
					new Date(preview.summary.start_utc),
					new Date(preview.summary.end_utc),
				)}{" "}
				UTC
			</p>
			{showPeak && (
				<dl className="sc-fields sc-demand-metrics">
					<div>
						<dt>{__("Peak in this profile", "linker-tools")}</dt>
						<dd>{format(preview.summary.max_interval_mean_kw)} kW</dd>
					</div>
					{typeof target === "number" && (
						<div>
							<dt>{__("Target grid import limit", "linker-tools")}</dt>
							<dd>{format(target)} kW</dd>
						</div>
					)}
				</dl>
			)}
			{preview.summary.gap_count > 0 && (
				<p>
					{preview.summary.gap_count}{" "}
					{__("gaps in the source data", "linker-tools")}
				</p>
			)}
			<details>
				<summary>{__("View readings", "linker-tools")}</summary>
				<div className="sc-readings-table">
					<table>
						<thead>
							<tr>
								<th>{__("Interval start (UTC)", "linker-tools")}</th>
								<th>kW</th>
							</tr>
						</thead>
						<tbody>
							{preview.rows.map((row) => (
								<tr key={row.interval_index}>
									<td>
										<time dateTime={row.start_utc}>
											{dates.format(new Date(row.start_utc))}
										</time>
									</td>
									<td>{format(row.interval_mean_kw)}</td>
								</tr>
							))}
						</tbody>
					</table>
				</div>
			</details>
		</>
	);
}
