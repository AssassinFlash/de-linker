import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {createRequire} from 'node:module';
import {test} from 'node:test';
const require=createRequire(import.meta.url);
const {JSDOM}=require('../../../linker-tools/node_modules/jsdom');
function fixture(){
 const dom=new JSDOM(`<div id="tv-storefront-pdp"><button data-pdp-image data-pdp-main data-src="a"><img class="pdp-gallery-main" src="a"></button><button data-pdp-thumb data-src="a" aria-pressed="true"></button><button data-pdp-thumb data-src="b" aria-pressed="false"></button><dialog id="pdp-image-viewer"><img><button data-pdp-close-image></button></dialog></div>`,{runScripts:'outside-only'});
 const {window}=dom;window.matchMedia=()=>({matches:true});
 const viewer=window.document.querySelector('dialog');viewer.showModal=()=>{viewer.open=true;};
 window.eval(readFileSync(new URL('../../assets/pdp-ui.js',import.meta.url),'utf8'));
 return {window,main:window.document.querySelector('[data-pdp-main]'),thumbs:window.document.querySelectorAll('[data-pdp-thumb]'),viewer};
}
test('thumbnail and keyboard keep main image and viewer in sync',()=>{
 const {window,main,thumbs,viewer}=fixture();thumbs[1].click();
 assert.equal(main.dataset.src,'b'); assert.equal(thumbs[1].getAttribute('aria-pressed'),'true');
 main.click();assert.equal(viewer.querySelector('img').getAttribute('src'),'b');
 main.dispatchEvent(new window.KeyboardEvent('keydown',{key:'ArrowRight',bubbles:true,cancelable:true}));
 assert.equal(main.dataset.src,'a');
});
test('horizontal swipe selects without opening viewer, vertical scroll does not select',()=>{
 const {window,main,viewer}=fixture();
 function touch(type,x,y){const e=new window.Event(type,{bubbles:true});Object.defineProperty(e,type==='touchstart'?'touches':'changedTouches',{value:[{clientX:x,clientY:y}]});main.dispatchEvent(e);}
 touch('touchstart',250,100);touch('touchend',100,110);main.click();
 assert.equal(main.dataset.src,'b');assert.equal(viewer.open,false);
 touch('touchstart',200,100);touch('touchend',180,250);
 assert.equal(main.dataset.src,'b');
});

test('swipe without a synthetic click does not swallow a later activation',()=>{
 const {window,main,viewer}=fixture(); let now=1000;window.Date.now=()=>now;
 function touch(type,x){const e=new window.Event(type,{bubbles:true});Object.defineProperty(e,type==='touchstart'?'touches':'changedTouches',{value:[{clientX:x,clientY:100}]});main.dispatchEvent(e);}
 touch('touchstart',250);touch('touchend',100);now+=400;main.click();
 assert.equal(viewer.open,true);
});

test('the viewer closes on a backdrop click and hands focus back to the picture',()=>{
 const loaded=new JSDOM(`<div id="tv-storefront-pdp"><button data-pdp-image data-pdp-main data-src="a"><img class="pdp-gallery-main" src="a"></button><dialog id="pdp-image-viewer"><img><button data-pdp-close-image></button></dialog></div>`,{runScripts:'outside-only'});
 const {window}=loaded;window.matchMedia=()=>({matches:true});
 const viewer=window.document.querySelector('dialog');
 let closed=0;
 viewer.showModal=()=>{viewer.open=true;};
 viewer.close=()=>{viewer.open=false;closed+=1;};
 window.eval(readFileSync(new URL('../../assets/pdp-ui.js',import.meta.url),'utf8'));
 const trigger=window.document.querySelector('[data-pdp-main]');
 trigger.focus=()=>{trigger.dataset.focused='1';};
 trigger.click();
 assert.equal(viewer.open,true);
 viewer.dispatchEvent(new window.MouseEvent('click',{bubbles:true}));
 assert.equal(viewer.open,false);
 assert.equal(closed,1);
 viewer.dispatchEvent(new window.Event('close'));
 assert.equal(trigger.dataset.focused,'1');
});

