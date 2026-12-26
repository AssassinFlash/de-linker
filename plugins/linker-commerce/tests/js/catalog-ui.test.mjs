import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {createRequire} from 'node:module';
import {test} from 'node:test';
const require=createRequire(import.meta.url);
const {JSDOM}=require('../../../linker-tools/node_modules/jsdom');
function fixture(media){
 const dom=new JSDOM(`<button type="button" id="product-filter-open" aria-controls="sidebar-filters" aria-expanded="false">Filters</button>
 <aside class="sidebar-filters" id="sidebar-filters"><button type="button" id="product-filter-close">×</button><a href="#f">facet</a><button type="button" id="product-filter-apply">Show products</button></aside>`,{url:'https://linker.test/products/',runScripts:'outside-only'});
 const {window}=dom;
 if(media)window.matchMedia=query=>{assert.equal(query,'(max-width: 860px)');return media;};
 window.eval(readFileSync(new URL('../../assets/catalog-ui.js',import.meta.url),'utf8'));
 return window;
}
test('the Filters button opens the drawer panel over the page',()=>{
 const win=fixture();
 win.document.getElementById('product-filter-open').click();
 assert.equal(win.document.getElementById('sidebar-filters').classList.contains('is-mobile-open'),true);
 assert.equal(win.document.body.classList.contains('product-filter-open'),true);
 assert.equal(win.document.getElementById('product-filter-open').getAttribute('aria-expanded'),'true');
});
test('close, apply and Escape hide the drawer again',()=>{
 const win=fixture(); const open=win.document.getElementById('product-filter-open');
 open.click();
 win.document.getElementById('product-filter-close').click();
 assert.equal(win.document.getElementById('sidebar-filters').classList.contains('is-mobile-open'),false);
 assert.equal(win.document.getElementById('product-filter-open').getAttribute('aria-expanded'),'false');
 open.click();
 win.document.getElementById('product-filter-apply').click();
 assert.equal(win.document.body.classList.contains('product-filter-open'),false);
 open.click();
 win.document.dispatchEvent(new win.KeyboardEvent('keydown',{key:'Escape',bubbles:true}));
 assert.equal(win.document.getElementById('sidebar-filters').classList.contains('is-mobile-open'),false);
});

test('changing layout clears the mobile lock and preserves the active facet',()=>{
 const media={matches:true,addEventListener(type,listener){assert.equal(type,'change');this.listener=listener;}};
 const win=fixture(media), doc=win.document;
 const button=doc.getElementById('product-filter-open');
 const panel=doc.getElementById('sidebar-filters');
 const facet=panel.querySelector('a');
 const resize=matches=>{media.matches=matches;media.listener?.(media);};
 button.click();
 facet.focus();
 resize(false);
 assert.equal(doc.body.classList.contains('product-filter-open'),false);
 assert.equal(panel.classList.contains('is-mobile-open'),false);
 assert.equal(button.getAttribute('aria-expanded'),'false');
 assert.equal(doc.activeElement,facet);
 resize(true);
 assert.equal(doc.activeElement,button);
 assert.equal(panel.classList.contains('is-mobile-open'),false);
 button.click();
 assert.equal(doc.activeElement.id,'product-filter-close');
 resize(false);
 assert.equal(doc.activeElement,facet);
 button.click();
 assert.equal(button.getAttribute('aria-expanded'),'false');
 win.close();
});

test('the first tap on Filters works while the catalog page is still arriving', () => {
 const dom = new JSDOM('', { runScripts: 'outside-only' });
 const {window} = dom;
 const {document} = window;
 window.eval(readFileSync(new URL('../../assets/catalog-ui.js', import.meta.url), 'utf8'));
 document.body.innerHTML = '<button id="product-filter-open" aria-expanded="false"><span>Filters</span></button>';
 const label = document.querySelector('#product-filter-open span');
 label.click();
 assert.equal(document.body.classList.contains('product-filter-open'), false);
 document.body.insertAdjacentHTML('beforeend', '<aside id="sidebar-filters"></aside>');
 label.click();
 assert.equal(document.getElementById('product-filter-open').getAttribute('aria-expanded'), 'false');
 document.querySelector('aside').innerHTML = '<button id="product-filter-close">Close</button><button id="product-filter-apply">Show products</button>';
 label.click();
 assert.equal(document.getElementById('product-filter-open').getAttribute('aria-expanded'), 'true');
 assert.equal(document.getElementById('sidebar-filters').classList.contains('is-mobile-open'), true);
 assert.equal(document.activeElement.id, 'product-filter-close');
 document.dispatchEvent(new window.KeyboardEvent('keydown', {key: 'Escape'}));
 assert.equal(document.activeElement.id, 'product-filter-open');
 dom.window.close();
});

