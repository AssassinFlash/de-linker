import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { test } from 'node:test';
const require = createRequire(import.meta.url);
const {JSDOM} = require('../../../linker-tools/node_modules/jsdom');
const library = require('../../assets/library-ui.js');
const source = readFileSync(new URL('../../assets/library-ui.js', import.meta.url), 'utf8');

test('search matches fold case and accents, and require every word', () => {
 assert.equal(library.matches('GoodWe inverter 10 kW', 'GOODWE 10'), true);
 assert.equal(library.matches('Lösungsentwurf hinzufügen', 'losungsentwurf'), true);
 assert.equal(library.matches('Gleichstrom-Anschluss', 'gleichstrom anschluss'), true);
 assert.equal(library.matches('GoodWe inverter', 'GoodWe battery'), false);
 assert.equal(library.matches('Anything', '   '), true);
});

test('ranking prefers a title match over a body match', () => {
 const title = library.score('Chint DTSU666 datasheet', 'meter, EN', 'dtsu666');
 const body = library.score('Chint manual', 'the DTSU666 meter', 'dtsu666');
 assert.ok(title > body, `${title} should beat ${body}`);
 assert.equal(library.score('Anything', 'body', ''), 0);
});

test('highlight ranges cover every term once and merge overlaps', () => {
 assert.deepEqual(library.highlightRanges('Chint DTSU666 catalog', 'dtsu'), [[6, 10]]);
 assert.deepEqual(library.highlightRanges('GoodWe GoodWe', 'goodwe'), [[0, 6], [7, 13]]);
 assert.deepEqual(library.highlightRanges('Lösungsentwurf', 'losung'), [[0, 6]]);
 assert.deepEqual(library.highlightRanges('nothing here', 'zzz'), []);
 assert.deepEqual(library.highlightRanges('anything', '  '), []);
});

test('pagination windows the first page, the last and the current one', () => {
 assert.deepEqual(library.pageWindow(1, 1), [1]);
 assert.deepEqual(library.pageWindow(1, 3), [1, 2, 3]);
 assert.deepEqual(library.pageWindow(5, 12), [1, 4, 5, 6, 12]);
 assert.deepEqual(library.pageWindow(12, 12), [1, 11, 12]);
});

test('a page slice clamps out-of-range pages and keeps 20 rows a page', () => {
 const rows = Array.from({length: 45}, (_, i) => i + 1);
 assert.deepEqual(library.paginate(rows, 1, 20).items.length, 20);
 assert.equal(library.paginate(rows, 1, 20).pages, 3);
 assert.deepEqual(library.paginate(rows, 3, 20).items, [41, 42, 43, 44, 45]);
 assert.equal(library.paginate(rows, 99, 20).page, 3);
 assert.equal(library.paginate(rows, 0, 20).page, 1);
 assert.equal(library.PAGE_SIZE, 20);
});

test('the document register is the default and explicit section links round-trip', () => {
 assert.equal(library.tabFromSearch(''), 'documents');
 assert.equal(library.tabFromSearch('?tab=faq'), 'faq');
 assert.equal(library.tabFromSearch('?tab=documents'), 'documents');
 assert.equal(library.tabFromSearch('?lang=de&tab=documents&page=2'), 'documents');
 assert.equal(library.tabFromSearch('?tabs=documents'), 'documents');
 assert.equal(library.tabUrl('/faq-download/', '', '', 'documents'), '/faq-download/?tab=documents');
 assert.equal(library.tabUrl('/faq-download/', '?tab=documents', '', 'faq'), '/faq-download/?tab=faq');
 assert.equal(library.tabUrl('/faq-download/', '?kind=2', '#x', 'faq'), '/faq-download/?kind=2&tab=faq#x');
 assert.equal(library.tabUrl('/de/faq-download/', '?tab=documents', '#linker-library-zone-documents', 'documents'), '/de/faq-download/?tab=documents#linker-library-zone-documents');
});

/** The page's own markup, as the template and the fragments print it. */
function page(rows) {
 return `<!doctype html><html><body>
 <div id="linker-faq-page" class="linker-library">
  <div class="linker-library-searchbox"><div class="linker-library-search" hidden>
   <input class="linker-library-q" type="search" role="combobox" aria-expanded="false" aria-controls="linker-library-suggest">
   <button type="button" class="linker-library-clear" data-library-clear hidden>×</button>
   <span class="linker-library-count" id="linker-library-result-count">432 on file</span>
  </div><div id="linker-library-suggest" role="listbox" hidden></div></div>
  <div class="linker-library-tabbar"><div class="linker-library-tablist" role="tablist">
   <a id="linker-library-tab-faq" role="tab" href="#linker-library-panel-faq" data-library-tab="faq" aria-selected="true">FAQ <span class="linker-library-n">16</span></a>
   <a id="linker-library-tab-documents" role="tab" href="#linker-library-panel-documents" data-library-tab="documents" aria-selected="false">Documents <span class="linker-library-n">25</span></a>
  </div></div>
  <div class="linker-library-layout">
   <aside class="linker-library-rail"><div class="linker-library-rail-group" data-library-nav="faq"><nav class="linker-library-toc">
    <a href="#linker-library-trade-0" data-library-spy-link>Ordering <span class="linker-library-n">2</span></a>
    <a href="#linker-library-answers-chint" data-library-spy-link>Chint <span class="linker-library-n">1</span></a>
   </nav></div><div class="linker-library-rail-group" data-library-nav="documents"><nav class="linker-library-toc">
    <a href="#linker-library-docs-chint" data-library-spy-link>Chint <span class="linker-library-n">3</span></a>
   </nav></div></aside>
   <div class="linker-library-main">
    <nav class="linker-library-chips"><div class="linker-library-chips-scroll" data-library-nav="faq"><a class="linker-library-chip" href="#linker-library-zone-trade" data-library-spy-link data-library-zone="linker-library-zone-trade">Before your inquiry</a></div><div class="linker-library-chips-scroll" data-library-nav="documents"><a class="linker-library-chip" href="#linker-library-docs-chint" data-library-spy-link>Chint <span class="linker-library-n">3</span></a></div></nav>
    <div class="linker-library-panel" id="linker-library-panel-faq" data-library-panel="faq">
     <section class="linker-library-zone" id="linker-library-zone-trade" data-library-spy data-library-zone="linker-library-zone-trade">
      <h2 class="linker-library-zone-title">Before your inquiry</h2><div class="linker-library-stack">
      <article class="linker-library-card" id="linker-library-trade-0" data-library-card data-library-kind="trade" data-library-spy data-library-zone="linker-library-zone-trade">
       <header class="linker-library-card-head"><h3 class="linker-library-card-title">Ordering</h3><span class="linker-library-n" data-library-card-count>2</span></header>
       <div class="linker-library-rows">${rows.trade}</div>
      </article></div></section>
     <section class="linker-library-zone" id="linker-library-zone-answers" data-library-spy data-library-zone="linker-library-zone-answers">
      <h2 class="linker-library-zone-title">Product answers</h2><div class="linker-library-stack">
      <article class="linker-library-card" id="linker-library-answers-chint" data-library-card data-library-kind="answer" data-library-spy data-library-zone="linker-library-zone-answers">
       <header class="linker-library-card-head"><h3 class="linker-library-card-title">Chint</h3><span class="linker-library-n" data-library-card-count>1</span></header>
       <div class="linker-library-rows">${rows.answers}</div>
      </article></div></section>
    </div>
    <div class="linker-library-panel" id="linker-library-panel-documents" data-library-panel="documents">
     <div class="linker-library-filters" data-library-filters><button type="button" data-library-brand="all">All brands <span class="linker-library-n"></span></button><button type="button" data-library-brand="chint">Chint <span class="linker-library-n"></span></button><button type="button" data-library-type="all" aria-pressed="true">All <span class="linker-library-n">25</span></button><button type="button" data-library-type="datasheet" aria-pressed="false">Datasheet <span class="linker-library-n">13</span></button><button type="button" data-library-type="manual" aria-pressed="false">Manual <span class="linker-library-n">12</span></button></div>
     <section class="linker-library-zone" id="linker-library-zone-documents" data-library-spy data-library-zone="linker-library-zone-documents">
      <h2 class="linker-library-zone-title">Brands</h2><div class="linker-library-stack">
      <article class="linker-library-card" id="linker-library-docs-chint" data-library-card data-library-kind="document" data-library-spy data-library-zone="linker-library-zone-documents">
       <header class="linker-library-card-head"><h3 class="linker-library-card-title">Chint</h3><span class="linker-library-n" data-library-card-count>3</span></header>
       <div class="linker-library-rows"><ul class="linker-library-doc-list">${rows.documents}</ul></div>
      </article></div></section>
    </div>
   </div>
  </div>
  <script type="application/json" id="linker-library-config">{"pageSize":20,"faqPageSize":1,"indexUrl":"/wp-json/linker/v1/library-index?lang=en","genieUrl":"/genie/","i18n":{"resultsOne":"%d result","resultsOther":"%d results","onFile":"%d on file","empty":"Nothing on file matches that search.","indexLoading":"Searching the full library…","indexError":"Full search unavailable.","retry":"Try again","emptySoft":"No documents of this type.","askGenie":"Ask Genie","previous":"Previous","next":"Next","pages":"Pages","questions":"Questions","documents":"Documents","trade":"Trade rule","answer":"Answer","document":"Document","inAnswer":"In the answer","clear":"Clear search"}}</script>
 </div></body></html>`;
}

