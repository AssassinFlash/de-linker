import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {createRequire} from 'node:module';
import {test} from 'node:test';

const {JSDOM} = createRequire(import.meta.url)('../../../linker-tools/node_modules/jsdom');
const source = readFileSync(new URL('../../assets/project-account.js', import.meta.url), 'utf8');
const project = 'b'.repeat(32);
const review = project + ':4:' + 'c'.repeat(32);

function setup(t, planner) {
    const dom = new JSDOM(`
      <header id="tv-header-v2"><div class="tv-b2b-acct-menu">
       <a class="tv-b2b-acct-link" href="/account/">Sign in</a>
       <a class="linker-create-account" href="/register/">Register</a>
      </div></header>
      <div ${planner ? 'data-linker-planner' : ''}>
       <form class="linker-inquiry-form" ${planner ? 'data-resume-project="'+review+'" data-resume-nonce="review-token"' : ''}>
        <input name="name" value="Guest">
        <input name="email" value="guest@example.test">
        <input name="consent" type="checkbox" checked>
        <input name="linker_report_transfer" value="private">
        <input name="linker_inquiry_nonce" value="checkout-token">
        <textarea name="message">Please quote two</textarea>
        <details class="linker-inquiry-guest" open>
         <a href="/account/?redirect_to=%2Finquiry%2F">Sign in</a>
         <a href="/register/?redirect_to=%2Finquiry%2F" class="linker-create-account">Register</a>
        </details>
       </form>
      </div>`, {runScripts:'outside-only',url:'https://example.test/' + (planner ? 'configure/?project='+project : 'inquiry/')});
    t.after(() => dom.window.close());
    const w = dom.window;
    const sent = [];
    w.HTMLFormElement.prototype.submit = function () {
        sent.push({action:new URL(this.action), method:this.method, fields:Object.fromEntries(new w.FormData(this))});
    };
    w.eval(source);
    return {w, sent, links:w.document.querySelectorAll('details a')};
}

for (const planner of [true, false]) {
    test((planner ? 'review' : 'checkout') + ' carries a note, never identity, consent or report credentials', t => {
        const {sent, links} = setup(t, planner);
        for (const link of links) link.click();
        assert.deepEqual(sent.map(x => x.action.pathname), ['/account/', '/register/']);
        for (const {fields, method, action} of sent) {
            assert.equal(method, 'post');
            assert.equal(action.searchParams.get('redirect_to'), planner ? 'https://example.test/configure/?project='+project : '/inquiry/');
            assert.deepEqual(fields, {
                linker_resume_message:'Please quote two',
                linker_resume_nonce: planner ? 'review-token' : 'checkout-token',
                ...(planner ? {linker_resume_project:review} : {}),
            });
        }
    });
}

test('a pending cart save, an unrelated link and a new tab cannot post the note', t => {
    const {w, sent, links} = setup(t, false);
    const link = links[0];
    link.addEventListener('click', event => event.preventDefault(), {once:true});
    link.click();
    w.document.addEventListener('click', event => event.preventDefault());
    link.dispatchEvent(new w.MouseEvent('click', {bubbles:true, cancelable:true, metaKey:true}));
    link.href = 'https://outside.test/?redirect_to=/inquiry/';
    link.click();
    assert.deepEqual(sent, []);
});
