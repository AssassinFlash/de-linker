import { FileDropzone } from "../FileDropzone.tsx";
import { useState } from "react";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { JsonObject, Session } from "../../data/protocol.ts";
import { readBrief } from "../../domain/brief.ts";
import {
	fileBase64,
	readInspection,
	readProfileImport,
} from "../../domain/profiles.ts";
import { KNOWN_PV_MODEL, referenceDraft } from "../../domain/pvgisReference.ts";
import { emptyMapping, mappedProfile } from "../ProfileMapping.tsx";
import { __ } from "../../i18n.ts";
import type { ReactNode } from "react";
import type { DemandProfile } from "./useDemandProfile.ts";

export function LoadProfileForm({
	profile,
	brief,
	client,
	session,
	inputs,
	projectId,
	invalid,
	number,
}: {
	profile: DemandProfile;
	brief: ReturnType<typeof readBrief>;
	client: PlannerClient;
	session: Session;
	inputs: JsonObject;
	projectId: string;
	invalid: ReadonlySet<string>;
	number: (
		field: string,
		label: string,
		unit: string,
		value: number | null,
		onChange: (value: number | null) => void,
	) => ReactNode;
}) {
	const {
		pattern,
		profileMethod,
		setProfileMethod,
		csv,
		content,
		setContent,
		inspection,
		setInspection,
		pending,
		demandBlocked,
		run,
		importProfile,
	} = profile;
	const [year, setYear] = useState(() => {
		const reference = referenceDraft(inputs);
		return String(
			(reference.model === KNOWN_PV_MODEL ? reference.year : null) ??
				new Date().getFullYear(),
		);
	});
	const [zone, setZone] = useState(brief.site.timezone ?? "");
	const [filename, setFilename] = useState("");
	const [delimiter, setDelimiter] = useState(";");
	const [mapping, setMapping] = useState(() =>
		emptyMapping(brief.site.timezone),
	);
	const [label, setLabel] = useState("");
	const [rights, setRights] = useState("");
	const canStandard =
		pattern !== "" &&
		brief.annual_load.kwh !== null &&
		brief.annual_load.kwh > 0 &&
		zone.trim() !== "" &&
		Number.isInteger(Number(year)) &&
		Number(year) >= 2000 &&
		Number(year) <= 2100 &&
		invalid.size === 0;
	const csvMapping = mappedProfile(
		{ ...mapping, measurement: "gross_load", timezone: zone },
		delimiter,
	);
	return (
		<>
			<p className="sc-muted">
				{__(
					"A load profile adds the timing of consumption. Annual electricity use alone does not determine storage size.",
					"linker-tools",
				)}
			</p>
			<FileDropzone
				label={__("CSV file", "linker-tools")}
				action={__("Choose CSV file", "linker-tools")}
				accept=".csv,text/csv,text/plain"
				filename={content ? filename : ""}
				disabled={demandBlocked || pending.current !== null}
				onFile={(file) =>
					void run(async () => {
						const encoded = await fileBase64(
							file,
							session.runtime.limits.max_csv_bytes,
						);
						setProfileMethod("csv");
						setContent(encoded);
						setInspection(null);
						setFilename(file.name);
						setLabel(file.name);
					})
				}
			/>
			{profileMethod && (
				<fieldset disabled={demandBlocked} className="sc-profile-fields">
					<div className="sc-fields sc-profile-sources">
						<label className="sc-field">
							<span>{__("Time zone", "linker-tools")}</span>
							<input
								value={zone}
								placeholder="Europe/Berlin"
								onChange={(event) => setZone(event.currentTarget.value)}
							/>
						</label>
						{csv ? (
							<label className="sc-field">
								<span>{__("Column delimiter", "linker-tools")}</span>
								<select
									value={delimiter}
									onChange={(event) => {
										setDelimiter(event.currentTarget.value);
										setInspection(null);
									}}
								>
									<option value=";">{__("Semicolon", "linker-tools")}</option>
									<option value=",">{__("Comma", "linker-tools")}</option>
									<option value={"\t"}>{__("Tab", "linker-tools")}</option>
								</select>
							</label>
						) : (
							<>
								<label className="sc-field">
									<span>{__("Profile year", "linker-tools")}</span>
									<input
										type="number"
										min="2000"
										max="2100"
										step="1"
										value={year}
										onChange={(event) => setYear(event.currentTarget.value)}
									/>
								</label>
							</>
						)}
					</div>
					{!csv ? (
						<>
							<p className="sc-muted">
								{__(
									"BDEW/VDEW templates use the German calendar and are scaled to your annual consumption. For other sites, use them as an explicit template or import local meter data.",
									"linker-tools",
								)}
							</p>
							<button
								type="button"
								className="sc-button"
								disabled={!canStandard || pending.current !== null}
								onClick={() =>
									void run(() =>
										importProfile({
											path: "profiles/standard",
											body: readProfileImport({
												schema_version: 1,
												project_id: projectId,
												edition: pattern.endsWith("25") ? 2025 : 1999,
												profile: pattern,
												year: Number(year),
												annual_kwh: brief.annual_load.kwh,
												timezone: zone.trim(),
												key: crypto.randomUUID(),
											}),
										}),
									)
								}
							>
								{__("Use this load profile", "linker-tools")}
							</button>
						</>
					) : (
						<>
							<button
								className="sc-button"
								type="button"
								disabled={!content || pending.current !== null}
								onClick={() =>
									void run(async () => {
										const result = readInspection(
											await client.query(
												"profiles/inspect",
												{
													schema_version: 1,
													project_id: projectId,
													content_base64: content,
													delimiter,
													page_size: Math.min(
														10,
														session.runtime.limits.max_page_size,
													),
												},
												session.query_scope,
											),
											delimiter,
										);
										setInspection(result);
									})
								}
							>
								{__("Read CSV columns", "linker-tools")}
							</button>
							{inspection && (
								<>
									<p>
										{inspection.record_count}{" "}
										{__("readings found", "linker-tools")}
									</p>
									<div className="sc-fields">
										{(
											[
												["timestamp", __("Timestamp column", "linker-tools")],
												["value", __("Consumption column", "linker-tools")],
											] as const
										).map(([key, text]) => (
											<label className="sc-field" key={key}>
												<span>{text}</span>
												<select
													value={mapping[key]}
													onChange={(event) =>
														setMapping({
															...mapping,
															[key]: event.currentTarget.value,
														})
													}
												>
													<option value="">
														{__("Choose a column", "linker-tools")}
													</option>
													{inspection.columns.map((column) => (
														<option key={column} value={column}>
															{column}
														</option>
													))}
												</select>
											</label>
										))}
										<label className="sc-field">
											<span>{__("Values represent", "linker-tools")}</span>
											<select
												value={mapping.unit}
												onChange={(event) =>
													setMapping({
														...mapping,
														unit: event.currentTarget.value,
													})
												}
											>
												<option value="">
													{__("Choose a unit", "linker-tools")}
												</option>
												<option value="interval_average_kw">kW</option>
												<option value="interval_energy_kwh">kWh</option>
											</select>
										</label>
										<label className="sc-field">
											<span>{__("Timestamp marks", "linker-tools")}</span>
											<select
												value={mapping.timeRole}
												onChange={(event) =>
													setMapping({
														...mapping,
														timeRole: event.currentTarget.value,
														durationMode: "fixed",
													})
												}
											>
												<option value="">
													{__("Choose an option", "linker-tools")}
												</option>
												<option value="start">
													{__("Interval start", "linker-tools")}
												</option>
												<option value="end">
													{__("Interval end", "linker-tools")}
												</option>
											</select>
										</label>
										{number(
											"csv-minutes",
											__("Interval length", "linker-tools"),
											"min",
											mapping.minutes,
											(value) =>
												setMapping({
													...mapping,
													minutes: value,
													durationMode: "fixed",
												}),
										)}
										<label className="sc-field">
											<span>{__("Decimal separator", "linker-tools")}</span>
											<select
												value={mapping.decimal}
												onChange={(event) =>
													setMapping({
														...mapping,
														decimal: event.currentTarget.value,
													})
												}
											>
												<option value="">
													{__("Choose an option", "linker-tools")}
												</option>
												<option value=".">.</option>
												<option value=",">,</option>
											</select>
										</label>
										<label className="sc-field">
											<span>{__("Data source", "linker-tools")}</span>
											<select
												value={mapping.origin}
												onChange={(event) =>
													setMapping({
														...mapping,
														origin: event.currentTarget.value,
													})
												}
											>
												<option value="">
													{__("Choose an option", "linker-tools")}
												</option>
												<option value="measured">
													{__("Meter readings", "linker-tools")}
												</option>
												<option value="modelled">
													{__("Modelled data", "linker-tools")}
												</option>
												<option value="template">
													{__("Template", "linker-tools")}
												</option>
												<option value="synthetic">
													{__("Synthetic data", "linker-tools")}
												</option>
											</select>
										</label>
										<label className="sc-field">
											<span>{__("Source name", "linker-tools")}</span>
											<input
												value={label}
												maxLength={256}
												onChange={(event) =>
													setLabel(event.currentTarget.value)
												}
											/>
										</label>
										<label className="sc-field">
											<span>
												{__(
													"Source and permission to store privately",
													"linker-tools",
												)}
											</span>
											<textarea
												value={rights}
												maxLength={4096}
												onChange={(event) =>
													setRights(event.currentTarget.value)
												}
											/>
										</label>
									</div>
									<p className="sc-muted">
										{__(
											"Import total site consumption, rather than net grid import. Use ISO timestamps with UTC offsets for repeated daylight-saving hours. The original data and gaps are preserved.",
											"linker-tools",
										)}
									</p>
									<button
										className="sc-button"
										type="button"
										disabled={
											!csvMapping ||
											!rights.trim() ||
											!label.trim() ||
											invalid.size > 0 ||
											pending.current !== null
										}
										onClick={() =>
											void run(() =>
												importProfile({
													path: "profiles/csv",
													body: readProfileImport({
														schema_version: 1,
														project_id: projectId,
														content_base64: content,
														mapping: csvMapping,
														source_label: label.trim(),
														rights_note: rights.trim(),
														key: crypto.randomUUID(),
													}),
												}),
											)
										}
									>
										{__("Use CSV consumption", "linker-tools")}
									</button>
								</>
							)}
						</>
					)}
				</fieldset>
			)}
		</>
	);
}
