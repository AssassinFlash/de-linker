import { randomUUID } from 'node:crypto';
import { join } from 'node:path';
import { expect, test, type Locator } from '@playwright/test';
import { seedConsentCookies } from '../lib/consent';
import { expectDirectInquiryLayout } from '../lib/direct-inquiry-layout';
import {
	applyTurnstileProfile,
	instance,
	REPO_ROOT,
	wp,
} from '../lib/instance';
import { challengeRequests, waitForTurnstile } from '../lib/turnstile';

const routes = {
	en: [
		'/',
		'/product/saj-h2-10k-t3/',
		'/products/',
		'/eu-grid-compliance/zerez-id-nelev/',
		'/contact/',
	],
	de: [
		'/de/',
		'/de/produkt/saj-h2-10k-t3/',
		'/de/produkte/',
		'/de/eu-netzkonformitaet/zerez-id-nelev/',
		'/de/kontakt/',
	],
} as const;
const fixture = join(REPO_ROOT, 'tests/e2e/fixtures/public-inquiry.php');
const run = (...args: string[]) => wp(['eval-file', fixture, ...args]);

async function expectCenterHit(link: Locator) {
	await expect
		.poll(() =>
			link.evaluate((element) => {
				const { left, top, width, height } =
					element.getBoundingClientRect();
				return element.contains(
					document.elementFromPoint(
						left + width / 2,
						top + height / 2
					)
				);
			})
		)
		.toBe(true);
}

async function moveToMobileBar(target: Locator) {
	await target.evaluate((link) => {
		const box = link.getBoundingClientRect();
		window.scrollBy({
			top: box.top + box.height / 2 - (innerHeight - 44),
			behavior: 'instant',
		});
	});
}

