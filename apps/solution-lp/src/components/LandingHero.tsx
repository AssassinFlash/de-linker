import { useFilmPreview } from "./useFilmPreview";
import type { SiteCopy } from "../data/copy";
import { lpAsset } from "../landing";

import { useState, type ReactNode } from "react";
import { ArrowUpRight, Play, ShieldCheck } from "lucide-react";
import { motion } from "framer-motion";
const ledgerThumbs = [
	"assets/field/pylontech-belgium-eeklo-04.webp",
	"assets/real/saj-outdoor-site.webp",
	"assets/field/goodwe-esa261-factory-9units-opt.jpg",
	"assets/trust/lk-about-capability-customer-and-linker-working-through-a-project-at-the.webp",
];

function ProofLedger({ t }: { t: SiteCopy }) {
	return (
		<div className="border-b border-stone-900/12 bg-white">
			<div className="mx-auto grid max-w-[1640px] grid-cols-1 gap-6 px-6 py-8 sm:grid-cols-2 lg:grid-cols-4 lg:gap-0 md:px-14">
				{t.hero.stats.map((st, idx) => (
					<div
						key={st.val}
						className={`flex items-center gap-4 ${
							idx > 0 ? "lg:border-l lg:border-stone-900/12 lg:pl-8" : ""
						} ${idx < 3 ? "lg:pr-8" : ""}`}
					>
						<div className="flex h-15 w-15 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-[#f4f3ee]">
							<img
								src={lpAsset(ledgerThumbs[idx] || ledgerThumbs[0])}
								alt={st.lbl}
								className="h-full w-full object-cover"
							/>
						</div>
						<div className="min-w-0">
							<strong className="block font-serif-editorial text-2xl font-normal tracking-tight text-[#0b1913] xl:text-[30px]">
								{st.val}
							</strong>
							<span className="mt-1 block text-[11px] leading-snug [overflow-wrap:anywhere] font-bold uppercase tracking-wider text-emerald-900">
								{st.lbl}
							</span>
							<span className="mt-1 block text-xs text-stone-600 [overflow-wrap:anywhere]">
								{st.detail}
							</span>
						</div>
					</div>
				))}
			</div>
		</div>
	);
}
export function LandingHero({
	t,
	header,
	bar,
	children,
	setLightbox,
	setVideoModalIdx,
}: {
	t: SiteCopy;
	header: ReactNode;
	bar: ReactNode;
	children: ReactNode;
	setLightbox: (photo: { src: string; title: string }) => void;
	setVideoModalIdx: (index: number) => void;
}) {
	const lang = t.langCode;
	const [heroCoords, setHeroCoords] = useState<{ x: string; y: string } | null>(
		null,
	);
	const film = useFilmPreview({
		film: t.cinema.videos[0],
		openFilm: () => setVideoModalIdx(0),
		openImage: (src, title) => setLightbox({ src, title }),
		className:
			"h-full w-full object-cover transition duration-500 group-hover:scale-105",
	});
	const certImg = "assets/trust/linker-unit-certificate-vde-ar-n-4110.webp";
	return (
		<section className="relative w-full">
			<div className="relative flex bg-[#06150f] min-h-[88vh] w-full flex-col justify-between overflow-hidden rounded-none">
				<img
					src={lpAsset("assets/field/de-eibelstadt-solar-ev-bess-aerial.jpg")}
					alt={t.hero.heroSiteCaption}
					fetchPriority="high"
					width={1920}
					height={1080}
					className="absolute inset-0 h-full w-full object-cover"
				/>
				<div className="absolute inset-0 bg-gradient-to-r from-[#06150f]/86 via-[#06150f]/70 to-[#06150f]/60 lg:via-[#06150f]/60 lg:to-transparent" />
				<div className="absolute inset-0 bg-gradient-to-t from-[#06150f]/75 via-transparent to-black/10" />

				{header}

				<div className="relative z-20 mx-auto mt-auto w-full max-w-[1640px] px-6 pt-16 pb-12 md:px-14 md:pb-16">
					<div className="grid grid-cols-1 items-end gap-10 lg:grid-cols-12">
						<motion.div
							initial={{ opacity: 0, y: 18 }}
							animate={{ opacity: 1, y: 0 }}
							transition={{ duration: 0.55, ease: [0.22, 1, 0.36, 1] }}
							className="lg:col-span-7"
						>
							<div className="flex items-center gap-3 font-mono-tech text-[11px] font-bold uppercase tracking-[0.15em] text-emerald-300 text-balance">
								<span className="h-[1px] w-8 bg-emerald-300" />
								<span>{t.hero.tag}</span>
							</div>

							<h1 className="mt-5 font-serif-editorial text-5xl font-normal leading-[1.01] tracking-[-0.02em] text-white sm:text-7xl xl:text-[82px]">
								{t.hero.h1B[0]}
								<span className="mt-1 block italic text-emerald-200">
									{t.hero.h1B[1]}
								</span>
							</h1>

							<p className="mt-5 max-w-xl text-base leading-relaxed text-white/88 md:text-lg">
								{t.hero.sub}
							</p>

							<div className="mt-7 flex flex-wrap items-center gap-x-7 gap-y-3 text-xs text-white/90">
								<div className="flex items-center gap-3">
									<div className="flex shrink-0 -space-x-2">
										<img
											src={lpAsset("assets/chester-hub-hd.jpg")}
											alt="Chester John"
											className="h-9 w-9 rounded-full border-2 border-white/80 object-cover object-top"
										/>
										<img
											src={lpAsset(
												"assets/raw/linker-colleague-office-portrait.webp",
											)}
											alt="Barleben Team Colleague"
											className="h-9 w-9 rounded-full border-2 border-white/80 object-cover object-top"
										/>
									</div>
									<span>
										<strong className="font-bold text-white">
											Chester John &amp; Team
										</strong>{" "}
										— {t.hero.teamBadge}
									</span>
								</div>

								<button
									type="button"
									onClick={() =>
										setLightbox({ src: certImg, title: "SGS VDE-AR-N 4110" })
									}
									className="inline-flex min-h-11 items-center gap-1.5 font-semibold text-emerald-200 underline decoration-emerald-300/60 underline-offset-4 hover:text-white cursor-pointer"
								>
									<ShieldCheck className="h-3.5 w-3.5" />
									<span>SGS VDE-AR-N 4110</span>
									<ArrowUpRight className="h-3.5 w-3.5" />
								</button>
							</div>
						</motion.div>

						<div
							onPointerMove={(ev) => {
								const r = ev.currentTarget.getBoundingClientRect();
								const x = (
									(ev.clientX - r.left) /
									Math.max(1, r.width)
								).toFixed(3);
								const y = (
									(ev.clientY - r.top) /
									Math.max(1, r.height)
								).toFixed(3);
								setHeroCoords({ x, y });
							}}
							onPointerLeave={() => setHeroCoords(null)}
							className="hidden lg:grid lg:col-span-5 grid-cols-12 gap-3.5 relative"
						>
							{heroCoords && (
								<div className="pointer-events-none absolute -top-7 right-1 rounded-md bg-black/60 px-2.5 py-0.5 font-mono-tech text-[10px] font-bold text-emerald-300 backdrop-blur-md">
									CAD X {heroCoords.x} | Y {heroCoords.y} — 400 V / 10-20 kV
								</div>
							)}

							<button
								type="button"
								onClick={film.expand}
								data-testid="hero-video-trigger"
								className="group col-span-7 relative h-52 overflow-hidden rounded-[24px] border border-white/25 bg-black/40 text-left shadow-2xl cursor-pointer"
							>
								{film.preview}
								<div className="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-black/25" />
								<span className="absolute top-3 left-3 inline-flex items-center gap-1.5 rounded-md bg-black/55 px-2.5 py-1 font-mono-tech text-[10px] font-bold text-emerald-300 backdrop-blur-md">
									{!film.failed && (
										<Play className="h-2.5 w-2.5 fill-current" />
									)}
									{film.failed
										? lang === "de"
											? "FOTO"
											: "PHOTO"
										: "LIVE EU RIGGING"}
								</span>
								<span className="absolute right-3 bottom-3 left-3 flex items-center justify-between text-xs font-bold text-white">
									<span>
										{lang === "de"
											? "20-ft Kranhub & 10/20-kV-Station"
											: "20-ft Crane Lift & 10/20 kV Skid"}
									</span>
									<ArrowUpRight className="h-3.5 w-3.5 shrink-0 text-emerald-300" />
								</span>
							</button>

							<button
								type="button"
								onClick={() =>
									setLightbox({
										src: "assets/raw/linker-barleben-testbay-staff.webp",
										title: t.hero.heroInsetCaption,
									})
								}
								className="group col-span-5 relative h-52 overflow-hidden rounded-[24px] border border-white/25 bg-black/40 text-left shadow-2xl cursor-pointer"
							>
								<img
									src={lpAsset("assets/raw/linker-barleben-testbay-staff.webp")}
									alt={t.hero.heroInsetCaption}
									className="h-full w-full object-cover transition duration-500 group-hover:scale-105"
								/>
								<div className="absolute inset-0 bg-gradient-to-t from-black/84 via-transparent to-black/20" />
								<span className="absolute top-3 left-3 rounded-md bg-black/55 px-2.5 py-1 font-mono-tech text-[9.5px] font-bold text-emerald-300 backdrop-blur-md">
									39179 BARLEBEN
								</span>
								<span className="absolute right-3 bottom-3 left-3 text-xs font-bold leading-snug text-white">
									{lang === "de"
										? "Prüffeld & Lager Barleben: Vorab-Check"
										: "Barleben Staging Bay: Hardware Check"}
								</span>
							</button>
						</div>
					</div>

					<div className="mt-11">{bar}</div>
				</div>
			</div>

			<div className="lk-lp-dock">{children}</div>
			<ProofLedger t={t} />
		</section>
	);
}