test('the section nav marks the section in view and measures the chrome',()=>{
 const dom=new JSDOM(`<header id="lc-header"></header><div id="tv-storefront-pdp"><nav class="pdp-section-nav"><div class="sf-container"><a class="pdp-section-link" href="#description"></a><a class="pdp-section-link" href="#stats"></a></div></nav><section id="description"></section><section id="stats"></section></div>`,{runScripts:'outside-only'});
 const {window}=dom;window.matchMedia=()=>({matches:false});
 const doc=window.document;
 // jsdom lays nothing out: the heights the page reports are the test's own.
 Object.defineProperty(doc.querySelector('#lc-header'),'offsetHeight',{value:96});
 Object.defineProperty(doc.querySelector('.pdp-section-nav'),'offsetHeight',{value:54});
 ['#description','#stats'].forEach((id)=>{
  Object.defineProperty(doc.querySelector(id),'getBoundingClientRect',{value:()=>({top:id==='#stats'?-30:600})});
 });
 window.eval(readFileSync(new URL('../../assets/pdp-ui.js',import.meta.url),'utf8'));
 const style=doc.documentElement.style;
 assert.equal(style.getPropertyValue('--lk-header-h'),'96px');
 assert.equal(style.getPropertyValue('--pdp-snav-h'),'54px');
 const links=doc.querySelectorAll('.pdp-section-link');
 assert.equal(links[0].getAttribute('aria-current'),'false');
 assert.equal(links[1].getAttribute('aria-current'),'true');
});

test('the project choices ask Genie and the retired nameplate entry is gone',()=>{
 const dom=new JSDOM(`<div id="tv-storefront-pdp"><button data-project-message="New system with X">New system</button><button data-linker-assistant-open="nameplate">Identify a device from a nameplate photo</button></div>`,{runScripts:'outside-only'});
 const {window}=dom;window.matchMedia=()=>({matches:false});
 const seen=[];
 ['linker-genie-ask','lia:open'].forEach((name)=>window.addEventListener(name,(event)=>seen.push([name,event.detail.message||event.detail.view])));
 window.eval(readFileSync(new URL('../../assets/pdp-ui.js',import.meta.url),'utf8'));
 window.document.querySelector('[data-project-message]').click();
 // The nameplate chip had no listener left anywhere (owner 2026-10-13: not
 // delivered); a button that still carried the attribute must stay inert.
 window.document.querySelector('[data-linker-assistant-open]').click();
 assert.deepEqual(seen,[['linker-genie-ask','New system with X']]);
 const source=readFileSync(new URL('../../assets/pdp-ui.js',import.meta.url),'utf8');
 assert.doesNotMatch(source,/lia:open|data-linker-assistant-open/);
});

test('current product context follows thumbnail selection and keyboard into the viewer',()=>{
 const caption='The current product introduction.';
 const dom=new JSDOM(`<div id="tv-storefront-pdp"><button data-pdp-image data-pdp-main data-src="a" data-caption="${caption}"><img class="pdp-gallery-main" alt="Product" src="a"></button><button data-pdp-thumb data-src="a" data-caption="${caption}"><img alt="Product front"></button><button data-pdp-thumb data-src="b" data-caption="Other image context"><img alt="Product rear"></button><dialog id="pdp-image-viewer"><img><p data-viewer-caption></p></dialog></div>`,{runScripts:'outside-only'});
 const {window}=dom;window.matchMedia=()=>({matches:true});const doc=window.document,main=doc.querySelector('[data-pdp-main]'),viewer=doc.querySelector('dialog');viewer.showModal=()=>{viewer.open=true;};
 window.eval(readFileSync(new URL('../../assets/pdp-ui.js',import.meta.url),'utf8'));
 main.click();assert.equal(doc.querySelector('[data-viewer-caption]').textContent,caption);
 assert.equal(viewer.querySelector('img').alt, 'Product');
 doc.querySelectorAll('[data-pdp-thumb]')[1].click();main.click();assert.equal(doc.querySelector('[data-viewer-caption]').textContent,'Other image context');
 assert.equal(main.querySelector('img').alt, 'Product rear');
 assert.equal(viewer.querySelector('img').alt, 'Product rear');
 main.dispatchEvent(new window.KeyboardEvent('keydown',{key:'ArrowRight',bubbles:true,cancelable:true}));main.click();assert.equal(doc.querySelector('[data-viewer-caption]').textContent,caption);
 assert.equal(viewer.querySelector('img').alt, 'Product front');
});

