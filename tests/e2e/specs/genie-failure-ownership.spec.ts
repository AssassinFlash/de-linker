import { test, expect } from '@playwright/test';
import {
	matrix,
	mockGenie,
	homeAsk,
	productTool,
	expectNoStorage,
	send,
} from '../lib/genieMock';
import { instance } from '../lib/instance';

for (const { tag, viewport, home, lang } of matrix) {
	test(
		tag +
			' failed turns and unsent text remain in memory only, with one explicit, stable recovery attempt',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			state.tools = [productTool(lang)];
			await page.goto(instance().url + home, {
				waitUntil: 'domcontentloaded',
			});
			await homeAsk(page, 'saj');
			const cards = page.locator('.g-pcard');
			await expect(cards).toHaveCount(3);
			state.mode = 'cut';
			state.tools = [];
			state.text = 'Partial answer';
			await send(page, 'Check backup');
			await expect(page.locator('.g-fault')).toBeVisible();
			await expect(cards).toHaveCount(3);
			await page.locator('.g-comp-in').fill('My next project');
			const failed = state.requests.at(-1)!.messages.at(-1)!;
			expect(failed.parts[0]?.text).toBe('Check backup');
			state.mode = 'offline';
			await page.locator('.g-fault-btn').click();
			await expect.poll(() => state.requests.length).toBe(3);
			await expect(page.locator('.g-fault')).toBeVisible();
			await expect(cards).toHaveCount(3);
			state.mode = 'ok';
			state.text = 'Complete response';
			await page.locator('.g-fault-btn').click();
			await expect(page.locator('.g-fault')).toHaveCount(0);
			await expect(page.locator('.g-turn-ai').last()).toContainText(
				'Complete response'
			);
			await expect(page.locator('.g-comp-in')).toHaveValue(
				'My next project'
			);
			await expect(page.locator('.g-turn-user')).toHaveCount(2);
			for (const attempt of state.requests.slice(2))
				expect(attempt.messages.at(-1)).toEqual(failed);
			await expectNoStorage(page);
			state.messages = [];
			state.id = 88;
			await page.reload({ waitUntil: 'domcontentloaded' });
			await page.locator('.hero-cinematic .hero-send').click();
			await expect(page.locator('.g-comp-in')).toHaveValue('');
			await expect(page.locator('.g-turn-user,.g-turn-ai')).toHaveCount(
				0
			);
			await expect(page.locator('.g-stream')).not.toContainText(
				/Check backup|My next project/i
			);
			expect(state.requests).toHaveLength(4);
		}
	);
	test(
		tag +
			' a failed capability read never sends a question to an unauthorized thread',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			state.mode = 'denied';
			await page.goto(instance().url + home, {
				waitUntil: 'domcontentloaded',
			});
			await homeAsk(page, 'Signed project question');
			await expect(page.locator('.g-fault')).toBeVisible();
			expect(state.requests).toHaveLength(0);
			await expectNoStorage(page);
			state.mode = 'ok';
			await page.locator('.g-fault-btn').click();
			await expect(page.locator('.g-turn-user')).toHaveText(
				'Signed project question'
			);
			await expect(page.locator('.g-turn-ai')).toHaveCount(1);
			expect(state.requests).toHaveLength(1);
		}
	);
}
