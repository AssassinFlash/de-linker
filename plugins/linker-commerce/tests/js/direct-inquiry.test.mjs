import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { test } from 'node:test';

const { JSDOM } = createRequire(import.meta.url)('../../../linker-tools/node_modules/jsdom');
const source = readFileSync(new URL('../../assets/direct-inquiry.js', import.meta.url), 'utf8');
const reply = (data, ok = true) => ({ ok, json: async () => data });
const tick = () => new Promise(resolve => setTimeout(resolve, 0));

function fixture(t, outcomes, sessionGate) {
	const dom = new JSDOM('<html lang="en"><body><button id="trigger"></button>' +
		'<dialog id="lk-direct-inquiry-dialog" data-session-url="/session" data-submit-url="/submit" data-whatsapp="https://wa.me/8613312892178">' +
		'<template><button data-inq-close></button><main data-inq-editor><div class="lk-inq-ctx"><b data-inq-ctx-title></b><span data-inq-ctx-sku>Project inquiry</span></div>' +
		'<button data-inq-tab="quote"></button><button data-inq-tab="wa"></button><section data-inq-panel="quote"><form data-inq-form>' +
		'<input name="name"><input name="email"><input name="company"><textarea name="message"></textarea><input type="checkbox" name="consent" value="1"><button type="button" data-inq-scope>30–100 kWh</button>' +
		'<div data-inq-error hidden><span></span></div><button type="submit"></button><button type="button" data-inq-chat></button></form></section>' +
		'<section data-inq-panel="wa"><select data-inq-qty><option>1 unit</option><option>2–5 units</option></select>' +
		'<select data-inq-grid><option>Germany</option><option>Austria</option></select><span data-inq-picked="grid"></span><span data-inq-picked="qty"></span><pre data-inq-wa-preview data-greeting="Hello," data-request="Please quote."></pre><a data-inq-wa-launch></a></section>' +
		'</main><section data-inq-receipt hidden><span data-inq-reference></span><p data-inq-message></p><a data-inq-view hidden></a><a data-inq-continue></a></section>' +
		'</template></dialog></body></html>', { url: 'https://linker.test/products/', runScripts: 'outside-only' });
	t.after(() => dom.window.close());
	const { window } = dom;
	const doc = window.document;
	const get = selector => doc.querySelector(selector);
	const trigger = get('#trigger');
	trigger.dataset.linkerDirectInquiry = JSON.stringify({ surface: 'archive', title: 'Model X', product_id: 45, sku: 'X-45', url: 'https://linker.test/product/x/' });
	get('dialog').showModal = () => get('dialog').setAttribute('open', '');
	get('dialog').close = () => {
		get('dialog').removeAttribute('open');
		get('dialog').dispatchEvent(new window.Event('close'));
	};
	const calls = [];
	const leads = [];
	const mounts = [];
	window.linkerTrack = (...args) => leads.push(args);
	doc.addEventListener('linker:inquiry-form-mounted', event => mounts.push(event.target));
	let sessionCount = 0;
	window.fetch = async (url, init) => {
		calls.push({ url, body: init.body ? JSON.parse(init.body) : null });
		if (url === '/session') {
			if (sessionGate) await sessionGate;
			return reply({ nonce: 'nonce', requestId: 'request-' + ++sessionCount, loggedIn: false, customer: null });
		}
		const outcome = outcomes.shift();
		if (outcome instanceof Error) throw outcome;
		return reply(outcome, outcome.ok);
	};
	window.eval(source);
	return { get, trigger, calls, leads, mounts, submit: () => get('form').requestSubmit(), window };
}

const success = { ok: true, orderNumber: '143', message: 'Inquiry received', whatsappUrl: 'https://wa.me/8613312892178?text=143' };

test('a cancelled attempt never posts and overlapping clicks and Enter share one native request identity', async t => {
	const {get, trigger, calls, submit, window} = fixture(t, [success]);
	trigger.click();
	window.document.addEventListener('submit', event => event.preventDefault(), {capture: true, once: true});
	submit();
	await tick();
	assert.equal(calls.filter(call => call.url === '/submit').length, 0);
	get('[type="submit"]').click();
	submit();
	submit();
	await tick();
	assert.deepEqual(calls.filter(call => call.url === '/submit').map(call => call.body.linker_request_id), ['request-1']);
});

