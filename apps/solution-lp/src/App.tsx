import React, {
	useCallback,
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from "react";
import { COPY, ScenarioScene } from "./data/copy";
import { PORTFOLIO_FAMILIES, type PortfolioFamily } from "./data/portfolio";
import {
	ArchitectInputs,
	runSystemArchitect,
	SAMPLE_RLM_PROFILES,
} from "./data/rlmEngine";
import {
	ApplicationsTheatre,
	UnifiedProofSection,
} from "./components/BentoTraps";
import { LinkerIdentitySection } from "./components/LinkerIdentitySection";
import { SystemPortfolio } from "./components/SystemPortfolio";
import { SystemArchitect } from "./components/SystemArchitect";
import { attachEstimate, detachEstimate, selectionText } from "./data/estimate";
import { ExpressForm } from "./components/ExpressForm";
import { SmartConversionPopups } from "./components/SmartConversionPopups";

import { config } from "./landing";
import { detachSiteSelection, updateShortlist } from "./inquiryDraft";
import { useLandingInquiry } from "./useLandingInquiry";
import { LandingHeader } from "./components/LandingHeader";
import { HeroInquiry } from "./components/HeroInquiry";
import { LandingHero } from "./components/LandingHero";
import { LandingContact, LandingFooter } from "./components/LandingContact";
import { InquiryDrawer } from "./components/InquiryDrawer";
import { LandingMedia, type Lightbox } from "./components/LandingMedia";
import { LandingPrint } from "./components/LandingPrint";
export const App: React.FC = () => {
	const lang = config.lang;
	const t = COPY[lang];

	const [archInputs, setArchInputs] = useState<ArchitectInputs>(() => ({
		goal: "peak",
		country: "DE",
		trafoKva: 400,
		peakKw: Math.max(...SAMPLE_RLM_PROFILES.metal_de.series96),
		existingPvKwp: 180,
		requireSts: false,
		requireDcPv: false,
		requireLowNoise: false,
		customSeries: SAMPLE_RLM_PROFILES.metal_de.series96,
	}));
	const [selectedSystemId, setSelectedSystemId] = useState<string | null>(null);

	const archResult = useMemo(
		() => runSystemArchitect(archInputs, lang),
		[archInputs, lang],
	);

	const chosenMatch = archInputs.csvStatus
		? null
		: (archResult.matched.find((m) => m.system.id === selectedSystemId) ??
			archResult.primaryMatch);

	const { form, setForm, handleFormSubmit, sendLead } = useLandingInquiry(
		t.form.err,
	);
	function changeSite(edit: React.SetStateAction<ArchitectInputs>) {
		if (form.pending) return;
		if (!form.submitted) setForm(detachSiteSelection);
		setSelectedSystemId(null);
		setArchInputs(edit);
	}

	function chooseSystem(id: string) {
		if (id === chosenMatch?.system.id) return;
		if (form.pending) return;
		if (!form.submitted) setForm(detachEstimate);
		setSelectedSystemId(id);
	}

	const [drawerOpen, setDrawerOpen] = useState(false);
	const { shortlistIds } = form;
	const [lightbox, setLightbox] = useState<Lightbox | null>(null);
	const [videoIdx, setVideoIdx] = useState(0);
	const [videoModalIdx, setVideoModalIdx] = useState<number | null>(null);
	const [portfolioModalOpen, setPortfolioModalOpen] = useState(false);
	const [toastMsg, setToastMsg] = useState("");
	const toastTimerRef = useRef<number | null>(null);
	const [openFullPopupCounter, setOpenFullPopupCounter] = useState(0);
	const copyToClipboard = useCallback(
		async (value: string, success: string) => {
			let message = success;
			try {
				await navigator.clipboard.writeText(value);
				if (["sales@de-linker.com", "chester@de-linker.com"].includes(value)) {
					window.linkerTrack?.("copy_email", { surface: location.pathname });
				}
			} catch {
				message = lang === "de" ? "Kopieren nicht möglich" : "Unable to copy";
			}
			setToastMsg(message);
			if (toastTimerRef.current) window.clearTimeout(toastTimerRef.current);
			toastTimerRef.current = window.setTimeout(() => setToastMsg(""), 2400);
		},
		[lang],
	);

	useEffect(
		() => () => {
			if (toastTimerRef.current !== null)
				window.clearTimeout(toastTimerRef.current);
		},
		[],
	);
	const waUrl = useMemo(() => {
		const bp =
			selectionText(form.selection) ||
			`${form.scale} (${t.architect.goals.find((g) => g.id === archInputs.goal)?.label || "C&I Storage"})`;
		const msg =
			lang === "de"
				? `Guten Tag Chester, Anfrage zum C&I-Speicherprojekt (${form.country}): ${bp}.`
				: `Hello Chester, C&I battery project inquiry (${form.country}): ${bp}.`;
		return `https://wa.me/8613312892178?text=${encodeURIComponent(msg)}`;
	}, [
		form.selection,
		form.country,
		form.scale,
		archInputs.goal,
		t.architect.goals,
		lang,
	]);

	const [deskVisit, visitDesk] = useState(0);
	useLayoutEffect(() => {
		// Move focus with the form update, before the next input event.
		// A buyer or autofill may already have chosen another desk field.
		if (
			!deskVisit ||
			document.activeElement?.closest('form[data-lp-form="desk"]')
		)
			return;
		const name = document.getElementById("desk-name");
		name?.focus({ preventScroll: true });
		name?.scrollIntoView({ block: "center", behavior: "instant" });
	}, [deskVisit]);

	function focusInlineDesk() {
		const enter = () => visitDesk((n) => n + 1);
		// A product inquiry transfers to the form once the background is
		// interactive. Closing the dialog normally still restores its opener.
		const dialog = document.querySelector("dialog.lk-landing-dialog[open]");
		if (dialog) dialog.addEventListener("close", enter, { once: true });
		else enter();
	}

	function handleHeroBarStart(e?: React.FormEvent) {
		if (e) e.preventDefault();
		const goalLabel =
			t.architect.goals.find((g) => g.id === archInputs.goal)?.label || "";
		setForm((prev) => ({
			...prev,
			selection: prev.selection || { title: goalLabel, fromHero: true },
			submitted: false,
		}));
		focusInlineDesk();
	}

	function handleSendBlueprint() {
		if (archInputs.csvStatus) return;
		setForm((prev) => ({
			...prev,
			...attachEstimate(lang, archInputs, archResult, chosenMatch),
			estimateRemoved: false,
			submitted: false,
		}));
		focusInlineDesk();
	}

	function handleToggleShortlist(fam: PortfolioFamily) {
		setForm((prev) => {
			const ids = prev.shortlistIds;
			return updateShortlist(
				prev,
				ids.includes(fam.id)
					? ids.filter((id) => id !== fam.id)
					: [...ids, fam.id],
			);
		});
	}

	function handleInquireWithShortlist(overrideFamily?: PortfolioFamily) {
		setForm((prev) => {
			const ids = prev.shortlistIds;
			return updateShortlist(
				prev,
				overrideFamily && !ids.includes(overrideFamily.id)
					? [...ids, overrideFamily.id]
					: ids,
				true,
			);
		});
		focusInlineDesk();
	}

	function handleInquireScenario(scene: ScenarioScene) {
		const scale = scene.mvPreset ? "500kw-5mwh" : "135-500kw";
		setForm((prev) => ({
			...prev,
			scale,
			selection: { title: `${scene.title}: ${scene.hardwareName}` },
			submitted: false,
		}));
		focusInlineDesk();
	}

	const shortlistedFamilies = useMemo(
		() => PORTFOLIO_FAMILIES.filter((f) => shortlistIds.includes(f.id)),
		[shortlistIds],
	);

	const matrixImg = "assets/hardware/three-brands-ci-lineup.webp";

	const deskProps = { t, form, setForm, onSubmit: handleFormSubmit, waUrl };
	return (
		<>
			<div className="no-print">
				<div id="top" className="min-h-screen bg-[#f5f4ef] text-[#0b1913]">
					<LandingHero
						t={t}
						setLightbox={setLightbox}
						setVideoModalIdx={setVideoModalIdx}
						header={
							<LandingHeader
								t={t}
								waUrl={waUrl}
								onOpenDrawer={() => setDrawerOpen(true)}
								onOpenDossier={() => setOpenFullPopupCounter((c) => c + 1)}
							/>
						}
						bar={
							<HeroInquiry
								t={t}
								form={form}
								setForm={setForm}
								archInputs={archInputs}
								changeSite={changeSite}
								handleHeroBarStart={handleHeroBarStart}
							/>
						}
					>
						<SmartConversionPopups
							t={t}
							lang={lang}
							form={form}
							setForm={setForm}
							waUrl={waUrl}
							shortlistedFamilies={shortlistedFamilies}
							onClearShortlist={() =>
								setForm((prev) => updateShortlist(prev, []))
							}
							onJumpToShortlistInquiry={() => handleInquireWithShortlist()}
							hasOtherModalOpen={Boolean(
								drawerOpen ||
								lightbox ||
								videoModalIdx !== null ||
								portfolioModalOpen,
							)}
							onQuickSubmitLead={sendLead}
							toastMsg={toastMsg}
							onCopyText={copyToClipboard}
							externalOpenFullCounter={openFullPopupCounter}
						/>
					</LandingHero>
					<LinkerIdentitySection
						lang={lang}
						onOpenLightbox={(src, title) => setLightbox({ src, title })}
						onJumpToInquiry={(note) => {
							setForm((prev) => ({
								...prev,
								selection: { title: note },
								submitted: false,
							}));
							focusInlineDesk();
						}}
					/>

					<ApplicationsTheatre
						t={t}
						lang={lang}
						onInquireScenario={handleInquireScenario}
						onOpenLightbox={(src, title) => setLightbox({ src, title })}
						onOpenVideoModal={(idx) => setVideoModalIdx(idx)}
					/>
					<SystemPortfolio
						lang={lang}
						shortlistIds={shortlistIds}
						onToggleShortlist={handleToggleShortlist}
						onInquireWithShortlist={handleInquireWithShortlist}
						onCopyText={copyToClipboard}
						onModalOpenStateChange={setPortfolioModalOpen}
					/>
					<UnifiedProofSection
						t={t}
						lang={lang}
						videoIdx={videoIdx}
						setVideoIdx={setVideoIdx}
						onOpenLightbox={(src, title) => setLightbox({ src, title })}
						onOpenVideoModal={(idx) => setVideoModalIdx(idx)}
					/>

					<LandingContact
						t={t}
						setLightbox={setLightbox}
						copyToClipboard={copyToClipboard}
						desk={<ExpressForm {...deskProps} idPrefix="desk" />}
					>
						<SystemArchitect
							t={t}
							lang={lang}
							dark={false}
							inputs={archInputs}
							setInputs={changeSite}
							result={archResult}
							chosenMatch={chosenMatch}
							setSelectedSystemId={chooseSystem}
							onSendBlueprint={handleSendBlueprint}
							onOpen8BrandMatrix={() =>
								setLightbox({
									src: matrixImg,
									title: t.cinema.docs[1].title,
								})
							}
						/>
					</LandingContact>
					<LandingFooter t={t} />
				</div>
				<InquiryDrawer
					t={t}
					drawerOpen={drawerOpen}
					close={() => setDrawerOpen(false)}
				>
					<ExpressForm {...deskProps} idPrefix="drawer" />
				</InquiryDrawer>
				<LandingMedia
					t={t}
					lightbox={lightbox}
					videoModalIdx={videoModalIdx}
					closePhoto={() => setLightbox(null)}
					setVideoModalIdx={setVideoModalIdx}
				/>
			</div>
			<LandingPrint
				t={t}
				archInputs={archInputs}
				archResult={archResult}
				chosenMatch={chosenMatch}
			/>
		</>
	);
};
