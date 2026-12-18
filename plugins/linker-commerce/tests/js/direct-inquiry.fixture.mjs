import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';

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
		'<div data-inq-error hidden><span></span><a href="/contact/">Open contact page</a></div><button type="submit"></button><button type="button" data-inq-chat></button></form></section>' +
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

export { fixture, success, tick };
