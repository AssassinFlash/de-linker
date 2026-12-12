import { expect, test } from '@playwright/test';
import { matrix, mockGenie } from '../lib/genieMock';
import { instance } from '../lib/instance';

for (const { tag, lang, workspace, viewport } of matrix) {
	test(
		tag +
			' single named workspace composer, keyboard rail and inline deletion confirmation',
		async ({ page }) => {
			await mockGenie(page, viewport);
			await page.goto(instance().url + workspace, {
				waitUntil: 'domcontentloaded',
			});
			const input = page.locator('.g-comp-in');
			await expect(input).toHaveCount(1);
			await expect(input).toHaveAccessibleName(
				lang === 'de' ? 'Genie fragen' : 'Ask Genie'
			);
			await expect(input).toBeEnabled();
			await input.focus();
			await expect(input).toBeFocused();
			const rail = page.locator('.g-rail');
			if (viewport.width === 390)
				await page.locator('.g-head .g-ws-rail-btn').press('Enter');
			await expect(rail).toBeVisible();
			await rail.locator('.g-titem .g-tdel').first().press('Enter');
			await expect(rail.locator('.g-titem button')).toHaveCount(2);
			await rail
				.getByRole('button', {
					name: lang === 'de' ? 'Abbrechen' : 'Cancel',
				})
				.press('Enter');
			await expect(rail.locator('.g-titem-title')).toContainText('SAJ');
			if (viewport.width === 390) {
				await rail.locator('.g-ws-rail-btn').click();
				await expect(rail).toBeHidden();
			}
		}
	);
}
