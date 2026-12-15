import { randomUUID } from 'node:crypto';
import { expect, test } from '@playwright/test';
import { instance, isolateMailBudgets } from '../lib/instance';
import { fixture, inquiry, recoverPassword } from '../lib/issued-quotation';

for (const [lang, path, width] of [
	['en', '/my-account/inquiry/', 1440],
	['de', '/de/mein-konto/anfrage/', 390],
] as const) {
	test(
		lang +
			': password recovery from a saved inquiry link reopens the original detail',
		async ({ page }) => {
			test.setTimeout(240_000);
			const address = 'e2e-known-' + randomUUID() + '@example.test';
			const other = address.replace('@', '-other@');
			const restore = isolateMailBudgets();
			try {
				fixture('account', address, 'Solar-' + randomUUID());
				fixture('owned-inquiry', address);
				const order = inquiry(address);
				const entry = instance().url + path + order.id + '/';
				await page.setViewportSize({
					width,
					height: width === 390 ? 844 : 900,
				});
				await page.goto(entry);
				const reject = page.getByRole('button', {
					name: /^(Reject all|Alle ablehnen)$/,
				});
				if (await reject.isVisible()) await reject.click();
				await expect(page.locator('#username')).toBeVisible();
				await expect(page.locator('main')).not.toContainText(
					order.note
				);
				await recoverPassword(
					page,
					address,
					'Solar-' + randomUUID(),
					[]
				);
				// The overview can also show this order number and its download.
				await expect(page).toHaveURL(entry);
				await expect(page.locator('main')).toContainText(
					'#' + order.number
				);
				expect(inquiry(address).owner).toBe(order.owner);

				// A link for someone else must leave the owner intact and offer a usable account switch.
				const otherOwner = fixture(
					'account',
					other,
					'Solar-' + randomUUID()
				);
				fixture('owned-inquiry', other);
				const foreign = inquiry(other);
				const target = new URL('../../', entry);
				target.searchParams.set('linker_quotation', String(foreign.id));
				await page.goto(target.href);
				const notice = page.locator('ul.woocommerce-error');
				const switchAccount = notice.getByRole('link', {
					name:
						lang === 'de'
							? 'Mit einem anderen Konto anmelden'
							: 'Sign in with another account',
				});
				await expect(switchAccount).toBeVisible();
				await expect(page.locator('main')).not.toContainText(
					'#' + foreign.number
				);
				expect(
					await notice.evaluate((el) =>
						parseFloat(getComputedStyle(el).paddingLeft)
					)
				).toBeGreaterThanOrEqual(12);
				expect(
					(await switchAccount.boundingBox())!.height
				).toBeGreaterThanOrEqual(44);
				await switchAccount.click();
				await expect(page.locator('#username')).toBeVisible();
				expect(
					new URL(page.url()).searchParams.get('linker_quotation')
				).toBe(target.searchParams.get('linker_quotation'));
				expect(inquiry(other).owner).toBe(Number(otherOwner));
			} finally {
				try {
					fixture('cleanup', address);
					fixture('cleanup', other);
				} finally {
					restore();
				}
			}
		}
	);
}
