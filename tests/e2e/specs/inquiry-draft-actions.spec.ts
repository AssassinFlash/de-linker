/** Native Woo edits stay inside the inquiry; unsent reply fields survive. */
import { expect, test } from '@playwright/test';
import { seedConsentCookies } from '../lib/consent';
import { instance } from '../lib/instance';

test.setTimeout(60_000);
for (const locale of ['en', 'de'] as const) {
	for (const width of [1440, 390]) {
		test(`${locale} ${width}: inquiry draft remove, undo, zero and link feedback`, async ({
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
			const proceed = page.locator(
				'.wc-proceed-to-checkout button[name=proceed]'
			);
			await expect(proceed).toHaveText(
				locale === 'en'
					? 'Continue to your inquiry'
					: 'Weiter zu Ihrer Anfrage'
			);
			await proceed.click();
			await expect(page).toHaveURL(base + request);
			const review = page.locator('.linker-inquiry-draft');
			const send = page.locator(
				'.linker-inquiry-form button[type=submit]'
			);
			await expect(send).toContainText(
				locale === 'en' ? 'Send inquiry' : 'Anfrage senden'
			);
			await expect(review.locator('.linker-inquiry-line')).toHaveCount(1);
			const panel = (await review.boundingBox())!;
			const action = (await send.boundingBox())!;
			if (width === 390) {
				expect(panel.y + panel.height).toBeLessThanOrEqual(action.y);
			} else {
				expect(panel.x + panel.width).toBeLessThanOrEqual(action.x);
			}
			await expect(page.locator('#wc-cart-js')).toBeAttached();
			const lines = page.locator('.linker-inquiry-line');
			const productLink = page.locator('.linker-inquiry-product');
			const normalColor = await productLink.evaluate(
				(node) => getComputedStyle(node).color
			);
			await productLink.hover();
			await expect(productLink).not.toHaveCSS('color', normalColor);
			await expect(productLink).toHaveCSS(
				'text-decoration-line',
				'underline'
			);
			await page.mouse.move(0, 0);
			await productLink.focus();
			await expect(productLink).toHaveCSS('outline-style', 'solid');
			const target = await productLink.getAttribute('href');
			await productLink.press('Enter');
			await expect(page).toHaveURL(target!);
			await page.goto(base + request);
			const main = page.locator('.linker-inquiry-form');
			await main.locator('[name="message"]').fill('Unsent visual check.');
			await main.locator('[name="name"]').fill('Visual Check');
			await main
				.locator('[name="email"]')
				.fill('visual-check@example.test');
			await main.locator('[name="consent"]').check();
			const unchanged = async () => {
				await expect(main.locator('[name="message"]')).toHaveValue(
					'Unsent visual check.'
				);
				await expect(main.locator('[name="name"]')).toHaveValue(
					'Visual Check'
				);
				await expect(main.locator('[name="email"]')).toHaveValue(
					'visual-check@example.test'
				);
				await expect(page).toHaveURL(base + request);
			};
			const remove = page.locator('.linker-inquiry-remove');
			await expect(remove).toBeVisible();
			expect((await remove.boundingBox())!.height).toBeGreaterThanOrEqual(
				44
			);
			await remove.click();
			await expect(lines).toHaveCount(0);
			await expect(page.locator('.linker-inquiry-empty')).toBeVisible();
			await unchanged();
			await expect(page.locator('.woocommerce-message')).toHaveCSS(
				'background-color',
				'rgb(237, 246, 241)'
			);
			expect(
				(await page.locator('.restore-item').boundingBox())!.height
			).toBeGreaterThanOrEqual(44);
			await page.locator('.restore-item').click();
			await expect(lines).toHaveCount(1);
			await unchanged();
			const quantity = lines.locator('input.qty');
			await quantity.fill('2');
			await quantity.press('Tab');
			const update = page.locator('.linker-inquiry-update');
			await expect(update).toHaveCSS('font-size', '14px');
			await update.hover();
			await expect(update).toHaveCSS('color', 'rgb(255, 255, 255)');
			await page.mouse.move(0, 0);
			await update.focus();
			await expect(update).toHaveCSS('outline-style', 'solid');
			let release!: () => void;
			const held = new Promise<void>((resolve) => {
				release = resolve;
			});
			await page.route(base + request, async (route) => {
				if (route.request().method() === 'POST') await held;
				await route.continue();
			});
			let inquiries = 0;
			await page.route('**/wp-admin/admin-post.php', (route) => {
				inquiries++;
				return route.fulfill({
					status: 409,
					body: 'Fixture blocks all inquiry submissions.',
				});
			});
			try {
				await update.click();
				await expect(
					main.locator('button[type="submit"]')
				).toBeDisabled();
				await expect(main.locator('button[type="submit"]')).toHaveCSS(
					'opacity',
					'0.6'
				);
				expect(
					await update.evaluate(
						(node) => getComputedStyle(node, '::after').width
					)
				).toBe('18px');
				await main.evaluate((form) =>
					(form as HTMLFormElement).requestSubmit()
				);
				await expect(main).not.toHaveAttribute(
					'data-account-state',
					'submitting'
				);
				expect(inquiries).toBe(0);
			} finally {
				release();
			}
			await expect(update).toBeDisabled();
			await expect(quantity).toHaveAttribute('value', '2');
			await expect(quantity).toHaveValue('2');
			await expect(main.locator('button[type="submit"]')).toBeEnabled();
			await unchanged();
			expect(
				await page.evaluate(
					() => document.documentElement.scrollWidth <= innerWidth
				)
			).toBe(true);

			await page.locator('.linker-inquiry-draft').screenshot({
				path: test
					.info()
					.outputPath(`inquiry-${locale}-local-${width}.png`),
				animations: 'disabled',
			});
			await quantity.fill('0');
			await quantity.press('Enter');
			await expect(lines).toHaveCount(0);
			await expect(page.locator('.linker-inquiry-empty')).toBeVisible();
			await unchanged();
			// No inquiry, registration or email submission.
		});

		test(`${locale} ${width}: remove and undo keep a pending quantity on another line`, async ({
			page,
		}) => {
			const base = instance().url;
			const de = locale === 'de';
			const prefix = de ? '/de/produkt/' : '/product/';
			const request = de ? '/de/proforma-anfrage/' : '/proforma-request/';
			await page.setViewportSize({ width, height: 900 });
			await seedConsentCookies(page.context());
			for (const slug of ['saj-bu2-5-0-hv1', 'saj-h2-25k-t3']) {
				await page.goto(base + prefix + slug + '/');
				await page
					.locator('.pdp-purchase a[href*="add-to-cart="]:visible')
					.first()
					.click();
			}
			await page.goto(base + request);
			const lines = page.locator('.linker-inquiry-line');
			const kept = lines
				.filter({ hasText: 'DLK-SAJ-BU250HV1' })
				.locator('input.qty');
			const other = lines.filter({ hasText: 'DLK-SAJ-H225KT3' });
			const remove = other.locator('.linker-inquiry-remove');
			const message = page.locator('#inquiry-message');
			const note = 'Keep this unsent note.';
			await expect(lines).toHaveCount(2);
			await expect(kept).toHaveValue('1');
			await expect(other.locator('input.qty')).toHaveValue('1');
			await message.fill(note);
			await remove.scrollIntoViewIfNeeded();
			const binding = page.locator(
				'.linker-inquiry-form [name="linker_draft_hash"]'
			);
			const before = await binding.inputValue();
			// Remove without manually updating the other line.
			await kept.fill('3');
			await remove.click();
			const expectPendingEditSaved = async () => {
				await expect(kept).toHaveJSProperty('defaultValue', '3');
				await expect(kept).toHaveValue('3');
				await expect(binding).not.toHaveValue(before);
				const version = await page
					.locator('.woocommerce-cart-form [data-inquiry-draft-hash]')
					.inputValue();
				expect(version).not.toBe('');
				await expect(binding).toHaveValue(version);
				await expect(message).toHaveValue(note);
				await expect(page).toHaveURL(base + request);
			};
			await expect(lines).toHaveCount(1);
			await expectPendingEditSaved();
			const removed = await binding.inputValue();
			await page.locator('.restore-item').click();
			await expect(lines).toHaveCount(2);
			await expect(other.locator('input.qty')).toHaveValue('1');
			await expectPendingEditSaved();
			await expect(binding).not.toHaveValue(removed);
		});
	}
}
