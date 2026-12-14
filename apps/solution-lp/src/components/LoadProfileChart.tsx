import { type PointerEvent, useMemo, useState } from "react";
import type { ArchitectResult } from "../data/rlmEngine";
import type { SiteCopy } from "../data/copy";

interface ChartProps {
	t: SiteCopy;
	dark: boolean;
	result: ArchitectResult;
	fmt: (value: number) => string;
}
export function LoadProfileChart({ t, dark, result, fmt }: ChartProps) {
	const [hoverSlot, setHoverSlot] = useState(30);
	const chartGeom = useMemo(() => {
		const W = 580;
		const H = 225;
		const padL = 58;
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

	function readSlot(e: PointerEvent<SVGSVGElement>) {
		// Edge labels are anchored inside the graph. Use the whole label as the hit target.
		if (e.target instanceof SVGTextElement && e.target.dataset.slot) {
			setHoverSlot(Number(e.target.dataset.slot));
			return;
		}

		const r = e.currentTarget.getBoundingClientRect();
		if (!r.width) return;
		const relX = ((e.clientX - r.left) / r.width) * chartGeom.W;
		const idx = Math.round(
			((relX - chartGeom.padL) /
				(chartGeom.W - chartGeom.padL - chartGeom.padR)) *
				95,
		);
		setHoverSlot(Math.min(95, Math.max(0, idx)));
	}

	const hoverPt =
		result.series[Math.min(95, Math.max(0, hoverSlot))] || result.series[30];

	return (
		<>
			<div className="mb-3 flex flex-wrap items-center justify-between gap-2 text-xs">
				<span className="font-semibold">
					{result.verdict.stromNev2500hNote}
				</span>
				<div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px]">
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
						{t.architect.rlmLegendLimit} ({fmt(result.limitKw)} kW)
					</span>
				</div>
			</div>

			<svg
				viewBox={`0 0 ${chartGeom.W} ${chartGeom.H}`}
				className="w-full h-auto cursor-crosshair select-none"
				onPointerDown={readSlot}
				onPointerMove={readSlot}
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
								stroke={dark ? "rgba(255,255,255,0.08)" : "rgba(0,0,0,0.07)"}
							/>
							<text
								x={chartGeom.padL - 7}
								y={y + 3}
								textAnchor="end"
								className="text-[20px] sm:text-[12px] xl:text-[10px]"
								fill={dark ? "#94a3b8" : "#64748b"}
							>
								{kw}
							</text>
						</g>
					);
				})}
				<path d={chartGeom.areaD} fill="rgba(52, 211, 153, 0.24)" />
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
					stroke={dark ? "rgba(255,255,255,0.3)" : "rgba(0,0,0,0.22)"}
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
				{[0, 24, 48, 72, 95].map((slot) => (
					<text
						key={slot}
						data-slot={slot}
						x={chartGeom.xAt(slot)}
						y={chartGeom.H - 7}
						textAnchor={slot === 0 ? "start" : slot === 95 ? "end" : "middle"}
						className="text-[20px] sm:text-[12px] xl:text-[10px]"
						fill={dark ? "#94a3b8" : "#64748b"}
					>
						{result.series[slot].time}
					</text>
				))}
			</svg>

			<div
				className={`mt-2 flex flex-wrap items-center justify-between gap-2 rounded-xl px-3.5 py-2 font-mono-tech text-xs ${
					dark ? "bg-white/6 text-slate-200" : "bg-white text-stone-800"
				}`}
			>
				<span>
					<strong>{hoverPt.time}</strong> — {fmt(hoverPt.rawKw)} kW
				</span>
				<span className="text-emerald-500 font-bold">
					BESS {hoverPt.bessKw > 0 ? `+${hoverPt.bessKw}` : hoverPt.bessKw} kW
				</span>
				<span>
					Net: <strong>{fmt(hoverPt.netKw)} kW</strong>
				</span>
			</div>
		</>
	);
}
