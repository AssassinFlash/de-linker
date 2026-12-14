import { useCallback, useEffect, useRef, useState } from "react";
import { ArrowUpRight, Pause, Play } from "lucide-react";
import { ScenarioStage, type SceneActions } from "./ScenarioStage";
export { UnifiedProofSection } from "./TechnicalProof";

const RING_R = 9.5;
const RING_C = 2 * Math.PI * RING_R;
const SCENE_DURATION = 8500;

function SceneProgress({
	running,
	advance,
}: {
	running: boolean;
	advance: () => void;
}) {
	const circle = useRef<SVGCircleElement>(null);
	const elapsed = useRef(0);
	useEffect(() => {
		const ring = circle.current;
		if (!ring || !running) return;
		let frame = 0;
		let last = performance.now();
		const tick = (now: number) => {
			elapsed.current += Math.max(0, now - last);
			last = now;
			if (elapsed.current >= SCENE_DURATION) {
				advance();
				return;
			}
			ring.setAttribute(
				"stroke-dashoffset",
				(RING_C * (1 - elapsed.current / SCENE_DURATION)).toFixed(2),
			);
			frame = requestAnimationFrame(tick);
		};
		frame = requestAnimationFrame(tick);
		return () => cancelAnimationFrame(frame);
	}, [running, advance]);
	return (
		<circle
			ref={circle}
			cx="12"
			cy="12"
			r={RING_R}
			fill="none"
			stroke="#34d399"
			strokeWidth="2.2"
			strokeLinecap="round"
			strokeDasharray={RING_C.toFixed(2)}
			strokeDashoffset={RING_C.toFixed(2)}
		/>
	);
}