const QA = (question, answer) => `<details class="linker-library-qa" data-library-item><summary class="linker-library-qa-head"><span class="linker-library-qa-text"><span class="linker-library-qa-q">${question}</span></span></summary><div class="linker-library-qa-a"><p>${answer}</p></div></details>`;
const DOC = (title, type) => `<li data-t="${type}"><a href="https://de-linker.test/a.pdf">${title}</a><small>${type} · EN</small><span><a href="/product/chint/">Chint</a></span></li>`;

/** The page with rows: 25 documents so the pager has two pages. */
function fixture() {
 const many = Array.from({length: 25}, (_, i) => DOC(`Chint DTSU666 document ${i + 1}`, i % 2 ? 'manual' : 'datasheet')).join('');
 return new JSDOM(page({
  trade: QA('What is the minimum order quantity?', 'There is no pallet minimum.') + QA('How are quotations processed?', 'Net pricing and a bill of materials.'),
  answers: QA('Is the Chint module stackable?', 'Yes, up to four modules.'),
  documents: many
 }), {runScripts: 'outside-only', pretendToBeVisual: true, url: 'https://de-linker.test/faq-download/'});
}

function boot(dom) {
 // jsdom has no layout or scroll implementation; real reader geometry is
 // asserted by library-visual-details.spec.ts, never by synthetic boxes here.
 dom.window.scrollTo = () => {};
 dom.window.fetch ??= async () => ({ok: true, json: async () => ({skus: {}, extraFaqs: {}})});
 dom.window.eval(source);
 return dom.window.document;
}

test('language links retain library query, tab and type on the native translated route', () => {
 const dom = fixture();
 const language = dom.window.document.createElement('a');
 language.hreflang = 'de';
 language.setAttribute('data-linker-language-choice', 'de');
 language.href = '/de/faq-dokumente/';
 dom.window.document.body.appendChild(language);
 const doc = boot(dom);
 doc.querySelector('#linker-library-tab-documents').click();
 doc.querySelector('[data-library-filters] [data-library-type="manual"]').click();
 const input = doc.querySelector('.linker-library-q');
 input.value = 'Chint & "DTSU666"';
 input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
 const target = new URL(language.href);
 assert.equal(target.pathname, '/de/faq-dokumente/');
 assert.equal(target.searchParams.get('q'), input.value);
 assert.equal(target.searchParams.get('tab'), 'documents');
 assert.equal(target.searchParams.get('type'), 'manual');
 const translated = fixture();
 translated.reconfigure({url: target.href});
 const next = boot(translated);
 assert.equal(next.querySelector('.linker-library-q').value, input.value);
 assert.equal(next.querySelector('#linker-library-tab-documents').getAttribute('aria-selected'), 'true');
 assert.equal(next.querySelector('[data-library-filters] [data-library-type="manual"]').getAttribute('aria-pressed'), 'true');
 assert.equal(next.querySelector('#linker-library-suggest').hidden, true, 'restoration does not open suggestions');
 translated.window.history.replaceState(null, '', '?q=Chint&type=datasheet');
 translated.window.dispatchEvent(new translated.window.PopStateEvent('popstate'));
 assert.equal(next.querySelector('.linker-library-q').value, 'Chint');
 assert.equal(next.querySelector('#linker-library-tab-documents').getAttribute('aria-selected'), 'true');
 assert.equal(next.querySelector('[data-library-filters] [data-library-type="datasheet"]').getAttribute('aria-pressed'), 'true');
 doc.querySelector('[data-library-clear]').click();
 assert.equal(new URL(language.href).searchParams.has('q'), false);
 assert.equal(new URL(language.href).searchParams.get('type'), 'manual');
 dom.window.close();
 translated.window.close();
});

