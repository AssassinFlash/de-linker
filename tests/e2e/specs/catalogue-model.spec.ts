/**
 * A power filter can hide a series' default model. The other choices
 * still own every customer action and the corresponding localized links.
 */
import { expect, test } from '@playwright/test';

import { seedConsentCookies } from '../lib/consent';
import { instance } from '../lib/instance';

for (const lang of ['en', 'de'] as const) {
	const mobile = lang === 'de';
	const shop = mobile ? '/de/produkte/' : '/products/';
	const other = mobile ? 'en' : 'de';
	const model = 'H2-12K-T3';

	test(
		lang +
			' filtered catalogue keeps the selected model across actions and search',
		async ({ page, context }) => {
			await seedConsentCookies(context);
			await page.setViewportSize(
				mobile
					? { width: 390, height: 844 }
					: { width: 1440, height: 960 }
			);
			await page.goto(
				instance().url + shop + '?brand=saj&kw_min=10&kw_max=15'
			);
			const choice = page.locator(
				'[data-linker-select-product][title="' + model + '"]'
			);
			const card = page
				.locator('[data-linker-family-card]')
				.filter({ has: choice });
			await expect(choice).toBeVisible();
			await expect(
				card.locator('[data-linker-select-product][title*="25K"]')
			).toHaveCount(0);
			const id = await choice.getAttribute('data-linker-select-product');
			expect(id).toBeTruthy();
			await choice.click();
			await expect(choice).toHaveAttribute('aria-current', 'true');
			await expect(card).toHaveAttribute('data-sku', 'DLK-SAJ-H212KT3');
			await expect(card.locator('[data-card-view]')).toHaveAttribute(
				'href',
				/\/saj-h2-12k-t3\//
			);
			const add = card.locator('[data-card-atc]');
			const target = await add.evaluate(
				(link: HTMLAnchorElement) => link.href
			);
			expect(new URL(target).searchParams.get('add-to-cart')).toBe(id);
			const quote = await card
				.locator('[data-linker-direct-inquiry]')
				.getAttribute('data-linker-direct-inquiry');
			expect(JSON.parse(quote!)).toMatchObject({
				product_id: Number(id),
				sku: 'DLK-SAJ-H212KT3',
			});
			const search = page.locator('#search-box');
			await search.fill(model);
			await expect(page).toHaveURL(
				(url) => url.searchParams.get('q') === model
			);
			const help = page.locator(
				'.linker-contact-products [data-linker-direct-inquiry]'
			);
			const selection = await help.getAttribute(
				'data-linker-direct-inquiry'
			);
			expect(JSON.parse(selection!).selection).toMatchObject({
				q: model,
				brand: 'saj',
				kw_min: 10,
				kw_max: 15,
			});
			await page.reload();
			await expect(search).toHaveValue(model);
			await page
				.locator(
					'[data-linker-language-choice="' + other + '"]:visible'
				)
				.first()
				.click();
			await expect(page).toHaveURL(
				(url) =>
					url.pathname ===
						(mobile ? '/products/' : '/de/produkte/') &&
					url.searchParams.get('q') === model &&
					url.searchParams.get('brand') === 'saj'
			);
			await expect(
				page.locator(
					'[data-linker-family-card][data-sku="DLK-SAJ-H212KT3"]'
				)
			).toBeVisible();
		}
	);

	test(
		lang +
			' an empty family response opens the requested model instead of the original',
		async ({ page, context }) => {
			await seedConsentCookies(context);
			await page.route('**/family-cards?*', (route) =>
				route.fulfill({ json: [] })
			);
			await page.goto(
				instance().url + shop + '?brand=saj&kw_min=10&kw_max=15'
			);
			await page
				.locator('[data-linker-select-product][title="' + model + '"]')
				.click();
			await expect(page).toHaveURL(/\/saj-h2-12k-t3\//);
			await expect(page.locator('main').first()).toContainText(model);
		}
	);
}
