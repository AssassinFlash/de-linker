import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { test } from 'node:test';

const { JSDOM } = createRequire(import.meta.url)('../../../linker-tools/node_modules/jsdom');
const source = readFileSync(new URL('../../assets/direct-inquiry.js', import.meta.url), 'utf8');
const reply = (data, ok = true) => ({ ok, json: async () => data });
const tick = () => new Promise(resolve => setTimeout(resolve, 0));

function fixture(t, outcomes) {
	const dom = new JSDOM('<html lang="en"><body><button id="trigger"></button>' +
		'<dialog id="lk-direct-inquiry-dialog" data-session-url="/session" data-submit-url="/submit" data-whatsapp="https://wa.me/8613312892178">' +
		'<template><button data-inq-close></button><main data-inq-editor><div class="lk-inq-ctx"><b data-inq-ctx-title></b><span data-inq-ctx-sku>Project inquiry</span></div>' +
		'<button data-inq-tab="quote"></button><button data-inq-tab="wa"></button><section data-inq-panel="quote"><form data-inq-form>' +
		'<input name="name"><input name="email"><input name="company"><textarea name="message"></textarea><button type="button" data-inq-scope>30–100 kWh</button>' +
		'<div data-inq-error hidden><span></span></div><button type="submit"></button><button type="button" data-inq-chat></button></form></section>' +
		'<section data-inq-panel="wa"><select data-inq-qty><option>1 unit</option><option>2–5 units</option></select>' +
		'<select data-inq-grid><option>Germany</option><option>Austria</option></select><pre data-inq-wa-preview data-greeting="Hello," data-request="Please quote."></pre><a data-inq-wa-launch></a></section>' +
		'</main><section data-inq-receipt hidden><span data-inq-reference></span><p data-inq-message></p><a data-inq-continue></a></section>' +
		'</template></dialog></body></html>', { url: 'https://linker.test/products/', runScripts: 'outside-only' });
	t.after(() => dom.window.close());
	const { window } = dom;
	const doc = window.document;
	const get = selector => doc.querySelector(selector);
	const trigger = get('#trigger');
	trigger.dataset.linkerDirectInquiry = JSON.stringify({ surface: 'archive', title: 'Model X', product_id: 45, sku: 'X-45', url: 'https://linker.test/product/x/' });
	get('dialog').showModal = () => get('dialog').setAttribute('open', '');
	const calls = [];
	const leads = [];
	const mounts = [];
	window.linkerTrack = (...args) => leads.push(args);
	doc.addEventListener('linker:inquiry-form-mounted', event => mounts.push(event.target));
	let sessionCount = 0;
	window.fetch = async (url, init) => {
		calls.push({ url, body: init.body ? JSON.parse(init.body) : null });
		if (url === '/session') {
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

test('the inquiry context only creates a decorative image for a product thumbnail', async t => {
	const { get, trigger } = fixture(t, []);
	trigger.click();
	assert.equal(get('.lk-inq-ctx img'), null);
	trigger.dataset.linkerDirectInquiry = JSON.stringify({ title: 'Model X', thumb_url: 'https://linker.test/model.webp' });
	trigger.click();
	const image = get('.lk-inq-ctx img');
	assert.equal(image.src, 'https://linker.test/model.webp');
	assert.equal(image.alt, '');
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
