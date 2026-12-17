import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {createRequire} from 'node:module';
import {test} from 'node:test';
const require=createRequire(import.meta.url);
const {JSDOM}=require('../../../linker-tools/node_modules/jsdom');
const script=['draft-quantities', 'account-ui'].map(name => readFileSync(new URL('../../assets/' + name + '.js', import.meta.url), 'utf8')).join('\n');

function account(){
 const dom=new JSDOM(`<div class="linker-auth"><form method="post" id="signin" novalidate>
 <input type="text" name="username" required>
 <button type="submit" name="login">Log in</button>
 </form></div>`,{runScripts:'outside-only'});
 dom.window.eval(script);
 return dom.window;
}

function resetForm(){
 const dom=new JSDOM(`<div class="linker-auth"><form method="post" class="woocommerce-ResetPassword lost_reset_password">
 <input type="password" id="password_1" name="password_1" required>
 <input type="password" id="password_2" name="password_2" required>
 <span class="linker-auth-error" id="linker-reset-mismatch" data-password-mismatch role="alert" hidden>mismatch</span>
 <button type="submit">Save</button>
 </form></div>`,{runScripts:'outside-only'});
 dom.window.eval(script);
 return dom.window;
}

function submit(form){
 const event=form.ownerDocument.createEvent('Event');
 event.initEvent('submit',true,true);
 form.dispatchEvent(event);
 return event;
}

test('a submitted account form marks its button as loading, and never disables it',()=>{
 const win=account();
 const button=win.document.querySelector('button[type="submit"]');
 win.document.querySelector('[name="username"]').value='maria@muster-solar.de';
 submit(win.document.getElementById('signin'));
 assert.equal(button.classList.contains('is-loading'),true);
 assert.equal(button.getAttribute('aria-busy'),'true');
 // WooCommerce reads the pressed button's own name and value, and a disabled
 // control is left out of the submission.
 assert.equal(button.disabled,false);
});

test('an in-flight submit stays blocked until the browser restores the document',()=>{
 const win=account();
 const form=win.document.getElementById('signin');
 form.querySelector('[name="username"]').value='maria@muster-solar.de';
 const first=submit(form);
 assert.equal(first.defaultPrevented,false);
 win.dispatchEvent(new win.PageTransitionEvent('pageshow',{persisted:false}));
 const second=submit(form);
 assert.equal(second.defaultPrevented,true);
 assert.equal(form.dataset.accountState,'submitting');
 const button=form.querySelector('button[type="submit"]');
 win.dispatchEvent(new win.PageTransitionEvent('pageshow',{persisted:true}));
 assert.equal(form.dataset.accountState,undefined,'the restored page has no in-flight request');
 assert.equal(button.classList.contains('is-loading'),false);
 assert.equal(button.hasAttribute('aria-busy'),false);
 assert.equal(form.querySelector('[name="username"]').value,'maria@muster-solar.de');
 assert.equal(submit(form).defaultPrevented,false,'the restored form can submit again');
});

test('a prevented native submit leaves the account form ready for a retry',()=>{
 const win=account();
 const form=win.document.getElementById('signin');
 form.querySelector('[name="username"]').value='fixture@example.test';
 win.addEventListener('submit', event=>event.preventDefault(), {capture:true,once:true});
 assert.equal(submit(form).defaultPrevented,true);
 assert.equal(form.dataset.accountState,undefined);
 assert.equal(submit(form).defaultPrevented,false);
 assert.equal(form.dataset.accountState,'submitting');
 win.close();
});

test('a native Woo novalidate form reports missing fields and stays on the page',()=>{
 const win=account();
 const button=win.document.querySelector('button[type="submit"]');
 const form=win.document.getElementById('signin');
 // jsdom reports an empty required field as invalid, the same as the browser.
 assert.equal(form.checkValidity(),false);
 assert.equal(form.noValidate,true,'Woo delegates its login validation to the submit path');
 let reported=false;
 form.reportValidity=()=>{reported=true;return false;};
 const event=submit(form);
 assert.equal(event.defaultPrevented,true,'invalid novalidate forms must not reach the server');
 assert.equal(reported,true,'the customer must be directed to the missing field');
 assert.equal(form.dataset.accountState,undefined);
 assert.equal(button.classList.contains('is-loading'),false);
});

test('two different passwords keep the form on the page and name the mismatch',()=>{
 const win=resetForm();
 const form=win.document.querySelector('form');
 form.querySelector('#password_1').value='Muster-Solar-2026';
 form.querySelector('#password_2').value='Muster-Solar-2025';
 const event=submit(form);
 assert.equal(event.defaultPrevented,true);
 const error=win.document.getElementById('linker-reset-mismatch');
 assert.equal(error.hidden,false);
 assert.equal(form.querySelector('#password_2').getAttribute('aria-invalid'),'true');
 assert.equal(form.querySelector('#password_2').getAttribute('aria-describedby'),'linker-reset-mismatch');
 assert.equal(form.querySelector('button[type="submit"]').classList.contains('is-loading'),false);
});

test('a blocked mismatch clears the disabled state WooCommerce\'s own script leaves',async()=>{
 const win=resetForm();
 const form=win.document.querySelector('form');
 const button=form.querySelector('button[type="submit"]');
 // WooCommerce's own frontend/lost-password.js disables the reset form's
 // button on every submit, assuming the page is leaving.
 form.addEventListener('submit',()=>{button.disabled=true;});
 form.querySelector('#password_1').value='Muster-Solar-2026';
 form.querySelector('#password_2').value='Muster-Solar-2025';
 const event=submit(form);
 assert.equal(event.defaultPrevented,true);
 assert.equal(button.disabled,true,'the third-party handler ran after this file');
 await new Promise((resolve)=>win.setTimeout(resolve,0));
 assert.equal(button.disabled,false,'the corrected attempt can post again');
});

