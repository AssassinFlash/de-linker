import { BuyerTrace, cancelled } from "../../data/buyerOutcome.ts";
import { useMemo, useState } from "react";
import { useQueryClient } from "@tanstack/react-query";
import type { PlanningRun } from "../../data/planningProtocol.ts";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { EquipmentCandidate } from "../../data/equipmentSearch.ts";
import { isPlantCandidate } from "../../data/equipmentSearch.ts";
import { readObject } from "../../data/readProtocol.ts";
import type { EquipmentSelection } from "../../domain/equipment.ts";
import { equipmentStatus } from "../equipment/equipmentLabels.ts";
import { ProductCard } from "../shared/ProductCard.tsx";
import { CatalogStatus } from "../shared/CatalogStatus.tsx";
import { useProductCards } from "../../data/productCards.ts";
import { __, sprintf } from "../../i18n.ts";
import {
	productName,
	candidateCatalog,
	systems,
	fitRank,
	compareFit,
} from "./candidatePresentation.ts";
import {
	assessmentQuery,
	useCandidateAssessment,
} from "./useCandidateAssessment.ts";
import { RetainedInverter } from "./RetainedInverter.tsx";
import { CandidateReview } from "./CandidateReview.tsx";

export interface SystemComparison {
	run: PlanningRun;
	candidate: EquipmentCandidate;
}

