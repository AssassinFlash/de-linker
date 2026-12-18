/** Guest sign-in surfaces also offer the native registration endpoint (#223). */
import { randomUUID } from 'node:crypto';
import { expect, test, type Locator, type Page } from '@playwright/test';
import { instance, loginLink, REPO_ROOT, wp } from '../lib/instance';
import { join } from 'node:path';
import { register, signIn } from '../lib/issued-quotation';
import { seedConsentCookies } from '../lib/consent';

/** Dismiss the cookie banner when it covers the page. */
async function rejectCookies(page: Page): Promise<void> {
	const reject = page.getByRole('button', {
		name: /^(Reject all|Alle ablehnen)$/,
	});
	if (await reject.isVisible()) await reject.click();
}

test.describe.configure({ timeout: 90_000 });

const historyRoute = '/wp-json/linker-ai/v1/genie/conversations';
const capRoute = '/wp-json/linker/v1/genie/session-cap';

async function openSession(page: Page, action: () => Promise<unknown>) {
	const [response] = await Promise.all([
		page.waitForResponse(
			(r) =>
				new URL(r.url()).pathname === capRoute &&
				r.request().method() === 'POST'
		),
		action(),
	]);
	expect(response.status()).toBe(200);
	expect(response.headers()['cache-control']).toContain('no-store');
	const session = (await response.json()) as {
		conversation_id: number;
		stream_url: string;
	};
	expect(session.conversation_id).toBeGreaterThan(0);
	expect(session.stream_url).toBe(
		instance().url + '/wp-json/linker/v1/genie/chat'
	);
	return session.conversation_id;
}

async function revealHistory(page: Page, width: number) {
	const host = page.locator(
		'[data-linker-app="genie"][data-surface="workspace"]'
	);
	const history = host.locator('.g-rail');
	await expect(host.locator('.g-new-btn')).toHaveCount(1);
	if (width === 390 && !(await history.isVisible()))
		await host.locator('.g-head .g-ws-rail-btn').click();
	await expect(history).toBeVisible();
	return history;
}

// The CookieYes banner covers the page until answered; these tests pre-seed
// the consent cookies it reads, so every goto starts from an answered page.
test.beforeEach(async ({ context }) => {
	await seedConsentCookies(context);
});

