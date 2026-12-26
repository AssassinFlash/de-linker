import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {createRequire} from 'node:module';
import {test} from 'node:test';

const require=createRequire(import.meta.url);
const {JSDOM}=require('../../../linker-tools/node_modules/jsdom');
const script=readFileSync(new URL('../../assets/compare-selection.js',import.meta.url),'utf8');
const familyScript=readFileSync(new URL('../../assets/product-family.js',import.meta.url),'utf8');
const map={101:101,201:101,102:102,202:102,103:103,203:103,104:104,204:104,105:105,205:105};

function fixture(ids,{language='en',page=null,family=false,allowed=true}={}){
 const label=language==='de'?'Vergleichen':'Compare';
 const rows=[{id:201,compareId:101,name:'Modell A',compareLabel:'Vergleichen: Modell A'},{id:202,addToCartUrl:'/de/loesungsentwurf/?add-to-cart=202',compareId:102,name:'Modell B',quoteTitle:'Modell B',sku:'B-2',url:'/de/produkt/b/',image:'/b.webp',quoteUrl:'/de/kontakt/?product_id=202',whatsappUrl:'https://wa.me/8613312892178?text=Modell%20B%20B-2',compareLabel:'Vergleichen: Modell B'}];
 const markup=family?`<article data-linker-family-card data-linker-family-url="/wp-json/linker/v1/family-cards?family=203&amp;lang=de" data-compare-identities='${JSON.stringify(map)}'>
  <button data-compare-product="101" aria-pressed="false" aria-label="Vergleichen: Modell A">${label}</button>
  <a data-linker-direct-inquiry href="/de/kontakt/">Direktanfrage</a>
  <a class="lk-wa-icon" href="https://wa.me/8613312892178">WhatsApp</a>
  <a data-card-atc hidden>Zum Lösungsentwurf hinzufügen</a>
  <div class="sf-card-pills-wrap"><button type="button" class="sf-card-pill" aria-current="true" data-linker-select-product="201">Modell A</button>
  <details class="sf-card-pills-more card-product-picker" open><summary>+1</summary><div class="sf-card-pills-drawer"><button type="button" class="sf-card-pill" data-linker-select-product="202" data-linker-model-url="#modell-b">Modell B</button></div></details></div></article>`:
  `<section data-compare-identities='${JSON.stringify(map)}'>${[101,102,103,104,105].map(id=>`<button data-compare-product="${id}" aria-pressed="false">${label}</button>`).join('')}</section>`;
 const dom=new JSDOM(`${markup}<a data-compare-chip data-compare-page="/${language}/compare/" data-compare-max="4" hidden><span data-compare-count></span></a>${page===null?'':`<div id="linker-compare" data-compare-ids="${page}"></div>`}`,{url:'https://linker.test/',runScripts:'outside-only'});
 const {window}=dom;
 window.linkerFunctionalConsent=()=>allowed;
 if(ids.length) window.sessionStorage.setItem('linkerCompareIds',JSON.stringify(ids));
 window.eval(script);
 if(family){
  window.fetch=async()=>({ok:true,json:async()=>rows});
  window.eval(familyScript);
 }
 return window;
}
const stored=win=>JSON.parse(win.sessionStorage.getItem('linkerCompareIds'));
const control=(win,id)=>win.document.querySelector(`[data-compare-product="${id}"]`);

test('no empty tab key and no pre-consent writes even after selection and repaint',()=>{
 const win=fixture([],{allowed:false});
 assert.equal(win.sessionStorage.length,0);
 control(win,101).click();
 win.linkerComparePaint();
 control(win,102).click();
 assert.equal(win.document.querySelector('[data-compare-chip]').getAttribute('href'),'/en/compare/?ids=101,102');
 assert.equal(win.sessionStorage.length,0);
 const cleared=fixture([]);
 assert.equal(cleared.sessionStorage.length,0);
 control(cleared,101).click();
 assert.deepEqual(stored(cleared),['101']);
 control(cleared,101).click();
 assert.equal(cleared.sessionStorage.length,0);
});

