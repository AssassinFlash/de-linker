// Anonymous readback of the six page pairs, in the order each page presents its sections.
import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

const pairs = [
	['home', '/', '/de/', ['shorts', 'tools', 'guides']],
	['about', '/about/', '/de/ueber-uns/', ['shorts', 'guides', 'tools']],
	['capability', '/about/capability/', '/de/ueber-uns/leistungsfaehigkeit/', ['shorts', 'guides']],
	['solution', '/solution/', '/de/loesung/', ['tools', 'guides']],
	['services', '/services-support/', '/de/kundendienst/', ['tools', 'guides']],
	['epc', '/for-epc/', '/de/fuer-epc/', ['shorts', 'guides']],
];

export async function livingProofReadback(chromium, base, out) {
	mkdirSync(out, { recursive: true });
	const browser = await chromium.launch();
	const results = [];
	try {
		for (const [scene, en, de, expected] of pairs) {
			for (const [lang, path] of Object.entries({ en, de })) {
				for (const width of [1440, 390]) {
					const prefix = [scene, lang, width].join('-');
					const page = await browser.newPage({ viewport: { width, height: width === 390 ? 844 : 900 } });
					try {
						const response = await page.goto(new URL(path, base).href, { waitUntil: 'load' });
						if (response?.status() !== 200) throw new Error(prefix + ': HTTP ' + response?.status());
						await page.evaluate(() => document.fonts.ready);
						const dismiss = page.locator('[data-cky-tag="reject-button"]:visible');
						if (await dismiss.isVisible()) await dismiss.click();
						const sections = page.locator('section[id^="living-proof-"]');
						const geometry = await sections.evaluateAll((nodes) => ({
							lang: document.documentElement.lang,
							guest: !document.body.classList.contains('logged-in'),
							overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
							sections: nodes.map((node) => {
								const { left, right, width } = node.querySelector('.lp-inner').getBoundingClientRect();
								return { name: node.id.replace('living-proof-', ''), left, right, width };
							}),
						}));
						const issues = [];
						if (!geometry.guest || !geometry.lang.startsWith(lang)) issues.push('Language or guest session');
						if (geometry.overflow !== 0) issues.push('Horizontal overflow');
						if (geometry.sections.map((s) => s.name).join(',') !== expected.join(',')) issues.push('Section order');
						const edge = width === 1440 ? 56 : 16;
						for (const section of geometry.sections) {
							if (section.left !== edge || section.right !== width - edge) issues.push(section.name + ' rail');
						}
						for (const node of await sections.all()) {
							await node.scrollIntoViewIfNeeded();
							await node.evaluate(async (el) => {
								await Promise.all([...el.querySelectorAll('img')].filter((img) => img.getClientRects().length).map((img) => img.decode()));
							});
							const id = await node.getAttribute('id');
							await node.screenshot({
								path: join(out, prefix + '-' + id + '.png'),
								animations: 'disabled',
								style: '#tv-header-v2, .linker-genie { visibility: hidden !important; }',
							});
						}
						await page.evaluate(async () => {
							for (let y = 0; y < document.documentElement.scrollHeight; y += innerHeight) {
								scrollTo({ top: y, behavior: 'instant' });
								await new Promise(requestAnimationFrame);
							}
							scrollTo({ top: 0, behavior: 'instant' });
							await Promise.allSettled([...document.images].filter((img) => img.getClientRects().length).map((img) => img.decode()));
						});
						await page.screenshot({ path: join(out, prefix + '-full.png'), fullPage: true, animations: 'disabled' });
						results.push({ scene, lang, path, width, ...geometry, issues });
					} finally {
						await page.close();
						writeFileSync(join(out, 'readback-summary.json'), JSON.stringify(results, null, 2) + '\n');
					}
				}
			}
		}
	} finally {
		await browser.close();
	}
	const failed = results.filter((entry) => entry.issues.length);
	if (failed.length) throw new Error(JSON.stringify(failed));
	console.log(results.length + ' logged-out page/viewport checks passed.');
}