test('the exact fields and project from Send survive a slow session', async t => {
	const { promise, resolve } = Promise.withResolvers();
	const { get, trigger, calls, submit } = fixture(t, [success], promise);
	trigger.click();
	get('textarea').value = 'Initial X';
	submit();
	assert.equal(get('[type="submit"]').disabled, true);
	get('textarea').value = 'After click';
	resolve();
	await tick();
	const sent = calls.filter(call => call.url === '/submit');
	assert.equal(sent.length, 1);
	assert.equal(sent[0].body.message, 'Initial X');
	assert.equal(JSON.parse(sent[0].body.linker_contact_selection).source, 'https://linker.test/product/x/');
});

test('closing before dispatch cancels preparation and permits another product immediately', async t => {
	const { promise, resolve } = Promise.withResolvers();
	const { get, trigger, calls, submit } = fixture(t, [success], promise);
	trigger.click();
	get('textarea').value = 'Initial X';
	submit();
	get('[data-inq-close]').click();
	assert.equal(get('[type="submit"]').disabled, false);
	trigger.dataset.linkerDirectInquiry = JSON.stringify({ product_id: 46, title: 'Y', url:'https://linker.test/y/' });
	trigger.click();
	assert.equal(get('textarea').value, '');
	get('textarea').value = 'Only Y';
	submit();
	resolve();
	await tick();
	const sent = calls.filter(call => call.url === '/submit');
	assert.equal(sent.length, 1);
	assert.equal(sent[0].body.message, 'Only Y');
	assert.equal(JSON.parse(sent[0].body.linker_contact_selection).source, 'https://linker.test/y/');
});

test('editing a selected capacity out of the message also removes the pressed option on return', async t => {
	const { trigger, get, calls, submit, window } = fixture(t,[success]);
	const original = trigger.dataset.linkerDirectInquiry;
	trigger.click();
	await tick();
	const capacity = get('[data-inq-scope]');
	const notes = get('textarea');
	capacity.click();
	assert.equal(capacity.getAttribute('aria-pressed'), 'true');
	notes.value += '\nDispatch before June';
	notes.dispatchEvent(new window.Event('input', {bubbles:true}));
	assert.equal(capacity.getAttribute('aria-pressed'), 'true');
	notes.value = 'Sample note';
	notes.dispatchEvent(new window.Event('input', {bubbles:true}));
	assert.equal(capacity.getAttribute('aria-pressed'), 'false');
	trigger.dataset.linkerDirectInquiry = JSON.stringify({product_id:46, title:'Y'});
	trigger.click();
	trigger.dataset.linkerDirectInquiry = original;
	trigger.click();
	assert.equal(capacity.getAttribute('aria-pressed'), 'false');
	assert.equal(notes.value, 'Sample note');
	capacity.click();
	submit();
	await tick();
	assert.equal(calls[1].body.message, 'Sample note\n30–100 kWh');
});

test('a delayed preparation never dispatches an abandoned request after the dialog closes', async t => {
	const { promise, resolve } = Promise.withResolvers();
	const { get, trigger, calls, submit } = fixture(t, [success], promise);
	trigger.click();
	get('textarea').value = 'Initial X';
	submit();
	get('dialog').close();
	resolve();
	await tick();
	assert.equal(calls.filter(call => call.url === '/submit').length, 0);
	trigger.click();
	assert.equal(get('textarea').value, 'Initial X');
	submit();
	await tick();
	assert.equal(calls.filter(call => call.url === '/submit').length, 1);
});

test('the inquiry context never injects a decorative product thumbnail', async t => {
	const { get, trigger } = fixture(t, []);
	trigger.click();
	assert.equal(get('.lk-inq-ctx img'), null);
	trigger.dataset.linkerDirectInquiry = JSON.stringify({ title: 'Model X', thumb_url: 'https://linker.test/model.webp' });
	trigger.click();
	assert.equal(get('.lk-inq-ctx img'), null);
	trigger.dataset.linkerDirectInquiry = JSON.stringify({ title: 'Project' });
	trigger.click();
	assert.equal(get('.lk-inq-ctx img'), null);
	await tick();
});