test('a list language change keeps the same selected physical products',()=>{
 const en=fixture([]);control(en,101).click();control(en,102).click();
 const de=fixture(stored(en),{language:'de'});
 assert.equal(control(de,101).getAttribute('aria-pressed'),'true');
 assert.equal(control(de,102).getAttribute('aria-pressed'),'true');
 control(de,101).click();
 const back=fixture(stored(de));
 assert.deepEqual(stored(back),['102']);
 assert.equal(control(back,101).getAttribute('aria-pressed'),'false');
 assert.equal(control(back,102).getAttribute('aria-pressed'),'true');
});

test('legacy locale aliases deduplicate before the four-product limit and toggle once',()=>{
 const win=fixture(['201','101','202','203','204']);
 assert.equal(win.document.querySelector('[data-compare-chip]').getAttribute('href'),'/en/compare/?ids=101,102,103,104');
 assert.equal(control(win,105).disabled,true);
 assert.equal(win.document.querySelector('[data-compare-count]').textContent,'4/4');
 control(win,101).click();
 assert.deepEqual(stored(win),['102','103','104']);
 assert.equal(control(win,105).disabled,false);
});

test('an opened comparison replaces stale tab selection with normalized server identities',()=>{
 const win=fixture(['205'],{language:'de',page:'201,101,202'});
 assert.deepEqual(stored(win),['101','102']);
 assert.equal(win.document.querySelector('[data-compare-chip]').getAttribute('href'),'/de/compare/?ids=101,102');
});

test('choosing a family model immediately repaints its selection and localized accessible name',async()=>{
 const win=fixture(['202'],{language:'de',family:true});
 assert.equal(control(win,101).getAttribute('aria-pressed'),'false');
 win.document.querySelector('.sf-card-pills-drawer [data-linker-select-product="202"]').click();
 await new Promise(resolve=>setTimeout(resolve,0));
 const selected=control(win,102);
 assert.equal(selected.getAttribute('aria-pressed'),'true');
 assert.equal(selected.getAttribute('aria-label'),'Vergleichen: Modell B');
 assert.equal(win.document.querySelector('details').open,false);
 const current=win.document.querySelector('.sf-card-pills-wrap > .sf-card-pill[aria-current="true"]');
 assert.equal(current.type,'button');
 assert.equal(current.hasAttribute('href'),false);
 assert.equal(current.hasAttribute('rel'),false);
 assert.equal(win.document.activeElement,current);
 assert.equal(win.document.querySelector('.sf-card-pills-drawer .sf-card-pill').dataset.linkerSelectProduct,'201');
 selected.click();
 assert.equal(stored(win),null);
});

test('the family draft action follows the selected article and disappears for an unavailable model',async()=>{
 const win=fixture([],{language:'de',family:true});
 const draft=win.document.querySelector('[data-card-atc]');
 win.document.querySelector('[data-linker-select-product="202"]').click();
 await new Promise(resolve=>setTimeout(resolve,0));
 assert.equal(draft.hidden,false);
 assert.equal(draft.getAttribute('href'),'/de/loesungsentwurf/?add-to-cart=202');
 win.document.querySelector('[data-linker-select-product="201"]').click();
 assert.equal(draft.hidden,true);
 assert.equal(draft.hasAttribute('href'),false);
});

test('the quote and chat entries both use the selected family member',async()=>{
 const win=fixture([],{language:'de',family:true});
 win.document.querySelector('[data-linker-select-product="202"]').click();
 await new Promise(resolve=>setTimeout(resolve,0));
 const quote=win.document.querySelector('[data-linker-direct-inquiry]');
 assert.deepEqual(JSON.parse(quote.dataset.linkerDirectInquiry),{
  surface:'product-card',product_id:202,sku:'B-2',title:'Modell B',thumb_url:'/b.webp',url:'/de/produkt/b/'
 });
 assert.equal(quote.getAttribute('href'),'/de/kontakt/?product_id=202');
	const chat=new URL(win.document.querySelector('.lk-wa-icon').href);
	assert.equal(chat.pathname,'/8613312892178');
	assert.equal(chat.searchParams.get('text'),'Modell B B-2');
});

