/**
 * The FAQ + document library (/faq-download/, ticket #176): the two tabs and
 * their URL, the search with its split counts, the pagers, the type chips and
 * the anchor landings under the sticky stack — in both languages and at both
 * viewport widths of the acceptance (docs/specs/176-faq-download.md §9).
 *
 * The page is a data face: the assertions read the framework the fragments
 * print (cards, rows, the JSON config) and the script's effect on it, not a
 * screenshot.
 */

/**
 * External dependencies
 */
import { expect, test, type Page } from '@playwright/test';

/**
 * Internal dependencies
 */
import { instance } from '../lib/instance';
import { completed, stream } from '../lib/genieMock';

type Locale = 'en' | 'de';

interface Strings {
	faq: RegExp;
	documents: RegExp[];
	zone: string;
	tab: string;
	rail: string;
}

const STRINGS: Record<Locale, Strings> = {
	en: {
		faq: /^FAQ /,
		documents: [/^Documents /],
		zone: 'linker-library-zone-documents',
		tab: 'documents',
		rail: 'Brands',
	},
	de: {
		faq: /^FAQ /,
		documents: [/^Dokumente /],
		zone: 'linker-library-zone-documents',
		tab: 'documents',
		rail: 'Marken',
	},
};

const PATH: Record<Locale, string> = {
	en: '/faq-download/',
	de: '/de/faq-dokumente/',
};

/** The page, opened at a tab. */
async function open(
	page: Page,
	locale: Locale,
	tab?: 'faq' | 'documents'
): Promise<void> {
	await page.goto(
		`${instance().url}${PATH[locale]}${tab ? `?tab=${tab}` : ''}`
	);
	await expect(
		page.locator('#linker-faq-page .linker-library-tablist')
	).toBeVisible();
}

/** The sticky stack's bottom edge: what an anchored heading has to clear. */
async function stickyBottom(page: Page): Promise<number> {
	return page.evaluate(() => {
		const header = document.getElementById('lc-header');
		const bar = document.querySelector(
			'#linker-faq-page .linker-library-tabbar'
		);
		const chips = document.querySelector(
			'#linker-faq-page .linker-library-chips'
		);
		let bottom = header ? header.getBoundingClientRect().bottom : 0;
		if (bar) {
			bottom = Math.max(bottom, bar.getBoundingClientRect().bottom);
		}
		if (chips && getComputedStyle(chips).position === 'sticky') {
			bottom = Math.max(bottom, chips.getBoundingClientRect().bottom);
		}
		return Math.ceil(bottom);
	});
}