test('the mismatch line follows the typing and clears when they agree',()=>{
 const win=resetForm();
 const first=win.document.querySelector('#password_1');
 const second=win.document.querySelector('#password_2');
 const error=win.document.getElementById('linker-reset-mismatch');
 first.value='Muster-Solar-2026';
 second.value='Muster-Solar-2025';
 second.dispatchEvent(new win.Event('input',{bubbles:true}));
 assert.equal(error.hidden,false);
 second.value='Muster-Solar-2026';
 second.dispatchEvent(new win.Event('input',{bubbles:true}));
 assert.equal(error.hidden,true);
 assert.equal(second.hasAttribute('aria-invalid'),false);
});

test('agreeing passwords post and a cached return restores only the submitted reset button',()=>{
 const win=resetForm();
 const form=win.document.querySelector('form');
 const button=form.querySelector('button[type="submit"]');
 const unrelated=win.document.createElement('button');
 unrelated.type='button';
 unrelated.disabled=true;
 form.append(unrelated);
 form.addEventListener('submit',()=>{button.disabled=true;});
 form.querySelector('#password_1').value='Muster-Solar-2026';
 form.querySelector('#password_2').value='Muster-Solar-2026';
 const event=submit(form);
 assert.equal(event.defaultPrevented,false);
 assert.equal(button.classList.contains('is-loading'),true);
 assert.equal(button.disabled,true,'native Woo disables the reset button while posting');
 win.dispatchEvent(new win.PageTransitionEvent('pageshow',{persisted:true}));
 assert.equal(button.disabled,false,'only the previously enabled submitted button is restored');
 assert.equal(button.classList.contains('is-loading'),false);
 assert.equal(unrelated.disabled,true,'other disabled controls stay disabled');
 assert.equal(form.querySelector('#password_1').value,'Muster-Solar-2026');
 assert.equal(submit(form).defaultPrevented,false);
});

function inquiryDraft({saved=[],context='same-auth-session',nonce='first-nonce-tick',retained=false,retry='',storageUnavailable=false,closed=false,defaultName='',defaultEmail='',jquery,storageConsent=true,accesses}={}){
 const dom=new JSDOM(`<div class="linker-inquiry">
 <form class="linker-inquiry-form" data-inquiry-context="${context}"><input type="hidden" name="linker_inquiry_nonce" value="${nonce}"><input type="hidden" name="linker_inquiry_retained" value="${retained?'1':'0'}"><input type="hidden" name="linker_inquiry_retry" value="${retry}">
 <textarea name="message"></textarea><details class="linker-inquiry-details" ${closed?'':'open'}><summary><small>${defaultName} · ${defaultEmail}</small></summary><input name="name" value="${defaultName}"><input name="email" type="email" value="${defaultEmail}"><input name="company"></details><input type="checkbox" name="consent">
 <p data-inquiry-draft-pending hidden role="status">Update the solution draft before sending your inquiry.</p>
 <p data-inquiry-retention-error hidden role="alert" tabindex="-1">Your browser could not keep your entries.</p>
 <button type="submit">Send inquiry</button></form>
 <aside><form class="woocommerce-cart-form"><input class="qty" name="cart[line][qty]" type="number" min="0" step="1" value="1"><button type="submit" name="update_cart">Update solution draft</button></form>
 <a data-inquiry-edit href="/cart/">Edit solution draft</a></aside></div><nav><a lang="de" href="/de/proforma-anfrage/">DE</a></nav>`,{runScripts:'outside-only',url:'https://example.test/proforma-request/'});
 const win=dom.window;
 if(storageConsent !== null) win.linkerFunctionalConsent=()=>storageConsent;
 if(accesses) Object.defineProperty(win,'sessionStorage',{get(){accesses.push('storage');throw new Error('Blocked');}});
 if(jquery) win.jQuery=jquery;
 for(const [key,value] of saved)win.sessionStorage.setItem(key,value);
 if(storageUnavailable)Object.defineProperty(win,'sessionStorage',{get(){throw new Error('Storage unavailable');}});
 win.eval(script);
 const form=win.document.querySelector('.linker-inquiry-form');
 return {win,form,draft:win.document.querySelector('.woocommerce-cart-form'),send:form.querySelector('button'),field:(name)=>form.querySelector(`[name="${name}"]`)};
}

test('undecided and declined visitors can edit in a new tab without touching inquiry storage',()=>{
 for(const storageConsent of [null,false]){
  const accesses=[];
  const {win,field,form}=inquiryDraft({storageConsent,accesses});
  field('message').value='Private draft';
  win.document.addEventListener('click', event=>event.preventDefault());
  const link=win.document.querySelector('[data-inquiry-edit]');
  link.click();
  assert.equal(link.target,'_blank');
  assert.equal(link.relList.contains('noopener'),true);
  assert.equal(field('message').value,'Private draft');
  assert.equal(submit(form).defaultPrevented,false);
  assert.deepEqual(accesses,[]);
  win.close();
 }
});

test('account and confirmation pages do not inspect or clear drafts without consent',()=>{
 const dom=new JSDOM('<div class="linker-account"></div><div class="linker-inquiry-success" data-linker-received-request="one"></div>',{runScripts:'outside-only'});
 let reads=0;
 Object.defineProperty(dom.window,'sessionStorage',{get(){reads++;throw Error('blocked');}});
 dom.window.eval(script);
 dom.window.dispatchEvent(new dom.window.PageTransitionEvent('pageshow',{persisted:true}));
 assert.equal(reads,0);
 dom.window.close();
});

