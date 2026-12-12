import { test, expect } from '@playwright/test';
import { instance } from '../lib/instance';
import { matrix, mockGenie, partsTool } from '../lib/genieMock';

for (const { tag, viewport, workspace } of matrix) {
	test(
		tag +
			' approved BOM quantities use one atomic draft action, never a partial row write',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			state.tools = [partsTool];
			await page.goto(instance().url + workspace, {
				waitUntil: 'domcontentloaded',
			});
			await page
				.locator('[data-linker-app="genie"] input[type=file]')
				.setInputFiles({
					name: 'devices.xlsx',
					mimeType:
						'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
					buffer: Buffer.from([80, 75, 3, 4, 10, 0]),
				});
			await expect(page.locator('.g-foot .g-opt-btn')).toContainText(
				'devices.xlsx'
			);
			await page.locator('.g-comp-btn').click();
			const parts = page.locator('.g-parts');
			await expect(parts.locator('.g-parts-row')).toHaveCount(2);
			await expect(parts.locator('.g-parts-row').first()).toContainText(
				'× 3'
			);
			expect(state.writes).toHaveLength(0);
			state.mode = 'blocked';
			await parts.locator('button').click();
			await expect(parts.getByRole('alert')).toBeVisible();
			expect(state.draft).toHaveLength(0);
			state.mode = 'ok';
			await parts.locator('button').click();
			await expect(parts.locator('button')).toContainText('✓');
			expect(state.writes).toHaveLength(2);
			for (const write of state.writes)
				expect(write).toEqual({
					conversation_id: 51,
					tool_call_id: 'answer-1-0',
				});
			if (viewport.width === 390)
				await page.locator('.g-head .g-ws-rail-btn').click();
			await expect(page.locator('.g-draft-box')).toContainText('(5)');
			await expect(page.locator('.g-draft-row')).toHaveCount(2);
		}
	);
}
