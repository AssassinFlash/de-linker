/** The mobile assistant opens in place without covering the public form. */
import { expect, test } from '@playwright/test';
import { seedConsentCookies } from '../lib/consent';
import { instance } from '../lib/instance';

const routes = {
	en: ['/contact/', '/my-account/register/', '/proforma-request/'],
	de: [
		'/de/kontakt/',
		'/de/mein-konto/registrieren/',
		'/de/proforma-anfrage/',
	],
};

for (const [language, forms] of Object.entries(routes)) {
	for (const route of forms) {
		test(
			language + ' mobile assistant keeps the form open on ' + route,
			async ({ context, page }) => {
				await seedConsentCookies(context);
				await page.setViewportSize({ width: 390, height: 844 });
				await page.goto(instance().url + route);
				const opener = page.locator('a.linker-form-assistant');
				await expect(opener).toBeVisible();
				await expect(page.locator('.linker-genie-open')).toBeHidden();
				const name = page
					.locator(
						'#linker-contact-name, #billing_company, #inquiry-name'
					)
					.first();
				await name.fill('Browser visual check');
				const host = page.locator(
					'[data-linker-app="genie"][data-surface="dock"]'
				);
				await expect(host).toHaveCount(1);
				await expect(opener).toHaveAttribute(
					'href',
					new RegExp(language === 'de' ? '/de/genie/$' : '/genie/$')
				);
				const [started] = await Promise.all([
					page.waitForResponse((response) =>
						response.url().endsWith('/linker/v1/genie/session-cap')
					),
					opener.click(),
				]);
				expect(started.status()).toBe(200);
				const { conversation_id: id } = (await started.json()) as {
					conversation_id: number;
				};
				try {
					const dialog = host.locator('dialog.g-dialog');
					const composer = dialog.locator('textarea.g-comp-in');
					await expect(dialog).toBeVisible();
					await expect(opener).toHaveAttribute(
						'aria-expanded',
						'true'
					);
					await expect(composer).toBeVisible();
					await expect(dialog.locator('.g-legal')).toContainText(
						language === 'de' ? /KI/ : /AI/
					);
					await composer.fill('Unsaved question');
					await page.keyboard.press('Escape');
					await expect(dialog).toBeHidden();
					await expect(opener).toHaveAttribute(
						'aria-expanded',
						'false'
					);
					await expect(opener).toBeFocused();
					await expect(name).toHaveValue('Browser visual check');
					await expect(page).toHaveURL(instance().url + route);
					await opener.click();
					await expect(composer).toHaveValue('Unsaved question');
					await page.keyboard.press('Escape');
					await expect(name).toHaveValue('Browser visual check');
				} finally {
					const removal = await context.request.delete(
						instance().url +
							'/wp-json/linker-ai/v1/genie/conversations/' +
							id
					);
					expect(removal.status()).toBe(200);
				}
			}
		);
	}
}
