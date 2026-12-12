/** Exercise both WordPress and the live review service, including the persisted tool results. */
import { expect, test } from '@playwright/test';
import { observeChat } from '../lib/chatStream';
import { instance } from '../lib/instance';
import { matrix, expectNoStorage, homeAsk } from '../lib/genieMock';

for (const { lang, tag, viewport, home, workspace } of matrix) {
	test(
		tag +
			' SAJ comparison keeps its source pages and product cards through a reload',
		async ({ page }) => {
			const base = instance().url;
			await page.setViewportSize(viewport);
			await page.goto(base + home);
			await expectNoStorage(page);
			const next = () =>
				page.waitForResponse(
					(r) =>
						r.request().method() === 'POST' &&
						r.url() === base + '/wp-json/linker/v1/genie/chat'
				);
			const readStream = await observeChat(page);
			const sent = next();
			await homeAsk(page, 'saj');
			const first = await sent;
			expect(first.status()).toBe(200);
			expect(first.headers()['x-vercel-ai-ui-message-stream']).toBe('v1');
			const chunks = await readStream();
			expect(chunks).toContain('search_ci_products');
			expect(chunks).toContain('data: [DONE]');
			const cards = page.locator('.g-pcard');
			await expect(cards).toHaveCount(3);
			await expect(cards.first()).toContainText('CHS2-50K');
			const models = await cards.allTextContents();
			expect(models.join(' ')).not.toMatch(
				/€|\bEUR\b|\b5\s*kW\b|Nettopreis|net price/i
			);
			const readFollowup = await observeChat(page);
			const followup = next();
			await page
				.locator('.g-opt-btn')
				.filter({
					hasText:
						lang === 'de'
							? /Ersatzstrom \(4-Pol-STS\)/
							: /Built-in backup/,
				})
				.first()
				.click();
			const second = await followup;
			expect(second.status()).toBe(200);
			const output = await readFollowup();
			expect(output).toContain('compare_ci_products');
			expect(output).toContain('check_compatibility_and_docs');
			expect(output).toContain('data: [DONE]');
			const restored = async () => {
				await expect(page.locator('.g-cmp-tbl').first()).toBeVisible();
				await expect(cards).toHaveCount(3);
				expect(await cards.allTextContents()).toEqual(models);
				const links = page
					.locator('.g-turn-ai')
					.last()
					.locator('a[href*="/product/"],a[href*="/produkt/"]');
				await expect(links.first()).toBeVisible();
				const doc = page.locator('a.g-doc,.g-doc a').first();
				await expect(doc).toHaveAttribute(
					'href',
					/\.pdf#page=[1-9]\d*$/i
				);
				const target = new URL((await doc.getAttribute('href'))!, base);
				expect(target.origin).toBe(base);
				await expectNoStorage(page);
			};
			await restored();
			await page
				.locator('.g-head .g-hbtn')
				.filter({ hasText: /Vollbild|Expand/ })
				.click();
			await page.waitForURL(base + workspace + '*');
			await restored();
			await page.reload();
			await restored();
		}
	);
}
