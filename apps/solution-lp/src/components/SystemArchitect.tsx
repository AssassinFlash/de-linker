import { lpAsset } from "../landing";
import React, { useMemo, useRef, useState } from "react";
import { AnimatePresence, motion } from "framer-motion";
import {
	ArrowRight,
	Check,
	ChevronDown,
	FileSpreadsheet,
	Filter,
	Printer,
	ShieldCheck,
	Table2,
	Upload,
} from "lucide-react";
import { SiteCopy } from "../data/copy";
import { CountryCode, Lang } from "../data/systems";
import {
	ArchitectInputs,
	ArchitectResult,
	MatchedOption,
	parseRlmCsvText,
	SAMPLE_RLM_PROFILES,
} from "../data/rlmEngine";
import { AnimatedFlowSchematic } from "./AnimatedFlowSchematic";

interface Props {
	t: SiteCopy;
	lang: Lang;
	dark: boolean;
	inputs: ArchitectInputs;
	setInputs: (
		updater: ArchitectInputs | ((prev: ArchitectInputs) => ArchitectInputs),
	) => void;
	result: ArchitectResult;
	chosenMatch: MatchedOption | null;
	setSelectedSystemId: (id: string) => void;
	onSendBlueprint: () => void;
	onOpen8BrandMatrix: () => void;
}

