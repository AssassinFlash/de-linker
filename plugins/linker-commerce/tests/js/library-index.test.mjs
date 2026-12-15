import assert from 'node:assert/strict';
import { test } from 'node:test';
import { readFileSync } from 'node:fs';
import {fixture, boot, scripts} from './library-fixture.mjs';

for (const [i, name] of ['index', 'reader', 'results', 'entry', 'complete dependency set'].entries()) {
 test('server links remain usable without the ' + name + ' script', t => {
  const dom = fixture();
  t.after(() => dom.window.close());
  // The public template prints search and filters before deferred JS.
  dom.window.document.querySelector('.linker-library-search').hidden = false;
  dom.window.document.querySelector('[data-library-filters]').hidden = false;
  // Cached HTML can still reference only library-ui.js?ver=<old hash>.
  const parts = i === 4 ? scripts.slice(-1) : scripts.filter((_, position) => position !== i);
  const doc = boot(dom, parts);
  assert.equal(doc.querySelector('.is-enhanced'), null);
  assert.equal(doc.querySelector('.linker-library-search').hidden, true);
  assert.equal(doc.querySelector('[data-library-filters]').hidden, true);
  assert.equal(doc.querySelectorAll('[data-library-panel][hidden]').length, 0);
  assert.equal(doc.querySelector('[data-library-tab="faq"]').hash, '#linker-library-panel-faq');
  assert.ok(doc.querySelector('#linker-library-answers-chint summary'));
  assert.equal(doc.querySelectorAll('.linker-library-doc-list li:not([hidden])').length, 25);
  assert.equal(doc.querySelector('.linker-library-doc-list a').href, 'https://de-linker.test/a.pdf');
 });
}

const citation = {source: 'Manual, p. 2', source_url: '/manual.pdf#page=2'};

function delayedLibrary(t, extra = [{...citation,
 product: 'Chint', question: 'DTSU666 meter?', answer: 'Second answer.', url: '/product/chint/'
}]) {
 const dom = fixture();
 t.after(() => dom.window.close());
 const {window} = dom;
 const card = window.document.querySelector('#linker-library-answers-chint');
 card.dataset.libraryTotal = String(1 + extra.length);
 let resolve;
 let calls = 0;
 window.fetch = () => new Promise(done => { calls++; resolve = done; });
 const doc = boot(dom);
 const input = doc.querySelector('.linker-library-q');
 const type = value => {
  input.value = value;
  input.dispatchEvent(new window.Event('input', {bubbles: true}));
 };
 const key = value => input.dispatchEvent(new window.KeyboardEvent('keydown', {
  key: value, bubbles: true, cancelable: true
 }));
 const finish = async () => {
  assert.equal(calls, 1);
  resolve({ok: true, json: async () => ({
   skus: {'https://de-linker.test/a.pdf': ['DLK-SAJ-XYZ']},
   extraFaqs: {[card.id]: extra}
  })});
  await new Promise(done => setImmediate(done));
 };
 return {window, doc, input, type, key, finish, card};
}

for (const action of ['escape', 'filter', 'tab', 'repeat', 'edit back']) {
 test('pending Enter follows only the last reader action: ' + action, async t => {
  const {window, doc, type, key, finish} = delayedLibrary(t);
  const events = [];
  window.addEventListener('linker-genie-ask', e => events.push(e.detail.message));
  type('ABC12345');
  key('Enter');
  if (action === 'escape') key('Escape');
  if (action === 'filter') doc.querySelector('button[data-library-type="manual"]').click();
  if (action === 'tab') doc.querySelector('[data-library-tab="faq"]').click();
  if (action === 'repeat') key('Enter');
  if (action === 'edit back') { type('ABC123456'); type('ABC12345'); }
  await finish();
  assert.deepEqual(events, action === 'repeat' ? ['ABC12345'] : []);
 });
}

test('an abandoned pending FAQ page does not advance a hidden card or take focus', async t => {
 const {doc, card, finish} = delayedLibrary(t);
 doc.querySelector('[data-library-tab="faq"]').click();
 card.querySelector('[data-library-page="next"]').click();
 const tab = doc.querySelector('[data-library-tab="documents"]');
 tab.focus();
 tab.click();
 await finish();
 assert.equal(doc.activeElement, tab);
 assert.equal(card.querySelector('[aria-current="page"]').textContent, '1');
 assert.equal(doc.querySelector('[data-library-tab="documents"]').getAttribute('aria-selected'), 'true');
});

test('a pending SKU gains suggestions when the index arrives unless dismissed', async t => {
 const {doc, type, finish} = delayedLibrary(t);
 type('dlksajxyz');
 const popup = doc.querySelector('#linker-library-suggest');
 assert.equal(popup.hidden, true);
 await finish();
 assert.equal(popup.hidden, false);
 assert.equal(popup.querySelectorAll('[role="option"]').length, 6);
});

