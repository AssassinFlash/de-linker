import { expect, test } from '@playwright/test';
import { matrix, mockGenie } from '../lib/genieMock';
import { instance } from '../lib/instance';

for (const { lang, workspace } of matrix.filter((x) => x.width === 390)) {
	for (const [width, height] of [
		[320, 568],
		[375, 667],
		[390, 844],
	] as const) {
		const tag = lang + '-' + width;
		test(
			tag +
				' can read the first reply and reach the composer with CookieYes open',
			async ({ page }) => {
				const state = await mockGenie(page, { width, height });
				await page.context().clearCookies();
				await page.goto(instance().url + workspace, {
					waitUntil: 'domcontentloaded',
				});
				const panel = page.locator('.g-shell--workspace');
				const intro = panel
					.locator('.g-stream-inner > .g-ai-card')
					.first();
				const input = panel.locator('.g-comp-in');
				const banner = page.locator(
					'.cky-consent-container:not(.cky-hide)'
				);
				await expect(banner).toBeVisible();
				await expect(input).toBeVisible();
				await page.evaluate(() => document.fonts.ready);
				const space = () =>
					panel
						.locator('.g-stream')
						.evaluate((el) => el.clientHeight);
				const top = (await banner.boundingBox())!.y;
				await expect
					.poll(() =>
						panel.evaluate(
							(el) => el.getBoundingClientRect().bottom
						)
					)
					.toBeLessThanOrEqual(top);
				await expect.poll(space).toBeGreaterThan(110);
				await expect(intro).toBeInViewport({ ratio: 1 });
				const choices = panel.locator('.g-stream .g-opt-btn');
				await expect(choices).toHaveCount(2);
				await expect(choices.first()).toBeInViewport({ ratio: 1 });
				const scroll = () =>
					panel.evaluate((el) => {
						el.scrollTop = el.scrollHeight;
					});
				await scroll();
				await expect(input).toBeInViewport({ ratio: 1 });
				const foot = panel.locator('.g-foot');
				await expect
					.poll(() =>
						foot.evaluate((el) => el.getBoundingClientRect().bottom)
					)
					.toBeLessThanOrEqual(top);
				expect(
					await foot.evaluate(
						(el) => el.scrollHeight - el.clientHeight
					)
				).toBeLessThanOrEqual(1);
				await input.fill('goodwe');
				await page
					.getByRole('button', {
						name: lang === 'de' ? 'Alle ablehnen' : 'Reject all',
						exact: true,
					})
					.click();
				await expect(banner).toBeHidden();
				await expect.poll(space).toBeGreaterThan(180);
				await expect(input).toHaveValue('goodwe');
				await expect(input).toBeInViewport({ ratio: 1 });
				await expect
					.poll(() =>
						panel.evaluate(
							(el) => el.scrollHeight - el.clientHeight
						)
					)
					.toBeLessThanOrEqual(1);
				expect(state.requests).toHaveLength(0);
				expect(state.writes).toHaveLength(0);
			}
		);
	}
}
