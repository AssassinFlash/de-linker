import { test, expect } from '@playwright/test';
import { matrix, mockGenie, productTool, send } from '../lib/genieMock';
import { instance } from '../lib/instance';

for (const { viewport, tag, lang, workspace } of matrix) {
	test(
		tag +
			' an unverified draft action remains retryable and only confirmed lines appear in the rail',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			state.tools = [productTool(lang)];
			await page.goto(instance().url + workspace, {
				waitUntil: 'domcontentloaded',
			});
			await send(page, 'saj');
			const product = page.locator('.g-pcard').first();
			await expect(product.locator('.g-pcard-title')).toHaveAttribute(
				'href',
				'/product/4107/'
			);
			await expect(product.locator('.g-pcard-cta')).toHaveAttribute(
				'href',
				'/document.pdf'
			);
			const add = product.locator('.g-pcard-draft');
			await expect(add).toBeEnabled();
			expect(state.writes).toHaveLength(0);
			state.mode = 'blocked';
			await add.click();
			await expect(product.getByRole('alert')).toBeVisible();
			await expect(page.locator('.g-draft-box')).toContainText('(0)');
			await expect(add).toBeEnabled();
			state.mode = 'ok';
			await add.click();
			await expect(product.getByRole('alert')).toHaveCount(0);
			await expect(add).toContainText('✓');
			await expect(add).toBeDisabled();
			expect(state.writes).toHaveLength(2);
			expect(state.writes[0]).toEqual(state.writes[1]);
			await expect(page.locator('.g-draft-box')).toContainText('(1)');
			await expect(page.locator('.g-draft-row')).toHaveText(
				'SAJ CHS2 × 1'
			);
			await page.reload({ waitUntil: 'domcontentloaded' });
			await expect(add).toBeDisabled();
			expect(state.writes).toHaveLength(2);
		}
	);
}
