import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const script = readFileSync(new URL('../../assets/attribution.js', import.meta.url), 'utf8');
const html = '<form class="linker-contact-form"><div data-linker-attribution-inputs hidden></div><fieldset class="lk-heard-from" data-selected=""><label><input type="radio" name="heard_from" value="google"><span>Google</span></label></fieldset></form>';

function visit(path, referrer = '', cookies = {}, persistent = {}, tab = {}) {
	const dom = new JSDOM(html, {url: 'https://de-linker.com' + path, ...(referrer && {referrer}), runScripts: 'outside-only'});
	const {window} = dom;
	window.linkerAttributionConfig = {version:'1',ai:{chatgpt:['chatgpt.com','openai.com'],perplexity:['perplexity.ai'],copilot:['copilot.microsoft.com','edgeservices.bing.com'],claude:['claude.ai','anthropic.com'],gemini:['gemini.google.com']}, social: {
		linkedin: ['linkedin.com', 'lnkd.in'], youtube: ['youtube.com', 'youtu.be'], facebook: ['facebook.com', 'fb.com'],
		x: ['x.com', 'twitter.com', 't.co'], instagram: ['instagram.com'], tiktok: ['tiktok.com'], reddit: ['reddit.com', 'redd.it'],
	}};
	for (const [name, value] of Object.entries(cookies)) window.document.cookie = name + '=' + encodeURIComponent(value) + '; Path=/; Secure';
	for (const [key, value] of Object.entries(persistent)) window.localStorage.setItem(key, value);
	for (const [key, value] of Object.entries(tab)) window.sessionStorage.setItem(key, value);
	window.wc_order_attribution = {params: {allowTracking: false}};
	window.eval(script);
	return window;
}
function fields(window) {
	return Object.fromEntries(new window.FormData(window.document.querySelector('form')));
}

test('unanswered and denied landings keep only safe fields in one tab', () => {
	for (const status of ['', 'consent:no,analytics:yes', 'analytics:yes,analytics:no']) {
		const w = visit('/eu-grid-compliance/?token=topsecret&utm_source=chatgpt', 'https://chatgpt.com/c/private?q=hidden', status ? {'cookieyes-consent':status} : {});
		assert.equal(w.localStorage.length, 0);
		assert.doesNotMatch(w.document.cookie, /(?:lk_ft|sbjs_)/);
		assert.equal(w.wc_order_attribution.params.allowTracking, false);
		const saved = w.sessionStorage.getItem('lk_tt');
		assert.doesNotMatch(saved, /private|topsecret|hidden|\/c\/|[?@]/);
		const c = visit('/contact/', 'https://de-linker.com/about/', {}, {}, {lk_tt:saved});
		assert.equal(fields(c).linker_attr_first_source, 'chatgpt');
		assert.equal(fields(c).linker_attr_first_referrer, 'https://chatgpt.com/');
		assert.equal(fields(c).linker_attr_first_landing_url, '/eu-grid-compliance/');
		assert.equal(fields(c).linker_attr_first_ts, '');
		w.close(); c.close();
	}
});

test('statistics preserves the first visit across days, recovers a missing cookie and clears on withdrawal', () => {
	const w = visit('/?utm_source=perplexity&utm_campaign=private');
	w.document.cookie = 'cookieyes-consent=consent:yes,action:yes,analytics:yes,advertisement:no; Path=/; Secure';
	w.document.cookie = 'lk_attr_consent=1; Path=/; Secure';
	w.linkerAttribution.onConsentChange(w.linkerAttribution.choice());
	const saved = w.localStorage.getItem('lk_ft');
	assert.deepEqual(Object.keys(JSON.parse(saved)).sort(), ['l','r','s','t','u']);
	assert.equal(JSON.parse(saved).s, 'perplexity');
	const c = visit('/contact/?utm_source=bing', '', {'cookieyes-consent':'consent:yes,action:yes,analytics:yes','lk_attr_consent':'1'}, {lk_ft:saved});
	assert.match(c.document.cookie, /lk_ft=/);
	assert.equal(c.localStorage.getItem('lk_ft'), saved);
	assert.equal(fields(c).linker_attr_first_source, 'perplexity');
	assert.equal(fields(c).linker_attr_last_source, 'bing');
	c.document.cookie = 'cookieyes-consent=consent:yes,action:yes,analytics:no; Path=/; Secure';
	c.linkerAttribution.onConsentChange(false);
	assert.equal(c.localStorage.length, 0);
	assert.doesNotMatch(c.document.cookie, /lk_ft=/);
	assert.equal(fields(c).linker_attr_first_ts, '');
	c.close(); w.close();
});

