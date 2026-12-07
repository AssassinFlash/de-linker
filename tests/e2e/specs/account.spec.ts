/**
 * The account surface's edges (matrix rows: Lost password, Registration's
 * validation, Account details, Company, Documents/Inquiries empty states).
 *
 * The commercial chain (commerce.spec.ts) walks the happy path; this file
 * pins the refusals and the account forms: a wrong password is refused, the
 * password reset answers, the register form refuses a bad email server-side,
 * an approved partner's details and company forms save, and a fresh account
 * reads the designed empty states. A customer is made per test through
 * WP-CLI and approved (Registration\Approval::STATUS_META) — no shared state.
 */

/**
 * External dependencies
 */
import { openHeaderAccount } from '../lib/account-entry';
import { expect, test, type Page } from '@playwright/test';

/**
 * Internal dependencies
 */
import {
	applyTurnstileProfile,
	isolateMailBudgets,
	instance,
	wp,
	REPO_ROOT,
} from '../lib/instance';
import { seedConsentCookies } from '../lib/consent';
import { waitForTurnstile } from '../lib/turnstile';
import { mark, since } from '../lib/mail';

// The CookieYes banner covers the reset card until answered; pre-seed the
// consent cookies so every goto starts from an answered banner.
test.beforeEach(async ({ context }) => {
	await seedConsentCookies(context);
});

const PASSWORD = 'e2e-Account-2026!';

/** The password the reset chain writes and then signs in with. */
const NEW_PASSWORD = 'e2e-Reset-2026!x';

/**
 * The account's own register page (owner ruling 2026-10-16: sign-in and
 * sign-up are two pages). The endpoint is WooCommerce's, so the page sits
 * under the account page's URL.
 */
const REGISTER = '/my-account/register/';

function url(path: string): string {
	return `${instance().url}${path}`;
}

async function submitRegistration(page: Page, account: string): Promise<void> {
	const registerUrl = page.url();
	await waitForTurnstile(page.locator('form[data-linker-register]'));
	await Promise.all([
		page.waitForResponse(
			(response) =>
				response.url() === registerUrl &&
				response.request().method() === 'POST',
			{ timeout: 120_000 }
		),
		page.locator('button[name="register"]').click(),
	]);
	await expect(page).toHaveURL(url(account), { timeout: 60_000 });
}

/**
 * A face's screenshot, into the run's own scratch directory under the repo
 * root (`.scratch/`, the repository's working area — `.gitignore` keeps
 * `.scratch/e2e-shots/` out of version control). The shots are evidence of
 * what this run rendered, not a record to commit: they used to be written
 * into `docs/acceptance/2026-10-13/account-auth/shots/`, where every run
 * rewrote the committed PNGs and left a version-noise diff behind (ledger
 * H10). The historical PNGs stay where they are, as that ticket's record;
 * this spec no longer writes to them.
 */
function shot(page: Page, name: string): Promise<Buffer> {
	return page.screenshot({
		path: `${REPO_ROOT}/.scratch/e2e-shots/account-auth/${name}.png`,
		fullPage: true,
	});
}

/** An approved customer, made through WP-CLI, never through the UI. */
function createCustomer(stamp: number, locale: string): string {
	const login = `e2e-acct-${locale}-${stamp}`;
	const id = wp([
		'user',
		'create',
		login,
		`${login}@example.test`,
		'--role=customer',
		`--user_pass=${PASSWORD}`,
		'--porcelain',
	]).trim();
	if (!/^\d+$/.test(id)) {
		throw new Error(`user create did not return an id: ${id}`);
	}
	wp(['user', 'meta', 'update', id, 'linker_approval_status', 'approved']);
	wp([
		'user',
		'meta',
		'update',
		id,
		'locale',
		locale === 'de' ? 'de_DE_formal' : 'en_US',
	]);
	return login;
}

/** The site's own sign-in form, submitted the way commerce.spec submits. */
async function signIn(
	page: Page,
	login: string,
	password: string
): Promise<void> {
	await page.goto(url('/my-account/'));
	await page.fill('#username', login);
	await page.fill('#password', password);
	await page.locator('button[name="login"]').focus();
	await page.keyboard.press('Enter');
	await page.waitForLoadState('load');
	// The session settles on the rendered page: the account menu carries the
	// sign-out link once WordPress has the cookie (its own row, hidden until
	// the menu opens — the count is the signal, not its visibility). The entry
	// is the one-click URL (ticket #184): WordPress's own logout action with
	// its nonce, not the endpoint URL that asks for confirmation first.
	await page.waitForFunction(
		() => document.querySelectorAll('a[href*="action=logout"]').length >= 1,
		null,
		{ timeout: 30_000 }
	);
}

