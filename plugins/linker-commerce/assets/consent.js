/**
 * Basic mode withdrawal. CMP owns choice storage and Woo owns source cookies.
 * Disable an already loaded Google tag before its consent-update listener runs:
 * otherwise a denied update may send a cookieless ping (Advanced mode).
 */
(function () {
	'use strict';

	// CookieYes sets its consent cookie without Secure. Enforce Secure on HTTPS
	// so the cookie cannot travel in clear text over an insecure request.
	try {
		const cookieAccessor =
			Object.getOwnPropertyDescriptor(Document.prototype, 'cookie') ||
			(typeof HTMLDocument !== 'undefined' &&
				Object.getOwnPropertyDescriptor(HTMLDocument.prototype, 'cookie'));
		if (cookieAccessor?.get && cookieAccessor?.set) {
			Object.defineProperty(Document.prototype, 'cookie', {
				configurable: true,
				enumerable: cookieAccessor.enumerable,
				get: cookieAccessor.get,
				set(value) {
					if (
						window.location?.protocol === 'https:' &&
						typeof value === 'string' &&
						/^cookieyes-consent=/i.test(value.trimStart()) &&
						!/;\s*secure\b/i.test(value)
					) {
						value += '; Secure';
					}
					cookieAccessor.set.call(this, value);
				},
			});
		}
	} catch {
		/* Host objects with a fixed prototype keep their native accessor. */
	}

	// CookieYes 3.5.7 hard-codes English aria-labels even for German banners.
	// The visible translated heading is the accessible name in both languages.
	function labelPanels() {
		[
			[
				'.cky-consent-container',
				'[data-cky-tag="title"]',
				'linker-cookieyes-title',
			],
			[
				'#ckyPreferenceCenter',
				'[data-cky-tag="detail-title"]',
				'linker-cookieyes-preferences-title',
			],
		].forEach(function (entry) {
			const panel = document.querySelector(entry[0]);
			const heading = panel && panel.querySelector(entry[1]);
			if (heading) {
				heading.id = entry[2];
				panel.setAttribute('aria-labelledby', heading.id);
			}
		});
	}
	function connectNoticeReader() {
		const reader = document.querySelector('.cky-notice-des');
		if (!reader || !reader.querySelector(':scope > p')) return false;
		for (const paragraph of reader.querySelectorAll(':scope > p')) {
			for (const node of Array.from(paragraph.childNodes)) {
				if (node.nodeType !== Node.TEXT_NODE) continue;
				const words = document.createDocumentFragment();
				for (const [word] of node.data.matchAll(/\S+\s*|\s+/g)) {
					const token = document.createElement('span');
					token.className = 'lk-cky-tok';
					token.textContent = word;
					words.append(token);
				}
				node.replaceWith(words);
			}
		}

		function showRemainingText() {
			reader.toggleAttribute('data-scroll-more', reader.scrollHeight - reader.clientHeight - reader.scrollTop > 1);
		}
		function measure() {
			if (reader.scrollHeight > reader.clientHeight) {
				reader.tabIndex = 0;
			} else {
				reader.removeAttribute('tabindex');
			}
			showRemainingText();
		}
		const size = new ResizeObserver(measure);
		size.observe(reader);
		for (const paragraph of reader.children) size.observe(paragraph);
		reader.addEventListener('scroll', showRemainingText, { passive: true });
		measure();
		return true;
	}
	function connectPreferences() {
		const panel = document.querySelector('#ckyPreferenceCenter');
		const modal = panel && panel.closest('.cky-modal');
		if (!modal) {
			return false;
		}
		let open = false;
		let opener = null;
		function focusPanel(event) {
			if ((!event || event.target === modal) && open && !panel.contains(panel.ownerDocument.activeElement)) {
				panel.querySelector('[data-cky-tag="detail-close"]')?.focus();
			}
		}
		function sync() {
			const next = modal.classList.contains('cky-modal-open');
			if (next === open) {
				return;
			}
			open = next;
			if (open) {
				const active = panel.ownerDocument.activeElement;
				opener = panel.contains(active) ? null : active;
				// CookieYes resets its English name whenever the panel opens.
				labelPanels();
				// Older banners used this checkbox for the visit source. Ask again
				// with its current purpose switched off until the visitor selects it.
				const ads = panel.querySelector('#ckySwitchadvertisement');
				if (ads?.checked && cookieAllowsAds() && !currentAdReceipt()) {
					ads.checked = false;
					ads.dispatchEvent(new Event('change', { bubbles: true }));
				}
				focusPanel();
			} else {
				if (opener && opener.isConnected) {
					opener.focus();
				}
				opener = null;
			}
		}
		new window.MutationObserver(sync).observe(modal, {
			attributes: true,
			attributeFilter: ['class'],
		});
		// The native opening transition also changes visibility. Focus can be
		// unavailable at its initial hidden frame; no delay is needed afterward.
		modal.addEventListener('transitionstart', focusPanel);
		modal.addEventListener('transitionend', focusPanel);
		labelPanels();
		sync();
		return true;
	}

	document.addEventListener('DOMContentLoaded', function () {
		const revisit = document.querySelector('#tv-footer-v2 .cky-banner-element');
		if (revisit) {
			new IntersectionObserver(([entry]) => {
				revisit.toggleAttribute('data-in-view', entry.isIntersecting);
			}).observe(revisit);
		}
		queueMicrotask(function () {
			labelPanels();
			let notice = connectNoticeReader();
			let preferences = connectPreferences();
			if (notice && preferences) {
				return;
			}
			// CookieYes can insert the panel after fetching its configuration.
			const waiting = new window.MutationObserver(function () {
				notice ||= connectNoticeReader();
				if (!preferences && connectPreferences()) {
					preferences = true;
					renewSourceConsent();
				}
				if (notice && preferences) waiting.disconnect();
			});
			waiting.observe(document.body, { childList: true, subtree: true });
		});
	});
	document.addEventListener('cookieyes_consent_update', labelPanels);
	document.addEventListener('keydown', function (event) {
		if (event.key !== 'Escape') {
			return;
		}
		const close = document.querySelector('.cky-modal-open #ckyPreferenceCenter [data-cky-tag="detail-close"]');
		if (close) {
			event.preventDefault();
			close.click();
		}
	});

	function measurementId() {
		if (window.linkerConsentMeasurementID) {
			return window.linkerConsentMeasurementID;
		}
		const script = document.querySelector(
			'script[src*="googletagmanager.com/gtag/js"]'
		);
		if (!script) {
			return null;
		}
		const url = new URL(script.getAttribute('src'), location.href);
		return url.searchParams.get('id');
	}

	function clearCookies(matches) {
		const domains = [''];
		const parts = location.hostname.split('.');
		while (parts.length > 1) {
			domains.push(parts.join('.'), '.' + parts.join('.'));
			parts.shift();
		}
		document.cookie.split(';').forEach(function (cookie) {
			const name = cookie.trim().split('=')[0];
			if (!matches(name)) {
				return;
			}
			domains.forEach(function (domain) {
				document.cookie =
					name +
					'=; Max-Age=0; path=/' +
					(domain ? '; domain=' + domain : '');
			});
		});
	}

	function clearAdCookies() {
		clearCookies(name => /^_gcl_(?:au|aw|dc|gb|gs)$/.test(name));
	}
	function clearAnalyticsCookies() {
		clearCookies(name => /^_ga(?:_|$)|^_cl(?:ck|sk)$/.test(name) ||
			(window.linkerAttribution?.choice() === false && /^(?:lk_ft$|lk_attr_consent$|sbjs_)/.test(name)));
	}

	// Native CookieYes localizes this configuration immediately before loading
	// its blocker. Its first matching provider decides whether a script runs.
	window.linkerConsentGoogleLoader = function (config) {
		config?._providersToBlock?.unshift({ re: 'googletagmanager.com/gtag/js', categories: ['analytics'] });
	};

	const googleTag = 'script[src*="googletagmanager.com/gtag/js"]';
	const liveTag = googleTag + ':not([type="text/plain"]):not([type="javascript/blocked"])';
	const cfRumTag = 'script[src*="cloudflareinsights.com/beacon.min.js"]';
	const liveCfRumTag = cfRumTag + ':not([type="text/plain"])';
	const optedOut = window['ga-disable-' + measurementId()] === true;
	let statistics;
	function cookieValue(name) {
		const cookie = document.cookie.split('; ').find((entry) => entry.startsWith(name + '='));
		return cookie ? cookie.slice(name.length + 1) : '';
	}
	const existingConsent = window.location?.protocol === 'https:' ? cookieValue('cookieyes-consent') : '';
	if (existingConsent) {
		document.cookie = 'cookieyes-consent=' + existingConsent + '; Path=/; SameSite=Strict; Secure; Max-Age=31536000';
	}
	function cookieAllowsCategory(category) {
		const flags = cookieValue('cookieyes-consent').split(',');
		return flags.includes(category + ':yes') && !flags.includes(category + ':no') && !flags.includes('consent:no');
	}
	window.linkerFunctionalConsent = function () {
		// The site's CMP lists statistics but can hide the separate functional category.
		try {
			if (!cookieAllowsCategory('action')) return false;
			if (document.querySelector('#ckySwitchfunctional')) return cookieAllowsCategory('functional');
			// CookieYes inserts the panel asynchronously. Until it is present, respect an
			// explicit functional choice even if statistics were enabled separately.
			if (!document.querySelector('#ckyPreferenceCenter #ckySwitchanalytics') &&
				cookieValue('cookieyes-consent').split(',').some((flag) => flag.startsWith('functional:'))) {
				return cookieAllowsCategory('functional');
			}
			return cookieAllowsAnalytics();
		} catch {
			return false;
		}
	};
	function cookieAllowsAnalytics() {
		return cookieAllowsCategory('analytics');
	}
	function cookieAllowsAds() {
		return cookieAllowsCategory('advertisement');
	}
	function currentAdReceipt() {
		return cookieValue('lk_ads_consent') === '1';
	}
	function adsAllowed() {
		return cookieAllowsAnalytics() && cookieAllowsAds() && currentAdReceipt();
	}
	// Site Kit queues its config after this script. Keep private search terms,
	// password reset and receipt keys out of the first page_view as well as events.
	function searchPath(url) {
		if (url.searchParams.has('s') || /^\/(?:de\/)?search(?:\/|$)/i.test(url.pathname)) {
			return url.pathname.startsWith('/de/') ? '/de/search/' : '/search/';
		}
		return '';
	}
	const clickKeys = ['gclid', 'gbraid', 'wbraid'];
	const campaignKeys = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_id', 'utm_term', 'utm_content'];
	const validTag = /^[a-zA-Z0-9._~-]{1,128}$/;
	function analyticsUrl(value, campaign) {
		if (!value) return '';
		const url = new URL(value);
		if (url.origin !== location.origin) return url.origin + '/';
		const safe = new URL(searchPath(url) || url.pathname, url.origin);
		if (campaign) {
			for (const key of adsAllowed() ? campaignKeys.concat(clickKeys) : campaignKeys) {
				const tag = url.searchParams.get(key);
				if (tag && validTag.test(tag)) safe.searchParams.set(key, tag);
			}
		}
		return safe.href;
	}
	const pageContext = {
		page_location: analyticsUrl(location.href, true),
		page_referrer: analyticsUrl(document.referrer, false),
	};
	if (searchPath(new URL(location.href))) pageContext.page_title = 'Search';
	const isAccountSurface = /^\/(?:de\/mein-konto|my-account)(?:\/|$)/i.test(location.pathname);
	if (isAccountSurface && typeof window.gtag === 'function') {
		// Enhanced Measurement installs its own DOM listeners, independently of gtag('event').
		window.gtag('policy', 'detect_form_interaction_events', () => false);
		window.gtag('policy', 'detect_form_submit_events', () => false);

		// Site Kit redeclares gtag after this script. Both versions write to the
		// same queue, where the Google tag later installs its live push handler.
		const layer = window.dataLayer ||= [];
		function filterFormEvents(push) {
			return function (...items) {
				const kept = items.filter(item => {
					const name = item?.[0] === 'event' ? item[1] : item?.event;
					return name !== 'form_start' && name !== 'form_submit';
				});
				return kept.length ? push.apply(this, kept) : this.length;
			};
		}
		let push = filterFormEvents(layer.push);
		Object.defineProperty(layer, 'push', {
			configurable: true,
			get: () => push,
			set: next => { push = filterFormEvents(next); },
		});
	}
	if (typeof window.gtag === 'function') {
		// Enhanced measurement reads the raw query independently of page_location.
		const privateKeys = ['q', 's', 'search', 'query', 'keyword', 'contact_order', 'linker_key', 'key', 'login'];
		window.gtag('policy', 'get_url', function (_container, _permission, data) {
			if (data.component !== 'query') return true;
			if (clickKeys.includes(data.queryKey)) {
				return adsAllowed() && validTag.test(new URL(location.href).searchParams.get(data.queryKey) || '');
			}
			return !privateKeys.includes(data.queryKey);
		});
		window.gtag('set', pageContext);
		window.gtag('set', 'allow_google_signals', false);
		window.gtag('set', 'allow_ad_personalization_signals', false);
		window.gtag('set', 'url_passthrough', true);
		window.gtag('set', 'ads_data_redaction', true);
	}

	const siteKitMap = window._googlesitekitConsentCategoryMap;
	const marketingSignals = siteKitMap?.marketing;
	let advertising;
	let lastAnalytics;
	function syncAdConsent(notifyTabs = false) {
		const analytics = cookieValue('cookieyes-consent') ? cookieAllowsAnalytics() : statistics === true;
		const ads = adsAllowed();
		// Site Kit independently reads and processes WP marketing updates. Only
		// expose its PHP-mapped signals when both current purposes permit them.
		if (siteKitMap && marketingSignals) siteKitMap.marketing = ads ? marketingSignals : [];
		if (!ads) clearAdCookies();
		if (advertising === ads && lastAnalytics === analytics) return;
		const firstVisit = advertising === undefined;
		if (notifyTabs && advertising && statistics) consentChannel?.postMessage('withdrawn');
		advertising = ads;
		lastAnalytics = analytics;
		// The global denied defaults hold the first config until the visitor
		// decides. An early denied update would end Google's wait before then.
		if ((firstVisit && !analytics) || typeof window.gtag !== 'function') return;
		// Site Kit may already have queued its first config while the tag was
		// inert. Refresh that queued context and the live tag on later changes.
		pageContext.page_location = analyticsUrl(location.href, true);
		window.gtag('set', pageContext);
		// The first collect can run as soon as this update is processed.
		// Send statistics with advertising before Site Kit mirrors each choice.
		window.gtag('consent', 'update', {
			analytics_storage: analytics ? 'granted' : 'denied',
			ad_storage: ads ? 'granted' : 'denied',
			ad_user_data: ads ? 'granted' : 'denied',
			ad_personalization: 'denied',
		});
	}

	const eventFields = {
		generate_lead: ['lead_surface'],
		form_start: ['lead_surface'],
		whatsapp_click: ['surface'],
		mailto_click: ['surface'],
		copy_email: ['surface'],
		solution_dwell_90s: ['solution_path'],
		configurator_start: [],
		configurator_complete: [],
		configurator_export_pdf: ['export_type'],
		genie_open: ['surface', 'page_type'],
		genie_ask: ['surface', 'page_type'],
		genie_handoff: [],
		datasheet_download: ['brand', 'doc_kind'],
		sign_up: ['business_type', 'country'],
	};
	window.linkerTrack = function (name, params = {}) {
		if (isAccountSurface && name === 'form_start') return false;
		const allowed = cookieValue('cookieyes-consent') ? cookieAllowsAnalytics() : statistics === true;
		if (optedOut || !allowed || statistics === false || typeof window.gtag !== 'function' || !Object.hasOwn(eventFields, name)) return false;
		const payload = { page_lang: document.documentElement.lang.startsWith('de') ? 'de' : 'en' };
		for (const field of eventFields[name]) {
			if (params[field]) payload[field] = params[field];
		}
		window.gtag('event', name, payload);
		return true;
	};

	document.addEventListener('click', function (event) {
		const link = event.target.closest?.('a[data-doc-kind]');
		if (link) window.linkerTrack('datasheet_download', { brand: link.dataset.docBrand, doc_kind: link.dataset.docKind });
		const wa = event.target.closest?.('a[href^="https://wa.me/"]');
		if (wa) window.linkerTrack('whatsapp_click', { surface: wa.closest('footer') ? 'footer' : 'body' });
		const mail = event.target.closest?.('a[href^="mailto:"]');
		if (mail) window.linkerTrack('mailto_click', { surface: mail.closest('footer') ? 'footer' : 'body' });
		const handoff = event.target.closest?.('[data-genie-handoff], .linker-genie-app a[href^="mailto:"], .linker-genie-hero__surface a[href^="mailto:"], .linker-genie-app a[href^="https://wa.me/"], .linker-genie-hero__surface a[href^="https://wa.me/"]');
		if (handoff) window.linkerTrack('genie_handoff');
	});

	document.addEventListener('copy', function () {
		const selected = String(window.getSelection?.() || '').trim().toLowerCase();
		if (selected.includes('chester@de-linker.com') || selected.includes('sales@de-linker.com')) {
			window.linkerTrack('copy_email', { surface: searchPath(new URL(location.href)) || location.pathname });
		}
	});

	if (/^\/(solution|de\/loesung)\//.test(location.pathname)) {
		const timer = setTimeout(function () {
			if (document.visibilityState !== 'hidden') {
				window.linkerTrack('solution_dwell_90s', { solution_path: location.pathname });
			}
		}, 90000);
		window.addEventListener('pagehide', () => clearTimeout(timer), { once: true });
	}

	function releaseTag() {
		function swapHeldScript(held, attrs) {
			const tag = document.createElement('script');
			tag.src = held.getAttribute('src') || held.src;
			if (attrs.async) tag.async = true;
			if (attrs.defer) tag.defer = true;
			if (attrs.beacon != null) tag.setAttribute('data-cf-beacon', attrs.beacon);
			tag.dataset[attrs.released] = '1';
			held.replaceWith(tag);
		}
		const held = document.querySelector(googleTag + '[type="text/plain"]');
		const id = measurementId();
		if (held && id && window['ga-disable-' + id] !== true && !document.querySelector(liveTag)) {
			window['ga-disable-' + id] = false;
			swapHeldScript(held, { async: true, released: 'linkerGtagReleased' });
		}
		const heldCf = document.querySelector(cfRumTag + '[type="text/plain"]');
		if (!heldCf || document.querySelector(liveCfRumTag)) return;
		swapHeldScript(heldCf, {
			defer: true,
			beacon: heldCf.getAttribute('data-cf-beacon'),
			released: 'linkerCfRumReleased',
		});
	}
	let clarityTag;
	function releaseClarity() {
		if (!window.linkerClarityProject || clarityTag) return;
		if (window.clarity != null && typeof window.clarity !== 'function') return;
		window.clarity = window.clarity || function () {
			(window.clarity.q = window.clarity.q || []).push(arguments);
		};
		window.clarity('consentv2', {analytics_Storage: 'granted', ad_Storage: 'denied'});
		clarityTag = document.createElement('script');
		clarityTag.async = true;
		clarityTag.src = 'https://www.clarity.ms/tag/' + encodeURIComponent(window.linkerClarityProject);
		document.head.append(clarityTag);
	}
	function withdrawClarity() {
		// ConsentV2 and pagehide both flush Clarity's collector before unloading.
		// Gate its two transports for the remainder of this withdrawn document.
		function isCollector(url) {
			let target;
			try { target = new URL(url, document.baseURI); } catch { return false; }
			return target.protocol === 'https:' && target.hostname.endsWith('.clarity.ms') && target.pathname === '/collect';
		}
		const beacon = navigator.sendBeacon?.bind(navigator);
		if (beacon) {
			navigator.sendBeacon = (url, data) => isCollector(url) || beacon(url, data);
		}
		const open = XMLHttpRequest.prototype.open;
		XMLHttpRequest.prototype.open = function (method, url, ...args) {
			if (isCollector(url)) this.send = () => this.abort();
			return open.call(this, method, url, ...args);
		};
		if (typeof window.clarity === 'function') {
			window.clarity('consentv2', {analytics_Storage: 'denied', ad_Storage: 'denied'});
		}
	}
	// CookieYes changes the shared cookie but emits its event only in the active tab.
	const consentChannel = window.BroadcastChannel ? new BroadcastChannel('linker-analytics-consent') : null;
	if (consentChannel) consentChannel.onmessage = function () {
		if (!cookieAllowsAnalytics()) setStatistics(false);
		else syncAdConsent();
	};
	function setStatistics(allowed, notifyTabs = false) {
		const id = measurementId();
		const previous = statistics;
		statistics = allowed;
		if (window.linkerAttribution) window.linkerAttribution.onConsentChange();
		if (id) window['ga-disable-' + id] = optedOut || !allowed;
		syncAdConsent(notifyTabs);
		if (allowed) {
			releaseTag();
			releaseClarity();
		} else if (previous !== false) {
			if (notifyTabs && previous === true) consentChannel?.postMessage('withdrawn');
			if (clarityTag) withdrawClarity();
			clearAnalyticsCookies();
			if (clarityTag || document.querySelector(liveTag) || document.querySelector('script[data-linker-cf-rum-released]')) location.reload();
		}
	}
	syncAdConsent();
	document.addEventListener('DOMContentLoaded', function () {
		if (cookieAllowsAnalytics()) setStatistics(true);
		else syncAdConsent();
	});
	let confirmingChoice;
	let renewalShown = false;
	function currentDisclosure() {
		const category = document.querySelector('#ckyDetailCategoryanalytics [data-cky-tag="detail-category-description"]');
		return category?.textContent.includes('lk_ft') || false;
	}
	function adDisclosure() {
		const category = document.querySelector('#ckyDetailCategoryadvertisement [data-cky-tag="detail-category-description"]');
		return category?.textContent.includes('ad_user_data') || false;
	}
	function renewSourceConsent() {
		const version = window.linkerAttributionConfig?.version;
		const flags = cookieValue('cookieyes-consent').split(',');
		if (renewalShown || !flags.includes('action:yes') || !cookieAllowsAnalytics()) return;
		const renewSource = version && currentDisclosure() && cookieValue('lk_attr_consent') !== version;
		const renewAds = adDisclosure() && cookieAllowsAds() && !currentAdReceipt();
		if (!renewSource && !renewAds) return;
		if (typeof window.revisitCkyConsent === 'function') {
			renewalShown = true;
			window.revisitCkyConsent();
		}
	}
	document.addEventListener('click', event => {
		const button = event.target.closest?.('[data-cky-tag]');
		if (!event.isTrusted || !['accept-button', 'detail-accept-button', 'detail-save-button'].includes(button?.dataset.ckyTag)) return;
		confirmingChoice = event;
	}, true);
	document.addEventListener('DOMContentLoaded', renewSourceConsent);
	document.addEventListener('cookieyes_consent_update', function (event) {
		const accepted = event.detail?.accepted;
		if (!window.linkerFunctionalConsent()) {
			try {
				for (const key of ['linkerCompareIds', 'linker-draft-active', 'lk_proactive_inquiry_seen',
					'linker-comparison-draft', 'linker-roof-imagery-choice', 'linker-preliminary-inquiry',
					'linker-inquiry-edit', 'linker.contact.language.v1', 'linker-project-brief-draft',
					'linker-genie-entry-tab', 'linker-genie-entry-draft', 'linker-genie-turn-failure']) {
					if (sessionStorage.getItem(key) !== null) sessionStorage.removeItem(key);
				}
				for (let i = sessionStorage.length - 1; i >= 0; i--) {
					const key = sessionStorage.key(i);
					if (key?.startsWith('linker-preliminary-inquiry-pending:') || key?.startsWith('linker-genie-turn-failure:v2:')) {
						sessionStorage.removeItem(key);
					}
				}
			} catch { /* An inaccessible store cannot be used. */ }
			try {
				for (const key of ['linker-genie-peek-visit', 'linker-genie-peek-dismissed-until']) {
					if (localStorage.getItem(key) !== null) localStorage.removeItem(key);
				}
			} catch { /* Local storage can be unavailable independently. */ }
			try { window.indexedDB?.deleteDatabase('linker-genie-attachments'); } catch { /* Private browsing. */ }
		}
		const flags = cookieValue('cookieyes-consent').split(',');
		const version = window.linkerAttributionConfig?.version;
		if (version && flags.includes('action:yes')) {
			if (confirmingChoice?.eventPhase && currentDisclosure() && cookieAllowsAnalytics() && accepted?.includes('analytics')) {
				document.cookie = 'lk_attr_consent=' + version + '; Path=/; SameSite=Lax; Secure; Max-Age=15552000';
			} else if (!cookieAllowsAnalytics() && cookieValue('lk_attr_consent')) {
				document.cookie = 'lk_attr_consent=; Path=/; SameSite=Lax; Secure; Max-Age=0';
			}
		}
		if (confirmingChoice?.eventPhase && adDisclosure() && cookieAllowsAnalytics() && cookieAllowsAds() && accepted?.includes('advertisement')) {
			document.cookie = 'lk_ads_consent=1; Path=/; SameSite=Lax; Secure; Max-Age=31536000';
		} else if (currentAdReceipt() && (!cookieAllowsAnalytics() || !cookieAllowsAds())) {
			document.cookie = 'lk_ads_consent=; Path=/; SameSite=Lax; Secure; Max-Age=0';
		}
		setStatistics(cookieValue('cookieyes-consent') ? cookieAllowsAnalytics() : Array.isArray(accepted) && accepted.includes('analytics'), true);
	}, true);
	document.addEventListener('wp_listen_for_consent_change', function (event) {
		if (Object.hasOwn(event.detail || {}, 'statistics')) {
			setStatistics(cookieValue('cookieyes-consent') ? cookieAllowsAnalytics() : event.detail.statistics === 'allow', true);
		} else if (Object.hasOwn(event.detail || {}, 'marketing')) {
			syncAdConsent(true);
		}
	}, true);
})();