test('clicking mounts the native form once and the selected product travels through both tabs', async t => {
	const { get, trigger, calls, leads, mounts, submit, window } = fixture(t, [success]);
	assert.equal(get('form'), null);
	assert.deepEqual(calls, []);
	trigger.click();
	await tick();
	assert.deepEqual(mounts, [get('form')]);
	assert.deepEqual(calls.map(call => call.url), ['/session']);
	get('textarea').value = 'Retrofit';
	get('[data-inq-scope]').click();
	get('[data-inq-tab="wa"]').click();
	get('[data-inq-qty]').value = '2–5 units';
	get('[data-inq-grid]').value = 'Austria';
	get('[data-inq-grid]').dispatchEvent(new window.Event('change'));
	assert.equal(get('[data-inq-picked="grid"]').textContent, 'Austria');
	assert.equal(get('[data-inq-picked="qty"]').textContent, '2–5 units');
	const wa = new URL(get('[data-inq-wa-launch]').href);
	assert.equal(wa.pathname, '/8613312892178');
	assert.equal(wa.searchParams.get('text'), get('pre').textContent);
	assert.match(get('pre').textContent, /Model X \(X-45\)\n2–5 units · Austria/);
	get('[data-inq-tab="quote"]').click();
	submit();
	await tick();
	assert.equal(calls[1].body.linker_request_id, 'request-1');
	assert.equal(calls[1].body.message, 'Retrofit\n30–100 kWh');
	assert.equal(JSON.parse(calls[1].body.linker_contact_selection).source, 'https://linker.test/product/x/');
	assert.equal(get('[data-inq-receipt]').hidden, false);
	assert.equal(get('[data-inq-reference]').textContent, '#143');
	assert.equal(get('[data-inq-continue]').href, success.whatsappUrl);
	assert.equal(leads.length, 1);
	assert.equal(leads[0][0], 'generate_lead');
	assert.equal(leads[0][1].lead_surface, 'archive');
});

test('only a matching on-site receipt offers the account link and the next inquiry starts without it', async t => {
	const inquiryUrl = 'https://linker.test/de/mein-konto/anfrage/911/';
	const { get, trigger, submit } = fixture(t, [
		{ ...success, inquiryUrl },
		success,
		{ ...success, inquiryUrl: 'https://linker.test.invalid/inquiry/911/' },
	]);
	for (const expected of [inquiryUrl, null, null]) {
		trigger.click();
		const view = get('[data-inq-view]');
		assert.equal(view.hidden, true);
		assert.equal(view.hasAttribute('href'), false);
		submit();
		await tick();
		assert.equal(view.getAttribute('href'), expected);
		assert.equal(view.hidden, !expected);
		assert.equal(get('[data-inq-continue]').href, success.whatsappUrl);
		get('dialog').close();
	}
});

test('switching products restores each draft without sharing scope, opt-in or chat settings', async t => {
	const { get, trigger, calls, submit } = fixture(t, [success]);
	const first = trigger.dataset.linkerDirectInquiry;
	const second = JSON.stringify({ title: 'Model Y', product_id: 46, sku: 'Y-46', url: 'https://linker.test/product/y/' });
	trigger.click();
	await tick();
	get('[name="name"]').value = 'Sample';
	get('textarea').value = 'Just X';
	get('[data-inq-scope]').click();
	get('[name="consent"]').checked = true;
	get('[data-inq-qty]').selectedIndex = 1;
	get('[data-inq-grid]').selectedIndex = 1;
	trigger.dataset.linkerDirectInquiry = second;
	trigger.click();
	assert.equal(get('[name="name"]').value, 'Sample');
	assert.equal(get('textarea').value, '');
	assert.equal(get('[data-inq-scope]').getAttribute('aria-pressed'), 'false');
	assert.equal(get('[name="consent"]').checked, false);
	assert.match(get('pre').textContent, /Model Y \(Y-46\)\n1 unit · Germany/);
	get('textarea').value = 'Just Y';
	trigger.dataset.linkerDirectInquiry = first;
	trigger.click();
	assert.equal(get('textarea').value, 'Just X\n30–100 kWh');
	assert.equal(get('[data-inq-scope]').getAttribute('aria-pressed'), 'true');
	assert.equal(get('[name="consent"]').checked, false);
	assert.equal(get('[data-inq-picked="grid"]').textContent, 'Austria');
	assert.equal(get('[data-inq-picked="qty"]').textContent, '2–5 units');
	assert.match(get('pre').textContent, /Model X \(X-45\)\n2–5 units · Austria/);
	trigger.dataset.linkerDirectInquiry = second;
	trigger.click();
	assert.equal(get('textarea').value, 'Just Y');
	get('[name="consent"]').checked = true;
	submit();
	await tick();
	assert.equal(calls[1].body.message, 'Just Y');
	assert.equal(JSON.parse(calls[1].body.linker_contact_selection).source, 'https://linker.test/product/y/');
	trigger.dataset.linkerDirectInquiry = first;
	trigger.click();
	assert.equal(get('textarea').value, 'Just X\n30–100 kWh');
	trigger.dataset.linkerDirectInquiry = second;
	trigger.click();
	assert.equal(get('textarea').value, '');
});

