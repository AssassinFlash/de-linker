import { expect, test } from '@playwright/test';
import { matrix, mockGenie, send } from '../lib/genieMock';
import { instance } from '../lib/instance';

for (const { lang, tag, workspace, viewport } of matrix.filter(
	(m) => m.width === 390
)) {
	for (const route of ['chat', 'session-cap']) {
		test(
			tag +
				' respects a ' +
				route +
				' rate limit without duplicating a turn',
			async ({ page }) => {
				await page.clock.install();
				const state = await mockGenie(page, viewport);
				let attempts = 0;
				let first = '';
				await page.route(
					'**/wp-json/linker/v1/genie/' + route,
					async (request) => {
						attempts++;
						if (attempts === 1) {
							if (route === 'chat')
								first = request
									.request()
									.postDataJSON()
									.messages.at(-1).id;
							return request.fulfill({
								status: 429,
								contentType: 'application/json',
								body: '{"code":"limited"}',
							});
						}
						return request.fallback();
					}
				);
				await page.goto(instance().url + workspace, {
					waitUntil: 'domcontentloaded',
				});
				if (route === 'chat') await send(page, 'GW120K-HT');
				const alert = page.locator('.g-fault');
				const button = alert.getByRole('button');
				await expect(alert).toContainText(
					lang === 'de'
						? 'Bitte warten Sie eine Minute'
						: 'Please wait a minute'
				);
				await expect(button).toBeDisabled();
				if (route === 'chat') {
					const input = page.locator('.g-comp-in');
					await input.fill('GW120K-HT');
					await input.press('Enter');
					expect(attempts).toBe(1);
					await expect(input).toHaveValue('GW120K-HT');
					await expect(page.locator('.g-comp-btn')).toBeDisabled();
					await input.fill('');
				}
				await page.clock.fastForward(59000);
				await expect(button).toBeDisabled();
				expect(attempts).toBe(1);
				expect(state.caps).toHaveLength(route === 'chat' ? 1 : 0);
				await page.clock.fastForward(1500);
				await expect(button).toBeEnabled();
				await button.click();
				await expect(alert).toHaveCount(0);
				await expect(page.locator('.g-comp-in')).toBeVisible();
				if (route === 'chat') {
					await expect(page.locator('.g-turn-ai')).toHaveCount(1);
					expect(state.requests).toHaveLength(1);
					expect(state.requests[0]!.messages.at(-1)!.id).toBe(first);
					await expect(page.locator('.g-turn-user')).toHaveCount(1);
				}
				expect(attempts).toBe(2);
				expect(state.writes).toHaveLength(0);
			}
		);
	}
}
