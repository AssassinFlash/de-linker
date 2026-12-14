import { expect, test } from '@playwright/test';
import { seedConsentCookies } from '../lib/consent';
import { instance } from '../lib/instance';

for (const path of ['/solution-configurator/', '/de/loesungskonfigurator/']) {
	test(
		path + ' carried values and confirmation stay separate',
		async ({ page, context }) => {
			await seedConsentCookies(context);
			await page.setViewportSize({ width: 390, height: 844 });
			await page.goto(
				instance().url +
					path +
					'?pv_kwp=10&annual_kwh=4000&phase=3&plz=80538&backup=needed&step=roof',
				{ waitUntil: 'domcontentloaded' }
			);
			const note = page.locator('.sc-notice:has(> dl.sc-fields)');
			const checkbox = note.getByRole('checkbox');
			await expect(note.locator('dt')).toHaveCount(5);
			await expect(note).toContainText('80538');
			await expect(checkbox).toBeChecked();
			await page.evaluate(() => document.fonts.ready);
			for (const width of [320, 390, 768, 1440]) {
				await page.setViewportSize({
					width,
					height: width <= 390 ? 844 : 900,
				});
				const layout = await note.evaluate((el) => {
					const values = el
						.querySelector('dl')!
						.getBoundingClientRect();
					const label = el.querySelector('label')!;
					const row = label.getBoundingClientRect();
					const input = label
						.querySelector('input')!
						.getBoundingClientRect();
					const text = [...label.childNodes].find(
						(n) =>
							n.nodeType === Node.TEXT_NODE &&
							n.textContent?.trim()
					)!;
					const range = document.createRange();
					range.selectNodeContents(text);
					const lines = [...range.getClientRects()].filter(
						(r) => r.width > 0
					);
					return {
						gap: Math.min(
							...lines.map((line) => line.left - input.right)
						),
						target: row.height,
						top: row.top - values.bottom,
						inside: lines.every(
							(line) =>
								line.right <= row.right + 1 &&
								line.bottom <= row.bottom + 1
						),
						overflow: el.scrollWidth - el.clientWidth,
					};
				});
				expect(layout.gap).toBeGreaterThanOrEqual(10);
				expect(layout.target).toBeGreaterThanOrEqual(44);
				expect(layout.top).toBeGreaterThanOrEqual(12);
				expect(layout.inside).toBe(true);
				expect(layout.overflow).toBe(0);
			}
			await checkbox.focus();
			await checkbox.press('Space');
			await expect(checkbox).not.toBeChecked();
			await checkbox.press('Space');
			await expect(checkbox).toBeChecked();
			await expect(note).toContainText('4000');
		}
	);
}
