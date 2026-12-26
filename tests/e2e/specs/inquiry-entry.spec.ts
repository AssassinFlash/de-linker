/** A native product add is consumed once before editing the inquiry draft. */
import { expect, test } from '@playwright/test';
import { instance } from '../lib/instance';

test.setTimeout(60_000);

for (const locale of ['en', 'de'] as const) {
	for (const width of [1440, 390]) {
		test(`${locale} ${width}: product entry, undo and reload never add another item`, async ({
			page,
		}) => {
			await page.setViewportSize({ width, height: 900 });
			const base = instance().url;
			const request =
				locale === 'en'
					? '/proforma-request/'
					: '/de/proforma-anfrage/';
			const product =
				locale === 'en'
					? '/product/saj-bu2-5-0-hv1/'
					: '/de/produkt/saj-bu2-5-0-hv1/';
			await page.goto(base + product);
			const reject = page.getByRole('button', {
				name: /^(Reject all|Alle ablehnen)$/,
			});
			if (await reject.isVisible()) await reject.click();
			await page
				.locator('a[href*="add-to-cart="]:visible')
				.first()
				.click();
			await expect(page).toHaveURL(
				base + (locale === 'en' ? '/cart/' : '/de/loesungsentwurf/')
			);
			await page
				.locator('.woocommerce-cart-form a.remove')
				.first()
				.click();
			await expect(
				page.locator('form.woocommerce-cart-form')
			).toHaveCount(0);
			await page.locator('a.restore-item').click();
			await expect(
				page.locator('.woocommerce-cart-form input.qty').first()
			).toHaveValue('1');
			await page
				.locator('.woocommerce-cart-form input.qty')
				.first()
				.fill('3');
			await page
				.locator('.wc-proceed-to-checkout button[name=proceed]')
				.click();
			await expect(
				page.locator('.linker-inquiry-line input.qty')
			).toHaveValue('3');
			await expect(page).toHaveURL(base + request);
			const scope = page.locator('.linker-inquiry-head p').first();
			await expect(scope).toContainText('Genie');
			await expect(scope).toContainText(
				locale === 'en' ? 'original files' : 'Originaldateien'
			);
			const message = page.locator(
				'.linker-inquiry-form [name="message"]'
			);
			await message.fill('Unsent native-entry check.');
			const quantity = page.locator('.linker-inquiry-line input.qty');
			const controls = page.locator(
				'.linker-inquiry-line .linker-inquiry-stepper :is(button, input):visible'
			);
			await expect(controls).toHaveCount(3);
			for (const target of [
				...(await controls.all()),
				page.locator('.linker-inquiry-promise a[href^="mailto:"]'),
				page
					.locator(
						'.linker-inquiry-form .linker-form-consent:visible'
					)
					.first(),
			]) {
				await expect(target).toBeVisible();
				const rect = await target.boundingBox();
				expect(rect?.width).toBeGreaterThanOrEqual(44);
				expect(rect?.height).toBeGreaterThanOrEqual(44);
			}
			await quantity.fill('2');
			await quantity.press('Tab');
			await page.locator('.linker-inquiry-update').click();
			await expect(page.locator('.linker-inquiry-update')).toBeDisabled();
			await expect(quantity).toHaveValue('2');
			await page.locator('.linker-inquiry-remove').click();
			await expect(page.locator('.linker-inquiry-line')).toHaveCount(0);
			await page.locator('.restore-item').click();
			await expect(quantity).toHaveValue('2');
			await expect(message).toHaveValue('Unsent native-entry check.');
			await page.reload();
			await expect(page).toHaveURL(base + request);
			await expect(quantity).toHaveValue('2');
			await message.fill('Unsent zero-quantity check.');
			await quantity.fill('0');
			await quantity.press('Enter');
			await expect(page.locator('.linker-inquiry-line')).toHaveCount(0);
			await expect(message).toHaveValue('Unsent zero-quantity check.');
			// No inquiry, account or email is submitted.
		});
	}
}

for (const mode of [
	'no scripts',
	'account script pending',
	'Woo cart script pending',
] as const) {
	test.describe('native draft continuation with ' + mode, () => {
		test.use({ javaScriptEnabled: mode !== 'no scripts' });
		for (const lang of ['en', 'de'] as const) {
			test(
				lang +
					': the draft continues with its edited quantity before page scripts load',
				async ({ page }) => {
					if (mode !== 'no scripts') {
						await page.route(
							mode === 'account script pending'
								? '**/linker-commerce/assets/account-ui.js*'
								: '**/woocommerce/assets/js/frontend/cart*.js*',
							(route) => route.abort()
						);
					}
					const de = lang === 'de',
						base = instance().url,
						cart = de ? '/de/loesungsentwurf/' : '/cart/',
						inquiry = de
							? '/de/proforma-anfrage/'
							: '/proforma-request/';
					await page.goto(
						base +
							(de
								? '/de/produkt/saj-bu2-5-0-hv1/'
								: '/product/saj-bu2-5-0-hv1/')
					);
					await page
						.locator('a[href*="add-to-cart="]:visible')
						.first()
						.click();
					const field = page
						.locator('.woocommerce-cart-form input.qty')
						.first();
					await expect(field).toHaveValue('1');
					const next = page.locator(
						'.wc-proceed-to-checkout button[name=proceed]'
					);
					await field.fill('-1');
					await next.click();
					await expect(page).toHaveURL(base + cart);
					await expect(field).toHaveValue('-1');
					await field.fill('2');
					const request = page.waitForRequest(
						(r) =>
							new URL(r.url()).pathname === cart &&
							r.method() === 'POST'
					);
					await next.click();
					const body = new URLSearchParams(
						(await request).postData()!
					);
					expect(body.get('proceed')).toBe('1');
					expect(body.has('update_cart')).toBe(false);
					expect(body.get('woocommerce-cart-nonce')).toBeTruthy();
					expect(
						[...body.entries()].some(
							([name, value]) =>
								name.startsWith('cart[') && value === '2'
						)
					).toBe(true);
					await expect(page).toHaveURL(base + inquiry);
					await expect(
						page.locator('.linker-inquiry-line input.qty')
					).toHaveValue('2');
					await page.locator('.linker-inquiry-remove').click();
					await expect(
						page.locator('.linker-inquiry-empty')
					).toBeVisible();
				}
			);
		}
	});
}
