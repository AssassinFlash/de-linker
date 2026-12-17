/** Filled drafts must inherit the same usable actions as the empty state. */
import { expect, test, type Page } from '@playwright/test';
import { join } from 'node:path';
import { seedConsentCookies } from '../lib/consent';
import { instance, REPO_ROOT, wp } from '../lib/instance';
import { signIn } from '../lib/issued-quotation';

test.setTimeout(60_000);

test('German draft thumbnail links name the two products and describe their images', async ({
	page,
}) => {
	const base = instance().url;
	const products = [
		{
			slug: 'saj-b2-10-0-hv1',
			alt: 'SAJ B2-10.0-HV1: drei weiße Module auf einem grauen Sockel',
		},
		{
			slug: 'saj-bc2-hv1',
			alt: 'SAJ BC2-HV1: Steuermodul oben auf dem B2-Stapel',
		},
	];
	for (const { slug } of products) {
		await page.goto(`${base}/de/produkt/${slug}/`);
		const reject = page.getByRole('button', { name: 'Alle ablehnen' });
		if (await reject.isVisible()) await reject.click();
		await page.locator('a[href*="add-to-cart="]:visible').first().click();
	}
	await page.goto(`${base}/de/loesungsentwurf/`);
	for (const { slug, alt } of products) {
		const link = page
			.locator('.product-thumbnail')
			.getByRole('link', { name: alt, exact: true });
		await expect(link).toHaveAttribute(
			'href',
			`${base}/de/produkt/${slug}/`
		);
		await expect(link.getByRole('img')).toHaveAttribute('alt', alt);
	}
});

for (const locale of ['en', 'de'] as const) {
	for (const width of [1440, 390]) {
		test(`${locale} ${width}: filled draft actions, quantity and inquiry entry`, async ({
			page,
			browser,
		}) => {
			await page.setViewportSize({ width, height: 900 });
			const base = instance().url;
			const draft = locale === 'en' ? '/cart/' : '/de/loesungsentwurf/';
			const product =
				locale === 'en'
					? '/product/saj-bu2-5-0-hv1/'
					: '/de/produkt/saj-bu2-5-0-hv1/';
			await page.goto(base + draft);
			const reject = page.getByRole('button', {
				name: /^(Reject all|Alle ablehnen)$/,
			});
			if (await reject.isVisible()) await reject.click();
			await expect(page.locator('.sf-cart-empty')).toBeVisible();
			await page.goto(base + product);
			await page
				.locator('a[href*="add-to-cart="]:visible')
				.first()
				.click();
			await page.goto(base + draft);
			const summary = page.locator('.linker-login-box');
			const primary = summary.locator('button[name="proceed"]');
			await expect(primary).toHaveCSS('color', 'rgb(255, 255, 255)');
			await expect(summary).toHaveCSS(
				'background-color',
				'rgb(255, 255, 255)'
			);
			const geometry = await summary.evaluate((node) => {
				const intro = node.querySelector('p')!.getBoundingClientRect();
				const action = node
					.querySelector('button[name="proceed"]')!
					.getBoundingClientRect();
				const account = node
					.querySelector('.linker-create-account')!
					.getBoundingClientRect();
				return {
					gap: action.top - intro.bottom,
					height: action.height,
					secondaryGap: account.top - action.bottom,
					secondaryHeight: account.height,
				};
			});
			// Reuse the site's 16px spacing token and 44px control footprint.
			expect(geometry.gap).toBeGreaterThanOrEqual(16);
			expect(geometry.height).toBeGreaterThanOrEqual(44);
			expect(geometry.secondaryGap).toBeGreaterThanOrEqual(12);
			expect(geometry.secondaryHeight).toBeGreaterThanOrEqual(44);
			await expect(
				page.locator('.cart_item .linker-price-entries:visible')
			).toHaveCount(1);
			const quantity = page.locator('input.qty');
			// A new document must read the saved quantity, independent of form restoration.
			await quantity.fill('11');
			await expect(quantity).toHaveJSProperty('defaultValue', '11');
			await page.goto('about:blank');
			await page.goto(base + draft);
			await expect(quantity).toHaveValue('11');
			await quantity.fill('2');
			await quantity.press('Tab');
			const [updated] = await Promise.all([
				page.waitForResponse(
					(response) =>
						new URL(response.url()).pathname === draft &&
						response.request().method() === 'POST'
				),
				page.locator('button[name="update_cart"]').click(),
			]);
			await updated.finished();
			await expect(
				page.locator('button[name="update_cart"]')
			).toBeDisabled();
			await expect(quantity).toHaveValue('2');
			await page.reload();
			await expect(quantity).toHaveValue('2');
			await primary.click();
			await expect(page.locator('.linker-inquiry-form')).toBeVisible();
			await expect(page.locator('body')).toContainText('SAJ BU2-5.0-HV1');
			// Entry only: no inquiry or registration is submitted.
			await page.goto(base + draft);
			await page
				.locator('.linker-login-box .linker-create-account')
				.click();
			await expect(page).toHaveURL(/\/(?:register|registrieren)\/$/);
			const fixture = join(
				REPO_ROOT,
				'tests/e2e/fixtures/draft-staff-session.php'
			);
			const staff = JSON.parse(wp(['eval-file', fixture, 'create'])) as {
				id: number;
				email: string;
				password: string;
			};
			async function signInToAccount(target: Page) {
				await target.goto(
					base +
						(locale === 'en' ? '/my-account/' : '/de/mein-konto/'),
					{ waitUntil: 'domcontentloaded' }
				);
				await signIn(target, staff.email, staff.password);
				await expect
					.poll(async () =>
						(await target.context().cookies()).some((cookie) =>
							cookie.name.startsWith('wordpress_logged_in_')
						)
					)
					.toBe(true);
			}
			try {
				// A returning partner already has a different product in their saved draft.
				const saved = await browser.newContext();
				try {
					await seedConsentCookies(saved);
					const previous = await saved.newPage();
					await signInToAccount(previous);
					await previous.goto(
						base +
							(locale === 'en'
								? '/product/saj-h2-10k-t3/'
								: '/de/produkt/saj-h2-10k-t3/')
					);
					await previous
						.locator('a[href*="add-to-cart="]:visible')
						.first()
						.click();
					await expect(
						previous
							.locator('.cart_item')
							.filter({ hasText: 'SAJ H2-10K-T3' })
					).toBeVisible();
				} finally {
					await saved.close();
				}
				await signInToAccount(page);
				await page.goto(base + draft);
				await expect(page.locator('.linker-login-box')).toHaveCount(0);
				await expect(
					page
						.locator('.cart_item')
						.filter({ hasText: 'SAJ H2-10K-T3' })
				).toBeVisible();
				const priced = page
					.locator('.cart_item')
					.filter({ hasText: 'SAJ BU2-5.0-HV1' });
				await expect(priced.locator('input.qty')).toHaveValue('2');
				await expect(
					priced.locator('.product-price .woocommerce-Price-amount')
				).toBeVisible();
			} finally {
				try {
					await page.goto('about:blank');
				} finally {
					wp(['eval-file', fixture, 'remove', String(staff.id)]);
				}
			}
		});
	}
}