test('specification tabs collapse one deck on mobile and restore every panel on desktop', () => {
 const dom = new JSDOM(`<div id="tv-storefront-pdp">
  <div class="pdp-info-deck pdp-spec-deck pdp-all-panels">
   <div class="pdp-info-tabs" role="tablist">
    <button role="tab" aria-controls="dc" aria-selected="true" tabindex="0">Input (DC)</button>
    <button role="tab" aria-controls="ac" aria-selected="false" tabindex="-1">Output (AC)</button>
   </div>
   <div class="pdp-info-panel" id="dc" role="tabpanel"></div>
   <div class="pdp-info-panel" id="ac" role="tabpanel"></div>
  </div>
  <div class="pdp-info-deck pdp-project-deck pdp-all-panels"><div class="pdp-info-panel" id="scenario"></div></div>
 </div>`, {runScripts: 'outside-only'});
 const {window} = dom, doc = window.document;
 const desktop = new window.EventTarget();
 desktop.matches = false;
 window.matchMedia = () => desktop;
 window.eval(readFileSync(new URL('../../assets/pdp-ui.js', import.meta.url), 'utf8'));
 const [first, second] = doc.querySelectorAll('[role="tab"]');
 const visible = () => [...doc.querySelectorAll('.pdp-info-panel')].filter(panel => !panel.hidden).map(panel => panel.id);
 assert.ok(doc.querySelector('.pdp-spec-deck[data-tabs-ready]'));
 assert.deepEqual(visible(), ['dc', 'scenario']);
 second.click();
 assert.equal(first.getAttribute('aria-selected'), 'false');
 assert.equal(first.tabIndex, -1);
 assert.equal(second.getAttribute('aria-selected'), 'true');
 assert.equal(second.tabIndex, 0);
 assert.deepEqual(visible(), ['ac', 'scenario']);
 second.dispatchEvent(new window.KeyboardEvent('keydown', {key: 'Home', bubbles: true}));
 assert.equal(doc.activeElement, first);
 assert.deepEqual(visible(), ['dc', 'scenario']);
 desktop.matches = true;
 desktop.dispatchEvent(new window.Event('change'));
 assert.deepEqual(visible(), ['dc', 'ac', 'scenario']);
 desktop.matches = false;
 desktop.dispatchEvent(new window.Event('change'));
 assert.deepEqual(visible(), ['dc', 'scenario']);
});

test('selecting a stack size highlights its operating voltage without concealing other ranges', () => {
 const dom = new JSDOM(`<div id="tv-storefront-pdp"><div class="pdp-intro">
  <dl class="pdp-intro-facts"><div><dt>Battery voltage</dt><dd><span class="is-active" data-tier-index="0">90–115 V</span> <span data-tier-index="1">180–230 V</span></dd></div></dl>
  <div class="pdp-tier-bar" hidden><button class="is-active" data-pdp-tier-btn="0" aria-pressed="true">1×</button> <button data-pdp-tier-btn="1" aria-pressed="false">2×</button></div>
 </div></div>`, {runScripts: 'outside-only'});
 const {window} = dom, doc = window.document;
 window.eval(readFileSync(new URL('../../assets/pdp-ui.js', import.meta.url), 'utf8'));
 assert.equal(doc.querySelector('.pdp-tier-bar').hidden, false);
 doc.querySelector('[data-pdp-tier-btn="1"]').click();
 assert.equal(doc.querySelector('[data-pdp-tier-btn][aria-pressed="true"]').dataset.pdpTierBtn, '1');
 assert.equal(doc.querySelector('[data-tier-index].is-active').dataset.tierIndex, '1');
 assert.equal(doc.querySelectorAll('[data-tier-index][hidden]').length, 0);
});