for (const lang of ['en', 'de'] as const) {
	const paths = routes[lang];
	const storagePath =
		(lang === 'de' ? '/de/produkt/' : '/product/') +
		'goodwe-gw112-6-bat-ac-g10/';
	for (const [index, selector] of [
		[0, '#tv-header-v2 .tv-header-cta:not(.tv-mobile-cta)'],
		[1, '.pdp-purchase .pdp-btn-dark'],
		[2, '.sf-card-actions [data-linker-direct-inquiry]'],
		[3, '.lk-inquiry-handoff [data-linker-direct-inquiry]'],
	] as const) {
		test(
			lang + ' opens an inline quote from ' + paths[index],
			async ({ page, context }) => {
				await seedConsentCookies(context);
				await page.setViewportSize({ width: 1440, height: 900 });
				const challenges = challengeRequests(page);
				const sessions: string[] = [];
				page.on('request', (req) => {
					if (req.url().includes('/contact-session'))
						sessions.push(req.method());
				});
				await page.goto(instance().url + paths[index]);
				const entry = page.locator(selector).first();
				await expect(entry).toBeVisible();
				expect(challenges).toEqual([]);
				expect(sessions).toEqual([]);
				expect(
					(await context.cookies()).map((cookie) => cookie.name)
				).not.toContain('linker_public_browser');
				const response = page.waitForResponse(
					(res) =>
						res.url().includes('/contact-session') &&
						res.request().method() === 'POST'
				);
				await entry.click();
				const binding = await response;
				expect(binding.status()).toBe(200);
				expect(binding.headers()['cache-control']).toContain(
					'no-store'
				);
				expect(await binding.json()).toMatchObject({
					loggedIn: false,
					customer: null,
				});
				const dialog = page.locator('#lk-direct-inquiry-dialog');
				await expect(dialog).toBeVisible();
				await expect(
					dialog.locator('[data-inq-tab="quote"]')
				).toHaveText(
					lang === 'de' ? /Schriftliches Angebot/ : /Written Quote/
				);
				await expect(
					dialog.locator('[data-inq-tab="quote"]')
				).toHaveAttribute('aria-selected', 'true');
				const sku = await dialog
					.locator('[data-inq-ctx-sku]')
					.innerText();
				await dialog.locator('[data-inq-tab="wa"]').click();
				await dialog
					.locator('[data-inq-qty]')
					.selectOption({ index: 1 });
				await dialog
					.locator('[data-inq-grid]')
					.selectOption({ index: 1 });
				const preview = await dialog
					.locator('[data-inq-wa-preview]')
					.innerText();
				const url = new URL(
					(await dialog
						.locator('[data-inq-wa-launch]')
						.getAttribute('href'))!
				);
				expect(url.origin + url.pathname).toBe(
					'https://wa.me/8613312892178'
				);
				expect(url.searchParams.get('text')).toBe(preview);
				expect(preview).toContain('TOR Erzeuger');
				if (index === 1 || index === 2) expect(preview).toContain(sku);
				await page.keyboard.press('Escape');
				await expect(dialog).not.toBeVisible();
				await expect(entry).toBeFocused();
				expect(sessions).toEqual(['POST']);
			}
		);
	}

	test(
		lang +
			' product actions replace the floating quote while in view across resize',
		async ({ page, context }) => {
			await seedConsentCookies(context);
			await page.setViewportSize({ width: 1440, height: 970 });
			await page.goto(instance().url + storagePath);
			await page.evaluate(() => document.fonts.ready);
			const actions = page.locator(
				'.pdp-buy-inner > .lk-inquiry-actions'
			);
			const quote = actions.locator('.lk-quote-pill');
			const chat = actions.locator('.lk-wa-pill');
			const dock = page.locator('.lk-glass-dock');
			const bar = page.locator('.pdp-mobile-action');
			const scrollPastActions = () =>
				page.evaluate(() =>
					scrollTo({
						top: document.documentElement.scrollHeight * 0.7,
						behavior: 'instant',
					})
				);
			const assistant = page.locator(
				'.linker-genie > .linker-genie-open'
			);
			await expectCenterHit(quote);
			await expectCenterHit(chat);
			await expect(dock).toBeHidden();
			await expectCenterHit(assistant);

			await actions.evaluate((el) =>
				el.scrollIntoView({ block: 'center', behavior: 'instant' })
			);
			await expectCenterHit(quote);
			await expect(dock).toBeHidden();
			await expectCenterHit(assistant);
			await scrollPastActions();
			await expectCenterHit(dock.locator('.lk-quote-pill'));

			await page.setViewportSize({ width: 390, height: 844 });
			await moveToMobileBar(quote);
			await expectCenterHit(quote);
			await expectCenterHit(chat);
			await expect(assistant).toBeHidden();
			await actions.evaluate((el) =>
				el.scrollIntoView({ block: 'center', behavior: 'instant' })
			);
			await expectCenterHit(quote);
			await expectCenterHit(chat);
			await expect(bar).toBeHidden();
			await scrollPastActions();
			await expectCenterHit(bar.locator('.lk-quote-pill'));
			await expectCenterHit(bar.locator('.lk-wa-pill'));
			await expectCenterHit(assistant);
		}
	);

	test(
		lang + ' mobile product actions leave price links usable',
		async ({ page, context }) => {
			await seedConsentCookies(context);
			await page.setViewportSize({ width: 390, height: 844 });
			await page.goto(instance().url + storagePath);
			await page.evaluate(() => document.fonts.ready);
			const price = page.locator('.pdp-purchase .pdp-price');
			const login = price.locator('.pdp-price-login');
			const register = price.locator('.linker-create-account');
			const bar = page.locator('.pdp-mobile-action');
			const assistant = page.locator(
				'.linker-genie > .linker-genie-open'
			);

			// No scrolling or automatic click positioning before the first hit.
			await expectCenterHit(login);
			await expect(bar).toBeHidden();
			await expect(assistant).toBeHidden();
			await moveToMobileBar(register);
			await expectCenterHit(register);
			// Clear the floating bar while the primary quote is still below the fold.
			await price.evaluate((el) => {
				window.scrollBy({
					top: el.getBoundingClientRect().bottom - innerHeight + 132,
					behavior: 'instant',
				});
			});
			await expectCenterHit(login);
			await expectCenterHit(register);
			await expectCenterHit(bar.locator('.lk-wa-pill'));
			await expectCenterHit(bar.locator('.lk-quote-pill'));
			await expectCenterHit(assistant);
		}
	);

	test(
		lang + ' mobile product bar and both desks fit the public pages',
		async ({ page, context }) => {
			await seedConsentCookies(context);
			await page.setViewportSize({ width: 390, height: 844 });
			await page.goto(instance().url + paths[1]);
			const bar = page.locator('.pdp-mobile-action');
			await expect(
				page.locator('.pdp-purchase .pdp-price')
			).toBeVisible();
			const declaration = page.locator(
				'a.pdp-doc[href$="/SAJ_H2_EU-Declaration-of-Conformity.pdf"]'
			);
			await declaration.scrollIntoViewIfNeeded();
			await expect(bar).toBeVisible();
			await expect(
				bar.getByText('WhatsApp', { exact: false })
			).toBeVisible();
			await expect(declaration).toContainText(
				lang === 'de' ? 'mehrere Modelle' : 'multiple models'
			);
			const assistant = page.locator(
				'.linker-genie > .linker-genie-open'
			);
			await expect(assistant).toBeVisible();
			for (const width of [320, 390]) {
				await page.setViewportSize({ width, height: 844 });
				await expect
					.poll(async () => {
						const row = await bar.boundingBox();
						const link = await assistant.boundingBox();
						return !!(
							row &&
							link &&
							link.height >= 44 &&
							link.x >= row.x + row.width + 7 &&
							Math.abs(link.y - row.y) <= 1 &&
							link.x + link.width <= width - 11
						);
					})
					.toBe(true);
			}
			await bar.locator('[data-linker-direct-inquiry]').last().click();
			await expect(
				page.locator('#lk-direct-inquiry-dialog')
			).toBeVisible();
			expect(
				await page.evaluate(
					() =>
						document.documentElement.scrollWidth - window.innerWidth
				)
			).toBe(0);
			for (const [width, height] of [
				[390, 844],
				[320, 568],
				[667, 390],
			] as const) {
				await page.setViewportSize({ width, height });
				await expectDirectInquiryLayout(page);
				const dialog = page.locator('#lk-direct-inquiry-dialog');
				await dialog.locator('[data-inq-tab="wa"]').click();
				await expectDirectInquiryLayout(page);
				await dialog.locator('[data-inq-tab="quote"]').click();
			}
			await page.setViewportSize({ width: 390, height: 844 });
			await page.keyboard.press('Escape');
			await page.goto(instance().url + paths[4]);
			await expect(
				page.locator('#lk-floating-cta-template, .lk-mobile-cta-bar')
			).toHaveCount(0);
			const contact = page.locator('form.linker-contact-form');
			for (const width of [768, 1101, 1200, 1440]) {
				await page.setViewportSize({ width, height: 900 });
				await contact.locator('input[name="consent"]').focus();
				await expect(
					contact.locator('a.linker-form-assistant')
				).toBeVisible();
				await expect(
					page.locator(
						'.linker-genie-open[aria-expanded="false"]:visible'
					)
				).toHaveCount(0);
			}
			await page.setViewportSize({ width: 390, height: 844 });
			for (const area of ['.linker-contact-rail', '#tv-footer-v2']) {
				const desk = page.locator(area);
				for (const channel of [
					'+49 174 4276991',
					'+86 133 1289 2178',
					'sales@de-linker.com',
					'chester@de-linker.com',
				]) {
					await expect(desk).toContainText(channel);
				}
			}
		}
	);
}