test('a draft update before Woo binds runs once after ready and keeps the unsent inquiry', () => {
 let ready;
 const {win, draft, field} = inquiryDraft({jquery: callback => { ready = callback; }});
 const quantity = draft.querySelector('.qty');
 const update = draft.querySelector('[name="update_cart"]');
 field('message').value = 'Keep my project note.';
 quantity.value = '2';
 assert.equal(submit(draft).defaultPrevented, true);
 update.disabled = true;
 quantity.addEventListener('change', () => { update.disabled = false; });
 const updates = [];
 draft.addEventListener('submit', event => {
  event.preventDefault();
  updates.push([event.submitter.name, quantity.value]);
 });
 win.document.dispatchEvent(new win.Event('DOMContentLoaded'));
 ready();
 assert.deepEqual(updates, [['update_cart', '2']]);
 assert.equal(field('message').value, 'Keep my project note.');
});

test('a valid edit submits the native update once, then sends the inquiry once after Woo confirms the quantity', async () => {
 const {win, form, draft, send} = inquiryDraft();
 const quantity = draft.querySelector('.qty');
 quantity.value = '3';
 quantity.dispatchEvent(new win.Event('input', {bubbles:true}));
 assert.equal(send.disabled, false);
 const updates = [];
 draft.addEventListener('submit', event => {
  event.preventDefault();
  updates.push([event.submitter.name, new win.FormData(draft).get(quantity.name)]);
  draft.classList.add('processing');
 });
 let inquiries = 0;
 form.addEventListener('submit', event => {
  if (!event.defaultPrevented) inquiries++;
  event.preventDefault();
 });
 send.click();
 submit(form);
 assert.deepEqual(updates, [['update_cart', '3']]);
 assert.equal(inquiries, 0);
 const replacement = draft.cloneNode(true);
 replacement.classList.remove('processing');
 replacement.querySelector('.qty').defaultValue = '3';
 draft.replaceWith(replacement);
 await Promise.resolve();
 assert.equal(inquiries, 1);
 submit(form);
 assert.equal(inquiries, 1);
 win.close();
});

test('the native continue button is available except while a Woo draft update is in flight', async () => {
 const dom=new JSDOM('<div id="tv-storefront-cart"><form id="cart" class="woocommerce-cart-form"><input class="qty" name="cart[item][qty]" type="number" value="1"></form><div class="wc-proceed-to-checkout"><button form="cart" type="submit" name="proceed" value="1">Continue</button></div></div>',{runScripts:'outside-only'});
 const win=dom.window,form=win.document.querySelector('form'),button=win.document.querySelector('[name=proceed]');
 win.eval(script);
 const submitted=[];
 form.addEventListener('submit',event=>{event.preventDefault();submitted.push(new win.FormData(form,event.submitter).get('proceed'));});
 form.classList.add('processing');await Promise.resolve();
 assert.equal(button.disabled,true);
 form.classList.remove('processing');await Promise.resolve();
 button.click();
 assert.deepEqual(submitted,['1']);win.close();
});

test('Woo rejection retains the edit and inquiry entries for a retry from Send', async () => {
 const {win, form, draft, field, send} = inquiryDraft();
 field('message').value = 'Please quote these units.';
 const updates = [];
 let inquiries = 0;
 win.document.addEventListener('submit', event => {
  if (event.target.matches('.woocommerce-cart-form')) {
   updates.push(new win.FormData(event.target).get('cart[line][qty]'));
   event.target.classList.add('processing');
  } else if (!event.defaultPrevented) inquiries++;
  event.preventDefault();
 });
 draft.querySelector('.qty').value = '4';
 send.click();
 const replacement = draft.cloneNode(true);
 replacement.classList.remove('processing');
 replacement.querySelector('.qty').value = '1';
 draft.replaceWith(replacement);
 await Promise.resolve();
 assert.equal(inquiries, 0);
 assert.equal(replacement.querySelector('.qty').value, '4');
 assert.equal(form.querySelector('[data-inquiry-draft-pending]').hidden, false);
 send.click();
 assert.deepEqual(updates, ['4', '4']);
 replacement.classList.remove('processing');
 await Promise.resolve();
 assert.equal(inquiries, 0, 'a transport failure must leave the inquiry on screen');
 assert.equal(send.disabled, false);
 assert.equal(field('message').value, 'Please quote these units.');
 win.close();
});

test('changing a quantity during draft verification cancels the earlier Send intent', async () => {
 const {win, form, draft, send} = inquiryDraft();
 const qty = draft.querySelector('.qty');
 draft.addEventListener('submit', event => event.preventDefault());
 let inquiries = 0;
 form.addEventListener('submit', event => { if (!event.defaultPrevented) inquiries++; event.preventDefault(); });
 qty.value = '3';
 send.click();
 qty.value = '4';
 qty.dispatchEvent(new win.Event('input', {bubbles:true}));
 const replacement = draft.cloneNode(true);
 replacement.querySelector('.qty').defaultValue = '3';
 replacement.querySelector('.qty').value = '3';
 draft.replaceWith(replacement);
 await Promise.resolve();
 assert.equal(inquiries, 0);
 assert.equal(replacement.querySelector('.qty').value, '4');
 win.close();
});

test('reverting a quantity while verification is pending still waits for Woo readback', async () => {
 const {win, form, draft, send} = inquiryDraft();
 const qty = draft.querySelector('.qty');
 let updates = 0, inquiries = 0;
 draft.addEventListener('submit', event => { updates++; event.preventDefault(); });
 form.addEventListener('submit', event => { if (!event.defaultPrevented) inquiries++; event.preventDefault(); });
 qty.value = '3';
 send.click();
 send.click();
 qty.value = '1';
 submit(form);
 assert.equal(inquiries, 0);
 assert.equal(updates, 1);
 const widget = win.document.createElement('div');
 draft.append(widget);
 widget.dispatchEvent(new win.CustomEvent('linker:protection', {bubbles:true, detail:{action:'draft_write', state:'failed'}}));
 qty.value = '2';
 send.click();
 assert.equal(updates, 2, 'the customer can retry after a failed challenge');
 win.close();
});

