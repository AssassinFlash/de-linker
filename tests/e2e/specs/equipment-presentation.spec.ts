import { expect, test } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';
import { instance } from '../lib/instance';

async function openPage(page: Page, path: string, width: number) {
	await page.setViewportSize({ width, height: width === 390 ? 844 : 900 });
	const response = await page.goto(instance().url + path);
	expect(response?.status()).toBe(200);
	await page.evaluate(() => document.fonts.ready);
	expect(
		await page.evaluate(
			() =>
				document.documentElement.scrollWidth -
				document.documentElement.clientWidth
		)
	).toBe(0);
}

function cardsPerRow(cards: Locator) {
	return cards.evaluateAll((elements) => {
		const counts = new Map<number, number>();
		for (const card of elements) {
			const top = Math.round(card.getBoundingClientRect().top);
			counts.set(top, (counts.get(top) ?? 0) + 1);
		}
		return [...counts.values()];
	});
}

async function expectStartAligned(cells: Locator) {
	const alignment = await cells.evaluateAll((elements) => [
		...new Set(elements.map((el) => getComputedStyle(el).textAlign)),
	]);
	expect(alignment.length).toBeGreaterThan(0);
	for (const value of alignment) expect(['start', 'left']).toContain(value);
}

const routes = {
	en: {
		residential: '/solution/residential-storage/',
		solution: '/solution/commercial-storage/',
		compliance: '/eu-grid-compliance/vde-ar-n-4105-vs-4110/',
		brand: '/inverter-battery-compatibility/pylontech/',
		compare: '/compare-products/',
	},
	de: {
		residential: '/de/loesung/heimspeicher/',
		solution: '/de/loesung/gewerbespeicher/',
		compliance: '/de/eu-netzkonformitaet/vde-ar-n-4105-vs-4110/',
		brand: '/de/wechselrichter-speicher-kompatibilitaet/pylontech/',
		compare: '/de/produkte-vergleichen/',
	},
};

test('German utility engineering headings leave room for the disclosure controls', async ({
	page,
}) => {
	await openPage(page, '/de/loesung/grossspeicher/', 1024);
	const summaries = page.locator(
		'#engineering .us-engineering-feature > summary'
	);
	await expect(summaries).toHaveCount(4);
	const decline = page.getByRole('button', {
		name: 'Alle ablehnen',
		exact: true,
	});
	if (await decline.isVisible()) await decline.click();
	for (const width of [1024, 1140, 1440, 390]) {
		await page.setViewportSize({ width, height: 900 });
		const visible = summaries.filter({ visible: true });
		const controls = page.locator(
			'#engineering .us-engineering-dock button'
		);
		const steps = width === 390 ? 4 : 1;
		for (let index = 0; index < steps; index++) {
			if (width === 390) {
				await controls.nth(index).click();
				await expect(summaries.nth(index)).toBeVisible();
			}
			await expect(visible).toHaveCount(width === 390 ? 1 : 4);
			const collisions = await visible.evaluateAll((nodes) =>
				nodes
					.filter((node) => {
						const title = node.querySelector('h3')!;
						const right = node.getBoundingClientRect().right;
						const marker = parseFloat(
							getComputedStyle(node, '::after').width
						);
						return (
							title.scrollWidth > title.clientWidth + 1 ||
							title.getBoundingClientRect().right + marker >
								right + 1 ||
							right > document.documentElement.clientWidth + 1
						);
					})
					.map((n) => n.textContent?.trim())
			);
			expect(collisions, String(width)).toEqual([]);
		}
	}
});

