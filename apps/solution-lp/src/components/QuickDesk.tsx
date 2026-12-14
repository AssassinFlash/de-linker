import { motion } from "framer-motion";
import { lpAsset } from "../landing";

import {
	ArrowRight,
	Copy,
	FileCheck2,
	MessageCircle,
	Phone,
	X,
} from "lucide-react";
import { useRef, useState } from "react";
interface Props {
	isDe: boolean;
	waUrl: string;
	openContact: () => void;
	onCopyText: (value: string, label: string) => void;
}
export function QuickDesk({ isDe, waUrl, onCopyText, openContact }: Props) {
	const [conciergeOpen, setConciergeOpen] = useState(false);
	const launcher = useRef<HTMLButtonElement>(null);
	function dismiss() {
		setConciergeOpen(false);
		launcher.current?.focus({ preventScroll: true });
	}

	return (
		<div className="lg:fixed lg:right-5 lg:bottom-16 lg:flex lg:flex-col lg:items-end z-40">
			{conciergeOpen && (
				<motion.div
					id="lk-quick-panel"
					onBlur={(event) => {
						const next = event.relatedTarget;
						if (next instanceof Node && !event.currentTarget.contains(next)) {
							setConciergeOpen(false);
						}
					}}
					onKeyDown={(event) => {
						if (event.key === "Escape") dismiss();
					}}
					initial={{ opacity: 0, y: 12, scale: 0.95 }}
					animate={{ opacity: 1, y: 0, scale: 1 }}
					className="lk-quick-desk max-lg:fixed max-lg:z-50 lg:max-h-[calc(100dvh-9rem)] overscroll-contain max-lg:right-3 max-lg:bottom-4 max-lg:max-w-[calc(100vw-1.5rem)] max-lg:max-h-[calc(100dvh-3rem)] lg:mb-3 w-[328px] overflow-y-auto rounded-[24px] border border-stone-900/12 bg-white text-[#0b1913] shadow-[0_24px_70px_rgba(11,25,19,0.22)]"
				>
					<div className="relative w-full overflow-hidden bg-[#0b1d16]">
						<img
							src={lpAsset("assets/raw/linker-glassdoor-two-colleagues.webp")}
							alt="Linker Team Barleben Entrance"
							className="h-40 w-full object-cover object-[center_62%]"
						/>
						<div className="pointer-events-none absolute inset-x-0 top-0 h-20 bg-gradient-to-b from-black/20 to-transparent" />
						<button
							type="button"
							autoFocus
							onClick={dismiss}
							aria-label={isDe ? "Schließen" : "Close"}
							className="absolute top-2.5 right-2.5 grid size-11 place-items-center rounded-full bg-black/50 p-1 text-white/90 hover:bg-black/75 cursor-pointer"
						>
							<X className="h-3.5 w-3.5" />
						</button>
						<div className="px-4 py-3 leading-snug text-white">
							<strong className="mb-1 block text-sm font-bold">
								Chester John &amp; Team Barleben
							</strong>
							<span className="inline-flex items-center gap-1.5 font-mono-tech text-[10px] text-emerald-300">
								<span className="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse" />
								{isDe
									? "Persönlicher Ansprechpartner (39179)"
									: "Direct Engineering Team (Barleben)"}
							</span>
						</div>
					</div>

					<div className="p-4 space-y-3 text-xs">
						<button
							type="button"
							aria-haspopup="dialog"
							onClick={openContact}
							className="flex w-full items-center justify-between rounded-xl bg-[#0b1d16] px-3.5 py-2.5 font-bold text-white transition hover:bg-emerald-900 cursor-pointer"
						>
							<span className="inline-flex items-center gap-2">
								<FileCheck2 className="h-4 w-4 text-emerald-300" />
								{isDe
									? "VDE-4110-Dossier Popup öffnen"
									: "Open VDE 4110 Dossier Modal"}
							</span>
							<ArrowRight className="h-3.5 w-3.5" />
						</button>

						<button
							type="button"
							onClick={() =>
								onCopyText(
									"sales@de-linker.com",
									isDe
										? "sales@de-linker.com kopiert"
										: "Copied sales@de-linker.com",
								)
							}
							className="flex w-full items-center justify-between rounded-xl bg-[#f4f3ee] px-3.5 py-2 font-mono-tech text-[11px] font-semibold text-[#0b1913] hover:bg-[#e9e7df] cursor-pointer"
						>
							<span>sales@de-linker.com</span>
							<Copy className="h-3.5 w-3.5 text-stone-500" />
						</button>

						<button
							type="button"
							onClick={() =>
								onCopyText(
									"chester@de-linker.com",
									isDe
										? "chester@de-linker.com kopiert"
										: "Copied chester@de-linker.com",
								)
							}
							className="flex w-full items-center justify-between rounded-xl bg-[#f4f3ee] px-3.5 py-2 font-mono-tech text-[11px] font-semibold text-[#0b1913] hover:bg-[#e9e7df] cursor-pointer"
						>
							<span>chester@de-linker.com</span>
							<Copy className="h-3.5 w-3.5 text-stone-500" />
						</button>

						<div className="grid grid-cols-2 gap-2 pt-1">
							<a
								href="tel:+491744276991"
								className="inline-flex items-center justify-center gap-1.5 rounded-xl border border-stone-200 py-2 font-bold text-[#0b1913] hover:border-stone-900"
							>
								<Phone className="h-3.5 w-3.5 text-emerald-800" />
								<span>Barleben DE</span>
							</a>
							<a
								href={waUrl}
								target="_blank"
								rel="noopener noreferrer"
								className="inline-flex items-center justify-center gap-1.5 rounded-xl bg-emerald-50 py-2 font-bold text-emerald-950 hover:bg-emerald-100"
							>
								<MessageCircle className="h-3.5 w-3.5 text-emerald-700" />
								<span>WhatsApp</span>
							</a>
						</div>
					</div>
				</motion.div>
			)}

			<button
				type="button"
				onPointerDown={(event) => {
					// Keep the toggle click from reopening a panel just dismissed by blur.
					if (conciergeOpen) event.preventDefault();
				}}
				onClick={() => (conciergeOpen ? dismiss() : setConciergeOpen(true))}
				aria-label={
					isDe ? "Engineering Schnellkontakt" : "Engineering Quick Desk"
				}
				ref={launcher}
				id="lk-open-contact"
				aria-controls={conciergeOpen ? "lk-quick-panel" : undefined}
				aria-expanded={conciergeOpen}
				data-testid="concierge-bubble"
				className="group relative flex h-13 w-13 items-center justify-center rounded-full border-2 border-white bg-[#0b1d16] text-white shadow-[0_18px_42px_rgba(11,29,22,0.32)] transition hover:scale-105 cursor-pointer"
			>
				<img
					src={lpAsset("assets/real/chester-headshot.jpg")}
					alt="Chester John"
					className="h-full w-full rounded-full object-cover"
				/>
				<span className="absolute -top-0.5 -right-0.5 flex h-4.5 w-4.5 items-center justify-center rounded-full border border-white bg-emerald-500 font-mono-tech text-[10px] font-bold text-[#06150f]">
					1
				</span>
			</button>
		</div>
	);
}
