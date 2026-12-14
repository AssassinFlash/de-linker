import { AnimatePresence, motion } from "framer-motion";
import { lpAsset } from "../landing";

import { ArrowRight, Check, X } from "lucide-react";
import { useMemo } from "react";
import type { PortfolioFamily } from "../data/portfolio";
interface Props {
	isDe: boolean;
	activeSecId: string;
	scrollPct: number;
	toastMsg: string;
	shortlistedFamilies: PortfolioFamily[];
	fullModalOpen: boolean;
	onClearShortlist: () => void;
	onJumpToShortlistInquiry: () => void;
}
export function LandingToolbar({
	isDe,
	activeSecId,
	scrollPct,
	toastMsg,
	shortlistedFamilies,
	fullModalOpen,
	onClearShortlist,
	onJumpToShortlistInquiry,
}: Props) {
	const chapters = useMemo(
		() =>
			isDe
				? [
						{ id: "top", num: "00", label: "Start" },
						{ id: "linker-standard", num: "01", label: "Linker" },
						{ id: "einsatzfelder", num: "02", label: "Einsatz" },
						{ id: "systemportfolio", num: "03", label: "24 Linien" },
						{ id: "praxis", num: "04", label: "Nachweise" },
						{ id: "projektkontakt", num: "05", label: "Barleben" },
					]
				: [
						{ id: "top", num: "00", label: "Overview" },
						{ id: "linker-standard", num: "01", label: "Linker" },
						{ id: "einsatzfelder", num: "02", label: "Scenarios" },
						{ id: "systemportfolio", num: "03", label: "24 Lines" },
						{ id: "praxis", num: "04", label: "Proof" },
						{ id: "projektkontakt", num: "05", label: "Barleben" },
					],
		[isDe],
	);

	return (
		<>
			<div
				aria-hidden="true"
				className="pointer-events-none fixed top-0 right-0 left-0 z-50 h-[2.5px] bg-transparent"
			>
				<div
					className="h-full bg-emerald-500 transition-[width] duration-150 ease-out"
					style={{ width: `${scrollPct}%` }}
				/>
			</div>

			<nav
				aria-label={isDe ? "Seitenkapitel" : "Page chapters"}
				className="fixed top-[28%] right-2 z-30 hidden -translate-y-1/2 flex-col gap-1 rounded-full border border-stone-900/10 bg-white/92 p-1 shadow-[0_12px_32px_rgba(11,25,19,0.1)] backdrop-blur-xl xl:flex"
			>
				{chapters.map((ch) => {
					const active = activeSecId === ch.id;
					return (
						<a
							key={ch.id}
							href={`#${ch.id}`}
							title={`${ch.num} — ${ch.label}`}
							className={`group relative flex h-7 w-7 items-center justify-center rounded-full font-mono-tech text-[10px] font-bold transition ${
								active
									? "bg-[#0b1d16] text-emerald-300 shadow-xs"
									: "text-stone-500 hover:bg-stone-900/8 hover:text-[#0b1913]"
							}`}
						>
							<span>{ch.num}</span>
							<span className="pointer-events-none absolute right-9 whitespace-nowrap rounded-lg bg-[#0b1d16] px-2.5 py-1 font-sans text-[11px] font-bold text-white opacity-0 shadow-lg transition group-hover:opacity-100">
								{ch.label}
							</span>
						</a>
					);
				})}
			</nav>

			<AnimatePresence>
				{toastMsg && (
					<motion.div
						initial={{ opacity: 0, y: -18, scale: 0.96 }}
						animate={{ opacity: 1, y: 0, scale: 1 }}
						exit={{ opacity: 0, y: -14, scale: 0.96 }}
						role="status"
						className="fixed top-22 right-6 z-50 flex items-center gap-2 rounded-full bg-[#0b1d16] px-4 py-2.5 text-xs font-bold text-white shadow-[0_18px_45px_rgba(11,29,22,0.3)]"
					>
						<Check className="h-3.5 w-3.5 text-emerald-400" />
						<span>{toastMsg}</span>
					</motion.div>
				)}
			</AnimatePresence>

			<AnimatePresence>
				{shortlistedFamilies.length > 0 &&
					activeSecId !== "projektkontakt" &&
					!fullModalOpen && (
						<motion.div
							initial={{ opacity: 0, y: 24 }}
							animate={{ opacity: 1, y: 0 }}
							exit={{ opacity: 0, y: 24 }}
							className="fixed bottom-16 left-6 z-40 hidden max-w-md items-center gap-3 rounded-2xl border border-emerald-400/30 bg-[#0b1d16] p-3 text-white shadow-[0_24px_65px_rgba(6,21,15,0.38)] md:flex"
						>
							<div className="flex -space-x-2 pl-1">
								{shortlistedFamilies.slice(0, 3).map((fam) => (
									<div
										key={fam.id}
										className="flex h-9 w-9 items-center justify-center rounded-xl border border-stone-200 bg-white p-1"
									>
										<img
											src={lpAsset(fam.img)}
											alt={fam.models[0]}
											className="h-full w-full object-contain"
										/>
									</div>
								))}
							</div>
							<div className="min-w-0 flex-1">
								<span className="block font-mono-tech text-[10px] font-bold uppercase tracking-wider text-emerald-300">
									{shortlistedFamilies.length}{" "}
									{isDe ? "Systemlinien vorgemerkt" : "System Lines Selected"}
								</span>
								<span className="block truncate text-xs font-semibold text-white/90">
									{shortlistedFamilies
										.map((f) => f.chipLabel || f.models[0])
										.join(" + ")}
								</span>
							</div>
							<button
								type="button"
								onClick={onJumpToShortlistInquiry}
								className="inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-emerald-400 px-3.5 py-2 text-xs font-bold text-[#07150f] transition hover:bg-emerald-300 cursor-pointer"
							>
								<span>{isDe ? "Übernehmen" : "Attach"}</span>
								<ArrowRight className="h-3.5 w-3.5" />
							</button>
							<button
								type="button"
								onClick={onClearShortlist}
								aria-label={isDe ? "Auswahl leeren" : "Clear shortlist"}
								className="rounded-lg p-1 text-white/60 hover:bg-white/10 hover:text-white cursor-pointer"
							>
								<X className="h-3.5 w-3.5" />
							</button>
						</motion.div>
					)}
			</AnimatePresence>
		</>
	);
}