test('a pending answer cannot replace the selected PDF on Enter', async t => {
 const {window, doc, input, type, key, finish} = delayedLibrary(t);
 const opened = [];
 window.open = target => { opened.push(target); };
 const revealed = [];
 window.HTMLElement.prototype.scrollIntoView = function () { revealed.push(this); };
 type('DTSU666');
 key('ArrowDown');
 const active = () => doc.getElementById(input.getAttribute('aria-activedescendant'));
 const selected = active().textContent;
 await finish();
 assert.equal(active().textContent, selected);
 assert.ok(revealed.at(-1) === active(), 'keep the re-ranked option visible');
 assert.equal(active().getAttribute('aria-selected'), 'true');
 key('Enter');
 assert.deepEqual(opened, ['https://de-linker.test/a.pdf']);
 assert.equal(input.value, 'DTSU666');
});

for (const failure of ['partial', 'missing', 'invalid SKU', 'missing citation', 'no source fields', 'empty source',
 'missing page', 'invalid page', 'empty text', 'cached count mismatch']) {
 test('an incomplete index leaves no partial rows or aliases before a clean retry: ' + failure, async t => {
  const dom = fixture();
  t.after(() => dom.window.close());
  const {window} = dom;
  const card = window.document.querySelector('#linker-library-answers-chint');
  card.dataset.libraryTotal = '3';
  const answer = {...citation, product: 'Chint', question: 'Meter size?', answer: 'Small.', url: '/product/chint/'};
  const good = {skus: {}, extraFaqs: {[card.id]: [answer, {...answer, question: 'Meter colour?'}]}};
  const bad = structuredClone(good);
  bad.skus['https://de-linker.test/a.pdf'] = ['STALE-SKU'];
  if (failure === 'partial') bad.extraFaqs[card.id][1] = null;
  if (failure === 'missing') bad.extraFaqs = {};
  if (failure === 'invalid SKU') bad.skus['https://de-linker.test/a.pdf'] = [null];
  const invalid = bad.extraFaqs[card.id]?.[1];
  if (failure === 'missing citation') delete invalid.source_url;
  if (failure === 'no source fields') { delete invalid.source; delete invalid.source_url; }
  if (failure === 'empty source') invalid.source = ' ';
  if (failure === 'missing page') invalid.source_url = '/manual.pdf';
  if (failure === 'invalid page') invalid.source_url = '/manual.pdf#page=0';
  if (failure === 'empty text') invalid.answer = ' ';
  if (failure === 'cached count mismatch') bad.extraFaqs[card.id].pop();
  let calls = 0;
  window.fetch = async (_, options) => {
   calls++;
   const cached = failure === 'cached count mismatch' && options.cache !== 'reload';
   return {ok: true, json: async () => calls === 1 || cached ? bad : good};
  };
  const doc = boot(dom);
  const input = doc.querySelector('.linker-library-q');
  input.value = 'STALE-SKU';
  input.dispatchEvent(new window.Event('input', {bubbles: true}));
  await new Promise(done => setImmediate(done));
  const host = doc.querySelector('[data-library-results]');
  assert.equal(card.querySelectorAll('details').length, 1);
  assert.equal(host.querySelectorAll('.linker-library-hit').length, 0);
  assert.ok(host.querySelector('[data-library-retry]'));
  host.querySelector('[data-library-retry]').click();
  await new Promise(done => setImmediate(done));
  assert.equal(calls, 2);
  assert.equal(host.querySelectorAll('.linker-library-hit').length, 0);
  assert.equal(card.querySelectorAll('details').length, 3);
  assert.equal(doc.querySelector('#linker-library-result-count').textContent, '0 results');
 });
}

test('a temporary document preview URL cannot steal aliases during index loading', async t => {
 const {window, doc, input, type, finish} = delayedLibrary(t);
 const link = doc.querySelector('.linker-library-doc-list a');
 const hint = [...link.pathname].reduce((n, ch) => (31 * n + ch.charCodeAt(0)) >>> 0, 0);
 window.linkerPreviewPaths = [hint];
 window.eval(readFileSync(new URL('../../assets/document-preview.js', import.meta.url), 'utf8'));
 doc.addEventListener('click', event => event.preventDefault(), {once:true});
 input.focus();
 link.click();
 assert.match(link.href, /linker_preview=en-1/);
 await finish();
 type('dlksajxyz');
 assert.equal(doc.querySelector('#linker-library-result-count').textContent, '25 results');
});

