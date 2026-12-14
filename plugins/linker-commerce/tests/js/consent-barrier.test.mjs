/**
 * The pre-consent barrier's browser half. CookieYes releases a held tag after
 * analytics consent; this script re-blocks on withdrawal. location.reload is
 * read-only in jsdom, so the test rewrites that one call before evaluating
 * the file it still requires to contain.
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { test } from 'node:test';

const require = createRequire(import.meta.url);
const { JSDOM } = require('../../../linker-tools/node_modules/jsdom');
const source = readFileSync(new URL('../../assets/consent.js', import.meta.url), 'utf8');

function page(html, options = {}) {
	assert.match(source, /location\.reload\(\)/);
	const dom = new JSDOM(html, {
		url: 'http://linker.test/',
		runScripts: 'outside-only',
		...options,
	});
	const { window } = dom;
	window.linkerConsentMeasurementID = 'G-TEST201123';
	window.__reloads = 0;
	window.calls = window.dataLayer = [];
	window.gtag = (...args) => window.dataLayer.push(args);
	window.eval(source.replace('location.reload()', 'window.__reloads += 1'));
	return window;
}

function consent(window, detail) {
	window.document.dispatchEvent(
		new window.CustomEvent('wp_listen_for_consent_change', { detail })
	);
}

test('analytics consent releases the tag once and does not reload', () => {
	const window = page(
		'<script id="google_gtagjs-js" type="text/plain" data-cookieyes="cookieyes-analytics" src="https://www.googletagmanager.com/gtag/js?id=G-TEST201123"></script>'
	);
	window.document.cookie = '_ga=GA1.1.fixture';

	consent(window, { statistics: 'allow' });

	assert.equal(window['ga-disable-G-TEST201123'], false);
	assert.equal(window.__reloads, 0);
	assert.match(window.document.cookie, /_ga=/);
	assert.equal(
		window.document.querySelector('script').dataset.linkerGtagReleased,
		'1'
	);
});

const held = '<script type="text/plain" src="https://www.googletagmanager.com/gtag/js?id=GT-TAG"></script>';

test('a returning consented visit releases one live tag on the next page', async () => {
	const window = page(held);
	window.document.cookie = 'cookieyes-consent=action:yes,analytics:yes,advertisement:no';
	await new Promise((done) => window.document.addEventListener('DOMContentLoaded', done));
	window.document.dispatchEvent(new window.Event('cookieyes_consent_update'));
	consent(window, {statistics: 'allow'});
	assert.equal(window.document.scripts.length, 1);
	assert.equal(window.document.scripts[0].type, '');
	assert.equal(window.document.scripts[0].async, true);
	assert.equal(window.document.scripts[0].dataset.linkerGtagReleased, '1');
	assert.equal(window['ga-disable-G-TEST201123'], false);
});

test('a first or rejected visit leaves the Google script inert', async () => {
	for (const cookie of ['', 'cookieyes-consent=action:yes,analytics:no']) {
		const window = page(held);
		if (cookie) window.document.cookie = cookie;
		await new Promise((done) => window.document.addEventListener('DOMContentLoaded', done));
		window.document.dispatchEvent(new window.Event('cookieyes_consent_update'));
		assert.equal(window.document.scripts.length, 1);
		assert.equal(window.document.scripts[0].type, 'text/plain');
	}
});

test('only consented Genie funnel events send their approved fields and language', () => {
	const window = page('<html lang="de-DE">' + held);
	const events = [
		['genie_open', { surface: 'floating', page_type: 'faq' }],
		['genie_ask', { surface: 'floating', page_type: 'faq' }],
		['generate_lead', { lead_surface: 'genie_inquiry' }],
		['generate_lead', { lead_surface: 'genie_contact' }],
		['generate_lead', { lead_surface: 'inquiry' }],
	];
	function send() {
		for (const [name, params] of events) {
			window.linkerTrack(name, { ...params, email: 'someone@example.invalid', message: 'private note', search_term: 'private question' });
		}
		window.linkerTrack('someone@example.invalid', {});
	}
	const measured = () => JSON.parse(JSON.stringify(window.calls.filter(call => call[0] === 'event')));
	send();
	consent(window, { statistics: 'deny' });
	send();
	assert.deepEqual(measured(), []);
	consent(window, { statistics: 'allow' });
	send();
	const approved = events.map(([name, params]) => ['event', name, { page_lang: 'de', ...params }]);
	assert.deepEqual(measured(), approved);
	consent(window, { statistics: 'deny' });
	send();
	assert.deepEqual(measured(), approved);
});

test('account pages exclude form activity and still measure partner registration and page views', () => {
	for (const path of ['/my-account/', '/de/mein-konto/', '/de/mein-konto/kontodaten/']) {
		const window = page(held, { url: 'https://linker.test' + path });
		const policies = new Map(window.calls.filter(c => c[0] === 'policy').map(c => [c[1], c[2]]));
		for (const name of ['detect_form_interaction_events', 'detect_form_submit_events']) {
			assert.equal(policies.get(name)?.('GT-TAG', name, {}), false);
		}
		// Site Kit defines gtag again and the Google loader attaches its own queue reader.
		const pending = window.dataLayer.push;
		const received = [];
		window.dataLayer.push = function (...items) {
			received.push(...items);
			return pending.apply(this, items);
		};
		window.gtag = function () { window.dataLayer.push(arguments); };

		consent(window, { statistics: 'allow' });
		assert.equal(window.linkerTrack('form_start', { lead_surface: 'inquiry' }), false);
		assert.equal(window.linkerTrack('sign_up', { country: 'DE' }), true);
		window.gtag('event', 'form_start');
		window.gtag('event', 'form_submit');
		window.gtag('event', 'page_view');
		window.gtag('event', 'user_engagement');
		assert.deepEqual(received.filter(c => c[0] === 'event').map(c => c[1]), ['sign_up', 'page_view', 'user_engagement']);
		window.close();
	}
});

test('business forms continue measuring starts, submissions and leads', () => {
	for (const path of ['/contact/', '/de/kontakt/', '/for-epc/', '/my-account-help/']) {
		const window = page(held, { url: 'https://linker.test' + path });
		assert.equal(window.calls.some(c => c[0] === 'policy' && c[1].startsWith('detect_form_')), false);
		consent(window, { statistics: 'allow' });
		assert.equal(window.linkerTrack('form_start', { lead_surface: 'inquiry' }), true);
		window.gtag('event', 'form_submit');
		assert.equal(window.linkerTrack('generate_lead', { lead_surface: 'inquiry' }), true);
		assert.deepEqual(window.calls.filter(c => c[0] === 'event').map(c => c[1]), ['form_start', 'form_submit', 'generate_lead']);
		window.close();
	}
});

test('GA attribution preserves campaign tags and excludes private receipt, search and referral values', () => {
	const window = page(held, {
		url: 'https://linker.test/contact/?contact_order=wc_order_secret&utm_source=partner#private',
		referrer: 'https://linker.test/?s=someone@example.invalid',
	});
	const config = window.calls.find(call => call[0] === 'set')[1];
	assert.equal(config.page_location, 'https://linker.test/contact/?utm_source=partner');
	assert.equal(config.page_referrer, 'https://linker.test/search/');
});

test('Google click IDs only enter the first location after both current choices, with bounded safe values', () => {
	const url = new URL('https://linker.test/contact/?gclid=ABC._~-123&gbraid=GB1&wbraid=WB1&utm_id=camp.1&linker_key=secret');
	const window = page(held, { url: url.href, beforeParse(win) {
		win._googlesitekitConsentCategoryMap = { marketing: ['ad_storage', 'ad_user_data'] };
		win.document.cookie = 'cookieyes-consent=action:yes,analytics:yes,advertisement:yes';
	}});
	const context = window.calls.find(([kind]) => kind === 'set')[1];
	const policy = window.calls.find(([kind]) => kind === 'policy')[2];
	const marketing = () => Array.from(window._googlesitekitConsentCategoryMap.marketing);
	const updates = () => window.calls.filter(([kind]) => kind === 'consent').map(call => call[2]);
	assert.deepEqual(marketing(), []);
	assert.equal(context.page_location, 'https://linker.test/contact/?utm_id=camp.1');
	assert.equal(policy(null, null, {component: 'query', queryKey: 'gclid'}), false);

	window.document.cookie = 'lk_ads_consent=1; Path=/; Secure';
	consent(window, { marketing: 'allow' });
	assert.deepEqual(marketing(), ['ad_storage', 'ad_user_data']);
	assert.deepEqual([...new URL(context.page_location).searchParams], [
		['utm_id', 'camp.1'], ['gclid', 'ABC._~-123'], ['gbraid', 'GB1'], ['wbraid', 'WB1'],
	]);
	assert.equal(policy(null, null, {component: 'query', queryKey: 'gclid'}), true);
	assert.equal(updates().at(-1).ad_storage, 'granted');
	assert.equal(updates().at(-1).ad_user_data, 'granted');
	assert.ok(updates().every(state => state.ad_personalization === 'denied'));
	for (const [key, value] of [['url_passthrough', true], ['ads_data_redaction', true], ['allow_google_signals', false], ['allow_ad_personalization_signals', false]]) {
		assert.ok(window.calls.some(call => call[0] === 'set' && call[1] === key && call[2] === value));
	}

	for (const invalid of ['x'.repeat(129), 'has space', 'id@address']) {
		const bad = new URL('https://linker.test/');
		for (const tag of ['gclid', 'gbraid', 'wbraid', 'utm_campaign']) bad.searchParams.set(tag, invalid);
		const other = page(held, { url: bad.href, beforeParse(win) {
			win.document.cookie = 'cookieyes-consent=analytics:yes,advertisement:yes';
			win.document.cookie = 'lk_ads_consent=1; Path=/; Secure';
		}});
		assert.equal(other.calls.find(([kind]) => kind === 'set')[1].page_location, 'https://linker.test/');
		other.close();
	}
	window.close();
});

test('withdrawing either purpose clears linker cookies on host and parent domain and locks Site Kit marketing', () => {
	for (const refusal of ['analytics:no,advertisement:yes', 'analytics:yes,advertisement:no']) {
		const window = page(held, { url: 'https://www.linker.test/', beforeParse(win) {
			win._googlesitekitConsentCategoryMap = { marketing: ['ad_storage', 'ad_user_data'] };
			win.document.cookie = 'cookieyes-consent=action:yes,analytics:yes,advertisement:yes';
			win.document.cookie = 'lk_ads_consent=1; Path=/; Secure';
		}});
		const { document } = window;
		for (const key of ['au', 'aw', 'dc', 'gb', 'gs']) {
			document.cookie = '_gcl_' + key + '=test; Path=/';
			document.cookie = '_gcl_' + key + '=parent; Path=/; Domain=linker.test';
		}
		document.cookie = '_ga=fixture; Path=/';
		document.cookie = 'unrelated=keep; Path=/';
		document.cookie = 'cookieyes-consent=action:yes,' + refusal;
		document.dispatchEvent(new window.CustomEvent('cookieyes_consent_update'));
		consent(window, { marketing: 'allow' }); // A vendor marketing-only update follows the CMP.
		assert.ok(!document.cookie.includes('_gcl_'));
		assert.ok(!document.cookie.includes('lk_ads_consent='));
		assert.ok(document.cookie.includes('_ga=') === refusal.startsWith('analytics:yes'));
		assert.ok(document.cookie.includes('unrelated=keep'));
		assert.deepEqual(Array.from(window._googlesitekitConsentCategoryMap.marketing), []);
		const last = window.calls.filter(([kind]) => kind === 'consent').at(-1)[2];
		assert.equal(last.ad_storage, 'denied');
		assert.equal(last.ad_user_data, 'denied');
		assert.equal(last.ad_personalization, 'denied');
		window.close();
	}
});

test('search terms never reach GA page titles, locations, or the following page referrer', () => {
	for (const prefix of ['/', '/de/']) {
		const base = 'https://linker.test' + prefix;
		for (const search of [base + 'search/private%40example.invalid/', base + '?s=private%40example.invalid']) {
			const url = new URL(search);
			url.searchParams.set('utm_source', 'partner');
			const results = page('<title>Search results for private@example.invalid</title>' + held, { url: url.href });
			const config = results.calls.find(call => call[0] === 'set')[1];
			assert.equal(config.page_location, base + 'search/?utm_source=partner');
			assert.equal(config.page_title, 'Search');

			const next = page(held, { url: base + 'products/', referrer: url.href });
			assert.equal(next.calls.find(call => call[0] === 'set')[1].page_referrer, base + 'search/');
		}
	}
});

test('the Google tag can read campaign attribution but cannot collect a raw site search term', () => {
	const window = page(held);
	const policy = window.calls.find(call => call[0] === 'policy' && call[1] === 'get_url')[2];
	for (const queryKey of ['q', 's', 'search', 'query', 'keyword']) {
		assert.equal(policy('GT-TAG', 'get_url', {component: 'query', queryKey}), false);
	}
	assert.equal(policy('GT-TAG', 'get_url', {component: 'query', queryKey: 'utm_source'}), true);
	assert.equal(policy('GT-TAG', 'get_url', {component: 'host'}), true);
});

test('Woo account-claim and password-reset parameters stay out of GA location and referrer', () => {
	for (const path of [
		'/my-account/register/?linker_inquiry=17&linker_key=wc_order_private',
		'/my-account/lost-password/?key=private&login=private%40example.invalid',
	]) {
		const url = new URL(path, 'https://linker.test');
		const window = page(held, { url: url.href, referrer: url.href });
		const config = window.calls.find(call => call[0] === 'set')[1];
		assert.equal(config.page_location, url.origin + url.pathname);
		assert.equal(config.page_referrer, url.origin + url.pathname);
	}
});

test('withdrawing analytics re-blocks, clears measurement cookies, and reloads a live tag', () => {
	const window = page(
		'<script id="google_gtagjs-js" src="https://www.googletagmanager.com/gtag/js?id=G-TEST201123"></script>'
	);
	consent(window, { statistics: 'allow' });
	window.document.cookie = '_ga=GA1.1.fixture';

	consent(window, { statistics: 'deny' });

	assert.equal(window['ga-disable-G-TEST201123'], true);
	assert.equal(window.document.cookie.includes('_ga='), false);
	assert.equal(window.__reloads, 1);
});

test('a held placeholder is not reloaded when analytics is withdrawn', () => {
	const window = page(
		'<script id="google_gtagjs-js" type="text/plain" src="https://www.googletagmanager.com/gtag/js?id=G-TEST201123"></script>'
	);

	consent(window, { statistics: 'deny' });

	assert.equal(window['ga-disable-G-TEST201123'], true);
	assert.equal(window.__reloads, 0);
});

test('withdrawing marketing only leaves analytics denied', () => {
	const window = page(
		'<script id="google_gtagjs-js" type="text/plain" src="https://www.googletagmanager.com/gtag/js?id=G-TEST201123"></script>'
	);
	window.document.cookie = '_ga=GA1.1.fixture; sbjs_current=utm';

	consent(window, { marketing: 'deny' });

	assert.equal(window['ga-disable-G-TEST201123'], undefined);
	assert.equal(window.__reloads, 0);
	assert.match(window.document.cookie, /_ga=/);
});

test('late CookieYes preferences receive focus and return to their real opener', async () => {
	const window = page('<button class="cky-banner-element">Cookie-Einstellungen</button>');
	await new Promise((resolve) => window.document.addEventListener('DOMContentLoaded', resolve, { once: true }));
	window.document.cookie = 'cookieyes-consent=consent:yes,analytics:yes,advertisement:yes';
	const opener = window.document.querySelector('button');
	// CookieYes inserts its modal after loading configuration. Its native
	// revisit handler toggles this class but does not move or retain focus.
	window.document.body.insertAdjacentHTML('beforeend', `
		<div class="cky-modal"><section id="ckyPreferenceCenter" aria-label="Customise Consent Preferences">
			<h2 data-cky-tag="detail-title">Ihre Cookie-Auswahl</h2>
			<button data-cky-tag="detail-close">Schließen</button>
			<input type="checkbox" checked>
			<input id="ckySwitchadvertisement" type="checkbox" checked>
		</section></div>`);
	const modal = window.document.querySelector('.cky-modal');
	const panel = window.document.querySelector('#ckyPreferenceCenter');
	const close = panel.querySelector('button');
	const ads = panel.querySelector('#ckySwitchadvertisement');
	// The native change listener updates the switch colour and accessible name.
	let legacySwitchChange = 0;
	ads.addEventListener('change', () => { legacySwitchChange++; });
	close.addEventListener('click', () => modal.classList.remove('cky-modal-open'));
	await new Promise(window.queueMicrotask);
	opener.focus();
	modal.classList.add('cky-modal-open');
	await new Promise(window.queueMicrotask);
	assert.equal(panel.ownerDocument.activeElement, close);
	assert.equal(ads.checked, false);
	assert.equal(legacySwitchChange, 1);
	assert.equal(panel.getAttribute('aria-labelledby'), panel.querySelector('h2').id);
	close.click();
	await new Promise(window.queueMicrotask);
	assert.equal(panel.ownerDocument.activeElement, opener);

	// Native CookieYes transitions visibility: the first focus attempt can
	// occur while the opening panel is still hidden.
	const focus = close.focus.bind(close);
	let starting = true;
	close.focus = () => {
		if (!starting) {
			focus();
		}
	};
	modal.classList.add('cky-modal-open');
	await new Promise(window.queueMicrotask);
	assert.equal(panel.ownerDocument.activeElement, opener);
	starting = false;
	modal.dispatchEvent(new window.Event('transitionstart', { bubbles: true }));
	assert.equal(panel.ownerDocument.activeElement, close);
	close.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }));
	await new Promise(window.queueMicrotask);
	assert.equal(modal.classList.contains('cky-modal-open'), false);
	assert.equal(panel.ownerDocument.activeElement, opener);
	assert.equal(panel.querySelector('input').checked, true);
	assert.equal(window.__reloads, 0);
});

test('Cloudflare RUM stays inert until analytics consent and keeps its beacon configuration', async () => {
	const cf = '<script type="text/plain" data-cookieyes="cookieyes-analytics" src="https://static.cloudflareinsights.com/beacon.min.js" data-cf-beacon=\'{"token":"abc"}\'></script>';
	const window = page(cf, { url: 'https://linker.test/' });
	await new Promise((done) => window.document.addEventListener('DOMContentLoaded', done));
	window.document.cookie = 'cookieyes-consent=action:yes,analytics:no';
	window.document.dispatchEvent(new window.Event('cookieyes_consent_update'));
	let scripts = Array.from(window.document.querySelectorAll('script[src*="cloudflareinsights.com/beacon.min.js"]'));
	assert.equal(scripts.length, 1);
	assert.equal(scripts[0].type, 'text/plain');

	window.document.cookie = 'cookieyes-consent=action:yes,analytics:yes';
	window.document.dispatchEvent(new window.Event('cookieyes_consent_update'));
	scripts = Array.from(window.document.querySelectorAll('script[src*="cloudflareinsights.com/beacon.min.js"]'));
	assert.equal(scripts.length, 1);
	assert.notEqual(scripts[0].type, 'text/plain');
	assert.equal(scripts[0].dataset.linkerCfRumReleased, '1');
	assert.equal(scripts[0].getAttribute('data-cf-beacon'), '{"token":"abc"}');
	assert.equal(scripts[0].defer, true);

	window.document.cookie = 'cookieyes-consent=action:yes,analytics:no';
	window.document.dispatchEvent(new window.Event('cookieyes_consent_update'));
	assert.equal(window.__reloads, 1);
});

test('an overflowing notice can be read by keyboard and loses its fade at the last line', async () => {
	const window = page('<div class="cky-modal"><section id="ckyPreferenceCenter"></section></div>');
	await new Promise((resolve) => window.addEventListener('load', resolve));
	window.document.body.insertAdjacentHTML('beforeend', '<div class="cky-notice-des"><p> Notice  with <a href="/privacy/">privacy details</a> and options. </p></div>');
	const reader = window.document.querySelector('.cky-notice-des');
	const paragraph = reader.querySelector('p');
	const original = paragraph.textContent;
	const link = paragraph.querySelector('a');
	let height = 180;
	let resize;
	Object.defineProperties(reader, {
		clientHeight: { get: () => 80 },
		scrollHeight: { get: () => height },
	});
	window.ResizeObserver = class {
		constructor(callback) { resize = callback; }
		observe() {}
	};
	await new Promise(window.queueMicrotask);
	assert.equal(paragraph.textContent, original);
	assert.equal(paragraph.querySelector('a'), link);
	assert.deepEqual(Array.from(paragraph.childNodes, node => node.nodeType), Array(paragraph.childNodes.length).fill(window.Node.ELEMENT_NODE));
	const tokens = Array.from(paragraph.querySelectorAll('.lk-cky-tok'));
	assert.deepEqual(tokens.map(node => node.textContent), [' ', 'Notice  ', 'with ', ' ', 'and ', 'options. ']);
	window.document.dispatchEvent(new window.Event('DOMContentLoaded'));
	await new Promise(window.queueMicrotask);
	assert.deepEqual(Array.from(paragraph.querySelectorAll('.lk-cky-tok')), tokens);
	assert.equal(reader.tabIndex, 0);
	reader.focus();
	assert.equal(window.document.activeElement, reader);
	assert.ok(reader.hasAttribute('data-scroll-more'));
	reader.scrollTop = 100;
	reader.dispatchEvent(new window.Event('scroll'));
	assert.ok(!reader.hasAttribute('data-scroll-more'));
	height = 70;
	resize();
	assert.ok(!reader.hasAttribute('tabindex'));
});

test('Genie yields to the first-visit banner and its prompts yield to the footer settings', async () => {
	const css = readFileSync(new URL('../../content/windpress/consent.css', import.meta.url), 'utf8');
	const window = page(`<style>${css}</style>
		<div class="cky-consent-container"></div>
		<div class="linker-genie"><button class="linker-genie-open" aria-expanded="false">Ask Genie</button>
			<div class="linker-genie-peek">Suggested questions</div></div>
		<footer id="tv-footer-v2"><button class="cky-banner-element">Cookie settings</button></footer>`);
	let visibilityChanged;
	window.IntersectionObserver = class {
		constructor(callback) { visibilityChanged = callback; }
		observe() {}
	};
	await new Promise((resolve) => window.addEventListener('load', resolve));
	const dock = window.document.querySelector('.linker-genie');
	const prompts = dock.querySelector('.linker-genie-peek');
	assert.equal(window.getComputedStyle(dock).visibility, 'hidden');
	window.document.querySelector('.cky-consent-container').classList.add('cky-hide');
	assert.equal(window.getComputedStyle(dock).visibility, 'visible');
	visibilityChanged([{ isIntersecting: true }]);
	assert.equal(window.getComputedStyle(prompts).display, 'none');
	assert.equal(window.getComputedStyle(dock).visibility, 'visible');
	visibilityChanged([{ isIntersecting: false }]);
	assert.notEqual(window.getComputedStyle(prompts).display, 'none');
});

test('Clarity follows the analytics choice once across acceptance, return and withdrawal', async () => {
	const window = page(held);
	window.linkerClarityProject = 'test123';
	const change = (accepted) => {
		window.document.cookie = 'cookieyes-consent=analytics:' + (accepted ? 'yes' : 'no');
		window.document.dispatchEvent(new window.CustomEvent('cookieyes_consent_update', {detail:{accepted:accepted ? ['analytics'] : []}}));
	};
	const tags = () => window.document.querySelectorAll('script[src*="clarity.ms"]');
	change(false);
	assert.equal(tags().length, 0);
	change(true);
	change(true);
	assert.equal(tags().length, 1);
	assert.equal(tags()[0].src, 'https://www.clarity.ms/tag/test123');
	const calls = () => Array.from(window.clarity.q, args => JSON.parse(JSON.stringify(Array.from(args))));
	assert.deepEqual(calls(), [['consentv2', {analytics_Storage:'granted', ad_Storage:'denied'}]]);
	const beacons = [];
	window.navigator.sendBeacon = (...args) => { beacons.push(args); return true; };
	window.document.cookie = '_clck=record';
	window.document.cookie = '_clsk=session';
	change(false);
	assert.deepEqual(calls().at(-1), ['consentv2', {analytics_Storage:'denied', ad_Storage:'denied'}]);
	assert.doesNotMatch(window.document.cookie, /_clck|_clsk/);
	window.navigator.sendBeacon('https://q.clarity.ms/collect', 'last batch');
	window.navigator.sendBeacon('/wp-json/local-event', 'payload');
	assert.deepEqual(beacons, [['/wp-json/local-event', 'payload']]);
	const next = page(held);
	next.linkerClarityProject = 'test123';
	next.document.cookie = 'cookieyes-consent=analytics:yes';
	await new Promise(done => next.document.addEventListener('DOMContentLoaded', done));
	assert.equal(next.document.querySelectorAll('script[src*="clarity.ms"]').length, 1);
});

test('a withdrawal in another tab stops a running collector and disables Google', async () => {
	const channels = [];
	const window = page(held, {beforeParse(win) {
		win.BroadcastChannel = class {
			constructor(name) { this.name = name; channels.push(this); }
			postMessage() { throw Error('Received withdrawal must not be rebroadcast'); }
		};
	}});
	window.linkerClarityProject = 'test123';
	window.document.cookie = 'cookieyes-consent=analytics:yes';
	await new Promise(done => window.document.addEventListener('DOMContentLoaded', done));
	window.document.cookie = 'cookieyes-consent=analytics:no';
	channels[0].onmessage({data:'withdrawn'});
	assert.equal(window['ga-disable-G-TEST201123'], true);
	assert.equal(window.__reloads, 1);
	assert.equal(window.clarity.q.at(-1)[1].analytics_Storage, 'denied');
});

test('withdrawal with a blocked Clarity callback clears state and leaves unrelated transports usable', () => {
	const window = page(held);
	window.linkerClarityProject = 'test123';
	const beacons = [];
	window.navigator.sendBeacon = (url) => { beacons.push(url); return true; };
	consent(window, {statistics: 'allow'});
	window.clarity = null;
	consent(window, {statistics: 'deny'});
	assert.equal(window.__reloads, 1);
	assert.equal(window.navigator.sendBeacon('https://q.clarity.ms/collect'), true);
	assert.equal(window.navigator.sendBeacon('http://['), true);
	assert.deepEqual(beacons, ['http://[']);
	window.close();
});

test('contact events send only their surface under the current CookieYes choice', () => {
	const window = page('<footer><a href="https://wa.me/123"><span>WhatsApp</span></a></footer><a href="mailto:chester@de-linker.com">chester@de-linker.com</a>', { url: 'https://de-linker.com/contact/' });
	const { document } = window;
	const mail = document.querySelector('a[href^="mailto:"]');
	document.addEventListener('click', e => e.preventDefault());
	window.getSelection().selectAllChildren(mail);
	const interact = () => {
		document.dispatchEvent(new window.Event('copy'));
		document.querySelector('span').click();
		mail.click();
		window.linkerTrack('form_start', { lead_surface: 'contact_shell' });
	};
	const events = () => JSON.parse(JSON.stringify(window.calls.filter(call => call[0] === 'event')));
	interact();
	document.cookie = 'cookieyes-consent=action:yes,analytics:no';
	consent(window, { statistics: 'allow' });
	interact();
	assert.deepEqual(events(), []);
	document.cookie = 'cookieyes-consent=action:yes,analytics:yes';
	document.dispatchEvent(new window.Event('cookieyes_consent_update'));
	interact();
	const expected = [
		['event', 'copy_email', { page_lang: 'en', surface: '/contact/' }],
		['event', 'whatsapp_click', { page_lang: 'en', surface: 'footer' }],
		['event', 'mailto_click', { page_lang: 'en', surface: 'body' }],
		['event', 'form_start', { page_lang: 'en', lead_surface: 'contact_shell' }],
	];
	assert.deepEqual(events(), expected);
	mail.textContent = 'sales@de-linker.com';
	window.getSelection().selectAllChildren(mail);
	document.dispatchEvent(new window.Event('copy'));
	expected.push(['event', 'copy_email', { page_lang: 'en', surface: '/contact/' }]);
	assert.deepEqual(events(), expected);
	window.getSelection().selectAllChildren(document.querySelector('span'));
	document.dispatchEvent(new window.Event('copy'));
	document.cookie = 'cookieyes-consent=action:yes,analytics:no';
	document.dispatchEvent(new window.Event('cookieyes_consent_update'));
	interact();
	assert.deepEqual(events(), expected);
	window.close();
});

test('solution dwell checks visibility and consent at 90 seconds and cancels on exit', () => {
	for (const [path, allowed, visible, leave] of [
		['/solution/utility-storage/', true, true, false], ['/de/loesung/gewerbespeicher/', true, true, false],
		['/solution/utility-storage/', false, true, false], ['/solution/utility-storage/', true, false, false],
		['/solution/utility-storage/', true, true, true], ['/contact/', true, true, false],
	]) {
		let callback;
		const window = page(held, {
			url: 'https://de-linker.com' + path,
			beforeParse(w) {
				Object.defineProperty(w.document, 'visibilityState', { value: visible ? 'visible' : 'hidden' });
				w.setTimeout = (fn, delay) => {
					assert.equal(delay, 90000);
					callback = fn;
					return 1;
				};
				w.clearTimeout = id => { assert.equal(id, 1); callback = undefined; };
			},
		});
		consent(window, { statistics: allowed ? 'allow' : 'deny' });
		if (leave) window.dispatchEvent(new window.Event('pagehide'));
		const scheduled = path !== '/contact/' && !leave;
		assert.equal(Boolean(callback), scheduled);
		callback?.();
		const events = JSON.parse(JSON.stringify(window.calls.filter(call => call[0] === 'event')));
		assert.deepEqual(events, scheduled && visible && allowed ? [['event', 'solution_dwell_90s', { page_lang: 'en', solution_path: path }]] : []);
		window.close();
	}
});

test('functional storage requires an explicit choice for that category', () => {
	const w = page('');
	for (const [choice, allowed] of [
		['', false], ['action:yes,consent:no,functional:yes', false],
		['functional:yes', false], ['action:yes,analytics:yes', true],
		['action:yes,consent:no,analytics:yes', false],
		['action:yes,functional:no', false],
		['action:yes,analytics:yes,functional:no', false],
	]) {
		w.document.cookie = 'cookieyes-consent=' + choice + '; path=/';
		assert.equal(w.linkerFunctionalConsent(), allowed);
	}
	w.document.body.innerHTML = '<div id="ckyPreferenceCenter"><input id="ckySwitchanalytics"></div>';
	assert.equal(w.linkerFunctionalConsent(), true);
	w.document.body.innerHTML = '<input id="ckySwitchfunctional">';
	w.document.cookie = 'cookieyes-consent=action:yes,analytics:yes,functional:no; path=/';
	assert.equal(w.linkerFunctionalConsent(),false);
	w.document.cookie = 'cookieyes-consent=action:yes,analytics:no,functional:yes; path=/';
	assert.equal(w.linkerFunctionalConsent(),true);
	w.close();
});

test('withdrawing browser storage removes site drafts without touching unrelated data', () => {
	const w = page('');
	w.sessionStorage.setItem('linker-inquiry-edit', 'details');
	w.sessionStorage.setItem('linker.contact.language.v1', 'message');
	w.sessionStorage.setItem('linker-genie-entry-tab', 'tab');
	w.sessionStorage.setItem('linker-genie-turn-failure:v2:attempt', 'turn');
	w.sessionStorage.setItem('unrelated', 'keep');
	w.localStorage.setItem('linker-genie-peek-visit', 'status');
	w.document.cookie = 'cookieyes-consent=action:yes,consent:no,analytics:no; path=/';
	w.document.dispatchEvent(new w.Event('cookieyes_consent_update'));
	assert.deepEqual(Object.keys(w.sessionStorage), ['unrelated']);
	assert.equal(w.localStorage.getItem('linker-genie-peek-visit'), null);
	w.close();
});
