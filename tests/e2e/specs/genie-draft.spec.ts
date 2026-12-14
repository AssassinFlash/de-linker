/** Keep unsent text, keyboard focus and first-use options visible on the actual page. */
import { expect, test, type Locator, type Page } from '@playwright/test';
import { instance } from '../lib/instance';
import { completed, mockGenie } from '../lib/genieMock';

test.use({ hasTouch: true });
const phone = { width: 390, height: 844 };
const desktop = { width: 1440, height: 900 };

async function expectSixLines(field: Locator) {
	const six = ['one', 'two', 'three', 'four', 'five', 'six'].join('\n');
	await field.fill(six);
	const sizes = () =>
		field.evaluate((el) => ({
			box: el.clientHeight,
			content: el.scrollHeight,
		}));
	const visible = await sizes();
	expect.soft(visible.box).toBe(visible.content);
	await field.fill(six + '\nseven');
	const overflow = await sizes();
	expect.soft(overflow.box).toBe(visible.box);
	expect.soft(overflow.content).toBeGreaterThan(overflow.box);
	await field.fill('');
}

async function expectStarterChoices(page: Page) {
	await page.evaluate(() => document.fonts.ready);
	const options = page.locator('.g-stream .g-opts-grid button');
	await expect(options.last()).toBeVisible();
	for (const [width, height] of [
		[320, 568],
		[568, 320],
		[640, 360],
		[667, 375],
		[896, 414],
		[390, 844],
	] as const) {
		await page.setViewportSize({ width, height });
		await expect.soft
			.poll(
				async () =>
					options.evaluateAll((nodes) =>
						nodes
							.map((node) => {
								const box = node.getBoundingClientRect(),
									stream = node
										.closest('.g-stream')!
										.getBoundingClientRect();
								return Math.floor(
									Math.min(
										box.top - stream.top,
										stream.bottom - box.bottom,
										box.top,
										innerHeight - box.bottom
									)
								);
							})
							.filter((gap) => gap < 6)
					),
				{
					timeout: 1200,
					message: width + '×' + height + ' visible margin',
				}
			)
			.toEqual([]);
		const composer = page.locator('.g-comp-in');
		await expect
			.soft(page.locator('.g-help summary'))
			.toBeInViewport({ ratio: 1, timeout: 1200 });
		await expect.soft(composer).toBeInViewport({ ratio: 1, timeout: 1200 });
		await expect
			.soft(page.locator('.g-comp-btn'))
			.toBeInViewport({ ratio: 1, timeout: 1200 });
	}
}

async function expectLandscapeHelp(page: Page) {
	await page.setViewportSize({ width: 568, height: 320 });
	const field = page.locator('.g-comp-in');
	const summary = page.locator('.g-help summary');
	await field.fill('Unsent');
	await summary.tap();
	await expect(page.locator('.g-stream')).toBeHidden();
	const last = page.locator('.g-help nav a').last();
	await last.focus();
	await expect(last).toBeInViewport({ ratio: 1 });
	await expect(page.locator('.g-comp-btn')).toBeInViewport({ ratio: 1 });
	await expect
		.poll(() =>
			page.locator('.g-head').evaluate((node) => {
				const r = node.getBoundingClientRect();
				return (
					node.getRootNode() instanceof ShadowRoot &&
					document.elementFromPoint(r.x + 20, r.top + 2) ===
						(node.getRootNode() as ShadowRoot).host
				);
			})
		)
		.toBe(true);
	const lines = await last.evaluate((node) => {
		const selection = document.createRange();
		selection.selectNodeContents(node);
		return selection.getClientRects().length;
	});
	expect(lines).toBe(1);
	await page.keyboard.press('Escape');
	await expect(summary).toBeFocused();
	await expect(last).toBeHidden();
	await page.keyboard.press('Tab');
	await expect(page.locator('.g-help nav a:focus')).toHaveCount(0);
	await expect(field).toHaveValue('Unsent');
	await expect(page.locator('.g-stream')).toBeVisible();
	await field.fill('');
	await page.setViewportSize(phone);
}

