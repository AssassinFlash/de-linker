import { useState } from "react";
import { ShieldCheck, ZoomIn } from "lucide-react";
import type { SiteCopy } from "../data/copy";
import type { Lang } from "../data/systems";
import { lpAsset } from "../landing";
import { EngineeringDocuments } from "./EngineeringDocuments";
import { ProofSimulators } from "./ProofSimulators";
import { useFilmPreview } from "./useFilmPreview";

interface ProofProps {
	t: SiteCopy;
	lang: Lang;
	videoIdx: number;
	setVideoIdx: (idx: number) => void;
	onOpenLightbox: (src: string, title: string) => void;
	onOpenVideoModal?: (videoIdx: number) => void;
}

function SiteCinema({
	t,
	lang,
	videoIdx,
	setVideoIdx,
	onOpenVideoModal,
	onOpenLightbox,
}: ProofProps) {
	const isDe = lang === "de";
	const chapter = t.cinema.videos[videoIdx] ? videoIdx : 0;
	const activeVideo = t.cinema.videos[chapter];
	const [vidProgress, setVidProgress] = useState(0);
	const { preview, expand, failed } = useFilmPreview({
		film: activeVideo,
		openFilm: () => onOpenVideoModal?.(chapter),
		openImage: onOpenLightbox,
		className: "h-full w-full object-cover",
		onProgress: setVidProgress,
	});
	return (
		<div className="flex flex-col overflow-hidden rounded-[28px] bg-[#0c1a14] lg:col-span-8">
			<div className="relative h-[360px] w-full sm:h-[440px]">
				{preview}
				<div className="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-black/25" />
				<div className="absolute top-5 right-5 left-5 flex items-center justify-between gap-3">
					<span className="inline-flex items-center gap-2 rounded-lg bg-black/55 px-3.5 py-1.5 font-mono-tech text-[11px] font-bold text-white backdrop-blur-md">
						<span className="h-2 w-2 rounded-full bg-emerald-400 animate-pulse" />
						{activeVideo.loc}
					</span>
					<button
						type="button"
						onClick={expand}
						className="inline-flex items-center gap-1.5 rounded-full bg-white/90 px-3.5 py-1.5 font-mono-tech text-[10.5px] font-bold text-[#0b1913] transition hover:bg-white cursor-pointer"
					>
						<ZoomIn className="h-3.5 w-3.5" />
						<span>{isDe ? "Vollbild" : "Expand"}</span>
					</button>
				</div>
				<div className="absolute right-5 bottom-4 left-5">
					<p className="text-sm font-semibold text-white/95">
						{activeVideo.cap}
					</p>
				</div>
				<div className="absolute right-0 bottom-0 left-0 h-[3px] bg-white/15">
					<div
						className="h-full bg-emerald-400 transition-[width] duration-150 ease-linear"
						style={{ width: `${failed ? 0 : vidProgress}%` }}
					/>
				</div>
			</div>
			<div className="grid grid-cols-2 divide-x divide-y divide-white/10 border-t border-white/12 bg-[#08130e] sm:grid-cols-5 sm:divide-y-0">
				{t.cinema.videos.map((v, idx) => {
					const active = idx === chapter;
					return (
						<button
							key={v.src}
							aria-pressed={active}
							type="button"
							onClick={() => {
								if (active) return;
								setVideoIdx(idx);
								setVidProgress(0);
							}}
							className={`px-3.5 py-3.5 text-left transition cursor-pointer ${
								active
									? "bg-emerald-400 text-[#07150f]"
									: "text-white/75 hover:bg-white/8 hover:text-white"
							}`}
						>
							<span className="block font-mono-tech text-[10px] font-bold opacity-75">
								0{idx + 1}
							</span>
							<strong className="mt-0.5 block truncate text-xs font-bold">
								{v.label}
							</strong>
						</button>
					);
				})}
			</div>
		</div>
	);
}

