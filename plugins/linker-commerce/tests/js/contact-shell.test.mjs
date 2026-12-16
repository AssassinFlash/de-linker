import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { JSDOM } from 'jsdom';

const script = readFileSync(new URL('../../assets/contact-shell.js', import.meta.url), 'utf8');
const settled = () => new Promise(resolve => setImmediate(resolve));

function fixture(fetch) {
	const dom = new JSDOM(`<form data-linker-contact-shell="1" data-linker-contact-session-url="/session">
		<input name="linker_contact_nonce"><input name="linker_request_id">
		<input name="name" value="My draft"><p role="alert" data-contact-session-error hidden></p><button>Send</button>
	</form>`, { runScripts: 'outside-only' });
	const { window } = dom;
	window.fetch = fetch;
	window.eval(script);
	const form = window.document.querySelector('form');
	return { window, form };
}

test('focus and repeated submits await one session and replay the native submit once', async () => {
	let resolve;
	let calls = 0;
	const { window, form } = fixture((url, options) => {
		calls++;
		assert.equal(url, '/session');
		assert.equal(options.method, 'POST');
		assert.equal(options.cache, 'no-store');
		assert.equal(options.credentials, 'same-origin');
		return new Promise(ready => { resolve = ready; });
	});
	const button = form.querySelector('button');
	const submit = () => form.dispatchEvent(new window.SubmitEvent('submit', { cancelable: true, submitter: button }));
	let sends = 0;
	form.requestSubmit = submitter => {
		assert.equal(submitter, button);
		assert.equal(submit(), true);
		sends++;
	};
	assert.equal(calls, 0);
	form.dispatchEvent(new window.Event('focusin'));
	form.dispatchEvent(new window.Event('input'));
	assert.equal(submit(), false);
	assert.equal(submit(), false);
	assert.equal(calls, 1);
	resolve({ ok: true, json: async () => ({ nonce: 'native', requestId: 'unique' }) });
	await settled();
	assert.equal(sends, 1);
	assert.equal(form.elements.linker_contact_nonce.value, 'native');
	assert.equal(form.elements.linker_request_id.value, 'unique');
	assert.equal(form.dataset.linkerContactReady, '1');
	assert.equal(submit(), false, 'double click after the session loaded');
	assert.equal(form.dispatchEvent(new window.SubmitEvent('submit', { cancelable: true })), false, 'Enter during native navigation');
	window.dispatchEvent(new window.PageTransitionEvent('pageshow', { persisted: true }));
	assert.equal(submit(), true, 'a restored contact page can submit again');
	window.close();
});

test('native contact also locks authenticated forms and releases a cancelled submission', async () => {
	const {window} = new JSDOM('<form class="linker-contact-form"><button>Send</button></form>', { runScripts: 'outside-only' });
	const form = window.document.forms[0];
	window.eval(script);
	const submit = () => form.dispatchEvent(new window.SubmitEvent('submit', { cancelable: true, bubbles: true }));
	window.document.addEventListener('submit', event => event.preventDefault(), { once: true });
	assert.equal(submit(), false);
	await settled();
	assert.equal(submit(), true);
	assert.equal(submit(), false);
	window.close();
});

test('bootstrap failure preserves the draft and lets the next interaction retry', async () => {
	let calls = 0;
	const { window, form } = fixture(async () => {
		if (++calls === 1) throw Error('offline');
		return { ok: true, json: async () => ({ nonce: 'native', requestId: 'unique' }) };
	});
	form.dispatchEvent(new window.Event('pointerdown'));
	await settled();
	const alert = form.querySelector('[role=alert]');
	assert.equal(alert.hidden, false);
	assert.equal(form.elements.name.value, 'My draft');
	assert.equal(form.dataset.linkerContactReady, undefined);
	form.dispatchEvent(new window.Event('focusin'));
	await settled();
	assert.equal(alert.hidden, true);
	assert.equal(form.dataset.linkerContactReady, '1');
	window.close();
});

test('the first inquiry field interaction starts the form once', async () => {
	const { window, form } = fixture(async () => ({ ok: true, json: async () => ({ nonce: 'native', requestId: 'unique' }) }));
	const calls = [];
	window.linkerTrack = (name, { lead_surface }) => calls.push([name, lead_surface]);
	form.insertAdjacentHTML('beforeend', '<fieldset class="lk-heard-from"><input name="heard_from"></fieldset>');
	const interact = (field, type) => field.dispatchEvent(new window.Event(type, { bubbles: true }));
	interact(form.elements.heard_from, 'focusin');
	assert.deepEqual(calls, []);
	for (const type of ['pointerdown', 'focusin', 'input', 'focusin']) interact(form.elements.name, type);
	assert.deepEqual(calls, [['form_start', 'contact_shell']]);
	await settled();
	window.close();
});

test('a follow-up reuses only the selected name and address and allows a different reply', () => {
	const dom = new JSDOM(`<form class="linker-contact-form">
		<div data-reply-contact><strong>From this inquiry</strong><span data-contact-name>Alex</span><span data-contact-email>alex@example.test</span></div>
		<div data-reply-contact><strong>From my account</strong><span data-contact-name>Maria</span><span data-contact-email>maria@example.test</span></div>
		<input name="name"><input name="email" required><input name="company" value="Solar GmbH">
		<input name="regarding" value="27"><input type="checkbox" name="consent">
	</form>`, { runScripts: 'outside-only' });
	const { window } = dom;
	const form = window.document.querySelector('form');
	window.eval(script);
	const choices = form.querySelectorAll('button[type=button]');
	assert.equal(choices.length, 2);
	assert.equal(form.elements.email.value, '');
	choices[1].click();
	assert.equal(form.elements.name.value, 'Maria');
	assert.equal(form.elements.email.value, 'maria@example.test');
	choices[0].click();
	assert.equal(form.elements.name.value, 'Alex');
	assert.equal(form.elements.email.value, 'alex@example.test');
	form.elements.email.value = 'project@example.test';
	assert.equal(new window.FormData(form).get('email'), 'project@example.test');
	assert.equal(form.elements.company.value, 'Solar GmbH');
	assert.equal(form.elements.regarding.value, '27');
	assert.equal(form.elements.consent.checked, false);
	window.close();
});
