import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {createRequire} from 'node:module';
import {test} from 'node:test';

const {JSDOM}=createRequire(import.meta.url)('../../../linker-tools/node_modules/jsdom');
const script=['draft-quantities', 'account-ui'].map(name => readFileSync(new URL('../../assets/' + name + '.js', import.meta.url), 'utf8')).join('\n');

function draft(t,jquery,signedIn=false,surface='draft') {
 const dom=new JSDOM(`
  <header id="tv-header-v2">
   <a href="#language" data-linker-language-choice="de"><span>DE</span></a>
   <a href="#login" class="tv-b2b-acct-link">Sign in</a>
   <a href="#dashboard" class="tv-b2b-acct-link"><span>My account</span></a>
   <a href="#logout" class="tv-b2b-acct-link is-out">Sign out</a>
   <a href="#draft" class="tv-header-cart-link"><span>Solution draft</span></a>
   <a href="#mobile" class="tv-b2b-mobile-portal-link"><span>Sign in</span></a>
  </header>
  <div class="footer-account-entries"><a href="#footer">Sign in</a></div>
  <details class="linker-inquiry-guest" open><a href="#partner">Sign in</a></details>
  <div ${surface==='inquiry' ? 'class="linker-inquiry"' : 'id="tv-storefront-cart"'}>
   <p hidden data-inquiry-draft-pending role="status">Update pending</p>
   <form class="woocommerce-cart-form">
    <input class="qty" type="number" name="cart[line][qty]" min="0" value="1">
    <button type="submit" name="update_cart" disabled>Update</button>
    <a href="#configure" data-linker-draft-configure>Open configurator</a>
    <a href="#price" class="linker-price-login">Prices</a>
   </form>
   <a href="#register" class="linker-create-account">Register</a>
  </div>`, {runScripts:'outside-only',url:'https://example.test/cart/'});
 const w=dom.window;
 if (jquery) w.jQuery=jquery;
 t.after(()=>w.close());
 const doc=w.document;
 const form=doc.querySelector('form');
 let updates=0;
 // Woo registers a delegated submit handler, after the form's own listeners.
 doc.addEventListener('submit',event=>{
  event.preventDefault();
  assert.equal(event.submitter.name,'update_cart');
  updates++;
  form.classList.add('processing');
 });
 if(signedIn)doc.body.classList.add('logged-in');
 w.eval(script);
 const qty=form.querySelector('input');
 qty.value='3';
 const click=(selector,options={})=>doc.querySelector(selector).dispatchEvent(
  new w.MouseEvent('click',{bubbles:true,cancelable:true,...options})
 );
 const saved=value=>{
  const replacement=form.cloneNode(true);
  replacement.classList.remove('processing');
  replacement.querySelector('input').defaultValue=value;
  form.replaceWith(replacement);
 };
 return {w,doc,form,qty,click,saved,updates:()=>updates};
}

for (const [selector,hash] of [
 ['[data-linker-language-choice] span','#language'], ['[data-linker-draft-configure]','#configure'],
 ['.tv-b2b-acct-link','#login'], ['.tv-b2b-mobile-portal-link span','#mobile'],
 ['.footer-account-entries a','#footer'], ['.linker-inquiry-guest a','#partner'],
 ['.linker-price-login','#price'], ['.linker-create-account','#register'],
]) {
 test('resumes '+hash+' once after Woo confirms the typed quantity',async t=>{
  const {w,click,saved,updates}=draft(t);
  assert.equal(click(selector),false);
  assert.equal(click('.linker-create-account'),false);
  assert.equal(updates(),1);
  assert.equal(w.location.hash,'');
  saved('3');
  await Promise.resolve();
  assert.equal(w.location.hash,hash);
  assert.equal(updates(),1);
 });
}

for (const [selector,hash] of [
 ['[data-linker-draft-configure]','#configure'], ['[data-linker-language-choice]','#language'],
 ['.tv-b2b-acct-link span','#dashboard'], ['.footer-account-entries a','#footer'],
 ['.tv-header-cart-link span','#draft'],
]) {
 test('signed-in buyers keep the edited draft when opening '+hash,async t=>{
  const {w,click,saved,updates}=draft(t,undefined,true);
  assert.equal(click(selector),false);
  assert.equal(updates(),1);
  assert.equal(w.location.hash,'');
  saved('3');
  await Promise.resolve();
  assert.equal(w.location.hash,hash);
 });
}

test('pending draft edits never delay signing out',t=>{
 const {click,updates}=draft(t,undefined,true);
 assert.equal(click('.is-out'),true);
 assert.equal(updates(),0);
});

test('a stale cart response leaves an editable quantity and the notice',async t=>{
 const {w,click,saved,doc}=draft(t);
 click('.linker-create-account');
 saved('1');
 await Promise.resolve();
 assert.equal(w.location.hash,'');
 assert.equal(doc.querySelector('.qty').value,'3');
 assert.equal(doc.querySelector('[role=status]').hidden,false);
});