for (const reduced of [false, true]) {
 test('the engineering loop respects ' + (reduced ? 'reduced motion' : 'viewport entry'), async () => {
  const dom = new JSDOM(`<main id="tv-storefront-pdp">
   <button type="button" class="pdp-mm-media-btn" data-pdp-image data-src="/schematic.webp" data-caption="Port diagram"><img alt="Ports"></button>
   <video data-pdp-mm-video muted loop playsinline preload="none" poster="/poster.webp">
    <source data-src="/loop.webm" type="video/webm"><source data-src="/loop.mp4" type="video/mp4">
   </video><video data-pdp-mm-video preload="none"><source data-src="/other.webm"></video><dialog id="pdp-image-viewer"><img><p data-viewer-caption></p></dialog>
  </main>`, {runScripts: 'outside-only', url: 'https://linker.test'});
  const {window} = dom, doc = window.document, video = doc.querySelector('video');
  const viewer = doc.querySelector('dialog');
  viewer.showModal = () => { viewer.open = true; };
  window.matchMedia = query => ({matches: reduced && query === '(prefers-reduced-motion: reduce)'});
  const other = doc.querySelectorAll('video')[1], observed = new Set();
  let notify, plays = 0, loads = 0, pauses = 0, otherPlays = 0, otherPauses = 0;
  window.IntersectionObserver = class {
   constructor(callback, options) { notify = callback; assert.equal(options.rootMargin, '240px 0px'); }
   observe(node) { observed.add(node); }
   unobserve(node) { observed.delete(node); }
  };
  video.load = () => { loads++; };
  video.play = async () => { plays++; };
  video.pause = () => { pauses++; };
  other.load = () => {};
  other.play = async () => { otherPlays++; };
  other.pause = () => { otherPauses++; };
  window.eval(readFileSync(new URL('../../assets/pdp-ui.js', import.meta.url), 'utf8'));
  const sources = () => Array.from(video.querySelectorAll('source'), node => node.getAttribute('src'));
  assert.deepEqual(sources(), [null, null]);
  doc.querySelector('.pdp-mm-media-btn').click();
  assert.ok(viewer.open);
  assert.equal(viewer.querySelector('img').getAttribute('src'), '/schematic.webp');
  assert.equal(viewer.querySelector('img').alt, 'Ports');
  assert.equal(viewer.querySelector('[data-viewer-caption]').textContent, 'Port diagram');
  if (reduced) {
   assert.equal(observed.size, 0);
   assert.equal(plays + loads, 0);
  } else {
   assert.deepEqual([...observed], [video, other]);
   notify([{isIntersecting: false, target: video}]);
   assert.deepEqual(sources(), [null, null]);
   notify([{isIntersecting: true, target: video}, {isIntersecting: false, target: other}]);
   assert.deepEqual([...observed], [other]);
   assert.equal(other.querySelector('source').getAttribute('src'), null);
   assert.deepEqual(sources(), ['/loop.webm', '/loop.mp4']);
   assert.deepEqual([loads, plays], [1, 1]);
   notify([{isIntersecting: true, target: other}]);
   assert.equal(otherPlays, 1);
   assert.equal(other.querySelector('source').getAttribute('src'), '/other.webm');
   assert.equal(observed.size, 0);
   window.dispatchEvent(new window.Event('pagehide'));
   assert.deepEqual([pauses, otherPauses], [1, 1]);
  }
  dom.window.close();
 });
}
