import { expect, test } from '@playwright/test';
import { seedConsentCookies } from '../lib/consent';
import { instance } from '../lib/instance';
import { measureVerticalRhythm } from '../lib/vertical-rhythm';

const routes = [
	['home', '/', '/de/'],
	[
		'solution',
		'/solution/commercial-storage/',
		'/de/loesung/gewerbespeicher/',
	],
	['solution', '/solution/utility-storage/', '/de/loesung/grossspeicher/'],
	['product', '/product/saj-h2-12k-t3/', '/de/produkt/saj-h2-12k-t3/'],
	['product', '/product/saj-bc2-hv1/', '/de/produkt/saj-bc2-hv1/'],
	['compare', '/compare-products/', '/de/produkte-vergleichen/'],
	[
		'archive',
		'/product-category/commercial-storage/',
		'/de/produkt-kategorie/gewerbespeicher/',
	],
	['faq', '/faq-download/', '/de/faq-dokumente/'],
	[
		'brand',
		'/inverter-battery-compatibility/goodwe/',
		'/de/wechselrichter-speicher-kompatibilitaet/goodwe/',
	],
	[
		'compliance',
		'/eu-grid-compliance/vde-ar-n-4105-vs-4110/',
		'/de/eu-netzkonformitaet/vde-ar-n-4105-vs-4110/',
	],
	[
		'article',
		'/solar-plus-storage-commissioning-checklist/',
		'/de/solar-speicher-inbetriebnahme-checkliste/',
	],
] as const;

test('the desktop project desk separates its invitation from its actions', async ({
	context,
	page,
}) => {
	await seedConsentCookies(context);
	await page.setViewportSize({ width: 1440, height: 900 });
	await page.emulateMedia({ reducedMotion: 'reduce' });
	await page.clock.install();
	await page.goto(instance().url + '/de/produkt/saj-bc2-hv1/');
	await expect(page.locator('.lk-glass-dock')).toBeVisible();
	await page.clock.fastForward(13000);
	await page.evaluate(() =>
		scrollTo({
			top: document.documentElement.scrollHeight * 0.7,
			behavior: 'instant',
		})
	);
	const advisor = page.locator('.lk-proactive-advisor');
	await expect(advisor).toBeVisible();
	const gap = await advisor.evaluate(
		(el) =>
			el.querySelector('.lk-inquiry-actions')!.getBoundingClientRect()
				.top - el.querySelector('p')!.getBoundingClientRect().bottom
	);
	expect(gap).toBeGreaterThanOrEqual(16);
});

for (const [kind, english, german] of routes) {
	for (const path of [english, german]) {
		for (const width of [1440, 390]) {
			test(`${width}px ${path} preserves adjacent block spacing`, async ({
				page,
			}) => {
				await page.setViewportSize({
					width,
					height: width === 390 ? 844 : 900,
				});
				await page.emulateMedia({ reducedMotion: 'reduce' });
				const url =
					instance().url +
					path +
					(kind === 'faq' ? '?tab=documents' : '');
				expect((await page.goto(url))?.status()).toBe(200);
				await page.evaluate(() => document.fonts.ready);
				if (kind === 'faq') {
					await expect(
						page
							.locator('.linker-library-pager button:visible')
							.first()
					).toBeVisible();
				}
				const result = await page.evaluate(measureVerticalRhythm);
				expect(result.overflow).toBe(0);
				expect(result.orphans).toBe(0);
				expect(
					result.gaps.filter((gap) => gap.px < gap.minimum)
				).toEqual([]);
				const components = result.gaps.map((gap) => gap.component);
				expect(components).toEqual(
					expect.arrayContaining(['footer', 'footer language'])
				);
				switch (kind) {
					case 'home':
						expect(components).toContain(
							width === 1440 ? 'home steps' : 'home mobile steps'
						);
						break;
					case 'solution':
						expect(result.toolkit).toBe(2);
						expect(components).toContain('solution toolkit');
						break;
					case 'product':
						expect(result.sizing).toBe(1);
						expect(components).toContain('conversion');
						break;
					case 'compare':
						expect(components).toContain('compare tabs');
						break;
					case 'faq':
						expect(result.faq.length).toBe(5);
						for (const link of result.faq)
							expect(link.border).toBeGreaterThanOrEqual(1);
						expect(components).toContain('guide pager');
						break;
					case 'brand':
						expect(result.compatibility.length).toBe(4);
						for (const link of result.compatibility) {
							expect(link.border).toBeGreaterThanOrEqual(1);
							expect(link.decoration).toBe('none');
						}
						break;
					case 'compliance':
						expect(result.handoffs).toBeGreaterThan(0);
						break;
					case 'article':
						expect(result.articleInvitations).toBeGreaterThan(0);
						await expect(
							page.locator('#tv-blog-single-cta')
						).toBeVisible();
						break;
				}
			});
		}
	}
}