test('invalid quantities and failed requests never send the visitor away',async t=>{
 const {w,qty,form,doc,click,updates}=draft(t);
 qty.value='-1';
 assert.equal(click('.linker-price-login'),false);
 assert.equal(updates(),0);
 qty.value='2';
 click('.linker-price-login');
 form.classList.remove('processing');
 await Promise.resolve();
 assert.equal(w.location.hash,'');
 assert.equal(doc.querySelector('[role=status]').hidden,false);
 assert.equal(updates(),1);
});

test('unchanged quantities and opening a new tab keep normal link behavior',t=>{
 const {click,qty,updates}=draft(t);
 assert.equal(click('.linker-price-login',{ctrlKey:true}),true);
 qty.value='1';
 assert.equal(click('.linker-create-account'),true);
 assert.equal(updates(),0);
});

test('an account click before the Woo cart script arrives waits and sends a single update',async t=>{
 let ready;
 const {w,doc,form,click,saved,updates}=draft(t,callback=>{ready=callback;});
 assert.equal(click('.linker-create-account'),false);
 assert.equal(updates(),0);
 assert.equal(w.location.hash,'');
 form.querySelector('[name="update_cart"]').disabled=true;
 form.querySelector('.qty').addEventListener('change',()=>{
  form.querySelector('[name="update_cart"]').disabled=false;
 });
 doc.dispatchEvent(new w.Event('DOMContentLoaded'));
 ready();
 assert.equal(updates(),1);
 saved('3');
 await Promise.resolve();
 assert.equal(w.location.hash,'#register');
 assert.equal(updates(),1);
});

test('the native proceed button submits the draft without waiting for the cart script',t=>{
 const {w,doc,form}=draft(t,()=>{});
 const proceed=doc.createElement('button');
 proceed.name='proceed';
 form.append(proceed);
 const event=new w.SubmitEvent('submit',{cancelable:true,submitter:proceed});
 assert.equal(form.dispatchEvent(event),true);
});

test('a draft success stays visible without taking focus from the account menu', t => {
 const dom = new JSDOM(`
  <button id="menu">My account</button>
  <div class="woocommerce-message" role="alert">Account message</div>
  <div id="tv-storefront-cart">
   <div class="woocommerce-message" role="alert">Solution added <a href="/cart/">View draft</a></div>
   <div class="woocommerce-message" role="alert">Draft updated</div>
   <div class="woocommerce-error" role="alert">Please check your quantities</div>
  </div>`, {runScripts:'outside-only',url:'https://example.test/cart/'});
 t.after(() => dom.window.close());
 const { document } = dom.window;
 document.querySelector('#menu').focus();
 dom.window.eval(script);
 const draft = document.querySelector('#tv-storefront-cart');
 assert.equal(draft.querySelectorAll('.woocommerce-message[role="status"]').length, 2);
 assert.equal(draft.querySelector('a').textContent, 'View draft');
 assert.equal(draft.querySelector('.woocommerce-error').role, 'alert');
 assert.equal(document.querySelector('body > .woocommerce-message').role, 'alert');
 assert.equal(document.activeElement.id, 'menu');
});

function edit({ w, qty }, value) {
 qty.value = value;
 qty.dispatchEvent(new w.Event('input', { bubbles: true }));
}

function leaving(w) {
 return !w.dispatchEvent(new w.Event('beforeunload', { cancelable: true }));
}

test('editing a draft saves the last quantity once without an account click', async t => {
 const page = draft(t);
 const { w, doc, updates, saved } = page;
 page.qty.focus();
 edit(page, '2');
 edit(page, '11');
 assert.equal(leaving(w), true);
 await new Promise(resolve => w.setTimeout(resolve, 900));
 assert.equal(updates(), 1);
 assert.equal(leaving(w), true);
 saved('11');
 await Promise.resolve();
 assert.equal(leaving(w), false);
 assert.equal(doc.querySelector('.qty').value, '11');
 assert.equal(doc.activeElement, doc.querySelector('.qty'));
 assert.equal(doc.querySelector('[data-inquiry-draft-pending]').hidden, true);
});

test('an account click during autosave resumes once after confirmation', async t => {
 const page = draft(t, undefined, true);
 edit(page, '4');
 await new Promise(resolve => page.w.setTimeout(resolve, 900));
 assert.equal(page.updates(), 1);
 assert.equal(page.click('.tv-b2b-acct-link span'), false);
 page.saved('4');
 await Promise.resolve();
 assert.equal(page.w.location.hash, '#dashboard');
 assert.equal(page.updates(), 1);
});