export function ApplicationsTheatre(actions: SceneActions) {
	const { t, lang } = actions;
	const isDe = lang === "de";
	const [sceneIdx, setSceneIdx] = useState(0);

	const [autoCycle, setAutoCycle] = useState(
		() => !window.matchMedia?.("(prefers-reduced-motion: reduce)").matches,
	);
	const [keyboardFocus, setKeyboardFocus] = useState(false);
	const [hoverPaused, setHoverPaused] = useState(false);
	const [inView, setInView] = useState(false);
	const sectionRef = useRef<HTMLElement | null>(null);

	const scenesCount = t.scenarios.scenes.length;
	const activeScene = t.scenarios.scenes[sceneIdx] || t.scenarios.scenes[0];
	useEffect(() => {
		const el = sectionRef.current;
		if (!el || !("IntersectionObserver" in window)) return;
		const io = new IntersectionObserver(
			(entries) => {
				setInView(entries[entries.length - 1].intersectionRatio >= 0.25);
			},
			{ threshold: 0.25 },
		);
		io.observe(el);
		return () => io.disconnect();
	}, []);

	const advance = useCallback(
		() => setSceneIdx((prev) => (prev + 1) % scenesCount),
		[scenesCount],
	);
	const paused = hoverPaused || keyboardFocus;
	return (
		<section
			id="einsatzfelder"
			ref={sectionRef}
			onMouseEnter={() => setHoverPaused(true)}
			onFocus={(e) => setKeyboardFocus(e.target.matches(":focus-visible"))}
			onBlur={() => setKeyboardFocus(false)}
			onMouseLeave={() => setHoverPaused(false)}
			onKeyDown={(e) => {
				if (e.key === "ArrowRight") {
					e.preventDefault();
					setSceneIdx((sceneIdx + 1) % scenesCount);
				} else if (e.key === "ArrowLeft") {
					e.preventDefault();
					setSceneIdx((sceneIdx - 1 + scenesCount) % scenesCount);
				}
			}}
			className="bg-[#f5f4ef] py-24 md:py-32 text-[#0b1913]"
		>
			<div className="mx-auto max-w-[1640px] px-6 md:px-14">
				<div className="mb-8 flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
					<div>
						<span className="font-mono-tech text-[11px] font-bold uppercase tracking-[0.18em] text-emerald-800">
							02 — {t.scenarios.kicker}
						</span>
						<h2 className="mt-2 font-serif-editorial text-4xl font-normal leading-[1.03] tracking-tight sm:text-5xl xl:text-[58px]">
							{t.scenarios.title[0]}{" "}
							<span className="italic text-emerald-800">
								{t.scenarios.title[1]}
							</span>
						</h2>
					</div>
					<div className="flex items-center gap-4">
						<button
							type="button"
							aria-pressed={autoCycle}
							onClick={() => setAutoCycle((v) => !v)}
							className="inline-flex items-center gap-1.5 rounded-full border border-stone-900/12 bg-white px-3.5 py-1.5 font-mono-tech text-[11px] font-bold text-stone-700 transition hover:border-stone-900/35 cursor-pointer"
						>
							{autoCycle && !paused ? (
								<Pause className="h-3 w-3 text-emerald-700" />
							) : (
								<Play className="h-3 w-3 text-emerald-700" />
							)}
							<span>
								{autoCycle
									? hoverPaused
										? isDe
											? "Pausiert (Fokus)"
											: "Paused (Hover)"
										: isDe
											? "Auto-Zyklus"
											: "Auto-Cycle"
									: isDe
										? "Manuell"
										: "Manual"}
							</span>
						</button>
						<a
							href="#systemportfolio"
							className="inline-flex items-center gap-1.5 font-mono-tech text-xs font-bold uppercase tracking-wider text-stone-700 hover:text-emerald-900"
						>
							<span>
								{isDe
									? "Alle 24 Systemlinien ansehen"
									: "Explore All 24 System Lines"}
							</span>
							<ArrowUpRight className="h-4 w-4" />
						</a>
					</div>
				</div>
				<div className="mb-5 grid grid-cols-1 gap-2.5 sm:grid-cols-2 xl:grid-cols-4">
					{t.scenarios.scenes.map((sc, idx) => {
						const active = idx === sceneIdx;
						return (
							<button
								key={sc.id}
								aria-pressed={active}
								type="button"
								onClick={() => setSceneIdx(idx)}
								className={`flex items-center justify-between rounded-2xl px-5 py-4 text-left transition cursor-pointer ${
									active
										? "bg-[#0b1d16] text-white shadow-[0_16px_40px_rgba(11,29,22,0.16)]"
										: "bg-white text-stone-700 hover:bg-stone-900/5 hover:text-[#0b1913]"
								}`}
							>
								<div className="min-w-0 pr-1">
									<span
										className={`block truncate font-mono-tech text-[10.5px] font-bold ${
											active ? "text-emerald-300" : "text-emerald-800"
										}`}
									>
										{sc.num} / {sc.badge}
									</span>
									<strong className="mt-0.5 block [overflow-wrap:anywhere] text-base font-bold">
										{sc.title}
									</strong>
								</div>
								<div className="relative flex h-7 w-7 shrink-0 items-center justify-center">
									<svg
										className="h-7 w-7 -rotate-90"
										viewBox="0 0 24 24"
										aria-hidden="true"
									>
										<circle
											cx="12"
											cy="12"
											r={RING_R}
											fill="none"
											stroke={
												active
													? "rgba(255,255,255,0.18)"
													: "rgba(11,25,19,0.12)"
											}
											strokeWidth="2"
										/>

										{active && (
											<SceneProgress
												running={autoCycle && !paused && inView}
												advance={advance}
											/>
										)}
									</svg>
									<span
										className={`absolute font-mono-tech text-[9.5px] font-bold ${
											active ? "text-emerald-300" : "text-stone-400"
										}`}
									>
										{sc.num}
									</span>
								</div>
							</button>
						);
					})}
				</div>

				<ScenarioStage
					key={activeScene.id}
					activeScene={activeScene}
					{...actions}
				/>
			</div>
		</section>
	);
}
