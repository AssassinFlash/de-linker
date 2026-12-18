import assert from 'node:assert/strict';
import { test } from 'node:test';
import { fixture, tick } from './direct-inquiry.fixture.mjs';

test('a refused product quote opens a read-only review of the latest notes without credentials or consent', async t => {
	const { get, window, trigger, submit, calls } = fixture(t, [
		{ ok: false, retryMode: 'rotate', message: 'Check email', previewNonce: 'review-only' },
	]);
	const visits = [];
	window.HTMLFormElement.prototype.submit = function () {
		visits.push({ url: new URL(this.action), method: this.method, fields: Object.fromEntries(new window.FormData(this)) });
	};
	trigger.click();
	await tick();
	get('[name=name]').value = 'Buyer';
	get('[name=email]').value = 'demo@company';
	get('[name=company]').value = 'Private company';
	get('[name=consent]').checked = true;
	get('textarea').value = 'One unit';
	submit();
	await tick();
	get('textarea').value = 'Please quote 3 units\nPrivate delivery note';
	const link = get('[data-inq-error] a');
	assert.equal(link.hidden, false);
	link.click();
	assert.equal(visits.length, 1);
	const [{ url, method, fields }] = visits;
	assert.equal(method, 'post');
	assert.equal(url.origin + url.pathname, 'https://linker.test/contact/');
	assert.equal(url.searchParams.get('intent'), 'product');
	assert.equal(url.searchParams.get('source'), 'https://linker.test/product/x/');
	assert.doesNotMatch(url.href, /demo|review-only|delivery|Buyer|Private/);
	assert.equal(fields.linker_contact_preview_nonce, 'review-only');
	assert.equal(fields.linker_contact_preview_message, get('textarea').value);
	assert.doesNotMatch(JSON.stringify(fields), /demo|Buyer|company|consent|request-1|linker_contact_nonce/);
	assert.equal(calls.filter(c => c.url === '/submit').length, 1);
	assert.equal(window.sessionStorage.length + window.localStorage.length, 0);
});

test('the contact preview carries only the pairing lines retained by the buyer', async t => {
	const { get, window, trigger, submit } = fixture(t, [
		{ ok: false, retryMode: 'rotate', message: 'Check email', previewNonce: 'review-only' },
	]);
	const matrix = window.document.createElement('div');
	matrix.id = 'linker-compatibility-matrix';
	matrix.dataset.inquiryNotes = 'Wechselrichter · ET\nBatterie · LX';
	window.document.body.append(matrix);
	trigger.dataset.linkerDirectInquiry = JSON.stringify({
		surface: 'compatibility', title: 'Kompatibilität', url: 'https://linker.test/de/kompatibilitaet/',
	});
	let visit;
	window.HTMLFormElement.prototype.submit = function () {
		visit = { url: new URL(this.action), fields: Object.fromEntries(new window.FormData(this)) };
	};
	get('template').content.querySelector('[data-inq-error] a').href = '/de/kontakt/';
	trigger.click();
	await tick();
	assert.equal(get('textarea').value, matrix.dataset.inquiryNotes);
	get('textarea').value = 'Wechselrichter · ET\n3 Stück';
	submit();
	await tick();
	get('[data-inq-error] a').click();
	assert.equal(visit.url.pathname, '/de/kontakt/');
	assert.equal(visit.url.searchParams.get('intent'), 'project');
	assert.equal(visit.fields.linker_contact_preview_message, 'Wechselrichter · ET\n3 Stück');
	assert.equal(JSON.parse(visit.fields.linker_contact_preview_selection).source, 'https://linker.test/de/kompatibilitaet/');
	assert.doesNotMatch(visit.url.href, /ET|St%C3%BCck|Batterie/);
});

test('network interruption and same-request retries never offer a second inquiry path', async t => {
	const { get, trigger, submit, calls } = fixture(t, [
		new Error('lost response'),
		{ ok: false, retryMode: 'same_request', message: 'Try again' },
	]);
	get('dialog').dataset.submitError = 'Try again';
	trigger.click();
	await tick();
	for (let i = 0; i < 2; i++) {
		submit();
		await tick();
		assert.equal(get('[data-inq-error]').hidden, false);
		assert.equal(get('[data-inq-error] a').hidden, true);
	}
	assert.deepEqual(calls[1].body, calls[2].body);
});