for (const lang of ['en', 'de']) {
	test(
		lang + ' dock keeps typing on reopen and on both sides of 860px',
		async ({ page }) => {
			const state = await mockGenie(page, phone);
			await page.goto(
				instance().url + (lang === 'de' ? '/de/kontakt/' : '/contact/'),
				{ waitUntil: 'domcontentloaded' }
			);
			const opener = page.locator('a.linker-form-assistant').first();
			const field = page.locator('.g-comp-in');
			const panel = page.locator('dialog.g-dialog');
			await opener.tap();
			await expect(field).toBeFocused();
			await expectSixLines(field);
			await expectStarterChoices(page);
			await expectLandscapeHelp(page);
			await field.fill('Retained');
			for (const method of ['tap', 'keyboard']) {
				await page.keyboard.press('Escape');
				await expect(opener).toBeFocused();
				if (method === 'tap') await opener.tap();
				else await page.keyboard.press('Enter');
				await expect(panel).toBeVisible();
				await expect.soft(field).toBeFocused({ timeout: 1200 });
				await page.keyboard.type('Z');
			}
			await expect
				.soft(field)
				.toHaveValue('RetainedZZ', { timeout: 1000 });
			await field.focus();
			for (const width of [859, 860, 1440, 390]) {
				await page.setViewportSize({ width, height: 844 });
				await expect
					.poll(() => panel.evaluate((el) => el.matches(':modal')))
					.toBe(width < 860);
				await expect.soft(field).toBeFocused({ timeout: 1200 });
			}
			await page.keyboard.press('Escape');
			await expect(opener).toBeFocused();
			expect(state.requests).toHaveLength(0);
		}
	);
	test(
		lang +
			' workspace shows whole starter questions and keeps the draft after history on resize',
		async ({ page }) => {
			const state = await mockGenie(page, phone);
			await page.goto(
				instance().url + (lang === 'de' ? '/de/genie/' : '/genie/'),
				{ waitUntil: 'domcontentloaded' }
			);
			const field = page.locator('.g-comp-in');
			await expect(field).toBeVisible();
			await page.evaluate(() => document.fonts.ready);
			await expectSixLines(field);
			await expectStarterChoices(page);
			await expectLandscapeHelp(page);
			const open = page.locator('.g-head .g-ws-rail-btn');
			await open.tap();
			await expect(field).toBeHidden();
			await page.setViewportSize(desktop);
			await expect(field).toBeVisible();
			await expectSixLines(field);
			await field.fill('Keep my notes');
			await page.setViewportSize(phone);
			await expect(field).toBeVisible({ timeout: 2000 });
			await expect(field).toBeFocused();
			await expect(field).toHaveValue('Keep my notes');
			await expect(open).toHaveAttribute('aria-expanded', 'false');
			expect(state.requests).toHaveLength(0);
		}
	);
}

// Check before tapping. Playwright will scroll an offscreen button into view.
async function expectRecovery(page: Page) {
	const fault = page.locator('.g-stream .g-fault');
	await expect(fault).toBeInViewport({ ratio: 1 });
	const retry = fault.getByRole('button');
	await expect(retry).toBeInViewport({ ratio: 1 });
	await expect(fault.getByRole('link')).toBeInViewport({ ratio: 1 });
	return retry;
}

for (const [lang, contact, workspace] of [
	['en', '/contact/', '/genie/'],
	['de', '/de/kontakt/', '/de/genie/'],
] as const) {
	for (const path of [contact, workspace]) {
		for (const scenario of [
			'answer',
			'interruption',
			'interruption with history',
		]) {
			const offline = scenario !== 'answer';
			const prior = scenario === 'interruption with history';
			test(
				lang +
					' ' +
					path +
					' sending with help open shows ' +
					(offline
						? 'recovery before tapping during ' + scenario
						: 'the answer'),
				async ({ page }) => {
					const state = await mockGenie(page, {
						width: 568,
						height: 320,
					});
					state.mode = offline ? 'offline' : 'ok';
					state.text = 'Visible answer';
					if (prior) {
						state.messages.push(
							{
								id: 'q',
								role: 'user',
								parts: [
									{ type: 'text', text: 'Earlier question' },
								],
							},
							completed('a', 'Earlier answer. '.repeat(12), [])
						);
					}
					await page.goto(instance().url + path, {
						waitUntil: 'domcontentloaded',
					});
					if (path === contact)
						await page
							.locator('a.linker-form-assistant')
							.first()
							.tap();
					const field = page.locator('.g-comp-in');
					await field.fill('Can you help?');
					await page.locator('.g-help summary').tap();
					const details = page.locator('.g-help');
					await expect(details).toHaveAttribute('open', '');
					if (path === workspace) await field.press('Enter');
					else await page.locator('.g-comp-btn').tap();
					await expect.poll(() => state.requests.length).toBe(1);
					await expect(details).not.toHaveAttribute('open', '', {
						timeout: 1700,
					});
					const transcript = page.locator('.g-stream');
					await expect(transcript).toBeVisible();
					if (offline) {
						const retry = await expectRecovery(page);
						for (const [width, height] of [
							[320, 568],
							[390, 844],
							[539, 360],
							[540, 360],
							[541, 360],
							[568, 320],
						] as const) {
							await page.setViewportSize({ width, height });
							await expectRecovery(page);
						}
						state.mode = 'ok';
						await retry.tap();
					}
					const answer = page.locator('.g-turn-ai').last();
					await expect(answer).toContainText('Visible answer');
					await expect(answer).toBeInViewport();
					await expect(page.locator('.g-turn-user')).toHaveCount(
						prior ? 2 : 1
					);
					await expect(page.locator('.g-turn-ai')).toHaveCount(
						prior ? 2 : 1
					);
					expect(state.requests).toHaveLength(offline ? 2 : 1);
				}
			);
		}
	}
}