test('different selections on the same page do not exchange draft notes', async t => {
	const { get, trigger } = fixture(t, []);
	const open = selection => {
		trigger.dataset.linkerDirectInquiry = JSON.stringify({ url: 'https://linker.test/compare/', selection });
		trigger.click();
	};
	open({ inverter: 45, battery: 23 });
	await tick();
	get('textarea').value = 'Confirm X and battery';
	open({ inverter: 45, battery: 24 });
	assert.equal(get('textarea').value, '');
	open({ inverter: 45, battery: 23 });
	assert.equal(get('textarea').value, 'Confirm X and battery');
});

test('an uncertain first submission retains its visible product, exact content and retry identity', async t => {
	const { calls, trigger, submit, get } = fixture(t, [new Error('lost response'), success]);
	trigger.click();
	await tick();
	get('textarea').value = 'Just X';
	submit();
	await tick();
	trigger.dataset.linkerDirectInquiry = JSON.stringify({ title: 'Model Y', product_id: 46 });
	trigger.click();
	assert.equal(get('[data-inq-ctx-title]').textContent, 'Model X');
	submit();
	await tick();
	assert.deepEqual(calls[1].body, calls[2].body);
});

test('an unconfirmed delivery repeats its original request until there is a receipt', async t => {
	const { calls, trigger, submit } = fixture(t, [new Error('lost response'), { ok: false, retryMode: 'same_request', message: 'Try again' }, success]);
	trigger.click();
	await tick();
	for (let i = 0; i < 3; i++) { submit(); await tick(); }
	const attempts = calls.filter(call => call.url === '/submit');
	assert.equal(attempts.length, 3);
	assert.deepEqual(attempts[0].body, attempts[1].body);
	assert.deepEqual(attempts[1].body, attempts[2].body);
});

test('a definite refusal accepts corrected fields under a new request ID', async t => {
	const { get, calls, trigger, submit } = fixture(t, [{ ok: false, retryMode: 'rotate', message: 'Check email' }, success]);
	trigger.click();
	await tick();
	submit();
	await tick();
	assert.equal(get('[data-inq-error] span').textContent, 'Check email');
	get('[name="email"]').value = 'buyer@example.test';
	submit();
	await tick();
	const attempts = calls.filter(call => call.url === '/submit');
	assert.equal(attempts[0].body.linker_request_id, 'request-1');
	assert.equal(attempts[1].body.linker_request_id, 'request-2');
	assert.equal(attempts[1].body.email, 'buyer@example.test');
});

for (const [locale, legacy, purpose, country] of [
	['de', 'Großspeicher 1–5 MWh+', 'Großspeicher', 'Dänemark'],
	['en', 'Utility-Scale Storage (1–5 MWh+)', 'Utility-Scale Storage', 'Denmark'],
]) {
	test(locale + ' utility inquiry, preview and comparison use only the selected range', async t => {
		const { get, trigger, window } = fixture(t, [success]);
		window.document.documentElement.lang = locale;
		window.document.body.insertAdjacentHTML('beforeend',
			'<section id="home-a"><div data-lk-launchbar>' +
			'<select data-lk-launch-app><option value="Utility-Scale Storage (1-5 MWh+)">' + legacy + '</option></select>' +
			'<select data-lk-launch-size><option value="100 - 522 kWh">100 – 522 kWh</option></select>' +
			'<select data-lk-launch-country><option value="DK">' + country + '</option></select>' +
			'<a href="/solution-configurator/?compare=preliminary" class="lk-launch-secondary">Compare</a></div></section>');
		trigger.dataset.linkerDirectInquiry = JSON.stringify({ url: 'https://linker.test/', surface: 'home' });
		trigger.className = 'lk-launch-submit';
		get('[data-lk-launchbar]').append(trigger);
		window.eval(readFileSync(new URL('../../assets/home-architectural.js', import.meta.url), 'utf8'));
		assert.equal(get('[data-lk-launch-app] option').textContent, purpose);
		assert.equal(new URL(get('.lk-launch-secondary').href).searchParams.get('home_selection'), 'utility.100-522.DK');
		trigger.click();
		await tick();
		const description = purpose + ' · 100 – 522 kWh';
		assert.equal(get('[data-inq-ctx-title]').textContent, description + ' · ' + country);
		assert.ok(get('[data-inq-wa-preview]').textContent.includes(description));
		assert.doesNotMatch(get('[data-inq-wa-preview]').textContent, /MWh/);
	});
}

