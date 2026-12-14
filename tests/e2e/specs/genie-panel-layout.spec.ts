import { test, expect } from '@playwright/test';
import { instance } from '../lib/instance';
import { mockGenie } from '../lib/genieMock';
import { expectGeniePanel } from '../lib/genie-panel-layout';

test.use({ hasTouch: true });

for (const lang of ['en', 'de']) {
	for (const workspace of [false, true]) {
		test(
			lang +
				' Genie ' +
				(workspace ? 'workspace' : 'dock') +
				' keeps help, retry and input reachable',
			async ({ page }) => {
				const state = await mockGenie(page, {
					width: 1440,
					height: 900,
				});
				state.mode = 'denied';
				const path = workspace
					? lang === 'de'
						? '/de/genie/'
						: '/genie/'
					: lang === 'de'
						? '/de/kontakt/'
						: '/contact/';
				await page.goto(instance().url + path, {
					waitUntil: 'domcontentloaded',
				});
				const opener = page.locator('a.linker-form-assistant').first();
				if (!workspace) await opener.press('Enter');
				const retry = page.locator('.g-fault-btn');
				await expect(retry).toBeVisible();
				await expectGeniePanel(page);
				if (!workspace) {
					await page.keyboard.press('Escape');
					await expect(opener).toBeFocused();
					await opener.press('Enter');
				}
				state.mode = 'ok';
				await retry.click();
				const field = page.locator('.g-comp-in');
				await field.fill('Speicherauslegung '.repeat(15));
				for (const [width, height] of [
					[1440, 900],
					[768, 900],
					[390, 844],
					[320, 568],
					[667, 390],
				] as const) {
					await page.setViewportSize({ width, height });
					await expectGeniePanel(page);
					const help = page.locator('.g-help summary');
					await help.click();
					const links = page.locator('.g-help nav a');
					await expect(links.last()).toBeVisible();
					await links.last().focus();
					await expect(links.last()).toBeInViewport();
					await expectGeniePanel(page);
					await page.keyboard.press('Escape');
					await expect(help).toBeFocused();
					await expect(field).toHaveValue(
						'Speicherauslegung '.repeat(15)
					);
				}
				expect(state.requests).toHaveLength(0);
			}
		);
	}

	test(
		lang + ' Genie history returns to the composer with its attachments',
		async ({ page }) => {
			const state = await mockGenie(page, { width: 320, height: 568 });
			await page.goto(
				instance().url + (lang === 'de' ? '/de/genie/' : '/genie/'),
				{ waitUntil: 'domcontentloaded' }
			);
			const open = page.locator('.g-head .g-ws-rail-btn');
			const close = page.locator('.g-rail .g-ws-rail-btn');
			const field = page.locator('.g-comp-in');
			const text =
				'TechnischeAuslegung-und-Verlaufsprotokoll-Batteriespeicher-Industriepark-Aufnahme';
			await field.fill(text.repeat(4));
			await page.locator('.g-comp input[type=file]').setInputFiles(
				[1, 2, 3].map((i) => ({
					name: text + '-' + i + '.csv',
					mimeType: 'text/csv',
					buffer: Buffer.from('column,x\nvalue,1'),
				}))
			);
			for (const viewport of [
				{ width: 320, height: 568 },
				{ width: 667, height: 390 },
			]) {
				await page.setViewportSize(viewport);
				await expect(page.locator('.g-picks .g-opt-btn')).toHaveCount(
					3
				);
				await expectGeniePanel(page);
				await open.tap();
				await expect(close).toBeFocused();
				await expect(field).toBeHidden();
				if (viewport.width === 320) await page.keyboard.press('Escape');
				else await close.tap();
				await expect(open).toBeFocused();
				await expect(field).toHaveValue(text.repeat(4));
				await expectGeniePanel(page);
			}
			expect(state.requests).toHaveLength(0);
		}
	);

	test(
		lang +
			' a single interrupted Genie download preserves the product choices',
		async ({ page }) => {
			const state = await mockGenie(page, { width: 320, height: 568 });
			const urls: string[] = [];
			await page.route('**/build/genie.js*', (route) => {
				urls.push(route.request().url());
				return urls.length === 1
					? route.abort('connectionclosed')
					: route.continue();
			});
			const path =
				lang === 'de'
					? '/de/produkt/saj-h2-10k-t3/'
					: '/product/saj-h2-10k-t3/';
			await page.goto(instance().url + path, {
				waitUntil: 'domcontentloaded',
			});
			await page.locator('.linker-genie-open').first().tap();
			await expect(page.locator('.g-comp-in')).toBeVisible();
			await page.evaluate(() => document.fonts.ready);
			const choices = page.locator('.g-stream .g-opts-grid button');
			await expect(choices).toHaveCount(3);
			for (const choice of await choices.all()) {
				await expect(choice).toBeInViewport({ ratio: 1 });
				await choice.tap({ trial: true });
				const box = await choice.boundingBox();
				expect(
					Math.min(box!.width, box!.height)
				).toBeGreaterThanOrEqual(44);
				expect(
					await choice.evaluate((el) => {
						const r = el.getBoundingClientRect();
						const stream = el
							.closest('.g-stream')!
							.getBoundingClientRect();
						const input = el
							.closest('.g-shell')!
							.querySelector('.g-comp-in')!
							.getBoundingClientRect();
						return Math.min(
							r.top - stream.top,
							input.top - r.bottom,
							stream.bottom - r.bottom
						);
					})
				).toBeGreaterThanOrEqual(4);
			}
			await expect(page.locator('.g-comp-btn')).toBeInViewport({
				ratio: 1,
			});
			await expect(
				page.locator('[data-linker-genie-load-error]')
			).toHaveCount(0);
			expect(urls).toHaveLength(2);
			expect(urls[1]).toBe(urls[0]);
			expect(state.caps).toHaveLength(1);
			expect(state.requests).toHaveLength(0);
		}
	);

	test(
		lang + ' Genie workspace leaves room around the retry panel',
		async ({ page }) => {
			const state = await mockGenie(page, { width: 320, height: 568 });
			let attempts = 0;
			let missingStyle = false;
			await page.route('**/build/genie.css*', (route) => {
				missingStyle = true;
				return route.abort();
			});
			await page.route('**/build/genie.js*', (route) => {
				attempts += 1;
				return attempts <= 2 ? route.abort() : route.continue();
			});
			await page.goto(
				instance().url + (lang === 'de' ? '/de/genie/' : '/genie/'),
				{ waitUntil: 'domcontentloaded' }
			);
			const panel = page.locator('[data-linker-genie-load-error]');
			const retry = panel.getByRole('button');
			await expect(retry).toBeFocused();
			for (const [width, height] of [
				[320, 568],
				[390, 844],
				[1440, 900],
			] as const) {
				await page.setViewportSize({ width, height });
				await retry.tap({ trial: true });
				await expect(retry).toBeInViewport({ ratio: 1 });
				const gap = await panel.evaluate((el) => {
					const box = el.getBoundingClientRect();
					const host = el.parentElement!.getBoundingClientRect();
					return {
						left: box.left - host.left,
						right: host.right - box.right,
						top: box.top - host.top,
						bottom: host.bottom - box.bottom,
					};
				});
				expect(Math.min(...Object.values(gap))).toBeGreaterThanOrEqual(
					16
				);
				expect(Math.abs(gap.left - gap.right)).toBeLessThanOrEqual(1);
				expect(Math.abs(gap.top - gap.bottom)).toBeLessThanOrEqual(1);
			}
			expect(missingStyle).toBe(true);
			expect(attempts).toBe(2);
			await retry.tap();
			await expect(panel).toHaveCount(0);
			await expect(page.locator('.g-comp-in')).toBeVisible();
			expect(attempts).toBe(3);
			expect(state.requests).toHaveLength(0);
		}
	);

	test(
		lang + ' Genie script failure keeps close and retry usable',
		async ({ page }) => {
			await mockGenie(page, { width: 1440, height: 900 });
			await page.route('**/build/genie.js*', (route) => route.abort());
			await page.goto(
				instance().url +
					(lang === 'de'
						? '/de/produkt/saj-h2-10k-t3/'
						: '/product/saj-h2-10k-t3/'),
				{ waitUntil: 'domcontentloaded' }
			);
			const opener = page.locator('.linker-genie-open').first();
			await opener.click();
			const buttons = page.locator(
				'[data-linker-genie-load-error] button'
			);
			await expect(buttons).toHaveCount(2);
			await page.setViewportSize({ width: 320, height: 568 });
			for (const button of await buttons.all()) {
				await button.tap({ trial: true });
				await expect(button).toBeInViewport({ ratio: 1 });
				expect(
					await button.evaluate((el) => {
						const text = document.createRange();
						text.selectNodeContents(el);
						return (
							el.scrollWidth <= el.clientWidth &&
							text.getClientRects().length === 1
						);
					})
				).toBe(true);
				const rect = await button.boundingBox();
				expect(
					Math.min(rect!.height, rect!.width)
				).toBeGreaterThanOrEqual(44);
			}
			await buttons.first().tap();
			await expect(buttons.first()).toBeHidden();
		}
	);
}