test('the final native inquiry submission is marked in flight', () => {
 const {win, form} = inquiryDraft();
 assert.equal(submit(form).defaultPrevented, false);
 assert.equal(submit(form).defaultPrevented, true);
 win.close();
});

test('editing the draft preserves fields once across nonce ticks, within the authentication context',()=>{
 const first=inquiryDraft();
 const values={name:'Local UX Check',email:'draft-ux@example.test',company:'Local fixture',message:'Quotes "A" & B.\nPath \\keep\\text.'};
 for(const [name,value] of Object.entries(values))first.field(name).value=value;
 first.field('consent').checked=true;
 first.win.document.addEventListener('click',event=>event.preventDefault());
 first.win.document.querySelector('[data-inquiry-edit]').click();
 const saved=Object.entries(first.win.sessionStorage);
 const returned=inquiryDraft({saved,nonce:'next-nonce-tick',closed:true,defaultName:'Account name',defaultEmail:'account@example.test'});
 for(const [name,value] of Object.entries(values))assert.equal(returned.field(name).value,value);
 assert.equal(returned.field('consent').checked,true);
 assert.equal(returned.field('linker_inquiry_retained').value,'1','the existing Genie handoff must not replace retained empty entries');
 assert.equal(returned.form.querySelector('details').open,true,'changed reply details must be visible');
 assert.equal(returned.form.querySelector('summary small').textContent,'Local UX Check · draft-ux@example.test');
 assert.equal(returned.win.sessionStorage.length,0,'the bridge is consumed on return');
 const different=inquiryDraft({saved,context:'different-auth-session'});
 assert.equal(different.field('message').value,'','another authenticated context must not inherit a message');
 assert.equal(different.win.sessionStorage.length,0);
 const serverRetained=inquiryDraft({saved,retained:true});
 assert.equal(serverRetained.field('message').value,'','server-retained error fields take precedence');
 returned.field('message').value='Keep this when changing language';
 returned.win.document.addEventListener('click',event=>event.preventDefault());
 returned.win.document.querySelector('a[lang]').click();
 const translated=inquiryDraft({saved:Object.entries(returned.win.sessionStorage)});
 assert.equal(translated.field('message').value,'Keep this when changing language');
});

test('unavailable tab storage keeps the inquiry open and explains the edit failure',()=>{
 const current=inquiryDraft({storageUnavailable:true});
 current.field('message').value='Do not lose this message';
 let prevented=false;
 current.win.document.addEventListener('click',event=>{prevented=event.defaultPrevented;event.preventDefault();});
 current.win.document.querySelector('[data-inquiry-edit]').click();
 assert.equal(prevented,true,'navigation must stop when filled entries cannot be kept');
 assert.equal(current.form.querySelector('[data-inquiry-retention-error]').hidden,false);
 assert.equal(current.field('message').value,'Do not lose this message');
});

test('a failed preliminary inquiry carries only its opaque recovery handle when changing language or returning from the draft',()=>{
 const retry='8b76248c-c5f3-426f-8c57-e01084d4d345';
 const {win,field}=inquiryDraft({retry,retained:true});
 field('message').value='Customer message kept out of the link';
 win.document.addEventListener('click',event=>event.preventDefault());
 for(const selector of ['a[lang]','[data-inquiry-edit]']){
  const link=win.document.querySelector(selector);
  link.click();
  assert.equal(new URL(link.href).search,`?linker_inquiry_retry=${retry}`);
 }
 win.close();
});

// Public inquiries use the same in-flight submission protection as account forms.
test('a public inquiry cannot submit twice while navigation is in flight',()=>{
 const dom=new JSDOM(`<div class="linker-inquiry"><form class="linker-inquiry-form"><input name="name" value="Maria" required><button type="submit">Send inquiry</button></form></div>`,{runScripts:'outside-only'});
 dom.window.eval(script);
 const form=dom.window.document.querySelector('form');
 assert.equal(submit(form).defaultPrevented,false);
 assert.equal(submit(form).defaultPrevented,true);
 assert.equal(form.querySelector('button').getAttribute('aria-busy'),'true');
});

// ── The two-step register card (ticket #225) ──────────────────────────────
const registerMarkup=()=>`<div class="linker-auth"><section class="linker-auth-register"><form method="post" data-linker-register data-active-step="1">
 <div data-progress hidden role="progressbar" aria-valuemin="1" aria-valuemax="2" aria-valuenow="1" aria-label="Registration step"><span data-progress-segment="1"></span><span data-progress-segment="2"></span></div>
 <p data-stepnote="1" hidden>step one</p><p data-stepnote="2" hidden>step two</p>
 <div data-pane="1">
  <div class="form-row validate-required"><input name="billing_company" aria-required="true"></div>
  <div class="form-row validate-required">
   <input type="radio" name="linker_customer_role" value="installer" aria-required="true"><label class="radio">Electrical installer</label>
   <input type="radio" name="linker_customer_role" value="epc" aria-required="true"><label class="radio">EPC contractor &amp; system integrator</label>
   <input type="radio" name="linker_customer_role" value="ci_operator" aria-required="true"><label class="radio">Commercial &amp; industrial operator</label>
  </div>
  <div class="form-row validate-required"><select name="billing_country" aria-required="true"><option value="DE">Germany</option><option value="AT">Austria</option></select></div>
  <div class="form-row"><input name="linker_company_website"></div>
  <div class="form-row"><input name="billing_vat_id"></div>
  <p data-oneof-error hidden>one of them</p>
  <p data-client-error hidden>complete the fields</p>
  <button type="button" data-next hidden>Continue</button>
 </div>
 <div data-pane="2">
  <div class="form-row validate-required"><input name="billing_first_name" aria-required="true"></div>
  <input type="email" name="email" required>
  <button type="submit" name="register">Register</button>
  <button type="button" data-back hidden>Back</button>
 </div>
</form><template data-registration-confirmation><h2 data-registration-confirmation-heading>Under review</h2><p role="status" tabindex="-1"></p><a href="/my-account/">My account</a></template></section></div>`;

