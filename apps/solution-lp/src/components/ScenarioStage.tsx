import { useState } from "react";
import { motion } from "framer-motion";
import { ArrowRight, ArrowUpRight, ZoomIn } from "lucide-react";
import type { ScenarioScene, SiteCopy } from "../data/copy";
import type { Lang } from "../data/systems";
import { lpAsset } from "../landing";
import { mediaForScene, type SceneMedia } from "./sceneMedia";
import { useFilmPreview } from "./useFilmPreview";

export interface SceneActions {
	t: SiteCopy;
	lang: Lang;
	onInquireScenario: (scene: ScenarioScene) => void;
	onOpenLightbox: (src: string, title: string) => void;
	onOpenVideoModal?: (videoIdx: number) => void;
}

function SceneFilm({
	t,
	lang,
	onOpenLightbox,
	onOpenVideoModal,
	media,
}: Pick<SceneActions, "t" | "lang" | "onOpenLightbox" | "onOpenVideoModal"> & {
	media: SceneMedia;
}) {
	const isDe = lang === "de";
	const { preview, expand, failed } = useFilmPreview({
		film: t.cinema.videos[media.videoCinemaIdx],
		openFilm: () => onOpenVideoModal?.(media.videoCinemaIdx),
		openImage: onOpenLightbox,
		className:
			"absolute inset-0 h-full w-full object-cover transition duration-500 group-hover:scale-105",
	});
	return (
		<button
			type="button"
			onClick={expand}
			className="group relative min-h-[220px] overflow-hidden rounded-[24px] bg-[#0c1a14] text-left cursor-pointer"
		>
			{preview}
			<div className="absolute inset-0 bg-gradient-to-t from-black/75 via-transparent to-black/25" />
			<span className="absolute top-3.5 left-3.5 inline-flex items-center gap-1.5 rounded-md bg-black/60 px-2.5 py-1 font-mono-tech text-[10px] font-bold text-emerald-300 backdrop-blur-md">
				<span className="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse" />
				{failed
					? t.cinema.videos[media.videoCinemaIdx].label
					: media.videoTag[lang]}
			</span>
			<span className="absolute right-3.5 bottom-3.5 left-3.5 inline-flex items-center justify-between text-[11px] font-bold text-white/90">
				<span>
					{failed
						? isDe
							? "Vollbild"
							: "Expand"
						: isDe
							? "Baustellenfilm vergrößern"
							: "Expand site film"}
				</span>
				<ArrowUpRight className="h-3.5 w-3.5 text-emerald-300" />
			</span>
		</button>
	);
}

