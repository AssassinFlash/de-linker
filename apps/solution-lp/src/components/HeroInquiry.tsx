import type { SiteCopy } from "../data/copy";

import type { FormEvent, SetStateAction } from "react";
import { ArrowRight } from "lucide-react";
import type { CountryCode, GoalId } from "../data/systems";
import type { ArchitectInputs } from "../data/rlmEngine";
import type { LeadFormState, EditInquiry } from "../inquiryDraft";
export function HeroInquiry({
	t,
	archInputs,
	form,
	changeSite,
	setForm,
	handleHeroBarStart,
}: {
	t: SiteCopy;
	archInputs: ArchitectInputs;
	form: LeadFormState;
	changeSite: (edit: SetStateAction<ArchitectInputs>) => void;
	setForm: EditInquiry;
	handleHeroBarStart: (e: FormEvent<HTMLFormElement>) => void;
}) {
	return (
		<form
			data-lp-form="hero"
			onSubmit={handleHeroBarStart}
			className="w-full rounded-[28px] bg-white/96 p-3 text-left text-[#0b1913] shadow-[0_32px_90px_rgba(0,0,0,0.26)] backdrop-blur-2xl xl:rounded-full xl:px-5 xl:py-3"
		>
			<div className="grid grid-cols-1 items-center gap-3 md:grid-cols-2 xl:grid-cols-12">
				<div className="xl:col-span-3 px-3 py-1 xl:border-r xl:border-stone-900/10">
					<label
						htmlFor="hero-goal"
						className="block font-mono-tech text-[10px] font-bold uppercase tracking-wider text-stone-400"
					>
						{t.hero.barStep1}
					</label>
					<select
						id="hero-goal"
						disabled={form.pending}
						value={archInputs.goal}
						onChange={(e) => {
							const g = e.target.value as GoalId;
							changeSite((p) => ({
								...p,
								goal: g,
								requireSts: g === "ups" ? true : p.requireSts,
							}));
						}}
						className="mt-0.5 w-full bg-transparent text-sm font-bold text-[#0b1913] focus:outline-none cursor-pointer"
					>
						{t.architect.goals.map((g) => (
							<option key={g.id} value={g.id} className="text-stone-900">
								{g.label}
							</option>
						))}
					</select>
				</div>

				<div className="xl:col-span-2 px-3 py-1 xl:border-r xl:border-stone-900/10">
					<label
						htmlFor="hero-scale"
						className="block font-mono-tech text-[10px] font-bold uppercase tracking-wider text-stone-400"
					>
						{t.hero.barStep2}
					</label>
					<select
						id="hero-scale"
						disabled={form.pending}
						value={form.scale}
						onChange={(e) => setForm((p) => ({ ...p, scale: e.target.value }))}
						className="mt-0.5 w-full bg-transparent text-sm font-bold text-[#0b1913] focus:outline-none cursor-pointer"
					>
						{t.form.scales.map((sc) => (
							<option key={sc.id} value={sc.id} className="text-stone-900">
								{sc.title}
							</option>
						))}
					</select>
				</div>

				<div className="xl:col-span-2 px-3 py-1 xl:border-r xl:border-stone-900/10">
					<label
						htmlFor="hero-country"
						className="block font-mono-tech text-[10px] font-bold uppercase tracking-wider text-stone-400"
					>
						{t.hero.barStep3}
					</label>
					<select
						id="hero-country"
						disabled={form.pending}
						value={form.country}
						onChange={(e) => {
							const cc = e.target.value as CountryCode;
							setForm((p) => ({ ...p, country: cc }));
							changeSite((p) => ({ ...p, country: cc }));
						}}
						className="mt-0.5 w-full bg-transparent text-sm font-bold text-[#0b1913] focus:outline-none cursor-pointer"
					>
						{t.form.countries.map((c) => (
							<option key={c.code} value={c.code} className="text-stone-900">
								{c.label}
							</option>
						))}
					</select>
				</div>

				<div className="xl:col-span-3 px-3 py-1">
					<label
						htmlFor="hero-work-email"
						className="block font-mono-tech text-[10px] font-bold uppercase tracking-wider text-emerald-800"
					>
						{t.hero.barEmailLabel}
					</label>
					<input
						disabled={form.pending}
						id="hero-work-email"
						type="email"
						value={form.email}
						onChange={(e) =>
							setForm((p) => ({ ...p, email: e.target.value, error: "" }))
						}
						placeholder={t.hero.barEmailPh}
						className="mt-0.5 w-full bg-transparent text-sm font-semibold text-[#0b1913] placeholder:text-stone-400 focus:outline-none"
					/>
				</div>

				<div className="md:col-span-2 xl:col-span-2">
					<button
						disabled={form.pending}
						type="submit"
						className="flex w-full items-center justify-center gap-2 whitespace-nowrap rounded-full bg-[#0b1d16] px-5 py-4 text-xs font-bold text-white transition hover:bg-emerald-900 cursor-pointer"
					>
						<span>{t.hero.barCtaInquire}</span>
						<ArrowRight className="h-3.5 w-3.5 shrink-0" />
					</button>
				</div>
			</div>
		</form>
	);
}
