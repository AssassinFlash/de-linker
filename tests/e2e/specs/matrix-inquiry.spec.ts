/** A filter describes a question, not a confirmed purchase or an approved pairing. */
import { expect, test } from '@playwright/test';

import { seedConsentCookies } from '../lib/consent';
import { instance } from '../lib/instance';

const paths = {
	en: '/inverter-battery-compatibility/goodwe/',
	de: '/de/wechselrichter-speicher-kompatibilitaet/goodwe/',
};
const series = 'GoodWe ETR Series';

for (const lang of ['de', 'en'] as const) {
	test(
		lang +
			' matrix keeps the pairing through translation and an editable inquiry',
		async ({ page, context }) => {
			await seedConsentCookies(context);
			await page.setViewportSize(
				lang === 'de'
					? { width: 390, height: 844 }
					: { width: 1440, height: 965 }
			);
			const { url } = instance();
			await page.route('**/contact-submit*', (route) => route.abort());
			await page.goto(url + paths[lang === 'de' ? 'en' : 'de']);
			const section = page.locator('#commercial-pairings');
			const choice = section.locator(
				'[data-series-filter="' + series + '"]'
			);
			const expanded = section.locator(
				'details[open][data-matrix-series="' + series + '"]'
			);
			await choice.click();
			await page
				.locator(
					'a[data-linker-language-choice="' + lang + '"]:visible'
				)
				.first()
				.click();
			await expect(page).toHaveURL((u) => u.pathname === paths[lang]);
			await page.reload();
			await expect(choice).toHaveAttribute('aria-pressed', 'true');
			await expect(expanded).toBeVisible();
			const file = expanded.locator('a[href*=".pdf"]').first();
			await file.evaluate((n) =>
				window.scrollBy(
					0,
					n.getBoundingClientRect().bottom - innerHeight + 24
				)
			);
			await expect
				.poll(() =>
					file.evaluate((n) => {
						const r = n.getBoundingClientRect();
						return n.contains(
							document.elementFromPoint(
								r.x + r.width / 2,
								r.y + r.height / 2
							)
						);
					})
				)
				.toBe(true);
			const quote = page.locator('.lk-matrix-handoff .lk-quote-pill');
			await quote.click();
			const modal = page.locator('#lk-direct-inquiry-dialog');
			const notes = modal.locator('textarea[name="message"]');
			const label = await section
				.locator('.lk-matrix-filters')
				.getAttribute('aria-label');
			await expect(notes).toHaveValue(label + ' · ' + series);
			await expect(modal.locator('[name="consent"]')).not.toBeChecked();
			await notes.fill('Private question');
			await modal.locator('[data-inq-close]').click();
			await quote.click();
			await expect(notes).toHaveValue('Private question');
			await modal.locator('[data-inq-tab="wa"]').click();
			await expect(
				modal.locator('[data-inq-wa-preview]')
			).not.toContainText(/ETR Series|Private question/);
			await modal.locator('[data-inq-close]').click();
			await section.locator('[data-series-filter=""]').click();
			await quote.click();
			await expect(notes).toHaveValue('');
		}
	);
}
