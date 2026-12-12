/** Real first-touch attribution through two native Woo inquiry doors. */
import { expect, test } from '@playwright/test';
import { join } from 'node:path';
import {
	applyTurnstileProfile,
	instance,
	REPO_ROOT,
	wp,
} from '../lib/instance';
import { waitForTurnstile } from '../lib/turnstile';

const fixture = join(REPO_ROOT, 'tests/e2e/fixtures/public-inquiry.php');
const run = (...args: string[]) => wp(['eval-file', fixture, ...args]);
let restore: (() => void) | undefined;
test.beforeAll(() => {
	restore = applyTurnstileProfile();
});
test.afterAll(() => restore?.());

for (const door of ['contact', 'draft'] as const) {
	test(`${door} respects the source consent choice and the optional answer at native intake`, async ({
		page,
		context,
	}) => {
		const site = instance().url;
		const linkedIn: string[] = [];
		await context.route(
			/https?:\/\/[^/]*(?:linkedin\.com|licdn\.com)\//,
			(route) => {
				linkedIn.push(new URL(route.request().url()).hostname);
				return route.abort();
			}
		);
		await context.route(
			/https?:\/\/[^/]*(?:googletagmanager\.com|google-analytics\.com|clarity\.ms)\//,
			(route) =>
				route.fulfill({ contentType: 'text/javascript', body: '' })
		);
		const email = `tester246-attribution-${door}-${Date.now()}@example.test`;
		const { product } = JSON.parse(run('setup', email));
		const contact = door === 'contact';
		const consented = !contact;
		const source = consented ? 'perplexity' : 'chatgpt';
		const landing = consented ? '/' : '/eu-grid-compliance/zerez-id-nelev/';
		try {
			await page.goto(site + landing + '?utm_source=' + source);
			if (consented) {
				await page.locator('[data-cky-tag="settings-button"]').click();
				await page.locator('#ckySwitchanalytics').check();
				await page
					.locator('[data-cky-tag="detail-save-button"]')
					.click();
				await expect
					.poll(() =>
						page.evaluate(() => localStorage.getItem('lk_ft'))
					)
					.toContain('perplexity');
			} else {
				await page.locator('[data-cky-tag="reject-button"]').click();
			}
			if (!contact) {
				await page.goto(site + '/?p=' + product);
				await page
					.locator('a[href*="add-to-cart="]:visible')
					.first()
					.click();
				await expect(
					page.locator('form.woocommerce-cart-form')
				).toBeVisible();
			}
			await page.goto(site + '/about/');
			await page.goto(
				site + (contact ? '/contact/' : '/de/proforma-anfrage/')
			);
			const form = page.locator(
				contact
					? 'form.linker-contact-form'
					: 'form.linker-inquiry-form'
			);
			const expectedSource = consented ? source : 'direct';
			const expectedPath = consented ? landing : '/contact/';
			if (!consented) {
				expect(
					await page.evaluate(() => sessionStorage.getItem('lk_tt'))
				).toBeNull();
			}
			await expect(
				form.locator('[name=linker_attr_first_source]')
			).toHaveValue(expectedSource);
			await expect(
				form.locator('[name=linker_attr_first_landing_url]')
			).toHaveValue(expectedPath);
			const cookies = (await context.cookies()).map((c) => c.name);
			expect(cookies.includes('lk_ft')).toBe(consented);
			expect(cookies.includes('lk_attr_consent')).toBe(consented);
			expect(cookies.some((name) => name.startsWith('sbjs_'))).toBe(
				consented
			);
			const pill = form
				.locator('.lk-heard-from label')
				.filter({ hasText: /AI Search|KI-Suche/ });
			await pill.click();
			await expect(pill.locator('input')).toBeChecked();
			await pill.click();
			await expect(pill.locator('input')).not.toBeChecked();
			if (contact) await pill.click();
			await form.locator('[name=name]').fill('Solartechnik am See');
			await form.locator('[name=email]').fill(email);
			await form
				.locator('[name=message]')
				.fill('Please check the equipment for our project.');
			await form.locator('[name=consent]').check();
			await waitForTurnstile(form);
			await form.locator('[type=submit]').first().click();
			const receipt = contact
				? page.locator('.linker-contact-receipt .linker-form-success')
				: page.getByRole('region', { name: 'Anfrage eingegangen' });
			await expect(receipt).toBeVisible();
			const { orders } = JSON.parse(run('read'));
			expect(orders).toHaveLength(1);
			const id = Number(orders[0].id);
			const number = String(orders[0].number);
			await expect(receipt).toContainText(number);
			const keys = [
				'_linker_first_source',
				'_linker_first_landing_url',
				'_linker_first_utm_source',
				'_linker_first_referrer',
				'_linker_first_ts',
				'_linker_last_source',
				'_linker_last_landing_url',
				'_linker_last_utm_source',
				'_linker_last_referrer',
				'_linker_heard_from',
				'_linker_attribution_consent_tier',
				'_wc_order_attribution_utm_source',
			];
			const fields = JSON.parse(
				wp([
					'eval',
					`$o=wc_get_order(${id}); $keys=json_decode('${JSON.stringify(keys)}',true); echo wp_json_encode(array_combine($keys,array_map(fn($key)=>$o->get_meta($key),$keys)));`,
				])
			);
			expect(fields).toEqual({
				_linker_first_source: expectedSource,
				_linker_first_landing_url: expectedPath,
				_linker_first_utm_source: consented ? source : '',
				_linker_first_referrer: '',
				_linker_first_ts: consented
					? expect.stringMatching(/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/)
					: '',
				_linker_last_source: expectedSource,
				_linker_last_landing_url: expectedPath,
				_linker_last_utm_source: consented ? source : '',
				_linker_last_referrer: '',
				_linker_heard_from: contact
					? 'AI Search (ChatGPT / Perplexity / Copilot / Claude)'
					: '',
				_linker_attribution_consent_tier: consented
					? 'analytics_consented'
					: 'session_transient_only',
				_wc_order_attribution_utm_source: consented ? source : '',
			});
			expect(linkedIn).toEqual([]);
			await test.info().attach('order-attribution', {
				body: JSON.stringify(
					{
						id,
						number,
						door,
						status: orders[0].status,
						receipt_number_visible: true,
						fields,
					},
					null,
					2
				),
				contentType: 'application/json',
			});
			if (consented) {
				await page.locator('.cky-banner-element').first().click();
				await page
					.locator('[data-cky-tag="detail-reject-button"]')
					.click();
				await expect
					.poll(async () =>
						(await context.cookies()).filter(
							(c) =>
								c.name === 'lk_ft' ||
								c.name === 'lk_attr_consent' ||
								c.name.startsWith('sbjs_')
						)
					)
					.toEqual([]);
				await expect
					.poll(() =>
						page.evaluate(() => localStorage.getItem('lk_ft'))
					)
					.toBe(null);
			}
		} finally {
			run('cleanup');
		}
	});
}