for (const [locale, paths] of Object.entries(routes)) {
	for (const width of [1440, 390]) {
		test(`${locale} ${width}: readable residential equipment cards`, async ({
			page,
		}) => {
			await openPage(page, paths.residential, width);
			const cards = page.locator('.lk-solution-products .lk-model-card');
			await expect(cards).toHaveCount(9);
			expect(await cardsPerRow(cards)).toEqual(
				width === 1440 ? [3, 3, 3] : Array(9).fill(1)
			);
			const geometry = await cards.evaluateAll((elements) =>
				elements.map((card) => {
					const rect = card.getBoundingClientRect();
					const meta = card
						.querySelector('.lk-equipment-meta')!
						.getBoundingClientRect();
					const text = [
						'.lk-equipment-brand',
						'.lk-model-card-link',
						'button[data-linker-direct-inquiry]',
					].map((key) => {
						const el = card.querySelector<HTMLElement>(key)!;
						const box = el.getBoundingClientRect();
						const range = document.createRange();
						range.selectNodeContents(el);
						const lines = new Set(
							Array.from(range.getClientRects()).map((r) =>
								Math.round(r.top)
							)
						);
						return {
							lines: lines.size,
							width: box.width,
							height: box.height,
							overflow: Math.max(
								box.right - rect.right,
								rect.left - box.left,
								rect.top - box.top,
								box.bottom - rect.bottom,
								el.scrollWidth - el.clientWidth
							),
						};
					});
					return {
						model: card.querySelector('.lk-model-card-link')!
							.textContent,
						metaWidth: meta.width,
						text,
					};
				})
			);
			for (const row of geometry) {
				const label = row.model ?? 'model';
				expect(row.metaWidth, label).toBeGreaterThanOrEqual(150);
				for (const box of row.text) {
					expect(box.overflow, label).toBeLessThanOrEqual(1);
					expect(box.lines, label).toBeGreaterThan(0);
					expect(box.lines, label).toBeLessThanOrEqual(2);
				}
				const quote = row.text[2]!;
				expect(quote.lines, label).toBe(1);
				expect(quote.height, label).toBeGreaterThanOrEqual(44);
				expect(quote.width, label).toBeGreaterThanOrEqual(88);
			}
		});

		test(`${locale} ${width}: commercial equipment grid and engineering tables`, async ({
			page,
		}) => {
			await openPage(page, paths.solution, width);
			const products = page.locator('.lk-solution-products');
			const cards = products.locator('.lk-model-links > li');
			await expect(cards).toHaveCount(8);
			if (width === 1440)
				expect(await cardsPerRow(cards)).toEqual([4, 4]);
			await expect(
				cards.locator('.lk-arch-idx[aria-hidden="true"]')
			).toHaveCount(8);
			await expect(
				cards.locator(
					'img[alt]:not([alt=""])[loading="lazy"][decoding="async"]'
				)
			).toHaveCount(8);
			await expect(
				cards.locator(
					'button[type="button"][data-linker-direct-inquiry]'
				)
			).toHaveCount(8);
			await expect(cards.locator('a button')).toHaveCount(0);

			for (const [selector, size] of [
				['.lk-equipment-media', 56],
				['.lk-sol-row-thumb', 48],
			] as const) {
				const frames = page.locator(selector);
				const measurements = await frames.evaluateAll(
					async (elements) =>
						Promise.all(
							elements.map(async (frame) => {
								const image = frame.querySelector('img')!;
								image.loading = 'eager';
								await image.decode();
								const photo = image.getBoundingClientRect();
								const box = frame.getBoundingClientRect();
								return {
									model: frame
										.closest(
											'.lk-model-card, .lk-sol-row-model'
										)!
										.querySelector('.lk-model-card-link')!
										.textContent!.trim(),
									frame: [box.width, box.height],
									image: [photo.width, photo.height],
									fit: getComputedStyle(image).objectFit,
									overflow: Math.max(
										0,
										box.top - photo.top,
										box.left - photo.left,
										photo.bottom - box.bottom,
										photo.right - box.right
									),
								};
							})
						)
				);
				expect(measurements.map((item) => item.model)).toContainEqual(
					expect.stringContaining('GW112.6-BAT-AC-G10')
				);
				for (const item of measurements) {
					expect(item.frame, item.model).toEqual([size, size]);
					expect(item.image, item.model).toEqual([
						size - 10,
						size - 10,
					]);
					expect(item.fit, item.model).toBe('contain');
					expect(item.overflow, item.model).toBeLessThanOrEqual(0.5);
				}
			}

			const gridGap = await products.evaluate(
				(el) =>
					el.querySelector('.lk-model-links')!.getBoundingClientRect()
						.top -
					el.querySelector('h2')!.getBoundingClientRect().bottom
			);
			expect(gridGap).toBeGreaterThanOrEqual(20);
			const matrices = page.locator('.lk-sol-matrix');
			const gaps = await matrices.evaluateAll((items) =>
				items.map(
					(el) =>
						el
							.querySelector('.lk-sol-table-frame')!
							.getBoundingClientRect().top -
						el.querySelector('p')!.getBoundingClientRect().bottom
				)
			);
			expect(gaps.length).toBeGreaterThan(0);
			for (const gap of gaps) expect(gap).toBeGreaterThanOrEqual(20);
			await expectStartAligned(matrices.locator('th, td'));
		});

		test(`${locale} ${width}: the VDE hub exposes sixteen matched project actions`, async ({
			page,
		}) => {
			await openPage(page, paths.compliance, width);
			const cards = page.locator('.lk-ch-models > article');
			await expect(cards).toHaveCount(16);
			if (width === 1440)
				expect(await cardsPerRow(cards)).toEqual([4, 4, 4, 4]);
			await expect(
				cards.locator('button[data-linker-direct-inquiry]')
			).toHaveCount(16);
			await expect(
				cards.locator('a[href^="https://wa.me/8613312892178"]')
			).toHaveCount(16);
			await expect(cards.locator('a button')).toHaveCount(0);
			const actions = page.locator(
				'.lk-handoff-copy + .lk-inquiry-actions a'
			);
			await expect(actions).toHaveCount(2);
			for (const action of await actions.all()) {
				await expect(action).toHaveCSS('text-decoration-line', 'none');
			}
			const quote = page.locator('.lk-inquiry-handoff a.lk-quote-pill');
			await expect(quote).toHaveCSS(
				'background-color',
				'rgb(255, 255, 255)'
			);
			await expect(quote).toHaveCSS('color', 'rgb(9, 23, 18)');
			const chat = page.locator('.lk-inquiry-handoff a.lk-wa-pill');
			await expect(chat).toHaveCSS(
				'background-color',
				'rgb(19, 122, 84)'
			);
			await expect(chat).toHaveCSS('color', 'rgb(255, 255, 255)');
		});

		test(`${locale} ${width}: Pylontech mark and model cards retain their contrast`, async ({
			page,
		}) => {
			await openPage(page, paths.brand, width);
			const logo = page.locator('.lk-brand-compat-logo');
			await expect(logo).toBeVisible();
			await expect(logo).toHaveCSS(
				'background-color',
				'rgba(0, 0, 0, 0)'
			);
			await expect(logo).toHaveCSS('filter', 'brightness(0) invert(1)');
			const models = page.locator('.lk-brand-compat-models');
			await models.locator('summary').click();
			await expect(
				models
					.locator(
						'li img[alt]:not([alt=""])[loading="lazy"][decoding="async"]'
					)
					.first()
			).toBeVisible();
		});

		test(`${locale} ${width}: selected comparison headers align with their values`, async ({
			page,
		}) => {
			await openPage(page, paths.compare + '?ids=6321,1961,1959', width);
			const table = page.locator('.linker-compare-table');
			await expect(table.locator('.linker-compare-name')).toHaveCount(3);
			await expectStartAligned(table.locator('th, td'));
		});
	}
}