test('typing a model replaces the catalogue with the matching archive, including its empty state', async () => {
 const dom = new JSDOM('<form class="wb-search" action="/de/produkte/"><input id="search-box" name="q"><input type="hidden" name="brand" value="goodwe"><span role="status"></span></form><aside id="sidebar-filters">Old facets</aside><div data-catalog-listing>Old cards</div>', {url:'https://linker.test/de/produkte/', runScripts:'outside-only'});
 const {window}=dom;
 let requested;
 window.fetch=async (url, options)=>{
  requested=new URL(url);
  assert.equal(options.credentials,'same-origin');
  return {ok:true,text:async()=>'<aside id="sidebar-filters">0</aside><div data-catalog-listing><p role="status">Keine Produkte gefunden</p><a href="/de/produkte/">Alle Produkte</a></div>'};
 };
 window.eval(readFileSync(new URL('../../assets/catalog-ui.js',import.meta.url),'utf8'));
 const input=window.document.querySelector('input');
 input.value='ZZ9117';
 input.dispatchEvent(new window.Event('input',{bubbles:true}));
 await new Promise(resolve=>setTimeout(resolve,400));
 assert.equal(requested?.searchParams.get('q'),'ZZ9117');
 assert.equal(window.location.href,requested.href);
 assert.equal(requested.searchParams.get('brand'),'goodwe');
 assert.equal(window.document.querySelector('[data-catalog-listing] a').pathname,'/de/produkte/');
 assert.equal(window.document.querySelector('[data-catalog-listing]').textContent.includes('Old cards'),false);
 assert.equal(window.document.querySelector('#sidebar-filters').textContent,'0');
 dom.window.close();
});

test('a pending catalogue search keeps an open filter drawer focused and usable', async () => {
 const window=fixture();
 const doc=window.document;
 doc.body.insertAdjacentHTML('beforeend','<form action="https://linker.test/products/"><input id="search-box" name="q"></form><div data-catalog-listing></div>');
 let resolveResponse, requestStarted;
 const started=new Promise(resolve=>{ requestStarted=resolve; });
 window.fetch=()=>new Promise(resolve=>{ resolveResponse=resolve; requestStarted(); });
 const input=doc.querySelector('#search-box');
 input.value='SAJ';
 input.dispatchEvent(new window.Event('input',{bubbles:true}));
 await started;
 doc.querySelector('#product-filter-open').click();
 const html='<aside id="sidebar-filters"><button id="product-filter-close">Close</button><button id="product-filter-apply">Show products</button></aside><div data-catalog-listing>SAJ</div>';
 resolveResponse({ok:true,text:async()=>html});
 await new Promise(resolve=>setTimeout(resolve,0));
 assert.equal(doc.querySelector('[data-catalog-listing]').textContent,'SAJ');
 assert.equal(doc.querySelector('#sidebar-filters').classList.contains('is-mobile-open'),true);
 assert.equal(doc.activeElement.id,'product-filter-close');
 doc.querySelector('#product-filter-apply').click();
 assert.equal(doc.body.classList.contains('product-filter-open'),false);
 assert.equal(doc.activeElement.id,'product-filter-open');
 window.close();
});

