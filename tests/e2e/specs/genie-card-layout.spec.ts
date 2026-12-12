import { test, expect } from '@playwright/test';
import {
	matrix,
	mockGenie,
	productTool,
	send,
	comparison,
} from '../lib/genieMock';
import { instance } from '../lib/instance';
for (const { tag, viewport, lang, workspace } of matrix) {
	test(
		tag + ' product cards and comparison columns fit their workspace',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			state.tools = [productTool(lang), comparison];
			await page.goto(instance().url + workspace, {
				waitUntil: 'domcontentloaded',
			});
			await send(page, 'saj');
			const cards = page.locator('.g-pcard');
			await expect(cards).toHaveCount(3);
			const rects = await cards.evaluateAll((nodes) =>
				nodes.map((node) => node.getBoundingClientRect())
			);
			expect(
				rects.every(
					(rect) => rect.left >= 0 && rect.right <= viewport.width
				)
			).toBe(true);
			if (viewport.width === 390) {
				expect(rects[1]!.top).toBeGreaterThanOrEqual(rects[0]!.bottom);
			} else {
				expect(rects[1]!.left).toBeGreaterThanOrEqual(rects[0]!.right);
				expect(rects[1]!.top).toBe(rects[0]!.top);
			}
			await expect(page.locator('.g-cmp-tbl thead th')).toHaveCount(4);
			await expect(page.locator('.g-cmp-tbl tbody td')).toHaveText([
				'4P',
				'—',
				'3P',
			]);
			expect(
				await page
					.locator('.g-stream')
					.evaluate((node) => node.scrollWidth <= node.clientWidth)
			).toBe(true);
		}
	);
}
