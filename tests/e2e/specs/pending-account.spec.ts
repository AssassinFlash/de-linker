/** Pending customers keep their workspace and the same session when approved. */
import { expect, test, type Page, type BrowserContext } from '@playwright/test';
import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import {
	applyTurnstileProfile,
	instance,
	REPO_ROOT,
	wp,
} from '../lib/instance';
import { seedConsentCookies } from '../lib/consent';
import { mark, since } from '../lib/mail';
import { submitRegistration } from '../lib/turnstile';

const fixture = join(REPO_ROOT, 'tests/e2e/fixtures/pending-account.php');
const run = (...args: string[]) => wp(['eval-file', fixture, ...args]);
const read = () => JSON.parse(run('read'));
const output = join(
	REPO_ROOT,
	'.scratch/e2e-shots/pending-account',
	process.env.LINKER_222_RUN ?? 'latest'
);
const password = '222-Browser-Only!2026';

async function shot(page: Page, name: string): Promise<void> {
	await page.evaluate(async () => {
		await document.fonts.ready;
		await Promise.all(
			Array.from(document.images, async (image) => {
				image.loading = 'eager';
				await image.decode().catch(() => undefined);
			})
		);
	});
	expect(
		await page.evaluate(
			() => document.documentElement.scrollWidth <= innerWidth
		),
		'No horizontal overflow'
	).toBe(true);
	await page.screenshot({
		path: join(output, `${name}.png`),
		fullPage: true,
		animations: 'disabled',
	});
}

let restoreTurnstile: (() => void) | undefined;
test.beforeAll(() => {
	restoreTurnstile = applyTurnstileProfile();
});
test.afterAll(() => restoreTurnstile?.());

test.beforeEach(async ({ context }) => {
	await seedConsentCookies(context);
});