test('a delayed catalogue response keeps edited numeric fields, focus and the current search in the range form', async () => {
 const win=fixture(), doc=win.document;
 const fields='<form class="frange"><input type="number" name="kw_min" value="2"><input type="number" name="kw_max"><input name="q" type="hidden"></form>';
 doc.querySelector('#sidebar-filters').insertAdjacentHTML('beforeend',fields);
 doc.body.insertAdjacentHTML('beforeend','<form class="wb-search" action="https://linker.test/products/"><input name="q" id="search-box"></form><div data-catalog-listing>Old result</div>');
 const request=Promise.withResolvers(), response=Promise.withResolvers();
 win.fetch=()=>{request.resolve();return response.promise};
 const search=doc.querySelector('#search-box');search.value='SAJ';search.dispatchEvent(new win.Event('input',{bubbles:true}));
 await request.promise;
 const min=doc.querySelector('[name=kw_min]'),max=doc.querySelector('[name=kw_max]');
 min.focus();min.value='6';max.focus();max.value='12';
 response.resolve({ok:true,text:async()=>'<aside id="sidebar-filters"><button id="product-filter-close">Close</button>'+fields.replace('type="hidden"','type="hidden" value="SAJ"')+'</aside><div data-catalog-listing>New</div>'});
 await new Promise(resolve=>setTimeout(resolve,0));
 assert.equal(doc.querySelector('[data-catalog-listing]').textContent,'New');
 assert.equal(doc.querySelector('[name=kw_min]').value,'6');
 assert.equal(doc.querySelector('[name=kw_max]').value,'12');
 assert.equal(doc.activeElement,doc.querySelector('[name=kw_max]'));
 assert.equal(doc.querySelector('.frange input[name=q]').value,'SAJ');
 win.close();
});

function listingUpdated(win,term) {
 return new Promise(resolve=>{
  const observer=new win.MutationObserver(()=>{
   if(win.document.querySelector('[data-catalog-listing]').dataset.term===term){
    observer.disconnect();
    resolve();
   }
  });
  observer.observe(win.document.body,{subtree:true,childList:true});
 });
}

test('sorting submits once on the original shelf and after replacing an empty result with new search results', async () => {
 const win=fixture(),doc=win.document;
 const form=q=>`<form class="wbsort woocommerce-ordering"><input type="hidden" name="q" value="${q}"><input type="hidden" name="brand" value="saj"><select id="sort-select" name="sort"><option value="name">Name</option><option value="power-asc">Power</option></select></form>`;
 doc.body.insertAdjacentHTML('beforeend','<form action="https://linker.test/products/"><input name="q" id="search-box"></form><div data-catalog-listing>'+form('')+'</div>');
 const submitted=[];
 doc.addEventListener('submit',event=>{event.preventDefault();submitted.push(Object.fromEntries(new win.FormData(event.target)))});
 const sort=()=>{const select=doc.querySelector('#sort-select');select.value='power-asc';select.dispatchEvent(new win.Event('change',{bubbles:true}));};
 sort();
 const search=doc.querySelector('#search-box');
 for(const [q,html] of [['no-match','Empty'],['H2',form('H2')]]) {
  const updated=listingUpdated(win,q);
  win.fetch=async()=>({ok:true,text:async()=>'<aside id="sidebar-filters"></aside><div data-catalog-listing data-term="'+q+'">'+html+'</div>'});
  search.value=q;search.dispatchEvent(new win.Event('input',{bubbles:true}));await updated;
 }
 sort();
 assert.deepEqual(submitted,[{q:'',brand:'saj',sort:'power-asc'},{q:'H2',brand:'saj',sort:'power-asc'}]);
 win.close();
});

test('instant search removes the equipment index and restores it after clearing the query', async () => {
 const win=fixture(),doc=win.document;
 const index='<nav class="lk-equipment-index">Models</nav>';
 doc.body.insertAdjacentHTML('beforeend','<form action="https://linker.test/products/"><input id="search-box" name="q"></form><div data-catalog-listing></div>'+index+'<footer></footer>');
 const search=doc.querySelector('#search-box');
 for(const q of ['SAJ','']) {
  const updated=listingUpdated(win,q);
  win.fetch=async()=>({ok:true,text:async()=>'<aside id="sidebar-filters"></aside><div data-catalog-listing data-term="'+q+'"></div>'+(q?'':index)});
  search.value=q;search.dispatchEvent(new win.Event('input',{bubbles:true}));await updated;
  assert.equal(doc.querySelectorAll('.lk-equipment-index').length,q?0:1);
 }
 assert.ok(doc.querySelector('[data-catalog-listing] + .lk-equipment-index + footer'));
 win.close();
});