function registerForm(){
 const dom=new JSDOM(registerMarkup(),{runScripts:'outside-only'});
 dom.window.eval(script);
 const form=dom.window.document.querySelector('form');
 const field=(name)=>form.querySelector(`[name="${name}"]`);
 return {win:dom.window,form,field};
}

function completeCompany(form,{site='example.com',vat=''}={}){
 form.querySelector('[name="billing_company"]').value='Solarbau GmbH';
 form.querySelector('[name="linker_customer_role"][value="installer"]').checked=true;
 form.querySelector('[name="billing_country"]').value='DE';
 form.querySelector('[name="linker_company_website"]').value=site;
 form.querySelector('[name="billing_vat_id"]').value=vat;
}

test('the register card opens on the company step and disables the hidden sign-in step',()=>{
 const {form,field}=registerForm();
 assert.equal(form.classList.contains('is-split'),true);
 assert.equal(form.dataset.activeStep,'1');
 assert.equal(form.querySelector('[data-stepnote="1"]').hidden,false);
 assert.equal(form.querySelector('[data-stepnote="2"]').hidden,true);
 assert.equal(form.querySelector('[data-progress]').hidden,false);
 assert.equal(form.querySelector('[data-progress]').getAttribute('role'),'progressbar');
 assert.equal(form.querySelector('[data-progress]').getAttribute('aria-valuenow'),'1');
 assert.equal(form.querySelector('[data-next]').hidden,false);
 assert.equal(form.querySelector('[data-back]').hidden,true);
 assert.equal(field('billing_company').disabled,false);
 assert.equal(field('billing_first_name').disabled,true);
 assert.equal(field('email').disabled,true);
 assert.equal(form.querySelector('button[type="submit"]').disabled,true);
});

test('continue refuses an incomplete company step and names the missing verification value',()=>{
 const {form}=registerForm();
 form.querySelector('[data-next]').click();
 assert.equal(form.dataset.activeStep,'1');
 assert.equal(form.querySelector('[data-client-error]').hidden,false);
 assert.equal(form.querySelector('[data-oneof-error]').hidden,false);
 assert.equal(form.querySelector('[name="billing_company"]').getAttribute('aria-invalid'),'true');
 assert.equal(form.querySelector('[name="linker_customer_role"]').getAttribute('aria-invalid'),'true');
 // Germany is preselected, so the country is never empty on the card.
 assert.equal(form.querySelector('[name="billing_country"]').getAttribute('aria-invalid'),null);
});

test('an empty verification pair shows just the group error and focuses the company website',()=>{
 const {win,form,field}=registerForm();
 completeCompany(form,{site:'',vat:''});
 form.querySelector('[data-next]').click();
 assert.equal(form.querySelector('[data-oneof-error]').hidden,false);
 assert.equal(form.querySelector('[data-client-error]').hidden,true);
 assert.equal(win.document.activeElement,field('linker_company_website'));
 assert.equal(form.dataset.activeStep,'1');
 win.close();
});

test('a complete company step opens the sign-in step and enables its controls',()=>{
 const {win,form,field}=registerForm();
 completeCompany(form);
 form.querySelector('[data-next]').click();
 assert.equal(form.dataset.activeStep,'2');
 assert.equal(form.querySelector('[data-stepnote="2"]').hidden,false);
 assert.equal(form.querySelector('[data-stepnote="1"]').hidden,true);
 assert.equal(form.querySelector('[data-progress]').getAttribute('aria-valuenow'),'2');
 assert.equal(form.querySelector('[data-progress-segment="2"]').classList.contains('is-on'),true);
 assert.equal(form.querySelector('[data-next]').hidden,true);
 assert.equal(form.querySelector('[data-back]').hidden,false);
 assert.equal(field('billing_first_name').disabled,false);
 assert.equal(field('email').disabled,false);
 assert.equal(form.querySelector('button[type="submit"]').disabled,false);
 assert.equal(win.document.activeElement,field('billing_first_name'));
});

test('back returns to the company step and disables the sign-in controls again',()=>{
 const {form,field}=registerForm();
 const widget=form.ownerDocument.createElement('div');
 widget.dataset.linkerTurnstile='registration';
 widget.innerHTML='<button type="button">Try again</button>';
 form.querySelector('[data-pane="2"]').append(widget);
 completeCompany(form);
 form.querySelector('[data-next]').click();
 form.querySelector('[data-back]').click();
 assert.equal(widget.querySelector('button').disabled,false);
 assert.equal(form.dataset.activeStep,'1');
 assert.equal(field('email').disabled,true);
 assert.equal(form.querySelector('[data-back]').hidden,true);
});

test('submitting on the company step opens the sign-in step instead of posting',()=>{
 const {form}=registerForm();
 completeCompany(form);
 const event=submit(form);
 assert.equal(event.defaultPrevented,true);
 assert.equal(form.dataset.activeStep,'2');
 assert.equal(form.dataset.accountState,undefined);
});