for (const language of ['en', 'de'] as const) {
	for (const width of [1440, 390]) {
		test(`${language} ${width}: register → pending workspace and inquiry → approve in the same session`, async ({
			browser,
		}) => {
			const email = `tester222-${language}-${width}-${Date.now()}@example.test`;
			const base = instance().url;
			const account =
				language === 'de' ? '/de/mein-konto/' : '/my-account/';
			const product =
				language === 'de'
					? '/de/produkt/saj-h2-10k-t3/'
					: '/product/saj-h2-10k-t3/';
			const request =
				language === 'de'
					? '/de/proforma-anfrage/'
					: '/proforma-request/';
			const pending =
				language === 'de'
					? 'Ihr Konto wird geprüft. Preise nach Freigabe.'
					: 'Account under review. Prices after approval.';
			const prefix = `${language}-${width}`;
			mkdirSync(output, { recursive: true });
			run('setup', email);
			let context: BrowserContext | undefined;
			try {
				context = await browser.newContext({
					viewport: { width, height: 900 },
					reducedMotion: 'reduce',
				});
				await seedConsentCookies(context);
				await context.addInitScript(() =>
					localStorage.setItem(
						'linker-genie-peek-dismissed-until',
						String(Date.now() + 86_400_000)
					)
				);
				const page = await context.newPage();
				const priceBlock = page.locator('.pdp-purchase .pdp-price');
				await page.goto(base + account + 'register/');
				// The two-step form (owner ruling 2026-10-17, variant B): the
				// company first - the role is a radio group, not a select -
				// then the person and the sign-in details.
				await page.fill('#billing_company', '222 Browser Solar GmbH');
				await page
					.locator(
						'label.radio[for="linker_customer_role_installer"]'
					)
					.click();
				await page.selectOption('#billing_country', 'DE');
				await page.fill(
					'#linker_company_website',
					'222browser.example'
				);
				await shot(page, `${prefix}-register-step-1`);
				await page.locator('[data-next]').click();
				await expect(
					page.locator('form[data-linker-register]')
				).toHaveAttribute('data-active-step', '2');
				await page.fill('#billing_first_name', 'Maria');
				await page.fill('#billing_last_name', 'Beispiel');
				await page.fill('#reg_email', email);
				await page.fill('#reg_password', password);
				await shot(page, `${prefix}-register`);
				await submitRegistration(page, base + account);
				await expect(
					page.locator('.linker-account-status')
				).toBeVisible();
				await expect(
					page.locator('.linker-account-main')
				).toBeVisible();
				await expect(
					page.locator('a[href*="action=logout"]').first()
				).toBeAttached();
				const loginCookie = (await context.cookies()).find((cookie) =>
					cookie.name.startsWith('wordpress_logged_in_')
				);
				expect(
					Boolean(loginCookie),
					'Registration establishes a WordPress session'
				).toBe(true);
				const registered = read();
				expect(registered.status).toBe('pending');
				// TestMode redirects every send to the tester, and a delivered
				// job is gone from the queue: the subject is the stable
				// evidence of the customer's registration mail either way.
				// The outbox delivers asynchronously, so the mail may land
				// a beat after the registration response.
				await expect
					.poll(
						() =>
							read().mail.some((mail: { subject: string }) =>
								/registration|Registrierung/i.test(mail.subject)
							),
						{ timeout: 20_000 }
					)
					.toBe(true);
				await shot(page, `${prefix}-registered`);

				await page.goto(base + product);
				await expect(priceBlock).toContainText(pending);
				await expect(
					priceBlock.locator('.woocommerce-Price-amount')
				).toHaveCount(0);
				await shot(page, `${prefix}-pending-product`);
				// Both layouts add a draft from the product's purchase panel.
				// The fixed phone bar starts a direct quote or WhatsApp instead.
				await page
					.locator('.pdp-purchase')
					.getByRole('link', {
						name:
							language === 'de'
								? /Zum Lösungsentwurf/
								: /Add to solution draft/,
					})
					.click();
				await page.goto(base + request);
				const form = page.locator('form.linker-inquiry-form');
				await expect(form).toBeVisible();
				await form
					.locator('[name="message"]')
					.fill('Please contact me about this product.');
				await form.locator('[name="consent"]').check();
				await form.locator('[type="submit"]').click();
				await expect(
					page.locator('.linker-form-success')
				).toBeVisible();
				const inquiry = read();
				expect(inquiry.orders).toHaveLength(1);
				expect(inquiry.orders[0]).toEqual({
					customer: registered.user,
					status: 'inquiry-received',
					items: 1,
				});
				await shot(page, `${prefix}-pending-inquiry`);

				await page.goto(base + account);
				await expect(
					page.locator('.linker-account-status h2')
				).toBeVisible();
				await expect(
					page
						.locator(
							width === 390
								? '.linker-account-mobile-menu > summary'
								: '.linker-account-sidebar'
						)
						.first()
				).toBeVisible();
				await expect(
					page.locator('.linker-account-main')
				).not.toContainText(/€|EUR/);
				await shot(page, `${prefix}-pending-account`);
				if (width === 390) {
					const menu = page.locator('.linker-account-mobile-menu');
					await menu.locator('summary').click();
					const saved = menu.getByRole('link', {
						name:
							language === 'de'
								? 'Gespeicherte Lösungen'
								: 'Saved solutions',
					});
					const savedUrl = await saved.getAttribute('href');
					if (!savedUrl)
						throw new Error('Missing saved solutions URL');
					await saved.click();
					await expect(page).toHaveURL(savedUrl);
					await menu.locator('summary').click();
					await expect(
						menu.locator('a[href*="action=logout"]')
					).toBeVisible();
					const company = menu.getByRole('link', {
						name: language === 'de' ? 'Unternehmen' : 'Company',
					});
					const companyUrl = await company.getAttribute('href');
					if (!companyUrl) throw new Error('Missing company URL');
					await company.click();
					await expect(page).toHaveURL(companyUrl);
				}
				// The German account pages carry translated URL segments
				// (linker-i18n), so each language walks its own slugs.
				const endpoints =
					language === 'de'
						? [
								'anfragen/',
								'dokumente/',
								'gespeicherte-loesungen/',
								'unternehmen/',
								'kontodaten/',
							]
						: [
								'inquiries/',
								'documents/',
								'saved-solutions/',
								'company/',
								'edit-account/',
							];
				for (const endpoint of endpoints) {
					await page.goto(base + account + endpoint);
					await expect(page).toHaveURL(base + account + endpoint);
					await expect(
						page.locator('.linker-account-status')
					).toBeVisible();
					await expect(page.locator('#username')).toHaveCount(0);
				}

				const decision = JSON.parse(run('approved'));
				writeFileSync(
					join(output, `${prefix}-decision.json`),
					JSON.stringify(decision, null, 2)
				);
				expect(decision.status).toBe('approved');
				const committed = read();
				expect(committed.stored_status).toBe('approved');
				expect(committed.status).toBe('approved');
				await page.goto(base + product);
				await expect(
					priceBlock.locator('.woocommerce-Price-amount').first()
				).toBeVisible();
				await expect(priceBlock).not.toContainText(pending);
				const approvedCookie = (await context.cookies()).find(
					(cookie) => cookie.name === loginCookie?.name
				);
				expect(
					approvedCookie?.value === loginCookie?.value,
					'Approval preserves the original customer session cookie'
				).toBe(true);
				await shot(page, `${prefix}-approved-product`);
				const accountResponse = await page.goto(base + account);
				writeFileSync(
					join(output, `${prefix}-account-readback.json`),
					JSON.stringify(
						{
							...read(),
							responseStatus: accountResponse?.status(),
							fromServiceWorker:
								accountResponse?.fromServiceWorker(),
							cacheControl:
								accountResponse?.headers()['cache-control'],
							responseHasPendingNotice: (
								await accountResponse?.text()
							)?.includes(
								'class="linker-gate linker-account-status"'
							),
							pendingNoticeCount: await page
								.locator('.linker-account-status')
								.count(),
						},
						null,
						2
					)
				);
				await expect(
					page.locator('.linker-account-status')
				).toHaveCount(0);
				await expect(
					page.locator('.linker-account-main')
				).not.toContainText(/€|EUR/);
				await expect(
					page.locator('.linker-account-main dt').filter({
						hasText: language === 'de' ? /^Betrag$/ : /^Amount$/,
					})
				).toHaveCount(0);
				await shot(page, `${prefix}-approved-account`);
				await page
					.locator('a.linker-account-row[data-inquiry]')
					.first()
					.click();
				await expect(
					page.locator('.linker-account-main')
				).not.toContainText(pending);
				await expect(
					page.locator('.linker-price-note').first()
				).toHaveText(
					language === 'de' ? 'Preis auf Anfrage' : 'Price on request'
				);
				await shot(page, `${prefix}-approved-inquiry`);
				// Same mail evidence as registration: the subject, polled for
				// the asynchronous delivery.
				const approved = read();
				await expect
					.poll(
						() =>
							read().mail.some((mail: { subject: string }) =>
								/approved|freigegeben/i.test(mail.subject)
							),
						{ timeout: 20_000 }
					)
					.toBe(true);
				if (language === 'en' && width === 1440) {
					const before = mark();
					run('deliver-one');
					const captured = since(before);
					expect(captured).toHaveLength(1);
					expect(captured[0]?.to).toEqual(['tester222@example.test']);
					expect(captured[0]?.cc).toEqual([]);
					expect(captured[0]?.bcc).toEqual([]);
				}
				const reason =
					language === 'de'
						? 'Bitte ergänzen Sie Ihre Unternehmensdaten.'
						: 'Please complete your company information.';
				run('restricted', reason);
				await page.goto(base + request);
				await expect(
					page.locator('.linker-inquiry-restriction')
				).toContainText(reason);
				await expect(
					page.locator('form.linker-inquiry-form')
				).toBeVisible();
				await shot(page, `${prefix}-restricted-reason`);
				await page.goto(base + account);
				await expect(
					page.locator('.linker-account-status')
				).toContainText(reason);
				await expect(
					page.locator('.linker-gate-badge.is-restricted')
				).toBeVisible();
				await expect(
					page.locator('.linker-account-main')
				).toBeVisible();
				await shot(page, `${prefix}-restricted-account`);
				// The company editor and the inquiry warning point to the same
				// account. Saving evidence must not grant approval or replace an order.
				const edit = page.locator(
					'.linker-account-status .linker-gate-btn.is-primary'
				);
				await edit.click();
				const editor = page.url();
				expect(editor).toBe(
					base +
						account +
						(language === 'de'
							? 'unternehmen/rechnungsadresse/'
							: 'company/billing/')
				);
				await expect(edit).toHaveCount(0);
				const website = page.locator('#linker_company_website');
				await expect(website).toHaveValue('https://222browser.example');
				await page.fill('#billing_address_1', 'Triftstraße 5');
				await page.fill('#billing_postcode', '80538');
				await page.fill('#billing_city', 'München');
				await website.fill('updated.example');
				await page.locator('button[name=save_address]').click();
				await expect(
					page.locator('.woocommerce-message').first()
				).toBeVisible();
				await page.goto(editor);
				await expect(website).toHaveValue('https://updated.example');
				expect(read().status).toBe('restricted');
				await page.goto(base + request);
				const fix = page
					.locator('.linker-inquiry-restriction a[href]')
					.filter({
						hasText:
							/Edit company details|Unternehmensdaten bearbeiten/,
					});
				await expect(fix).toHaveAttribute('href', editor);
				await expect(fix).toHaveAttribute('target', '_blank');
				await page.goto(base + product);
				await expect(priceBlock).toContainText(
					language === 'de'
						? 'Für Ihr Konto nicht verfügbar'
						: 'Not available for your account'
				);
				await expect(
					priceBlock.locator('.woocommerce-Price-amount')
				).toHaveCount(0);
				await shot(page, `${prefix}-restricted-product`);
				run('rejected', reason);
				await page.goto(base + account);
				await expect(page.locator('#username')).toBeVisible();
				writeFileSync(
					join(output, `${prefix}.json`),
					JSON.stringify(
						{
							language,
							width,
							registered: registered.status,
							inquiry: inquiry.orders,
							approvalPreservedSession: true,
							approved: approved.status,
							mail: approved.mail,
							rejectedSessionEnded: true,
						},
						null,
						2
					)
				);
			} finally {
				try {
					await context?.close();
				} finally {
					run('cleanup');
				}
			}
		});
	}
}
