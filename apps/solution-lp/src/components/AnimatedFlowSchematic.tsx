import React from "react";
import { AnimatePresence, motion } from "framer-motion";
import { GoalId, Lang } from "../data/systems";
import { MatchedOption } from "../data/rlmEngine";

interface Props {
	goal: GoalId;
	requireSts: boolean;
	primaryMatch: MatchedOption;
	verdictBadge: string;
	lang: Lang;
	dark: boolean;
	padTitle: string;
	sldTitle: string;
}

export const AnimatedFlowSchematic: React.FC<Props> = ({
	goal,
	requireSts,
	primaryMatch,
	verdictBadge,
	lang,
	dark,
	padTitle,
	sldTitle,
}) => {
	const isDe = lang === "de";
	const stsActive = requireSts || goal === "ups";
	const pvActive = goal === "pv14a" || primaryMatch.system.coupling === "dc";

	const units = primaryMatch.units;
	const isMv = primaryMatch.system.tier === "mv";

	const boxFill = dark ? "#0d1713" : "#ffffff";
	const boxStroke = dark ? "rgba(255,255,255,0.16)" : "rgba(11,29,22,0.18)";
	const textMain = dark ? "#ecfdf5" : "#0b1d16";
	const textSub = dark ? "#94a3b8" : "#52665c";

	return (
		<div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
			{/* Left 7 cols: Live Animated Power-Flow Single-Line Diagram */}
			<div
				className={`lg:col-span-7 rounded-2xl border p-4 ${
					dark
						? "border-white/10 bg-black/30"
						: "border-emerald-950/10 bg-stone-50/90"
				}`}
			>
				<div className="mb-2 flex items-center justify-between gap-2">
					<span
						className={`text-xs font-semibold uppercase tracking-wider ${dark ? "text-emerald-300/80" : "text-emerald-800"}`}
					>
						{sldTitle}
					</span>
					<span
						className={`rounded-md px-2 py-0.5 font-mono-tech text-[11px] font-semibold ${
							dark
								? "bg-emerald-400/15 text-emerald-300"
								: "bg-emerald-900/10 text-emerald-900"
						}`}
					>
						{verdictBadge}
					</span>
				</div>

				<svg
					viewBox="0 0 500 245"
					className="w-full h-auto select-none"
					aria-label={sldTitle}
				>
					{/* AC Busbar (Grid -> PCC -> Load) */}
					<line
						x1="98"
						y1="54"
						x2="388"
						y2="54"
						stroke="#ef4444"
						strokeWidth="2.4"
						strokeOpacity="0.45"
					/>
					{/* Animated AC grid power pulses */}
					<motion.circle
						r="3.8"
						fill="#f87171"
						animate={{ cx: [102, 385], cy: [54, 54], opacity: [0, 1, 1, 0] }}
						transition={{ duration: 2.2, repeat: Infinity, ease: "linear" }}
					/>

					{/* Vertical Tap from Main Bus to PCS / STS */}
					<line
						x1="250"
						y1="54"
						x2="250"
						y2="162"
						stroke="#10b981"
						strokeWidth="2.5"
						strokeOpacity="0.55"
					/>
					{/* Animated BESS discharge / buffer pulse */}
					<motion.circle
						r="4.2"
						fill="#34d399"
						animate={
							goal === "pv14a"
								? { cx: [250, 250], cy: [95, 162], opacity: [0, 1, 1, 0] }
								: {
										cx: [250, 250, 385],
										cy: [162, 54, 54],
										opacity: [0, 1, 1, 0],
									}
						}
						transition={{ duration: 1.7, repeat: Infinity, ease: "easeInOut" }}
					/>

					{/* DC Bus between HV Battery & PCS */}
					<line
						x1="128"
						y1="185"
						x2="200"
						y2="185"
						stroke="#3b82f6"
						strokeWidth="2.6"
					/>
					<motion.circle
						r="3.8"
						fill="#60a5fa"
						animate={
							goal === "pv14a"
								? { cx: [198, 130], cy: [185, 185], opacity: [0, 1, 0] }
								: { cx: [130, 198], cy: [185, 185], opacity: [0, 1, 0] }
						}
						transition={{ duration: 1.3, repeat: Infinity, ease: "linear" }}
					/>

					{/* RS485 Closed-Loop CT Control Line (< 100 ms) */}
					<path
						d="M 164 66 L 164 122 L 210 122"
						fill="none"
						stroke="#34d399"
						strokeWidth="1.6"
						strokeDasharray="4 4"
					/>

					{/* Optional PV Array feeding Zone 2 directly */}
					{pvActive && (
						<>
							<path
								d="M 392 185 L 300 185"
								fill="none"
								stroke="#f59e0b"
								strokeWidth="2.3"
							/>
							<motion.circle
								r="3.8"
								fill="#fbbf24"
								animate={{ cx: [390, 302], cy: [185, 185], opacity: [0, 1, 0] }}
								transition={{ duration: 1.4, repeat: Infinity, ease: "linear" }}
							/>
						</>
					)}

					{/* Node 1: Grid & Transformer */}
					<rect
						x="14"
						y="30"
						width="90"
						height="48"
						rx="9"
						fill={boxFill}
						stroke={boxStroke}
						strokeWidth="1.3"
					/>
					<text
						x="59"
						y="50"
						textAnchor="middle"
						fill={textMain}
						fontSize="10.5"
						fontWeight="700"
					>
						{isMv ? "10/20 kV MS" : isDe ? "Netz & Trafo" : "Grid & Trafo"}
					</text>
					<text x="59" y="65" textAnchor="middle" fill={textSub} fontSize="9">
						{isDe ? "Zone 1: MSB / iMSys" : "Zone 1: Utility PCC"}
					</text>

					{/* CT Sensor Ring */}
					<circle
						cx="164"
						cy="54"
						r="12"
						fill={boxFill}
						stroke="#10b981"
						strokeWidth="1.8"
					/>
					<text
						x="164"
						y="57.5"
						textAnchor="middle"
						fill="#10b981"
						fontSize="8.5"
						fontWeight="700"
					>
						CT
					</text>

					{/* Closed-Loop EMS Badge */}
					<rect
						x="206"
						y="106"
						width="90"
						height="32"
						rx="7"
						fill={dark ? "#07281c" : "#e6f7ef"}
						stroke="#10b981"
						strokeWidth="1.2"
					/>
					<text
						x="251"
						y="120"
						textAnchor="middle"
						fill={dark ? "#6ee7b7" : "#065f46"}
						fontSize="9.5"
						fontWeight="700"
					>
						{stsActive ? "4-Pol STS < 20 ms" : "RS485 EMS"}
					</text>
					<text
						x="251"
						y="131"
						textAnchor="middle"
						fill={dark ? "#a7f3d0" : "#047857"}
						fontSize="8"
					>
						{stsActive
							? isDe
								? "Allpolige Insel"
								: "Island Transfer"
							: "< 100 ms Loop"}
					</text>

					{/* Node 2: Industrial / EV Load */}
					<rect
						x="386"
						y="30"
						width="100"
						height="48"
						rx="9"
						fill={boxFill}
						stroke={boxStroke}
						strokeWidth="1.3"
					/>
					<text
						x="436"
						y="50"
						textAnchor="middle"
						fill={textMain}
						fontSize="10.5"
						fontWeight="700"
					>
						{goal === "ev"
							? isDe
								? "DC-Ladepark"
								: "HPC Chargers"
							: stsActive
								? isDe
									? "USV-Teilschiene"
									: "Critical Bus"
								: isDe
									? "Werk & Last"
									: "Site Loads"}
					</text>
					<text
						x="436"
						y="65"
						textAnchor="middle"
						fill="#10b981"
						fontSize="8.8"
						fontWeight="600"
					>
						{isDe ? "Spitze gekappt" : "Peak Shaved"}
					</text>

					{/* Node 3: HV LiFePO4 Rack */}
					<rect
						x="14"
						y="158"
						width="114"
						height="54"
						rx="9"
						fill={boxFill}
						stroke="#3b82f6"
						strokeWidth="1.4"
					/>
					<text
						x="71"
						y="179"
						textAnchor="middle"
						fill={textMain}
						fontSize="10.5"
						fontWeight="700"
					>
						{primaryMatch.units}&times; HV LiFePO4
					</text>
					<text
						x="71"
						y="194"
						textAnchor="middle"
						fill="#60a5fa"
						fontSize="9.5"
						fontWeight="600"
					>
						{primaryMatch.totalNetKwh} kWh Net AC
					</text>

					{/* Node 4: ZEREZ-Verified C&I PCS */}
					<rect
						x="200"
						y="158"
						width="102"
						height="54"
						rx="9"
						fill="#0b291e"
						stroke="#34d399"
						strokeWidth="1.6"
					/>
					<text
						x="251"
						y="179"
						textAnchor="middle"
						fill="#ffffff"
						fontSize="10.5"
						fontWeight="700"
					>
						{primaryMatch.system.brand} PCS
					</text>
					<text
						x="251"
						y="194"
						textAnchor="middle"
						fill="#6ee7b7"
						fontSize="8.8"
						fontWeight="600"
					>
						{primaryMatch.totalKw} kW / ZEREZ OK
					</text>

					{/* Optional Node 5: Unthrottled Commercial PV */}
					{pvActive && (
						<>
							<rect
								x="386"
								y="158"
								width="100"
								height="54"
								rx="9"
								fill={boxFill}
								stroke="#f59e0b"
								strokeWidth="1.3"
							/>
							<text
								x="436"
								y="179"
								textAnchor="middle"
								fill={textMain}
								fontSize="10.5"
								fontWeight="700"
							>
								{isDe ? "Gewerbe-PV" : "Commercial PV"}
							</text>
							<text
								x="436"
								y="194"
								textAnchor="middle"
								fill="#fbbf24"
								fontSize="8.8"
								fontWeight="600"
							>
								{isDe ? "100 % ungedrosselt" : "100% Unthrottled"}
							</text>
						</>
					)}
				</svg>
			</div>

			{/* Right 5 cols: Scaled Physical Concrete Pad & Unit Array Visualizer */}
			<div
				className={`lg:col-span-5 flex flex-col justify-between rounded-2xl border p-4 ${
					dark
						? "border-white/10 bg-black/30"
						: "border-emerald-950/10 bg-stone-50/90"
				}`}
			>
				<div className="flex items-center justify-between">
					<span
						className={`text-xs font-semibold uppercase tracking-wider ${dark ? "text-emerald-300/80" : "text-emerald-800"}`}
					>
						{padTitle}
					</span>
					<span
						className={`font-mono-tech text-xs font-bold ${dark ? "text-white" : "text-emerald-950"}`}
					>
						{primaryMatch.totalAreaM2} m&sup2; / {primaryMatch.totalWeightTons}{" "}
						t
					</span>
				</div>

				{/* Visual Concrete Plinth Grid with Spring-Animated Hardware Blocks */}
				<div
					className={`my-3 flex min-h-[146px] flex-col items-center justify-center rounded-xl border border-dashed p-3 ${
						dark
							? "border-emerald-400/25 bg-emerald-950/25"
							: "border-emerald-900/20 bg-white"
					}`}
				>
					<div className="flex flex-wrap items-center justify-center gap-2.5">
						<AnimatePresence mode="popLayout">
							{Array.from({ length: units }).map((_, idx) => (
								<motion.div
									key={`${primaryMatch.system.id}-${idx}`}
									layout
									initial={{ opacity: 0, scale: 0.7 }}
									animate={{ opacity: 1, scale: 1 }}
									exit={{ opacity: 0, scale: 0.6 }}
									transition={{ type: "spring", stiffness: 380, damping: 26 }}
									className={`relative flex flex-col items-center justify-center rounded-lg border shadow-sm ${
										isMv ? "h-16 w-36" : "h-16 w-12"
									} ${
										dark
											? "border-emerald-400/50 bg-gradient-to-b from-emerald-900/70 to-emerald-950 text-emerald-200"
											: "border-emerald-800/40 bg-gradient-to-b from-emerald-50 to-emerald-100/80 text-emerald-950"
									}`}
								>
									<span className="font-mono-tech text-[10px] font-bold">
										{isMv ? "20-FT ISO" : `CAB 0${idx + 1}`}
									</span>
									<span className="text-[9px] opacity-75">
										{Math.round(primaryMatch.system.unitNetKwh)} kWh
									</span>
								</motion.div>
							))}
						</AnimatePresence>
					</div>
					<div
						className={`mt-2.5 font-mono-tech text-[11px] ${dark ? "text-slate-400" : "text-stone-500"}`}
					>
						{units}&times; ({primaryMatch.system.padW.toFixed(2)} m &times;{" "}
						{primaryMatch.system.padD.toFixed(2)} m) + 15%{" "}
						{isDe ? "Wartungsabstand" : "clearance"}
					</div>
				</div>

				<div
					className={`text-xs leading-relaxed ${dark ? "text-slate-300" : "text-stone-600"}`}
				>
					<strong className={dark ? "text-white" : "text-stone-900"}>
						{primaryMatch.system.brand} {primaryMatch.system.model}:
					</strong>{" "}
					{primaryMatch.system.cooling[lang]} ({primaryMatch.system.noiseLabel})
				</div>
			</div>
		</div>
	);
};
