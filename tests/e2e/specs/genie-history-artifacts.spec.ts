import { expect, test } from '@playwright/test';
import { instance } from '../lib/instance';
import {
	matrix,
	mockGenie,
	completed,
	productTool,
	partsTool,
	comparison,
	documents,
	send,
} from '../lib/genieMock';

for (const { tag, viewport, workspace, lang } of matrix) {
	test(
		tag +
			' every stored tool stays attached to its response across reload and another turn',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			const original = lang === 'en' ? 'de' : 'en';
			state.messages.push(
				{
					role: 'user',
					id: 'q1',
					parts: [{ type: 'text', text: 'saj' }],
				},
				completed('first', '[SAJ](/product/saj/)', [
					productTool(original),
				]),
				{
					role: 'user',
					id: 'q2',
					parts: [{ type: 'text', text: 'STS' }],
				},
				completed('second', 'Comparison', [comparison, documents]),
				{
					role: 'user',
					id: 'q3',
					parts: [{ type: 'text', text: 'CSV' }],
				},
				completed('third', 'Parts', [
					partsTool,
					{
						name: 'build_configurator_prefill',
						output: {
							summary: '50 kW',
							url: '/solution-configurator/?pv_kwp=50',
						},
					},
				])
			);
			await page.goto(instance().url + workspace, {
				waitUntil: 'domcontentloaded',
			});
			const answers = page.locator('.g-turn-ai');
			await expect(answers).toHaveCount(3);
			expect(state.requests).toHaveLength(0);
			await expect(answers.first().locator('.g-pcard')).toHaveCount(3);
			await expect(answers.nth(1).locator('.g-cmp-tbl')).toBeVisible();
			await expect(answers.nth(1).locator('.g-doc')).toHaveAttribute(
				'href',
				'/manual.pdf#page=7'
			);
			await expect(answers.nth(2).locator('.g-parts-row')).toHaveCount(2);
			await expect(
				answers.nth(2).locator('a[href*="solution-configurator"]')
			).toHaveAttribute('href', '/solution-configurator/?pv_kwp=50');
			await send(page, 'CHS2');
			await expect(answers).toHaveCount(4);
			expect(state.requests[0]?.messages.slice(0, 6)).toEqual(
				state.messages.slice(0, 6)
			);
			await page.reload({ waitUntil: 'domcontentloaded' });
			await expect(answers).toHaveCount(4);
			await expect(answers.first().locator('.g-pcard')).toHaveCount(3);
			expect(state.requests).toHaveLength(1);
			expect(state.writes).toHaveLength(0);
		}
	);
}