test('an archive family card loads its member rows once on demand and swaps its pills',async()=>{
 const rows=[
  {id:201,compareId:101,name:'Modell A',quoteTitle:'Modell A',compareLabel:'Vergleichen: Modell A',sku:'A-1',url:'/de/produkt/a/',image:'/a.webp',imageSrcset:'',imageWidth:300,imageHeight:200,priceHtml:'<span class="sf-card-price-net">€ 1</span>',availability:'Auf Anfrage',addToCartUrl:'',selection:'10 kW · Modell A',factsHtml:'',whatsappUrl:'https://wa.me/8613312892178',quoteUrl:'/de/kontakt/?product_id=201'},
  {id:202,compareId:102,name:'Modell B',quoteTitle:'Modell B',compareLabel:'Vergleichen: Modell B',sku:'B-2',url:'/de/produkt/b/',image:'/b.webp',imageSrcset:'',imageWidth:300,imageHeight:200,priceHtml:'<span class="sf-card-price-net">€ 2</span>',availability:'Auf Anfrage',addToCartUrl:'/de/loesungsentwurf/?add-to-cart=202',selection:'20 kW · Modell B',factsHtml:'',whatsappUrl:'https://wa.me/8613312892178?text=B',quoteUrl:'/de/kontakt/?product_id=202'}
 ];
 const markup=`<article data-linker-family-card data-linker-family-url="/wp-json/linker/v1/family-cards?family=201&amp;lang=de" data-compare-identities='{"201":101,"202":102}'>
  <img data-card-image src="/a.webp" width="300" height="200" alt="Modell A">
  <a data-card-media-link href="/de/produkt/a/"><span data-card-title>Modell A</span></a>
  <span data-card-sku>A-1</span>
  <button data-compare-product="101" aria-pressed="false" aria-label="Vergleichen: Modell A">Vergleichen</button>
  <div class="sf-card-pills-wrap"><button type="button" class="sf-card-pill" aria-current="true" data-linker-select-product="201">10 kW</button>
  <details class="sf-card-pills-more card-product-picker" open><summary>+1</summary><div class="sf-card-pills-drawer"><button type="button" class="sf-card-pill" data-linker-select-product="202">20 kW</button></div></details></div></article>`;
 const dom=new JSDOM(markup,{url:'https://linker.test/de/produkte/',runScripts:'outside-only'});
 const {window}=dom;
 const calls=[];
 window.fetch=async (url,options)=>{calls.push({url:String(url),options});return {ok:true,json:async()=>rows};};
 window.eval(script);
 window.eval(familyScript);
 assert.equal(calls.length,0);
 window.document.querySelector('.sf-card-pills-drawer [data-linker-select-product="202"]').click();
 assert.equal(calls.length,1);
 assert.equal(calls[0].url,'/wp-json/linker/v1/family-cards?family=201&lang=de');
 assert.equal(calls[0].options.credentials,'same-origin');
 await new Promise(resolve=>setTimeout(resolve,0));
 assert.equal(window.document.querySelector('[data-card-title]').textContent,'Modell B');
 assert.equal(window.document.querySelector('[data-card-sku]').textContent,'B-2');
 assert.equal(window.document.querySelector('[data-card-image]').getAttribute('src'),'/b.webp');
 assert.equal(window.document.querySelector('[data-card-image]').getAttribute('width'),'300');
 const current=window.document.querySelector('.sf-card-pills-wrap > .sf-card-pill[aria-current="true"]');
 assert.equal(current.dataset.linkerSelectProduct,'202');
 assert.equal(window.document.querySelector('details').open,false);
 assert.equal(window.document.querySelector('.sf-card-pills-drawer .sf-card-pill').dataset.linkerSelectProduct,'201');
 window.document.querySelector('.sf-card-pills-drawer [data-linker-select-product="201"]').click();
 assert.equal(calls.length,1);
 assert.equal(window.document.querySelector('[data-card-title]').textContent,'Modell A');
 assert.equal(window.document.querySelector('.sf-card-pills-wrap > .sf-card-pill[aria-current="true"]').dataset.linkerSelectProduct,'201');
 dom.window.close();
});

