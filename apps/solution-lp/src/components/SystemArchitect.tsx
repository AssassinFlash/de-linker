import { BrandMark } from "./BrandMark";
import { lpAsset } from "../landing";
import { useMemo, useState } from "react";
import { AnimatePresence, motion } from "framer-motion";
import { ChevronDown, ShieldCheck, Table2 } from "lucide-react";
import type { SiteCopy } from "../data/copy";
import type { Lang } from "../data/systems";
import type {
	ArchitectInputs,
	ArchitectResult,
	MatchedOption,
} from "../data/rlmEngine";
import { AnimatedFlowSchematic } from "./AnimatedFlowSchematic";
import { LoadProfileChart } from "./LoadProfileChart";
import { SiteInputs, useLoadProfile } from "./SiteInputs";
import { SystemOptions } from "./SystemOptions";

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

	const profile = useLoadProfile(setInputs, () => setActiveView("rlm"));
	const fmt = useMemo(
		() =>
			new Intl.NumberFormat(isDe ? "de-DE" : "en-US", {
				maximumFractionDigits: 6,
			}).format,
		[isDe],
	);
	const noMatch = isDe
		? "Keine Anlage erfüllt alle Anforderungen. Lassen Sie die Eckdaten von unserem Team prüfen."
		: "No system meets all your requirements. Ask our team to review your project.";

	return (
		<div id="vorabcheck" className="mt-14 border-t border-stone-900/10 pt-14">
			<div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
				<div>
					<div className="inline-flex items-center gap-2 rounded-full bg-[#f4f3ee] px-3 py-1">
						<BrandMark className="h-3.5 w-auto" />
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
					aria-expanded={utilityExpanded}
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
							<SiteInputs
								t={t}
								lang={lang}
								inputs={inputs}
								setInputs={setInputs}
								profile={profile}
								result={result}
								fmt={fmt}
							/>
							<div
								className={
									inputs.csvStatus
										? "hidden"
										: "grid grid-cols-1 gap-8 lg:grid-cols-12"
								}
							>
								<div
									className={`lg:col-span-7 flex min-w-0 flex-col justify-between overflow-hidden rounded-[36px] border p-4 sm:p-7 md:p-9 ${
										dark
											? "border-white/12 bg-gradient-to-br from-[#0c1a14] to-[#070f0b] shadow-2xl"
											: "border-stone-900/10 bg-white shadow-[0_28px_70px_rgba(11,25,19,0.06)]"
									}`}
								>
									<div className="flex flex-wrap items-center justify-between gap-3">
										<div
											className={`grid w-full grid-cols-1 rounded-2xl p-1 sm:inline-flex sm:w-auto sm:flex-wrap sm:rounded-full ${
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
														aria-pressed={active}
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
																<span className="mt-0.5 block [overflow-wrap:anywhere] text-xs font-semibold leading-snug text-stone-700">
																	{chosenMatch.system.siteCaption[lang]}
																</span>
															</div>
														</div>
													</div>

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
													<LoadProfileChart
														t={t}
														dark={dark}
														result={result}
														fmt={fmt}
													/>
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

								<SystemOptions
									t={t}
									isDe={isDe}
									dark={dark}
									noMatch={noMatch}
									fmt={fmt}
									result={result}
									chosenMatch={chosenMatch}
									setSelectedSystemId={setSelectedSystemId}
									onSendBlueprint={onSendBlueprint}
								/>
							</div>
						</div>
					</motion.div>
				)}
			</AnimatePresence>
		</div>
	);
};