test('older statistics permission needs an explicit choice in the revised native notice', async ({
	page,
	context,
}) => {
	const site = instance().url;
	await context.addCookies([
		{
			name: 'cookieyes-consent',
			value: 'consentid:previous,consent:yes,action:yes,necessary:yes,analytics:yes',
			url: site,
		},
		{ name: 'wp_consent_statistics', value: 'allow', url: site },
		{ name: 'sbjs_first', value: 'existing', url: site },
	]);
	await context.route(
		/https?:\/\/[^/]*(?:googletagmanager\.com|google-analytics\.com|clarity\.ms)\//,
		(route) => route.fulfill({ contentType: 'text/javascript', body: '' })
	);
	await page.goto(site + '/contact/?utm_source=chatgpt');
	const panel = page.locator('#ckyPreferenceCenter');
	await expect(panel).toBeVisible();
	const description = panel.locator(
		'#ckyDetailCategoryanalytics [data-cky-tag="detail-category-description"]'
	);
	await expect(description).toContainText('lk_ft');
	const save = panel.locator('[data-cky-tag="detail-save-button"]');
	const hasReceipt = async () =>
		(await context.cookies()).some(
			(item) => item.name === 'lk_attr_consent'
		);
	expect(await hasReceipt()).toBe(false);
	await expect(page.locator('[name=linker_attr_first_ts]')).toHaveValue('');
	expect(
		(await context.cookies()).find((entry) => entry.name === 'sbjs_first')
			?.value
	).toBe('existing');
	await page.evaluate(() =>
		document.dispatchEvent(
			new CustomEvent('cookieyes_consent_update', {
				detail: { accepted: ['analytics'] },
			})
		)
	);
	expect(await hasReceipt()).toBe(false);

	// A cached notice may still describe the previous statistics purpose.
	const revised = await description.innerText();
	await description.evaluate((element) => {
		element.textContent = 'Site usage statistics';
	});
	await save.click();
	expect(await hasReceipt()).toBe(false);
	await page.locator('.cky-banner-element').first().click();
	await description.evaluate((element, text) => {
		element.textContent = text;
	}, revised);
	await save.click();
	await expect.poll(hasReceipt).toBe(true);
	await expect
		.poll(() => page.evaluate(() => localStorage.getItem('lk_ft')))
		.toContain('chatgpt');
	await page.locator('.cky-banner-element').first().click();
	await panel.locator('[data-cky-tag="detail-reject-button"]').click();
	await expect.poll(hasReceipt).toBe(false);
	await page.goto(site + '/about/');
	await expect(panel).toBeHidden();
	expect(await page.evaluate(() => localStorage.getItem('lk_ft'))).toBe(null);
});