export function ScenarioStage({
	t,
	lang,
	activeScene,
	onInquireScenario,
	onOpenLightbox,
	onOpenVideoModal,
}: SceneActions & { activeScene: ScenarioScene }) {
	const isDe = lang === "de";
	const [activeHotspot, setActiveHotspot] = useState<number>(0);
	const media = mediaForScene(activeScene.id);
	const hasFilm = media && t.cinema.videos[media.videoCinemaIdx];
	return (
		<div className="grid grid-cols-1 gap-5 lg:grid-cols-12 lg:min-h-[620px]">
			<div className="relative flex flex-col overflow-hidden rounded-[28px] bg-[#0c1a14] lg:col-span-7">
				<div className="relative min-h-[330px] flex-1 lg:min-h-[360px]">
					<motion.img
						src={lpAsset(activeScene.mainImg)}
						alt={activeScene.title}
						initial={{ opacity: 0.3, scale: 1.03 }}
						animate={{ opacity: 1, scale: 1 }}
						transition={{ duration: 0.45 }}
						className="absolute inset-0 h-full w-full object-cover"
					/>

					<div className="absolute inset-0 bg-gradient-to-t from-[#0c1a14] via-black/18 to-black/28" />
					<div className="absolute top-5 right-5 left-5 flex items-center justify-between gap-3">
						<span className="rounded-lg bg-black/55 px-3.5 py-1.5 font-mono-tech text-[10.5px] font-bold tracking-wider text-white backdrop-blur-md">
							{activeScene.siteTag}
						</span>
						<button
							type="button"
							onClick={() =>
								onOpenLightbox(activeScene.mainImg, activeScene.title)
							}
							aria-label="Zoom site photo"
							className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white/90 text-[#0b1913] transition hover:bg-white cursor-pointer"
						>
							<ZoomIn className="h-4 w-4" />
						</button>
					</div>
					{media?.hotspots.map((hs, hIdx) => {
						const isHi = activeHotspot === hIdx;
						return (
							<button
								key={`${activeScene.id}-hs-${hIdx}`}
								type="button"
								onMouseEnter={() => setActiveHotspot(hIdx)}
								onClick={() => setActiveHotspot(hIdx)}
								style={{ left: `${hs.xPct}%`, top: `${hs.yPct}%` }}
								aria-label={hs.note[lang]}
								aria-pressed={isHi}
								data-testid={`scene-hotspot-${hIdx}`}
								className={`absolute z-10 flex h-8 w-8 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full font-mono-tech text-[11px] font-bold transition duration-200 cursor-pointer ${
									isHi
										? "scale-115 bg-emerald-400 text-[#06150f] ring-4 ring-emerald-400/35 shadow-lg"
										: "bg-black/65 text-white border border-white/55 hover:bg-emerald-400 hover:text-[#06150f]"
								}`}
							>
								0{hIdx + 1}
							</button>
						);
					})}
				</div>
				<div className="relative px-5 pb-6 pt-4 text-white lg:-mt-24 lg:px-6 lg:pt-0">
					{media?.hotspots[activeHotspot] && (
						<div className="mb-3 inline-flex max-w-full items-center gap-2 rounded-xl border border-emerald-400/35 bg-black/65 px-3.5 py-1.5 font-mono-tech text-[11px] font-semibold text-emerald-200 backdrop-blur-md">
							<span className="h-2 w-2 shrink-0 rounded-full bg-emerald-400" />
							<span className="break-words">
								{media.hotspots[activeHotspot].note[lang]}
							</span>
						</div>
					)}
					<h3 className="max-w-2xl font-serif-editorial text-3xl font-normal leading-[1.08] sm:text-4xl">
						{activeScene.headline}
					</h3>
					<div className="mt-4 grid grid-cols-3 gap-3 border-t border-white/20 pt-4">
						{activeScene.telemetry.map((tm) => (
							<div key={tm.label}>
								<strong className="block font-mono-tech text-base font-bold text-emerald-300 sm:text-2xl">
									{tm.value}
								</strong>
								<span className="block text-[11px] [overflow-wrap:anywhere] sm:text-xs text-white/80">
									{tm.label}
								</span>
							</div>
						))}
					</div>
				</div>
			</div>
			<div className="flex flex-col justify-between gap-5 lg:col-span-5 lg:h-full">
				<div
					className={`grid min-h-[240px] flex-1 grid-cols-1 gap-5 ${hasFilm ? "sm:grid-cols-2" : ""}`}
				>
					{hasFilm && (
						<SceneFilm
							t={t}
							lang={lang}
							onOpenLightbox={onOpenLightbox}
							onOpenVideoModal={onOpenVideoModal}
							media={media}
						/>
					)}
					<button
						type="button"
						onClick={() =>
							onOpenLightbox(activeScene.insetImg, activeScene.insetCaption)
						}
						className="group relative min-h-[220px] overflow-hidden rounded-[24px] bg-[#0c1a14] text-left cursor-pointer"
					>
						<img
							src={lpAsset(activeScene.insetImg)}
							alt={activeScene.insetCaption}
							className="absolute inset-0 h-full w-full object-cover transition duration-500 group-hover:scale-105"
						/>
						<div className="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-transparent" />
						<span className="absolute right-3.5 bottom-3.5 left-3.5 text-xs font-bold leading-snug text-white">
							{activeScene.insetCaption}
						</span>
					</button>
				</div>
				<div className="flex flex-col justify-between rounded-[28px] bg-white p-5 sm:p-6">
					<div className="mb-3 flex items-center justify-between">
						<span className="font-mono-tech text-[10.5px] font-bold uppercase tracking-wider text-emerald-800">
							{t.nav.portfolio}
						</span>
						<a
							href="#systemportfolio"
							className="font-mono-tech text-[10.5px] font-bold text-stone-500 hover:text-[#0b1913]"
						>
							{isDe ? "24 Linien ->" : "24 Lines ->"}
						</a>
					</div>
					<div className="grid grid-cols-3 gap-3">
						{media?.hardwareTrio.map((hw, hIdx) => {
							const marker = hw.hotspotNumber;
							const isLinked = marker === activeHotspot + 1;
							const locate =
								marker === undefined
									? undefined
									: () => setActiveHotspot(marker - 1);
							return (
								<button
									key={hw.name}
									aria-pressed={locate ? isLinked : undefined}
									type="button"
									onMouseEnter={locate}
									onClick={locate ?? (() => onOpenLightbox(hw.img, hw.name))}
									data-testid={`scene-hw-card-${hIdx}`}
									className={`group lk-cad-corners relative flex flex-col items-center rounded-2xl p-3 text-center transition cursor-pointer ${
										isLinked
											? "lk-cad-active bg-[#e9f0ec] ring-2 ring-[#0b1d16]"
											: "bg-[#f6f5f0] hover:bg-[#eceae2]"
									}`}
								>
									<span
										className={`absolute top-2 left-2 rounded-md px-1.5 py-0.5 font-mono-tech text-[9.5px] font-bold ${
											isLinked
												? "bg-[#0b1d16] text-emerald-300"
												: "bg-white text-stone-500"
										}`}
									>
										{marker ? "0" + marker : <ZoomIn className="h-3 w-3" />}
									</span>
									<div className="flex h-20 w-full items-center justify-center pt-1">
										<img
											src={lpAsset(hw.img)}
											alt={hw.name}
											className="max-h-17 max-w-full w-auto object-contain transition duration-300 group-hover:scale-106"
										/>
									</div>
									<strong className="mt-2 block w-full [overflow-wrap:anywhere] text-xs font-bold text-[#0b1913]">
										{hw.name}
									</strong>
									<span className="mt-0.5 block w-full [overflow-wrap:anywhere] font-mono-tech text-[10px] text-stone-500">
										{hw.spec[lang]}
									</span>
								</button>
							);
						})}
					</div>
					<button
						type="button"
						onClick={() => onInquireScenario(activeScene)}
						className="mt-4 flex w-full items-center justify-center gap-2 rounded-2xl bg-[#0b1d16] px-6 py-4 text-xs font-bold text-white transition hover:bg-emerald-900 cursor-pointer"
					>
						<span>{activeScene.ctaLabel}</span>
						<ArrowRight className="h-4 w-4" />
					</button>
				</div>
			</div>
		</div>
	);
}
