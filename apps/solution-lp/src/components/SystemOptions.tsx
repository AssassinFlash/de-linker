import { useState } from "react";
import { ArrowRight, ChevronDown, Filter, Printer } from "lucide-react";
import { lpAsset } from "../landing";
import type { ArchitectResult, MatchedOption } from "../data/rlmEngine";
import type { SiteCopy } from "../data/copy";

interface OptionsProps {
	t: SiteCopy;
	dark: boolean;
	isDe: boolean;
	fmt: (value: number) => string;
	noMatch: string;
	result: Pick<ArchitectResult, "matched" | "disqualified">;
	chosenMatch: MatchedOption | null;
	setSelectedSystemId: (id: string) => void;
	onSendBlueprint: () => void;
}

export function SystemOptions({
	t,
	dark,
	isDe,
	fmt,
	noMatch,
	result,
	chosenMatch,
	setSelectedSystemId,
	onSendBlueprint,
}: OptionsProps) {
	const [showFilteredOut, setShowFilteredOut] = useState(false);
	return (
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
					{result.matched.map((opt) => {
						const isSelected = chosenMatch?.system.id === opt.system.id;
						return (
							<button
								key={opt.system.id}
								aria-pressed={isSelected}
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
									<div className="flex flex-wrap items-center justify-between gap-2">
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
									<div className="[overflow-wrap:anywhere] text-sm font-bold mt-0.5">
										{opt.system.model}
									</div>
									<div className="mt-1 font-mono-tech text-xs opacity-75">
										{fmt(opt.totalKw)} kW / {fmt(opt.totalNetKwh)} kWh —{" "}
										{opt.totalAreaM2} m&sup2;
									</div>
								</div>
							</button>
						);
					})}
				</div>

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
							{t.architect.filteredOutPrefix} ({result.disqualified.length})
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
											className={dark ? "text-slate-200" : "text-stone-800"}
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
	);
}