test('a malformed website keeps the company step open; a VAT ID alone satisfies the pair',()=>{
 const bad=registerForm();
 completeCompany(bad.form,{site:'not a site'});
 bad.form.querySelector('[data-next]').click();
 assert.equal(bad.form.dataset.activeStep,'1');
 assert.equal(bad.field('linker_company_website').getAttribute('aria-invalid'),'true');

 const vatOnly=registerForm();
 completeCompany(vatOnly.form,{site:'',vat:'DE143454214'});
 vatOnly.form.querySelector('[data-next]').click();
 assert.equal(vatOnly.form.dataset.activeStep,'2');
});

// Real company sites live under multi-label hosts (www.example.com,
// company.jimdosite.com); only single-label hosts stay refused (the server's
// Website::valid() rejects them too — a public company site needs a TLD).
for(const [site,opens] of [
 ['www.example.com',true],
 ['company.jimdosite.com',true],
 ['https://www.example.com',true],
 ['example.com',true],
 ['localhost',false],
 ['example.c',false],
 ['ftp://example.com',false],
 ['not a site',false],
]){
 test(`website ${site} ${opens?'opens':'keeps'} the sign-in step`,()=>{
  const {form,field}=registerForm();
  completeCompany(form,{site});
  form.querySelector('[data-next]').click();
  assert.equal(form.dataset.activeStep,opens?'2':'1');
  assert.equal(field('linker_company_website').hasAttribute('aria-invalid'),!opens);
 });
}

for(const eventType of ['input','change']) for(const [name,value] of [['linker_company_website','example.test'],['billing_vat_id','DE123456789']]){
 test(`correcting ${name} by ${eventType} clears the empty alternative's stale error`,()=>{
  const {win,form,field}=registerForm();
  completeCompany(form,{site:'',vat:''});
  form.querySelector('[data-next]').click();
  assert.equal(field('linker_company_website').getAttribute('aria-invalid'),'true');
  assert.equal(field('billing_vat_id').getAttribute('aria-invalid'),'true');
  field(name).value=value;
  field(name).dispatchEvent(new win.Event(eventType,{bubbles:true}));
  for(const other of ['linker_company_website','billing_vat_id']) assert.equal(field(other).hasAttribute('aria-invalid'),false);
  form.querySelector('[data-next]').click();
  assert.equal(form.dataset.activeStep,'2');
  form.querySelector('[data-back]').click();
  for(const other of ['linker_company_website','billing_vat_id']) assert.equal(field(other).hasAttribute('aria-invalid'),false);
  assert.equal(field(name).value,value);
 });
}

test('revalidation clears proof errors even when corrected values have no input event',()=>{
 const {form,field}=registerForm();
 completeCompany(form,{site:'',vat:''});
 form.querySelector('[data-next]').click();
 completeCompany(form);
 form.querySelector('[data-next]').click();
 assert.equal(form.dataset.activeStep,'2');
 assert.equal(field('linker_company_website').hasAttribute('aria-invalid'),false);
 assert.equal(field('billing_vat_id').hasAttribute('aria-invalid'),false);
});

test('editing the website does not clear an untouched nonempty VAT error',()=>{
 const {win,field}=registerForm();
 field('billing_vat_id').value='existing invalid value';
 field('billing_vat_id').setAttribute('aria-invalid','true');
 field('linker_company_website').value='example.test';
 field('linker_company_website').dispatchEvent(new win.Event('input',{bubbles:true}));
 assert.equal(field('billing_vat_id').getAttribute('aria-invalid'),'true');
});

for(const short of [false,true]){
 test(`step changes retain native focus and ${short?'prioritize a short viewport':'show the step heading when it fits'}`,()=>{
  const dom=new JSDOM(registerMarkup().replace('<div class="linker-auth">','<div class="linker-auth"><h1 id="linker-auth-register-heading">Create account</h1>'),{runScripts:'outside-only'});
  const {window:win}=dom,form=win.document.querySelector('form'),heading=win.document.querySelector('h1');
  const calls=[];
  heading.scrollIntoView=(options)=>calls.push(options);
  heading.getBoundingClientRect=()=>({top:0,bottom:30});
  Object.defineProperty(win,'visualViewport',{value:{height:short?200:800},configurable:true});
  for(const name of ['billing_first_name','billing_company']) form.querySelector(`[name="${name}"]`).getBoundingClientRect=()=>({top:270,bottom:320});
  win.eval(script);
  assert.equal(calls.length,0,'initialization must not scroll');
  completeCompany(form);
  form.querySelector('[data-next]').click();
  assert.equal(win.document.activeElement,form.querySelector('[name="billing_first_name"]'));
  assert.equal(calls.length,short?0:1);
  form.querySelector('[data-back]').click();
  assert.equal(win.document.activeElement,form.querySelector('[name="billing_company"]'));
  assert.equal(calls.length,short?0:2);
  for(const options of calls) assert.equal(options.block,'start');
 });
}

test('a required row whose control lost aria-required is still checked',()=>{
 const dom=new JSDOM(`<div class="linker-auth"><form method="post" data-linker-register data-active-step="1">
  <div data-progress hidden><span data-progress-segment="1"></span><span data-progress-segment="2"></span></div>
  <div data-pane="1">
   <div class="form-row validate-required"><input name="billing_company"></div>
   <div class="form-row"><input name="linker_company_website"></div>
   <p data-oneof-error hidden>one of them</p>
   <p data-client-error hidden>complete the fields</p>
   <button type="button" data-next hidden>Continue</button>
  </div>
  <div data-pane="2"></div>
 </form></div>`,{runScripts:'outside-only'});
 dom.window.eval(script);
 const form=dom.window.document.querySelector('form');
 form.querySelector('[data-next]').click();
 assert.equal(form.dataset.activeStep,'1');
 assert.equal(form.querySelector('[name="billing_company"]').getAttribute('aria-invalid'),'true');
});