test('invalid library discriminators reset without changing unrelated or external language links', () => {
 const dom = fixture();
 dom.reconfigure({url: 'https://de-linker.test/faq-download/?tab=invalid&type=unrecognized'});
 const doc = dom.window.document;
 doc.body.insertAdjacentHTML('beforeend', '<a hreflang="de" href="/other/">Other translation</a><a data-linker-language-choice="de" hreflang="de" href="https://external.test/de/">External</a>');
 boot(dom);
 assert.equal(doc.querySelector('#linker-library-tab-documents').getAttribute('aria-selected'), 'true');
 assert.equal(doc.querySelector('[data-library-filters] [data-library-type="all"]').getAttribute('aria-pressed'), 'true');
 const input = doc.querySelector('.linker-library-q');
 input.value = 'chint';
 input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
 assert.equal(doc.querySelector('a[href="/other/"]').getAttribute('href'), '/other/');
 assert.equal(doc.querySelector('a[href="https://external.test/de/"]').href, 'https://external.test/de/');
 assert.equal(new URL(dom.window.location.href).searchParams.has('type'), false);
 dom.window.close();
});

for (const [reduced, behavior] of [[true, 'instant'], [false, 'smooth']]) {
 test(`native anchor navigation requests ${behavior} scrolling for reduced-motion=${reduced}`, () => {
  const dom = fixture();
  boot(dom);
  dom.window.matchMedia = () => ({matches: reduced});
  const moves = [];
  dom.window.scrollTo = options => moves.push(options);
  dom.window.history.replaceState(null, '', '#linker-library-panel-documents');
  dom.window.dispatchEvent(new dom.window.HashChangeEvent('hashchange'));
  assert.equal(moves.length, 1);
  assert.equal(moves[0].behavior, behavior);
  // This asserts the native scroll request only. Actual motion/position
  // under the site's CSS belongs to the real-layout browser cases.
  dom.window.close();
 });
}

test('a native documents anchor clicked before the script loads keeps its selected panel', async () => {
 const dom = fixture();
 const doc = dom.window.document;
 const changed = new Promise(resolve => dom.window.addEventListener('hashchange', resolve, {once: true}));
 doc.querySelector('#linker-library-tab-documents').click();
 await changed;
 assert.equal(dom.window.location.hash, '#linker-library-panel-documents');
 boot(dom);
 assert.equal(doc.querySelector('#linker-library-tab-documents').getAttribute('aria-selected'), 'true');
 assert.equal(doc.querySelector('[data-library-panel="documents"]').hidden, false);
 assert.equal(doc.querySelector('[data-library-panel="faq"]').hidden, true);
 assert.equal(dom.window.location.hash, '#linker-library-panel-documents');
 dom.window.close();
});

for (const [url, selected] of [
 ['?tab=faq#linker-library-docs-chint', 'documents'],
 ['?tab=documents#linker-library-answers-chint', 'faq'],
 ['?tab=documents#unrecognized-anchor', 'documents'],
 ['?tab=documents#outside-library', 'documents'],
 ['#%E0%A4%A', 'documents']
]) {
 test(`initial native anchor and query select ${selected}: ${url}`, () => {
  const dom = fixture();
  dom.reconfigure({url: 'https://de-linker.test/faq-download/' + url});
  const outside = dom.window.document.createElement('div');
  outside.id = 'outside-library';
  dom.window.document.body.appendChild(outside);
  const doc = boot(dom);
  assert.equal(doc.querySelector('#linker-library-tab-' + selected).getAttribute('aria-selected'), 'true');
  assert.equal(doc.querySelector('[data-library-panel="' + selected + '"]').hidden, false);
  assert.equal(doc.querySelector('[data-library-panel="' + (selected === 'faq' ? 'documents' : 'faq') + '"]').hidden, true);
  dom.window.close();
 });
}

test('native hash and back/forward reconcile panels without clearing the query or stealing focus', async () => {
 const dom = fixture();
 const doc = boot(dom);
 const input = doc.querySelector('.linker-library-q');
 input.focus();
 input.value = 'chint';
 input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
 const nativeHash = async hash => {
  const changed = new Promise(resolve => dom.window.addEventListener('hashchange', resolve, {once: true}));
  dom.window.location.hash = hash;
  await changed;
 };
 const travel = async direction => {
  const changed = new Promise(resolve => dom.window.addEventListener('popstate', resolve, {once: true}));
  dom.window.history[direction]();
  await changed;
 };
 await nativeHash('#linker-library-panel-documents');
 assert.equal(doc.querySelector('#linker-library-tab-documents').getAttribute('aria-selected'), 'true');
 assert.equal(doc.querySelectorAll('[data-library-results] .linker-library-doc').length, 20);
 await nativeHash('#linker-library-panel-faq');
 assert.equal(doc.querySelector('#linker-library-tab-faq').getAttribute('aria-selected'), 'true');
 await travel('back');
 assert.equal(doc.querySelector('#linker-library-tab-documents').getAttribute('aria-selected'), 'true');
 await travel('forward');
 assert.equal(doc.querySelector('#linker-library-tab-faq').getAttribute('aria-selected'), 'true');
 assert.equal(input.value, 'chint');
 assert.equal(doc.activeElement, input);
 dom.window.close();
});

test('the spy never measures a hidden panel target', () => {
 const dom = fixture();
 dom.window.document.querySelectorAll('[data-library-panel="faq"] [data-library-spy]').forEach(node => {
  node.getBoundingClientRect = () => { throw new Error('hidden document target must not win the FAQ spy'); };
 });
 assert.doesNotThrow(() => boot(dom));
 dom.window.close();
});

test('an explicit category anchor marks its destination before the scroll lock', () => {
 const dom = fixture();
 const doc = boot(dom);
 const old = doc.querySelector('[data-library-spy-link]');
 old.classList.add('is-active');
 old.setAttribute('aria-current', 'location');
 const destination = doc.querySelector('a[href="#linker-library-answers-chint"]');
 destination.click();
 assert.equal(destination.getAttribute('aria-current'), 'location');
 assert.equal(destination.classList.contains('is-active'), true);
 assert.equal(old.hasAttribute('aria-current'), false);
 assert.equal(old.classList.contains('is-active'), false);
 assert.equal(dom.window.location.hash, '#linker-library-answers-chint');
 dom.window.close();
});

test('search removes stale active markers while all source panels are hidden', () => {
 const dom = fixture();
 const doc = boot(dom);
 const link = doc.querySelector('[data-library-spy-link]');
 link.click();
 link.classList.add('is-active');
 link.setAttribute('aria-current', 'location');
 const input = doc.querySelector('.linker-library-q');
 input.value = 'chint';
 input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
 assert.equal(doc.querySelectorAll('[data-library-spy-link].is-active').length, 0);
 assert.equal(doc.querySelectorAll('[data-library-spy-link][aria-current]').length, 0);
 dom.window.close();
});

