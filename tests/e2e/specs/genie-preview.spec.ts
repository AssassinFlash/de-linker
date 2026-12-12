/** Passive page views never create a dialogue. The active composer yields to CookieYes. */
import { expect, test } from '@playwright/test';
import { matrix, mockGenie, expectNoStorage } from '../lib/genieMock';
import { instance } from '../lib/instance';

for (const { tag, viewport, workspace, home } of matrix) {
	test(
		tag + ' resting launcher leaves the first view and CookieYes untouched',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			await page.context().clearCookies();
			await page.goto(instance().url + home, {
				waitUntil: 'domcontentloaded',
			});
			await expect(
				page.locator('[data-linker-genie-peek],.linker-genie-peek')
			).toHaveCount(0);
			await expect(page.locator('[data-linker-app=genie]')).toHaveCount(
				1
			);
			await expect(page.locator('.g-shell')).toHaveCount(0);
			expect(state.caps).toHaveLength(0);
			expect(state.requests).toHaveLength(0);
			await expectNoStorage(page);
		}
	);
	test(
		tag +
			' workspace keeps the full consent notice accessible until a decision',
		async ({ page }) => {
			await mockGenie(page, viewport);
			await page.context().clearCookies();
			await page.goto(instance().url + workspace, {
				waitUntil: 'domcontentloaded',
			});
			const footer = page.locator('.g-foot');
			const notice = page.locator(
				'.cky-consent-container:not(.cky-hide)'
			);
			await expect(notice).toBeVisible();
			await expect(footer).toBeVisible();
			const top = (await notice.boundingBox())!.y;
			const bottom = () =>
				footer.evaluate((node) => node.getBoundingClientRect().bottom);
			await expect.poll(bottom).toBeLessThanOrEqual(top);
			await expectNoStorage(page);
			await notice.locator('.cky-btn-reject:visible').first().click();
			await expect(notice).toHaveCount(0);
			await expect.poll(bottom).toBeGreaterThan(top);
			await expect(footer.locator('.g-comp-in')).toBeInViewport();
			await expectNoStorage(page);
		}
	);
}
