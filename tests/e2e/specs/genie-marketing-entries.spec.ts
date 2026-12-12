import { test, expect } from '@playwright/test';
import { instance } from '../lib/instance';
import { matrix, mockGenie, expectNoStorage } from '../lib/genieMock';

const paths = {
	residential: {
		en: '/solution/residential-storage/',
		de: '/de/loesung/heimspeicher/',
	},
	commercial: {
		en: '/solution/commercial-storage/',
		de: '/de/loesung/gewerbespeicher/',
	},
	installer: { en: '/for-installer/', de: '/de/fuer-installateur/' },
};
for (const { tag, viewport, lang, workspace } of matrix) {
	for (const [kind, path] of Object.entries(paths)) {
		if (kind === 'installer' && viewport.width > 390) continue;
		test(
			tag +
				' ' +
				kind +
				' keeps IME edits and delivers exactly one cold and one warm question',
			async ({ page }) => {
				const state = await mockGenie(page, viewport);
				await page.goto(instance().url + path[lang], {
					waitUntil: 'domcontentloaded',
				});
				const editor = page
					.locator(
						'#system-search .lk-dialog-prompt:visible,#installer-mobile-query:visible'
					)
					.first();
				const trigger = page
					.locator(
						'.lk-send-btn:visible, .installer-assistant-send:visible'
					)
					.first();
				const url = page.url();
				await expect(editor).toBeVisible();
				await expect(editor).toHaveAccessibleName(/\S/);
				if (kind !== 'installer')
					await expect(trigger).toHaveAttribute('href', workspace);
				await editor.fill('SAJ 50 kW');
				await editor.press('Shift+Enter');
				await editor.dispatchEvent('keydown', {
					key: 'Enter',
					isComposing: true,
				});
				expect(state.requests).toHaveLength(0);
				const original = await editor.inputValue();
				await editor.press('Enter');
				await expect(page.locator('.g-turn-user')).toHaveCount(1);
				await expect(editor).toHaveValue('');
				await expect(page.locator('.g-turn-ai')).toHaveCount(1);
				await expect(page).toHaveURL(url);
				expect(state.requests[0]!.messages[0]!.parts[0]!.text).toBe(
					original
				);
				await page.locator('.g-head-btns button').click();
				await editor.fill('Compare with CHS2');
				await trigger.click();
				await expect(page.locator('.g-turn-user')).toHaveCount(2);
				await expect(page.locator('.g-turn-ai')).toHaveCount(2);
				expect(state.requests).toHaveLength(2);
				expect(state.requests[1]!.messages.at(-1)!.parts[0]!.text).toBe(
					'Compare with CHS2'
				);
				await page.locator('.g-head-btns button').click();
				if (kind !== 'installer') {
					const capsule = page
						.locator('.lk-capsule[data-lk-ask]:visible')
						.first();
					const message = (await capsule.textContent())!.trim();
					await capsule.click();
					await expect(
						page.locator('.g-turn-user').last()
					).toHaveText(message);
					await expect(page).toHaveURL(url);
				}
				await expectNoStorage(page);
			}
		);
	}
}