test('a selected FAQ stays actionable when new matches would displace it from the top six', async t => {
 const extra = Array.from({length: 6}, (_, i) => ({
  ...citation, question: 'Stackable? ' + i, product: 'Chint', answer: 'Yes', url: '/product/chint/'
 }));
 const {window, doc, input, type, key, finish, card} = delayedLibrary(t, extra);
 const sent = [];
 window.addEventListener('linker-genie-ask', event => sent.push(event.detail.message));
 type('stackable?');
 key('ArrowDown');
 const choice = () => doc.getElementById(input.getAttribute('aria-activedescendant'))?.textContent;
 const before = choice();
 assert.match(before, /Chint module stackable/);
 await finish();
 const after = choice();
 key('Enter');
 assert.deepEqual(sent, []);
 assert.equal(after, before);
 assert.equal(card.querySelector('details').open, true);
 assert.equal(input.value, '');
});

for (const target of ['[data-library-clear]', '[data-library-tab="faq"]']) {
 test('leaving the input dismisses late suggestions at ' + target, async t => {
  const {doc, input, type, key, finish} = delayedLibrary(t);
  input.focus();
  type('dlksajxyz');
  key('Tab');
  const next = doc.querySelector(target);
  next.focus();
  await finish();
  assert.equal(doc.activeElement, next);
  assert.equal(doc.querySelector('#linker-library-suggest').hidden, true);
  assert.equal(input.getAttribute('aria-expanded'), 'false');
  assert.equal(input.value, 'dlksajxyz');
 });
}

for (const selector of ['a', 'a[href="/product/chint/"]']) {
 test('late search preserves the same row and focused link ' + selector, async t => {
  const {doc, type, key, finish} = delayedLibrary(t);
  type('DTSU666');
  key('Escape');
  const link = doc.querySelectorAll('[data-library-results] .linker-library-hit')[4].querySelector(selector);
  link.focus();
  await finish();
  assert.ok(doc.activeElement === doc.querySelectorAll('[data-library-results] .linker-library-hit')[4].querySelector(selector));
 });
}

test('a page without any directory link does no card position checks while scrolling', t => {
 const dom = fixture();
 t.after(() => dom.window.close());
 const doc = dom.window.document;
 doc.querySelectorAll('[data-library-spy-link]').forEach(link => link.remove());
 let reads = 0;
 doc.querySelectorAll('[data-library-spy]').forEach(el => {
  el.getClientRects = () => { reads++; return []; };
 });
 boot(dom);
 dom.window.dispatchEvent(new dom.window.Event('scroll'));
 assert.equal(reads, 0);
});

test('an IME confirmation does not hand the partially composed query to Genie', async t => {
 const {window, input, type, finish} = delayedLibrary(t);
 const sent = [];
 window.addEventListener('linker-genie-ask', event => sent.push(event.detail.message));
 type('Where can I find this?');
 input.dispatchEvent(new window.KeyboardEvent('keydown', {
  key: 'Enter', isComposing: true, bubbles: true, cancelable: true
 }));
 await finish();
 assert.deepEqual(sent, []);
});

for (const query of ['GW10K-ETA-G20', 'DLK-GOODWE-GW10KETAG20']) {
 test('a shared PDF returns to the selected product for '+query, async t => {
  const dom = fixture();
  t.after(() => dom.window.close());
  const {window} = dom;
  const title = 'GoodWe ESA GW10K-ETA-G20 (10 kW)';
  const sku = 'DLK-GOODWE-GW10KETAG20';
  const target = {title, url: '/de/produkt/goodwe-10/'};
  const doc = window.document;
  const original = doc.querySelector('.linker-library-doc-list li');
  original.lastElementChild.outerHTML = '<p><a href="/de/produkt/goodwe-29/">GoodWe 29.999 kW</a> (+12)</p>';
  window.fetch = async () => ({ok:true, json:async()=>({
   skus:{'https://de-linker.test/a.pdf':[sku, title]},extraFaqs:{},
   modelLinks:{[title]:target,[sku]:target}
  })});
  boot(dom);
  const input = doc.querySelector('.linker-library-q');
  input.value = query;
  input.dispatchEvent(new window.Event('input',{bubbles:true}));
  doc.querySelector('[data-library-tab="documents"]').click();
  await new Promise(done=>setImmediate(done));
  const row = doc.querySelector('[data-library-results] .linker-library-doc');
  assert.equal(row.querySelector('p a').pathname, target.url);
  assert.equal(row.querySelector('p a').textContent, title);
  assert.equal(row.querySelector('p a > span').textContent, title);
  assert.equal(row.querySelector('p a > mark'), null);
  assert.match(row.querySelector('p').textContent,/\(\+12\)/);
  assert.equal(row.querySelector('a').pathname, '/a.pdf');
  assert.equal(original.querySelector('p a').pathname,'/de/produkt/goodwe-29/');
 });
}
