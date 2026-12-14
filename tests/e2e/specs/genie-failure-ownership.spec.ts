import { createHash } from 'node:crypto';
import { test, expect } from '@playwright/test';
import {
	completed,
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
			await expect(
				page.locator('.hero-cinematic .hero-prompt')
			).toHaveValue('');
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
			const editor = page.locator('.hero-cinematic .hero-prompt');
			await expect(editor).toHaveValue('Signed project question');
			expect(state.requests).toHaveLength(0);
			await expectNoStorage(page);
			state.mode = 'ok';
			await page.locator('.g-fault-btn').click();
			await expect(page.locator('.g-turn-user')).toHaveText(
				'Signed project question'
			);
			await expect(page.locator('.g-turn-ai')).toHaveCount(1);
			await expect(editor).toHaveValue('');
			expect(state.requests).toHaveLength(1);
		}
	);
}

test('retry restores a turn committed after the first history check', async ({
	page,
}) => {
	const state = await mockGenie(page, { width: 390, height: 844 });
	state.mode = 'offline';
	await page.goto(instance().url + '/genie/', {
		waitUntil: 'domcontentloaded',
	});
	await expect(page.locator('.g-comp-in')).toBeVisible();
	let release!: () => void;
	const held = new Promise<void>((ready) => {
		release = ready;
	});
	const probe = '**/wp-json/linker/v1/genie/session-cap';
	await page.route(
		probe,
		async (route) => {
			await held;
			await route.fulfill({
				json: {
					conversation_id: state.id,
					cap: 'test-capability',
					stream_url:
						instance().url + '/wp-json/linker/v1/genie/chat',
					messages: [],
					draft: [],
					expires_at: Date.now() / 1000 + 600,
				},
			});
		},
		{ times: 1 }
	);
	const checking = page.waitForRequest(probe);
	await send(page, 'Check the first model');
	const retry = page.locator('.g-stream .g-fault-btn');
	await expect(retry).toBeVisible();
	await checking;
	const question = state.requests[0]!.messages.at(-1)!;
	const id =
		'genie-' +
		createHash('sha256')
			.update(state.id + ':' + question.id)
			.digest('hex')
			.slice(0, 32);
	state.messages.push(
		question,
		completed(id, 'Saved answer', [productTool('en')]),
		{
			role: 'user',
			id: 'later',
			parts: [{ type: 'text', text: 'Newer question' }],
		},
		completed('newer-answer', 'Newer answer', [])
	);
	await page.locator('.g-comp-in').fill('Keep typing');
	await retry.click();
	release();
	await expect(page.locator('.g-turn-ai').last()).toHaveText('Newer answer');
	await expect(page.locator('.g-turn-ai').first()).toContainText(
		'Saved answer'
	);
	await expect(page.locator('.g-pcard')).toHaveCount(3);
	await expect(page.locator('.g-comp-in')).toHaveValue('Keep typing');
	await expect(retry).toHaveCount(0);
	expect(state.requests).toHaveLength(1);
	expect(state.writes).toEqual([]);
});

for (const draft of ['New unsent draft', 'Original question']) {
	test(
		'the home editor keeps a later edit through session retry: ' + draft,
		async ({ page }) => {
			const state = await mockGenie(page, { width: 1440, height: 900 });
			state.mode = 'denied';
			await page.goto(instance().url + '/', {
				waitUntil: 'domcontentloaded',
			});
			const field = page.locator('.hero-cinematic .hero-prompt');
			await homeAsk(page, 'Original question');
			const retry = page.locator('.g-fault-btn');
			await expect(retry).toBeVisible();
			await field.fill('Edited while waiting');
			await field.fill(draft);
			state.mode = 'ok';
			await retry.click();
			await expect(page.locator('.g-turn-ai')).toHaveCount(1);
			await expect(field).toHaveValue(draft);
			expect(state.requests).toHaveLength(1);
			await page.keyboard.press('Escape');
			await expect(page.locator('.g-dialog')).toBeHidden();
			await page.locator('.hero-cinematic .hero-capsule').first().click();
			await expect(page.locator('.g-turn-ai')).toHaveCount(2);
			await expect(field).toHaveValue(draft);
			await page.keyboard.press('Escape');
			await expect(page.locator('.g-dialog')).toBeHidden();
			await field.press('Enter');
			await expect(page.locator('.g-turn-ai')).toHaveCount(3);
			await expect(field).toHaveValue('');
			expect(state.requests[2]?.messages.at(-1)?.parts[0]?.text).toBe(
				draft
			);
			await expectNoStorage(page);
		}
	);
}