export const SystemArchitect: React.FC<Props> = ({
	t,
	lang,
	dark,
	inputs,
	setInputs,
	result,
	chosenMatch,
	setSelectedSystemId,
	onSendBlueprint,
	onOpen8BrandMatrix,
}) => {
	const isDe = lang === "de";
	const [utilityExpanded, setUtilityExpanded] = useState(true);
	const [activeView, setActiveView] = useState<
		"hardware" | "schematic" | "rlm"
	>("hardware");
	const [showFilteredOut, setShowFilteredOut] = useState(false);
	const [isDragging, setIsDragging] = useState(false);
	const [hoverSlot, setHoverSlot] = useState(30);
	const [activePreset, setActivePreset] = useState<string>("metal_de");
	const fileInputRef = useRef<HTMLInputElement | null>(null);

	const pendingRead = useRef<FileReader | null>(null);

	function loadSamplePreset(key: string) {
		const pr = SAMPLE_RLM_PROFILES[key];
		if (!pr) return;
		const maxKw = Math.max(...pr.series96);
		pendingRead.current?.abort();
		setActivePreset(key);
		setInputs((prev) => ({
			...prev,
			country: pr.country,
			goal: pr.goal,
			trafoKva: pr.trafoKva,
			peakKw: maxKw,
			existingPvKwp: pr.existingPvKwp,
			requireSts: pr.requireSts,
			customSeries: pr.series96,
			csvSourceLabel: undefined,
			csvStatus: undefined,
		}));
	}

	function handleCsvFile(file: File) {
		pendingRead.current?.abort();
		setActivePreset("");
		setInputs((prev) => ({
			...prev,
			csvStatus: "loading",
			csvSourceLabel: undefined,
			customSeries: undefined,
		}));
		const fail = () => setInputs((prev) => ({ ...prev, csvStatus: "invalid" }));
		if (file.size > 10 * 1024 * 1024) {
			fail();
			return;
		}
		const reader = new FileReader();
		pendingRead.current = reader;
		reader.onerror = fail;
		reader.onload = () => {
			const parsed = parseRlmCsvText(String(reader.result || ""));
			if (!parsed) {
				fail();
				return;
			}
			setInputs((prev) => ({
				...prev,
				peakKw: parsed.detectedPeakKw,
				customSeries: parsed.readingsKw,
				csvSourceLabel: file.name,
				csvStatus: undefined,
			}));
			setActiveView("rlm");
		};
		reader.readAsText(file);
	}

	const fmt = (n: number) =>
		n.toLocaleString(isDe ? "de-DE" : "en-US", { maximumFractionDigits: 6 });
	const sourcePeak = result.sourcePeakKw;
	const noMatch = isDe
		? "Keine Anlage erfüllt alle Anforderungen. Lassen Sie die Eckdaten von unserem Team prüfen."
		: "No system meets all your requirements. Ask our team to review your project.";

	const chartGeom = useMemo(() => {
		const W = 580;
		const H = 225;
		const padL = 44;
		const padR = 16;
		const padT = 18;
		const padB = 28;
		const maxY =
			Math.max(
				result.limitKw * 1.35,
				...result.series.map((s) => s.rawKw),
				150,
			) * 1.08;
		const xAt = (i: number) => padL + (i / 95) * (W - padL - padR);
		const yAt = (kw: number) =>
			padT + (1 - Math.min(maxY, Math.max(0, kw)) / maxY) * (H - padT - padB);

		const rawPts = result.series
			.map((s, i) => `${xAt(i).toFixed(1)},${yAt(s.rawKw).toFixed(1)}`)
			.join(" ");
		const netPts = result.series
			.map((s, i) => `${xAt(i).toFixed(1)},${yAt(s.netKw).toFixed(1)}`)
			.join(" ");
		const areaD =
			`M ${xAt(0).toFixed(1)} ${yAt(result.series[0].rawKw).toFixed(1)} ` +
			result.series
				.map((s, i) => `L ${xAt(i).toFixed(1)} ${yAt(s.rawKw).toFixed(1)}`)
				.join(" ") +
			" " +
			[...result.series]
				.reverse()
				.map(
					(s, revI) =>
						`L ${xAt(95 - revI).toFixed(1)} ${yAt(s.netKw).toFixed(1)}`,
				)
				.join(" ") +
			" Z";

		return {
			W,
			H,
			padL,
			padR,
			padT,
			padB,
			maxY,
			xAt,
			yAt,
			rawPts,
			netPts,
			areaD,
		};
	}, [result]);

	const hoverPt =
		result.series[Math.min(95, Math.max(0, hoverSlot))] || result.series[30];

	return (
		<div id="vorabcheck" className="mt-14 border-t border-stone-900/10 pt-14">
			<div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
				<div>
					<div className="inline-flex items-center gap-2 rounded-full bg-[#f4f3ee] px-3 py-1">
						<img
							src={lpAsset("assets/linker-logo-light.png")}
							alt="Linker"
							className="h-3.5 w-auto"
						/>
						<span className="font-mono-tech text-[10px] font-bold uppercase tracking-[0.15em] text-emerald-900">
							{t.architect.kicker}
						</span>
					</div>
					<h3 className="mt-2.5 font-serif-editorial text-3xl font-normal leading-tight tracking-tight text-[#0b1913] sm:text-4xl">
						{t.architect.title[0]}{" "}
						<span className="italic text-emerald-800">
							{t.architect.title[1]}
						</span>
					</h3>
				</div>

				<button
					type="button"
					onClick={() => setUtilityExpanded((v) => !v)}
					className="inline-flex w-fit items-center gap-2 rounded-full border border-stone-900/12 bg-[#f4f3ee] px-4 py-2 text-xs font-bold text-stone-700 transition hover:border-stone-900/35 hover:text-[#0b1913] cursor-pointer"
				>
					<span>
						{utilityExpanded
							? t.architect.toggleCloseBtn
							: t.architect.toggleOpenBtn}
					</span>
					<ChevronDown
						className={`h-4 w-4 shrink-0 transition ${utilityExpanded ? "rotate-180" : ""}`}
					/>
				</button>
			</div>

			<AnimatePresence initial={false}>
				{utilityExpanded && (
					<motion.div
						initial={{ height: 0, opacity: 0 }}
						animate={{ height: "auto", opacity: 1 }}
						exit={{ height: 0, opacity: 0 }}
						transition={{ duration: 0.28 }}
						className="overflow-hidden"
					>
						<div className="rounded-[30px] bg-[#f4f3ee] p-6 md:p-8">
							{/* ================= 100%-FILLED ARCHITECTURAL GRID CONTROL CONSOLE (ZERO RAGGED WRAP!) ================= */}
							<div className="mb-7 rounded-[26px] bg-white p-5 sm:p-7 shadow-[0_18px_45px_rgba(11,25,19,0.04)]">
								{/* Row 1: Exact 4-Column Application Goal Switcher */}
								<div className="grid grid-cols-2 gap-2.5 lg:grid-cols-4">
									{t.architect.goals.map((g) => {
										const active = inputs.goal === g.id;
										return (
											<button
												key={g.id}
												type="button"
												onClick={() => {
													setInputs((p) => ({
														...p,
														goal: g.id,
														requireSts: g.id === "ups" ? true : p.requireSts,
													}));
												}}
												className={`rounded-2xl px-4 py-3 text-left text-xs font-bold transition cursor-pointer ${
													active
														? "bg-[#0b1d16] text-white shadow-sm"
														: "bg-[#f4f3ee] text-stone-700 hover:bg-[#eae8e0] hover:text-[#0b1913]"
												}`}
											>
												<span
													className={`block font-mono-tech text-[10px] uppercase ${
														active ? "text-emerald-300" : "text-emerald-800"
													}`}
												>
													{g.short}
												</span>
												<strong className="mt-0.5 block truncate text-sm font-bold">
													{g.label}
												</strong>
											</button>
										);
									})}
								</div>

								{/* Row 2: Exact 12-Column Split — 5-Country Grid + 3-Constraint Grid (100% Width Filled!) */}
								<div className="mt-3 grid grid-cols-1 gap-2.5 lg:grid-cols-12">
									<div className="grid grid-cols-5 gap-1.5 lg:col-span-5">
										{(["DE", "NL", "AT", "BE", "EU"] as CountryCode[]).map(
											(cc) => (
												<button
													key={cc}
													type="button"
													onClick={() => {
														setInputs((p) => ({ ...p, country: cc }));
													}}
													className={`rounded-xl py-2.5 text-center font-mono-tech text-xs font-bold transition cursor-pointer ${
														inputs.country === cc
															? "bg-emerald-800 text-white"
															: "bg-[#f4f3ee] text-stone-700 hover:bg-[#eae8e0]"
													}`}
												>
													{cc}
												</button>
											),
										)}
									</div>

									<div className="grid grid-cols-1 gap-2 sm:grid-cols-3 lg:col-span-7">
										{[
											{
												key: "requireSts" as const,
												label: t.architect.filterSts,
												active: inputs.requireSts || inputs.goal === "ups",
											},
											{
												key: "requireDcPv" as const,
												label: t.architect.filterDc,
												active: inputs.requireDcPv,
											},
											{
												key: "requireLowNoise" as const,
												label: t.architect.filterQuiet,
												active: inputs.requireLowNoise,
											},
										].map((flt) => (
											<button
												key={flt.key}
												type="button"
												onClick={() => {
													setInputs((p) => ({ ...p, [flt.key]: !p[flt.key] }));
												}}
												className={`inline-flex items-center justify-center gap-1.5 rounded-xl border px-3 py-2.5 text-xs font-bold transition cursor-pointer ${
													flt.active
														? "border-emerald-800 bg-emerald-900 text-white"
														: "border-stone-200 bg-white text-stone-700 hover:border-stone-400"
												}`}
											>
												{flt.active && (
													<Check className="h-3.5 w-3.5 shrink-0" />
												)}
												<span className="truncate">{flt.label}</span>
											</button>
										))}
									</div>
								</div>

								{/* Row 3: 3 Sliders + Real 15-Min RLM CSV Dropzone */}
								<div className="mt-5 grid grid-cols-1 items-center gap-5 border-t border-stone-200/80 pt-5 md:grid-cols-12">
									<div className="md:col-span-3">
										<div className="mb-2 flex justify-between text-xs">
											<span className="font-semibold text-stone-700">
												{t.architect.trafoLabel}
											</span>
											<span className="font-mono-tech font-bold text-emerald-700">
												{fmt(inputs.trafoKva)} kVA
											</span>
										</div>
										<input
											type="range"
											min={100}
											max={2000}
											step={25}
											value={inputs.trafoKva}
											onChange={(e) => {
												setActivePreset("");
												setInputs((p) => ({
													...p,
													trafoKva: Number(e.target.value),
												}));
											}}
											className="lk-slider w-full bg-stone-200"
										/>
									</div>

									<div className="md:col-span-3">
										<div className="mb-2 flex justify-between text-xs">
											<span className="font-semibold text-stone-700">
												{t.architect.peakLabel}
											</span>
											<span className="font-mono-tech font-bold text-emerald-700">
												{inputs.csvStatus ? "—" : fmt(inputs.peakKw)} kW
											</span>
										</div>
										<input
											type="range"
											min={0}
											max={Math.max(2400, sourcePeak)}
											aria-label={t.architect.peakLabel}
											step={inputs.peakKw % 10 === 0 ? 10 : "any"}
											disabled={!!inputs.csvStatus}
											value={inputs.peakKw}
											onChange={(e) => {
												setActivePreset("");
												setInputs((p) => ({
													...p,
													peakKw:
														Number(e.target.value) || Math.min(1, p.peakKw),
												}));
											}}
											className="lk-slider w-full bg-stone-200"
										/>
									</div>

									<div className="md:col-span-3">
										<div className="mb-2 flex justify-between text-xs">
											<span className="font-semibold text-stone-700">
												{t.architect.pvLabel}
											</span>
											<span className="font-mono-tech font-bold text-emerald-700">
												{fmt(inputs.existingPvKwp)} kWp
											</span>
										</div>
										<input
											type="range"
											min={0}
											max={1500}
											step={20}
											value={inputs.existingPvKwp}
											onChange={(e) => {
												setActivePreset("");
												setInputs((p) => ({
													...p,
													existingPvKwp: Number(e.target.value),
												}));
											}}
											className="lk-slider w-full bg-stone-200"
										/>
									</div>

									<div className="md:col-span-3">
										<div
											onDragOver={(e) => {
												e.preventDefault();
												setIsDragging(true);
											}}
											onDragLeave={() => setIsDragging(false)}
											onDrop={(e) => {
												e.preventDefault();
												setIsDragging(false);
												const f = e.dataTransfer.files?.[0];
												if (f) handleCsvFile(f);
											}}
											role="button"
											tabIndex={0}
											onKeyDown={(e) => {
												if (e.key === "Enter" || e.key === " ") {
													e.preventDefault();
													fileInputRef.current?.click();
												}
											}}
											onClick={() => fileInputRef.current?.click()}
											className={`flex items-center justify-center gap-2 rounded-2xl border border-dashed px-4 py-3 text-xs font-bold transition cursor-pointer ${
												isDragging
													? "border-emerald-600 bg-emerald-100 text-emerald-950"
													: "border-emerald-800/35 bg-emerald-50 text-emerald-950 hover:border-emerald-800"
											}`}
										>
											{inputs.csvSourceLabel ? (
												<FileSpreadsheet className="h-4 w-4 shrink-0 text-emerald-600" />
											) : (
												<Upload className="h-4 w-4 shrink-0 text-emerald-600" />
											)}
											<span className="min-w-0 break-words">
												{inputs.csvSourceLabel
													? `${t.architect.csvDropActive} ${inputs.csvSourceLabel} (${isDe ? "Spitze" : "Peak"} ${fmt(sourcePeak)} kW)`
													: t.architect.csvDropIdle}
											</span>
											<input
												ref={fileInputRef}
												type="file"
												accept=".csv,.txt,.tsv"
												className="hidden"
												onChange={(e) => {
													const f = e.target.files?.[0];
													e.target.value = "";
													if (f) handleCsvFile(f);
												}}
											/>
										</div>
									</div>
								</div>

								{inputs.csvStatus === "loading" && (
									<p role="status" className="mt-3 text-sm">
										{isDe
											? "Lastgang wird gelesen …"
											: "Reading the load profile…"}
									</p>
								)}
								{inputs.csvStatus === "invalid" && (
									<p
										role="alert"
										className="mt-3 rounded-xl bg-amber-50 p-3 text-sm text-amber-950"
									>
										{isDe
											? "Die Datei konnte nicht verwendet werden. Verwenden Sie eine CSV bis 10 MB mit 96 Viertelstundenwerten je Tag ab 00:00 Uhr und einer eindeutigen Bezugsspalte in kW oder kWh. Sie können auch ein Beispielprofil wählen."
											: "We could not use this file. Upload a CSV up to 10 MB with 96 consecutive 15-minute readings per day from midnight and one import column in kW or kWh, or select a sample profile."}
									</p>
								)}
								{inputs.csvSourceLabel && sourcePeak !== inputs.peakKw && (
									<p role="status" className="mt-3 text-sm">
										{isDe
											? "Die Kurve ist auf die gewählte Spitzenlast skaliert."
											: "The curve is scaled to your selected peak."}
									</p>
								)}
								{result.profileSummary && (
									<p
										role="status"
										className="mt-3 text-sm leading-relaxed text-emerald-950"
									>
										{result.profileSummary}
									</p>
								)}
								{/* Row 4: Exact 4-Column Sample European Industry RLM Profiles (100% Width Filled!) */}
								<div className="mt-4 grid grid-cols-2 gap-2 lg:grid-cols-4">
									{Object.entries(SAMPLE_RLM_PROFILES).map(([key, pr]) => (
										<button
											key={key}
											type="button"
											onClick={() => loadSamplePreset(key)}
											className={`rounded-xl px-3 py-2 text-center text-xs font-bold transition cursor-pointer ${
												activePreset === key
													? "border border-emerald-900/25 bg-emerald-900/10 text-emerald-950"
													: "bg-[#f6f5f0] text-stone-600 hover:bg-[#eceae2] hover:text-[#0b1913]"
											}`}
										>
											{pr.label[lang]}
										</button>
									))}
								</div>
							</div>

							{/* ================= MAIN EXPANSIVE SPLIT: VISUAL HARDWARE STAGE + SEOUL-EXPLORER LIST ================= */}
							<div
								className={
									inputs.csvStatus
										? "hidden"
										: "grid grid-cols-1 gap-8 lg:grid-cols-12"
								}
							>
								{/* LEFT 7 COLS: Large Visual Hardware / Live SLD / RLM Stage */}
								<div
									className={`lg:col-span-7 flex flex-col justify-between overflow-hidden rounded-[36px] border p-7 md:p-9 ${
										dark
											? "border-white/12 bg-gradient-to-br from-[#0c1a14] to-[#070f0b] shadow-2xl"
											: "border-stone-900/10 bg-white shadow-[0_28px_70px_rgba(11,25,19,0.06)]"
									}`}
								>
									{/* Top View Switcher + 8-Brand Matrix Trigger */}
									<div className="flex flex-wrap items-center justify-between gap-3">
										<div
											className={`inline-flex rounded-full p-1 ${
												dark
													? "bg-black/45 border border-white/10"
													: "bg-stone-100 border border-stone-200"
											}`}
										>
											{(
												[
													{ id: "hardware", label: t.architect.viewHardware },
													{ id: "schematic", label: t.architect.viewSchematic },
													{ id: "rlm", label: t.architect.viewRlm },
												] as const
											).map((vw) => {
												const active = activeView === vw.id;
												return (
													<button
														key={vw.id}
														type="button"
														onClick={() => setActiveView(vw.id)}
														className={`relative rounded-full px-4 py-2 text-xs font-bold transition cursor-pointer ${
															active
																? dark
																	? "text-slate-950"
																	: "text-white"
																: dark
																	? "text-slate-300 hover:text-white"
																	: "text-stone-600 hover:text-stone-950"
														}`}
													>
														{active && (
															<motion.div
																layoutId="archStageViewPill"
																transition={{
																	type: "spring",
																	stiffness: 420,
																	damping: 32,
																}}
																className={`absolute inset-0 rounded-full ${
																	dark ? "bg-emerald-400" : "bg-[#0b1d16]"
																}`}
															/>
														)}
														<span className="relative z-10">{vw.label}</span>
													</button>
												);
											})}
										</div>

										<button
											type="button"
											onClick={onOpen8BrandMatrix}
											className={`inline-flex items-center gap-1.5 rounded-full border px-4 py-2 text-xs font-bold transition cursor-pointer ${
												dark
													? "border-white/15 bg-white/5 text-emerald-300 hover:bg-white/12"
													: "border-stone-300 bg-stone-50 text-emerald-900 hover:bg-stone-100"
											}`}
										>
											<Table2 className="h-3.5 w-3.5" />
											{t.architect.open8BrandMatrix}
										</button>
									</div>

									{/* Center Visual Stage */}
									<div className="my-8 min-h-[380px] flex flex-col justify-center">
										<AnimatePresence mode="wait">
											{activeView !== "rlm" && !chosenMatch && (
												<p className="text-center font-medium">{noMatch}</p>
											)}
											{activeView === "hardware" && chosenMatch && (
												<motion.div
													key={`hw-${chosenMatch.system.id}`}
													initial={{ opacity: 0, scale: 0.97 }}
													animate={{ opacity: 1, scale: 1 }}
													exit={{ opacity: 0, scale: 0.97 }}
													transition={{ duration: 0.28 }}
													className="grid grid-cols-1 items-center gap-7 md:grid-cols-12"
												>
													{/* Dual-Layer Hardware + Verified European Field Site Visual Card */}
													<div className="md:col-span-6 space-y-3">
														<div className="relative flex min-h-[250px] items-center justify-center overflow-hidden rounded-3xl border border-stone-900/8 bg-[#f8f7f3] p-6">
															<img
																src={lpAsset(chosenMatch.system.productImg)}
																alt={`${chosenMatch.system.brand} ${chosenMatch.system.model}`}
																className="max-h-[220px] w-auto object-contain"
															/>
															<span className="absolute top-3.5 left-3.5 rounded-full bg-white/90 px-3 py-1 font-mono-tech text-[10.5px] font-bold text-stone-700 shadow-xs">
																{chosenMatch.system.cooling[lang]}
															</span>
														</div>

														{/* Real European Site Reference Strip */}
														<div className="flex items-center gap-3 rounded-2xl border border-stone-900/8 bg-[#f8f7f3] p-2.5">
															<img
																src={lpAsset(chosenMatch.system.photo)}
																alt={chosenMatch.system.siteCaption[lang]}
																className="h-14 w-20 shrink-0 rounded-xl object-cover"
															/>
															<div className="min-w-0">
																<span className="block font-mono-tech text-[10px] font-bold uppercase tracking-wider text-emerald-800">
																	EU FIELD REFERENCE
																</span>
																<span className="mt-0.5 line-clamp-2 block text-xs font-semibold leading-snug text-stone-700">
																	{chosenMatch.system.siteCaption[lang]}
																</span>
															</div>
														</div>
													</div>

													{/* Right Hardware Architecture Summary */}
													<div className="md:col-span-6 space-y-4">
														<div>
															<div className="flex flex-wrap items-center gap-2">
																<span className="rounded-full bg-emerald-800/10 px-3.5 py-1.5 font-mono-tech text-xs font-bold text-emerald-900">
																	{chosenMatch.units}&times;{" "}
																	{chosenMatch.system.brand}
																</span>
																<span className="rounded-full bg-[#f4f3ee] px-3 py-1 font-mono-tech text-[10.5px] font-bold text-stone-700">
																	{isDe
																		? "LINKER VORAB-CHECK"
																		: "LINKER PRE-CHECK"}
																</span>
															</div>
															<h3 className="mt-3 font-serif-editorial text-3xl font-normal tracking-tight">
																{chosenMatch.system.model}
															</h3>
															<p className="mt-2.5 text-sm leading-relaxed text-stone-600">
																{chosenMatch.system.highlight[lang]}
															</p>
														</div>

														<div className="rounded-2xl border border-emerald-900/15 bg-emerald-50/75 p-4 text-xs leading-relaxed text-emerald-950">
															<div className="flex items-center gap-1.5 font-bold text-emerald-800">
																<ShieldCheck className="h-4 w-4" />
																<span>{result.verdict.codeBadge}</span>
															</div>
															<div className="mt-1.5">
																{result.verdict.routeTitle}
															</div>
															<div className="mt-1 text-[11px] text-emerald-900/80">
																{chosenMatch.system.certSummary}
															</div>
														</div>
													</div>
												</motion.div>
											)}

											{activeView === "schematic" && chosenMatch && (
												<motion.div
													key="view-schematic"
													initial={{ opacity: 0, y: 8 }}
													animate={{ opacity: 1, y: 0 }}
													exit={{ opacity: 0, y: -8 }}
													transition={{ duration: 0.22 }}
												>
													<AnimatedFlowSchematic
														goal={inputs.goal}
														requireSts={inputs.requireSts}
														primaryMatch={chosenMatch}
														verdictBadge={result.verdict.codeBadge}
														lang={lang}
														dark={dark}
														padTitle={t.architect.padBlueprintTitle}
														sldTitle={t.architect.sldTitle}
													/>
												</motion.div>
											)}

											{activeView === "rlm" && (
												<motion.div
													key="view-rlm"
													initial={{ opacity: 0, y: 8 }}
													animate={{ opacity: 1, y: 0 }}
													exit={{ opacity: 0, y: -8 }}
													transition={{ duration: 0.22 }}
													className={`rounded-3xl border p-5 ${
														dark
															? "border-white/10 bg-black/35"
															: "border-stone-900/10 bg-stone-50"
													}`}
												>
													<div className="mb-3 flex flex-wrap items-center justify-between gap-2 text-xs">
														<span className="font-semibold">
															{result.verdict.stromNev2500hNote}
														</span>
														<div className="flex items-center gap-4 text-[11px]">
															<span className="inline-flex items-center gap-1.5">
																<i className="inline-block h-2 w-2 rounded-full bg-amber-500" />
																{t.architect.rlmLegendRaw}
															</span>
															<span className="inline-flex items-center gap-1.5">
																<i className="inline-block h-2 w-2 rounded-full bg-emerald-400" />
																{t.architect.rlmLegendNet}
															</span>
															<span className="inline-flex items-center gap-1.5">
																<i className="inline-block h-0.5 w-3 bg-rose-400" />
																{t.architect.rlmLegendLimit} (
																{fmt(result.limitKw)} kW)
															</span>
														</div>
													</div>

													<svg
														viewBox={`0 0 ${chartGeom.W} ${chartGeom.H}`}
														className="w-full h-auto cursor-crosshair select-none"
														onMouseMove={(e) => {
															const r = e.currentTarget.getBoundingClientRect();
															if (!r.width) return;
															const relX =
																((e.clientX - r.left) / r.width) * chartGeom.W;
															const idx = Math.round(
																((relX - chartGeom.padL) /
																	(chartGeom.W -
																		chartGeom.padL -
																		chartGeom.padR)) *
																	95,
															);
															setHoverSlot(Math.min(95, Math.max(0, idx)));
														}}
													>
														{[0.25, 0.5, 0.75, 1].map((fr) => {
															const kw = Math.round(chartGeom.maxY * fr);
															const y = chartGeom.yAt(kw);
															return (
																<g key={fr}>
																	<line
																		x1={chartGeom.padL}
																		x2={chartGeom.W - chartGeom.padR}
																		y1={y}
																		y2={y}
																		stroke={
																			dark
																				? "rgba(255,255,255,0.08)"
																				: "rgba(0,0,0,0.07)"
																		}
																	/>
																	<text
																		x={chartGeom.padL - 7}
																		y={y + 3}
																		textAnchor="end"
																		fontSize="10"
																		fill={dark ? "#94a3b8" : "#64748b"}
																	>
																		{kw}
																	</text>
																</g>
															);
														})}
														<path
															d={chartGeom.areaD}
															fill="rgba(52, 211, 153, 0.24)"
														/>
														<line
															x1={chartGeom.padL}
															x2={chartGeom.W - chartGeom.padR}
															y1={chartGeom.yAt(result.limitKw)}
															y2={chartGeom.yAt(result.limitKw)}
															stroke="#fb7185"
															strokeWidth="1.5"
															strokeDasharray="5 4"
														/>
														<polyline
															fill="none"
															stroke="#f59e0b"
															strokeWidth="1.8"
															strokeDasharray="3 2"
															points={chartGeom.rawPts}
														/>
														<polyline
															fill="none"
															stroke="#10b981"
															strokeWidth="2.5"
															points={chartGeom.netPts}
														/>
														<line
															x1={chartGeom.xAt(hoverPt.slot)}
															x2={chartGeom.xAt(hoverPt.slot)}
															y1={chartGeom.padT}
															y2={chartGeom.H - chartGeom.padB}
															stroke={
																dark
																	? "rgba(255,255,255,0.3)"
																	: "rgba(0,0,0,0.22)"
															}
														/>
														<circle
															cx={chartGeom.xAt(hoverPt.slot)}
															cy={chartGeom.yAt(hoverPt.rawKw)}
															r="4"
															fill="#f59e0b"
														/>
														<circle
															cx={chartGeom.xAt(hoverPt.slot)}
															cy={chartGeom.yAt(hoverPt.netKw)}
															r="4.5"
															fill="#10b981"
														/>
														{["00:00", "06:00", "12:00", "18:00", "23:45"].map(
															(lbl, li) => (
																<text
																	key={lbl}
																	x={chartGeom.xAt(Math.round((li / 4) * 95))}
																	y={chartGeom.H - 7}
																	textAnchor={
																		li === 0
																			? "start"
																			: li === 4
																				? "end"
																				: "middle"
																	}
																	fontSize="10"
																	fill={dark ? "#94a3b8" : "#64748b"}
																>
																	{lbl}
																</text>
															),
														)}
													</svg>

													<div
														className={`mt-2 flex flex-wrap items-center justify-between gap-2 rounded-xl px-3.5 py-2 font-mono-tech text-xs ${
															dark
																? "bg-white/6 text-slate-200"
																: "bg-white text-stone-800"
														}`}
													>
														<span>
															<strong>{hoverPt.time}</strong> —{" "}
															{fmt(hoverPt.rawKw)} kW
														</span>
														<span className="text-emerald-500 font-bold">
															BESS{" "}
															{hoverPt.bessKw > 0
																? `+${hoverPt.bessKw}`
																: hoverPt.bessKw}{" "}
															kW
														</span>
														<span>
															Net: <strong>{fmt(hoverPt.netKw)} kW</strong>
														</span>
													</div>
												</motion.div>
											)}
										</AnimatePresence>
									</div>

									{chosenMatch && (
										<div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
											<div
												className={`rounded-2xl border p-4 ${
													dark
														? "border-emerald-400/35 bg-emerald-500/12"
														: "border-emerald-900/15 bg-[#0b1d16] text-white"
												}`}
											>
												<span className="block text-[10.5px] font-bold uppercase tracking-wider opacity-75">
													{t.architect.kpiSizing}
												</span>
												<strong className="mt-1 flex flex-wrap gap-x-1 font-mono-tech text-lg font-bold text-emerald-300">
													<span className="whitespace-nowrap">
														{fmt(chosenMatch.totalKw)} kW /
													</span>
													<span className="whitespace-nowrap">
														{fmt(chosenMatch.totalNetKwh)} kWh
													</span>
												</strong>
											</div>

											<div
												className={`rounded-2xl border p-4 ${
													dark
														? "border-white/10 bg-white/[0.04]"
														: "border-stone-200 bg-stone-50"
												}`}
											>
												<span className="block text-[10.5px] font-bold uppercase tracking-wider opacity-65">
													{t.architect.kpiRule}
												</span>
												<strong className="mt-1 block font-mono-tech text-sm font-bold text-emerald-500 whitespace-nowrap">
													{result.verdict.codeBadge}
												</strong>
												<span className="text-[11px] opacity-70">
													Trafo {result.trafoBeforePct}% &rarr;{" "}
													{result.trafoAfterPct}%
												</span>
											</div>

											<div
												className={`rounded-2xl border p-4 ${
													dark
														? "border-white/10 bg-white/[0.04]"
														: "border-stone-200 bg-stone-50"
												}`}
											>
												<span className="block text-[10.5px] font-bold uppercase tracking-wider opacity-65">
													{t.architect.kpiPad}
												</span>
												<strong className="mt-1 block font-mono-tech text-sm font-bold whitespace-nowrap">
													{chosenMatch.units}&times; / {chosenMatch.totalAreaM2}{" "}
													m&sup2; / {chosenMatch.totalWeightTons} t
												</strong>
											</div>
										</div>
									)}
								</div>

								{/* RIGHT 5 COLS: Seoul-Explorer (Pin 3) Photographic Hardware Selector + Direct Inquiry Action */}
								<div
									className={`lg:col-span-5 flex flex-col justify-between rounded-[36px] border p-7 md:p-9 ${
										dark
											? "border-white/12 bg-white/[0.03] backdrop-blur-2xl"
											: "border-stone-900/10 bg-white shadow-[0_28px_70px_rgba(11,25,19,0.06)]"
									}`}
								>
									<div>
										<div className="mb-5 flex items-center justify-between">
											<h3 className="text-base font-bold tracking-tight">
												{t.architect.listHeading} ({result.matched.length})
											</h3>
										</div>

										{!chosenMatch && (
											<p
												role="status"
												className="mb-4 rounded-xl bg-amber-50 p-4 text-sm text-amber-950"
											>
												{noMatch}
											</p>
										)}
										<div className="space-y-3">
											{result.matched.slice(0, 4).map((opt) => {
												const isSelected =
													chosenMatch?.system.id === opt.system.id;
												return (
													<button
														key={opt.system.id}
														type="button"
														onClick={() => setSelectedSystemId(opt.system.id)}
														className={`flex w-full items-center gap-4 rounded-2xl border p-3.5 text-left transition cursor-pointer ${
															isSelected
																? dark
																	? "border-emerald-400 bg-emerald-500/15 shadow-[0_12px_32px_rgba(52,211,153,0.14)]"
																	: "border-emerald-800 bg-emerald-50/70 ring-2 ring-emerald-800/15"
																: dark
																	? "border-white/10 bg-white/[0.03] hover:border-white/25"
																	: "border-stone-200 bg-stone-50/70 hover:border-stone-400"
														}`}
													>
														<div className="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-white p-1.5 shadow-sm">
															<img
																src={lpAsset(opt.system.productImg)}
																alt={opt.system.model}
																className="h-full w-full object-contain"
															/>
														</div>

														<div className="min-w-0 flex-1">
															<div className="flex items-center justify-between gap-2">
																<span className="font-mono-tech text-xs font-bold text-emerald-500">
																	{opt.units}&times; {opt.system.brand}
																</span>
																<span
																	className={`rounded-full px-2 py-0.5 font-mono-tech text-[10px] font-semibold ${
																		dark
																			? "bg-white/10 text-slate-200"
																			: "bg-white text-stone-700"
																	}`}
																>
																	{opt.system.noiseLabel}
																</span>
															</div>
															<div className="truncate text-sm font-bold mt-0.5">
																{opt.system.model}
															</div>
															<div className="mt-1 font-mono-tech text-xs opacity-75">
																{fmt(opt.totalKw)} kW / {fmt(opt.totalNetKwh)}{" "}
																kWh — {opt.totalAreaM2} m&sup2;
															</div>
														</div>
													</button>
												);
											})}
										</div>

										{/* Excluded Models Disclosure */}
										{result.disqualified.length > 0 && (
											<div className="mt-4">
												<button
													type="button"
													onClick={() => setShowFilteredOut((v) => !v)}
													className={`inline-flex items-center gap-1.5 text-xs font-semibold cursor-pointer ${
														dark
															? "text-slate-400 hover:text-white"
															: "text-stone-500 hover:text-stone-900"
													}`}
												>
													<Filter className="h-3.5 w-3.5" />
													{t.architect.filteredOutPrefix} (
													{result.disqualified.length})
													<ChevronDown
														className={`h-3.5 w-3.5 transition ${showFilteredOut ? "rotate-180" : ""}`}
													/>
												</button>

												{showFilteredOut && (
													<div
														className={`mt-2.5 space-y-1.5 rounded-2xl border p-3.5 text-xs ${
															dark
																? "border-white/10 bg-black/40 text-slate-400"
																: "border-stone-200 bg-stone-50 text-stone-600"
														}`}
													>
														{result.disqualified.map((dq) => (
															<div key={dq.system.id}>
																<strong
																	className={
																		dark ? "text-slate-200" : "text-stone-800"
																	}
																>
																	{dq.system.brand}:
																</strong>{" "}
																{dq.reason}
															</div>
														))}
													</div>
												)}
											</div>
										)}
									</div>

									{/* Spacious Conversion Action Bar */}
									<div className="mt-7 space-y-2.5 border-t border-current/10 pt-6">
										<button
											type="button"
											onClick={onSendBlueprint}
											className={`flex w-full items-center justify-center gap-2 rounded-full py-4 text-sm font-bold transition cursor-pointer ${
												dark
													? "bg-emerald-400 text-slate-950 hover:bg-emerald-300 shadow-[0_12px_34px_rgba(52,211,153,0.3)]"
													: "bg-[#0b1d16] text-white hover:bg-emerald-900 shadow-[0_12px_30px_rgba(11,29,22,0.18)]"
											}`}
										>
											{chosenMatch ? (
												<>
													{t.architect.sendBlueprintBtn} ({chosenMatch.units}
													&times; {chosenMatch.system.brand})
												</>
											) : isDe ? (
												"Eckdaten zur Prüfung übernehmen"
											) : (
												"Attach requirements for review"
											)}
											<ArrowRight className="h-4 w-4" />
										</button>

										<button
											type="button"
											onClick={() => window.print()}
											className={`flex w-full items-center justify-center gap-1.5 rounded-full border py-3 text-xs font-bold transition cursor-pointer ${
												dark
													? "border-white/15 bg-white/5 text-slate-200 hover:bg-white/10"
													: "border-stone-300 bg-stone-50 text-stone-800 hover:bg-stone-100"
											}`}
										>
											<Printer className="h-3.5 w-3.5" />
											{t.architect.printSheetBtn}
										</button>
									</div>
								</div>
							</div>
						</div>
					</motion.div>
				)}
			</AnimatePresence>
		</div>
	);
};