test('the search field and filters accompany the active document section', () => {
 const dom = fixture();
 const doc = boot(dom);
 assert.equal(doc.querySelector('#linker-faq-page').classList.contains('is-enhanced'), true);
 assert.equal(doc.querySelector('.linker-library-search').hidden, false);
 assert.equal(doc.querySelector('[data-library-filters]').hidden, false);
 assert.equal(doc.querySelector('[data-library-panel="faq"]').hidden, true);
 assert.equal(doc.querySelector('[data-library-panel="documents"]').hidden, false);
 assert.equal(doc.querySelector('[data-library-nav="faq"]').hidden, true);
 assert.equal(doc.querySelector('[data-library-nav="documents"]').hidden, false);
 assert.equal(doc.querySelector('#linker-library-docs-chint [data-library-card-count]').textContent, '25');
 assert.equal(doc.querySelector('#linker-library-result-count').textContent, '28 on file');
});

test('the documents tab is named in the URL and the panels follow it', () => {
 const dom = fixture();
 const doc = boot(dom);
 const tab = doc.querySelector('#linker-library-tab-documents');
 tab.dispatchEvent(new dom.window.MouseEvent('click', {bubbles: true, cancelable: true}));
 assert.equal(doc.querySelector('[data-library-panel="documents"]').hidden, false);
 assert.equal(doc.querySelector('[data-library-panel="faq"]').hidden, true);
 assert.equal(doc.querySelector('#linker-library-tab-documents').getAttribute('aria-selected'), 'true');
 assert.equal(doc.querySelector('#linker-library-tab-faq').getAttribute('aria-selected'), 'false');
 assert.match(dom.window.location.search, /tab=documents/);
 assert.equal(doc.querySelector('[data-library-nav="documents"]').hidden, false);
});

test('a card paginates its rows 20 at a time and the pager clamps', () => {
 const dom = fixture();
 const doc = boot(dom);
 const rows = [...doc.querySelectorAll('#linker-library-docs-chint [data-library-item]')];
 assert.equal(rows.filter((row) => !row.hidden).length, 20);
 const pager = doc.querySelector('#linker-library-docs-chint .linker-library-pager');
 assert.ok(pager, 'the card has a pager');
 const pages = [...pager.querySelectorAll('[data-library-page]')].map((button) => button.textContent);
 assert.deepEqual(pages, ['Previous', '1', '2', 'Next']);
 assert.equal(pager.querySelector('[data-library-page="prev"]').disabled, true);
 pager.querySelector('[data-library-page="2"]').dispatchEvent(new dom.window.MouseEvent('click', {bubbles: true, cancelable: true}));
 assert.equal(rows.filter((row) => !row.hidden).length, 5);
 assert.equal(doc.querySelector('#linker-library-docs-chint [data-library-card-count]').textContent, '25');
 assert.equal(doc.querySelector('#linker-library-docs-chint .linker-library-pager [aria-current="page"]').textContent, '2');
});

test('the type chips own aria-pressed, and the rows never get one', () => {
 const dom = fixture();
 const doc = boot(dom);
 const rows = [...doc.querySelectorAll('#linker-library-docs-chint [data-library-item]')];
 const chip = doc.querySelector('[data-library-filters] [data-library-type="datasheet"]');
 // The rows state their type in data-library-type — the same attribute the
 // chips use — so a whole-page selector would write aria-pressed onto every
 // one of them. Nothing but a chip may carry it.
 assert.equal(chip.getAttribute('aria-pressed'), 'false');
 chip.dispatchEvent(new dom.window.MouseEvent('click', {bubbles: true, cancelable: true}));
 assert.equal(chip.getAttribute('aria-pressed'), 'true');
 assert.equal(doc.querySelector('[data-library-type="all"]').getAttribute('aria-pressed'), 'false');
 assert.equal(rows.some((row) => row.hasAttribute('aria-pressed')), false, 'no row carries aria-pressed');
 assert.equal(doc.querySelectorAll('[data-library-type][aria-pressed]').length, 3, 'exactly the three chips');
});

test('a type chip filters the rows, the card count and the rail link together', () => {
 const dom = fixture();
 const doc = boot(dom);
 const chip = doc.querySelector('[data-library-type="datasheet"]');
 chip.dispatchEvent(new dom.window.MouseEvent('click', {bubbles: true, cancelable: true}));
 assert.equal(chip.getAttribute('aria-pressed'), 'true');
 const rows = [...doc.querySelectorAll('#linker-library-docs-chint [data-library-item]')];
 assert.equal(rows.filter((row) => !row.hidden).length, 13);
 assert.equal(doc.querySelector('#linker-library-docs-chint [data-library-card-count]').textContent, '13');
 assert.equal(doc.querySelector('[data-library-spy-link][href="#linker-library-docs-chint"] .linker-library-n').textContent, '13');
 const empty = doc.querySelector('#linker-library-docs-chint .linker-library-empty-soft');
 assert.ok(empty && empty.hidden, 'the soft empty stays hidden while rows match');
});

test('a pending SKU lookup never announces zero hits and Escape keeps the query without reopening suggestions', async () => {
 const dom = fixture();
 let finish;
 dom.window.fetch = () => new Promise(resolve => {finish=resolve;});
 const doc = boot(dom);
 doc.querySelector('#linker-library-tab-documents').click();
 const input = doc.querySelector('.linker-library-q');
 input.value = 'dlksajxyz';
 input.dispatchEvent(new dom.window.Event('input', {bubbles:true}));
 const count = doc.querySelector('#linker-library-result-count');
 assert.equal(count.getAttribute('aria-busy'), 'true');
 assert.equal(count.textContent, 'Searching the full library…');
 assert.notEqual(doc.querySelector('#linker-library-tab-documents .linker-library-n').textContent, '0');
 assert.equal(doc.querySelector('[data-library-results] .linker-library-empty'), null);
 assert.equal(doc.querySelector('[data-library-results] .linker-library-genie'), null);
 const escape=new dom.window.KeyboardEvent('keydown', {key: 'Escape', bubbles:true,cancelable:true});
 input.dispatchEvent(escape);
 assert.equal(escape.defaultPrevented,true);
 finish({ok:true,json:async()=>({skus:{'https://de-linker.test/a.pdf':['DLK-SAJ-XYZ']},extraFaqs:{}})});
 await new Promise(resolve=>setImmediate(resolve));
 assert.equal(input.value, 'dlksajxyz');
 assert.equal(doc.querySelector('#linker-library-suggest').hidden,true);
 assert.equal(count.getAttribute('aria-busy'), 'false');
 assert.equal(count.textContent,'25 results');
 assert.equal(doc.querySelectorAll('[data-library-results] li').length,20);
 dom.window.close();
});