for (const locale of ['en', 'de'] as const) {
	const home = locale === 'de' ? '/de/' : '/';
	const account = locale === 'de' ? '/de/mein-konto/' : '/my-account/';
	const comparison =
		locale === 'de' ? '/de/produkte-vergleichen/' : '/compare-products/';

	/** The visible product and both account entries must agree after a model switch. */
	async function cardDestination(card: Locator) {
		const product = await card
			.locator('[data-card-view]')
			.evaluate((a: HTMLAnchorElement) => a.href);
		const detail = locale === 'de' ? '/de/produkt/' : '/product/';
		expect(product.startsWith(instance().url + detail)).toBe(true);
		const signIn = new URL(
			await card
				.locator('[data-card-gate]')
				.evaluate((a: HTMLAnchorElement) => a.href)
		);
		expect(signIn.pathname).toBe(account);
		expect(signIn.searchParams.get('redirect_to')).toBe(product);
		return product;
	}

	async function checkRegistrationReturn(page: Page, destination: string) {
		const registration =
			account + (locale === 'de' ? 'registrieren/' : 'register/');
		const registerUrl = new URL(page.url());
		expect(registerUrl.pathname).toBe(registration);
		expect(registerUrl.searchParams.get('redirect_to')).toBe(destination);
		await page
			.locator(
				'form[data-linker-register] a[href*="' + account + '"]:visible'
			)
			.first()
			.click();
		const loginUrl = new URL(page.url());
		expect(loginUrl.pathname).toBe(account);
		expect(loginUrl.searchParams.get('redirect_to')).toBe(destination);
	}

	for (const width of [1440, 390]) {
		for (const surface of ['dock', 'workspace'] as const) {
			test(`${locale}-${width}: Genie ${surface} has native guest entries`, async ({
				page,
			}) => {
				await page.setViewportSize({
					width,
					height: width === 390 ? 844 : 900,
				});
				const site = instance().url;
				const workspace = site + home + 'genie/';
				let id = 0;
				try {
					if (surface === 'dock') {
						await page.goto(
							site +
								(width === 390
									? locale === 'de'
										? '/de/produkte/'
										: '/products/'
									: home)
						);
						await rejectCookies(page);
						const launcher = page.locator(
							'.linker-genie > .linker-genie-open'
						);
						await expect(launcher).toHaveAttribute(
							'href',
							workspace
						);
						if (width === 1440)
							await page
								.locator('#tv-footer-v2')
								.scrollIntoViewIfNeeded();
						const opener =
							width === 390
								? page.locator(
										'.product-mobile-actions .linker-genie-chip'
									)
								: launcher;
						await expect(opener).toBeVisible();
						id = await openSession(page, () => opener.click());
					} else {
						id = await openSession(page, () =>
							page.goto(workspace)
						);
						await expect(
							page.locator('.linker-genie > .linker-genie-open')
						).toHaveCount(0);
					}
					const host = page.locator(
						`[data-linker-app="genie"][data-surface="${surface}"]`
					);
					await expect(host).toHaveCount(1);
					const shell = host.locator('.g-shell--' + surface);
					await expect(shell).toBeVisible();
					expect(
						await host.evaluate(
							(element) => element.shadowRoot?.mode
						)
					).toBe('open');
					// The transcript uses the shell's warm background. The composer sits on a white footer.
					await expect(shell).toHaveCSS(
						'background-color',
						'rgb(246, 245, 240)'
					);
					await expect(shell.locator('.g-stream')).toHaveCSS(
						'background-color',
						'rgba(0, 0, 0, 0)'
					);
					await expect(shell.locator('.g-foot')).toHaveCSS(
						'background-color',
						'rgb(255, 255, 255)'
					);
					const composer = shell.locator('.g-comp-in');
					await composer.click();
					await expect(composer).toBeFocused();
					await expect(shell.locator('.g-legal')).toContainText(
						locale === 'de' ? /KI/ : /AI/
					);
					if (surface === 'dock') {
						const main = await shell.boundingBox();
						const foot = await shell
							.locator('.g-foot')
							.boundingBox();
						const gap =
							main!.y + main!.height - (foot!.y + foot!.height);
						expect(gap).toBeGreaterThanOrEqual(-1);
						expect(gap).toBeLessThanOrEqual(16);
						await expect(
							shell.locator('.g-head a')
						).toHaveAttribute('href', workspace);
					}
					const help = shell.locator('details.g-help');
					const summary = help.locator('summary');
					await expect(summary).toHaveText(
						locale === 'de'
							? 'Hilfe & Datenschutz'
							: 'Help & privacy'
					);
					await expect(help.locator('a').first()).toBeHidden();
					await summary.click();
					const signIn = help.getByRole('link', {
						name: locale === 'de' ? 'Anmelden' : 'Sign in',
						exact: true,
					});
					const create = help.getByRole('link', {
						name: locale === 'de' ? 'Registrieren' : 'Register',
						exact: true,
					});
					const register =
						site +
						account +
						(locale === 'de' ? 'registrieren/' : 'register/');
					const resume =
						surface === 'workspace'
							? '?redirect_to=' + encodeURIComponent(workspace)
							: '';
					await expect(signIn).toHaveAttribute(
						'href',
						site + account + resume
					);
					await expect(create).toHaveAttribute(
						'href',
						register + resume
					);
					for (const link of [signIn, create]) {
						await expect(link).toBeVisible();
						await expect(link).toHaveCSS('color', 'rgb(7, 92, 71)');
						expect(
							(await link.boundingBox())!.height
						).toBeGreaterThanOrEqual(44);
					}
					const urls = await help
						.locator('a')
						.evaluateAll((links) =>
							links.map(
								(a) =>
									new URL(
										a.getAttribute('href')!,
										document.baseURI
									).href
							)
						);
					expect(urls).toEqual(
						expect.arrayContaining([
							site +
								(locale === 'de'
									? '/de/datenschutz/'
									: '/privacy-policy/'),
							site +
								(locale === 'de'
									? '/de/faq-dokumente/'
									: '/faq-download/'),
							site +
								(locale === 'de'
									? '/de/kontakt/'
									: '/contact/'),
							'mailto:sales@de-linker.com',
							'tel:+491744276991',
							expect.stringMatching(/^https:\/\/wa\.me\//),
						])
					);
					for (const link of await help.locator('a').all())
						await expect(link).toBeVisible();
					await help.locator('a').last().focus();
					await page.keyboard.press('Escape');
					await expect(help).not.toHaveAttribute('open');
					await expect(summary).toBeFocused();
					await expect(shell).toBeVisible();
					await summary.click();
					await create.click();
					await expect(page).toHaveURL(register + resume);
					await expect(page.locator('form.register')).toBeVisible();
					if (surface === 'workspace')
						await checkRegistrationReturn(page, workspace);
				} finally {
					if (id)
						expect(
							(
								await page.request.delete(
									site + historyRoute + '/' + id
								)
							).status()
						).toBe(200);
				}
			});
		}
		test(`${locale}-${width}: Genie guest history is private across browsers and shared by both surfaces`, async ({
			page,
			request,
			context,
		}) => {
			await page.setViewportSize({
				width,
				height: width === 390 ? 844 : 900,
			});
			const site = instance().url;
			const created = new Set<number>();
			try {
				await page.goto(site + home);
				await rejectCookies(page);
				expect(
					(await context.cookies()).some(
						(c) => c.name === 'linker_conversation'
					)
				).toBe(false);
				await page.locator('#tv-footer-v2').scrollIntoViewIfNeeded();
				await expect(
					page.locator('.linker-genie > .linker-genie-open')
				).toBeVisible();
				const id = await openSession(page, () =>
					page.locator('.linker-genie > .linker-genie-open').click()
				);
				created.add(id);
				const cookie = (await context.cookies()).find(
					(c) => c.name === 'linker_conversation'
				);
				expect(cookie?.httpOnly).toBe(true);
				expect(cookie?.sameSite).toBe('Lax');
				const expanded = await openSession(page, () =>
					page.locator('.g-dialog .g-head a').click()
				);
				expect(expanded).toBe(id);
				await expect(page).toHaveURL(site + home + 'genie/');
				const history = await revealHistory(page, width);
				await expect(history.locator('.g-titem--active')).toHaveCount(
					1
				);
				await expect(history.locator('.g-titem')).toHaveCount(1);
				const other = await request.get(site + historyRoute);
				expect(other.status()).toBe(200);
				expect((await other.json()).conversations).toEqual([]);
				const refused = await request.post(site + capRoute, {
					headers: { Origin: site },
					data: { conversation_id: id, locale },
				});
				expect(refused.status()).toBe(404);
				const second = await openSession(page, () =>
					history.locator('.g-new-btn').click()
				);
				created.add(second);
				expect(second).not.toBe(id);
				await revealHistory(page, width);
				await expect(history.locator('.g-titem')).toHaveCount(2);
				const selected = await openSession(page, () =>
					history
						.locator(
							'.g-titem:not(.g-titem--active) .g-titem-title'
						)
						.click()
				);
				expect(selected).toBe(id);
				await revealHistory(page, width);
				const active = history.locator('.g-titem--active');
				await active.locator('.g-tdel').click();
				await expect(active.locator('.g-tdel')).toHaveCount(2);
				await active.locator('.g-tdel').last().click();
				await expect(history.locator('.g-titem')).toHaveCount(2);
				await active.locator('.g-tdel').click();
				const [removed, resumed] = await Promise.all([
					page.waitForResponse(
						(r) =>
							r.request().method() === 'DELETE' &&
							r.url() === site + historyRoute + '/' + id
					),
					openSession(page, () =>
						active.locator('.g-tdel').first().click()
					),
				]);
				expect(removed.status()).toBe(200);
				created.add(resumed);
				expect(resumed).toBe(second);
				await revealHistory(page, width);
				await expect(history.locator('.g-titem')).toHaveCount(1);
				await expect(history.locator('.g-titem--active')).toHaveCount(
					1
				);
				created.delete(id);
				const deleted = (await removed.json()) as {
					conversations: { id: number }[];
				};
				expect(deleted.conversations.map((c) => c.id)).toEqual([
					second,
				]);
				expect(
					await page.evaluate(() =>
						[
							...Object.keys(localStorage),
							...Object.keys(sessionStorage),
						].filter((key) => /genie/i.test(key))
					)
				).toEqual([]);
			} finally {
				for (const id of created)
					await page.request.delete(site + historyRoute + '/' + id);
			}
		});
		test(`${locale}-${width}: filled draft pairs every guest price prompt`, async ({
			page,
			context,
		}) => {
			await page.setViewportSize({ width, height: 900 });
			await context.request.get(
				instance().url +
					(locale === 'de' ? '/de/' : '/') +
					'?add-to-cart=4107'
			);
			await page.goto(
				instance().url +
					(locale === 'de' ? '/de/loesungsentwurf/' : '/cart/')
			);
			await rejectCookies(page);
			const gates = page.locator(
				'.woocommerce-cart-form .linker-price-entries'
			);
			await expect(gates).toHaveCount(2);
			const draft = new URL(page.url());
			for (const gate of await gates.all()) {
				for (const [selector, endpoint] of [
					['.linker-price-login', account],
					[
						'.linker-create-account',
						account +
							(locale === 'de' ? 'registrieren/' : 'register/'),
					],
				] as const) {
					const link = new URL(
						await gate
							.locator(selector)
							.evaluate((el: HTMLAnchorElement) => el.href)
					);
					expect(link.origin + link.pathname).toBe(
						instance().url + endpoint
					);
					expect(link.searchParams.get('redirect_to')).toBe(
						draft.href
					);
				}
			}
			await expect(
				page.locator('.linker-login-box .linker-create-account')
			).toBeVisible();
			await page.screenshot({
				path: test
					.info()
					.outputPath(`filled-draft-${locale}-${width}.png`),
				fullPage: true,
			});
			// The separate login box still opens the general account flow.
			await page
				.locator('.linker-login-box .linker-create-account')
				.click();
			await expect(page).toHaveURL(
				instance().url +
					account +
					(locale === 'de' ? 'registrieren/' : 'register/')
			);
			// This disposable browser owns its anonymous Woo session; no user cart is changed.
		});
		test(`${locale}-${width}: registration survives a family model switch`, async ({
			page,
		}) => {
			await page.setViewportSize({ width, height: 900 });
			await page.goto(
				instance().url +
					(locale === 'de'
						? '/de/produkte/?brand=saj'
						: '/products/?brand=saj')
			);
			const card = page
				.locator('[data-linker-family-card]')
				.filter({ has: page.locator('[data-linker-select-product]') })
				.first();
			const initialId = await card.getAttribute('data-product-id');
			const initial = await cardDestination(card);
			const choice = card
				.locator(
					'[data-linker-select-product]:not([aria-current="true"])'
				)
				.last();
			const selectedId = await choice.getAttribute(
				'data-linker-select-product'
			);
			expect(selectedId).not.toBe(initialId);
			if (!(await choice.isVisible())) {
				await card.locator('.sf-card-pills-more > summary').click();
			}
			await choice.click();
			await expect(card).toHaveAttribute('data-product-id', selectedId!);
			const selected = await cardDestination(card);
			expect(selected).not.toBe(initial);
			await card
				.locator('.sf-card-actions .linker-create-account')
				.click();
			await checkRegistrationReturn(page, selected);
		});

		for (const [surface, route, selector] of [
			[
				'shop',
				locale === 'de' ? '/de/produkte/' : '/products/',
				'.sf-card-actions',
			],
			[
				'category',
				locale === 'de'
					? '/de/produkt-kategorie/wechselrichter/'
					: '/product-category/inverters/',
				'.sf-card-actions',
			],
			[
				'product',
				locale === 'de'
					? '/de/produkt/saj-h2-10k-t3/'
					: '/product/saj-h2-10k-t3/',
				'.pdp-price',
			],
			['compare', comparison + '?ids=4107,4108', '#linker-compare'],
		]) {
			test(`${locale}-${width}: ${surface} price prompt offers registration`, async ({
				page,
			}) => {
				await page.setViewportSize({ width, height: 900 });
				await page.goto(instance().url + route);

				const mobileProduct = surface === 'product' && width === 390;
				if (mobileProduct) {
					const signIn = page.locator(
						'.pdp-purchase .pdp-price-login'
					);
					await signIn.click();
					const target = new URL(page.url());
					expect(target.pathname).toBe(account);
					expect(target.searchParams.get('redirect_to')).toBe(
						instance().url + route
					);
				}
				const create = mobileProduct
					? page.locator('.linker-auth-create a')
					: page
							.locator(
								`${selector} .linker-create-account:visible`
							)
							.first();
				await expect(create).toBeVisible();
				let destination = instance().url + route;
				if (surface === 'shop' || surface === 'category') {
					const card = page
						.locator('[data-linker-family-card]')
						.filter({ has: create })
						.first();
					destination = await cardDestination(card);
					// The card stacks its action rows; every visible row keeps
					// the 44px control footprint (the whole stack is taller).
					const rows = await card
						.locator('.sf-card-actions')
						.evaluate((e) =>
							Array.from(e.children)
								.filter(
									(c) => c.getBoundingClientRect().height > 0
								)
								.map((c) => c.getBoundingClientRect().height)
						);
					expect(rows.length).toBeGreaterThan(0);
					for (const row of rows) {
						expect(row).toBe(44);
					}
				}
				if (surface === 'compare') {
					const signIn = page
						.locator('.linker-comparison-signin')
						.first();
					const href = new URL(
						(await signIn.getAttribute('href')) as string,
						instance().url
					);
					expect(href.pathname).toBe(account);
					expect(href.searchParams.get('redirect_to')).toBe(
						instance().url + route
					);
					const row = await signIn.boundingBox();
					const next = await create.boundingBox();
					expect(row!.height).toBeGreaterThanOrEqual(44);
					expect(next!.height).toBeGreaterThanOrEqual(44);
					expect(
						next!.y - row!.y - row!.height
					).toBeGreaterThanOrEqual(6);
					await expect(
						page.locator('.linker-comparison-signin').first()
					).toHaveText(locale === 'de' ? 'Anmelden' : 'Sign in');
					expect(
						await page.evaluate(
							() => document.documentElement.scrollWidth
						)
					).toBe(width);
				}
				await create.click();
				await checkRegistrationReturn(page, destination);
				if (mobileProduct) {
					await expect(
						page.locator('a.linker-form-assistant')
					).toBeVisible();
					await expect(
						page.locator('.linker-genie-open')
					).toBeHidden();
				}
			});
		}
		if (width === 390) {
			test(`${locale}-${width}: four comparison models stay readable inside the scroll region`, async ({
				page,
			}) => {
				await page.setViewportSize({ width, height: 900 });
				const shared =
					instance().url + comparison + '?ids=4107,4108,4109,4106';
				await page.goto(shared);
				const actions = page.locator('.linker-compare-actions');
				await expect(
					actions.locator('[data-linker-genie-open]')
				).toBeVisible();
				await expect(page.locator('.linker-genie-open')).toBeHidden();
				const buttons = await actions
					.locator('a')
					.evaluateAll((links) =>
						links.map((link) =>
							link.getBoundingClientRect().toJSON()
						)
					);
				expect(buttons).toHaveLength(3);
				for (const [index, button] of buttons.entries()) {
					expect(button.height).toBeGreaterThanOrEqual(44);
					if (index > 0) {
						const previous = buttons[index - 1];
						expect(
							Math.max(
								button.x - previous.right,
								button.y - previous.bottom
							)
						).toBeGreaterThanOrEqual(8);
					}
				}
				await expect(
					page.locator('.linker-compare-column')
				).toHaveCount(4);
				for (const column of await page
					.locator('.linker-compare-column')
					.all()) {
					expect(
						await column.evaluate(
							(e) => e.getBoundingClientRect().width
						)
					).toBeGreaterThan(80);
				}
				expect(
					await page.evaluate(
						() => document.documentElement.scrollWidth
					)
				).toBe(width);
				await page
					.locator('#linker-compare .linker-create-account')
					.last()
					.click();
				const signUp = new URL(page.url());
				expect(signUp.pathname).toBe(
					account + (locale === 'de' ? 'registrieren/' : 'register/')
				);
				expect(signUp.searchParams.get('redirect_to')).toBe(shared);
			});
		}

		for (const [surface, route, selector] of [
			[
				'draft',
				locale === 'de' ? '/de/warenkorb/' : '/cart/',
				'.sf-cart-empty',
			],
			['lost', account + 'lost-password/', '.linker-auth-links'],
			[
				'lost-confirmation',
				account + 'lost-password/?reset-link-sent=true',
				'.linker-auth-links',
			],
			['document', home + '?linker-document=report&id=1', '#error-page'],
		]) {
			test(`${locale}-${width}: ${surface} has independent registration`, async ({
				page,
			}) => {
				await page.setViewportSize({ width, height: 900 });
				const response = await page.goto(instance().url + route);
				if (surface === 'document')
					expect(response?.status()).toBe(403);
				if (surface === 'draft' && locale === 'de' && width === 390) {
					const actions = page.locator('.sf-cart-empty__actions > a');
					await expect(actions).toHaveText([
						'Anfrage senden',
						/Per WhatsApp anfragen/,
						'Zu den Produkten',
						'Anmelden',
						'Konto erstellen',
					]);
					await expect(actions.nth(1)).toHaveAttribute(
						'href',
						/^https:\/\/wa\.me\//
					);
					await page.evaluate(() => document.fonts.ready);
					const rows = await actions.evaluateAll((links) =>
						links.map((link) => {
							const { y, height } = link.getBoundingClientRect();
							return { y, height };
						})
					);
					for (const action of rows)
						expect(action.height).toBeGreaterThanOrEqual(44);
					expect(rows[3]!.y).toBe(rows[2]!.y);
					for (const [above, below] of [
						[rows[0]!, rows[1]!],
						[rows[1]!, rows[2]!],
						[rows[2]!, rows[4]!],
					] as const) {
						expect(below.y - above.y - above.height).toBe(14);
					}
				}
				const create = page
					.locator(selector!)
					.locator('.linker-create-account');
				await expect(create).toBeVisible();
				await create.click();
				await expect(page).toHaveURL(
					instance().url +
						account +
						(locale === 'de' ? 'registrieren/' : 'register/')
				);
			});
		}
		test(`${locale}-${width}: open inquiry keeps both optional account entries`, async ({
			page,
		}) => {
			await page.setViewportSize({ width, height: 900 });
			await page.goto(
				instance().url +
					(locale === 'de'
						? '/de/proforma-anfrage/'
						: '/proforma-request/')
			);
			const resume = '?redirect_to=' + encodeURIComponent(page.url());
			await expect(page.locator('#inquiry-email')).toBeVisible();
			await page.locator('.linker-inquiry-guest summary').click();
			await expect(
				page.locator('.linker-inquiry-guest a').first()
			).toHaveAttribute('href', instance().url + account + resume);
			const create = page.locator(
				'.linker-inquiry-guest .linker-create-account'
			);
			await expect(create).toBeVisible();
			if (width === 390) {
				const link = await create.boundingBox();
				const draft = await page
					.locator('.linker-inquiry-draft')
					.boundingBox();
				// Keep a readable separation from the following draft card.
				expect(
					draft!.y - link!.y - link!.height
				).toBeGreaterThanOrEqual(24);
			}
			await create.click();
			await expect(page).toHaveURL(
				instance().url +
					account +
					(locale === 'de' ? 'registrieren/' : 'register/') +
					resume
			);
		});
		test(`${locale}-${width}: footer offers a direct registration entry`, async ({
			page,
		}) => {
			await page.setViewportSize({ width, height: 900 });
			await page.goto(instance().url + home);
			await rejectCookies(page);
			await page.locator('#footer-tab-account').click();
			const panel = page.locator('#footer-panel-account');
			await expect(panel.locator('.linker-create-account')).toBeVisible();
			await expect(panel.locator('.footer-panel-count')).toHaveText('04');
			expect(
				await panel
					.locator('.footer-account-tile')
					.evaluate((e) => e.getBoundingClientRect().height)
			).toBe(
				await panel
					.locator('.footer-route-list>li:last-child>a')
					.evaluate((e) => e.getBoundingClientRect().height)
			);
			await panel.locator('.linker-create-account').click();
			await expect(page).toHaveURL(
				instance().url +
					account +
					(locale === 'de' ? 'registrieren/' : 'register/')
			);
		});
		test(`${locale}-${width}: header registration opens its own language's form`, async ({
			page,
		}) => {
			await page.setViewportSize({ width, height: 900 });
			await page.goto(instance().url + home);
			if (width === 1440) await page.locator('.tv-b2b-acct-btn').click();
			else await page.locator('#tv-mobile-toggle').click();
			const scope = page.locator(
				width === 1440 ? '.tv-b2b-acct-menu' : '#tv-mobile-panel'
			);
			const create = scope.locator('.linker-create-account');
			await expect(create).toBeVisible();
			await expect(create).toHaveAttribute(
				'href',
				instance().url +
					account +
					(locale === 'de' ? 'registrieren/' : 'register/')
			);
			await create.click();
			await expect(page).toHaveURL(
				instance().url +
					account +
					(locale === 'de' ? 'registrieren/' : 'register/')
			);
			await expect(page.locator('form.register')).toBeVisible();
		});
	}
}

for (const flow of ['login', 'register'] as const) {
	test(`${flow} resumes only the unsent inquiry message on first arrival`, async ({
		page,
	}) => {
		const email = 'e2e-resume-' + randomUUID() + '@example.test';
		const password = 'Local!' + randomUUID();
		const fixture = join(
			REPO_ROOT,
			'tests/e2e/fixtures/pending-account.php'
		);
		const url =
			instance().url +
			(flow === 'login' ? '/de/proforma-anfrage/' : '/proforma-request/');
		const message = 'Please check this system. ' + randomUUID();
		wp(['eval-file', fixture, 'setup', email]);
		try {
			if (flow === 'login') {
				expect(
					Number(
						wp([
							'eval',
							`$id=wp_insert_user(['user_login'=>'${email}','user_email'=>'${email}','user_pass'=>'${password}','role'=>'customer']);if(is_wp_error($id))throw new RuntimeException('fixture customer');echo $id;`,
						])
					)
				).toBeGreaterThan(0);
			}
			await page.setViewportSize({
				width: flow === 'login' ? 390 : 1440,
				height: 900,
			});
			await page.goto(url);
			await rejectCookies(page);
			await page.locator('#inquiry-email').fill('visitor@example.test');
			const note = page.locator('#inquiry-message');
			await note.fill(message);
			const guest = page.locator('.linker-inquiry-guest');
			await guest.locator('summary').click();
			await guest
				.locator(
					flow === 'login'
						? 'a:first-of-type'
						: '.linker-create-account'
				)
				.first()
				.click();
			expect(new URL(page.url()).searchParams.get('redirect_to')).toBe(
				url
			);
			expect(page.url()).not.toContain('visitor');
			await expect(
				page.locator('input[name=linker_inquiry_resume]')
			).toHaveCount(1);
			if (flow === 'login') await signIn(page, email, password);
			else await register(page, email, password);
			await expect(page).toHaveURL(url);
			await expect(note).toHaveValue(message);
			await expect(page.locator('#inquiry-email')).toHaveValue(email);
			await page.reload();
			await expect(note).toHaveValue('');
			expect(
				JSON.parse(wp(['eval-file', fixture, 'read'])).orders
			).toHaveLength(0);
		} finally {
			wp(['eval-file', fixture, 'cleanup']);
		}
	});
}

test('a separate newly created account cannot read another account document or Genie inquiry', async ({
	page,
}) => {
	const tag = 'g223_' + randomUUID().replaceAll('-', '').slice(0, 12);
	const password = 'Local!' + randomUUID();
	const fixture = JSON.parse(
		wp([
			'eval',
			`add_filter( 'pre_wp_mail', '__return_true', 1 );
			$a = wp_insert_user( [ 'user_login' => '${tag}_owner', 'user_email' => '${tag}-owner@example.test', 'role' => 'customer', 'user_pass' => '${password}' ] );
			$b = wp_insert_user( [ 'user_login' => '${tag}_other', 'user_email' => '${tag}-other@example.test', 'role' => 'customer', 'user_pass' => wp_generate_password() ] );
			if ( is_wp_error( $a ) || is_wp_error( $b ) ) { throw new Exception( 'fixture account unavailable' ); }
			$o = wc_create_order( [ 'customer_id' => $a ] );
			update_user_meta( $b, 'linker_approval_status', 'approved' );
			echo json_encode( [ 'owner' => $a, 'other' => $b, 'order' => $o->get_id() ] );`,
		])
	) as { owner: number; other: number; order: number };
	const site = instance().url;
	try {
		const route = `${instance().url}/?linker-document=report&id=${fixture.order}`;
		expect((await page.goto(route))?.status()).toBe(403);
		await expect(page.locator('.linker-create-account')).toBeVisible();
		const guest = await openSession(page, () =>
			page.goto(site + '/genie/')
		);
		const inquiryIds = async (current: number, expectOwner: boolean) => {
			if (expectOwner) expect(current).toBe(guest);
			else expect(current).not.toBe(guest);
			const help = page.locator('.g-help');
			await expect(help).toBeVisible();
			await help.locator('summary').click();
			await expect(
				help.getByRole('link', { name: /^(Sign in|Register)$/ })
			).toHaveCount(0);
			await expect(
				help.locator('a[href="/privacy-policy/"]')
			).toBeVisible();
			const nonce = await page
				.locator('[data-linker-app="genie"]')
				.getAttribute('data-rest-nonce');
			expect(Boolean(nonce)).toBe(true);
			const headers = { 'X-WP-Nonce': nonce! };
			const history = await page.request.get(site + historyRoute, {
				headers,
			});
			expect(history.status()).toBe(200);
			const own = (await history.json()) as {
				conversations: { id: number }[];
			};
			expect(own.conversations.some((row) => row.id === guest)).toBe(
				expectOwner
			);
			if (!expectOwner) {
				const denied = await page.request.post(site + capRoute, {
					headers: { ...headers, Origin: site },
					data: { conversation_id: guest, locale: 'en' },
				});
				expect(denied.status()).toBe(404);
			}
			const response = await page.request.get(
				instance().url +
					'/wp-json/wp-abilities/v1/abilities/linker/inquiry-status/run',
				{ headers }
			);
			expect(response.status()).toBe(200);
			const body = (await response.json()) as {
				inquiries: { id: number }[];
			};
			return body.inquiries.map((inquiry) => inquiry.id);
		};
		await rejectCookies(page);
		await page.locator('.g-help summary').click();
		await page
			.locator('.g-help')
			.getByRole('link', { name: 'Sign in', exact: true })
			.click();
		await page.locator('#username').fill(tag + '-owner@example.test');
		await page.locator('#password').fill(password);
		const ownerSession = await openSession(page, () =>
			page.locator('button[name=login]').click()
		);
		await expect(page).toHaveURL(site + '/genie/');
		expect(await inquiryIds(ownerSession, true)).toContain(fixture.order);
		await page.goto(loginLink(undefined, tag + '_other'));
		const otherSession = await openSession(page, () =>
			page.goto(site + '/genie/')
		);
		expect(await inquiryIds(otherSession, false)).not.toContain(
			fixture.order
		);
		expect((await page.goto(route))?.status()).toBe(403);
		await expect(page.locator('.linker-create-account')).toHaveCount(0);
	} finally {
		wp([
			'eval',
			`$o = wc_get_order( ${fixture.order} ); if ( $o ) { $o->delete( true ); }
			require_once ABSPATH . 'wp-admin/includes/user.php';
			foreach ( [ ${fixture.owner}, ${fixture.other} ] as $customer ) {
				$owned = get_posts( [ 'post_type' => 'linker_conversation', 'post_status' => 'private', 'author' => $customer, 'fields' => 'ids', 'posts_per_page' => -1 ] );
				foreach ( $owned as $id ) wp_delete_post( $id, true );
				wp_delete_user( $customer );
			}`,
		]);
	}
});