test.describe('the FAQ + document library', () => {
	for (const locale of ['en', 'de'] as Locale[]) {
		const strings = STRINGS[locale];

		for (const width of [1440, 390]) {
			test(`${locale} ${width}: the FAQ opens Genie with the selected question`, async ({
				page,
			}) => {
				await page.setViewportSize({
					width,
					height: width === 390 ? 844 : 900,
				});
				await page.route('**/wp-json/linker/v1/genie/chat', (route) =>
					route.fulfill({
						contentType: 'text/event-stream',
						headers: { 'x-vercel-ai-ui-message-stream': 'v1' },
						body: stream(completed('faq', 'OK', [])),
					})
				);
				await open(page, locale);
				const reject = page.locator('[data-cky-tag="reject-button"]');
				if (await reject.isVisible()) {
					await reject.click();
				}

				const chips = page.locator(
					'.linker-library-hero .linker-genie-chip'
				);
				await expect(chips).toHaveCount(3);
				const help = page.locator('.lk-library-help');
				if (width === 390) await help.locator('summary').click();
				await expect(help).toHaveAttribute('open', '');
				const input = page.locator('#linker-library-q');
				await expect(input).toBeInViewport();
				expect(
					await page.evaluate(
						() =>
							document.documentElement.scrollWidth -
							window.innerWidth
					)
				).toBeLessThanOrEqual(0);

				const query = 'VDE-4110-Prüfbericht-XYZ';
				await input.fill(query);
				await expect(
					page.locator('.linker-library-empty .linker-library-genie')
				).toHaveAttribute('data-ask-message', query);
				await input.fill('');
				const expected =
					locale === 'de'
						? 'Für welche Modelle liegen Netzanschlusszertifikate nach VDE-AR-N 4105 oder VDE-AR-N 4110 vor?'
						: 'Which models have VDE-AR-N 4105 or VDE-AR-N 4110 grid certificates?';
				const firstTurn = page.waitForRequest(
					(request) =>
						request.method() === 'POST' &&
						new URL(request.url()).pathname.endsWith('/genie/chat')
				);
				await chips.nth(1).click();
				await expect(page.locator('.g-shell--dock')).toBeVisible();
				expect((await firstTurn).postDataJSON()).toMatchObject({
					page_context: { type: 'faq' },
					messages: [
						{
							role: 'user',
							parts: [{ type: 'text', text: expected }],
						},
					],
				});
			});
		}

		test(`${locale}: the library tabs switch between document links and FAQ records`, async ({
			page,
		}) => {
			const indexRequests: string[] = [];
			page.on('request', (request) => {
				if (request.url().includes('/library-index'))
					indexRequests.push(request.url());
			});
			await open(page, locale);
			const toolkit = page.locator('#linker-engineering-toolkit');
			await expect(toolkit.locator('.lk-toolkit-card')).toHaveCount(7);
			await expect(
				toolkit.locator('a[href*="/downloads/engineering-toolkit/"]')
			).toHaveCount(14);
			await expect(
				toolkit.locator('.lk-toolkit-card:has([data-suite="enwg-14a"])')
			).toHaveCSS('grid-column', '1 / -1');
			await expect(
				page.locator('[data-library-panel="documents"]')
			).toBeVisible();
			await expect(
				page.locator('[data-library-panel="faq"]')
			).toBeHidden();
			expect(indexRequests).toHaveLength(0);
			const faq = page.locator('[data-library-tab="faq"]');
			await faq.click();
			await expect(faq).toHaveAttribute('aria-selected', 'true');
			await expect(
				page.locator('[data-library-panel="faq"]')
			).toBeVisible();
			await expect(
				page.locator('[data-library-panel="documents"]')
			).toBeHidden();
			await expect(page).toHaveURL(/tab=faq/);
			await page
				.locator(
					'#linker-library-panel-faq [data-library-kind="answer"] [data-library-page="next"]'
				)
				.first()
				.click();
			await expect.poll(() => indexRequests.length).toBe(1);
			await expect(
				page
					.locator(
						'[data-library-kind="answer"] [aria-current="page"]'
					)
					.first()
			).toHaveText('2');
		});

		test(`${locale}: the search lists hits and splits the tab counts`, async ({
			page,
		}) => {
			await open(page, locale, 'faq');
			const input = page.locator('#linker-faq-page .linker-library-q');
			const count = page.locator('#linker-library-result-count');
			const before = (await count.textContent()) ?? '';

			await input.fill('battery');
			// The flat result list replaces the panels, and every hit carries
			// the group eyebrow that says where it came from.
			const results = page.locator('[data-library-results]');
			await expect(results).toBeVisible();
			// The FAQ tab is the one open, so the list is its half: the closed
			// panels must not answer for the results.
			await expect(
				page
					.locator('[data-library-results] .linker-library-qa')
					.first()
			).toBeVisible();
			expect(
				await page
					.locator('[data-library-results] .linker-library-hit')
					.count()
			).toBeGreaterThan(0);
			expect(
				await page
					.locator('[data-library-results] .linker-library-hit-eye')
					.count()
			).toBeGreaterThan(0);
			// The marks are the query's own words.
			expect(
				await page
					.locator('[data-library-results] mark')
					.first()
					.textContent()
			).toMatch(/battery/i);

			const faqCount = Number(
				(await page
					.locator(
						'#linker-faq-page [data-library-tab="faq"] .linker-library-n'
					)
					.textContent()) ?? ''
			);
			const docCount = Number(
				(await page
					.locator(
						'#linker-faq-page [data-library-tab="documents"] .linker-library-n'
					)
					.textContent()) ?? ''
			);
			// The two counts are the split of the hits; the field's own text is
			// the total, which never exceeds their sum.
			expect(faqCount + docCount).toBeGreaterThan(0);
			expect(await count.textContent()).toMatch(/\d/);
			expect(await count.textContent()).not.toBe(before);

			// Switching tab filters the same result set to that tab's half: with
			// the documents tab active, a page of hits is a page of documents.
			await page
				.locator('#linker-faq-page [data-library-tab="documents"]')
				.click();
			const listedHits = page.locator(
				'[data-library-results] .linker-library-hit'
			);
			const listedDocs = page.locator(
				'[data-library-results] .linker-library-doc'
			);
			if (docCount > 0) {
				await expect(listedDocs.first()).toBeVisible();
				expect(await listedHits.count()).toBe(await listedDocs.count());
			} else {
				await expect(
					page.locator('[data-library-results] .linker-library-empty')
				).toBeVisible();
			}
			await page
				.locator('#linker-faq-page [data-library-tab="faq"]')
				.click();
			expect(
				await page
					.locator('[data-library-results] .linker-library-doc')
					.count()
			).toBe(0);

			// Clearing restores the register — the tab that is active (the FAQ
			// one; the test switched back above) — and the full counts.
			await page.locator('#linker-faq-page [data-library-clear]').click();
			await expect(results).toBeHidden();
			await expect(
				page.locator('#linker-faq-page [data-library-panel="faq"]')
			).toBeVisible();
			await expect(
				page.locator(
					'#linker-faq-page [data-library-panel="documents"]'
				)
			).toBeHidden();
			await expect(count).toHaveText(before);
		});

		test(`${locale}: a card paginates 20 rows at a time`, async ({
			page,
		}) => {
			await open(page, locale, 'documents');
			// A brand card with more than one page. The documents panel's own
			// cards only: the FAQ tab's cards are in the DOM too (a hidden
			// panel), and their rows carry no type at all.
			const panels = page.locator(
				'#linker-faq-page [data-library-panel="documents"] [data-library-card]'
			);
			const last = panels
				.filter({
					has: page.locator('[data-library-page="next"]:enabled'),
				})
				.first();
			const cardId = (await last.getAttribute('id')) ?? '';
			const rows = page.locator(`#${cardId} [data-library-item]`);
			const total = await rows.count();
			test.skip(total <= 20, `${cardId} states one page of rows`);
			await expect(
				page.locator(`#${cardId} [data-library-item]:not([hidden])`)
			).toHaveCount(20);
			const pager = page.locator(`#${cardId} .linker-library-pager`);
			await expect(pager).toBeVisible();
			await pager.locator('[data-library-page="2"]').click();
			await expect(
				page.locator(`#${cardId} [data-library-item]:not([hidden])`)
			).toHaveCount(Math.min(total - 20, 20));
			await expect(pager.locator('[aria-current="page"]')).toHaveText(
				'2'
			);
		});

		test(`${locale}: FAQPage matches the visible first page of each card`, async ({
			page,
		}) => {
			await open(page, locale);
			await expect(page.locator('#linker-faq-page')).toHaveClass(
				/\bis-enhanced\b/
			);

			const rows = page.locator(
				'#linker-faq-page [data-library-panel="faq"] ' +
					'[data-library-card] details[data-library-item]:not([hidden])'
			);
			const visible = await rows.evaluateAll((nodes) =>
				nodes.map((row) => ({
					question: (
						row.querySelector('.linker-library-qa-q')
							?.textContent ?? ''
					)
						.replace(/\s+/g, ' ')
						.trim(),
					answer: Array.from(
						row.querySelector('.linker-library-qa-a')?.children ??
							[]
					)
						.map((part) => part.textContent ?? '')
						.join(' ')
						.replace(/\s+/g, ' ')
						.trim(),
				}))
			);
			expect(visible.length).toBeGreaterThan(0);

			const pageSizes = await page
				.locator(
					'#linker-faq-page [data-library-panel="faq"] [data-library-card]'
				)
				.evaluateAll((cards) =>
					cards.map(
						(card) =>
							card.querySelectorAll(
								'details[data-library-item]:not([hidden])'
							).length
					)
				);
			expect(Math.max(...pageSizes)).toBeLessThanOrEqual(20);

			await expect(page.locator('head #linker-schema-graph')).toHaveCount(
				1
			);
			await expect(
				page.locator('body script[type="application/ld+json"]')
			).toHaveCount(0);
			const schemas = await page
				.locator('head #linker-schema-graph')
				.evaluate(
					(script) =>
						(JSON.parse(script.textContent || '{}')['@graph'] ??
							[]) as Array<Record<string, unknown>>
				);
			expect(
				schemas.filter((node) => node['@type'] === 'DataCatalog')
			).toHaveLength(1);
			expect(
				schemas.filter((node) => node['@type'] === 'Dataset')
			).toHaveLength(1);
			expect(
				schemas.filter((node) => node['@type'] === 'DigitalDocument')
			).toHaveLength(7);
			const faq = schemas.find(
				(
					schema
				): schema is { mainEntity: Array<Record<string, unknown>> } =>
					typeof schema === 'object' &&
					schema !== null &&
					(schema as Record<string, unknown>)['@type'] === 'FAQPage'
			);
			expect(faq).toBeDefined();

			const projected = (faq?.mainEntity ?? []).map((entry) => {
				const answer = entry.acceptedAnswer as
					Record<string, unknown> | undefined;
				return {
					question: String(entry.name ?? '')
						.replace(/\s+/g, ' ')
						.trim(),
					answer: String(answer?.text ?? '')
						.replace(/\s+/g, ' ')
						.trim(),
				};
			});
			expect(projected).toEqual(visible);
		});

		test(`${locale}: a document search keeps its chosen type usable`, async ({
			page,
		}) => {
			for (const width of [1440, 390]) {
				await page.setViewportSize({ width, height: 900 });
				await open(page, locale, 'documents');
				const filters = page.locator('[data-library-filters]');
				const manual = filters.locator('[data-library-type="manual"]');
				await manual.click();
				const title = await page
					.locator(
						'[data-library-panel="documents"] [data-library-item][data-library-type="manual"] .linker-library-doc-title'
					)
					.first()
					.innerText();
				const query = title.trim().split(/\s+/)[0];
				expect(query).toBeTruthy();
				const input = page.locator('.linker-library-q');
				await input.fill(query!);
				await input.press('Escape');
				await expect(filters).toBeVisible();
				const results = page.locator(
					'[data-library-results] [data-library-item]'
				);
				expect(await results.count()).toBeGreaterThan(0);
				expect(
					new Set(
						await results.evaluateAll((rows) =>
							rows.map((row) =>
								row.getAttribute('data-library-type')
							)
						)
					)
				).toEqual(new Set(['manual']));
				await expect(
					page.locator('#linker-library-result-count')
				).toHaveAttribute('aria-busy', 'false');
				const faqCount = await page
					.locator('[data-library-tab="faq"] .linker-library-n')
					.innerText();
				await expect(manual.locator('.linker-library-n')).toHaveText(
					await page
						.locator(
							'[data-library-tab="documents"] .linker-library-n'
						)
						.innerText()
				);
				await filters.locator('[data-library-type="all"]').click();
				await expect(
					page.locator('[data-library-tab="faq"] .linker-library-n')
				).toHaveText(faqCount);
				expect(await results.count()).toBeGreaterThan(0);
				await input.fill('a');
				await input.press('Escape');
				const next = page.locator(
					'[data-library-results] [data-library-page="next"]'
				);
				await expect(next).toBeEnabled();
				const download = results.first().locator('.linker-library-dl');
				const firstUrl = await download.getAttribute('href');
				expect(firstUrl).toBeTruthy();
				await next.click();
				await expect(
					page.locator('[data-library-results] [aria-current="page"]')
				).toHaveText('2');
				await expect(download).not.toHaveAttribute('href', firstUrl!);
				await expect(download).toBeFocused();
				await page.locator('[data-library-clear]').click();
				await expect(input).toHaveValue('');
				await expect(
					filters.locator('[data-library-type="all"]')
				).toHaveAttribute('aria-pressed', 'true');
			}
		});

		test(`${locale}: a type chip filters the rows and the counts`, async ({
			page,
		}) => {
			await open(page, locale, 'documents');
			const chips = page.locator(
				'#linker-faq-page [data-library-filters] [data-library-type]'
			);
			// "All" plus the types the register states.
			expect(await chips.count()).toBeGreaterThan(1);
			const all = page.locator(
				'#linker-faq-page [data-library-filters] [data-library-type="all"]'
			);
			await expect(all).toHaveAttribute('aria-pressed', 'true');

			const type = (await chips
				.nth(1)
				.getAttribute('data-library-type')) as string;
			await chips.nth(1).click();
			await expect(chips.nth(1)).toHaveAttribute('aria-pressed', 'true');
			await expect(all).toHaveAttribute('aria-pressed', 'false');

			// Every visible row is of that type, in every card of the panel the
			// filter belongs to (the FAQ tab's cards carry no type at all).
			const cards = page.locator(
				'#linker-faq-page [data-library-panel="documents"] [data-library-card]'
			);
			const cardCount = await cards.count();
			let seen = 0;
			for (let index = 0; index < cardCount; index += 1) {
				const rows = cards
					.nth(index)
					.locator('[data-library-item]:not([hidden])');
				const shown = await rows.count();
				seen += shown;
				for (let row = 0; row < shown; row += 1) {
					await expect(rows.nth(row)).toHaveAttribute(
						'data-library-type',
						type
					);
				}
			}
			expect(seen).toBeGreaterThan(0);
			// A card the filter emptied says so instead of looking broken.
			const empty = page.locator(
				'#linker-faq-page .linker-library-empty-soft:not([hidden])'
			);
			if ((await empty.count()) > 0) {
				await expect(empty.first()).toBeVisible();
			}
			await all.click();
			await expect(all).toHaveAttribute('aria-pressed', 'true');
		});

		test(`${locale}: an anchor lands under the sticky stack`, async ({
			page,
		}) => {
			await open(page, locale);
			for (const width of [1440, 390]) {
				await page.setViewportSize({ width, height: 900 });
				await open(page, locale);

				const link = page.locator('[data-library-tab="faq"]');
				await expect(link).toBeVisible();
				await link.click();
				await page.waitForTimeout(600);

				const sticky = await stickyBottom(page);
				const top = await page.evaluate(() => {
					const zone = document.getElementById(
						'linker-library-panel-faq'
					);
					return zone
						? Math.ceil(zone.getBoundingClientRect().top)
						: NaN;
				});
				// The heading is at or below the stack's bottom edge (never
				// hidden under it), and the scroll actually happened.
				expect(Number.isFinite(top)).toBe(true);
				expect(top).toBeGreaterThanOrEqual(sticky - 1);
				const scrolled = await page.evaluate(() => window.scrollY);
				expect(scrolled).toBeGreaterThan(0);
			}
		});
	}
});

test('the German EnWG guide fits the tablet viewport', async ({ page }) => {
	await page.setViewportSize({ width: 768, height: 1024 });
	await page.goto(
		instance().url + '/de/eu-netzkonformitaet/enwg-14a-solarspitzengesetz/'
	);
	await expect(page.locator('#enwg-14a-toolkit-guide')).toBeVisible();
	await page.evaluate(() => document.fonts.ready);
	expect(
		await page.evaluate(
			() =>
				document.documentElement.scrollWidth -
				document.documentElement.clientWidth
		)
	).toBe(0);
});
