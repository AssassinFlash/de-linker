import { LandingDialog } from "./LandingDialog";
import type { SiteCopy } from "../data/copy";
import { lpAsset } from "../landing";

import { motion, AnimatePresence } from "framer-motion";
import { X } from "lucide-react";
export interface Lightbox {
	src: string;
	title: string;
}
export function LandingMedia({
	t,
	lightbox,
	videoModalIdx,
	closePhoto,
	setVideoModalIdx,
}: {
	t: SiteCopy;
	lightbox: Lightbox | null;
	videoModalIdx: number | null;
	closePhoto: () => void;
	setVideoModalIdx: (index: number | null) => void;
}) {
	return (
		<>
			<AnimatePresence>
				{lightbox && (
					<LandingDialog
						labelledBy="lk-photo-title"
						close={closePhoto}
						className="items-center justify-center bg-stone-950/75 p-4 backdrop-blur-md"
					>
						<motion.div
							initial={{ scale: 0.95, opacity: 0 }}
							animate={{ scale: 1, opacity: 1 }}
							exit={{ scale: 0.95, opacity: 0 }}
							className="max-h-[calc(100dvh-2rem)] w-full max-w-6xl overflow-auto overscroll-contain rounded-3xl bg-white text-stone-900 shadow-2xl"
						>
							<div className="sticky top-0 z-10 flex items-center justify-between gap-3 border-b border-stone-200 bg-white px-4 py-3">
								<strong id="lk-photo-title" className="text-sm font-bold">
									{lightbox.title}
								</strong>
								<button
									type="button"
									onClick={closePhoto}
									className="inline-flex min-h-11 shrink-0 items-center gap-1 rounded-full bg-[#f5f4ef] px-3.5 py-1.5 text-xs font-semibold hover:bg-stone-200 cursor-pointer"
								>
									<X className="h-3.5 w-3.5" />
									{t.modalClose}
								</button>
							</div>
							<div className="bg-[#f5f4ef] p-5">
								<img
									src={lpAsset(lightbox.src)}
									alt={lightbox.title}
									className="mx-auto h-auto max-w-full rounded-xl"
								/>
							</div>
						</motion.div>
					</LandingDialog>
				)}
			</AnimatePresence>

			<AnimatePresence>
				{videoModalIdx !== null && (
					<LandingDialog
						labelledBy="lk-video-title"
						close={() => setVideoModalIdx(null)}
						className="items-center justify-center bg-stone-950/82 p-4 backdrop-blur-md"
					>
						<motion.div
							initial={{ scale: 0.95, opacity: 0 }}
							animate={{ scale: 1, opacity: 1 }}
							exit={{ scale: 0.95, opacity: 0 }}
							data-testid="cinema-video-modal"
							className="max-h-[calc(100dvh-2rem)] w-full max-w-5xl scroll-pt-24 overflow-y-auto overscroll-contain rounded-[28px] bg-[#08130e] text-white shadow-2xl"
						>
							<div className="sticky top-0 z-10 flex items-center justify-between gap-3 border-b border-white/10 bg-[#08130e] px-4 py-3">
								<div>
									<span className="font-mono-tech text-[10.5px] font-bold uppercase tracking-wider text-emerald-300">
										{(t.cinema.videos[videoModalIdx] || t.cinema.videos[0]).loc}
									</span>
									<strong
										id="lk-video-title"
										className="block text-sm font-bold"
									>
										{(t.cinema.videos[videoModalIdx] || t.cinema.videos[0]).cap}
									</strong>
								</div>
								<button
									type="button"
									onClick={() => setVideoModalIdx(null)}
									className="inline-flex min-h-11 shrink-0 items-center gap-1 rounded-full bg-white/10 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-white/20 cursor-pointer"
								>
									<X className="h-3.5 w-3.5" />
									{t.modalClose}
								</button>
							</div>

							<div className="bg-black">
								<video
									key={
										(t.cinema.videos[videoModalIdx] || t.cinema.videos[0]).src
									}
									src={lpAsset(
										(t.cinema.videos[videoModalIdx] || t.cinema.videos[0]).src,
									)}
									poster={lpAsset(
										(t.cinema.videos[videoModalIdx] || t.cinema.videos[0])
											.poster,
									)}
									controls
									autoPlay
									playsInline
									className="max-h-[70vh] w-full object-contain"
								/>
							</div>

							<div className="grid grid-cols-2 divide-x divide-white/10 border-t border-white/10 sm:grid-cols-5">
								{t.cinema.videos.map((v, idx) => (
									<button
										key={v.src}
										aria-pressed={idx === videoModalIdx}
										type="button"
										onClick={() => setVideoModalIdx(idx)}
										className={`px-3.5 py-3 text-left text-xs font-bold transition cursor-pointer ${
											idx === videoModalIdx
												? "bg-emerald-400 text-[#07150f]"
												: "text-white/75 hover:bg-white/8 hover:text-white"
										}`}
									>
										<span className="block font-mono-tech text-[10px] opacity-75">
											0{idx + 1}
										</span>
										<span className="block truncate">{v.label}</span>
									</button>
								))}
							</div>
						</motion.div>
					</LandingDialog>
				)}
			</AnimatePresence>
		</>
	);
}
