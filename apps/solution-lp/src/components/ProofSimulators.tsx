import { useState } from "react";
import { Zap, ZoomIn } from "lucide-react";
import type { SiteCopy } from "../data/copy";
import type { Lang } from "../data/systems";
import { lpAsset } from "../landing";

interface Props {
	t: SiteCopy;
	lang: Lang;
	onOpenLightbox: (src: string, title: string) => void;
}

function ImportControl({ t, lang, onOpenLightbox }: Props) {
	const isDe = lang === "de";
	const [dimmed14a, setDimmed14a] = useState(true);
	return (
		<div className="flex flex-col justify-between rounded-[28px] bg-white p-6">
			<div className="flex items-center justify-between gap-2">
				<span className="font-mono-tech text-[10.5px] font-bold uppercase tracking-wider text-emerald-800">
					ENWG § 14A ZWEIZONEN
				</span>
				<div className="inline-flex rounded-full bg-[#f4f3ee] p-0.5 text-[10.5px] font-bold">
					<button
						type="button"
						onClick={() => setDimmed14a(false)}
						className={`rounded-full px-2.5 py-1 transition cursor-pointer ${
							!dimmed14a ? "bg-[#0b1d16] text-white" : "text-stone-600"
						}`}
					>
						Normal
					</button>
					<button
						type="button"
						onClick={() => setDimmed14a(true)}
						data-testid="toggle-14a-dim"
						className={`rounded-full px-2.5 py-1 transition cursor-pointer ${
							dimmed14a ? "bg-amber-600 text-white" : "text-stone-600"
						}`}
					>
						{isDe ? "4,2 kW Test" : "4.2 kW Test"}
					</button>
				</div>
			</div>
			<div className="my-4 grid grid-cols-12 items-center gap-4 rounded-2xl bg-[#f6f5f0] p-4">
				<button
					type="button"
					onClick={() =>
						onOpenLightbox(
							"assets/real/din-meter-3cts.webp",
							t.risks.stage2.meterCaption,
						)
					}
					className="col-span-5 flex h-28 items-center justify-center overflow-hidden rounded-xl bg-white p-1.5 cursor-pointer"
				>
					<img
						src={lpAsset("assets/real/din-meter-3cts.webp")}
						alt={t.risks.stage2.meterCaption}
						className="h-full w-full object-contain transition duration-400 hover:scale-105"
					/>
				</button>
				<div className="col-span-7 space-y-3">
					<div>
						<div className="flex justify-between font-mono-tech text-[10.5px] font-bold">
							<span className="text-stone-500">
								{isDe ? "Netzbezug" : "Grid Import"}
							</span>
							<span className={dimmed14a ? "text-amber-700" : "text-[#0b1913]"}>
								{dimmed14a
									? "4,2 kW Limit"
									: isDe
										? "85,0 kW frei"
										: "85.0 kW open"}
							</span>
						</div>
						<div className="mt-1 h-2.5 w-full overflow-hidden rounded-full bg-stone-200">
							<div
								className={`h-full rounded-full transition-all duration-500 ${
									dimmed14a ? "w-[14%] bg-amber-500" : "w-[74%] bg-[#0b1d16]"
								}`}
							/>
						</div>
					</div>
					<div>
						<div className="flex justify-between font-mono-tech text-[10.5px] font-bold">
							<span className="text-stone-500">
								{isDe ? "Dach-PV" : "Rooftop PV"}
							</span>
							<span className="text-emerald-700">100 % (185 kW)</span>
						</div>
						<div className="mt-1 h-2.5 w-full overflow-hidden rounded-full bg-emerald-100">
							<div className="h-full w-full rounded-full bg-emerald-600" />
						</div>
					</div>
				</div>
			</div>
			<div className="flex items-end justify-between gap-2">
				<div>
					<strong className="block text-base font-bold text-[#0b1913]">
						{isDe
							? "§ 14a ohne Drosselung Ihrer Dach-PV"
							: "EnWG § 14a Without Solar Curtailment"}
					</strong>
					<span className="mt-0.5 block text-xs text-stone-500">
						{dimmed14a
							? isDe
								? "VNB-Signal aktiv: nur Netzbezug gedimmt, PV lädt 100 %."
								: "Utility dim active: grid capped at 4.2 kW, PV charges 100%."
							: t.risks.stage2.meterCaption}
					</span>
				</div>
			</div>
		</div>
	);
}

