import assert from 'node:assert/strict';
import { test } from 'node:test';
import { readFileSync } from 'node:fs';
import {fixture, boot, scripts} from './library-fixture.mjs';

for (const [i, name] of ['index', 'reader', 'results', 'complete dependency set'].entries()) {
 test('server links remain usable without the ' + name + ' script', t => {
  const dom = fixture();
  t.after(() => dom.window.close());
  // The public template prints search and filters before deferred JS.
  dom.window.document.querySelector('.linker-library-search').hidden = false;
  // Cached HTML can still reference only library-ui.js?ver=<old hash>.
  const parts = i === 3 ? scripts.slice(-1) : scripts.filter((_, position) => position !== i);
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

function delayedLibrary(t) {
 const dom = fixture();
 t.after(() => dom.window.close());
 const {window} = dom;
 const card = window.document.querySelector('#linker-library-answers-chint');
 card.dataset.libraryTotal = '2';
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
   extraFaqs: {'linker-library-answers-chint': [{
    product: 'Chint', question: 'DTSU666 meter?', answer: 'Second answer.', url: '/product/chint/'
   }]}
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
 type('DTSU666');
 key('ArrowDown');
 const active = () => doc.getElementById(input.getAttribute('aria-activedescendant'));
 const selected = active().textContent;
 await finish();
 assert.equal(active().textContent, selected);
 assert.equal(active().getAttribute('aria-selected'), 'true');
 key('Enter');
 assert.deepEqual(opened, ['https://de-linker.test/a.pdf']);
 assert.equal(input.value, 'DTSU666');
});

for (const failure of ['partial', 'missing', 'invalid SKU', 'missing citation']) {
 test('an incomplete index leaves no partial rows or aliases before a clean retry: ' + failure, async t => {
  const dom = fixture();
  t.after(() => dom.window.close());
  const {window} = dom;
  const card = window.document.querySelector('#linker-library-answers-chint');
  card.dataset.libraryTotal = '3';
  const answer = {product: 'Chint', question: 'Meter size?', answer: 'Small.', url: '/product/chint/'};
  const good = {skus: {}, extraFaqs: {[card.id]: [answer, {...answer, question: 'Meter colour?'}]}};
  const bad = structuredClone(good);
  bad.skus['https://de-linker.test/a.pdf'] = ['STALE-SKU'];
  if (failure === 'partial') bad.extraFaqs[card.id][1] = null;
  if (failure === 'missing') bad.extraFaqs = {};
  if (failure === 'invalid SKU') bad.skus['https://de-linker.test/a.pdf'] = [null];
  if (failure === 'missing citation') bad.extraFaqs[card.id][1].source = 'Missing';
  let calls = 0;
  window.fetch = async () => ({ok: true, json: async () => ++calls === 1 ? bad : good});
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
