import { useRef, useState } from "react";
import { Check, FileSpreadsheet, Upload } from "lucide-react";
import type { Lang, CountryCode } from "../data/systems";
import {
	parseRlmCsvText,
	SAMPLE_RLM_PROFILES,
	type ArchitectInputs,
	type ArchitectResult,
} from "../data/rlmEngine";
import type { SiteCopy } from "../data/copy";

interface ProfileInputs {
	t: SiteCopy;
	lang: Lang;
	inputs: ArchitectInputs;
	result: Pick<ArchitectResult, "sourcePeakKw" | "profileSummary">;
	setInputs: React.Dispatch<React.SetStateAction<ArchitectInputs>>;
	fmt: (value: number) => string;
}

// The upload survives collapse. Selecting another file or a preset supersedes
// the pending read before any values are handed to the estimator.
export function useLoadProfile(
	setInputs: ProfileInputs["setInputs"],
	showProfile: () => void,
) {
	const pendingRead = useRef<FileReader | null>(null);

	function loadSamplePreset(key: string) {
		const pr = SAMPLE_RLM_PROFILES[key];
		if (!pr) return;
		const maxKw = Math.max(...pr.series96);
		pendingRead.current?.abort();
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
			showProfile();
		};
		reader.readAsText(file);
	}

	return { loadSamplePreset, handleCsvFile };
}

export function SiteInputs({
	t,
	lang,
	inputs,
	result,
	setInputs,
	fmt,
	profile,
}: ProfileInputs & { profile: ReturnType<typeof useLoadProfile> }) {
	const { handleCsvFile, loadSamplePreset } = profile;
	const isDe = lang === "de";
	const [isDragging, setIsDragging] = useState(false);
	const activePreset = Object.entries(SAMPLE_RLM_PROFILES).find(
		([, pr]) =>
			inputs.customSeries === pr.series96 &&
			inputs.peakKw === result.sourcePeakKw &&
			inputs.goal === pr.goal &&
			inputs.country === pr.country &&
			inputs.trafoKva === pr.trafoKva &&
			inputs.existingPvKwp === pr.existingPvKwp &&
			inputs.requireSts === pr.requireSts,
	)?.[0];
	const fileInputRef = useRef<HTMLInputElement | null>(null);
	const sourcePeak = result.sourcePeakKw;

	return (
		<div className="mb-7 rounded-[26px] bg-white p-5 sm:p-7 shadow-[0_18px_45px_rgba(11,25,19,0.04)]">
			<div className="grid grid-cols-2 gap-2.5 lg:grid-cols-4">
				{t.architect.goals.map((g) => {
					const active = inputs.goal === g.id;
					return (
						<button
							key={g.id}
							aria-pressed={active}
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
							<strong className="mt-0.5 block [overflow-wrap:anywhere] text-sm font-bold">
								{g.label}
							</strong>
						</button>
					);
				})}
			</div>

			<div className="mt-3 grid grid-cols-1 gap-2.5 lg:grid-cols-12">
				<div className="grid grid-cols-5 gap-1.5 lg:col-span-5">
					{(["DE", "NL", "AT", "BE", "EU"] as CountryCode[]).map((cc) => (
						<button
							key={cc}
							aria-pressed={cc === inputs.country}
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
					))}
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
							disabled={flt.key === "requireSts" && inputs.goal === "ups"}
							aria-pressed={flt.active}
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
							{flt.active && <Check className="h-3.5 w-3.5 shrink-0" />}
							<span className="truncate">{flt.label}</span>
						</button>
					))}
				</div>
			</div>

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
						step={5}
						aria-label={t.architect.trafoLabel}
						value={inputs.trafoKva}
						onChange={(e) => {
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
							setInputs((p) => ({
								...p,
								peakKw: Number(e.target.value) || Math.min(1, p.peakKw),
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
						step={10}
						aria-label={t.architect.pvLabel}
						value={inputs.existingPvKwp}
						onChange={(e) => {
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
					{isDe ? "Lastgang wird gelesen …" : "Reading the load profile…"}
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
			<div className="mt-4 grid grid-cols-2 gap-2 lg:grid-cols-4">
				{Object.entries(SAMPLE_RLM_PROFILES).map(([key, pr]) => (
					<button
						key={key}
						aria-pressed={activePreset === key}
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
	);
}