test('a failed full search keeps the query and filters, then retries once without sending it to Genie', async () => {
 const dom = fixture();
 let calls = 0;
 dom.window.fetch = async () => ++calls === 1 ? {ok:false,status:503} :
  {ok:true,json:async()=>({skus:{'https://de-linker.test/a.pdf':['DLK-SAJ-XYZ']},extraFaqs:{}})};
 const doc = boot(dom);
 doc.querySelector('#linker-library-tab-documents').click();
 doc.querySelector('button[data-library-type="manual"]').click();
 const input = doc.querySelector('.linker-library-q');
 input.value = 'dlksajxyz';
 input.dispatchEvent(new dom.window.Event('input', {bubbles:true}));
 await new Promise(resolve=>setImmediate(resolve));
 const results = doc.querySelector('[data-library-results]');
 assert.match(results.textContent,/Full search unavailable/);
 assert.equal(results.querySelector('.linker-library-empty'),null);
 assert.equal(results.querySelector('[data-linker-genie-open]'),null);
 const retry = results.querySelector('[data-library-retry]');
 assert.equal(retry.textContent,'Try again');
 retry.click();
 await new Promise(resolve=>setImmediate(resolve));
 assert.equal(calls,2);
 assert.equal(input.value,'dlksajxyz');
 assert.equal(results.querySelectorAll('.linker-library-hit').length,12);
 assert.equal(doc.querySelector('#linker-library-result-count').textContent,'12 results');
 dom.window.close();
});

test('the first search loads the shared SKU index once and combines brand, type and model', async () => {
 const dom = fixture();
 let calls = 0;
 dom.window.fetch = async url => {
  calls++;
  assert.match(url, /library-index/);
  return {ok: true, json: async () => ({skus: {'https://de-linker.test/a.pdf': ['DLK-SAJ-XYZ', 'Secondary model']}, extraFaqs: {}})};
 };
 const doc = boot(dom);
 assert.equal(calls, 0);
 const input = doc.querySelector('.linker-library-q');
 input.focus();
 input.value = 'dlksajxyz';
 input.dispatchEvent(new dom.window.Event('input', {bubbles:true}));
 await new Promise(resolve => setTimeout(resolve, 0));
 doc.querySelector('[data-library-brand="chint"]').click();
 doc.querySelector('[data-library-type="manual"]').click();
 assert.equal(calls, 1);
 assert.equal(new URL(dom.window.location.href).searchParams.get('brand'),'chint');
 assert.equal(doc.querySelectorAll('[data-library-results] li').length,12);
 assert.ok([...doc.querySelectorAll('[data-library-results] li')].every(row=>row.dataset.t==='manual' && row.querySelector('a').href.endsWith('.pdf')));
 dom.window.close();
});

test('a failed FAQ page request offers a retry on the current card, preserving page one',async()=>{
 const dom=fixture();
 const card=dom.window.document.querySelector('#linker-library-answers-chint');
 card.dataset.libraryTotal='2';
 let calls=0;
 dom.window.fetch=async()=>++calls===1?{ok:false,status:503}:{ok:true,json:async()=>({skus:{},extraFaqs:{'linker-library-answers-chint':[{product:'Chint',question:'Second?',answer:'Second answer',url:'/product/chint/'}]}})};
 boot(dom);
 card.querySelector('[data-library-page="next"]').click();
 await new Promise(resolve=>setImmediate(resolve));
 assert.equal(card.querySelector('details:not([hidden]) .linker-library-qa-q').textContent,'Is the Chint module stackable?');
 const retry=card.querySelector('[data-library-retry]');
 assert.ok(retry);
 retry.click();
 await new Promise(resolve=>setImmediate(resolve));
 assert.equal(calls,2);
 assert.equal(card.querySelector('details:not([hidden]) .linker-library-qa-q').textContent,'Second?');
 dom.window.close();
});

test('a stalled response body cannot leave the full library busy indefinitely',async(t)=>{
 t.mock.timers.enable({apis:['setTimeout']});
 const dom=fixture();
 t.after(()=>dom.window.close());
 let controllerSignal;
 dom.window.fetch=async (_url,{signal})=>{
  controllerSignal=signal;
  return {ok:true,json:()=>new Promise((_resolve,reject)=>signal?.addEventListener('abort',()=>reject(new Error('timed out'))))};
 };
 const doc=boot(dom);
 const input=doc.querySelector('.linker-library-q');
 input.value='DLK-TEST';
 input.dispatchEvent(new dom.window.Event('input',{bubbles:true}));
 await new Promise(resolve=>setImmediate(resolve));
 assert.equal(doc.querySelector('#linker-library-result-count').getAttribute('aria-busy'),'true');
 t.mock.timers.tick(20000);
 await new Promise(resolve=>setImmediate(resolve));
 assert.equal(doc.querySelector('#linker-library-result-count').getAttribute('aria-busy'),'false');
 assert.equal(controllerSignal.aborted,true);
 assert.ok(doc.querySelector('[data-library-retry]'));
 assert.equal(input.value,'DLK-TEST');
});

test('a model with documents but no FAQ stays searchable without opening Genie',async()=>{
 const dom=fixture();
 const doc=boot(dom);
 doc.querySelector('#linker-library-tab-faq').click();
 const input=doc.querySelector('.linker-library-q');
 let handedOff=false;
 dom.window.addEventListener('linker-genie-ask',()=>{handedOff=true;});
 input.value='dtsu666';
 input.dispatchEvent(new dom.window.Event('input',{bubbles:true}));
 await new Promise(resolve=>setImmediate(resolve));
 const empty=doc.querySelector('[data-library-results] .linker-library-empty');
 assert.doesNotMatch(empty.textContent,/Nothing on file/);
 assert.match(empty.textContent,/Documents.*25/);
 input.dispatchEvent(new dom.window.KeyboardEvent('keydown',{key:'Enter',bubbles:true,cancelable:true}));
 await new Promise(resolve=>setImmediate(resolve));
 assert.equal(handedOff,false);
 assert.equal(doc.querySelectorAll('[data-library-results] .linker-library-hit').length,20);
 assert.equal(input.value,'dtsu666');
 dom.window.close();
});

test('the first FAQ pager click loads the remaining cited answers and opens page two', async () => {
 const dom = fixture();
 let calls = 0;
 const card = dom.window.document.querySelector('#linker-library-answers-chint');
 card.dataset.libraryTotal = '2';
 dom.window.fetch = async () => {
  calls++;
  return {ok:true, json:async()=>({skus:{},extraFaqs:{'linker-library-answers-chint':[{product:'Chint',question:'Second?',answer:'Second answer',url:'/product/chint/',source:'Manual',source_url:'/manual.pdf'}]}})};
 };
 const doc = boot(dom);
 assert.equal(calls,0);
 card.querySelector('[data-library-page="next"]').click();
 await new Promise(resolve=>setTimeout(resolve,0));
 assert.equal(calls,1);
 assert.equal(card.querySelector('details:not([hidden]) .linker-library-qa-q').textContent,'Second?');
 assert.equal(card.querySelector('details:not([hidden]) .linker-library-qa-source a:last-child').getAttribute('href'),'/manual.pdf');
 dom.window.close();
});