function TransferSwitch({ t, lang, onOpenLightbox }: Props) {
	const isDe = lang === "de";
	const stsDoc = t.cinema.docs[3];
	const [stsIslandActive, setStsIslandActive] = useState(false);
	return (
		<div className="flex flex-col justify-between rounded-[28px] bg-white p-6">
			<div className="flex items-center justify-between gap-2">
				<span className="font-mono-tech text-[10.5px] font-bold uppercase tracking-wider text-emerald-800">
					{stsDoc.tag}
				</span>
				<div className="inline-flex rounded-full bg-[#f4f3ee] p-0.5 text-[10.5px] font-bold">
					<button
						type="button"
						onClick={() => setStsIslandActive(false)}
						className={`rounded-full px-2.5 py-1 transition cursor-pointer ${
							!stsIslandActive ? "bg-[#0b1d16] text-white" : "text-stone-600"
						}`}
					>
						{isDe ? "Netz" : "Grid"}
					</button>
					<button
						type="button"
						onClick={() => setStsIslandActive(true)}
						data-testid="toggle-sts-island"
						className={`rounded-full px-2.5 py-1 transition cursor-pointer ${
							stsIslandActive ? "bg-emerald-700 text-white" : "text-stone-600"
						}`}
					>
						{isDe ? "Insel ≤ 4 ms" : "Island ≤ 4 ms"}
					</button>
				</div>
			</div>
			<button
				type="button"
				onClick={() => onOpenLightbox(stsDoc.img, stsDoc.title)}
				className="group relative my-4 flex h-36 w-full items-center justify-center overflow-hidden rounded-2xl border border-stone-900/6 bg-[#f6f5f0] p-2 cursor-pointer"
			>
				<img
					src={lpAsset(stsDoc.img)}
					alt={stsDoc.title}
					className="h-full w-full object-contain transition duration-500 group-hover:scale-103"
				/>
				{stsIslandActive && (
					<div className="absolute right-2.5 bottom-2.5 left-2.5 flex items-center justify-between rounded-xl bg-[#0b1d16]/94 px-3 py-1.5 font-mono-tech text-[10px] font-bold text-emerald-300">
						<span className="inline-flex items-center gap-1.5">
							<Zap className="h-3 w-3 text-emerald-400" />
							{isDe
								? "3L/N/PE GETRENNT — USV-ERSATZSTROM AKTIV"
								: "3L/N/PE ISOLATED — BACKUP BUS LIVE"}
						</span>
						<span>≤ 4 ms</span>
					</div>
				)}
			</button>
			<div className="flex items-end justify-between gap-2">
				<div>
					<strong className="block text-base font-bold text-[#0b1913]">
						{stsDoc.title}
					</strong>
					<span className="mt-0.5 block text-xs text-stone-500">
						{stsIslandActive
							? isDe
								? "GW60K-STS (30 kW WR-Port) / GW125K-STS (210 A) aktiv"
								: "GW60K-STS (30 kW inv-port) / GW125K-STS (210 A) active"
							: stsDoc.sub}
					</span>
				</div>
				<button
					type="button"
					onClick={() => onOpenLightbox(stsDoc.img, stsDoc.title)}
					aria-label="Zoom STS schematic"
					className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#f4f3ee] text-stone-700 hover:bg-[#0b1d16] hover:text-white cursor-pointer"
				>
					<ZoomIn className="h-3.5 w-3.5" />
				</button>
			</div>
		</div>
	);
}

