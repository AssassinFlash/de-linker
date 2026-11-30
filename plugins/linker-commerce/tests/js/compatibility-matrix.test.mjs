import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { test } from 'node:test';

const require = createRequire(import.meta.url);
const { JSDOM } = require('../../../linker-tools/node_modules/jsdom');

test('series filters reveal the complete native disclosure within their own matrix section', () => {
 const section = `<section><div class="lk-matrix-filters" hidden>
   <button data-series-filter="" aria-pressed="true">All</button>
   <button data-series-filter="H2" aria-pressed="false">H2</button>
   <button data-series-filter="H3" aria-pressed="false">H3</button>
 </div><details data-matrix-series="H2"><summary>H2</summary><a href="/manual.pdf">Manual</a></details>
 <details data-matrix-series="H3"><summary>H3</summary></details></section>`;
 const dom = new JSDOM(section + section, { runScripts: 'outside-only' });
 const doc = dom.window.document;
 dom.window.eval(readFileSync(new URL('../../assets/compatibility-matrix.js', import.meta.url), 'utf8'));
 const [first, second] = doc.querySelectorAll('section');
 const [all, h2] = first.querySelectorAll('button');
 const [selected, other] = first.querySelectorAll('details');
 assert.equal(first.querySelector('.lk-matrix-filters').hidden, false);
 h2.click();
 assert.equal(h2.getAttribute('aria-pressed'), 'true');
 assert.ok(selected.open);
 assert.equal(other.dataset.seriesFiltered, '1');
 assert.equal(second.querySelector('details').open, false);
 all.click();
 assert.equal(other.dataset.seriesFiltered, '0');
 assert.equal(all.getAttribute('aria-pressed'), 'true');
 assert.equal(selected.querySelector('a').getAttribute('href'), '/manual.pdf');
 dom.window.close();
});
