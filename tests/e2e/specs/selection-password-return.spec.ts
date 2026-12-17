/** Keep an unsubmitted selection through the native reset in the originating browser. */
import { randomUUID } from 'node:crypto';
import { expect, test } from '@playwright/test';
import { seedConsentCookies } from '../lib/consent';
import { instance, isolateMailBudgets, wp } from '../lib/instance';
import { fixture, recoverPassword } from '../lib/issued-quotation';

for (const mode of ['draft', 'comparison'] as const) {
	test(
		mode +
			' price entry returns to the same selection after a password reset',
		async ({ page, context }) => {
			test.setTimeout(240_000);
			const draft = mode === 'draft';
			const email = 'e2e-known-' + randomUUID() + '@example.test';
			const { url } = instance();
			const restore = isolateMailBudgets();
			try {
				const account = fixture(
					'account',
					email,
					'Start-' + randomUUID()
				).trim();
				await seedConsentCookies(context);
				if (draft) {
					wp([
						'user',
						'meta',
						'update',
						account,
						'locale',
						'de_DE_formal',
					]);
					await page.setViewportSize({ width: 390, height: 844 });
					for (const [id, count] of [
						[4108, 2],
						[4107, 3],
					]) {
						await page.goto(
							url +
								'/de/?add-to-cart=' +
								id +
								'&quantity=' +
								count
						);
					}
				}
				const target =
					url +
					(draft
						? '/de/loesungsentwurf/'
						: '/compare-products/?ids=4108,4107');
				const check = async () => {
					await expect(page).toHaveURL(target);
					if (draft) {
						const lines = page.locator('tr.cart_item');
						await expect(lines).toHaveCount(2);
						await expect(
							lines
								.filter({ hasText: 'H2-12K-T3' })
								.locator('input.qty')
						).toHaveValue('2');
						await expect(
							lines
								.filter({ hasText: 'H2-10K-T3' })
								.locator('input.qty')
						).toHaveValue('3');
					} else {
						const comparison = page.locator('#linker-compare');
						await expect(comparison).toHaveAttribute(
							'data-compare-ids',
							'4108,4107'
						);
						await expect(
							comparison.locator('.linker-compare-name')
						).toHaveText([/H2-12K-T3/, /H2-10K-T3/]);
					}
				};
				await page.goto(target);
				await check();
				await page
					.locator(
						draft
							? '.cart_item .linker-price-login:visible'
							: '.linker-comparison-signin:visible'
					)
					.first()
					.click();
				await recoverPassword(page, email, 'Solar-' + randomUUID(), []);
				await check();
				await expect(page.locator('body')).toHaveClass(/\blogged-in\b/);
				await page.reload();
				await check();
			} finally {
				fixture('cleanup', email);
				restore();
			}
		}
	);
}
