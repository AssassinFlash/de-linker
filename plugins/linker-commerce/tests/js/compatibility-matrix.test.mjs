import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { test } from 'node:test';

const require = createRequire(import.meta.url);
const { JSDOM } = require('../../../linker-tools/node_modules/jsdom');

test('series filters reveal the complete native disclosure within their own matrix section', () => {
 const section = `<section><div class="lk-matrix-filters" hidden>
   <button data-series-filter="" aria-pressed="true">All</button>
   <button data-series-filter="H2" aria-pressed="false">H2</button>
   <button data-series-filter="H3" aria-pressed="false">H3</button>
 </div><details data-matrix-series="H2"><summary>H2</summary><a href="/manual.pdf">Manual</a></details>
 <details data-matrix-series="H3"><summary>H3</summary></details></section>`;
 const dom = new JSDOM(section + section, { runScripts: 'outside-only' });
 const doc = dom.window.document;
 dom.window.eval(readFileSync(new URL('../../assets/compatibility-matrix.js', import.meta.url), 'utf8'));
 const [first, second] = doc.querySelectorAll('section');
 const [all, h2] = first.querySelectorAll('button');
 const [selected, other] = first.querySelectorAll('details');
 assert.equal(first.querySelector('.lk-matrix-filters').hidden, false);
 h2.click();
 assert.equal(h2.getAttribute('aria-pressed'), 'true');
 assert.ok(selected.open);
 assert.equal(other.dataset.seriesFiltered, '1');
 assert.equal(second.querySelector('details').open, false);
 all.click();
 assert.equal(other.dataset.seriesFiltered, '0');
 assert.equal(all.getAttribute('aria-pressed'), 'true');
 assert.equal(selected.querySelector('a').getAttribute('href'), '/manual.pdf');
 dom.window.close();
});

test('a translated matrix restores known choices in each section and preserves unrelated navigation', t => {
	const block = (id, label) => `<section id="${id}"><div class="lk-matrix-filters" aria-label="${label}">
		<button data-series-filter="" aria-pressed="true">All</button><button data-series-filter="ETR &amp; 50">ETR</button>
		<button data-series-filter="ESA">ESA</button></div>
		<details data-matrix-series="ETR &amp; 50"></details><details data-matrix-series="ESA"></details></section>`;
	const dom = new JSDOM(`<a data-linker-language-choice="de" href="/de/matrix/?keep=yes"></a>
		<div id="linker-compatibility-matrix">${block('commercial', 'Commercial')}${block('limits', 'Not released')}
		<footer class="lk-matrix-handoff"><a data-linker-direct-inquiry='{"surface":"compatibility"}'></a>
		<a class="lk-wa-pill" href="https://wa.me/123"></a></footer></div>`, {
		url: 'https://linker.test/matrix/?series-commercial=ETR+%26+50&series-limits=Invalid&ref=abc#commercial', runScripts: 'outside-only',
	});
	t.after(() => dom.window.close());
	const {window} = dom;
	const get = q => window.document.querySelector(q);
	window.eval(readFileSync(new URL('../../assets/compatibility-matrix.js', import.meta.url), 'utf8'));
	const translated = () => new URL(get('[data-linker-language-choice]').href);
	const notes = () => get('#linker-compatibility-matrix').dataset.inquiryNotes;
	assert.ok(get('#commercial details').open);
	assert.equal(get('#limits details').open, false);
	assert.equal(translated().searchParams.get('series-commercial'), 'ETR & 50');
	assert.equal(translated().searchParams.has('series-limits'), false);
	assert.equal(notes(), 'Commercial · ETR & 50');
	get('#limits [data-series-filter="ESA"]').click();
	assert.equal(notes(), 'Commercial · ETR & 50\nNot released · ESA');
	assert.equal(translated().hash, '#limits');
	assert.equal(translated().searchParams.get('keep'), 'yes');
	assert.equal(new URL(window.location).searchParams.get('ref'), 'abc');
	assert.equal(JSON.parse(get('.lk-wa-pill').dataset.linkerDirectInquiry).tab, 'wa');
	get('#commercial button').click();
	assert.equal(notes(), 'Not released · ESA');
	assert.equal(translated().searchParams.has('series-commercial'), false);
	get('#limits button').click();
	assert.ok(!notes());
	assert.equal(get('.lk-wa-pill').hasAttribute('data-linker-direct-inquiry'), false);
	assert.equal(get('.lk-wa-pill').href, 'https://wa.me/123');
});
