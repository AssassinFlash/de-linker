import { useId, useState } from "react";
import type { CsvInspection, ImportCommand } from "../domain/profiles.ts";
import { __, sprintf } from "../i18n.ts";
import { FileDropzone } from "./FileDropzone.tsx";
import {
	emptyMapping,
	mappedProfile,
	ProfileMapping,
	type MappingFields,
} from "./ProfileMapping.tsx";

export interface CsvSource {
	content: string;
	fileName: string;
	delimiter: string;
	inspection: CsvInspection | null;
	fields: MappingFields;
	label: string;
	rights: string;
}

export type CsvInput = Pick<
	ImportCommand,
	"content_base64" | "mapping" | "source_label" | "rights_note"
>;

export function emptyCsvSource(
	timezone: string | null,
	delimiter = "",
): CsvSource {
	return {
		content: "",
		fileName: "",
		delimiter,
		inspection: null,
		fields: emptyMapping(timezone),
		label: "",
		rights: "",
	};
}

/** A recovered request retains its mapping but must preview the original bytes again before edits. */
export function recoveredCsvSource(command: ImportCommand): CsvSource {
	const m = command.mapping;
	return {
		content: command.content_base64,
		fileName: "",
		delimiter: m.delimiter,
		label: command.source_label,
		rights: command.rights_note,
		inspection: null,
		fields: {
			timestamp: m.timestamp_column,
			value: m.value_column,
			measurement: m.measurement,
			unit: m.value_kind,
			timeRole: m.timestamp_role,
			timezone: m.timezone,
			origin: m.origin,
			durationMode: m.end_timestamp_column ? "ends" : "fixed",
			minutes: m.interval_seconds === null ? null : m.interval_seconds / 60,
			end: m.end_timestamp_column ?? "",
			fold: m.fold_column ?? "",
			endFold: m.end_fold_column ?? "",
			decimal: m.decimal,
		},
	};
}