function AcousticGuide({ t, lang, onOpenLightbox }: Props) {
	const isDe = lang === "de";
	const taDoc = t.cinema.docs[2];
	const [netAcMode, setNetAcMode] = useState<"netac" | "acoustic">("netac");
	return (
		<div className="flex flex-col justify-between rounded-[28px] bg-white p-6">
			<div className="flex items-center justify-between gap-2">
				<span className="font-mono-tech text-[10.5px] font-bold uppercase tracking-wider text-emerald-800">
					{taDoc.tag}
				</span>
				<div className="inline-flex rounded-full bg-[#f4f3ee] p-0.5 text-[10.5px] font-bold">
					<button
						type="button"
						onClick={() => setNetAcMode("netac")}
						className={`rounded-full px-2.5 py-1 transition cursor-pointer ${
							netAcMode === "netac"
								? "bg-[#0b1d16] text-white"
								: "text-stone-600"
						}`}
					>
						Netto-AC
					</button>
					<button
						type="button"
						onClick={() => setNetAcMode("acoustic")}
						className={`rounded-full px-2.5 py-1 transition cursor-pointer ${
							netAcMode === "acoustic"
								? "bg-[#0b1d16] text-white"
								: "text-stone-600"
						}`}
					>
						TA Lärm
					</button>
				</div>
			</div>
			{netAcMode === "acoustic" ? (
				<button
					type="button"
					onClick={() => onOpenLightbox(taDoc.img, taDoc.title)}
					className="group my-4 flex h-36 w-full items-center justify-center overflow-hidden rounded-2xl border border-stone-900/6 bg-[#f6f5f0] p-2 cursor-pointer"
				>
					<img
						src={lpAsset(taDoc.img)}
						alt={taDoc.title}
						className="h-full w-full object-contain transition duration-500 group-hover:scale-103"
					/>
				</button>
			) : (
				<div className="my-4 flex h-36 flex-col justify-center space-y-3 rounded-2xl bg-[#f6f5f0] p-4">
					<div>
						<div className="flex justify-between font-mono-tech text-[11px] font-bold">
							<span className="text-stone-500">
								{isDe ? "Typenschild Brutto-DC" : "Nameplate Gross DC"}
							</span>
							<span className="text-stone-700">261,2 kWh (100 %)</span>
						</div>
						<div className="mt-1 h-2.5 w-full rounded-full bg-stone-300" />
					</div>
					<div>
						<div className="flex justify-between font-mono-tech text-[11px] font-bold">
							<span className="text-emerald-900">
								{isDe ? "Nutzbare 400-V-Netto-AC" : "Usable 400 V Net AC"}
							</span>
							<span className="text-emerald-700">
								238,0 kWh (−8,8 % Chiller/PCS)
							</span>
						</div>
						<div className="mt-1 h-2.5 w-full overflow-hidden rounded-full bg-emerald-100">
							<div className="h-full w-[91.1%] rounded-full bg-emerald-600" />
						</div>
					</div>
				</div>
			)}
			<div className="flex items-end justify-between gap-2">
				<div>
					<strong className="block text-base font-bold text-[#0b1913]">
						{taDoc.title}
					</strong>
					<span className="mt-0.5 block text-xs text-stone-500">
						{isDe
							? "261 kWh Brutto-DC -> 238 kWh echte 400-V-Netto-AC"
							: "261 kWh Gross DC -> 238 kWh usable 400 V Net AC"}
					</span>
				</div>
				<button
					type="button"
					onClick={() => onOpenLightbox(taDoc.img, taDoc.title)}
					aria-label="Zoom TA Lärm guide"
					className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#f4f3ee] text-stone-700 hover:bg-[#0b1d16] hover:text-white cursor-pointer"
				>
					<ZoomIn className="h-3.5 w-3.5" />
				</button>
			</div>
		</div>
	);
}

export function ProofSimulators(props: Props) {
	return (
		<div className="mt-5 grid grid-cols-1 gap-5 md:grid-cols-3">
			<ImportControl {...props} />
			<TransferSwitch {...props} />
			<AcousticGuide {...props} />
		</div>
	);
}
