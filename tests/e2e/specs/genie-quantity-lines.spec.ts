import { expect, test } from '@playwright/test';
import { item, matrix, mockGenie, send } from '../lib/genieMock';
import { instance } from '../lib/instance';

for (const { lang, workspace, tag, viewport } of matrix) {
	test(
		tag +
			' keeps the AC rating and unit on one line without clipping long emphasis',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			const model = '[GW120K-HT](/ht/)';
			state.text =
				lang === 'en'
					? 'The rated AC output of the ' +
						model +
						' is **120 kW**. [Datasheet, p. 2](/ht.pdf#page=2)'
					: 'Die AC-Nennleistung des ' +
						model +
						' beträgt **120 kW**. [Datenblatt, S. 2](/ht.pdf#page=2)';
			state.text +=
				'\n\n**' + 'GoodWe-GW120K-HT '.repeat(9).trim() + '**';
			await page.goto(instance().url + workspace, {
				waitUntil: 'domcontentloaded',
			});
			await send(page, 'GW120K-HT');
			const reply = page.locator('.g-turn-ai .g-ai-card').last();
			await expect(reply.locator('strong')).toHaveCount(2);
			await page.evaluate(() => document.fonts.ready);
			await expect(reply.locator('strong').first()).toHaveText('120 kW');
			const geometry = await reply.evaluate((el) => {
				const range = document.createRange();
				const [power, long] = el.querySelectorAll('strong');
				const lines = (node: Element) => {
					range.selectNodeContents(node);
					return new Set(
						Array.from(range.getClientRects(), (r) =>
							Math.round(r.top)
						)
					).size;
				};
				return {
					power: lines(power!),
					long: lines(long!),
					overflow: el.scrollWidth - el.clientWidth,
				};
			});
			expect(geometry.power).toBe(1);
			expect(geometry.long).toBeGreaterThan(1);
			expect(geometry.overflow).toBeLessThanOrEqual(1);
			await expect(reply.locator('a').last()).toHaveAttribute(
				'href',
				'/ht.pdf#page=2'
			);
			expect(state.writes).toHaveLength(0);
		}
	);
}
test('de-320 keeps the checked-model count above the composer on a short phone', async ({
	page,
}) => {
	const state = await mockGenie(page, { width: 320, height: 568 });
	state.tools = [
		{
			name: 'search_ci_products',
			output: { items: [item(4200), item(4201), item(4202)] },
		},
	];
	state.text =
		'Ich habe [GW125/261-ESA-LCN-G10](/p1/), [GW120K-HT](/p2/) und [GW100K-ET-G10](/p3/) gefunden. Welches Modell möchten Sie prüfen?';
	await page.goto(instance().url + '/de/genie/', {
		waitUntil: 'domcontentloaded',
	});
	await send(page, 'goodwe');
	const count = page.locator('.g-grounding');
	await expect(page.locator('.g-pcard')).toHaveCount(3);
	await page.evaluate(() => document.fonts.ready);
	await expect
		.poll(() =>
			count.evaluate((el) => {
				const view = el.closest('.g-stream')!.getBoundingClientRect();
				const answer = el
					.closest('.g-turn-ai')!
					.getBoundingClientRect();
				const badge = el.getBoundingClientRect();
				return (
					answer.top >= view.top - 1 &&
					badge.bottom + 4 <= view.bottom
				);
			})
		)
		.toBeTruthy();
	expect(state.writes).toHaveLength(0);
});
