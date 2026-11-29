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
			const summary = page.locator('#archive-faq summary').first();
			const answer = page.locator('.lk-faq-answer').first();
			await expect(answer).toBeVisible();
			await summary.click();
			await expect(answer).toBeHidden();
			await summary.click();
			await expect(answer).toBeVisible();
		} else {
			expect(faq).toBeUndefined();
		}
	});
}

for (const path of [
	'/de/produkte/',
	'/de/produkt-kategorie/gewerbespeicher/',
	'/brand/goodwe/page/2/',
	'/product-category/inverters/?kw_min=50',
]) {
	test(`Markdown and HTML share the public catalogue at ${path}`, async ({
		page,
		request,
	}) => {
		const url = instance().url + path;
		const html = await page.goto(url);
		expect(html?.headers().vary).toMatch(/\bAccept\b/i);
		const heading = await page.locator('.wb-title').innerText();
		const cards = await page
			.locator('#product-grid [data-card-title]')
			.evaluateAll((links) =>
				links.map(
					(link) =>
						`- [${link.textContent!.trim()}](${(link as HTMLAnchorElement).href})`
				)
			);
		expect(cards.length).toBeGreaterThan(0);
		const alternate = new URL(url);
		alternate.searchParams.set('format', 'md');
		expect(html?.headers()['link']).toContain(
			`<${alternate.href}>; rel="alternate"; type="text/markdown"`
		);
		const markdown = await request.get(url, {
			headers: { Accept: 'text/markdown' },
		});
		expect(markdown.status()).toBe(200);
		const headers = markdown.headers();
		expect(headers['content-type']).toContain('text/markdown');
		expect(headers.vary).toMatch(/\bAccept\b/i);
		expect(headers['cache-control']).toContain('no-cache');
		expect(headers['x-robots-tag']).toContain('noindex');
		expect(headers.link).toContain(`<${url}>; rel="canonical"`);
		const text = await markdown.text();
		expect(text.startsWith(`# ${heading}\n`)).toBe(true);
		expect(text).toContain(cards.join('\n'));
		const paragraphs = await page
			.locator(
				'.lk-hub-lead > p, #archive-faq .lk-faq-q, #archive-faq .lk-faq-answer p'
			)
			.allTextContents();
		for (const paragraph of paragraphs)
			expect(text.split('\n')).toContain(paragraph);
		if (!paragraphs.length)
			expect(text).not.toMatch(/^## (Buyer Q&A|Käuferfragen)/m);
		expect(await (await request.get(alternate.href)).text()).toBe(text);
		const normal = await page.reload();
		expect(normal?.headers()['content-type']).toContain('text/html');
		await expect(page.locator('.wb-title')).toHaveText(heading);
	});
}