test('keyboard suggestion selection transfers focus to the actual answer', async () => {
 const dom = fixture();
 const doc = boot(dom);
 const input = doc.querySelector('.linker-library-q');
 input.focus();
 input.value = 'stackable';
 input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
 input.dispatchEvent(new dom.window.KeyboardEvent('keydown', {key: 'ArrowDown', bubbles: true, cancelable: true}));
 input.dispatchEvent(new dom.window.KeyboardEvent('keydown', {key: 'Enter', bubbles: true, cancelable: true}));
 await new Promise(resolve => dom.window.requestAnimationFrame(resolve));
 const summary = doc.querySelector('#linker-library-answers-chint summary');
 assert.equal(summary.parentElement.open, true);
 assert.equal(doc.activeElement, summary);
 dom.window.close();
});

test('paging returns focus to the first visible result instead of a detached control', () => {
 const dom = fixture();
 const doc = boot(dom);
 doc.querySelector('#linker-library-tab-documents').click();
 const next = doc.querySelector('#linker-library-docs-chint [data-library-page="next"]');
 next.focus();
 next.click();
 const result = doc.querySelector('#linker-library-docs-chint [data-library-item]:not([hidden]) .linker-library-dl');
 assert.equal(doc.activeElement, result);
 dom.window.close();
});

test('the rail keeps the explicit zone identities printed by the fragments', () => {
 const dom = fixture();
 const doc = boot(dom);
 // Actual visible-brand selection is a browser assertion. These source
 // elements keep their explicit zone metadata; no geometry is fabricated.
 const links = [...doc.querySelectorAll('.linker-library-rail [data-library-spy-link]')];
 const zone = doc.querySelector('#linker-library-zone-documents');
 assert.equal(zone.getAttribute('data-library-zone'), 'linker-library-zone-documents');
 assert.equal(doc.querySelector('#linker-library-docs-chint').getAttribute('data-library-zone'), 'linker-library-zone-documents');
 assert.equal(doc.querySelector('#linker-library-trade-0').getAttribute('data-library-zone'), 'linker-library-zone-trade');
 assert.ok(links.length > 0);
 doc.querySelector('#linker-faq-page').dispatchEvent(new dom.window.Event('scroll'));
});

test('the search lists the active tab\'s hits, marked and paginated, and splits the counts', async () => {
 const dom = fixture();
 const doc = boot(dom);
 doc.querySelector('#linker-library-tab-faq').click();
 const input = doc.querySelector('.linker-library-q');
 input.value = 'dtsu666';
 input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
 await new Promise(resolve => setImmediate(resolve));
 // The FAQ tab holds no match at all: its list is the empty state, and its
 // count says 0 while the documents tab keeps the 25 hits.
 assert.equal(doc.querySelectorAll('[data-library-results] .linker-library-doc').length, 0);
 assert.ok(doc.querySelector('[data-library-results] .linker-library-empty'));
 assert.equal(doc.querySelector('#linker-library-tab-faq .linker-library-n').textContent, '0');
 assert.equal(doc.querySelector('#linker-library-tab-documents .linker-library-n').textContent, '25');
 assert.equal(doc.querySelector('#linker-library-result-count').textContent, '25 results');

 doc.querySelector('#linker-library-tab-documents').dispatchEvent(new dom.window.MouseEvent('click', {bubbles: true, cancelable: true}));
 const host = doc.querySelector('[data-library-results]');
 assert.equal(host.hidden, false);
 assert.equal(doc.querySelector('[data-library-panel="faq"]').hidden, true);
 assert.equal(doc.querySelector('#linker-faq-page').classList.contains('is-searching'), true);
 assert.equal(host.querySelectorAll('.linker-library-hit').length, 20, '20 rows a page');
 assert.equal(host.querySelectorAll('.linker-library-hit-eye').length, 20);
 assert.equal(host.querySelector('.linker-library-hit .linker-library-hit-eye').textContent, 'Chint · Document');
 assert.ok(host.querySelector('mark').textContent.toLowerCase() === 'dtsu666');
 assert.equal(doc.querySelector('#linker-library-tab-documents .linker-library-n').textContent, '25');
 // The second page is the remaining five.
 assert.ok(host.querySelector('.linker-library-pager'), 'the results paginate');
 host.querySelector('[data-library-page="next"]').dispatchEvent(new dom.window.MouseEvent('click', {bubbles: true, cancelable: true}));
 assert.equal(doc.querySelectorAll('[data-library-results] .linker-library-hit').length, 5);
});

test('a selected document type stays visible and filters search, counts and suggestions', async () => {
 const dom = fixture();
 const doc = boot(dom);
 const filters = doc.querySelector('[data-library-filters]');
 const originalParent = filters.parentElement;
 const input = doc.querySelector('.linker-library-q');
 doc.querySelector('#linker-library-tab-documents').click();
 filters.querySelector('[data-library-type="manual"]').click();
 input.value = 'chint';
 input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
 await new Promise(resolve => setImmediate(resolve));

 assert.equal(filters.closest('[hidden]'), null, 'type remains available while searching');
 assert.equal(doc.querySelectorAll('[data-library-results] [data-library-type="manual"]').length, 12);
 assert.equal(doc.querySelectorAll('[data-library-results] [data-library-type="datasheet"]').length, 0);
 assert.equal(doc.querySelector('#linker-library-tab-faq .linker-library-n').textContent, '1');
 assert.equal(doc.querySelector('#linker-library-tab-documents .linker-library-n').textContent, '12');
 assert.equal(doc.querySelector('#linker-library-result-count').textContent, '13 results');
 assert.equal(filters.querySelector('[data-library-type="manual"] .linker-library-n').textContent, '12');
 assert.equal(filters.querySelector('[data-library-type="all"] .linker-library-n').textContent, '25');
 const suggestedDocuments = () => [...doc.querySelectorAll('#linker-library-suggest [data-library-suggest]')]
  .filter((option) => option.querySelector('.linker-library-sug-meta').textContent.includes('Document'))
  .map((option) => Number(option.querySelector('.linker-library-sug-text').textContent.match(/\d+$/)[0]));
 assert.equal(suggestedDocuments().length, 6);
 assert.ok(suggestedDocuments().every((number) => number % 2 === 0), 'manual suggestions only');

 filters.querySelector('[data-library-type="datasheet"]').click();
 assert.equal(doc.querySelectorAll('[data-library-results] [data-library-type="datasheet"]').length, 13);
 assert.equal(doc.querySelectorAll('[data-library-results] [data-library-type="manual"]').length, 0);
 assert.equal(doc.querySelector('#linker-library-result-count').textContent, '14 results');
 assert.equal(new URL(dom.window.location.href).searchParams.get('type'), 'datasheet');
 assert.equal(suggestedDocuments().length, 6);
 assert.ok(suggestedDocuments().every((number) => number % 2 === 1), 'suggestions follow the new type');

 doc.querySelector('#linker-library-tab-faq').click();
 assert.ok(filters.closest('[hidden]'), 'document filters do not appear in FAQ results');
 assert.equal(doc.querySelectorAll('[data-library-results] .linker-library-qa').length, 1);
 doc.querySelector('#linker-library-tab-documents').click();
 assert.equal(filters.closest('[hidden]'), null);
 doc.querySelector('[data-library-clear]').click();
 assert.equal(filters.parentElement, originalParent, 'clear restores the original panel');
 assert.equal(filters.querySelector('[data-library-type="datasheet"]').getAttribute('aria-pressed'), 'true');
 assert.equal(filters.querySelector('[data-library-type="all"] .linker-library-n').textContent, '25');
 dom.window.close();
});