export function SystemOptions({
	solarOnly,
	guided = false,
	run,
	client,
	scope,
	locale,
	disabled,
	selectedId,
	comparison,
	onSaveComparison,
	onEditEquipment,
	onReview,
	onSelectionPending,
	onSelect,
}: {
	solarOnly: boolean;
	guided?: boolean;
	run: PlanningRun;
	client: PlannerClient;
	scope: string;
	locale: string;
	disabled: boolean;
	selectedId: string | null;
	comparison?: SystemComparison | null;
	onSaveComparison?: (snapshot: SystemComparison) => void;
	onEditEquipment?: () => void;
	onReview?: () => void;
	onSelectionPending?: (pending: boolean) => void;
	onSelect: (
		candidate: EquipmentCandidate,
		source: PlanningRun,
		trace: BuyerTrace,
	) => Promise<void | boolean>;
}) {
	const search = useMemo(
		() => (run.result?.search ? readObject(run.result.search) : null),
		[run.result],
	);
	const candidates = (search?.candidates ?? []) as EquipmentCandidate[];
	const demand = search?.demand ? readObject(search.demand) : null;
	const bounded = demand?.model === "profile_physical_bounds_v1";
	const baseline = bounded ? readObject(demand.baseline) : null;
	const backup = search?.backup_demand
		? readObject(search.backup_demand)
		: null;
	const backupEnergy =
		typeof backup?.ac_load_energy_kwh === "number"
			? backup.ac_load_energy_kwh
			: null;
	const products = useMemo(() => candidateCatalog(search), [search]);
	const [preview, setPreview] = useState<{
		runId: string;
		candidateId: string;
	} | null>(null);
	const [filter, setFilter] = useState("all");
	const [term, setTerm] = useState("");
	const [page, setPage] = useState(0);
	const [order, setOrder] = useState("fit");
	const cache = useQueryClient();
	const [selecting, setSelecting] = useState(false);
	const [selectionError, setSelectionError] = useState(false);
	const currentScope = client.isCurrentScope(scope);
	const selected = candidates.find((item) => item.id === selectedId);
	const ranked = useMemo(
		() => [...candidates].sort((a, b) => compareFit(a, b, backupEnergy)),
		[candidates, backupEnergy],
	);
	const candidate =
		candidates.find(
			(item) => preview?.runId === run.id && item.id === preview.candidateId,
		) ??
		selected ??
		ranked[0];
	const saved =
		comparison?.run.project_id === run.project_id ? comparison : null;
	const detail = useCandidateAssessment(client, scope, run, candidate);
	const assessment = currentScope ? detail.data : undefined;
	const format = useMemo(
		() => new Intl.NumberFormat(locale, { maximumFractionDigits: 2 }).format,
		[locale],
	);
	const capacity = (item: EquipmentCandidate) =>
		typeof item.usable_energy_kwh === "number"
			? `${format(item.usable_energy_kwh)} kWh`
			: __("Usable capacity to confirm", "linker-tools");
	const devices = (selection: EquipmentSelection, catalog = products) => {
		const inverter = productName(catalog.get(selection.inverter_product_id));
		if (!selection.battery_product_id) return inverter;
		const battery = productName(catalog.get(selection.battery_product_id));
		return [inverter, battery].join(" + ");
	};
	const title = (item: EquipmentCandidate, catalog = products) =>
		systems(item)
			.map((unit) =>
				unit.name
					? `${unit.name}: ${devices(unit.selection, catalog)}`
					: devices(unit.selection, catalog),
			)
			.join(" · ");
	const savedProducts = useMemo(
		() =>
			saved ? candidateCatalog(readObject(saved.run.result!.search)) : products,
		[saved, products],
	);
	const measure = (value: unknown, unit: string) =>
		typeof value === "number" ? `${format(value)} ${unit}` : "—";
	function optionMetrics(item: EquipmentCandidate) {
		const metrics = item.demand?.metrics;
		if (!metrics) return null;
		const ratio = metrics.pv_input_self_use;
		const selfUse =
			ratio && typeof ratio === "object" && "value" in ratio
				? ratio.value
				: null;
		const energy = (value: unknown) =>
			typeof value === "number"
				? value >= 1000
					? format(value / 1000) + " MWh"
					: format(value) + " kWh"
				: null;
		const rows = [
			[
				__("PV generation", "linker-tools"),
				energy(metrics.pv_generated_ac_kwh),
			],
			[
				__("Self-use", "linker-tools"),
				typeof selfUse === "number"
					? new Intl.NumberFormat(locale, {
							style: "percent",
							maximumFractionDigits: 1,
						}).format(selfUse)
					: null,
			],
			[__("Grid import", "linker-tools"), energy(metrics.grid_import_kwh)],
		].filter((row) => row[1] !== null);
		return rows.length ? (
			<dl
				className="sc-option-metrics"
				aria-label={__("Calculated for the supplied period", "linker-tools")}
			>
				{rows.map(([label, value]) => (
					<div key={label}>
						<dt>{label}</dt>
						<dd>{value}</dd>
					</div>
				))}
			</dl>
		) : null;
	}
	const bounds = (item: EquipmentCandidate) => {
		if (!bounded || !item.demand) return null;
		const facts = readObject(item.demand);
		return (
			<>
				{typeof facts.additional_pv_use_upper_kwh === "number" && (
					<p>
						{__("Additional solar use, upper bound", "linker-tools")}:{" "}
						<strong>{format(facts.additional_pv_use_upper_kwh)} kWh</strong>
					</p>
				)}
				{typeof facts.peak_import_lower_bound_kw === "number" && (
					<p>
						{__("Grid import peak, lower bound", "linker-tools")}:{" "}
						<strong>{format(facts.peak_import_lower_bound_kw)} kW</strong>
					</p>
				)}
				{facts.status === "violated" && (
					<p>
						{__(
							"The peak target exceeds this configuration's optimistic physical limit.",
							"linker-tools",
						)}
					</p>
				)}
				{facts.status === "unresolved" && (
					<p className="sc-muted">
						{__(
							"Demand bounds could not be established for this configuration.",
							"linker-tools",
						)}
					</p>
				)}
			</>
		);
	};

	// Rank the original frozen list once, preserving service order for ties.
	const needle = term.toLocaleLowerCase(locale).trim();
	const filtered = (order === "fit" ? ranked : candidates).filter(
		(item) =>
			(filter === "all" || item.status === filter) &&
			(!needle || title(item).toLocaleLowerCase(locale).includes(needle)),
	);
	if (order !== "fit")
		filtered.sort((left, right) => {
			const a = left.usable_energy_kwh;
			const b = right.usable_energy_kwh;
			if (typeof a !== "number") return typeof b === "number" ? 1 : 0;
			if (typeof b !== "number") return -1;
			return order === "capacity-asc" ? a - b : b - a;
		});
	const pageSize = 3;
	const pages = Math.max(1, Math.ceil(filtered.length / pageSize));
	const shownPage = Math.min(page, pages - 1);
	const shown = filtered.slice(
		shownPage * pageSize,
		(shownPage + 1) * pageSize,
	);
	const optionIds = (item: EquipmentCandidate) => [
		...new Set(
			systems(item).flatMap(({ selection }) =>
				[selection.inverter_product_id, selection.battery_product_id].filter(
					(id): id is number => typeof id === "number",
				),
			),
		),
	];
	const shop = useProductCards(client, scope, locale, shown.flatMap(optionIds));
	async function select(item: EquipmentCandidate, source = run) {
		if (
			disabled ||
			selecting ||
			!client.isCurrentScope(scope) ||
			(source.id === run.id && item.id === selectedId)
		)
			return;
		setSelecting(true);
		onSelectionPending?.(true);
		setSelectionError(false);
		setPreview({ runId: source.id, candidateId: item.id });
		const trace = new BuyerTrace(client, scope);
		try {
			await trace.check("candidate", () =>
				cache.fetchQuery(assessmentQuery(client, scope, source, item, trace)),
			);
			if (
				client.isCurrentScope(scope) &&
				(await onSelect(item, source, trace)) !== false
			)
				trace.record("selection", "ok");
		} catch (error) {
			if (client.isCurrentScope(scope)) {
				setPreview(null);
				if (cancelled(error)) return;
				trace.record("selection", "failed", error);
				setSelectionError(true);
			}
		} finally {
			setSelecting(false);
			onSelectionPending?.(false);
		}
	}
	if (!currentScope)
		return (
			<p className="sc-muted">
				{__(
					"Sign in or refresh your session to view these configurations.",
					"linker-tools",
				)}
			</p>
		);
	if (run.state !== "succeeded")
		return (
			<p role="status" className="sc-muted">
				{run.state === "failed" || run.state === "cancelled"
					? __(
							"The system search did not finish. Review your requirements and try again.",
							"linker-tools",
						)
					: __(
							"Finding equipment configurations for your project…",
							"linker-tools",
						)}
			</p>
		);

	if (run.result?.retained_inverter)
		return (
			<RetainedInverter source={run.result.retained_inverter} format={format} />
		);
	return (
		<section className="sc-system-options">
			<header className="sc-section-head">
				<div>
					<h2>{__("A system for this project", "linker-tools")}</h2>
					<p>
						{guided
							? __(
									"Choose an option to review it and send an inquiry.",
									"linker-tools",
								)
							: __(
									"Compare the equipment, then adjust the configuration.",
									"linker-tools",
								)}
					</p>
				</div>
				{onSaveComparison && (
					<button
						type="button"
						className="sc-button"
						disabled={disabled || selecting || !selected || !assessment}
						onClick={() =>
							selected && onSaveComparison({ run, candidate: selected })
						}
					>
						{__("Save a comparison", "linker-tools")}
					</button>
				)}
			</header>
			{search?.completion === "budget_exhausted" && (
				<p role="status" className="sc-muted">
					{__(
						"Search incomplete: some configurations remain unchecked.",
						"linker-tools",
					)}
				</p>
			)}
			{candidates.length > 0 &&
				!candidates.some((item) => fitRank(item, backupEnergy) === 0) && (
					<p className="sc-note">
						{candidates.every((item) => fitRank(item, backupEnergy) === 3)
							? __(
									"Each option falls short of a project requirement. Review the checks before choosing equipment.",
									"linker-tools",
								)
							: __(
									"Some checks are still open. Review the equipment and local grid requirements for your chosen option.",
									"linker-tools",
								)}
					</p>
				)}
			{backupEnergy !== null &&
				typeof backup?.load_kw === "number" &&
				typeof backup.duration_hours === "number" && (
					<p>
						{__("Backup load energy before losses", "linker-tools")}:{" "}
						{format(backup.load_kw)} kW × {format(backup.duration_hours)} h ={" "}
						{format(backupEnergy)} kWh
					</p>
				)}
			{bounded && baseline && (
				<section className="sc-card">
					<h3>{__("Your demand profile", "linker-tools")}</h3>
					<p className="sc-muted">
						{__("Profile period (UTC)", "linker-tools")}:{" "}
						{String(demand.horizon_start_utc)} –{" "}
						{String(demand.horizon_end_utc)}
					</p>
					<dl className="sc-fields">
						<div>
							<dt>{__("Electricity use", "linker-tools")}</dt>
							<dd>
								{typeof baseline.load_kwh === "number"
									? `${format(baseline.load_kwh)} kWh`
									: "—"}
							</dd>
						</div>
						<div>
							<dt>{__("Direct solar use", "linker-tools")}</dt>
							<dd>
								{typeof baseline.direct_pv_use_kwh === "number"
									? `${format(baseline.direct_pv_use_kwh)} kWh`
									: "—"}
							</dd>
						</div>
						<div>
							<dt>{__("Grid import without storage", "linker-tools")}</dt>
							<dd>
								{typeof baseline.grid_import_kwh === "number"
									? `${format(baseline.grid_import_kwh)} kWh`
									: "—"}
							</dd>
						</div>
						{typeof demand.peak_target_kw === "number" && (
							<div>
								<dt>{__("Target grid import limit", "linker-tools")}</dt>
								<dd>{format(demand.peak_target_kw)} kW</dd>
							</div>
						)}
						<div>
							<dt>{__("Grid import peak without storage", "linker-tools")}</dt>
							<dd>
								{typeof baseline.peak_grid_import_kw === "number"
									? `${format(baseline.peak_grid_import_kw)} kW`
									: "—"}
							</dd>
						</div>
					</dl>
					{candidates.some(
						(candidate) =>
							typeof candidate.demand?.additional_pv_use_upper_kwh === "number",
					) && (
						<p className="sc-muted">
							{__(
								"Only surplus solar energy stored during this period counts towards the upper bound. The calculation assumes lossless storage.",
								"linker-tools",
							)}
						</p>
					)}
					{candidates.some(
						(candidate) =>
							typeof candidate.demand?.peak_import_lower_bound_kw === "number",
					) && (
						<p className="sc-muted">
							{__(
								"The lower bound assumes a full battery at the start and lossless storage.",
								"linker-tools",
							)}
						</p>
					)}
				</section>
			)}
			{candidates.length > 0 && (
				<details className="sc-product-filter">
					<summary>{__("Find a product", "linker-tools")}</summary>
					<div className="sc-fields">
						<label className="sc-field">
							<span>{__("Find a product", "linker-tools")}</span>
							<input
								type="search"
								value={term}
								onChange={(event) => {
									setTerm(event.currentTarget.value);
									setPage(0);
								}}
							/>
						</label>
						<label className="sc-field">
							<span>{__("Assessment status", "linker-tools")}</span>
							<select
								value={filter}
								onChange={(event) => {
									setFilter(event.currentTarget.value);
									setPage(0);
								}}
							>
								<option value="all">
									{__("All configurations", "linker-tools")}
								</option>
								{["satisfied", "unresolved", "violated"].map((status) => (
									<option key={status} value={status}>
										{equipmentStatus(status)} (
										{candidates.filter((item) => item.status === status).length}
										)
									</option>
								))}
							</select>
						</label>
						{!solarOnly && (
							<label className="sc-field">
								<span>{__("Sort configurations", "linker-tools")}</span>
								<select
									value={order}
									onChange={(event) => {
										setOrder(event.currentTarget.value);
										setPage(0);
									}}
								>
									<option value="fit">
										{__("Requirements first", "linker-tools")}
									</option>
									<option value="capacity-asc">
										{__("Lowest usable battery capacity", "linker-tools")}
									</option>
									<option value="capacity-desc">
										{__("Highest usable battery capacity", "linker-tools")}
									</option>
								</select>
							</label>
						)}
					</div>
				</details>
			)}
			<CatalogStatus
				pending={shown.length > 0 && shop.isPending}
				failed={shop.isError}
				retry={() => void shop.refetch()}
			/>
			<div className="sc-comparison">
				{shown.map((item) => (
					<article
						className="sc-package"
						data-selected={item.id === selectedId ? "true" : undefined}
						key={item.id}
					>
						<div className="sc-option-products" aria-label={title(item)}>
							{optionIds(item).map((id) => {
								const card = shop.isSuccess ? shop.data.get(id) : undefined;
								return (
									<ProductCard
										key={id}
										{...card}
										label={productName(products.get(id))}
									>
										{shop.isSuccess && !card && (
											<small>
												{__("Saved product unavailable", "linker-tools")}
											</small>
										)}
									</ProductCard>
								);
							})}
						</div>
						<div className="sc-option-figures">
							{optionMetrics(item)}
							{isPlantCandidate(item) && (
								<p>{item.plant.units.map((unit) => unit.name).join(" · ")}</p>
							)}
							{!solarOnly && (
								<div className="sc-package-capacity">
									<strong
										className={
											typeof item.usable_energy_kwh === "number"
												? undefined
												: "sc-capacity-pending"
										}
									>
										{capacity(item)}
									</strong>
									<span>
										{isPlantCandidate(item)
											? __("Combined usable battery capacity", "linker-tools")
											: __("Usable battery capacity", "linker-tools")}
									</span>
								</div>
							)}
						</div>
						<div className="sc-option-body">
							{systems(item).map(({ id, name, selection }) =>
								selection.modules_per_stack && selection.parallel_stacks ? (
									<p key={id}>
										{name && `${name} · `}
										{sprintf(
											selection.parallel_stacks === 1
												? __("%d stack", "linker-tools")
												: __("%d stacks", "linker-tools"),
											selection.parallel_stacks,
										)}
										{" × "}
										{sprintf(
											selection.modules_per_stack === 1
												? __("%d battery module", "linker-tools")
												: __("%d battery modules", "linker-tools"),
											selection.modules_per_stack,
										)}
									</p>
								) : null,
							)}
							<p className="sc-package-status">
								{equipmentStatus(item.status)}
							</p>
							{backupEnergy !== null &&
								typeof item.usable_energy_kwh === "number" && (
									<p>
										{item.usable_energy_kwh < backupEnergy
											? sprintf(
													__(
														"%s kWh below the backup load energy",
														"linker-tools",
													),
													format(backupEnergy - item.usable_energy_kwh),
												)
											: sprintf(
													__(
														"%s kWh capacity margin before losses",
														"linker-tools",
													),
													format(item.usable_energy_kwh - backupEnergy),
												)}
									</p>
								)}
							{backupEnergy !== null &&
								fitRank(item, backupEnergy) !== 0 &&
								fitRank(item, backupEnergy) !== 3 && (
									<p>{__("Backup duration to confirm", "linker-tools")}</p>
								)}
							{bounds(item)}
							<button
								type="button"
								className="sc-button"
								aria-pressed={item.id === selectedId}
								disabled={
									disabled ||
									selecting ||
									item.id === selectedId ||
									(detail.isError && candidate?.id === item.id)
								}
								onClick={() => void select(item)}
							>
								{item.id === selectedId
									? __("Selected", "linker-tools")
									: __("Use this configuration", "linker-tools")}
							</button>
						</div>
					</article>
				))}
			</div>
			{!shown.length && (
				<p className="sc-muted">
					{candidates.length
						? __("No configurations match these filters.", "linker-tools")
						: __(
								"No configurations were found using the available product data.",
								"linker-tools",
							)}
				</p>
			)}
			{pages > 1 && (
				<nav
					className="sc-actions"
					aria-label={__("Configurations", "linker-tools")}
				>
					<button
						type="button"
						className="sc-button"
						disabled={shownPage === 0}
						onClick={() => setPage(shownPage - 1)}
					>
						{__("Previous", "linker-tools")}
					</button>
					<span>
						{sprintf(
							__("Page %1$d of %2$d", "linker-tools"),
							shownPage + 1,
							pages,
						)}
					</span>
					<button
						type="button"
						className="sc-button"
						disabled={shownPage + 1 === pages}
						onClick={() => setPage(shownPage + 1)}
					>
						{__("More configurations", "linker-tools")}
					</button>
				</nav>
			)}

			{candidate && (
				<CandidateReview
					key={candidate.id}
					candidate={candidate}
					solarOnly={solarOnly}
					client={client}
					scope={scope}
					locale={locale}
					disabled={disabled}
					selectedId={selectedId}
					onEditEquipment={onEditEquipment}
					onReview={onReview}
					bounded={bounded}
					products={products}
					selecting={selecting}
					selectionError={selectionError}
					ranked={ranked}
					detail={detail}
					format={format}
					title={title}
					measure={measure}
					bounds={bounds}
					select={select}
				/>
			)}
			{saved && selected && (
				<section className="sc-card">
					<h3>{__("Compare with the saved version", "linker-tools")}</h3>
					<div className="sc-table-scroll">
						<table>
							<thead>
								<tr>
									<th scope="col">{__("Configuration", "linker-tools")}</th>
									<th scope="col">{__("Saved version", "linker-tools")}</th>
									<th scope="col">{__("Current", "linker-tools")}</th>
								</tr>
							</thead>
							<tbody>
								<tr>
									<th scope="row">{__("Equipment", "linker-tools")}</th>
									<td>{title(saved.candidate, savedProducts)}</td>
									<td>{title(selected)}</td>
								</tr>
								{!solarOnly && (
									<tr>
										<th scope="row">
											{__("Usable battery capacity", "linker-tools")}
										</th>
										<td>{capacity(saved.candidate)}</td>
										<td>{capacity(selected)}</td>
									</tr>
								)}
								<tr>
									<th scope="row">{__("Assessment status", "linker-tools")}</th>
									<td>{equipmentStatus(saved.candidate.status)}</td>
									<td>{equipmentStatus(selected.status)}</td>
								</tr>
								<tr>
									<th scope="row">{__("Inverters", "linker-tools")}</th>
									<td>{format(systems(saved.candidate).length)}</td>
									<td>{format(systems(selected).length)}</td>
								</tr>
								{(typeof saved.candidate.demand?.additional_pv_use_upper_kwh ===
									"number" ||
									typeof selected.demand?.additional_pv_use_upper_kwh ===
										"number") && (
									<tr>
										<th scope="row">
											{__("Additional solar use, upper bound", "linker-tools")}
										</th>
										<td>
											{measure(
												saved.candidate.demand?.additional_pv_use_upper_kwh,
												"kWh",
											)}
										</td>
										<td>
											{measure(
												selected.demand?.additional_pv_use_upper_kwh,
												"kWh",
											)}
										</td>
									</tr>
								)}
								{(typeof saved.candidate.demand?.peak_import_lower_bound_kw ===
									"number" ||
									typeof selected.demand?.peak_import_lower_bound_kw ===
										"number") && (
									<tr>
										<th scope="row">
											{__("Grid import peak, lower bound", "linker-tools")}
										</th>
										<td>
											{measure(
												saved.candidate.demand?.peak_import_lower_bound_kw,
												"kW",
											)}
										</td>
										<td>
											{measure(
												selected.demand?.peak_import_lower_bound_kw,
												"kW",
											)}
										</td>
									</tr>
								)}
							</tbody>
						</table>
					</div>
					<button
						type="button"
						className="sc-button"
						disabled={
							disabled ||
							selecting ||
							(saved.run.id === run.id && saved.candidate.id === selectedId)
						}
						onClick={() => void select(saved.candidate, saved.run)}
					>
						{__("Use saved version", "linker-tools")}
					</button>
				</section>
			)}
		</section>
	);
}