test('a pending customer receives the native receipt without leaving the product', async ({
	context,
	page,
}) => {
	const site = instance().url;
	const name = 'cta-quote-' + randomUUID();
	const email = name + '@example.test';
	const password = randomUUID();
	const id = wp([
		'user',
		'create',
		name,
		email,
		'--role=customer',
		'--first_name=Elena',
		'--last_name=Beispiel',
		'--user_pass=' + password,
		'--porcelain',
	]).trim();
	try {
		wp(['user', 'meta', 'update', id, 'linker_approval_status', 'pending']);
		wp(['user', 'meta', 'update', id, 'billing_company', 'Beispiel GmbH']);
		run('setup', email);
		try {
			await seedConsentCookies(context);
			await page.setViewportSize({ width: 1440, height: 900 });
			await page.goto(site + '/de/mein-konto/');
			await page.locator('#username').fill(email);
			await page.locator('#password').fill(password);
			await page.locator('[name=login][type=submit]').click();
			await expect(page.locator('body')).toHaveClass(/\blogged-in\b/);
			const challenges = challengeRequests(page);
			const product = site + routes.de[1];
			await page.goto(product);
			await page.locator('.pdp-purchase .pdp-btn-dark').click();
			const form = page.locator('[data-inq-form]');
			await expect(form.locator('[name=name]')).toHaveValue(
				'Elena Beispiel'
			);
			await expect(form.locator('[name=email]')).toHaveValue(email);
			await expect(form.locator('[name=company]')).toHaveValue(
				'Beispiel GmbH'
			);
			await form
				.locator('[name=message]')
				.fill('Bitte senden Sie mir ein Angebot für zwei Systeme.');
			await form.locator('[name=consent]').check();
			await form.locator('[type=submit]').click();
			const receipt = page.locator('[data-inq-receipt]');
			await expect(receipt).toBeVisible();
			const { orders } = JSON.parse(run('read'));
			expect(orders).toHaveLength(1);
			expect(orders[0].customer).toBe(Number(id));
			await expect(receipt).toContainText(String(orders[0].number));
			await expect(
				receipt.locator('[data-inq-continue]')
			).toHaveAttribute(
				'href',
				/^https:\/\/wa\.me\/8613312892178\?text=/
			);
			expect(page.url()).toBe(product);
			expect(challenges).toEqual([]);
		} finally {
			run('cleanup');
		}
	} finally {
		wp(['user', 'delete', id, '--yes']);
	}
});