test('source classification, optional second click and forms mounted after navigation', () => {
	for (const [host, source] of Object.entries({'chat.openai.com':'chatgpt','perplexity.ai':'perplexity','edgeservices.bing.com':'copilot','www.anthropic.com':'claude','gemini.google.com':'gemini','news.google.de':'google','bing.com':'bing','perplexity.ai.example.org':'referral'})) {
		const w = visit('/about/', 'https://' + host + '/sensitive?id=1');
		assert.equal(fields(w).linker_attr_first_source, source);
		assert.equal(fields(w).linker_attr_first_referrer, 'https://' + host + '/');
		w.close();
	}
	const w = visit('/about/?utm_source=person%40private.com');
	assert.equal(fields(w).linker_attr_first_source, 'direct');
	assert.equal(fields(w).linker_attr_first_utm_source, '');
	const radio = w.document.querySelector('input[type=radio]');
	radio.click(); assert.equal(radio.checked, true);
	radio.click(); assert.equal(radio.checked, false);
	const node = w.document.createElement('form');
	node.className = 'linker-inquiry-form';
	node.innerHTML = '<div data-linker-attribution-inputs></div>';
	w.document.body.append(node);
	node.dispatchEvent(new w.Event('linker:inquiry-form-mounted', {bubbles:true}));
	assert.equal(new w.FormData(node).get('linker_attr_first_source'), 'direct');
	w.close();
});

test('unresolved WP consent and old analytics choices leave existing first-touch and Woo cookies untouched', () => {
	const bridge = readFileSync(new URL('../../assets/woo-attribution.js', import.meta.url), 'utf8');
	const old = JSON.stringify({s:'bing',r:'',u:'bing',l:'/old/',t:new Date().toISOString().replace(/\.\d{3}Z$/, 'Z')});
	for (const cookies of [
		{'wp_consent_statistics':'allow','lk_attr_consent':'1'},
		{'cookieyes-consent':'consent:yes,action:yes,analytics:yes'},
		{'cookieyes-consent':'consent:no,action:,analytics:no'},
	]) {
		const w = visit('/contact/?utm_source=chatgpt', '', {...cookies,lk_ft:old,sbjs_first:'existing'}, {lk_ft:old});
		const tag = w.document.createElement('script');
		tag.type = 'text/plain';
		tag.dataset.linkerWooAttribution = '1';
		w.document.head.append(tag);
		w.eval(bridge);
		assert.equal(w.linkerAttribution.choice(), null);
		assert.equal(new URLSearchParams(w.document.cookie.replaceAll('; ', '&')).get('lk_ft'),old);
		assert.equal(w.localStorage.getItem('lk_ft'),old);
		assert.match(w.document.cookie,/sbjs_first=existing/);
		assert.equal(fields(w).linker_attr_first_source,'chatgpt');
		assert.equal(tag.isConnected,true);
		if (cookies.wp_consent_statistics) {
			w.wp_has_consent = () => true;
			w.document.dispatchEvent(new w.Event('wp_consent_type_defined'));
			assert.equal(w.linkerAttribution.choice(),true);
			assert.equal(fields(w).linker_attr_first_source,'bing');
			assert.equal(tag.isConnected,false);
		}
		w.close();
	}
});

test('social referrers and exact campaign tokens populate first and last touches', () => {
	const cases = [
		['lnkd.in', 'li', 'linkedin'], ['youtu.be', 'yt', 'youtube'], ['m.facebook.com', 'fb', 'facebook'],
		['t.co', 'twitter', 'x'], ['instagram.com', 'ig', 'instagram'], ['www.tiktok.com', 'tiktok', 'tiktok'],
		['www.reddit.com', 'reddit', 'reddit'],
	];
	for (const [host, alias, channel] of cases) {
		for (const [query, referrer] of [['', 'https://' + host + '/'], ['?utm_source=' + alias, ''], ['?utm_source=' + channel, '']]) {
			const w = visit('/contact/' + query, referrer);
			const data = fields(w);
			assert.equal(data.linker_attr_first_source, channel);
			assert.equal(data.linker_attr_last_source, channel);
			w.close();
		}
	}
	const w = visit('/contact/?utm_source=mplix');
	assert.equal(fields(w).linker_attr_first_source, 'utm');
	w.close();
});