test('failed autosave leaves the typed quantity editable and warns before leaving', async t => {
 const page = draft(t);
 edit(page, '8');
 await new Promise(resolve => page.w.setTimeout(resolve, 900));
 page.form.classList.remove('processing');
 await Promise.resolve();
 assert.equal(page.updates(), 1);
 assert.equal(page.qty.value, '8');
 assert.equal(leaving(page.w), true);
 assert.equal(page.doc.querySelector('[data-inquiry-draft-pending]').hidden, false);
 page.click('.linker-create-account');
 assert.equal(page.updates(), 2);
 page.saved('8');
 await Promise.resolve();
 assert.equal(page.w.location.hash, '#register');
 assert.equal(leaving(page.w), false);
});

test('native proceed and sign out do not also autosave or prompt to leave', async t => {
 const first = draft(t);
 edit(first, '7');
 const proceed = first.doc.createElement('button');
 proceed.name = 'proceed';
 first.form.append(proceed);
 first.form.dispatchEvent(new first.w.SubmitEvent('submit', { cancelable: true, submitter: proceed }));
 const second = draft(t, undefined, true);
 edit(second, '5');
 assert.equal(second.click('.is-out'), true);
 assert.equal(leaving(first.w), false);
 assert.equal(leaving(second.w), false);
 await new Promise(resolve => first.w.setTimeout(resolve, 900));
 assert.equal(first.updates() + second.updates(), 0);
});

test('an immediate product link waits for the edit without a second update', async t => {
 const page = draft(t);
 const link = page.doc.createElement('a');
 link.href = '/product/solar/';
 page.doc.body.append(link);
 edit(page, '5');
 assert.equal(page.click('a[href="/product/solar/"]'), false);
 assert.equal(page.updates(), 1);
});

test('zero, invalid or reverted input never silently removes or updates a line', async t => {
 const pages = ['0', '-1', '1'].map(value => {
  const page = draft(t);
  edit(page, value);
  return page;
 });
 await new Promise(resolve => pages[0].w.setTimeout(resolve, 900));
 assert.deepEqual(pages.map(page => page.updates()), [0, 0, 0]);
 assert.deepEqual(pages.map(page => leaving(page.w)), [true, true, false]);
});

for (const surface of ['draft', 'inquiry']) {
 test(surface+': save a different row before Woo removes the selected item',async t=>{
  const {doc,form,click,saved,updates}=draft(t,undefined,false,surface);
  form.insertAdjacentHTML('beforeend',`
   <div class="product-remove"><a href="?remove_item=line">First</a></div>
   <input class="qty" name="cart[second][qty]" type="number" value="1">
   <div class="product-remove"><a href="?remove_item=second"><span>Remove</span></a></div>`);
  const removals=[];
  // Like Woo, a delegated listener runs even when the default navigation was prevented.
  doc.addEventListener('click',event=>{
   const link=event.target.closest('.product-remove a');
   if(!link)return;
   event.preventDefault();
   removals.push(link.getAttribute('href'));
  });
  click('.product-remove span');
  assert.equal(updates(),1);
  assert.deepEqual(removals,[]);
  saved('3');
  doc.querySelector('.product-remove span').closest('a').href='?remove_item=second&nonce=fresh';
  await Promise.resolve();
  assert.deepEqual(removals,['?remove_item=second&nonce=fresh']);
  assert.equal(updates(),1);
 });
}

test('a rejected quantity edit cannot trigger the queued removal',async t=>{
 const {doc,form,click,saved,updates}=draft(t);
 form.insertAdjacentHTML('beforeend','<div class="product-remove"><a href="?remove_item=second">Remove</a></div>');
 let removals=0;
 doc.addEventListener('click',event=>{
  if(!event.target.closest('.product-remove a'))return;
  event.preventDefault();
  removals++;
 });
 click('.product-remove a');
 assert.equal(updates(),1);
 saved('1');
 await Promise.resolve();
 assert.equal(removals,0);
 assert.equal(doc.querySelector('input.qty').value,'3');
 assert.equal(doc.querySelector('[data-inquiry-draft-pending]').hidden,false);
});

for (const locked of ['', 'data-linker-retry-pending="true"', 'name="linker_report_transfer"', 'name="linker_planner_handoff_id"']) {
 test('Woo updates only an editable inquiry binding: '+(locked||'new inquiry'),async t=>{
  const dom=new JSDOM(`<div class="linker-inquiry">
   <form class="linker-inquiry-form">
    <input type="hidden" name="linker_draft_hash" value="original">
    <input type="hidden" ${locked}>
   </form>
   <form class="woocommerce-cart-form">
    <input type="hidden" data-inquiry-draft-hash value="initial">
   </form>
  </div>`,{runScripts:'outside-only',url:'https://example.test/proforma-request/'});
  const w=dom.window;
  t.after(()=>w.close());
  w.eval(script);
  const binding=w.document.querySelector('[name="linker_draft_hash"]');
  assert.equal(binding.value,'original');
  const form=w.document.querySelector('.woocommerce-cart-form');
  const replacement=form.cloneNode(true);
  replacement.querySelector('input').value='updated';
  form.replaceWith(replacement);
  await Promise.resolve();
  assert.equal(binding.value,locked?'original':'updated');
 });
}
