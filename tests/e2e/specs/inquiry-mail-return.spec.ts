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
			} finally {
				try {
					fixture('cleanup', address);
				} finally {
					restore();
				}
			}
		}
	);
}
