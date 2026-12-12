import { expect, test } from '@playwright/test';
import { instance } from '../lib/instance';
import { matrix, mockGenie, homeAsk, send } from '../lib/genieMock';

for (const { tag, workspace, home, viewport, lang } of matrix) {
	test(
		tag + ' home question continues once in the catalogue and workspace',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			const text =
				lang === 'de'
					? 'Welche Wechselrichter bieten Sie an?'
					: 'Which inverters do you offer?';
			const follow =
				lang === 'de'
					? 'Welche Batterie passt dazu?'
					: 'Which battery pairs with it?';
			await page.goto(instance().url + home, {
				waitUntil: 'domcontentloaded',
			});
			await homeAsk(page, text);
			await expect(page.locator('.g-turn-ai')).toHaveCount(1);
			await page.goto(
				instance().url +
					(lang === 'de' ? '/de/produkte/' : '/products/'),
				{ waitUntil: 'domcontentloaded' }
			);
			await page
				.locator('#linker-products .linker-genie-chip:visible')
				.first()
				.click();
			await expect(page.locator('.g-turn-user')).toHaveText(text);
			await expect(page.locator('.g-comp-in')).toHaveValue('');
			await send(page, follow);
			await expect(page.locator('.g-turn-ai')).toHaveCount(2);
			expect(
				state.requests[1]?.messages.map((message) => message.role)
			).toEqual(['user', 'assistant', 'user']);
			await page.locator('.g-head a').click();
			await expect(page).toHaveURL(instance().url + workspace);
			await expect(page.locator('.g-turn-user')).toHaveText([
				text,
				follow,
			]);
			expect(state.requests).toHaveLength(2);
		}
	);
	test(
		tag +
			' documented workspace query submits once and is absent after reload',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			await page.goto(instance().url + workspace + '?q=SAJ%20CHS2', {
				waitUntil: 'domcontentloaded',
			});
			await expect(page.locator('.g-turn-user')).toHaveText('SAJ CHS2');
			await expect(page.locator('.g-turn-ai')).toHaveCount(1);
			await expect(page).toHaveURL(instance().url + workspace);
			await page.reload({ waitUntil: 'domcontentloaded' });
			await expect(page.locator('.g-turn-user')).toHaveText('SAJ CHS2');
			expect(state.requests).toHaveLength(1);
		}
	);
}
