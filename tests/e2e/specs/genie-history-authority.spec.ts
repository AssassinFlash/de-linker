import { test, expect } from '@playwright/test';
import {
	matrix,
	mockGenie,
	item,
	completed,
	expectNoStorage,
} from '../lib/genieMock';
import { instance } from '../lib/instance';

for (const { tag, viewport, workspace } of matrix) {
	test(
		tag +
			' restored cards use only the current native authority; failed and guest reads never show old prices',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			const product = (visible: boolean) =>
				completed('a', 'SAJ', [
					{
						name: 'search_ci_products',
						output: {
							items: [
								{
									...item(),
									price_visible: visible,
									price: '€ 1,680',
									price_line: '€ 1,680',
								},
							],
						},
					},
				]);
			state.approved = true;
			state.messages = [
				{
					role: 'user',
					id: 'q',
					parts: [{ type: 'text', text: 'SAJ' }],
				},
				product(true),
			];
			await page.goto(instance().url + workspace, {
				waitUntil: 'domcontentloaded',
			});
			await expect(page.locator('.g-pcard')).toContainText('€ 1,680');
			await expectNoStorage(page);
			state.mode = 'denied';
			await page.reload({ waitUntil: 'domcontentloaded' });
			await expect(page.locator('.g-fault')).toBeVisible();
			await expect(page.locator('.g-pcard')).toHaveCount(0);
			state.mode = 'ok';
			state.approved = false;
			state.messages[1] = product(false);
			await page.locator('.g-fault-btn').click();
			await expect(page.locator('.g-pcard')).toHaveCount(1);
			await expect(page.locator('.g-stream')).not.toContainText(
				/€|1,680|approved partner/i
			);
			expect(state.requests).toHaveLength(0);
			await expectNoStorage(page);
		}
	);
}
