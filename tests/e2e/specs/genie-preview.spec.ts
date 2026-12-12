/**
 * Genie's preview card in a real browser (ticket #249; docs/specs/13-genie.md,
 * 目标 4 and "主动预览卡"; acceptance A3 of
 * docs/research/2026-10-17-ai-assistants/INTL.md §8). One test per rule, at
 * 1440 and 390, in English and German.
 *
 * Time is the page's own clock under Playwright's control (`page.clock`):
 * the card's 8-second wait and its 30-day memory run on that clock, so a
 * test fast-forwards instead of sleeping, and "30 days later" is a real
 * date the page reads.
 *
 * With LINKER_E2E_SHOTS=<dir> every state is also saved as a screenshot
 * (the acceptance record docs/acceptance/<date>/249/).
 */

/**
 * External dependencies
 */
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { allowGenieStorage } from '../lib/genieStorage';
import { expect, test, type Page } from '@playwright/test';

/**
 * Internal dependencies
 */
import { instance } from '../lib/instance';
import { seedConsentCookies } from '../lib/consent';
import { DWELL_MS } from '../../../plugins/linker-tools/src/preview/rules';

// The CookieYes banner covers the Genie dock on phones until answered; the
// pre-seeded consent cookies start every page from an answered banner (the
// first run without them timed out four phone tests on the overlay).
test.beforeEach(async ({ context }) => {
	await seedConsentCookies(context);
});

type Lang = 'en' | 'de';
type Kind = 'home' | 'product' | 'category' | 'solution';

const PAGES: Record<Lang, Record<Kind, string>> = {
	en: {
		home: '/',
		product: '/product/saj-h2-10k-t3/',
		category: '/product-category/inverters/',
		solution: '/solution/residential-storage/',
	},
	de: {
		home: '/de/',
		product: '/de/produkt/saj-h2-10k-t3/',
		category: '/de/produkt-kategorie/wechselrichter/',
		solution: '/de/loesung/heimspeicher/',
	},
};

/** What each card's title must name: the page the visitor is on. */
const NAMED: Record<Lang, Record<Kind, RegExp>> = {
	en: {
		home: /Genie/,
		product: /SAJ H2-10K-T3/,
		category: /Inverters/,
		solution: /residential storage/,
	},
	de: {
		home: /Genie/,
		product: /SAJ H2-10K-T3/,
		category: /Wechselrichter/,
		solution: /Heimspeicher/,
	},
};

/** Pages that never carry the card (目标 4: forms, inquiry, sign-in). */
const NEVER = [
	'/cart/',
	'/proforma-request/',
	'/my-account/',
	'/contact/',
	'/solution-configurator/',
];

const DESKTOP = { width: 1440, height: 900 };
const PHONE = { width: 390, height: 844 };
/** The card's own dwell (src/preview/rules.ts). */
const DWELL = DWELL_MS;
/** A visit ends after 30 minutes without activity (src/preview/memory.ts). */
const MINUTE = 60_000;
const DAY = 86_400_000;
const START = new Date('2026-10-18T09:00:00Z');

const SHOTS = process.env.LINKER_E2E_SHOTS ?? '';

async function shot(page: Page, name: string): Promise<void> {
	if (!SHOTS) {
		return;
	}
	mkdirSync(SHOTS, { recursive: true });
	// The card's entrance is a CSS transition on the real clock; finish it.
	await page.screenshot({
		path: join(SHOTS, `${name}.png`),
		animations: 'disabled',
	});
}

/** Opens a page with the card's clock under the test's control. */
async function arrive(
	page: Page,
	path: string,
	time: Date = START
): Promise<void> {
	await page.clock.install({ time });
	await page.goto(`${instance().url}${path}`);
	await page.evaluate(() => document.fonts.ready);
}

/** Scroll the named content past the preview threshold. The home hero must leave the viewport. */
async function scrollPast(page: Page): Promise<void> {
	const found = await page.evaluate(() => {
		const card = document.querySelector<HTMLElement>(
			'[data-linker-genie-peek]'
		);
		const anchor = card?.dataset.anchor
			? document.querySelector(card.dataset.anchor)
			: null;
		if (!anchor) {
			return false;
		}
		const bottom = anchor.getBoundingClientRect().bottom + window.scrollY;
		const y = anchor.matches('.hero-cinematic')
			? bottom + 1
			: bottom - window.innerHeight * 0.3;
		window.scrollTo(0, Math.max(0, y));
		return true;
	});
	// A selector that misses the live template would fall back silently.
	expect(found, 'the page carries the anchor the card names').toBe(true);
}

const card = (page: Page) => page.locator('[data-linker-genie-peek]');
const dock = (page: Page) => page.locator('.linker-genie');

