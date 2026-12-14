import { useState } from "react";
import { AnimatePresence, motion } from "framer-motion";
import { X } from "lucide-react";
import { ENGINEERING_MATRICES } from "../data/portfolio";
import type { Lang } from "../data/systems";
import { LandingDialog } from "./LandingDialog";

interface Props {
	lang: Lang;
	open: boolean;
	close: () => void;
}

export function EngineeringMatrixDialog({ lang, open, close }: Props) {
	const isDe = lang === "de";
	const [matrixTab, setMatrixTab] = useState(0);
	const activeMatrix =
		ENGINEERING_MATRICES[matrixTab] || ENGINEERING_MATRICES[0];
	return (
		<AnimatePresence>
			{open && (
				<LandingDialog
					labelledBy="lk-matrix-title"
					close={close}
					className="items-center justify-center bg-stone-950/65 p-4 backdrop-blur-md"
				>
					<motion.div
						initial={{ scale: 0.96, opacity: 0 }}
						animate={{ scale: 1, opacity: 1 }}
						exit={{ scale: 0.96, opacity: 0 }}
						className="max-h-[calc(100dvh-2rem)] w-full max-w-6xl scroll-pt-24 overflow-y-auto overscroll-contain rounded-[24px] bg-white px-4 pb-5 text-[#0b1913] shadow-2xl sm:px-10 sm:pb-10"
					>
						<div className="sticky top-0 z-10 flex items-center justify-between gap-3 border-b border-stone-200 bg-white py-3">
							<span className="min-w-0 font-mono-tech text-[10px] [overflow-wrap:anywhere] sm:text-xs font-bold uppercase tracking-wider text-emerald-800">
								{isDe
									? "TECHNISCHE VERGLEICHSTABELLEN"
									: "ENGINEERING COMPARISON MATRICES"}
							</span>
							<button
								type="button"
								onClick={close}
								className="inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-xl bg-[#f5f4ef] px-2 py-2 sm:px-3 text-xs font-bold text-stone-800 hover:bg-stone-200 cursor-pointer"
							>
								<X className="h-3.5 w-3.5" />
								<span>{isDe ? "Schließen" : "Close"}</span>
							</button>
						</div>

						<h3
							id="lk-matrix-title"
							className="mt-5 font-serif-editorial text-2xl [overflow-wrap:anywhere] sm:text-3xl"
						>
							{activeMatrix.title[lang]}
						</h3>
						<div className="mt-6 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
							{ENGINEERING_MATRICES.map((m, idx) => (
								<button
									key={m.id}
									aria-pressed={matrixTab === idx}
									type="button"
									onClick={() => setMatrixTab(idx)}
									className={`min-h-11 rounded-2xl px-5 py-3 text-left text-xs font-bold transition cursor-pointer ${
										matrixTab === idx
											? "bg-[#0b1d16] text-white"
											: "bg-[#f5f4ef] text-stone-700 hover:bg-stone-200/70"
									}`}
								>
									{m.tabLabel[lang]}
								</button>
							))}
						</div>

						<div
							role="region"
							aria-labelledby="lk-matrix-title"
							className="mt-6 lg:overflow-x-auto lg:rounded-2xl lg:border lg:border-stone-200"
						>
							<table
								aria-labelledby="lk-matrix-title"
								className="w-full border-collapse text-left text-xs max-lg:[overflow-wrap:anywhere] max-lg:block"
							>
								<thead className="max-lg:sr-only">
									<tr className="border-b border-stone-200 bg-[#f6f5f0] font-mono-tech text-[11px] uppercase tracking-wider text-stone-700">
										{activeMatrix.columns[lang].map((col) => (
											<th
												scope="col"
												key={col}
												className="px-4 py-3.5 font-bold"
											>
												{col}
											</th>
										))}
									</tr>
								</thead>
								<tbody className="max-lg:grid max-lg:gap-5 lg:divide-y lg:divide-stone-200/80">
									{activeMatrix.rows[lang].map((row, rIdx) => (
										<tr
											key={rIdx}
											className="max-lg:grid max-lg:overflow-hidden max-lg:rounded-2xl max-lg:border max-lg:border-stone-200 sm:max-lg:grid-cols-2 lg:hover:bg-[#faf9f6]"
										>
											{row.map((cell, cIdx) => (
												<td
													key={cIdx}
													className={`px-4 py-3.5 leading-relaxed max-lg:block max-lg:text-[13px] ${
														cIdx === 0
															? "font-bold text-[#0b1913] max-lg:col-span-full max-lg:bg-[#f4f3ee]"
															: "text-stone-700"
													}`}
												>
													<span
														aria-hidden="true"
														className="mb-1 block text-xs font-semibold text-emerald-800 lg:hidden"
													>
														{activeMatrix.columns[lang][cIdx]}
													</span>
													{cell}
												</td>
											))}
										</tr>
									))}
								</tbody>
							</table>
						</div>

						<p className="mt-4 text-xs leading-relaxed text-stone-500">
							{activeMatrix.footnote[lang]}
						</p>
					</motion.div>
				</LandingDialog>
			)}
		</AnimatePresence>
	);
}
