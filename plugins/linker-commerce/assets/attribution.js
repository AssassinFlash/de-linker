(() => {
	'use strict';
	const forms = '.linker-contact-form, .linker-inquiry-form';
	const lifetime = 15552000;
	const local = 'localStorage', session = 'sessionStorage';

	function store(area, key, value) {
		try {
			const storage = window[area];
			if (value === undefined) return JSON.parse(storage.getItem(key));
			if (value === null) storage.removeItem(key);
			else storage.setItem(key, JSON.stringify(value));
		} catch { /* No storage. */ }
	}
	function cookie(key) {
		const hit = document.cookie.match('(?:^|; )' + key + '=([^;]*)');
		try { return hit && decodeURIComponent(hit[1]); } catch { return ''; }
	}
	function allowed() {
		const cmp = cookie('cookieyes-consent');
		if (cmp === null) return cookie('wp_consent_statistics') === 'allow' && window.wp_has_consent?.('statistics') === true;
		const flags = cmp.split(',');
		return flags.includes('analytics:yes') && !flags.includes('consent:no') && !flags.includes('analytics:no');
	}
	function persist(value, age) {
		document.cookie = 'lk_ft=' + value + '; Path=/; SameSite=Lax; Secure; Max-Age=' + age;
	}
	function channel(host, token) {
		const ai = {
			chatgpt: /(^|\.)(chatgpt|openai)\.com$/, perplexity: /(^|\.)perplexity\.ai$/,
			copilot: /^(copilot\.microsoft\.com|edgeservices\.bing\.com)$/,
			claude: /(^|\.)(claude\.ai|anthropic\.com)$/, gemini: /^gemini\.google\.com$/,
		};
		token = token.replace('openai', 'chatgpt').replace('anthropic', 'claude');
		for (const name of Object.keys(ai)) if (ai[name].test(host) || token.includes(name)) return name;
		if (/(^|\.)google\.(com|de|at|ch|dk|co\.uk)$/.test(host) || token === 'google' || query.has('gclid')) return 'google';
		if (/(^|\.)bing\.com$/.test(host) || token === 'bing' || query.has('msclkid')) return 'bing';
		return token ? 'utm' : host ? 'referral' : 'direct';
	}
	const query = new URLSearchParams(location.search);
	const u = (query.get('utm_source') || '').toLowerCase().match(/^[a-z0-9._~-]{1,64}$/)?.[0] || '';
	let r = '', host = '';
	if (document.referrer) {
		const ref = new URL(document.referrer);
		host = ref.hostname.replace(/^www\./, '');
		if ([location.hostname.replace(/^www\./, ''), 'de-linker.com'].includes(host) || !/^https?:$/.test(ref.protocol) || ref.username || ref.password) host = '';
		else r = ref.origin + '/';
	}
	const l = /@|%40/i.test(location.pathname) ? '' : location.pathname.slice(0, 300);
	const entry = { s: channel(host, u), r, u, l };
	const tab = store(session, 'lk_tt') || { first: entry, last: entry };
	if (entry.s !== 'direct') tab.last = entry;
	let first, last, consented;

	function update(consent) {
		if (!consent && (consented || cookie('lk_ft') || store(local, 'lk_ft'))) {
			persist('', 0);
			store(local, 'lk_ft', null);
			store(session, 'lk_lt', null);
			tab.first = tab.last = entry;
		}
		first = tab.first;
		last = tab.last;
		if (consent) {
			const mirror = store(local, 'lk_ft');
			let saved = mirror;
			try { saved = JSON.parse(cookie('lk_ft')) || mirror; } catch { /* Use mirror. */ }
			let age = lifetime - Math.floor((Date.now() - Date.parse(saved?.t)) / 1000);
			if (!(age > 0 && age <= lifetime)) {
				saved = { ...first, t: new Date().toISOString().replace(/\.\d{3}Z$/, 'Z') };
				age = lifetime;
			}
			first = saved;
			const value = JSON.stringify(first);
			if (cookie('lk_ft') !== value) persist(encodeURIComponent(value), age);
			if (JSON.stringify(mirror) !== value) store(local, 'lk_ft', first);
			if (entry.s === 'direct') last = store(session, 'lk_lt') || last;
			store(session, 'lk_lt', last);
		}
		consented = consent;
		store(session, 'lk_tt', tab);
		document.querySelectorAll(forms).forEach(hydrate);
	}
	function hydrate(form) {
		const slot = form.querySelector('[data-linker-attribution-inputs]');
		if (!slot) return;
		slot.replaceChildren();
		for (const [touch, row] of [['first', first], ['last', last]]) {
			const fields = {source: row.s, referrer: row.r, utm_source: row.u, landing_url: row.l};
			if (touch === 'first') fields.ts = row.t || '';
			for (const [key, value] of Object.entries(fields)) {
				slot.append(Object.assign(document.createElement('input'), {type: 'hidden', name: 'linker_attr_' + touch + '_' + key, value}));
			}
		}
	}
	window.linkerAttribution = { onConsentChange: update };
	const woo = window.wc_order_attribution;
	const consent = allowed();
	if (woo?.params) woo.params.allowTracking = consent;
	update(consent);
	document.addEventListener('DOMContentLoaded', () => document.querySelectorAll(forms).forEach(hydrate));
	document.addEventListener('linker:inquiry-form-mounted', e => hydrate(e.target.closest('form') || e.target));
	document.addEventListener('click', ({target}) => {
		if (!target.matches?.('.lk-heard-from input')) return;
		const set = target.closest('fieldset').dataset;
		target.checked = set.selected !== target.value;
		set.selected = target.checked ? target.value : '';
	});
	document.addEventListener('submit', e => { if (e.target.matches(forms)) update(allowed()); }, true);
})();