test('keyboard type changes reset suggestion selection before Enter can activate a current result', () => {
 const dom = fixture();
 const doc = boot(dom);
 const opened = [];
 dom.window.open = (url) => { opened.push(url); return null; };
 doc.querySelector('#linker-library-tab-documents').click();
 const input = doc.querySelector('.linker-library-q');
 input.value = 'document 1';
 input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
 const options = () => doc.querySelectorAll('#linker-library-suggest [data-library-suggest]');
 const key = (value) => {
  const event = new dom.window.KeyboardEvent('keydown', {key: value, bubbles: true, cancelable: true});
  input.dispatchEvent(event);
  return event;
 };
 assert.equal(options().length, 6);
 for (let i = 0; i < 6; i++) key('ArrowDown');
 assert.equal(input.getAttribute('aria-activedescendant'), 'linker-library-sug-5');
 const manual = doc.querySelector('[data-library-filters] button[data-library-type="manual"]');
 manual.focus();
 manual.click();
 assert.equal(options().length, 5, 'keyboard activation narrows the live suggestions');
 assert.equal(doc.querySelectorAll('#linker-library-suggest [aria-selected="true"]').length, 0);
 assert.equal(input.hasAttribute('aria-activedescendant'), false);
 input.focus();
 assert.equal(key('Enter').defaultPrevented, false, 'no stale selection swallows Enter');
 assert.deepEqual(opened, []);
 key('ArrowDown');
 assert.equal(input.getAttribute('aria-activedescendant'), 'linker-library-sug-0');
 assert.equal(key('Enter').defaultPrevented, true);
 assert.deepEqual(opened, ['https://de-linker.test/a.pdf']);
 dom.window.close();
});

test('a type-filtered empty search can recover by changing the type', async () => {
 const dom = fixture();
 const doc = boot(dom);
 doc.querySelector('#linker-library-tab-documents').click();
 const filters = doc.querySelector('[data-library-filters]');
 filters.querySelector('[data-library-type="manual"]').click();
 const input = doc.querySelector('.linker-library-q');
 input.value = 'datasheet';
 input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
 await new Promise(resolve => setImmediate(resolve));
 assert.ok(doc.querySelector('[data-library-results] .linker-library-empty'));
 assert.equal(doc.querySelector('#linker-library-tab-documents .linker-library-n').textContent, '0');
 assert.equal(filters.querySelector('[data-library-type="manual"] .linker-library-n').textContent, '0');
 assert.equal(filters.querySelector('[data-library-type="all"] .linker-library-n').textContent, '13');
 filters.querySelector('[data-library-type="all"]').click();
 assert.equal(doc.querySelectorAll('[data-library-results] [data-library-type="datasheet"]').length, 13);
 assert.equal(doc.querySelector('#linker-library-tab-documents .linker-library-n').textContent, '13');
 dom.window.close();
});

test('a question searched in the answer shows where it matched', () => {
 const dom = fixture();
 const doc = boot(dom);
 doc.querySelector('#linker-library-tab-faq').click();
 const input = doc.querySelector('.linker-library-q');
 input.value = 'modules';
 input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
 const hit = doc.querySelector('[data-library-results] .linker-library-qa');
 assert.ok(hit, 'the answer row matched');
 const where = hit.querySelector('.linker-library-qa-where');
 assert.equal(where.hidden, false);
 assert.equal(where.textContent, 'In the answer');
});

test('a tab switch re-halves the search results, not just the counts', async () => {
 const dom = fixture();
 const doc = boot(dom);
 doc.querySelector('#linker-library-tab-faq').click();
 const input = doc.querySelector('.linker-library-q');
 const docs = () => [...doc.querySelectorAll('[data-library-results] .linker-library-doc')];
 const questions = () => [...doc.querySelectorAll('[data-library-results] .linker-library-qa')];
 const tabTo = (id) => doc.querySelector('#linker-library-tab-' + id).dispatchEvent(new dom.window.MouseEvent('click', {bubbles: true, cancelable: true}));

 // A documents-only query.
 input.value = 'dtsu666';
 input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
 await new Promise(resolve => setImmediate(resolve));
 assert.equal(docs().length, 0, 'the FAQ tab lists no document');
 tabTo('documents');
 assert.ok(docs().length > 0, 'the documents tab lists them');
 assert.equal(docs().length, 20, 'the first page of them');
 assert.equal(doc.querySelector('#linker-library-tab-documents .linker-library-n').textContent, '25', 'the tab counts the whole half');
 tabTo('faq');
 assert.equal(docs().length, 0, 'and the FAQ tab hides them again');

 // A query both halves match.
 input.value = 'chint';
 input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
 tabTo('faq');
 const questionHits = questions().length;
 assert.equal(questionHits, 1, 'the FAQ half holds the one answer');
 assert.equal(docs().length, 0);
 tabTo('documents');
 assert.equal(questions().length, 0, 'the documents tab lists no question');
 assert.equal(docs().length, 20, 'the documents page is still the first one');
 assert.equal(doc.querySelector('#linker-library-tab-faq .linker-library-n').textContent, '1');
 assert.equal(doc.querySelector('#linker-library-tab-documents .linker-library-n').textContent, '25');
});

test('an empty result offers Genie, and clearing restores the tabs', async () => {
 const dom = fixture();
 const doc = boot(dom);
 const input = doc.querySelector('.linker-library-q');
 input.value = 'zzzz';
 input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
 await new Promise(resolve => setImmediate(resolve));
 const empty = doc.querySelector('[data-library-results] .linker-library-empty');
 assert.ok(empty);
 const ask = empty.querySelector('.linker-library-genie');
 assert.equal(ask.textContent, 'Ask Genie');
 assert.equal(ask.getAttribute('data-ask-message'), 'zzzz');
 assert.ok(ask.matches('a[data-linker-genie-open][data-page-type=faq]'));
 assert.equal(new URL(ask.href).pathname, '/genie/');
 doc.querySelector('[data-library-clear]').dispatchEvent(new dom.window.MouseEvent('click', {bubbles: true, cancelable: true}));
 assert.equal(doc.querySelector('[data-library-results]').hidden, true);
 assert.equal(doc.querySelector('[data-library-panel="faq"]').hidden, true);
 assert.equal(doc.querySelector('#linker-library-result-count').textContent, '28 on file');
 assert.equal(doc.querySelector('#linker-library-tab-documents .linker-library-n').textContent, '25');
});

