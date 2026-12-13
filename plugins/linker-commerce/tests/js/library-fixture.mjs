import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const scripts = ['index', 'reader', 'results', 'ui'].map(part =>
 readFileSync(new URL(`../../assets/library-${part}.js`, import.meta.url), 'utf8')
);
const source = scripts.join('\n');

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

function boot(dom, parts = scripts) {
 // jsdom has no layout or scroll implementation; real reader geometry is
 // asserted by library-visual-details.spec.ts, never by synthetic boxes here.
 dom.window.scrollTo = () => {};
 dom.window.fetch ??= async () => ({ok: true, json: async () => ({skus: {}, extraFaqs: {}})});
 for (const script of parts) dom.window.eval(script);
 return dom.window.document;
}

export {scripts, source, fixture, boot};
