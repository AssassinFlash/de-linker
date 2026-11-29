import { expect, test } from '@playwright/test';
import { instance } from '../lib/instance';

const hubs = [
	'/product-category/commercial-storage/',
	'/de/produkt-kategorie/gewerbespeicher/',
	'/brand/goodwe/',
	'/de/marke/goodwe/',
	'/product-category/accessories/backup-power/',
	'/product-category/backup-power/',
];

for (const path of [
	...hubs,
	'/brand/goodwe/page/2/',
	'/product-category/inverters/?kw_min=50',
	'/products/',
]) {
	test(`the archive graph matches the visible family page at ${path}`, async ({
		page,
	}) => {
		const response = await page.goto(instance().url + path);
		expect(response?.status()).toBe(200);
		const firstPage = hubs.includes(path);
		await expect(page.locator('.lk-hub-hero')).toHaveCount(
			firstPage ? 1 : 0
		);
		await expect(page.locator('#archive-faq')).toHaveCount(
			firstPage ? 1 : 0
		);
		const graph = await page
			.locator('head #linker-schema-graph')
			.evaluate((el) => JSON.parse(el.textContent!)['@graph']);
		const collection = graph.find(
			(node: { '@type': string }) => node['@type'] === 'CollectionPage'
		);
		const cards = await page
			.locator('#product-grid [data-card-title]')
			.evaluateAll((links) =>
				links.map((el) => ({
					name: el.textContent?.trim(),
					url: (el as HTMLAnchorElement).href,
				}))
			);
		expect(cards.length).toBeGreaterThan(0);
		expect(collection.mainEntity.numberOfItems).toBe(cards.length);
		expect(collection.mainEntity.itemListElement).toEqual(
			cards.map((card, index) => ({
				'@type': 'ListItem',
				position: index + 1,
				...card,
			}))
		);
		if (!path.includes('?')) {
			const canonicalPath =
				path === '/product-category/backup-power/'
					? '/product-category/accessories/backup-power/'
					: path;
			expect(collection.url).toBe(instance().url + canonicalPath);
			await expect(
				page.locator('head link[rel="canonical"]')
			).toHaveAttribute('href', collection.url);
		}
		const faq = graph.find(
			(node: { '@type': string }) => node['@type'] === 'FAQPage'
		);
		if (firstPage) {
			await expect(
				page.locator('head meta[name="description"]')
			).toHaveAttribute('content', collection.description);
			const questions = await page
				.locator('#archive-faq details')
				.evaluateAll((items) =>
					items.map((item) => ({
						name: item.querySelector('.lk-faq-q')!.textContent,
						answer: item.querySelector('.lk-faq-answer p')!
							.textContent,
					}))
				);
			expect(
				faq.mainEntity.map(
					(q: {
						name: string;
						acceptedAnswer: { text: string };
					}) => ({ name: q.name, answer: q.acceptedAnswer.text })
				)
			).toEqual(questions);
			await expect(page.locator('.lk-hub-lead > p')).toHaveCount(2);
			await expect(
				page.locator(
					'.lk-hub-chips a[href*="?"]:not([rel~="nofollow"])'
				)
			).toHaveCount(0);
			await expect(
				page.locator(
					'.lk-hub-chips a:not([href*="?"])[rel~="nofollow"]'
				)
			).toHaveCount(0);
			await page.locator('#archive-faq summary').first().click();
			await expect(page.locator('.lk-faq-answer').first()).toBeVisible();
		} else {
			expect(faq).toBeUndefined();
		}
	});
}
