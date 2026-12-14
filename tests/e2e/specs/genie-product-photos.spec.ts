/** The photo service can be slower than the conversation or fail independently. */
import { expect, test } from '@playwright/test';
import { item, matrix, mockGenie, send } from '../lib/genieMock';
import { instance } from '../lib/instance';

const sizes = [
	...matrix,
	...matrix
		.filter((entry) => entry.width === 1440)
		.map((entry) => ({
			...entry,
			tag: entry.lang + '-1512',
			viewport: { width: 1512, height: 804 },
		})),
];
for (const { tag, lang, viewport, workspace } of sizes) {
	test(
		tag +
			' keeps a stable, usable product card before and after photo delivery',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			let release!: () => void;
			const pending = new Promise<void>((resolve) => {
				release = resolve;
			});
			await page.route('**/photo-*.svg', async (route) => {
				await pending;
				if (route.request().url().endsWith('photo-0.svg'))
					return route.abort('failed');
				await route.fulfill({
					contentType: 'image/svg+xml',
					body: '<svg xmlns="http://www.w3.org/2000/svg" width="92" height="120"><rect width="92" height="120" rx="6" fill="#93b8ab"/></svg>',
				});
			});
			const models = [
				'GW125/261-ESA-LCN-G10',
				'GW120K-HT',
				'GW100K-ET-G10',
			] as const;
			const items = models.map((model, i) => ({
				...item(4200 + i),
				brand: 'GoodWe',
				model,
				title:
					'GoodWe ' +
					model +
					(i === 0
						? ' (125 kW / ' +
							(lang === 'de' ? '261,25' : '261') +
							' kWh ' +
							(lang === 'de'
								? 'All-in-One-Speicherschrank'
								: 'all-in-one storage cabinet') +
							')'
						: ''),
				sku: 'DLK-GOODWE-' + model.replace(/[^a-z0-9]/gi, ''),
				image_url: '/photo-' + i + '.svg',
				key_specs: [
					{ label: 'AC', value: '120 kW' },
					{ label: 'PV', value: '180 kW' },
					{
						label:
							lang === 'de'
								? 'Nennkapazität'
								: 'Nominal capacity',
						value: '261.25 kWh',
					},
					{ label: lang === 'de' ? 'Phasen' : 'Phases', value: '3' },
				],
			}));
			state.tools = [
				{
					name: 'search_ci_products',
					output: {
						items,
						follow_ups: [
							lang === 'de'
								? 'Modelle vergleichen'
								: 'Compare models',
						],
					},
				},
			];
			state.text =
				lang === 'de'
					? 'Ich habe [GW125/261-ESA-LCN-G10](/p1/), [GW120K-HT](/p2/) und [GW100K-ET-G10](/p3/) gefunden. Welches Modell möchten Sie prüfen?'
					: 'I found [GW125/261-ESA-LCN-G10](/p1/), [GW120K-HT](/p2/) and [GW100K-ET-G10](/p3/). Which model would you like to check?';
			await page.goto(instance().url + workspace, {
				waitUntil: 'domcontentloaded',
			});
			const cards = page.locator('.g-pcard');
			const photos = cards.locator('.g-pcard-pedestal');
			const title = cards.first().locator('.g-pcard-title');
			const checkUnits = async () => {
				const ranges = await title.evaluate((el) => {
					const content = el.firstChild!;
					const text = content.textContent!.replace(/\s/g, ' ');
					return Array.from(
						text.matchAll(/\d+(?:[.,]\d+)? kWh?\b/g),
						(match) => {
							const range = document.createRange();
							range.setStart(content, match.index!);
							range.setEnd(
								content,
								match.index! + match[0].length
							);
							return {
								value: match[0],
								lines: new Set(
									Array.from(range.getClientRects(), (r) =>
										Math.round(r.top)
									)
								).size,
							};
						}
					);
				});
				expect(ranges).toEqual([
					{ value: '125 kW', lines: 1 },
					{
						value: lang === 'de' ? '261,25 kWh' : '261 kWh',
						lines: 1,
					},
				]);
			};
			const layout = () =>
				cards.evaluateAll((nodes) =>
					nodes.map((el) => {
						const view = el
							.closest('.g-stream')!
							.getBoundingClientRect();
						const box = el
							.querySelector('.g-pcard-acts')!
							.getBoundingClientRect();
						return {
							y: Math.round(box.top - view.top),
							visible:
								box.bottom + 12 <= view.bottom &&
								box.top >= view.top,
							overflow: el.scrollWidth - el.clientWidth,
						};
					})
				);
			let first!: Awaited<ReturnType<typeof layout>>;
			try {
				await send(page, 'goodwe');
				await expect(cards).toHaveCount(3);
				await page.evaluate(() => document.fonts.ready);
				await expect(photos).toHaveCount(3);
				// The reply position observer aligns the new cards after layout.
				// Keep all photos blocked until the first action is actually in view.
				await expect
					.poll(async () => (await layout())[0]?.visible)
					.toBe(true);
				first = await layout();
				await checkUnits();
				await expect(photos.first()).toContainText('GoodWe');
				await expect(photos.first()).toHaveAttribute(
					'aria-hidden',
					'true'
				);
				await expect(photos.first().locator('img')).toHaveCSS(
					'opacity',
					'0'
				);
			} finally {
				release();
			}
			await expect(photos.first().locator('img')).toHaveCount(0);
			await expect(photos.first()).toContainText('GoodWe');
			await expect(photos.nth(1).locator('img')).toHaveCSS(
				'opacity',
				'1'
			);
			await expect(photos.nth(1)).not.toContainText('GoodWe');
			const result = await layout();
			await checkUnits();
			expect(result).toEqual(first);
			expect(result.every((r) => r.overflow <= 1)).toBeTruthy();
			expect(result[0]!.visible).toBeTruthy();
			if (viewport.width >= 1440)
				expect(result.every((r) => r.visible)).toBeTruthy();
			await expect(cards.first().locator('.g-pcard-cta')).toHaveAttribute(
				'href',
				'/document.pdf'
			);
			await expect(cards.first().locator('.g-pcard-draft')).toBeEnabled();
			expect(state.writes).toHaveLength(0);
		}
	);
}
