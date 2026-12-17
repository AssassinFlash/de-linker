import { BrandMark } from "./BrandMark";
import type { SiteCopy } from "../data/copy";
import { lpAsset } from "../landing";

import type { ReactNode } from "react";
import { ShieldCheck, Copy } from "lucide-react";
export function LandingContact({
	t,
	copyToClipboard,
	setLightbox,
	desk,
	children,
}: {
	t: SiteCopy;
	copyToClipboard: (value: string, message: string) => void;
	setLightbox: (photo: { src: string; title: string }) => void;
	desk: ReactNode;
	children: ReactNode;
}) {
	const lang = t.langCode;
	return (
		<section
			id="projektkontakt"
			className="border-t border-stone-900/8 bg-white py-24 md:py-32 text-[#0b1913]"
		>
			<div className="mx-auto max-w-[1640px] px-6 md:px-14">
				<div className="mb-8">
					<span className="font-mono-tech text-[11px] font-bold uppercase tracking-[0.18em] text-emerald-800">
						05 — {t.desk.kicker}
					</span>
					<h2 className="mt-2 font-serif-editorial text-4xl font-normal leading-[1.03] tracking-tight sm:text-5xl xl:text-[58px]">
						{t.desk.title[0]}{" "}
						<span className="italic text-emerald-800">{t.desk.title[1]}</span>
					</h2>
				</div>

				<div className="grid grid-cols-1 items-stretch gap-6 lg:grid-cols-12">
					<div className="flex flex-col justify-between rounded-[30px] bg-[#f4f3ee] p-6 sm:p-8 lg:col-span-5">
						<div className="space-y-3.5">
							<button
								type="button"
								onClick={() =>
									setLightbox({
										src: "assets/team-barleben.jpg",
										title:
											"Linker Technology GmbH — Team Barleben (Sachsen-Anhalt)",
									})
								}
								className="group relative block w-full overflow-hidden rounded-2xl text-left cursor-pointer"
							>
								<img
									src={lpAsset("assets/team-barleben.jpg")}
									alt="Linker Technology GmbH Team Barleben"
									className="h-60 w-full object-cover transition duration-500 group-hover:scale-105"
								/>
								<span className="absolute bottom-2.5 left-2.5 rounded-md bg-black/65 px-2.5 py-1 font-mono-tech text-[9.5px] font-bold text-emerald-300 backdrop-blur-md">
									LINKER TECHNOLOGY GMBH — TEAM BARLEBEN
								</span>
							</button>
							<div className="grid grid-cols-2 gap-3.5">
								<button
									type="button"
									onClick={() =>
										setLightbox({
											src: "assets/raw/linker-barleben-sprinter-handshake.webp",
											title:
												lang === "de"
													? "Barleben Team & Sprinter-Übergabe vor der Halle"
													: "Barleben Team & Sprinter Handover at Facility",
										})
									}
									className="group relative block overflow-hidden rounded-2xl text-left cursor-pointer"
								>
									<img
										src={lpAsset(
											"assets/raw/linker-barleben-sprinter-handshake.webp",
										)}
										alt="Linker Barleben Sprinter Handover"
										className="h-38 w-full object-cover transition duration-500 group-hover:scale-105"
									/>
									<span className="absolute bottom-2 left-2 rounded bg-black/65 px-2 py-0.5 font-mono-tech text-[9px] font-bold text-white">
										{lang === "de" ? "VOR ORT BARLEBEN" : "BARLEBEN FLEET"}
									</span>
								</button>
								<button
									type="button"
									onClick={() =>
										setLightbox({
											src: "assets/raw/linker-barleben-packing-bench.webp",
											title:
												lang === "de"
													? "Warenausgang 39179 Barleben — Projektkommissionierung"
													: "Barleben Outbound Staging Bench (39179)",
										})
									}
									className="group relative block overflow-hidden rounded-2xl text-left cursor-pointer"
								>
									<img
										src={lpAsset(
											"assets/raw/linker-barleben-packing-bench.webp",
										)}
										alt="Linker Barleben Outbound Packing Bench"
										className="h-38 w-full object-cover transition duration-500 group-hover:scale-105"
									/>
									<span className="absolute bottom-2 left-2 rounded bg-black/65 px-2 py-0.5 font-mono-tech text-[9px] font-bold text-white">
										{lang === "de" ? "39179 KOMMISSIONIERUNG" : "39179 STAGING"}
									</span>
								</button>
							</div>
						</div>

						<div className="mt-6 rounded-2xl bg-white p-5">
							<div className="flex flex-wrap items-start justify-between gap-3">
								<div className="min-w-0">
									<strong className="block text-base font-bold text-[#0b1913]">
										{t.desk.gmbhTitle}
									</strong>
									<div className="mt-0.5 text-xs text-stone-600">
										{t.desk.gmbhAddr}
									</div>
								</div>
								<span className="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1.5 font-mono-tech text-[10px] font-bold text-emerald-900">
									<ShieldCheck className="h-3.5 w-3.5 text-emerald-700" />
									<span>HRB 33824 | DE</span>
								</span>
							</div>
							<div className="mt-4 divide-y divide-stone-200 border-t border-stone-200 text-sm text-stone-800">
								<div className="flex flex-wrap items-center justify-between gap-x-3 py-2">
									<button
										type="button"
										onClick={() =>
											copyToClipboard(
												"+49 174 4276991",
												lang === "de"
													? "+49 174 4276991 kopiert"
													: "Copied +49 174 4276991",
											)
										}
										className="inline-flex min-h-11 flex-wrap items-center gap-x-1 text-left font-semibold text-[#0b1913] hover:text-emerald-800 cursor-pointer"
									>
										<span>Barleben (DE)</span>
										<span className="inline-flex items-center gap-2 whitespace-nowrap tabular-nums">
											+49 174 4276991
											<Copy className="h-3 w-3 opacity-55" />
										</span>
									</button>
									<button
										type="button"
										onClick={() =>
											copyToClipboard(
												"sales@de-linker.com",
												lang === "de"
													? "sales@de-linker.com kopiert"
													: "Copied sales@de-linker.com",
											)
										}
										data-testid="copy-sales-email"
										className="inline-flex min-h-11 items-center gap-2 whitespace-nowrap text-emerald-800 hover:underline cursor-pointer"
									>
										<span>sales@de-linker.com</span>
										<Copy className="h-3 w-3 opacity-70" />
									</button>
								</div>
								<div className="flex flex-wrap items-center justify-between gap-x-3 py-2">
									<button
										type="button"
										onClick={() =>
											copyToClipboard(
												"+86 133 1289 2178",
												lang === "de"
													? "+86 133 1289 2178 kopiert"
													: "Copied +86 133 1289 2178",
											)
										}
										className="inline-flex min-h-11 flex-wrap items-center gap-x-1 text-left font-semibold text-[#0b1913] hover:text-emerald-800 cursor-pointer"
									>
										<span>Engineering &amp; WA</span>
										<span className="inline-flex items-center gap-2 whitespace-nowrap tabular-nums">
											+86 133 1289 2178
											<Copy className="h-3 w-3 opacity-55" />
										</span>
									</button>
									<button
										type="button"
										onClick={() =>
											copyToClipboard(
												"chester@de-linker.com",
												lang === "de"
													? "chester@de-linker.com kopiert"
													: "Copied chester@de-linker.com",
											)
										}
										className="inline-flex min-h-11 items-center gap-2 whitespace-nowrap text-emerald-800 hover:underline cursor-pointer"
									>
										<span>chester@de-linker.com</span>
										<Copy className="h-3 w-3 opacity-70" />
									</button>
								</div>
							</div>
						</div>
					</div>

					<div className="lg:col-span-7">{desk}</div>
				</div>

				<div className="mt-6 grid grid-cols-1 gap-5 md:grid-cols-3">
					{t.desk.faqs.map((fq, idx) => (
						<div key={fq.q} className="rounded-2xl bg-[#f4f3ee] p-5">
							<span className="font-mono-tech text-[10.5px] font-bold text-emerald-800">
								0{idx + 1}
							</span>
							<strong className="mt-1 block text-sm font-bold text-[#0b1913]">
								{fq.q}
							</strong>
							<p className="mt-2 text-xs leading-relaxed text-stone-600">
								{fq.a}
							</p>
						</div>
					))}
				</div>

				{children}
			</div>
		</section>
	);
}
export function LandingFooter({ t }: { t: SiteCopy }) {
	return (
		<footer className="border-t border-stone-900/10 bg-[#f5f4ef] py-10 text-xs text-stone-600">
			<div className="mx-auto flex max-w-[1640px] flex-wrap items-center justify-between gap-4 px-6 md:px-14">
				<div className="flex items-center gap-4">
					<BrandMark className="h-5 w-auto opacity-90" />
					<span className="font-medium text-stone-700">{t.footer.legal}</span>
				</div>
				<div className="flex flex-wrap items-center gap-7 font-semibold">
					<a
						href={t.footer.impressumUrl}
						target="_blank"
						rel="noopener noreferrer"
						className="hover:text-[#0b1913] transition"
					>
						{t.footer.impressum}
					</a>
					<a
						href={t.footer.privacyUrl}
						target="_blank"
						rel="noopener noreferrer"
						className="hover:text-[#0b1913] transition"
					>
						{t.footer.privacy}
					</a>
					<button
						type="button"
						onClick={() => window.revisitCkyConsent?.()}
						className="hover:text-[#0b1913] transition cursor-pointer"
					>
						{t.footer.cookies}
					</button>
				</div>
			</div>
		</footer>
	);
}