test('live results, reload and both language switches share the filtered archive, including when cleared', async () => {
 const win=fixture(), doc=win.document;
 const switches=(en,de)=>`<a href="${en}" data-linker-language-choice="en">EN</a><a href="${de}" data-linker-language-choice="de">DE</a>`;
 const original=switches('/products/?product-page=2','/de/produkte/?product-page=2');
 doc.body.insertAdjacentHTML('beforeend',`<header>${original}</header>
   <form action="/product-category/inverters/"><input name="brand" value="saj" type="hidden">
    <input name="kw_max" value="15" type="hidden"><input name="sort" value="power-asc" type="hidden">
    <input name="q" id="search-box"></form><div data-catalog-listing></div><footer>${original}</footer>`);
 win.history.replaceState({marker:17},'', '/product-category/inverters/page/2/?brand=saj&kw_max=15&sort=power-asc#search-box');
 const search=doc.querySelector('#search-box');
 for(const q of ['H2-12K-T3','']) {
  const query='?brand=saj&kw_max=15&sort=power-asc'+(q?'&q='+q:'');
  const en='/product-category/inverters/'+query, de='/de/produkt-kategorie/wechselrichter/'+query;
  const updated=listingUpdated(win,q);
  win.fetch=async url=>({ok:true,url:url.href,text:async()=>`<header>${switches(en,de)}</header>
   <aside id="sidebar-filters"></aside><div data-catalog-listing data-term="${q}"></div>`});
  search.value=q;
  search.dispatchEvent(new win.Event('input',{bubbles:true}));
  await updated;
  assert.equal(win.location.href,'https://linker.test'+en+'#search-box');
  assert.equal(win.history.length,1);
  assert.equal(win.history.state.marker,17);
  assert.deepEqual([...doc.querySelectorAll('a[data-linker-language-choice]')].map(link=>link.href),
    [en,de,en,de].map(path=>'https://linker.test'+path));
 }
 win.close();
});

test('a late result and a failed request cannot replace the last successful search or its language link', async () => {
 const win=fixture(), doc=win.document;
 doc.body.insertAdjacentHTML('beforeend',`<a data-linker-language-choice="de" href="/de/produkte/">DE</a>
   <form action="/products/" data-search-failed="Retry"><input name="q" id="search-box"></form>
   <span data-catalog-search-status></span><div data-catalog-listing></div>`);
 const search=doc.querySelector('#search-box');
 const type=q=>{search.value=q;search.dispatchEvent(new win.Event('input',{bubbles:true}));};
 const reply=q=>({ok:true,text:async()=>`<a data-linker-language-choice="de" href="/de/produkte/?q=${q}">DE</a>
   <aside id="sidebar-filters"></aside><div data-catalog-listing data-term="${q}">${q}</div>`});
 const old=Promise.withResolvers(), started=Promise.withResolvers();
 win.fetch=()=>{started.resolve();return old.promise;};
 type('H2');
 await started.promise;
 const current=listingUpdated(win,'H2-12K-T3');
 win.fetch=async()=>reply('H2-12K-T3');
 type('H2-12K-T3');
 await current;
 old.resolve(reply('H2'));
 await new Promise(resolve=>setTimeout(resolve,0));
 const failed=Promise.withResolvers();
 win.fetch=async()=>{failed.resolve();return {ok:false,status:503};};
 type('H2-15K-T3');
 await failed.promise;
 await new Promise(resolve=>setTimeout(resolve,0));
 assert.equal(doc.querySelector('[data-catalog-search-status]').textContent,'Retry');
 assert.equal(doc.querySelector('[data-catalog-listing]').textContent,'H2-12K-T3');
 assert.equal(win.location.search,'?q=H2-12K-T3');
 assert.equal(doc.querySelector('a[data-linker-language-choice]').href,'https://linker.test/de/produkte/?q=H2-12K-T3');
 win.close();
});