function CertificateInspector({
	t,
	lang,
	onOpenLightbox,
}: Pick<ProofProps, "t" | "lang" | "onOpenLightbox">) {
	const isDe = lang === "de";
	const certDoc = t.cinema.docs[0];
	const [activeVdeTier, setActiveVdeTier] = useState<number>(1);
	const [scanTick, setScanTick] = useState(0);
	const vdeTierCallouts = isDe
		? [
				{
					band: "≤ 30 kVA / 44 A",
					rule: "Ohne zNAS & Wandler",
					stamp:
						"FIG. 03.1 — VDE-AR-N 4105 Direktmessung (GW29.999K / CHS2-29.9K)",
				},
				{
					band: "135 - 500 kW",
					rule: "NELEV § 2 Abs. 4 (ohne E.15)",
					stamp:
						"FIG. 03.2 — Zertifizierte Einspeisebegrenzung am 400-V-NS-Netz",
				},
				{
					band: "> 500 kW (MS)",
					rule: "SGS VDE-AR-N 4110 (E.15)",
					stamp:
						"FIG. 03.3 — SGS Einheitenzertifikat Nr. 250008RECO10-CER & ZEREZ",
				},
			]
		: [
				{
					band: "≤ 30 kVA / 44 A",
					rule: "No external zNAS / CT",
					stamp:
						"FIG. 03.1 — VDE-AR-N 4105 Direct Metering (GW29.999K / CHS2-29.9K)",
				},
				{
					band: "135 - 500 kW",
					rule: "NELEV § 2(4) LV route",
					stamp:
						"FIG. 03.2 — Certified Export Cap on 400 V LV Without Full E.15",
				},
				{
					band: "> 500 kW (MV)",
					rule: "SGS VDE-AR-N 4110 (E.15)",
					stamp:
						"FIG. 03.3 — SGS Unit Certificate No. 250008RECO10-CER & ZEREZ",
				},
			];
	return (
		<div className="group flex flex-col justify-between overflow-hidden rounded-[28px] bg-white p-6 text-left transition hover:shadow-xl lg:col-span-4">
			<div>
				<div className="flex items-center justify-between">
					<span className="inline-flex items-center gap-1.5 font-mono-tech text-[10.5px] font-bold uppercase tracking-wider text-emerald-800">
						<ShieldCheck className="h-4 w-4" />
						{certDoc.tag}
					</span>
					<button
						type="button"
						onClick={() => onOpenLightbox(certDoc.img, certDoc.title)}
						aria-label="Zoom certificate"
						className="flex h-9 w-9 items-center justify-center rounded-full bg-[#f5f4ef] text-[#0b1913] transition hover:bg-[#0b1d16] hover:text-white cursor-pointer"
					>
						<ZoomIn className="h-4 w-4" />
					</button>
				</div>
				<h3 className="mt-2 font-serif-editorial text-2xl font-normal text-[#0b1913]">
					{certDoc.title}
				</h3>
				<button
					type="button"
					onClick={() => onOpenLightbox(certDoc.img, certDoc.title)}
					className="lk-cad-corners lk-cad-active relative mt-4 block h-56 w-full overflow-hidden rounded-2xl border border-stone-900/10 bg-[#f6f5f0] text-left cursor-pointer"
				>
					<img
						src={lpAsset(certDoc.img)}
						alt={certDoc.title}
						className="h-full w-full object-cover object-top transition duration-500 hover:scale-103"
					/>
					<span key={scanTick} className="lk-scanline" />
					<div className="absolute right-2.5 bottom-2.5 left-2.5 rounded-xl bg-[#0b1d16]/92 px-3 py-1.5 font-mono-tech text-[10px] font-bold text-emerald-300 backdrop-blur-md">
						{vdeTierCallouts[activeVdeTier]?.stamp}
					</div>
				</button>
			</div>
			<div className="mt-3 space-y-1 pt-2 text-xs">
				{vdeTierCallouts.map((tier, tIdx) => {
					const isSelected = activeVdeTier === tIdx;
					return (
						<button
							key={tier.band}
							aria-pressed={isSelected}
							type="button"
							onMouseEnter={() => {
								if (activeVdeTier !== tIdx) {
									setActiveVdeTier(tIdx);
									setScanTick((n) => n + 1);
								}
							}}
							onClick={() => {
								setActiveVdeTier(tIdx);
								setScanTick((n) => n + 1);
							}}
							className={`flex w-full items-center justify-between rounded-xl px-3 py-2 transition cursor-pointer ${
								isSelected
									? "bg-[#0b1d16] text-white"
									: "bg-[#f6f5f0] text-[#0b1913] hover:bg-[#eceae2]"
							}`}
						>
							<span
								className={`font-mono-tech font-bold ${
									isSelected ? "text-emerald-300" : "text-[#0b1913]"
								}`}
							>
								{tier.band}
							</span>
							<span className={isSelected ? "text-white/90" : "text-stone-600"}>
								{tier.rule}
							</span>
						</button>
					);
				})}
			</div>
		</div>
	);
}

export function UnifiedProofSection(props: ProofProps) {
	const { t, lang, onOpenLightbox } = props;
	const isDe = lang === "de";
	return (
		<section
			id="praxis"
			className="border-t border-stone-900/8 bg-[#f5f4ef] py-24 md:py-32 text-[#0b1913]"
		>
			<div className="mx-auto max-w-[1640px] px-6 md:px-14">
				<div className="mb-8 flex flex-col gap-2 md:flex-row md:items-end md:justify-between">
					<div>
						<span className="font-mono-tech text-[11px] font-bold uppercase tracking-[0.18em] text-emerald-800">
							04 — {t.cinema.kicker}
						</span>
						<h2 className="mt-2 font-serif-editorial text-4xl font-normal leading-[1.03] tracking-tight sm:text-5xl xl:text-[58px]">
							{t.cinema.title[0]}{" "}
							<span className="italic text-emerald-800">
								{t.cinema.title[1]}
							</span>
						</h2>
					</div>
					<span className="font-mono-tech text-xs font-semibold text-stone-500">
						{isDe
							? "5 Baustellenfilme + interaktive Originalnachweise"
							: "5 European site films + interactive original proofs"}
					</span>
				</div>
				<div className="grid grid-cols-1 gap-5 lg:grid-cols-12">
					<SiteCinema {...props} />
					<CertificateInspector
						t={t}
						lang={lang}
						onOpenLightbox={onOpenLightbox}
					/>
				</div>
				<ProofSimulators t={t} lang={lang} onOpenLightbox={onOpenLightbox} />
				<EngineeringDocuments lang={lang} />
			</div>
		</section>
	);
}