test('a guest submits the written quote with the product, verification and a real receipt', async ({
	context,
	page,
}) => {
	const restore = applyTurnstileProfile();
	const email = 'quote-' + randomUUID() + '@example.test';
	try {
		run('setup', email);
		try {
			await seedConsentCookies(context);
			await page.setViewportSize({ width: 1440, height: 900 });
			await page.goto(instance().url + routes.en[1]);
			await page.locator('.pdp-purchase .pdp-btn-dark').click();
			const form = page.locator('[data-inq-form]');
			await form.locator('[name=name]').fill('Alex Example');
			await form.locator('[name=email]').fill(email);
			await form.locator('[data-inq-scope]').first().click();
			await form.locator('[name=consent]').check();
			await waitForTurnstile(form);
			await form.locator('[type=submit]').click();
			await expect(page.locator('[data-inq-receipt]')).toBeVisible();
			const { orders } = JSON.parse(run('read'));
			expect(orders).toHaveLength(1);
			expect(orders[0].source).toBe('contact');
			expect(orders[0].customer).toBe(0);
			await expect(page.locator('[data-inq-reference]')).toHaveText(
				'#' + orders[0].number
			);
		} finally {
			run('cleanup');
		}
	} finally {
		restore();
	}
});

for (const lang of ['en', 'de'] as const) {
	test(
		lang + ' sends the selected home project to its own Woo inquiry',
		async ({ context, page }) => {
			const restore = applyTurnstileProfile();
			const email = 'project-' + randomUUID() + '@example.test';
			try {
				run('setup', email);
				try {
					await seedConsentCookies(context);
					await page.setViewportSize({
						width: lang === 'de' ? 390 : 1440,
						height: 900,
					});
					await page.goto(instance().url + routes[lang][0]);
					const start = page.locator('[data-lk-launchbar]');
					await start
						.locator('[data-lk-launch-app]')
						.selectOption({ index: 1 });
					await start
						.locator('[data-lk-launch-size]')
						.selectOption({ index: 0 });
					await start
						.locator('[data-lk-launch-country]')
						.selectOption('AT');
					await start.locator('.lk-launch-submit').click();
					const form = page.locator('[data-inq-form]');
					await form.locator('[name=name]').fill('Alex Example');
					await form.locator('[name=email]').fill(email);
					const notes = form.locator('[name=message]');
					await notes.fill('Roof A');
					await form.locator('[name=consent]').check();
					const title = await page
						.locator('[data-inq-ctx-title]')
						.innerText();
					expect(title).toContain(
						lang === 'de' ? 'Österreich' : 'Austria'
					);
					expect(title).toContain('15 – 60 kWh');
					await page.locator('[data-inq-close]').click();
					await page.locator('[data-lk-country="DK"]').click();
					await page.locator('[data-lk-tier]').last().click();
					await page.locator('.lk-contact-open').click();
					await expect(notes).toHaveValue('');
					await expect(
						form.locator('[name=consent]')
					).not.toBeChecked();
					await page.locator('[data-inq-close]').click();
					await start.locator('.lk-launch-submit').click();
					await expect(notes).toHaveValue('Roof A');
					await expect(
						form.locator('[name=consent]')
					).not.toBeChecked();
					await form.locator('[name=consent]').check();
					await waitForTurnstile(form);
					await form.locator('[type=submit]').click();
					await expect(
						page.locator('[data-inq-receipt]')
					).toBeVisible();
					const { orders } = JSON.parse(run('read'));
					expect(orders).toHaveLength(1);
					const order = orders[0];
					expect(order.source).toBe('contact');
					await expect(
						page.locator('[data-inq-reference]')
					).toHaveText('#' + order.number);
					const recorded = wp([
						'eval',
						`echo wc_get_order(${Number(order.id)})->get_customer_note();`,
					]);
					expect(recorded.trim()).toBe(title + '\nRoof A');
				} finally {
					run('cleanup');
				}
			} finally {
				restore();
			}
		}
	);
}