test('home selections follow each project through the inquiry and WhatsApp without sharing notes or consent', async t => {
	const { get, trigger, calls, submit, window } = fixture(t, [success]);
	const doc = window.document;
	doc.documentElement.lang = 'de-DE';
	doc.body.insertAdjacentHTML('beforeend',
		'<section id="home-a"><div data-lk-launchbar>' +
		'<select data-lk-launch-app><option value="Residential Solar &amp; Home Battery">Heimspeicher</option></select>' +
		'<select data-lk-launch-size><option value="15 - 60 kWh">15 – 60 kWh</option></select>' +
		'<select data-lk-launch-country><option value="AT">Österreich</option><option value="CH">Schweiz</option></select>' +
		'<a href="/de/loesungskonfigurator/?compare=preliminary" class="lk-launch-secondary">Vergleichen</a></div>' +
		'<div data-lk-contact><button data-lk-country="DK" aria-pressed="true">DK</button>' +
		'<button data-lk-tier="1 - 5 MWh+" aria-pressed="true"><strong>1 – 5 MWh+</strong></button>' +
		'<button class="lk-contact-open"></button></div></section>');
	const project = JSON.stringify({ url: 'https://linker.test/de/', surface: 'home' });
	get('.lk-contact-open').dataset.linkerDirectInquiry = project;
	trigger.dataset.linkerDirectInquiry = project;
	trigger.className = 'lk-launch-submit';
	get('[data-lk-launchbar]').append(trigger);
	window.eval(readFileSync(new URL('../../assets/home-architectural.js', import.meta.url), 'utf8'));
	const compare = () => new URL(get('.lk-launch-secondary').href);
	assert.equal(compare().searchParams.get('compare'), 'preliminary');
	assert.equal(compare().searchParams.get('home_selection'), 'residential.15-60.AT');
	trigger.click();
	await tick();
	get('textarea').value = 'Dachfläche A';
	get('[name=consent]').checked = true;
	get('[data-inq-close]').click();
	get('.lk-contact-open').click();
	assert.equal(get('textarea').value, '');
	assert.equal(get('[name=consent]').checked, false);
	assert.match(get('[data-inq-ctx-title]').textContent, /1 – 5 MWh\+ · DK/);
	assert.match(get('[data-inq-wa-preview]').textContent, /DK/);
	assert.doesNotMatch(get('[data-inq-wa-preview]').textContent, /Germany/);
	get('[data-inq-close]').click();
	const country = get('[data-lk-launch-country]');
	country.value = 'CH';
	country.dispatchEvent(new window.Event('change'));
	assert.equal(compare().searchParams.get('home_selection'), 'residential.15-60.CH');
	trigger.click();
	assert.equal(get('textarea').value, '');
	get('[data-inq-close]').click();
	country.value = 'AT';
	country.dispatchEvent(new window.Event('change'));
	trigger.click();
	assert.equal(get('textarea').value, 'Dachfläche A');
	assert.equal(get('[name=consent]').checked, false);
	assert.equal(get('[data-inq-scope]').hidden, true);
	const title = get('[data-inq-ctx-title]').textContent;
	assert.equal(title, 'Heimspeicher · 15 – 60 kWh · Österreich');
	assert.match(get('[data-inq-wa-preview]').textContent, /Österreich/);
	get('[name=consent]').checked = true;
	submit();
	await tick();
	const body = calls.find(call => call.url === '/submit').body;
	assert.equal(body.message, title + '\nDachfläche A');
	assert.equal(JSON.parse(body.linker_contact_selection).source, 'https://linker.test/de/');
});