test('the visible mobile comparison row follows the header through scroll and resize',()=>{
 const dom=new JSDOM('<header id="lc-header"></header><button data-compare-product="101"></button><a data-compare-chip data-compare-max="4" hidden><span data-compare-count></span></a>',{url:'https://linker.test/',runScripts:'outside-only'});
 const {window}=dom;
 const frames=new Map();
 let frameId=0;
 let headerBottom=127;
 window.matchMedia=()=>({matches:true});
 window.requestAnimationFrame=callback=>{frames.set(++frameId,callback);return frameId;};
 window.cancelAnimationFrame=id=>frames.delete(id);
 const nextFrame=()=>{const [id,callback]=frames.entries().next().value;frames.delete(id);callback();};
 window.document.getElementById('lc-header').getBoundingClientRect=()=>({bottom:headerBottom});
 window.eval(script);
 const row=window.document.querySelector('[data-compare-chip]');
 const selection=control(window,101);
 selection.click();
 assert.equal(row.hidden,false);
 assert.equal(row.style.getPropertyValue('--compare-chip-top'),'127px');
 headerBottom=102;
 window.dispatchEvent(new window.Event('scroll'));
 window.dispatchEvent(new window.Event('scroll'));
 assert.equal(frames.size,1);
 nextFrame();
 assert.equal(row.style.getPropertyValue('--compare-chip-top'),'102px');
 headerBottom=81;
 window.dispatchEvent(new window.Event('scroll'));
 nextFrame();
 assert.equal(row.style.getPropertyValue('--compare-chip-top'),'81px');
 window.dispatchEvent(new window.Event('scroll'));
 assert.equal(frames.size,1);
 selection.click();
 assert.equal(row.hidden,true);
 assert.equal(frames.size,0);
 window.dispatchEvent(new window.Event('scroll'));
 assert.equal(frames.size,0);
 headerBottom=113;
 selection.click();
 assert.equal(row.style.getPropertyValue('--compare-chip-top'),'113px');
 headerBottom=127;
 window.dispatchEvent(new window.Event('resize'));
 nextFrame();
 assert.equal(row.style.getPropertyValue('--compare-chip-top'),'127px');
});

test('the comparison picker adds a different model in the active language and hides only identical rows',async()=>{
 const dom=new JSDOM(`<div id="linker-compare" data-compare-ids="101" data-compare-identities='{"201":101}'><div data-compare-picker data-search-url="/wp-json/linker/v1/catalog-search" data-page-url="/de/produkte-vergleichen/" data-language="de" data-min="2"><input><ul data-compare-matches></ul><p role="status"></p></div><input type="checkbox" data-compare-differences><table><tbody><tr data-compare-different="false"></tr><tr data-compare-different="true"></tr></tbody></table></div>`,{url:'https://linker.test/de/produkte-vergleichen/?ids=101',runScripts:'outside-only'});
 const {window}=dom;
 const calls=[];
 window.fetch=async url=>{calls.push(new URL(url));return {ok:true,json:async()=>({items:[{id:201,title:'Ausgewählt',sku:'A'},{id:202,title:'Zweites Modell',sku:'B'}]})};};
 window.eval(script);
 const input=window.document.querySelector('input');
 input.value='10 kW';
 input.dispatchEvent(new window.Event('input',{bubbles:true}));
 await new Promise(resolve=>setTimeout(resolve,320));
 assert.equal(calls[0].searchParams.get('lang'),'de');
 assert.equal(calls[0].searchParams.get('q'),'10 kW');
 const links=window.document.querySelectorAll('[data-compare-matches] a');
 assert.equal(links.length,1);
 assert.equal(links[0].getAttribute('href'),'/de/produkte-vergleichen/?ids=101,202');
 const toggle=window.document.querySelector('[data-compare-differences]');
 toggle.click();
 assert.equal(window.document.querySelector('[data-compare-different="false"]').hidden,true);
 assert.equal(window.document.querySelector('[data-compare-different="true"]').hidden,false);
 toggle.click();
 assert.equal(window.document.querySelector('[data-compare-different="false"]').hidden,false);
 assert.equal(calls.length,1);
 dom.window.close();
});

