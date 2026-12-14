import type { GoalId } from "../systems.ts";

export interface ScenarioScene {
	id: string;
	num: string;
	goal: GoalId;
	mvPreset?: boolean;
	badge: string;
	siteTag: string;
	title: string;
	headline: string;
	sub: string;
	mainImg: string;
	insetImg: string;
	insetCaption: string;
	hardwareImg: string;
	hardwareName: string;
	systemChain: string[];
	telemetry: { label: string; value: string; delta: string }[];
	ctaLabel: string;
}

export interface BrandLensItem {
	id: string;
	brand: string;
	model: string;
	siteImg: string;
	siteLocation: string;
	hardwareImg: string;
	powerBand: string;
	gridCerts: string;
	padAndNoise: string;
	summary: string;
}

export interface SiteCopy {
	langCode: string;

	nav: {
		entity: string;
		linkerStandard: string;
		scenarios: string;
		portfolio: string;
		risks: string;
		cinema: string;
		precheck: string;
		contact: string;
		cta: string;
		langToggle: string;
	};
	hero: {
		tag: string;
		h1B: [string, string];

		sub: string;
		barStep1: string;
		barStep2: string;
		barStep3: string;
		barEmailLabel: string;
		barEmailPh: string;
		barPreviewLabel: string;
		barCtaPortfolio: string;
		barCtaInquire: string;
		ctaPortfolio: string;
		ctaFilm: string;
		ctaInquire: string;
		stats: { val: string; lbl: string; detail: string }[];
		assurances: string[];
		teamBadge: string;
		heroSiteCaption: string;
		heroInsetCaption: string;
	};
	scenarios: {
		kicker: string;
		title: [string, string];
		sub: string;
		filmstripLabel: string;
		scenes: ScenarioScene[];
	};
	risks: {
		kicker: string;
		title: [string, string];
		sub: string;
		stage1: {
			num: string;
			tag: string;
			title: string;
			desc: string;
			matrixBtn: string;
			brands: BrandLensItem[];
		};
		stage2: {
			num: string;
			tag: string;
			title: string;
			desc: string;
			img: string;
			meterImg: string;
			meterCaption: string;
			simTitle: string;
			simNormalBtn: string;
			simActiveBtn: string;
			zone1Label: string;
			zone1Normal: string;
			zone1Dimmed: string;
			zone2Label: string;
			zone2Value: string;
			statusNoteNormal: string;
			statusNoteDimmed: string;
		};
		stage3: {
			num: string;
			tag: string;
			title: string;
			desc: string;
			img: string;
			certBtn: string;
			netAcTitle: string;
			grossLabel: string;
			lossLabel: string;
			netLabel: string;
			tiersTitle: string;
			tiers: { band: string; code: string; note: string }[];
		};
	};
	architect: {
		toggleOpenBtn: string;
		toggleCloseBtn: string;
		kicker: string;
		title: [string, string];
		sub: string;
		goals: {
			id: "peak" | "ev" | "ups" | "pv14a";
			label: string;
			short: string;
		}[];
		presetsLabel: string;
		csvDropIdle: string;
		csvDropActive: string;
		trafoLabel: string;
		peakLabel: string;
		pvLabel: string;
		filterSts: string;
		filterDc: string;
		filterQuiet: string;
		kpiSizing: string;
		kpiRule: string;
		kpiPad: string;
		viewHardware: string;
		viewSchematic: string;
		viewRlm: string;
		listHeading: string;
		filteredOutPrefix: string;
		open8BrandMatrix: string;
		sendBlueprintBtn: string;
		printSheetBtn: string;
		padBlueprintTitle: string;
		sldTitle: string;
		rlmLegendRaw: string;
		rlmLegendNet: string;
		rlmLegendLimit: string;
	};
	cinema: {
		kicker: string;
		title: [string, string];
		sub: string;
		liveTag: string;
		videos: {
			label: string;
			src: string;
			poster: string;
			cap: string;
			loc: string;
		}[];
		docs: { tag: string; title: string; sub: string; img: string }[];
	};
	desk: {
		kicker: string;
		title: [string, string];
		steps: { num: string; title: string; desc: string }[];
		gmbhTitle: string;
		gmbhAddr: string;
		faqTitle: string;
		faqs: { q: string; a: string }[];
	};
	form: {
		kicker: string;
		title: string;
		attachedLabel: string;
		scales: { id: string; title: string; sub: string }[];
		nameLabel: string;
		namePh: string;
		emailLabel: string;
		emailPh: string;
		countryLabel: string;
		countries: {
			code: "DE" | "AT" | "NL" | "BE" | "CH" | "EU";
			label: string;
		}[];
		notesLabel: string;
		notesPh: string;
		gdpr: string;
		submit: string;
		whatsapp: string;
		err: string;
		okTitle: string;
		okBody: string;
		resetBtn: string;
		lineDe: string;
		lineEng: string;
	};
	footer: {
		legal: string;
		impressum: string;
		impressumUrl: string;
		privacy: string;
		privacyUrl: string;
		cookies: string;
	};
	modalClose: string;
}