test('a search handoff uses the latest term only on request and keeps the editable team draft separate', async t => {
	const { window, calls, get, submit } = fixture(t, [success]);
	const page = window.document.createElement('section');
	page.id = 'tv-blog-search-v1';
	page.innerHTML = '<input id="site-search" value="old"><div class="journal-empty"><p>Try again</p><a href="/products/">Products</a></div><div data-linker-genie-mount></div>';
	window.document.body.append(page);
	const asks = [];
	window.addEventListener('linker-genie-ask', e => asks.push(e.detail.message));
	const script = readFileSync(new URL('../../assets/search-help.js', import.meta.url), 'utf8');
	window.eval(script);
	assert.equal(calls.length, 0);
	assert.equal(asks.length, 0);
	const field = get('#site-search');
	const ask = get('.journal-empty [aria-controls="linker-genie-mount"]');
	const team = get('.journal-empty [data-linker-direct-inquiry]');
	field.value = '  ';
	ask.click();
	assert.equal(asks.length, 0);
	field.value = ' SAJ H2-10K-T3 ';
	ask.click();
	assert.deepEqual(asks, ['SAJ H2-10K-T3']);
	assert.equal(calls.length, 0);
	team.click();
	await tick();
	const message = get('[name=message]');
	assert.equal(message.value, 'SAJ H2-10K-T3');
	assert.equal(get('[name=consent]').checked, false);
	message.value = 'Please check the SAJ H2-10K-T3.';
	get('dialog').close();
	field.value = 'GW <test> & "parts"';
	team.click();
	assert.equal(message.value, field.value);
	assert.equal(get('test'), null);
	get('dialog').close();
	field.value = 'SAJ H2-10K-T3';
	team.click();
	assert.equal(message.value, 'Please check the SAJ H2-10K-T3.');
	submit();
	await tick();
	const posted = calls.filter(c => c.url === '/submit');
	assert.equal(posted.length, 1);
	assert.equal(posted[0].body.message, 'Please check the SAJ H2-10K-T3.');
	assert.equal(posted[0].body.intent, 'product');
	assert.equal(posted[0].body.linker_contact_selection, undefined);
	assert.equal(get('.journal-empty a').getAttribute('href'), '/products/');
});

test('the journal and matching results keep their native search actions', t => {
	const { window, get } = fixture(t, []);
	const page = window.document.createElement('section');
	page.id = 'tv-blog-search-v1';
	page.innerHTML = '<input id="journal-search"><div class="journal-empty"><a href="/blog/">All topics</a></div>';
	window.document.body.append(page);
	const script = readFileSync(new URL('../../assets/search-help.js', import.meta.url), 'utf8');
	window.eval(script);
	assert.equal(get('.journal-empty button'), null);
	page.innerHTML = '<input id="site-search"><div class="journal-grid"></div>';
	window.eval(script);
	assert.equal(page.querySelector('button'), null);
});

test('compatibility notes follow the selected sections and only retained public lines reach chat', async t => {
	const {get, trigger, window, calls, submit} = fixture(t, [success]);
	const matrix = window.document.createElement('div');
	matrix.id = 'linker-compatibility-matrix';
	window.document.body.append(matrix);
	const series = 'Commercial · GoodWe ETR Series';
	const limits = 'Not released · GoodWe ET';
	matrix.dataset.inquiryNotes = series + '\n' + limits;
	const open = surface => {
		trigger.dataset.linkerDirectInquiry = JSON.stringify({surface, url: 'https://linker.test/matrix/', title: 'GoodWe'});
		trigger.click();
	};
	open('compatibility');
	await tick();
	const notes = get('textarea');
	assert.equal(notes.value, matrix.dataset.inquiryNotes);
	assert.equal(notes.rows, 6);
	notes.value = series + '\nPrivate phone note';
	get('[name=consent]').checked = true;
	get('[data-inq-tab=wa]').click();
	const preview = get('[data-inq-wa-preview]').textContent;
	assert.ok(preview.includes(series));
	assert.doesNotMatch(preview, /Not released|Private/);
	assert.equal(new URL(get('[data-inq-wa-launch]').href).searchParams.get('text'), preview);
	get('dialog').close();
	matrix.dataset.inquiryNotes = limits;
	open('dock');
	assert.equal(notes.value, limits);
	assert.equal(notes.rows, 4);
	assert.equal(get('[name=consent]').checked, false);
	notes.value = '';
	get('dialog').close();
	matrix.dataset.inquiryNotes = series + '\n' + limits;
	open('mobile-bar');
	assert.equal(notes.value, series + '\nPrivate phone note');
	get('dialog').close();
	matrix.dataset.inquiryNotes = limits;
	open('compatibility');
	assert.equal(notes.value, '');
	notes.value = 'My own question';
	get('[name=consent]').checked = true;
	submit();
	await tick();
	assert.equal(calls.find(c => c.url === '/submit').body.message, 'My own question');
});