test('a pasted password triggers the strength meter before the field is left',()=>{
 const dom=new JSDOM(`<div class="linker-auth"><form method="post" data-linker-register data-active-step="1">
  <div data-pane="1"></div><div data-pane="2"><input type="password" id="reg_password" name="password"></div>
 </form></div>`,{runScripts:'outside-only'});
 dom.window.eval(script);
 const field=dom.window.document.getElementById('reg_password');
 let keyups=0;
 field.addEventListener('keyup',()=>{keyups+=1;});
 field.value='Muster-Solar-2026!';
 field.dispatchEvent(new dom.window.Event('input',{bubbles:true}));
 // WooCommerce's meter handler is a keyup listener; the synthetic event lets
 // it run while the visitor is still in the field, not on blur.
 assert.equal(keyups,1);
});



test('a registration without a challenge sends once and preserves input on a native refusal', async () => {
 const html=registerMarkup().replace('<button type="submit" name="register">','<input type="password" name="password"><p data-registration-error data-failure="Retry" hidden></p><button type="submit" name="register" value="Register">');
 const dom=new JSDOM(html,{runScripts:'outside-only',url:'https://shop.example.test/register/'});
 const win=dom.window;
 let calls=0;
 win.fetch=async(url,options)=>{
  calls++;
  assert.equal(options.body.has('cf-turnstile-response'),false);
  return {ok:true,redirected:false,text:async()=>'<ul class="woocommerce-error"><li>Invalid email</li></ul>'};
 };
 win.eval(script);
 const form=win.document.querySelector('form');
 completeCompany(form);
 form.querySelector('[data-next]').click();
 form.elements.email.value='x@y';
 form.elements.password.value='Local draft';
 const send=()=>form.dispatchEvent(new win.SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:form.querySelector('[name="register"]')}));
 send();send();
 await new Promise(resolve=>setImmediate(resolve));
 assert.equal(calls,1);
 assert.equal(form.querySelector('[data-registration-error]').textContent,'Invalid email');
 assert.equal(form.elements.password.value,'Local draft');
 assert.equal(form.dataset.accountState,undefined);
 win.close();
});

function delayedRegistration(t){
 t.mock.timers.enable({apis:['setTimeout']});
 const html=registerMarkup().replace('<button type="submit" name="register">',
  '<input type="password" name="password"><p data-registration-wait hidden role="status">Still waiting</p><p data-registration-error data-failure="Sign in to check" hidden></p><a href="/my-account/" data-registration-check hidden>Sign in</a><button type="submit" name="register" value="Register">');
 const {window:win}=new JSDOM(html,{runScripts:'outside-only',url:'https://shop.example.test/register/'});
 t.after(()=>win.close());
 const attempts=[];
 win.fetch=(_url,options)=>new Promise((respond)=>attempts.push({options,respond}));
 win.eval(script);
 const form=win.document.querySelector('form');
 completeCompany(form);
 form.querySelector('[data-next]').click();
 form.elements.email.value='test@example.test';
 form.elements.password.value='Stay here';
 const button=form.querySelector('[name=register]');
 return {win,form,button,attempts,wait:form.querySelector('[data-registration-wait]'),error:form.querySelector('[data-registration-error]'),signin:form.querySelector('[data-registration-check]'),post:()=>form.requestSubmit(button)};
}

test('a slow registration shows progress and lets the buyer check their account without reposting',async(t)=>{
 const {form,button,attempts,wait,error,signin,post}=delayedRegistration(t);
 post();
 assert.equal(wait.hidden,true);
 t.mock.timers.tick(5000);
 assert.equal(wait.hidden,false);
 assert.equal(button.getAttribute('aria-busy'),'true');
 post();
 t.mock.timers.tick(25000);
 await new Promise(resolve=>setImmediate(resolve));
 assert.equal(attempts.length,1);
 assert.equal(attempts[0].options.signal.aborted,true);
 assert.equal(wait.hidden,true);
 assert.equal(error.textContent,'Sign in to check');
 assert.equal(signin.hidden,false);
 assert.equal(form.elements.email.value,'test@example.test');
 assert.equal(form.elements.password.value,'Stay here');
 assert.equal(button.hasAttribute('aria-busy'),false);
 assert.equal(form.dataset.accountState,undefined);
 post();
 assert.equal(attempts.length,2);
 assert.equal(signin.hidden,true);
 attempts[0].respond({ok:true,text:async()=>'<div class="woocommerce-message">Account created</div>'});
 attempts[1].respond({ok:true,text:async()=>'<div class="woocommerce-error">Check your details</div>'});
 await new Promise(resolve=>setImmediate(resolve));
 assert.equal(form.isConnected,true);
 assert.equal(error.textContent,'Check your details');
 assert.equal(signin.hidden,true);
});

for(const interrupted of ['the deadline expires','the page goes into history']){
 test('registration cannot confirm a late response body after '+interrupted,async(t)=>{
  const {win,form,button,attempts,wait,error,signin,post}=delayedRegistration(t);
  post();
  let finishBody;
  attempts[0].respond({ok:true,text:()=>new Promise(resolve=>{finishBody=resolve;})});
  await new Promise(resolve=>setImmediate(resolve));
  t.mock.timers.tick(5000);
  assert.equal(wait.hidden,false);
  if(interrupted==='the page goes into history'){
   win.dispatchEvent(new win.PageTransitionEvent('pagehide',{persisted:true}));
   win.dispatchEvent(new win.PageTransitionEvent('pageshow',{persisted:true}));
  }else{
   t.mock.timers.tick(20000);
  }
  assert.equal(attempts[0].options.signal.aborted,true);
  assert.equal(signin.hidden,false);
  assert.equal(wait.hidden,true);
  assert.equal(button.hasAttribute('aria-busy'),false);
  assert.equal(form.querySelector('[data-back]').disabled,false);
  finishBody('<div class="woocommerce-message">Account created</div>');
  await new Promise(resolve=>setImmediate(resolve));
  assert.equal(form.isConnected,true);
  assert.equal(error.textContent,'Sign in to check');
  assert.equal(attempts.length,1);
 });
}

