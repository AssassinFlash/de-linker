import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { test } from 'node:test';

const require = createRequire(import.meta.url);
const { JSDOM } = require('../../../linker-tools/node_modules/jsdom');
const source = readFileSync(new URL('../../assets/document-preview.js', import.meta.url), 'utf8');
const { paths } = require('../../data/document-pages.json');
const manual = '/wp-content/uploads/2026/10/SAJ_H2_10-30K_User-Manual_DE-EN_EU.pdf';
const report = '/wp-content/uploads/2026/10/GW112.6-BAT-AC-G10_UN38.3_Test-Report.pdf';

function page(lang = 'en') {
	const dom = new JSDOM(`<html lang="${lang}"><body><div></div></body></html>`, {
		url: 'https://example.com/faq-download/',
		runScripts: 'outside-only',
	});
	const { window } = dom;
	window.linkerPreviewPaths = paths;
	window.eval(source);
	return window;
}

function activate(window, root, path, attributes = '') {
	root.innerHTML = `<a href="${path}" ${attributes}><span>PDF</span></a>`;
	const link = root.querySelector('a');
	let clicked;
	window.addEventListener('click', event => {
		clicked = link.href;
		event.preventDefault();
	}, { once: true });
	link.querySelector('span').dispatchEvent(new window.MouseEvent('click', {
		bubbles: true, composed: true, cancelable: true,
	}));
	return { clicked, link };
}

test('Genie opens the cited PDF page inside a shadow root and keeps the source URL for copy', async () => {
	const window = page('de-DE');
	try {
		const root = window.document.querySelector('div').attachShadow({ mode: 'open' });
		const { clicked, link } = activate(window, root, manual + '#page=10', 'target="_blank"');
		assert.equal(clicked, 'https://example.com' + manual + '?linker_preview=de-10#page=10');
		await new Promise(resolve => window.setTimeout(resolve, 0));
		assert.equal(link.getAttribute('href'), manual + '#page=10');
	} finally {
		window.close();
	}
});

test('FAQ and product pages open at page one or the exact cited page', () => {
	const window = page();
	try {
		const root = window.document.body;
		const reportURL = 'https://example.com' + report;
		const { clicked } = activate(window, root, report + '#page=2');
		assert.equal(clicked, reportURL + '?linker_preview=en-2#page=2');
		assert.equal(activate(window, root, report).clicked, reportURL + '?linker_preview=en-1#page=1');
	} finally {
		window.close();
	}
});

test('direct downloads, other hosts, small, pinned and non-page links keep their destinations', () => {
	const window = page();
	try {
		for (const [href, attrs] of [
			[report, 'download'],
			['https://other.com' + manual + '#page=39'],
			['/wp-content/uploads/2026/10/datasheet.pdf'],
			[manual + '?linker_document_sha256=version#page=39'],
			[manual + '#page=2&zoom=175'],
			['/downloads/engineering-toolkit/sample.pdf'],
		]) {
			assert.equal(activate(window, window.document.body, href, attrs).clicked, new URL(href, window.location).href);
		}
	} finally {
		window.close();
	}
});
