import { expect, test } from '@playwright/test';
import { instance } from '../lib/instance';

const solutions = [
	'/solution/',
	'/solution/residential-storage/',
	'/solution/commercial-storage/',
	'/solution/utility-storage/',
	'/de/loesung/',
	'/de/loesung/heimspeicher/',
	'/de/loesung/gewerbespeicher/',
	'/de/loesung/grossspeicher/',
];

for (const path of solutions) {
	test(`the primary toolkit action has accessible contrast on ${path}`, async ({
		page,
	}) => {
		await page.goto(instance().url + path);
		const primary = page.locator(
			'#engineering-matrices .lk-sol-toolkit-bar a:first-child'
		);
		await expect(primary).toHaveCSS('color', 'rgb(255, 255, 255)');
		const contrastWithWhite = await primary.evaluate((el) => {
			const rgb = getComputedStyle(el)
				.backgroundColor.match(/\d+/g)!
				.slice(0, 3)
				.map(Number);
			const linear = rgb.map((value) => {
				const channel = value / 255;
				return channel <= 0.04045
					? channel / 12.92
					: ((channel + 0.055) / 1.055) ** 2.4;
			});
			const luminance =
				linear[0]! * 0.2126 + linear[1]! * 0.7152 + linear[2]! * 0.0722;
			return 1.05 / (luminance + 0.05);
		});
		expect(contrastWithWhite).toBeGreaterThanOrEqual(6.9);
	});
}

for (const width of [390, 1440]) {
	test(`the German product controls and threshold comparison fit at ${width}px`, async ({
		page,
	}) => {
		await page.setViewportSize({
			width,
			height: width === 390 ? 844 : 900,
		});
		await page.goto(
			instance().url + '/de/produkt/goodwe-gw29-999k-eta-g20/'
		);
		const tools = page.locator('.pdp-product-tools');
		await expect(tools.getByText('Vergleichen', { exact: true })).toHaveCSS(
			'white-space',
			'nowrap'
		);
		const layout = await page.locator('.pdp-intro-facts').evaluate((el) => {
			const boxes = Array.from(el.children, (fact) =>
				fact.getBoundingClientRect()
			);
			const last = el.lastElementChild!.getBoundingClientRect();
			return {
				count: boxes.length,
				lastWidth: last.width,
				width: el.getBoundingClientRect().width,
				lastRight: last.right,
				right: el.getBoundingClientRect().right,
			};
		});
		expect(layout.count).toBe(5);
		expect(Math.abs(layout.lastRight - layout.right)).toBeLessThan(1);
		if (width === 390) {
			expect(Math.abs(layout.width - layout.lastWidth)).toBeLessThan(1);
			const headers = page.locator('.lk-grid-threshold-table thead');
			await expect(headers).toHaveCSS('clip-path', 'none');
			const models = headers.locator('th:has(.pdp-pairing-media img)');
			await expect(models).toHaveText([
				/GW29\.999K-ETA-G20/,
				/GW30K-ETA-G20/,
			]);
			for (const model of await models.all()) {
				await expect(model.locator('img')).toBeVisible();
			}
			const rows = page.locator('.lk-grid-threshold-table tbody tr');
			await expect(rows).toHaveCount(4);
			for (const row of await rows.all()) {
				await expect(row).toHaveCSS('display', 'grid');
				const values = await row.locator('td').evaluateAll((cells) =>
					cells.map((cell) => {
						const box = cell.getBoundingClientRect();
						return {
							top: box.top,
							right: box.right,
							label: cell.getAttribute('data-label'),
						};
					})
				);
				expect(values.length).toBe(2);
				expect(values[0]!.label).toBeTruthy();
				expect(values[1]!.label).toBeTruthy();
				expect(values[0]!.top).toBe(values[1]!.top);
				expect(values[1]!.right).toBeLessThanOrEqual(width);
			}
		}
	});
}
