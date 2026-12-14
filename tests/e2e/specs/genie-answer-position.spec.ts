/** Check the first readable line before a click can scroll a hidden card into view. */
import { expect, test } from '@playwright/test';
import { instance } from '../lib/instance';
import { item, matrix, mockGenie, send } from '../lib/genieMock';

function pending() {
	let release!: () => void;
	const wait = new Promise<void>((done) => {
		release = done;
	});
	return { wait, release };
}

for (const { lang, tag, workspace, viewport } of matrix) {
	for (const surface of ['workspace', 'dock']) {
		test(
			tag + ' ' + surface + ' opens long answers at the first model',
			async ({ page }) => {
				const state = await mockGenie(page, viewport);
				const dock = surface === 'dock';
				const contact = lang === 'de' ? '/de/kontakt/' : '/contact/';
				const open = async () => {
					await page.goto(
						instance().url + (dock ? contact : workspace),
						{
							waitUntil: 'domcontentloaded',
						}
					);
					if (dock)
						await page
							.locator('a.linker-form-assistant')
							.first()
							.click();
				};
				const image = pending();
				await page.route('**/test-model.svg', async (route) => {
					await image.wait;
					await route.fulfill({
						contentType: 'image/svg+xml',
						body: '<svg xmlns="http://www.w3.org/2000/svg" width="80" height="120"><rect x="8" y="8" width="64" height="104" rx="6" fill="#bacdc6"/></svg>',
					});
				});
				state.text =
					'### ' +
					(lang === 'de' ? 'Passende Modelle' : 'Matching models');
				state.tools = [
					{
						name: 'search_ci_products',
						output: {
							items: Array.from({ length: 9 }, (_, index) => ({
								...item(index + 4107),
								title: 'Model ' + (index + 1),
								image_url: '/test-model.svg',
							})),
							follow_ups: [
								'Compare these systems',
								'Ask an engineer',
							],
						},
					},
				];
				const reply = page.locator('.g-turn-ai').last();
				const heading = reply.locator('h3');
				const beginning = async () => {
					await expect(reply.locator('.g-pcard')).toHaveCount(9);
					await page.evaluate(() => document.fonts.ready);
					await expect(heading).toBeInViewport({ ratio: 1 });
					await expect(
						page.locator('.g-turn-user').last()
					).not.toBeInViewport();
					await expect(
						reply.locator('.g-pcard-title').first()
					).toBeInViewport({ ratio: 1 });
				};
				await open();
				try {
					await send(page, 'Compare models');
					await beginning();
				} finally {
					image.release();
				}
				await reply
					.locator('img')
					.first()
					.evaluate((el: HTMLImageElement) => el.decode());
				await beginning();
				await open();
				await beginning();
				expect(state.requests).toHaveLength(1);
				await page.setViewportSize({ width: 568, height: 320 });
				await expect(heading).toBeInViewport({ ratio: 1 });
				await page.locator('.g-stream').evaluate((stream) => {
					stream.scrollTop = stream.scrollHeight;
				});
				const follow = reply.locator('.g-opt-btn').last();
				await expect(follow).toBeInViewport({ ratio: 1 });
				state.text = 'Short answer';
				state.tools = [];
				await follow.click();
				await expect(reply).toHaveText('Short answer');
				await expect(reply).toBeInViewport({ ratio: 1 });
				expect(state.requests).toHaveLength(2);
				expect(state.writes).toEqual([]);
			}
		);
	}
}

test('a late reply leaves the reader on the earlier answer', async ({
	page,
}) => {
	const state = await mockGenie(page, { width: 390, height: 844 });
	await page.goto(instance().url + '/genie/', {
		waitUntil: 'domcontentloaded',
	});
	state.text = Array.from({ length: 40 }, (_, i) => '### Section ' + i).join(
		'\n\n'
	);
	await send(page, 'Explain each step');
	const stream = page.locator('.g-stream');
	await expect(stream.locator('h3')).toHaveCount(40);
	const delayed = pending();
	await page.route('**/wp-json/linker/v1/genie/chat', async (route) => {
		await delayed.wait;
		await route.fallback();
	});
	try {
		await send(page, 'Show details');
		await expect(page.locator('.g-grounding')).toBeInViewport();
		await stream.hover();
		await page.mouse.wheel(0, -400);
		await expect
			.poll(() =>
				stream.evaluate(
					(el) => el.scrollHeight - el.clientHeight - el.scrollTop
				)
			)
			.toBeGreaterThan(100);
	} finally {
		delayed.release();
	}
	await expect(stream.locator('h3')).toHaveCount(80);
	await expect(stream.locator('.g-turn-ai').last()).not.toBeInViewport();
	await expect(stream.locator('.g-turn-ai').first()).toBeInViewport();
});