async function registrationResponse(responseHtml){
 const html=registerMarkup().replace('<button type="submit" name="register">','<input type="password" name="password"><div data-linker-turnstile="registration"></div><input name="cf-turnstile-response" value="test-token"><p data-registration-error data-failure="Retry" hidden></p><button type="submit" name="register" value="Register">');
 const dom=new JSDOM(html,{runScripts:'outside-only',url:'https://shop.example.test/register/'});
 const win=dom.window;
 let submitted;
 let attempts=0;
 let refreshes=0;
 win.fetch=async(url,options)=>{
  attempts++;
  submitted=options.body;
  return {ok:true,redirected:false,text:async()=>responseHtml};
 };
 win.linkerTurnstile={refresh:()=>{refreshes++;}};
 win.eval(script);
 const form=win.document.querySelector('form');
 completeCompany(form);
 form.querySelector('[data-next]').click();
 form.elements.email.value='installer@example.test';
 form.elements.password.value='Local-only draft';
 const button=form.querySelector('[name="register"]');
 // Reject a stale hidden proof during capture, then replay with a fresh proof.
 const proof=form.querySelector('[name="cf-turnstile-response"]');
 proof.value='stale';
 form.addEventListener('submit',event=>{
  event.preventDefault();
  event.stopImmediatePropagation();
 },{capture:true,once:true});
 form.requestSubmit(button);
 assert.equal(form.dataset.accountState,undefined);
 assert.equal(attempts,0);
 proof.value='test-token';
 const ev=new win.SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:button});
 form.dispatchEvent(ev);
 await new Promise(resolve=>setImmediate(resolve));
 assert.equal(ev.defaultPrevented,true);
 assert.equal(attempts,1);
 assert.equal(submitted.get('register'),'Register');
 assert.equal(submitted.get('cf-turnstile-response'),'test-token');
 return {win,form,button,refreshes};
}

for(const [name,html] of [
 ['Woo notice','<div class="woocommerce-message" role="alert">Account created</div>'],
 ['pending marker','<div data-registration-pending>Account created</div>'],
 ['pending account card','<section class="linker-account-status"><header><span class="linker-gate-badge is-pending">Under review</span><h2>Account created</h2></header></section>'],
 ['block notice','<div class="wc-block-components-notice-banner is-success" role="alert">Account created</div>'],
]){
 test(`a non-redirected HTTP 200 registration with a ${name} confirms success without keeping credentials`,async()=>{
  const {win,refreshes}=await registrationResponse(`<div data-registration-notices>${html}</div><form data-linker-register><p hidden role="alert">Invalid field</p></form>`);
  const confirmation=win.document.querySelector('[role="status"]');
  assert.match(confirmation.textContent,/Account created/);
  assert.equal(win.document.activeElement,confirmation);
  const heading=win.document.querySelector('h1');
  assert.equal(heading?.tagName,'H1');
  assert.equal(heading?.id,'linker-auth-register-heading');
  assert.equal(heading?.textContent,'Under review');
  assert.equal(win.document.querySelector('h2'),null);
  assert.equal(win.document.querySelector('[name="password"]'),null);
  assert.equal(win.document.querySelector('[data-registration-error]'),null);
  assert.equal(refreshes,0);
  win.close();
 });
}

for(const [name,html,expected] of [
 ['a Woo field error','<div data-registration-notices><ul class="woocommerce-error"><li>Verification unavailable</li></ul></div>','Verification unavailable'],
 ['an error alongside a success notice','<div class="woocommerce-message" role="alert">Account created</div><form data-linker-register><p role="alert">Email already registered</p></form>','Email already registered'],
 ['a Woo error outside the card','<ul class="woocommerce-error" role="alert"><li>Enter a valid email address</li></ul>','Enter a valid email address'],
 ['no proof of creation','<div hidden><div class="woocommerce-message">Account created</div></div>','Retry'],
]){
test(`a non-redirected HTTP 200 registration with ${name} keeps the password and reopens verification`, async () => {
 const {win,form,button,refreshes}=await registrationResponse(html);
 assert.equal(form.elements.password.value,'Local-only draft');
 assert.equal(form.dataset.activeStep,'2');
 assert.equal(form.querySelector('[data-registration-error]').textContent,expected);
 assert.equal(form.querySelector('[data-registration-error]').hidden,false);
 assert.equal(button.hasAttribute('aria-busy'),false);
 assert.equal(refreshes,1);
 win.close();
});
}

test('inquiry quantity controls update the native Woo line without submitting either form', () => {
 const {win,draft,send}=inquiryDraft();
 const qty=draft.querySelector('input.qty');
 const group=win.document.createElement('div');
 group.className='linker-inquiry-stepper';
 qty.before(group);
 group.append(qty);
 const buttons=[-1,1].map(step=>{
  const button=win.document.createElement('button');
  button.type='button';button.dataset.quantityStep=String(step);group.append(button);return button;
 });
 let edits=0;
 qty.addEventListener('change',()=>edits++);
 buttons[1].click();
 assert.equal(qty.value,'2');
 buttons[0].click();
 assert.equal(qty.value,'1');
 assert.equal(edits,2);
 assert.equal(send.disabled,false);
 win.close();
});