test('benchmark tabs, keyboard selection, show-all and per-panel filters work independently', () => {
 const tabs = ['a', 'b'].map((id, index) => `<a href="#${id}" role="tab" data-compare-preset-tab aria-controls="${id}" aria-selected="${index === 0}"></a>`).join('');
 const panels = ['a', 'b'].map((id, index) => `<section id="${id}" data-preset-panel ${index ? 'hidden' : ''}><input type="checkbox" data-preset-differences><span data-compare-all-differ hidden></span><table>${index ? '<tr data-compare-different="false"></tr>' : ''}<tr data-compare-different="true"></tr></table></section>`).join('');
 const dom = new JSDOM(`<div id="linker-compare"><section data-compare-presets>${tabs}<button data-compare-show-all aria-pressed="false"></button>${panels}</section></div>`, {url: 'https://linker.test/', runScripts: 'outside-only'});
 const {window} = dom;
 const {document} = window;
 window.eval(script);
 const [first, second] = document.querySelectorAll('[role="tab"]');
 first.dispatchEvent(new window.KeyboardEvent('keydown', {key: 'ArrowRight', bubbles: true}));
 assert.equal(document.activeElement, second);
 assert.equal(second.getAttribute('aria-selected'), 'true');
 assert.equal(document.getElementById('a').hidden, true);
 document.querySelector('#b input').click();
 assert.equal(document.querySelector('#b tr').hidden, true);
 assert.equal(document.querySelector('#b tr:last-child').hidden, false);
 assert.equal(document.querySelector('#a tr').hidden, false);
 const all = document.querySelector('[data-compare-show-all]');
 all.click();
 assert.equal(document.querySelectorAll('[data-preset-panel][hidden]').length, 0);
 all.click();
 assert.equal(document.getElementById('a').hidden, true);
 first.click();
 assert.equal(document.getElementById('b').hidden, true);
 assert.equal(first.tabIndex, 0);
 document.querySelector('#a input').click();
 assert.equal(document.querySelector('#a [data-compare-all-differ]').hidden, false);
 dom.window.close();
});

test('extended specifications can be opened and closed without resetting differences', () => {
 const dom = new JSDOM(`<div id="linker-compare" data-compare-ids="1,2">
   <button data-compare-toggle-specs data-all-label="Show all 30 rows" data-core-label="Show core specifications" aria-expanded="false" hidden>Show all 30 rows</button>
   <input type="checkbox" data-compare-differences>
   <table><tbody><tr data-compare-tier="extended" data-compare-different="false"><td>IP65</td></tr></tbody></table>
 </div>`, { url: 'https://linker.test/compare-products/?ids=1,2', runScripts: 'outside-only' });
 const { window } = dom;
 window.eval(script);
 const root = window.document.querySelector('#linker-compare');
 const control = root.querySelector('[data-compare-toggle-specs]');
 assert.ok(root.classList.contains('is-specs-ready'));
 assert.equal(control.hidden, false);
 root.querySelector('input').click();
 control.click();
 assert.ok(root.classList.contains('is-all-specs'));
 assert.equal(control.getAttribute('aria-expanded'), 'true');
 assert.equal(control.textContent, 'Show core specifications');
 assert.ok(root.querySelector('tr').hidden);
 control.click();
 assert.equal(control.textContent, 'Show all 30 rows');
 assert.equal(control.getAttribute('aria-expanded'), 'false');
 dom.window.close();
});

test('a filtered card blocks the old actions until the latest picked model arrives',async()=>{
 const w=fixture([],{language:'de',family:true});
 try{
  let calls=0,finish;
  w.fetch=()=>{calls++;return new Promise(resolve=>{finish=resolve;});};
  const card=w.document.querySelector('[data-linker-family-card]');
  const choose=id=>card.querySelector('[data-linker-select-product="'+id+'"]').click();
  choose(202);
  assert.equal(card.getAttribute('aria-busy'),'true');
  for(const el of card.querySelectorAll('a,[data-compare-product]'))assert(el.hasAttribute('inert'));
  choose(201);
  assert.equal(calls,1);
  finish({ok:true,json:async()=>[{id:202,sku:'B-2'},{id:201,sku:'A-1',compareId:101}]});
  await new Promise(resolve=>setTimeout(resolve,0));
  assert.equal(card.dataset.sku,'A-1');
  assert.equal(card.querySelectorAll('[inert]').length,0);
  assert(!card.hasAttribute('aria-busy'));
  assert.equal(w.location.hash,'');
 }finally{w.close();}
});

for(const reason of ['no matching row','network unavailable']){
 test('open the chosen product when family data has '+reason,async()=>{
  const w=fixture([],{language:'de',family:true});
  try{
   w.fetch=async()=>{if(reason==='network unavailable')throw new Error('offline');return {ok:true,json:async()=>[{id:201}]};};
   w.document.querySelector('[data-linker-select-product="202"]').click();
   await new Promise(resolve=>setTimeout(resolve,0));
   assert.equal(w.location.hash,'#modell-b');
  }finally{w.close();}
 });
}
