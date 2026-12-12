/**
 * The home hero's failed ask and its recovery (matrix rows home:retry, all
 * languages and widths).
 *
 * A turn whose request never leaves the browser surfaces the conversation’s
 * error alert with a Try again affordance; the retry resends the original
 * question from the conversation, the real answer arrives in place, and
 * the page never navigates. English and German, 1440 and 390.
 */

/**
 * External dependencies
 */
import { expect, test, type Browser, type Page } from '@playwright/test';

/**
 * Internal dependencies
 */
import { instance } from '../lib/instance';
import { seedConsentCookies } from '../lib/consent';

type Lang = 'en' | 'de';

/** The failure alert, its retry affordance and the ask, per language. */
const WORDS = {
	en: {
		home: '/',
		alert: 'Connection interrupted. Your earlier replies are still here.',
		retry: 'Try again',
		question: 'Which inverters do you offer?',
	},
	de: {
		home: '/de/',
		alert: 'Verbindung unterbrochen. Die bisherigen Antworten bleiben erhalten.',
		retry: 'Erneut versuchen',
		question: 'Welche Wechselrichter bieten Sie an?',
	},
} as const;

/** A page with the hero conversation reachable, in one shape. */
async function fresh(
	browser: Browser,
	lang: Lang,
	viewport: { width: number; height: number }
): Promise<Page> {
	const context = await browser.newContext({
		viewport,
		reducedMotion: 'reduce',
	});
	await seedConsentCookies(context);
	const page = await context.newPage();
	await page.goto(instance().url + WORDS[lang].home, {
		waitUntil: 'load',
	});
	await page.evaluate(() => document.fonts.ready);
	await expect(page.locator('.hero-prompt')).toBeVisible();
	await page.locator('.hero-prompt').focus();
	return page;
}

for (const lang of ['en', 'de'] as const) {
	for (const viewport of [
		{ name: '1440', width: 1440, height: 900 },
		{ name: '390', width: 390, height: 844 },
	] as const) {
		test(`${lang}-${viewport.name}: a failed hero ask offers Try again and the retry delivers the answer`, async ({
			browser,
		}) => {
			test.setTimeout(400_000);
			const page = await fresh(browser, lang, viewport);
			const home = page.url();

			// The first turn never leaves the browser; every later one passes.
			let refused = true;
			await page.route('**/wp-json/linker/v1/genie/chat', (route) => {
				if (refused && 'POST' === route.request().method()) {
					refused = false;
					return route.abort();
				}
				return route.continue();
			});

			await page.fill('.hero-prompt', WORDS[lang].question);
			await page.press('.hero-prompt', 'Enter');
			await expect(page.locator('.g-shell--dock')).toHaveCount(1);
			await expect(page.locator('.g-fault[role=alert]')).toContainText(
				WORDS[lang].alert
			);
			const retry = page.getByRole('button', {
				name: WORDS[lang].retry,
			});
			await expect(retry).toBeVisible();

			const replay = page.waitForRequest(
				(req) =>
					req.method() === 'POST' &&
					new URL(req.url()).pathname.endsWith('/genie/chat')
			);
			await retry.click();
			expect(
				(await replay).postDataJSON().messages.at(-1).parts
			).toContainEqual({ type: 'text', text: WORDS[lang].question });
			await expect(
				page.locator('.g-turn-ai .g-ai-card').last()
			).toBeVisible({
				timeout: 240_000,
			});
			expect(page.url()).toBe(home);
			await page.context().close();
		});
	}
}
