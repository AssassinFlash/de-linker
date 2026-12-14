import { BrandMark } from "./BrandMark";
import type { SiteCopy } from "../data/copy";

import { useState, useEffect } from "react";
import { MessageCircle, FileCheck2, Phone } from "lucide-react";
import { otherLanguageUrl } from "../landing";
export function LandingHeader({
	t,
	waUrl,
	onOpenDrawer,
	onOpenDossier,
}: {
	t: SiteCopy;
	waUrl: string;
	onOpenDrawer: () => void;
	onOpenDossier: () => void;
}) {
	const lang = t.langCode;
	const [navScrolled, setNavScrolled] = useState(false);
	useEffect(() => {
		const onScroll = () => setNavScrolled(window.scrollY > 20);
		window.addEventListener("scroll", onScroll, { passive: true });
		onScroll();
		return () => window.removeEventListener("scroll", onScroll);
	}, []);
	return (
		<header
			className={`lk-site-top sticky top-0 z-40 w-full border-b transition-all duration-300 ${
				navScrolled
					? "border-stone-900/10 bg-white/96 shadow-[0_12px_36px_rgba(11,25,19,0.07)]"
					: "border-black/6 bg-white/92"
			} text-[#0b1913] backdrop-blur-2xl`}
		>
			<div
				className={`mx-auto flex max-w-[1640px] items-center justify-between gap-2 px-3 min-[380px]:px-5 sm:gap-4 transition-all duration-300 md:px-14 xl:px-5 min-[1420px]:px-14 ${
					navScrolled ? "h-17" : "h-20"
				}`}
			>
				<div className="flex shrink-0 items-center gap-4">
					<a href="#top" aria-label="Linker Technology GmbH">
						<BrandMark className="h-7 w-auto shrink-0 object-contain" />
					</a>
					<span className="hidden min-[840px]:max-xl:inline-block border-l border-stone-900/15 pl-3.5 font-mono-tech text-[11px] font-semibold text-stone-500">
						{t.nav.entity}
					</span>
				</div>

				<nav className="hidden xl:flex items-center gap-3 min-[1420px]:gap-4 min-[1500px]:gap-6 whitespace-nowrap text-[13.5px] font-medium text-stone-600">
					<a
						href="#linker-standard"
						className="font-semibold text-[#0b1913] hover:text-emerald-800 transition"
					>
						{t.nav.linkerStandard}
					</a>
					<a href="#einsatzfelder" className="hover:text-[#0b1913] transition">
						{t.nav.scenarios}
					</a>
					<a
						href="#systemportfolio"
						className="hover:text-[#0b1913] transition"
					>
						{t.nav.portfolio}
					</a>
					<a href="#praxis" className="hover:text-[#0b1913] transition">
						{t.nav.cinema}
					</a>
					<a href="#vorabcheck" className="hover:text-[#0b1913] transition">
						{t.nav.precheck}
					</a>
					<a href="#projektkontakt" className="hover:text-[#0b1913] transition">
						{t.nav.contact}
					</a>
				</nav>

				<div className="flex items-center gap-1.5 min-[380px]:gap-2.5 xl:gap-1.5 min-[1420px]:gap-2.5">
					<button
						type="button"
						onClick={onOpenDossier}
						data-testid="header-dossier-trigger"
						className="hidden min-h-11 whitespace-nowrap md:inline-flex items-center gap-1.5 rounded-full border border-emerald-900/20 bg-emerald-50/75 px-3.5 py-1.5 text-xs font-bold text-emerald-950 transition hover:border-emerald-900 hover:bg-emerald-100 cursor-pointer"
					>
						<FileCheck2 className="h-3.5 w-3.5 text-emerald-700" />
						<span>{lang === "de" ? "VDE-Dossier" : "VDE Dossier"}</span>
					</button>

					<a
						href="tel:+491744276991"
						className="hidden min-h-11 lg:inline-flex whitespace-nowrap items-center gap-1.5 px-2 text-xs font-semibold text-stone-700 hover:text-emerald-800"
					>
						<Phone className="h-3.5 w-3.5 text-emerald-700" />
						+49 174 4276991
					</a>

					<a
						href={otherLanguageUrl()}
						lang={lang === "de" ? "en" : "de"}
						hrefLang={lang === "de" ? "en" : "de"}
						className="inline-flex size-11 shrink-0 justify-center items-center rounded-full border border-stone-300 text-xs font-bold text-stone-800 transition hover:border-stone-900"
					>
						{t.nav.langToggle}
					</a>

					<a
						href={waUrl}
						target="_blank"
						rel="noopener noreferrer"
						aria-label="WhatsApp"
						className="inline-flex size-11 shrink-0 items-center justify-center rounded-full border border-stone-300 text-emerald-800 transition hover:border-emerald-800 hover:bg-emerald-50"
					>
						<MessageCircle className="h-4 w-4" />
					</a>

					<button
						type="button"
						onClick={onOpenDrawer}
						className="inline-flex min-h-11 items-center rounded-full bg-[#0b1d16] px-3 py-1 min-[380px]:px-4 text-xs font-bold text-white transition hover:bg-emerald-900"
					>
						{t.nav.cta}
					</button>
				</div>
			</div>
		</header>
	);
}
