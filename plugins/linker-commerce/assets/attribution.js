(() => {
	'use strict';
	const slot = '[data-linker-attribution-inputs]';
	const config = window.linkerAttributionConfig;
	if (!config) return;
	const lifetime = 15552000;
	const local = 'localStorage', session = 'sessionStorage';

	function store(area, key, value) {
		try {
			const storage = window[area];
			if (value === undefined) return JSON.parse(storage.getItem(key));
			if (value === null) storage.removeItem(key);
			else storage.setItem(key, JSON.stringify(value));
		} catch { }
	}
	function cookie(key) {
		const hit = document.cookie.match('(?:^|; )' + key + '=([^;]*)');
		try { return hit && decodeURIComponent(hit[1]); } catch { return ''; }
	}
	function choice() {
		const cmp = cookie('cookieyes-consent');
		if (cmp !== null) {
			const flags = cmp.split(',');
			if (!flags.includes('action:yes')) return null;
			if (flags.includes('consent:no') || flags.includes('analytics:no')) return false;
			return (flags.includes('analytics:yes') && cookie('lk_attr_consent') === config.version) || null;
		}
		const bridge = cookie('wp_consent_statistics');
		if (bridge === 'deny') return false;
		return (bridge === 'allow' && window.wp_has_consent?.('statistics') && cookie('lk_attr_consent') === config.version) || null;
	}
	function persist(value, age) {
		document.cookie = 'lk_ft=' + value + '; Path=/; SameSite=Lax; Secure; Max-Age=' + age;
	}
	function remainingAge(touch) {
		const seconds = lifetime - Math.floor((Date.now() - Date.parse(touch?.t)) / 1000);
		return seconds > 0 && seconds <= lifetime ? seconds : 0;
	}
	function channel(host, token) {
		const raw = token;
		token = token.replace('openai', 'chatgpt').replace('anthropic', 'claude');
		for (const [name, domains] of Object.entries(config.ai)) {
			if (token.includes(name) || domains.some(d => host === d || host.endsWith('.' + d))) return name;
		}
		const aliases = {twitter: 'x', fb: 'facebook', ig: 'instagram', yt: 'youtube', li: 'linkedin'};
		const social = aliases[raw] || raw;
		for (const [name, domains] of Object.entries(config.social || {})) {
			if (social === name || domains.some(d => host === d || host.endsWith('.' + d))) return name;
		}
		if (/(^|\.)google\.(com|de|at|ch|dk|co\.uk)$/.test(host) || raw === 'google' || query.has('gclid')) return 'google';
		if (/(^|\.)bing\.com$/.test(host) || raw === 'bing' || query.has('msclkid')) return 'bing';
		return raw ? 'utm' : host ? 'referral' : 'direct';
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
	const enteredAt = new Date().toISOString().replace(/\.\d{3}Z$/, 'Z');
	const tab = (choice() === true && store(session, 'lk_tt')) || { first: entry, last: entry };
	if (entry.s !== 'direct') tab.last = entry;
	let first, last, consented;

	function update(consent) {
		if (consent === false && (consented || cookie('lk_ft') || store(local, 'lk_ft') || store(local, 'lk_lt') || store(session, 'lk_lt') || store(session, 'lk_tt'))) {
			if (cookie('lk_ft')) persist('', 0);
			store(local, 'lk_ft', null);
			store(local, 'lk_lt', null);
			store(session, 'lk_lt', null);
			store(session, 'lk_tt', null);
			tab.first = tab.last = entry;
		}
		first = tab.first;
		last = tab.last;
		if (consent === true) {
			const mirror = store(local, 'lk_ft');
			let saved = mirror;
			try { saved = JSON.parse(cookie('lk_ft')) || mirror; } catch { }
			let age = remainingAge(saved);
			const promote = (age ? saved : first).s === 'direct' && entry.s !== 'direct';
			if (!age || promote) {
				saved = { ...(promote ? entry : first), t: enteredAt };
				age = lifetime;
			}
			first = saved;
			const value = JSON.stringify(first);
			if (cookie('lk_ft') !== value) persist(encodeURIComponent(value), age);
			if (JSON.stringify(mirror) !== value) store(local, 'lk_ft', first);
			const localLast = store(local, 'lk_lt');
			if (entry.s === 'direct') {
				last = remainingAge(localLast) ? localLast : store(session, 'lk_lt') || last;
				// Older session-only records have no timestamp.
				if (last.t && !remainingAge(last)) last = tab.last = entry;
			}
			const nonDirect = last.s === 'direct' ? null : { ...last, t: last.t || enteredAt };
			if (JSON.stringify(localLast) !== JSON.stringify(nonDirect)) store(local, 'lk_lt', nonDirect);
			store(session, 'lk_lt', nonDirect);
			store(session, 'lk_tt', tab);
		}
		consented = consent;
		window.linkerWooConsent?.(consent);
		document.querySelectorAll(slot).forEach(hydrate);
	}
	function hydrate(container) {
		if (!container) return;
		container.replaceChildren();
		for (const [touch, row] of [['first', first], ['last', last]]) {
			const fields = {source: row.s, referrer: row.r, utm_source: row.u, landing_url: row.l};
			if (touch === 'first') fields.ts = row.t || '';
			for (const [key, value] of Object.entries(fields)) {
				container.append(Object.assign(document.createElement('input'), {type: 'hidden', name: 'linker_attr_' + touch + '_' + key, value}));
			}
		}
	}
	window.linkerAttribution = { onConsentChange: () => update(choice()), choice };
	update(choice());
	document.addEventListener('DOMContentLoaded', () => document.querySelectorAll(slot).forEach(hydrate));
	document.addEventListener('linker:inquiry-form-mounted', e => hydrate(e.target.querySelector(slot)));
	document.addEventListener('click', ({target}) => {
		if (!target.matches?.('.lk-heard-from input')) return;
		const set = target.closest('fieldset').dataset;
		target.checked = set.selected !== target.value;
		set.selected = target.checked ? target.value : '';
	});
	document.addEventListener('submit', e => { if (e.target.querySelector(slot)) update(choice()); }, true);
})();
