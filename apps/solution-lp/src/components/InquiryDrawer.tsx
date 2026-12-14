import { LandingDialog } from "./LandingDialog";
import type { SiteCopy } from "../data/copy";

import type { ReactNode } from "react";
import { motion, AnimatePresence } from "framer-motion";
import { ShieldCheck, X } from "lucide-react";
export function InquiryDrawer({
	t,
	drawerOpen,
	close,
	children,
}: {
	t: SiteCopy;
	drawerOpen: boolean;
	close: () => void;
	children: ReactNode;
}) {
	const lang = t.langCode;
	return (
		<AnimatePresence>
			{drawerOpen && (
				<LandingDialog
					labelledBy="drawer-title"
					close={close}
					className="justify-end bg-stone-950/45 backdrop-blur-sm"
				>
					<motion.div
						initial={{ x: "100%" }}
						animate={{ x: 0 }}
						exit={{ x: "100%" }}
						transition={{ type: "spring", stiffness: 360, damping: 34 }}
						className="h-full w-full max-w-[540px] scroll-pt-24 overflow-y-auto overscroll-contain bg-white px-4 pb-6 text-[#0b1913] shadow-2xl sm:px-6"
					>
						<div className="sticky top-0 z-10 mb-4 flex items-center justify-between gap-3 border-b border-stone-200 bg-white py-3">
							<div className="flex items-center gap-2.5">
								<span className="hidden h-9 w-9 shrink-0 items-center sm:flex justify-center rounded-full bg-[#0b1d16] text-emerald-300">
									<ShieldCheck className="h-4 w-4" />
								</span>
								<span className="text-xs font-bold">
									Chester John —{" "}
									{lang === "de"
										? "Applikations-Engineering"
										: "Engineering Desk"}
								</span>
							</div>
							<button
								type="button"
								onClick={close}
								className="inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-full bg-[#f5f4ef] px-3.5 py-2 text-xs font-semibold text-stone-700 cursor-pointer"
							>
								<X className="h-3.5 w-3.5" />
								{t.modalClose}
							</button>
						</div>

						{children}
					</motion.div>
				</LandingDialog>
			)}
		</AnimatePresence>
	);
}
