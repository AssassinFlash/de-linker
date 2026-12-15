import { expect, test, type Page } from '@playwright/test';
import { seedConsentCookies } from '../lib/consent';
import { instance } from '../lib/instance';

test.use({ reducedMotion: 'reduce' });

const copy = {
	en: {
		path: '/',
		heading: ['Linking Value.', 'Serving You.'],
	},
	de: {
		path: '/de/',
		heading: ['Wert verbinden.', 'Für Sie da.'],
	},
} as const;

async function expectVisibleImagesLoaded(page: Page) {
	await page.evaluate(async () => {
		const step = window.innerHeight;
		for (let y = 0; y < document.body.scrollHeight; y += step) {
			window.scrollTo(0, y);
			await new Promise((resolve) => setTimeout(resolve, 120));
		}
		window.scrollTo(0, 0);
	});
	await expect
		.poll(() =>
			page.evaluate(() =>
				Array.from(document.images)
					.filter((image) => {
						const rect = image.getBoundingClientRect();
						if (rect.width <= 0 || rect.height <= 0) return false;
						const style = getComputedStyle(image);
						return (
							style.display !== 'none' &&
							style.visibility !== 'hidden'
						);
					})
					.filter(
						(image) => !image.complete || image.naturalWidth === 0
					)
					.map((image) => image.currentSrc || image.src)
			)
		)
		.toEqual([]);
}

for (const language of ['en', 'de'] as const) {
	for (const width of [1440, 390]) {
		test(`${language} ${width}: architectural homepage parity`, async ({
			page,
		}) => {
			const { path, heading } = copy[language];
			await page.setViewportSize({
				width,
				height: width === 390 ? 844 : 900,
			});
			await seedConsentCookies(page.context(), instance().url);
			const initialVideoRequests: string[] = [];
			page.on('request', (request) => {
				const url = new URL(request.url());
				if (/\.(mp4|webm)$/i.test(url.pathname))
					initialVideoRequests.push(url.pathname);
			});
			await page.goto(instance().url + path, { waitUntil: 'load' });
			await page.evaluate(() => document.fonts.ready);
			expect(initialVideoRequests).toEqual([]);
			expect(
				await page.evaluate(() => document.documentElement.scrollWidth)
			).toBeLessThanOrEqual(width);
			const title = page.locator('h1.hero-title');
			await expect(title).toContainText(heading[0]);
			await expect(title).toContainText(heading[1]);
			await expect(
				page.locator('#capabilities [data-capability-card]')
			).toHaveCount(4);
			const pillars = page.locator(
				'#linker-standard [data-lk-pillar-tab]'
			);
			await expect(pillars).toHaveCount(4);
			await pillars.nth(1).click();
			await expect(pillars.nth(1)).toHaveAttribute(
				'aria-pressed',
				'true'
			);
			await expect(pillars.nth(0)).toHaveAttribute(
				'aria-pressed',
				'false'
			);
			const sceneTabs = page.locator('#solutions [data-lk-scene-tab]');
			await expect(sceneTabs).toHaveCount(4);
			await sceneTabs.nth(1).click();
			await expect(sceneTabs.nth(1)).toHaveAttribute(
				'aria-selected',
				'true'
			);
			const panel = page.locator(
				'#solutions [data-lk-scene-panel]:not([hidden])'
			);
			await expect(panel).toHaveCount(1);
			const hotspots = panel.locator('[data-lk-hotspot]');
			await expect(hotspots).toHaveCount(3);
			await hotspots.nth(1).click();
			await expect(hotspots.nth(1)).toHaveAttribute(
				'aria-pressed',
				'true'
			);
			const genie = page.locator('#genie-workbench.hero-cinematic');
			await expect(genie).toBeVisible();
			await expect(genie.locator('.hero-prompt')).toBeVisible();
			await expect(genie.locator('.hero-send')).toBeVisible();
			await expect(genie.locator('.hero-capsule')).toHaveCount(3);
			for (const selector of [
				'#living-proof-tools',
				'#systemportfolio',
				'#praxis',
				'#living-proof-guides',
				'#home-flagship-strip',
				'#contact',
			]) {
				await expect(page.locator(selector)).toBeVisible();
			}
			const portfolio = page.locator('#systemportfolio');
			const items = portfolio.locator('[data-lk-item]');
			await expect(items).toHaveCount(16);
			await expect(
				portfolio.locator('[data-lk-item]:visible')
			).toHaveCount(8);
			const brand = portfolio.locator('[data-lk-brand="GoodWe"]');
			await brand.click();
			await expect(brand).toHaveAttribute('aria-pressed', 'true');
			const goodwe = await items.evaluateAll(
				(nodes) =>
					nodes.filter(
						(node) => node.getAttribute('data-brand') === 'GoodWe'
					).length
			);
			await expect(
				portfolio.locator('[data-lk-item]:visible')
			).toHaveCount(goodwe);
			await portfolio.locator('[data-lk-brand="ALL"]').click();
			await expect(
				portfolio.locator('[data-lk-item]:visible')
			).toHaveCount(8);
			const expand = portfolio.locator('[data-lk-expand]');
			await expand.click();
			await expect(expand).toHaveAttribute('aria-expanded', 'true');
			await expect(
				portfolio.locator('[data-lk-item]:visible')
			).toHaveCount(16);
			const guides = page.locator('#living-proof-guides .lp-guide-card');
			await expect(guides).toHaveCount(3);
			const widths: number[] = [];
			for (let index = 0; index < 3; index++) {
				await guides.nth(index).scrollIntoViewIfNeeded();
				const box = await guides.nth(index).boundingBox();
				expect(box).not.toBeNull();
				if (box) widths.push(box.width);
			}
			expect(
				Math.max(...widths) - Math.min(...widths)
			).toBeLessThanOrEqual(1);
			await page.locator('#contact').scrollIntoViewIfNeeded();
			await expectVisibleImagesLoaded(page);
			expect(
				await page.evaluate(() => [
					localStorage.length,
					sessionStorage.length,
				])
			).toEqual([0, 0]);
		});
	}
}