export function CsvProfileForm({
	source,
	locale,
	busy,
	onChange,
	onFile,
	onInspect,
	onImport,
	onCancel,
}: {
	source: CsvSource;
	locale: string;
	busy: boolean;
	onChange: (source: CsvSource) => void;
	onFile: (file: File) => void;
	onInspect: () => void;
	onImport: (input: CsvInput) => void;
	onCancel: () => void;
}) {
	const id = useId();
	const { fileName, content, fields, delimiter, inspection, label, rights } =
		source;
	const [numberValid, setNumberValid] = useState(true);
	const mapping = mappedProfile(fields, delimiter);
	const input =
		inspection &&
		mapping &&
		(fields.durationMode !== "fixed" || numberValid) &&
		label.trim() &&
		rights.trim()
			? {
					content_base64: content,
					mapping,
					source_label: label.trim(),
					rights_note: rights.trim(),
				}
			: null;
	return (
		<>
			<fieldset disabled={busy} className="sc-brief-fields">
				<h3>{__("1 · Preview source columns", "linker-tools")}</h3>
				<p>
					{__(
						"CSV files need UTF-8 encoding and unique column headers. Preview sends the file for a private structure check without saving a project data source.",
						"linker-tools",
					)}
				</p>
				<div className="grid gap-5 md:grid-cols-2">
					<FileDropzone
						label={__("Source file", "linker-tools")}
						action={__("Choose CSV file", "linker-tools")}
						accept=".csv,.txt,text/csv,text/plain"
						filename={
							fileName ||
							(content ? __("Recovered source file", "linker-tools") : "")
						}

						onFile={onFile}
					/>
					<label className="sc-field">
						<span id={id + "-delimiter"}>
							{__("Column delimiter", "linker-tools")}
						</span>
						<select
							aria-labelledby={id + "-delimiter"}
							value={delimiter}
							onChange={(event) => {
								onChange({
									...source,
									delimiter: event.currentTarget.value,
									inspection: null,
									fields: {
										...fields,
										timestamp: "",
										value: "",
										end: "",
										fold: "",
										endFold: "",
									},
								});
							}}
						>
							<option value="">{__("Select…", "linker-tools")}</option>
							<option value=";">{__("Semicolon", "linker-tools")}</option>
							<option value=",">{__("Comma", "linker-tools")}</option>
							<option value={"\t"}>{__("Tab", "linker-tools")}</option>
							<option value="|">{__("Vertical bar", "linker-tools")}</option>
						</select>
					</label>
				</div>
				<div className="sc-actions">
					<button
						className="sc-button"
						type="button"
						disabled={!content || !delimiter}
						onClick={onInspect}
					>
						{__("Preview columns", "linker-tools")}
					</button>
					<button className="sc-text-button" type="button" onClick={onCancel}>
						{__("Cancel", "linker-tools")}
					</button>
				</div>
			</fieldset>
			{inspection && (
				<>
					<div
						className="sc-table-scroll"
						role="region"
						aria-label={__("Original file preview", "linker-tools")}
						tabIndex={0}
					>
						<table className="sc-data-table">
							<caption>
								{__("Original cells · preview only", "linker-tools")}
							</caption>
							<thead>
								<tr>
									<th scope="col">
										{__("Starting file line", "linker-tools")}
									</th>
									{inspection.columns.map((column, index) => (
										<th key={index} scope="col">
											{column}
										</th>
									))}
								</tr>
							</thead>
							<tbody>
								{inspection.rows.map((row) => (
									<tr key={row.line}>
										<th scope="row">{row.line}</th>
										{row.cells.map((cell, index) => (
											<td key={index}>{cell}</td>
										))}
									</tr>
								))}
							</tbody>
						</table>
					</div>
					<p>
						{sprintf(
							__(
								"Data records: %s. Timestamps, units and values are checked after mapping.",
								"linker-tools",
							),
							new Intl.NumberFormat(locale).format(inspection.record_count),
						)}
					</p>
					<form
						onSubmit={(event) => {
							event.preventDefault();
							if (input) onImport(input);
						}}
					>
						<fieldset disabled={busy} className="sc-brief-fields">
							<h3>{__("2 · Define values and source", "linker-tools")}</h3>
							<ProfileMapping
								columns={inspection.columns}
								fields={fields}
								locale={locale}
								onChange={(fields) => onChange({ ...source, fields })}
								onValidity={setNumberValid}
							/>
							<div className="grid gap-5 md:grid-cols-2">
								<label className="sc-field">
									<span id={id + "-source-label"}>
										{__("Source label", "linker-tools")}
									</span>
									<input
										aria-labelledby={id + "-source-label"}
										aria-describedby={id + "-source-help"}
										required
										maxLength={256}
										value={label}
										onChange={(event) =>
											onChange({ ...source, label: event.currentTarget.value })
										}
									/>
									<small id={id + "-source-help"}>
										{__(
											"This name identifies the source in the project. The original file name is not stored.",
											"linker-tools",
										)}
									</small>
								</label>
								<label className="sc-field">
									<span id={id + "-rights"}>
										{__(
											"Source and permission for permanent private storage",
											"linker-tools",
										)}
									</span>
									<textarea
										aria-labelledby={id + "-rights"}
										aria-describedby={id + "-rights-help"}
										required
										rows={3}
										maxLength={4096}
										value={rights}
										onChange={(event) =>
											onChange({ ...source, rights: event.currentTarget.value })
										}
									/>
									<small id={id + "-rights-help"}>
										{__(
											"This records where the data came from and your permission to store it permanently with this private project. Examples include your own meter export or data you are authorised to retain.",
											"linker-tools",
										)}
									</small>
								</label>
							</div>
							<p className="sc-field-help">
								{__(
									"Each mapped column must be different and interval durations must be positive. The original file and gaps are preserved.",
									"linker-tools",
								)}
							</p>
							<p className="sc-field-help">
								{__(
									"Import stores the original file and these settings as a private project source. Selecting a profile and saving the project are separate steps.",
									"linker-tools",
								)}
							</p>
							<button className="sc-button sc-primary" disabled={!input}>
								{__("Import and review data", "linker-tools")}
							</button>
						</fieldset>
					</form>
				</>
			)}
		</>
	);
}