for (const lang of ['en', 'de'] as const) {
	test.describe(`the preview card (${lang})`, () => {
		test('appears only after the main content and the dwell, without taking the focus', async ({
			page,
		}) => {
			await page.setViewportSize(DESKTOP);
			await arrive(page, PAGES[lang].solution);
			await page.clock.runFor(DWELL * 3);
			await expect(card(page), 'not on arrival').toBeHidden();
			await shot(page, `${lang}-1440-solution-1-arrival`);

			await scrollPast(page);
			await page.clock.runFor(DWELL - 1_000);
			await expect(card(page), 'not before the dwell').toBeHidden();
			await shot(page, `${lang}-1440-solution-2-scrolled-7s`);

			await page.clock.runFor(1_000);
			await expect(card(page)).toBeVisible();
			await expect(card(page)).toContainText(NAMED[lang].solution);
			await page.clock.runFor(500); // the entrance
			expect(
				await page.evaluate(
					() => document.activeElement === document.body
				),
				'the focus stays where it was'
			).toBe(true);
			await shot(page, `${lang}-1440-solution-3-card`);
		});

		for (const kind of ['home', 'solution'] as const) {
			test(`names the ${kind} page`, async ({ page }) => {
				await page.setViewportSize(DESKTOP);
				await arrive(page, PAGES[lang][kind]);
				await scrollPast(page);
				await page.clock.runFor(DWELL + 500);
				await expect(card(page)).toBeVisible();
				await expect(
					page.locator('.linker-genie-peek__title')
				).toContainText(NAMED[lang][kind]);
				const asks = await page
					.locator('[data-linker-genie-peek-ask]')
					.count();
				expect(asks).toBeGreaterThanOrEqual(2);
				expect(asks).toBeLessThanOrEqual(4);
				await expect(page.locator('.linker-genie-peek__ai')).toHaveText(
					lang === 'de' ? /KI/ : /AI/
				);
				await shot(page, `${lang}-1440-${kind}-card`);
			});
		}

		test('the inverter category keeps Genie in its page actions', async ({
			page,
		}) => {
			await page.setViewportSize(DESKTOP);
			await arrive(page, PAGES[lang].category);
			const catalogue = page.locator('#linker-products');
			await expect(
				catalogue.getByRole('heading', { level: 1 })
			).toContainText(NAMED[lang].category);
			await scrollPast(page);
			await page.clock.runFor(DWELL + 500);
			await expect(card(page)).toHaveClass(/is-in/);
			await expect(card(page)).toBeHidden();
			await expect(dock(page)).toBeHidden();
			const ask = catalogue.locator(
				'.wb-acts .linker-genie-chip[data-linker-genie-open]'
			);
			await expect(ask).toHaveAccessibleName(/Genie/);
			await ask.click();
			await expect(
				page.locator('.linker-genie-app__composer')
			).toBeVisible();
		});

		test('the open home preview gives way to search and returns on close', async ({
			page,
		}) => {
			await page.setViewportSize(DESKTOP);
			await arrive(page, PAGES[lang].home);
			await scrollPast(page);
			await page.clock.runFor(DWELL + 500);
			await expect(card(page)).toBeVisible();
			await page
				.locator('[data-tv-header-search]:visible')
				.first()
				.click();
			await expect(page.locator('#tv-site-search[open]')).toBeVisible();
			await expect(card(page)).toBeHidden();
			await expect(dock(page)).toBeHidden();
			await page.keyboard.press('Escape');
			await expect(card(page)).toBeVisible();
		});

		test('the home card waits until the hero is passed', async ({
			page,
		}) => {
			await page.setViewportSize(DESKTOP);
			await arrive(page, PAGES[lang].home);
			await expect(page.locator('.hero-prompt')).toBeVisible();
			await page.evaluate(() => window.scrollTo(0, 200));
			await page.clock.runFor(DWELL * 2);
			await expect(card(page), 'still inside the hero').toBeHidden();
			await shot(page, `${lang}-1440-home-0-in-hero`);
		});

		test('once per visit, across tabs', async ({ context, page }) => {
			await allowGenieStorage(context);
			await page.setViewportSize(DESKTOP);
			await arrive(page, PAGES[lang].solution);
			await scrollPast(page);
			await page.clock.runFor(DWELL + 500);
			await expect(card(page)).toBeVisible();

			// The next page of the same visit, in the same tab.
			await page.goto(`${instance().url}${PAGES[lang].home}`);
			await scrollPast(page);
			await page.clock.runFor(DWELL * 2);
			await expect(card(page), 'not twice in one visit').toBeHidden();
			await shot(page, `${lang}-1440-home-once-per-visit`);

			// A second tab of the same visit, ten minutes later.
			const tab = await context.newPage();
			await tab.setViewportSize(DESKTOP);
			await arrive(
				tab,
				PAGES[lang].solution,
				new Date(START.getTime() + 10 * MINUTE)
			);
			await scrollPast(tab);
			await tab.clock.runFor(DWELL * 2);
			await expect(card(tab), 'not in another tab either').toBeHidden();
			await shot(tab, `${lang}-1440-solution-other-tab-same-visit`);
			await tab.close();

			// After 30 minutes without activity a new visit begins.
			const later = await context.newPage();
			await later.setViewportSize(DESKTOP);
			await arrive(
				later,
				PAGES[lang].solution,
				new Date(START.getTime() + 45 * MINUTE)
			);
			await scrollPast(later);
			await later.clock.runFor(DWELL + 500);
			await expect(card(later), 'a new visit').toBeVisible();
			await shot(later, `${lang}-1440-solution-new-visit-after-idle`);
			await later.close();
		});

		test('a solution page waits past the hero for its first section', async ({
			page,
		}) => {
			await page.setViewportSize(DESKTOP);
			await arrive(page, PAGES[lang].solution);
			// The hero is gone; the first section after it is still on screen.
			await page.evaluate(() => {
				const hero = document.querySelector(
					'.lk-hero-cinematic, .lk-hero-utility'
				) as Element;
				const bottom =
					hero.getBoundingClientRect().bottom + window.scrollY;
				window.scrollTo(0, bottom - window.innerHeight * 0.3);
			});
			await page.clock.runFor(DWELL * 2);
			await expect(card(page), 'not for the hero alone').toBeHidden();
			await shot(page, `${lang}-1440-solution-0-past-hero-only`);

			await scrollPast(page);
			await page.clock.runFor(DWELL + 500);
			await expect(card(page)).toBeVisible();
		});

		test('closed: away for 30 days, back after them', async ({
			context,
			page,
		}) => {
			await allowGenieStorage(context);
			await page.setViewportSize(DESKTOP);
			await arrive(page, PAGES[lang].solution);
			await scrollPast(page);
			await page.clock.runFor(DWELL + 500);
			await page.locator('[data-linker-genie-peek-close]').click();
			await expect(card(page)).toBeHidden();
			await shot(page, `${lang}-1440-solution-closed`);

			// A new visit (a new tab has its own session) 29 days later …
			const later = await context.newPage();
			await later.setViewportSize(DESKTOP);
			await arrive(
				later,
				PAGES[lang].solution,
				new Date(START.getTime() + 29 * DAY)
			);
			await scrollPast(later);
			await later.clock.runFor(DWELL * 2);
			await expect(
				card(later),
				'still closed after 29 days'
			).toBeHidden();
			await shot(later, `${lang}-1440-solution-closed-29-days`);
			await later.close();

			// … and one 31 days later.
			const after = await context.newPage();
			await after.setViewportSize(DESKTOP);
			await arrive(
				after,
				PAGES[lang].solution,
				new Date(START.getTime() + 31 * DAY)
			);
			await scrollPast(after);
			await after.clock.runFor(DWELL + 500);
			await expect(card(after), 'back after 30 days').toBeVisible();
			await shot(after, `${lang}-1440-solution-back-after-31-days`);
			await after.locator('[data-linker-genie-peek-close]').focus();
			await after.keyboard.press('Escape');
			await expect(
				card(after),
				'Escape closes the focused card'
			).toBeHidden();
			await after.close();
		});

		test('never during a conversation', async ({ page }) => {
			await page.setViewportSize(DESKTOP);
			await arrive(page, PAGES[lang].solution);
			await page.locator('.linker-genie-open').click();
			await expect(
				page.locator('.linker-genie-app__composer')
			).toBeVisible({ timeout: 30_000 });
			await scrollPast(page);
			await page.clock.runFor(DWELL * 2);
			await expect(card(page), 'not while Genie is open').toBeHidden();
			await shot(page, `${lang}-1440-solution-conversation-open`);
		});

		test('waits while the visitor types', async ({ page }) => {
			await page.setViewportSize(DESKTOP);
			await arrive(page, PAGES[lang].solution);
			await scrollPast(page);
			await page.evaluate(() => {
				const field = document.createElement('input');
				field.id = 'e2e-field';
				field.style.cssText =
					'position:fixed;top:120px;left:20px;z-index:20000';
				document.body.appendChild(field);
			});
			await page.locator('#e2e-field').fill('SAJ');
			await page.clock.runFor(DWELL * 2);
			await expect(card(page), 'not while typing').toBeHidden();
			await expect(page.locator('#e2e-field')).toBeFocused();
			await shot(page, `${lang}-1440-solution-typing`);

			await page.locator('#e2e-field').blur();
			await page.clock.runFor(100);
			await expect(card(page), 'once the field is left').toBeVisible();
		});

		test('a suggestion asks Genie through the dock', async ({ page }) => {
			test.setTimeout(240_000);
			await page.setViewportSize(DESKTOP);
			await arrive(page, PAGES[lang].solution);
			await scrollPast(page);
			await page.clock.runFor(DWELL + 500);
			const first = page.locator('[data-linker-genie-peek-ask]').first();
			const question = (await first.getAttribute(
				'data-linker-genie-peek-ask'
			)) as string;
			// The real model answers in real time from here on.
			await page.clock.resume();
			await first.click();
			await expect(card(page)).toBeHidden();
			await expect(
				page.locator('.linker-genie-app__message--user').first()
			).toHaveText(question, { timeout: 30_000 });
			await expect
				.poll(
					async () =>
						page.locator('.linker-genie-app__votes').count(),
					{ message: 'Genie answers', timeout: 180_000 }
				)
				.toBeGreaterThan(0);
			await shot(page, `${lang}-1440-solution-suggestion-answered`);
		});

		for (const kind of ['product', 'home'] as const) {
			test(`on a phone (${kind}): only a mark on the Genie button`, async ({
				page,
			}) => {
				await page.setViewportSize(PHONE);
				await arrive(page, PAGES[lang][kind]);
				const launcher = page.locator('.linker-genie-open');
				await expect(
					dock(page),
					'the preview mark is absent on arrival'
				).not.toHaveClass(/linker-genie--peek/);
				if (kind === 'product') {
					await expect(launcher).toBeVisible();
					await expect(launcher).toHaveAttribute(
						'aria-expanded',
						'false'
					);
				} else {
					await expect(launcher).toBeHidden();
				}
				await scrollPast(page);
				await page.clock.runFor(DWELL + 500);
				await expect(dock(page)).toHaveClass(/linker-genie--peek/);
				await expect(card(page), 'no card on a phone').toBeHidden();
				await expect(launcher).toBeVisible();
				if (kind === 'product') {
					const product = page.locator('#tv-storefront-pdp');
					await expect(
						product.getByRole('heading', { level: 1 })
					).toContainText(NAMED[lang].product);
					await page.setViewportSize(DESKTOP);
					await expect(card(page)).toHaveClass(/is-in/);
					await expect(card(page)).toHaveCSS('display', 'none');
					// This published model's purchase panel links to its quote and draft.
					const add = product.locator(
						'.pdp-layout a.pdp-btn[href*="add-to-cart="]'
					);
					await expect(add).toHaveAccessibleName(
						/Add to solution draft|Zum Lösungsentwurf hinzufügen/i
					);
					await add.click({ trial: true });
					await page.setViewportSize(PHONE);
				}
				const mark = await page.evaluate(
					() =>
						getComputedStyle(
							document.querySelector(
								'.linker-genie-open'
							) as Element,
							'::after'
						).backgroundColor
				);
				// --proto-sem-danger (#b85a45), the system's red.
				expect(mark, 'the red mark').toBe('rgb(184, 90, 69)');
				expect(
					await page.evaluate(
						() => document.activeElement === document.body
					)
				).toBe(true);
				await shot(page, `${lang}-390-${kind}-mark`);

				// The mark opens Genie, and goes with it.
				await page.clock.resume();
				await launcher.click();
				await expect(
					page.locator('.linker-genie-app__composer')
				).toBeVisible({ timeout: 30_000 });
				await expect(dock(page)).not.toHaveClass(/linker-genie--peek/);
				await shot(page, `${lang}-390-${kind}-mark-opened`);
			});
		}
	});
}

test('a declined preview stays on the page without writing either store', async ({
	page,
}) => {
	await page.setViewportSize(DESKTOP);
	await arrive(page, PAGES.en.solution);
	await scrollPast(page);
	await page.clock.runFor(DWELL + 500);
	await page.locator('[data-linker-genie-peek-close]').click();
	await expect(card(page)).toBeHidden();
	expect(
		await page.evaluate(() => [localStorage.length, sessionStorage.length])
	).toEqual([0, 0]);
});

test.describe('pages without the card', () => {
	for (const path of NEVER) {
		test(`${path} carries no card`, async ({ page }) => {
			await page.setViewportSize(DESKTOP);
			await page.goto(`${instance().url}${path}`);
			await expect(card(page)).toHaveCount(0);
			if (path === '/cart/' || path === '/my-account/') {
				await expect(page.locator('.linker-genie-peek')).toHaveCount(0);
			}
		});
	}
});
