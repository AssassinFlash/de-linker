import { profileDateFormat } from "../ProfileCurve.tsx";
import { __ } from "../../i18n.ts";
import type { JsonObject } from "../../data/protocol.ts";

/** Show the measured range in UTC even when the browser is in a different time zone. */
export function ProfilePeriod({
	demand,
	locale,
}: {
	demand: JsonObject;
	locale: string;
}) {
	const start = Date.parse(String(demand.horizon_start_utc));
	const end = Date.parse(String(demand.horizon_end_utc));
	if (!(end > start)) return null;
	return (
		<p className="sc-muted sc-profile-period">
			<span>{__("Profile period (UTC)", "linker-tools")}</span>
			<span>{profileDateFormat(locale).formatRange(start, end)}</span>
		</p>
	);
}