test('Genie receives the selected brand and document filter with exact search punctuation', async () => {
 const dom = fixture();
 const doc = boot(dom);
 doc.querySelector('#linker-library-tab-documents').click();
 doc.querySelector('button[data-library-brand="chint"]').click();
 doc.querySelector('button[data-library-type="manual"]').click();
 const input = doc.querySelector('.linker-library-q');
 const query = 'Where is "A+B & C" #7?';
 input.value = query;
 input.dispatchEvent(new dom.window.Event('input', {bubbles:true}));
 await new Promise(resolve => setImmediate(resolve));
 let detail;
 dom.window.addEventListener('linker-genie-ask', e => { detail=e.detail; });
 input.dispatchEvent(new dom.window.KeyboardEvent('keydown',{key:'Enter',bubbles:true,cancelable:true}));
 const ask = doc.querySelector('.linker-library-genie');
 assert.equal(detail.message,query+'\nChint · Manual');
 assert.equal(ask.dataset.askMessage,detail.message);
 assert.equal(new URL(ask.href).searchParams.get('q'),detail.message);
 dom.window.close();
});

test('Genie recognizes installer questions in both languages and leaves models searchable', () => {
 for (const question of ['How are quotations processed?', 'Gibt es ein Datenblatt', 'Können Sie helfen?']) {
  assert.equal(library.isQuestion(question), true);
 }
 for (const model of ['H2-10K-T3', 'chint', 'SAJ CB2-100.3-HV5']) {
  assert.equal(library.isQuestion(model), false);
 }
});

test('a matching question offers Genie alongside the result and Enter hands over the original text', async () => {
 const dom = fixture();
 const doc = boot(dom);
 doc.querySelector('#linker-library-tab-faq').click();
 const input = doc.querySelector('.linker-library-q');
 const received = [];
 dom.window.addEventListener('linker-genie-ask', (event) => received.push(event.detail));
 for (const query of ['How are quotations processed?', 'VDE-4110-Prüfbericht-XYZ', 'chint']) {
  input.value = query;
  input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
  if (query.startsWith('How')) {
   assert.ok(doc.querySelector('[data-library-results] .linker-library-hit'));
   assert.equal(doc.querySelector('.linker-library-ask-bar .linker-library-genie').dataset.askMessage, query);
  }
  input.dispatchEvent(new dom.window.KeyboardEvent('keydown', {key: 'Enter', bubbles: true, cancelable: true}));
  await new Promise(resolve=>setTimeout(resolve,0));
 }
 assert.deepEqual(received.map(({message}) => message), ['How are quotations processed?', 'VDE-4110-Prüfbericht-XYZ']);
 assert.ok(received.every(({opener}) => opener === input));
});

test('the suggestions list questions and documents, and a click outside closes them', () => {
 const dom = fixture();
 const doc = boot(dom);
 const input = doc.querySelector('.linker-library-q');
 input.value = 'chint';
 input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
 const box = doc.querySelector('#linker-library-suggest');
 assert.equal(box.hidden, false);
 assert.equal(input.getAttribute('aria-expanded'), 'true');
 const labels = [...box.querySelectorAll('.linker-library-sug-label')].map((node) => node.textContent);
 assert.deepEqual(labels, ['Questions', 'Documents']);
 assert.ok(box.querySelectorAll('[data-library-suggest]').length <= 12);
 doc.body.dispatchEvent(new dom.window.Event('pointerdown', {bubbles: true}));
 assert.equal(box.hidden, true);
 assert.equal(input.getAttribute('aria-expanded'), 'false');
 // The render path does not reopen what the reader closed.
 input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
 assert.equal(box.hidden, false);
 dom.window.document.querySelector('.linker-library-clear').dispatchEvent(new dom.window.MouseEvent('click', {bubbles: true, cancelable: true}));
 assert.equal(box.hidden, true);
});

test('arrow keys walk the suggestions and Enter opens a question in its card', () => {
 const dom = fixture();
 const doc = boot(dom);
 const input = doc.querySelector('.linker-library-q');
 input.value = 'minimum';
 input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
 input.dispatchEvent(new dom.window.KeyboardEvent('keydown', {key: 'ArrowDown', bubbles: true, cancelable: true}));
 assert.equal(doc.querySelector('#linker-library-suggest [data-library-suggest="0"]').classList.contains('is-active'), true);
 assert.equal(input.getAttribute('aria-activedescendant'), 'linker-library-sug-0');
 input.dispatchEvent(new dom.window.KeyboardEvent('keydown', {key: 'Enter', bubbles: true, cancelable: true}));
 assert.equal(doc.querySelector('#linker-library-suggest').hidden, true);
 assert.equal(input.value, '');
 assert.equal(doc.querySelector('[data-library-panel="faq"]').hidden, false);
 const question = doc.querySelector('#linker-library-trade-0 .linker-library-qa');
 assert.equal(question.open, true, 'the question the suggestion named is open');
});

test('a document suggestion opens the file, not the page', () => {
 const dom = fixture();
 const doc = boot(dom);
 const opened = [];
 dom.window.open = (url) => { opened.push(url); return null; };
 const input = doc.querySelector('.linker-library-q');
 input.value = 'document 1';
 input.dispatchEvent(new dom.window.Event('input', {bubbles: true}));
 const triggers = [...doc.querySelectorAll('#linker-library-suggest [data-library-suggest]')];
 const match = triggers.find((node) => node.querySelector('.linker-library-sug-meta').textContent.indexOf('Document') !== -1);
 assert.ok(match, 'the dropdown lists documents');
 match.dispatchEvent(new dom.window.MouseEvent('click', {bubbles: true, cancelable: true}));
 assert.deepEqual(opened, ['https://de-linker.test/a.pdf']);
});

test('a question the reader opened keeps its state, and a zone link scrolls to its zone', () => {
 const dom = fixture();
 const doc = boot(dom);
 const details = doc.querySelectorAll('#linker-library-trade-0 .linker-library-qa')[1];
 details.open = true;
 details.dispatchEvent(new dom.window.Event('toggle', {bubbles: false}));
 assert.equal(details.open, true);
 const link = doc.querySelector('a[href="#linker-library-zone-trade"]');
 link.dispatchEvent(new dom.window.MouseEvent('click', {bubbles: true, cancelable: true}));
 assert.equal(dom.window.location.hash, '#linker-library-zone-trade');
});

test('the enhancement never writes customer-visible words of its own', () => {
 const words = ['Nothing on file', 'No documents of this type', 'Ask Genie', 'Previous', 'Next', 'In the answer'];
 words.forEach((word) => assert.equal(source.includes(word), false, `the script must not carry "${word}"`));
});
