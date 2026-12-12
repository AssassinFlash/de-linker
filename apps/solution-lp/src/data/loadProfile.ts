// A quoted comment can contain a delimiter. Never fall back to the next numeric field.
function cells(line: string, delimiter: string) {
	const row: string[] = [];
	let value = "",
		quoted = false;
	for (let i = 0; i < line.length; i++) {
		const ch = line[i];
		if (ch === '"') {
			if (quoted && line[i + 1] === '"') {
				value += '"';
				i++;
			} else quoted = !quoted;
		} else if (ch === delimiter && !quoted) {
			row.push(value.trim());
			value = "";
		} else value += ch;
	}
	if (quoted) return null;
	row.push(value.trim());
	return row;
}

function timestamp(text: string) {
	const parts =
		/^(?:(?:(\d{4})-(\d{2})-(\d{2})|(\d{2})\.(\d{2})\.(\d{4}))[ T])?(\d{1,2}):(00|15|30|45)(?::00)?Z?$/i.exec(
			text,
		);
	if (!parts || Number(parts[7]) > 23) return null;
	const slot = Number(parts[7]) * 4 + Number(parts[8]) / 15;
	if (!parts[1] && !parts[4]) return { slot, day: null };
	const year = Number(parts[1] || parts[6]);
	const month = Number(parts[2] || parts[5]) - 1;
	const date = Number(parts[3] || parts[4]);
	const utc = new Date(Date.UTC(year, month, date));
	if (
		utc.getUTCFullYear() !== year ||
		utc.getUTCMonth() !== month ||
		utc.getUTCDate() !== date
	)
		return null;
	return { slot, day: utc.getTime() / 86400000 };
}

function headerKey(label: string) {
	return label
		.toLowerCase()
		.replace(/[^a-z0-9]+/g, " ")
		.trim();
}

/** Read full 15-minute days in local meter time without discarding lower peaks that last longer. */
export function parseRlmCsvText(rawText: string) {
	const [header, ...records] = rawText.trim().split(/\r?\n/);
	if (!records.length || records.length % 96 !== 0) return null;
	const separator = header.includes("\t")
		? "\t"
		: header.includes(";")
			? ";"
			: ",";
	const fields = cells(header, separator)?.map(headerKey);
	if (!fields) return null;
	const time = fields.findIndex((h) =>
		/^(?:time|timestamp|zeit|uhrzeit|zeitstempel|datum uhrzeit|date time)(?: start)?$/.test(
			h,
		),
	);
	const end = fields.findIndex((h) =>
		/^(?:timestamp end|zeitstempel ende)$/.test(h),
	);
	if (time < 0) return null;
	// Identify the meter channel first. An unsupported grid-import unit must
	// stop the upload, even if another channel happens to be expressed in kW.
	const imports = fields.flatMap((key, index) =>
		/\bimport\b|bezug/.test(key) ? [index] : [],
	);
	const candidates = imports.length
		? imports
		: fields.flatMap((key, index) =>
				/^(?:(?:load|site load|last|leistung|power|consumption|verbrauch|stromverbrauch) )?kw(?:h)?\b/.test(
					key,
				)
					? [index]
					: [],
			);
	if (candidates.length !== 1) return null;
	const index = candidates[0];
	const label = fields[index];
	if (
		/export|einspeis|feed in|erzeugung|generation|\bpv\b|photovoltaic|solar/.test(
			label,
		)
	)
		return null;
	const unit = /\b(kwh|kw)(?: (?:per )?15 ?m(?:in)?)?$/.exec(label);
	if (!unit) return null;
	const multiplier = unit[1] === "kwh" ? 4 : 1;
	const values: number[] = [];
	let peak = 0;
	let firstDay: number | null = null;
	for (const [i, line] of records.entries()) {
		const row = cells(line, separator);
		if (!row || row.length !== fields.length) return null;
		const start = timestamp(row[time]);
		if (i === 0 && start) firstDay = start.day;
		const validTime = (point: ReturnType<typeof timestamp>, n: number) =>
			point &&
			point.slot === n % 96 &&
			point.day === (firstDay === null ? null : firstDay + Math.floor(n / 96));
		if (
			!validTime(start, i) ||
			(end >= 0 && !validTime(timestamp(row[end]), i + 1))
		)
			return null;
		const number = row[index].replace(",", ".");
		if (!/^\d+(?:\.\d+)?$/.test(number)) return null;
		const kw = Number(number) * multiplier;
		if (!Number.isFinite(kw) || kw >= 50000) return null;
		values.push(kw);
		peak = Math.max(peak, kw);
	}
	if (peak <= 0) return null;
	return {
		readingsKw: values,
		detectedPeakKw: peak,
		totalRows: values.length,
	};
}