/** Read the customer's actual reset email, after the local mail worker runs. */
async function resetEmailLink(email: string, submitted: number): Promise<URL> {
	let address = '';
	await expect
		.poll(
			() => {
				wp([
					'action-scheduler',
					'run',
					'--hooks=linker_commerce_mail_attempt',
					'--batches=1',
					'--quiet',
				]);
				for (const message of since(submitted)) {
					if (!message.to.includes(email)) continue;
					address =
						(message.html || message.body)
							.replace(/&(?:amp|#0*38);/g, '&')
							.match(
								/https?:\/\/[^\s"'<>]*[?&]key=[^\s"'<>]+/
							)?.[0] ?? '';
					if (address) return true;
				}
				return false;
			},
			{
				timeout: 90_000,
				message: 'the reset email arrives for this customer',
			}
		)
		.toBe(true);
	return new URL(address);
}

const LOCALES = [
	{
		locale: 'en',
		account: '/my-account/',
		lost: '/my-account/lost-password/',
	},
	{
		locale: 'de',
		account: '/de/mein-konto/',
		lost: '/de/mein-konto/lost-password/',
	},
] as const;

test.describe('first-time account and recovery journeys', () => {
	let restoreProtection: (() => void) | undefined;
	let restoreBudgets: (() => void) | undefined;
	test.beforeAll(() => {
		restoreProtection = applyTurnstileProfile(instance().name);
		restoreBudgets = isolateMailBudgets();
	});
	test.afterAll(() => {
		try {
			restoreBudgets?.();
		} finally {
			restoreProtection?.();
		}
	});

	for (const { locale, account, lost } of LOCALES) {
		for (const width of [1440, 390]) {
			test(`${locale}-${width}: a first visitor opens registration, enters company and person details, and gets their account`, async ({
				page,
			}) => {
				await page.setViewportSize({
					width,
					height: width === 390 ? 844 : 900,
				});
				const email = `e2e-first-account-${locale}-${width}-${Date.now()}@example.test`;
				await page.goto(url(locale === 'de' ? '/de/' : '/'));
				await page
					.locator('.hero-ops .linker-create-account:visible')
					.click();

				const register = page.locator('form[data-linker-register]');
				await expect(register).toHaveAttribute('data-active-step', '1');
				await page
					.locator('#billing_company')
					.pressSequentially('Review Solar GmbH', { delay: 100 });
				await page
					.locator(
						'label.radio[for="linker_customer_role_installer"]'
					)
					.click();
				await page.locator('#billing_country').selectOption('DE');
				await page
					.locator('#linker_company_website')
					.fill('review-solar.example');
				await shot(page, `${locale}-${width}-register-company`);
				await register
					.getByRole('button', {
						name: locale === 'de' ? 'Weiter' : 'Continue',
					})
					.click();

				await expect(register).toHaveAttribute('data-active-step', '2');
				await page.fill('#billing_first_name', 'Maria');
				await page.fill('#billing_last_name', 'Musterfrau');
				await page
					.locator('#reg_email')
					.pressSequentially(email, { delay: 50 });
				await page.fill('#reg_password', PASSWORD);
				await shot(page, `${locale}-${width}-register-person`);
				await submitRegistration(page, account);
				await expect(page.locator('body')).toHaveClass(/\blogged-in\b/);
				await expect(register).toHaveCount(0);
				await shot(page, `${locale}-${width}-register-confirmation`);
			});

			test(`${locale}-${width}: the lost-password request answers and its link opens the new-password card`, async ({
				page,
			}) => {
				await page.setViewportSize({
					width,
					height: width === 390 ? 844 : 900,
				});
				const login = createCustomer(Date.now(), locale);
				await page.goto(url(account));
				const recovery = page.getByRole('link', {
					name: /lost your password|passwort vergessen/i,
				});
				await expect(recovery).toBeInViewport();
				await expect(recovery).toHaveAttribute(
					'aria-expanded',
					'false'
				);
				await recovery.click();
				const request = page.getByRole('region', {
					name:
						locale === 'de'
							? 'Passwort zurücksetzen'
							: 'Reset your password',
				});
				const endpoint = new URL(
					(await request.locator('form').getAttribute('action')) ??
						'',
					url(account)
				);
				expect(endpoint.pathname).toBe(
					locale === 'de' ? account + 'passwort-zuruecksetzen/' : lost
				);
				await expect(request.getByRole('textbox')).toBeFocused();
				await request
					.getByRole('textbox')
					.fill(`${login}@example.test`);
				await shot(page, `${locale}-${width}-reset-request`);
				const submitted = mark();
				await request
					.getByRole('button', {
						name:
							locale === 'de'
								? 'Link zum Zurücksetzen senden'
								: 'Send reset link',
					})
					.click();
				await page.waitForLoadState('load');
				await expect(
					page.getByRole('heading', {
						name:
							locale === 'de'
								? 'Prüfen Sie Ihr E-Mail-Postfach'
								: 'Check your email',
					}),
					'the request is answered'
				).toBeVisible();
				await expect(
					page.locator('.linker-auth-card .woocommerce-message')
				).toContainText(
					locale === 'de'
						? 'Ihre Anfrage zum Zurücksetzen des Passworts ist eingegangen.'
						: 'Password reset requested.'
				);
				await expect(
					page.locator('.woocommerce-error'),
					'an existing account is not refused'
				).toHaveCount(0);
				await shot(page, `${locale}-${width}-lost-password`);

				const resetLink = await resetEmailLink(
					`${login}@example.test`,
					submitted
				);
				expect(resetLink.origin).toBe(new URL(url(account)).origin);
				expect(resetLink.pathname).toBe(endpoint.pathname);
				await page.goto(resetLink.href);
				await page.waitForLoadState('load');

				// The redesigned card, with Woo's own hidden credentials inside it.
				const card = page.locator(
					'.linker-auth-inner--solo .linker-auth-card'
				);
				await expect(
					card,
					'the reset link lands on the card, not on bare WooCommerce markup'
				).toBeVisible();
				await expect(
					card.locator('h1'),
					'the card titles the new password'
				).toHaveText(
					locale === 'de'
						? 'Wählen Sie ein neues Passwort'
						: 'Choose a new password'
				);
				await expect(page.locator('#password_1')).toBeVisible();
				await expect(page.locator('#password_2')).toBeVisible();
				await expect(
					page.locator('input[name="reset_key"]'),
					'the key from the link rides along'
				).not.toHaveValue('');
				await expect(
					page.locator('input[name="reset_login"]'),
					'the login from the link rides along'
				).toHaveValue(login);
				await expect(
					page.locator(
						'input[name="woocommerce-reset-password-nonce"]'
					),
					'the form posts with WooCommerce own nonce'
				).not.toHaveValue('');
				await shot(page, `${locale}-${width}-reset-form`);

				// A password below the site's minimum never leaves the page: the meter
				// is WooCommerce's own (min_password_strength 3) and it holds the form's
				// button. There is no server-side strength gate to reach — WooCommerce
				// refuses nothing weaker than the empty string.
				await page.fill('#password_1', 'abc');
				await page.fill('#password_2', 'abc');
				await expect(
					page.locator(
						'form.woocommerce-ResetPassword button[type="submit"]'
					),
					'WooCommerce own meter holds a weak password on the page'
				).toBeDisabled();

				// Two different passwords: the chain's own line names the mismatch and
				// the form stays put (no round trip, no lost key).
				await page.fill('#password_1', NEW_PASSWORD);
				await page.fill('#password_2', `${NEW_PASSWORD}x`);
				const setPassword = page.getByRole('button', {
					name:
						locale === 'de'
							? 'Neues Passwort speichern'
							: 'Set new password',
				});
				await setPassword.click();
				await expect(
					page.locator('[data-password-mismatch]'),
					'the mismatch is named under the field it belongs to'
				).toBeVisible();
				await expect(page).toHaveURL(/show-reset-form/);
				await shot(page, `${locale}-${width}-reset-mismatch`);

				// The real save: the same card resets the password, WooCommerce's own
				// confirmation opens the sign-in card, and the new password signs in —
				// the whole chain, with the account this test created.
				await page.fill('#password_2', NEW_PASSWORD);
				await setPassword.click();
				await page.waitForLoadState('load');
				await expect(
					page
						.locator('.woocommerce-message, .woocommerce-info')
						.first(),
					'the reset is confirmed on the sign-in card'
				).toBeVisible();
				await expect(page.locator('#username')).toBeVisible();
				await shot(page, `${locale}-${width}-reset-done`);

				await page.goto(url(locale === 'de' ? '/de/' : '/'));
				await openHeaderAccount(page, account);
				await expect(page).toHaveURL(url(account));
				await page.fill('#username', login);
				await page.fill('#password', NEW_PASSWORD);
				await page.locator('button[name="login"]').focus();
				await page.keyboard.press('Enter');
				await page.waitForLoadState('load');
				await expect(
					page.locator('a[href*="action=logout"]'),
					'the password the reset saved is the one that signs in'
				).not.toHaveCount(0);
			});
		}
	}
});

for (const { locale, account, lost } of LOCALES) {
	test(`${locale}: a wrong password is refused with the form's own error`, async ({
		page,
	}) => {
		const login = createCustomer(Date.now(), locale);
		await page.goto(url(account));
		await page.fill('#username', login);
		await page.fill('#password', 'not-the-password');
		await page.locator('button[name="login"]').focus();
		await page.keyboard.press('Enter');
		await page.waitForLoadState('load');

		const error = page.locator('.woocommerce-error');
		await expect(
			error.first(),
			'the throwaway password is refused with a notice'
		).toBeVisible();
		await expect(
			page.locator('#username'),
			'the visitor stays on the sign-in form'
		).toBeVisible();
		await shot(page, `${locale}-wrong-password`);
	});

	for (const width of [1440, 390]) {
		test(`${locale}-${width}: a wrong or spent reset key never offers the new-password form`, async ({
			page,
		}) => {
			await page.setViewportSize({
				width,
				height: width === 390 ? 844 : 900,
			});
			const login = createCustomer(Date.now(), locale);
			const id = wp(['user', 'get', login, '--field=ID']).trim();
			if (!/^\d+$/.test(id)) {
				throw new Error(`the fixture account has no id: ${id}`);
			}
			const key = wp([
				'eval',
				`$u = get_user_by( 'login', '${login}' ); echo get_password_reset_key( $u );`,
			]).trim();
			expect(key, 'the fixture account carries a reset key').not.toBe('');
			const reset = `${lost}?show-reset-form=true&key=${encodeURIComponent(
				key
			)}&id=${id}`;

			// The redesigned card answers in one of two modes. A key that is not
			// the account's own never reaches the new-password form: the same
			// card asks for the account instead (the request form).
			await page.goto(
				url(
					`${lost}?show-reset-form=true&key=${encodeURIComponent(
						`not-${key}`
					)}&id=${id}`
				)
			);
			await page.waitForLoadState('load');
			const card = page.locator(
				'.linker-auth-inner--solo .linker-auth-card'
			);
			await expect(card, 'the card itself answers').toBeVisible();
			const retry = card.getByRole('button', {
				name:
					locale === 'de'
						? 'Link zum Zurücksetzen senden'
						: 'Send reset link',
				exact: true,
			});
			const invalidKey = page.getByRole('alert').filter({
				hasText:
					locale === 'de'
						? 'Der Schlüssel ist ungültig oder wurde bereits verwendet.'
						: 'This key is invalid or has already been used.',
			});
			await expect(invalidKey).toBeVisible();
			await expect(retry).toBeVisible();
			await expect(
				page
					.locator('input#user_login, input[name="user_login"]')
					.first(),
				'a wrong key gets the request form'
			).toBeVisible();
			await expect(
				page.locator('#password_1'),
				'a wrong key never sees password fields'
			).toHaveCount(0);
			await shot(page, `${locale}-reset-wrong-key`);

			// The account's own key opens the new-password form and saves once.
			await page.goto(url(reset));
			await page.waitForLoadState('load');
			await expect(page.locator('#password_1')).toBeVisible();
			await page.fill('#password_1', NEW_PASSWORD);
			await page.fill('#password_2', NEW_PASSWORD);
			await card
				.locator('form.woocommerce-ResetPassword button[type="submit"]')
				.click();
			await page.waitForLoadState('load');
			await expect(
				page.locator('.woocommerce-message, .woocommerce-info').first(),
				'the account own key saves once'
			).toBeVisible();

			// The spent key no longer opens the new-password form: the same
			// address falls back to the request form.
			await page.goto(url(reset));
			await page.waitForLoadState('load');
			await expect(
				page
					.locator('input#user_login, input[name="user_login"]')
					.first(),
				'the spent key gets the request form'
			).toBeVisible();
			await expect(
				page.locator('#password_1'),
				'the spent key never sees password fields'
			).toHaveCount(0);
			await expect(invalidKey).toBeVisible();
			await expect(retry).toBeVisible();
			await shot(page, `${locale}-reset-spent-key`);
		});
	}

	for (const width of [1440, 390]) {
		test(`${locale}-${width}: account details save names its error and keeps the typing`, async ({
			page,
		}) => {
			await page.setViewportSize({
				width,
				height: width === 390 ? 844 : 900,
			});
			const login = createCustomer(Date.now(), locale);
			await page.goto(url(account));
			await page.fill('#username', login);
			await page.fill('#password', PASSWORD);
			await page.locator('button[name="login"]').click();
			await page.waitForLoadState('load');

			const edit = await page
				.goto(url(`${account}edit-account/`))
				.then(() => true)
				.catch(() => false);
			expect(edit, 'the account details page opens').toBe(true);
			const first = page.locator(
				'#account_first_name, input[name="account_first_name"]'
			);
			const email = page.locator(
				'#account_email, input[name="account_email"]'
			);
			await expect(first).toBeVisible();

			// A save the server refuses: a changed email asks for the current
			// password; without it the error is named and the typing stays.
			// (A malformed email never leaves the browser: the field is typed
			// email and native validation holds the form — no server state.)
			await first.fill('Saved');
			await email.fill(`${login}-new@example.test`);
			await page.locator('button[name="save_account_details"]').click();
			await page.waitForLoadState('load');
			await expect(
				page.locator('.woocommerce-error').first(),
				'the refused save names its error'
			).toBeVisible();
			await expect(
				first,
				'the refused save keeps the typing'
			).toHaveValue('Saved');
			await shot(page, `${locale}-account-save-error`);

			// The corrected save: the profile's own email, the required last
			// name, and no password fields touched (Woo takes them all or
			// none) — the save confirms on the same card.
			await email.fill(`${login}@example.test`);
			await page
				.locator('#account_last_name, input[name="account_last_name"]')
				.first()
				.fill('Tester');
			await page.locator('button[name="save_account_details"]').click();
			await page.waitForLoadState('load');
			await expect(
				page.locator('.woocommerce-message[role="alert"]')
			).toContainText(
				locale === 'de'
					? 'Kontodetails erfolgreich geändert.'
					: 'Account details changed successfully.'
			);
			await shot(page, `${locale}-account-save-success`);
		});
	}
}

const registrationTest = test.extend<{ localRegistrationProfile: void }>({
	localRegistrationProfile: [
		async ({}, use) => {
			const restore = applyTurnstileProfile();
			try {
				await use();
			} finally {
				restore();
			}
		},
		{ auto: true },
	],
});

registrationTest(
	'en: the register form carries its client constraints and refuses a bad email server-side',
	async ({ page }) => {
		// The sign-up card lives on the register page (owner ruling 2026-10-16),
		// not below the sign-in card; a refused registration stays on it.
		await page.goto(url(REGISTER));

		// The form's own constraints: the fields a visitor must fill are marked,
		// the email field is typed (the browser reports what it cannot answer).
		const email = page.locator('#reg_email, input[name="email"]').first();
		await expect(email).toHaveAttribute('required', /.*/);
		await expect(email).toHaveAttribute('type', 'email');
		await expect(
			page.locator('#reg_password, input[name="password"]').first()
		).toHaveAttribute('required', /.*/);

		// The browser's own gate refuses what it can see is not an address
		// (requestSubmit runs the constraints: no request leaves the page). The
		// server's gate is reached with an address the browser accepts but the
		// site refuses: x@y has no domain WordPress accepts. Submitted with the
		// keyboard, the way commerce.spec submits this build's register button.
		await page.fill('#billing_company', 'Constraint Check GmbH');
		await page
			.locator('label.radio[for="linker_customer_role_installer"]')
			.click();
		await page.selectOption('#billing_country', 'DE');
		await page.fill(
			'#linker_company_website',
			'https://constraint-check.example'
		);
		await page.locator('[data-next]').click();
		await expect(
			page.locator('form[data-linker-register]')
		).toHaveAttribute('data-active-step', '2');
		await page.fill('#billing_first_name', 'Erika');
		await page.fill('#billing_last_name', 'Mustermann');
		await email.fill('x@y');
		await page.fill('#reg_password', PASSWORD);
		await page.waitForTimeout(3_300);
		await page.locator('button[name="register"]').click();
		await page.waitForLoadState('load');
		await expect(page).toHaveURL(new RegExp('/register/?$'));
		const refusal = page
			.locator('form[data-linker-register]')
			.getByRole('alert')
			.filter({
				hasText: 'Please provide a valid email address.',
			});
		await expect(
			refusal,
			'the impossible address is refused on the register page'
		).toBeVisible();
		expect(
			wp([
				'eval',
				"echo get_user_by('email', 'x@y') ? 'registered' : 'absent';",
			])
		).toBe('absent');
		await expect(
			page.locator('#reg_email'),
			'the refused sign-up stays on its own card'
		).toBeVisible();
		await expect(
			page.locator('#username'),
			'the sign-in card is not on the register page'
		).toHaveCount(0);
		await shot(page, 'en-register-invalid-email');
	}
);

test('en: sign-in and sign-up are two pages and link to each other', async ({
	page,
}) => {
	// The sign-in page carries the sign-in card and the link to the sign-up.
	await page.goto(url('/my-account/'));
	await expect(
		page.locator('#username'),
		'the account page opens the sign-in card'
	).toBeVisible();
	await expect(
		page.locator('#reg_email'),
		'the sign-up card is not on the account page'
	).toHaveCount(0);
	const toRegister = page
		.getByRole('region', { name: 'Sign in' })
		.getByRole('link', {
			name: 'Create your business account',
			exact: true,
		});
	await expect(toRegister).toHaveAttribute(
		'href',
		new RegExp('/my-account/register/?$')
	);
	await toRegister.click();
	await page.waitForLoadState('load');

	// The register page opens step 1 of the sign-up card alone, and links back.
	await expect(page.locator('.linker-auth-register')).toBeVisible();
	await expect(page.locator('#billing_company')).toBeVisible();
	await expect(page.locator('#reg_email')).toHaveCount(1);
	await expect(
		page.locator('#password'),
		'the sign-in password field is not on the register page'
	).toHaveCount(0);
	const toSignIn = page.locator('.linker-auth-links a', {
		hasText: 'Already have a partner account?',
	});
	await expect(toSignIn).toHaveAttribute(
		'href',
		new RegExp('/my-account/?$')
	);
	await toSignIn.click();
	await page.waitForLoadState('load');
	await expect(page.locator('#username')).toBeVisible();
});

test('en: an approved partner saves account details and company, and signs out', async ({
	page,
}) => {
	const login = createCustomer(Date.now(), 'en');
	await signIn(page, login, PASSWORD);
	await expect(
		page.locator('a[href*="action=logout"]'),
		'the customer is signed in'
	).not.toHaveCount(0);

	// Account details: the first name round-trips through the form.
	await page.goto(url('/my-account/edit-account/'));
	const stamp = `${Date.now()}`.slice(-6);
	await page.fill('#account_first_name', `Erika${stamp}`);
	await page.fill('#account_last_name', `Mustermann${stamp}`);
	await page.locator('button[name="save_account_details"]').click();
	await page.waitForLoadState('load');
	await expect(
		page.locator('.woocommerce-message').first(),
		'the details save is confirmed'
	).toBeVisible();
	await page.goto(url('/my-account/edit-account/'));
	await expect(page.locator('#account_first_name')).toHaveValue(
		`Erika${stamp}`
	);
	await expect(page.locator('#account_last_name')).toHaveValue(
		`Mustermann${stamp}`
	);
	await shot(page, 'en-account-details-saved');

	// Company — Woo's billing address form, under the endpoint slug the
	// site's own menu uses (`edit-address` is renamed to `company`).
	await page.goto(url('/my-account/company/billing/'));
	const company = page.locator('#billing_company');
	await expect(company, 'the company field is on its page').toBeVisible();
	// The form's own required fields: a fresh account has none of them.
	await page.fill('#billing_first_name', 'Erika');
	await page.fill('#billing_last_name', 'Mustermann');
	await page.selectOption('#billing_country', 'DE');
	await page.fill('#billing_address_1', 'Triftstraße 5');
	await page.fill('#billing_postcode', '80538');
	await page.fill('#billing_city', 'München');
	await company.fill(`E2E ${stamp} GmbH`);
	await page.locator('button[name="save_address"]').click();
	await page.waitForLoadState('load');
	await expect(
		page.locator('.woocommerce-message').first(),
		'the company save is confirmed'
	).toBeVisible();
	await page.goto(url('/my-account/company/billing/'));
	await expect(page.locator('#billing_company')).toHaveValue(
		`E2E ${stamp} GmbH`
	);
	await shot(page, 'en-company-saved');

	// Sign out is one click (ticket #184): the menu's own link carries
	// WordPress's logout nonce, the sign-in form opens with the signed-out
	// notice, and no confirmation page stands in between.
	const logout = await page
		.locator('a[href*="action=logout"]')
		.first()
		.getAttribute('href');
	await page.goto(logout ?? url('/my-account/'));
	await page.waitForLoadState('load');
	await expect(
		page.locator('#username'),
		'the sign-out lands back on the form'
	).toBeVisible();
	await expect(
		page.locator('.woocommerce-info'),
		'the page says the visitor has been signed out'
	).toBeVisible();
	await shot(page, 'en-signed-out');

	// The same one-click sign-out and its notice on the German account: the
	// matrix rows signed-out-notice de:1440/de:390 and the en:390 shape ride
	// the same flow (the notice text is the page's own catalog string).
	const deLogin = createCustomer(Date.now(), 'de');
	for (const width of [1440, 390]) {
		await page.setViewportSize({
			width,
			height: width === 390 ? 844 : 900,
		});
		await page.goto(url('/de/mein-konto/'));
		await page.fill('#username', deLogin);
		await page.fill('#password', PASSWORD);
		await page.locator('button[name="login"]').focus();
		await page.keyboard.press('Enter');
		await page.waitForLoadState('load');
		await page.waitForFunction(
			() =>
				document.querySelectorAll('a[href*="action=logout"]').length >=
				1,
			null,
			{ timeout: 30_000 }
		);
		const deLogout = await page
			.locator('a[href*="action=logout"]')
			.first()
			.getAttribute('href');
		await page.goto(deLogout ?? url('/de/mein-konto/'));
		await page.waitForLoadState('load');
		await expect(page.locator('#username')).toBeVisible();
		await expect(page.locator('.woocommerce-info')).toContainText(
			/Sie wurden abgemeldet/
		);
		await shot(page, `de-${width}-signed-out`);
	}
	// The English phone shape closes the same loop.
	await page.setViewportSize({ width: 390, height: 844 });
	await page.goto(url('/my-account/'));
	await page.fill('#username', login);
	await page.fill('#password', PASSWORD);
	await page.locator('button[name="login"]').focus();
	await page.keyboard.press('Enter');
	await page.waitForLoadState('load');
	await page.waitForFunction(
		() => document.querySelectorAll('a[href*="action=logout"]').length >= 1,
		null,
		{ timeout: 30_000 }
	);
	const mobileLogout = await page
		.locator('a[href*="action=logout"]')
		.first()
		.getAttribute('href');
	await page.goto(mobileLogout ?? url('/my-account/'));
	await page.waitForLoadState('load');
	await expect(page.locator('.woocommerce-info')).toBeVisible();
	await shot(page, 'en-390-signed-out');
});

test('en: a fresh account reads the designed empty states', async ({
	page,
}) => {
	const login = createCustomer(Date.now(), 'en');
	await signIn(page, login, PASSWORD);

	// Overview: the status groups, each with nothing to show yet.
	await expect(
		page.locator('body'),
		'the dashboard speaks to the partner'
	).toContainText(/Overview/);

	await page.goto(url('/my-account/inquiries/'));
	await expect(
		page.locator('body'),
		'inquiries say they are empty'
	).toContainText(/No inquiries yet/i);
	await shot(page, 'en-inquiries-empty');

	await page.goto(url('/my-account/documents/'));
	await expect(
		page.locator('body'),
		'documents explain what will appear'
	).toContainText(/will appear here/);
	await shot(page, 'en-documents-empty');

	await page.goto(url('/my-account/saved-solutions/'));
	await expect(
		page.locator('body'),
		'saved solutions render their own screen'
	).toContainText(
		/Solutions you save in the Solution Configurator appear here/i
	);
	await shot(page, 'en-saved-solutions');
});

/**
 * The register form's own fields, filled the way the form carries them. The
 * form lives on the account's register page (owner ruling 2026-10-16), and its
 * button submits on the keyboard (commerce.spec's pattern); the register hook
 * checks the VAT ID without ever blocking.
 */
async function registerPartner(
	page: Page,
	email: string,
	vat: string
): Promise<void> {
	await page.goto(url(REGISTER));
	// The two-step registration (owner ruling 2026-10-17): company first,
	// sign-in details second. The VAT field lives on step 1.
	await page.fill('#billing_company', 'E2E Partner GmbH');
	await page
		.locator('label.radio[for="linker_customer_role_installer"]')
		.click();
	await page.fill('#billing_vat_id', vat);
	await page.locator('[data-next]').click();
	await expect(page.locator('form[data-linker-register]')).toHaveAttribute(
		'data-active-step',
		'2'
	);
	await page.fill('#billing_first_name', 'Erika');
	await page.fill('#billing_last_name', 'Mustermann');
	await page.fill('#reg_email', email);
	await page.fill('#reg_password', PASSWORD);
	await submitRegistration(page, '/my-account/');
}

/** The registered account's id, read through WP-CLI, never the UI. */
function registeredId(email: string): string {
	const id = wp(['user', 'get', email, '--field=ID']).trim();
	if (!/^\d+$/.test(id)) {
		throw new Error(`registration did not produce an account: ${id}`);
	}
	return id;
}

registrationTest(
	'en: a VAT ID VIES cannot check never blocks registration, and the account is flagged',
	async ({ page }) => {
		const stamp = Date.now();
		const email = `e2e-vat-noneu-${stamp}@example.test`;
		// Not an EU member-state prefix: the verdict is deterministic, no VIES call.
		await registerPartner(page, email, 'US-1234567');

		await shot(page, 'en-register-vat-not-eu');
		const id = registeredId(email);
		expect(
			wp(['user', 'meta', 'get', id, 'linker_vat_status']).trim(),
			'the unchecked number is flagged, not refused'
		).toBe('unverified');
		expect(
			wp(['user', 'meta', 'get', id, 'linker_vat_detail']).trim(),
			'the flag says why'
		).toBe('not an EU VAT ID');
		expect(
			wp(['user', 'meta', 'get', id, 'linker_vat_checked_number']).trim(),
			'the flag belongs to the typed number'
		).toBe('US1234567');
	}
);

registrationTest(
	'en: an EU-format VAT ID is checked at registration and the verdict kept',
	async ({ page }) => {
		const stamp = Date.now();
		const email = `e2e-vat-eu-${stamp}@example.test`;
		await registerPartner(page, email, 'DE123456789');

		await shot(page, 'en-register-vat-eu-checked');
		const id = registeredId(email);
		// The check ran and its verdict is stored with the number it is for. The
		// verdict itself (valid, invalid or unverified) is VIES's answer and
		// depends on the instance's reachability — the behavior pinned here is
		// that registration went through and the account carries a verdict.
		expect(
			wp(['user', 'meta', 'get', id, 'linker_vat_checked_number']).trim(),
			'the stored number is the typed one'
		).toBe('DE123456789');
		expect(
			wp(['user', 'meta', 'get', id, 'linker_vat_status']).trim(),
			'a verdict exists'
		).toMatch(/^(valid|invalid|unverified)$/);
	}
);

test('en: a restricted account signs in, keeps the workplace and reads its gate on the inquiry page', async ({
	page,
}) => {
	const login = createCustomer(Date.now(), 'en');
	wp([
		'user',
		'meta',
		'update',
		login,
		'linker_approval_status',
		'restricted',
	]);
	wp([
		'user',
		'meta',
		'update',
		login,
		'linker_approval_reason',
		'E2E: documents under review',
	]);

	await signIn(page, login, PASSWORD);
	await expect(
		page.locator('a[href*="action=logout"]'),
		'a restricted account still signs in'
	).not.toHaveCount(0);
	await expect(
		page.locator('body'),
		'the workplace stays open'
	).toContainText(/Overview/);
	const accountNotice = page.locator(
		'section[aria-label="Access currently limited"]'
	);
	await expect(
		accountNotice.locator('a[href="mailto:sales@de-linker.com"]'),
		'the account status card links the team mailbox'
	).toBeVisible();
	const accountNoticeBg = await accountNotice
		.locator('.notice-info')
		.evaluate((node) => getComputedStyle(node).backgroundColor);
	expect(
		accountNoticeBg,
		'the account status reason notice is tinted, not bare text'
	).not.toBe('rgba(0, 0, 0, 0)');

	await page.goto(url('/proforma-request/'));
	await page.waitForLoadState('load');
	const gate = page.locator('section[aria-label="Access currently limited"]');
	await expect(
		gate,
		'the inquiry page reads the restriction gate'
	).toBeVisible();
	await expect(gate, 'the gate names the limit').toContainText(
		/Access currently limited/
	);
	await expect(gate, 'the gate carries the reason').toContainText(
		/E2E: documents under review/
	);
	await expect(
		page.locator('form.linker-inquiry-form'),
		'a restricted account can still submit an inquiry'
	).toBeVisible();
	// The restriction card itself has a solid surface and embeds the reason row.
	const notice = gate.locator('.notice-info');
	await expect(notice, "the reason is the card's info notice").toBeVisible();
	await expect(notice, 'the notice names the reason').toContainText(
		/Our reason:/
	);
	const gateBackground = await gate.evaluate(
		(node) => getComputedStyle(node).backgroundColor
	);
	expect(gateBackground, 'the restriction card has a solid surface').not.toBe(
		'rgba(0, 0, 0, 0)'
	);
	await shot(page, 'en-restricted-inquiry-gate');
});

test('de: the restricted gate speaks German and links its own address', async ({
	page,
}) => {
	const login = createCustomer(Date.now(), 'de');
	wp([
		'user',
		'meta',
		'update',
		login,
		'linker_approval_status',
		'restricted',
	]);
	wp([
		'user',
		'meta',
		'update',
		login,
		'linker_approval_reason',
		'E2E: Unterlagen in Prüfung',
	]);

	await signIn(page, login, PASSWORD);
	await page.goto(url('/de/mein-konto/'));
	await page.waitForLoadState('load');
	const accountNotice = page.locator(
		'section[aria-label="Zugriff derzeit eingeschränkt"]'
	);
	await expect(
		accountNotice.locator('a[href="mailto:sales@de-linker.com"]'),
		'the German account status sentence links the team mailbox'
	).toBeVisible();
	await expect(accountNotice, 'the sentence reads as reviewed').toContainText(
		/Ihre Fragen an sales@de-linker\.com schreiben/
	);

	await page.goto(url('/de/proforma-anfrage/'));
	await page.waitForLoadState('load');

	const gate = page.locator(
		'section[aria-label="Zugriff derzeit eingeschränkt"]'
	);
	await expect(gate, 'the German inquiry page reads the gate').toBeVisible();
	await expect(gate, 'the gate names the limit in German').toContainText(
		/Zugriff derzeit eingeschränkt/
	);
	await expect(gate, 'the gate carries the team reason').toContainText(
		/E2E: Unterlagen in Prüfung/
	);
	await expect(
		page.locator('form.linker-inquiry-form'),
		'the German inquiry form remains available to restricted partners'
	).toBeVisible();
	await shot(page, 'de-restricted-inquiry-gate');
});

for (const { locale, account } of LOCALES) {
	for (const width of [1440, 390]) {
		test(`${locale}-${width}: a rejected account cannot sign in and reads the refusal`, async ({
			page,
		}) => {
			await page.setViewportSize({
				width,
				height: width === 390 ? 844 : 900,
			});
			const login = createCustomer(Date.now(), locale);
			wp([
				'user',
				'meta',
				'update',
				login,
				'linker_approval_status',
				'rejected',
			]);
			wp([
				'user',
				'meta',
				'update',
				login,
				'linker_approval_reason',
				'E2E: not a business customer',
			]);

			await page.goto(url(account));
			await page.fill('#username', login);
			await page.fill('#password', PASSWORD);
			await page.locator('button[name="login"]').focus();
			await page.keyboard.press('Enter');
			await page.waitForLoadState('load');

			const error = page.locator('.woocommerce-error');
			await expect(
				error.first(),
				'the rejection is the sign-in refusal'
			).toBeVisible();
			await expect(
				error.first(),
				'the refusal names the way back'
			).toContainText(
				/nicht zur Anmeldung freigegeben|not approved for sign-in/
			);
			await expect(
				page.locator('#username'),
				'the rejected account stays on the form'
			).toBeVisible();
			await expect(
				page.locator('a[href*="action=logout"]'),
				'no session was opened'
			).toHaveCount(0);
			await shot(page, `${locale}-rejected-sign-in`);
		});
	}
}
