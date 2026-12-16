import { useContext, type ReactNode } from "react";
import type {
	PlanningReport,
	ReportSection,
} from "../../data/planningReport.ts";
import { __ } from "../../i18n.ts";
import { EvidenceCard } from "../shared/EvidenceCard.tsx";
import { ReportOverview, appendixTitle } from "./ReportOverview.tsx";
import { InquiryProductSkus } from "./ReviewInquiry.tsx";

export function isReportItemSection(section: ReportSection) {
	return ["bom", "site-materials", "pv-components"].includes(section.id);
}

export function ReportContent({ section }: { section: ReportSection }) {
	const displayed = useContext(InquiryProductSkus);
	const table = section.table;
	if (displayed && isReportItemSection(section) && table) {
		const rows = table.rows.filter(
			([, , sku, supply]) =>
				!(
					sku &&
					displayed.has(sku) &&
					supply === __("Selected equipment", "linker-tools")
				),
		);
		if (!rows.length) return null;
		return (
			<ul className="sc-inquiry-products" aria-label={section.title}>
				{rows.map(([quantity, product, sku, supply], index) => (
					<li key={index}>
						<div className="linker-inquiry-line">
							<div className="linker-inquiry-identity">
								<strong>{product}</strong>
								{sku && (
									<small className="linker-inquiry-sku" title={sku}>
										{sku}
									</small>
								)}
							</div>
							<div className="linker-inquiry-identity">
								<span>
									{table.columns[0]} · {quantity}
								</span>
								<small>{supply}</small>
							</div>
						</div>
					</li>
				))}
			</ul>
		);
	}

	return (
		<>
			{section.paragraphs.map((text, index) => (
				<p className="sc-muted" key={index}>
					{text}
				</p>
			))}
			{section.rows.length > 0 && (
				<dl>
					{section.rows.map((row, index) => (
						<div
							className={row.href ? "sc-report-citation" : "sc-summary"}
							key={index}
						>
							<dt>{row.label}</dt>
							<dd>
								{row.href ? (
									<EvidenceCard title={row.value} url={row.href} />
								) : (
									row.value
								)}
							</dd>
						</div>
					))}
				</dl>
			)}
			{section.table && (
				<div
					className="sc-report-table"
					tabIndex={0}
					role="region"
					aria-label={section.title}
				>
					<table
						className={
							isReportItemSection(section) ? "sc-bom-table" : undefined
						}
					>
						<thead>
							<tr>
								{section.table.columns.map((column, index) => (
									<th scope="col" key={index}>
										{column}
									</th>
								))}
							</tr>
						</thead>
						<tbody>
							{section.table.rows.map((row, index) => (
								<tr key={index}>
									{row.map((cell, column) => (
										<td
											key={column}
											className={
												isReportItemSection(section) && column === 0
													? "whitespace-nowrap tabular-nums"
													: undefined
											}
										>
											{isReportItemSection(section) && (
												<span className="sc-bom-label" aria-hidden="true">
													{section.table?.columns[column]}
												</span>
											)}
											{cell}
										</td>
									))}
								</tr>
							))}
						</tbody>
					</table>
				</div>
			)}
		</>
	);
}

export function ReportItemSections({
	report,
	heading: Heading = "h2",
	materials,
}: {
	report: PlanningReport;
	heading?: "h2" | "h4";
	materials: ReactNode;
}) {
	return report.sections.filter(isReportItemSection).map((section, index) => (
		<section key={section.id} className="sc-card sc-report-items">
			<header className="sc-report-items-head">
				<Heading lang={report.locale}>{section.title}</Heading>
				{index === 0 && materials}
			</header>
			<div lang={report.locale}>
				<ReportContent section={section} />
			</div>
		</section>
	));
}

export function ReportBody({ report }: { report: PlanningReport }) {
	const sections = (tier: "commercial" | "appendix") =>
		report.sections
			.filter((section) => (section.tier ?? "commercial") === tier)
			.map((section) => (
				<section key={section.id}>
					<h3>{section.title}</h3>
					<ReportContent section={section} />
				</section>
			));
	const appendix = sections("appendix");
	return (
		<>
			<ReportOverview report={report} />
			{sections("commercial")}
			{appendix.length > 0 && (
				<details className="sc-disclosure">
					<summary>{appendixTitle(report.locale)}</summary>
					{appendix}
				</details>
			)}
		</>
	);
}
