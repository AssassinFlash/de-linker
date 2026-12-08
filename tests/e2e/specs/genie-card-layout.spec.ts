/** Restored product identities and fresh answer actions in the four-column desktop hero. */
import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test } from '@playwright/test';
import { instance, REPO_ROOT } from '../lib/instance';
import { seedConsentCookies } from '../lib/consent';

const OUTPUT = join(
	REPO_ROOT,
	'docs/acceptance/2026-10-22/genie-history-locale'
);
// Four published local products; cards/model/images/commerce stay native.
const PRODUCTS = [
	{ id: 3573, model: 'eSolar AIO3' },
	{ id: 3556, model: 'GW10K-ETA-G20' },
	{ id: 4107, model: 'H2-10K-T3' },
	{ id: 1957, model: 'GW208.9-BAT-LCD-G10' },
];
const productIds = PRODUCTS.map(({ id }) => id);

test.use({ reducedMotion: 'reduce' });

test.beforeEach(async ({ context }) => {
	await seedConsentCookies(context);
});

for (const locale of ['en', 'de'] as const) {
	test(`hero-${locale}-1440: four native products retain readable comparison columns`, async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1440, height: 1000 });
		const guestPrice =
			locale === 'de'
				? 'Nettopreis nach Partner-Anmeldung'
				: 'Net price after partner sign-in';
		const card = { type: 'cards', product_ids: productIds };
		const stream = (cards: typeof card) =>
			[
				[
					'meta',
					{
						language: locale,
						grounded: true,
						fallback: false,
						attempts: 1,
						failures: [],
					},
				],
				[
					'block',
					{
						type: 'text',
						text:
							locale === 'de'
								? 'Vier Produkte.'
								: 'Four products.',
						refs: [],
					},
				],
				['block', cards],
				['done', { ok: true }],
			]
				.map(
					([event, data]) =>
						`event: ${event}\ndata: ${JSON.stringify(data)}\n\n`
				)
				.join('');
		const selected = {
			...card,
			quantities: Object.fromEntries(productIds.map((id) => [id, 1])),
			draft_proofs: Object.fromEntries(
				productIds.map((id) => [id, `fixture-proof-${id}`])
			),
			prices: productIds.map((id) => ({
				product_id: id,
				text: guestPrice,
				reason: 'login',
			})),
		};
		let turns = 0;
		await page.route(
			'**/wp-json/linker-ai/v1/genie/turn/start',
			(route) => {
				turns++;
				return route.fulfill({
					json: { conversation_id: 7, stream: stream(selected) },
				});
			}
		);
		// The app asks /genie/conversation?locale=..; anchor on the query
		// (a trailing glob does not match it).
		await page.route(
			/\/wp-json\/linker-ai\/v1\/genie\/conversation\?/,
			(route) =>
				route.fulfill({
					json: {
						messages: [
							{ role: 'user', content: 'Four fixture products' },
						],
						stream: stream(card),
					},
				})
		);
		// The app restores the thread only when the rail reports a current
		// conversation (listed.currentId drives show()).
		await page.route(
			'**/wp-json/linker-ai/v1/genie/conversations',
			(route) =>
				route.fulfill({ json: { current_id: 7, conversations: [] } })
		);
		await page.goto(`${instance().url}${locale === 'de' ? '/de/' : '/'}`);
		const reject = page.getByRole('button', {
			name: /^(Reject all|Alle ablehnen)$/,
		});
		if (await reject.isVisible()) await reject.click();
		await page.locator('.hero-prompt').focus();
		await expect(
			page.locator('.hero-cinematic[data-linker-genie-hero="ready"]')
		).toHaveCount(1);
		// The attach control opens the conversation surface directly
		// (genie-hero's flow); no file chooser is involved anymore.
		await page
			.locator('.hero-cinematic [data-linker-assistant-open="attach"]')
			.click();
		const surface = page.locator('.linker-genie-hero__surface');
		await expect(surface).toBeVisible({ timeout: 15_000 });
		const grid = surface.locator('.linker-genie-hero__cards');
		const cards = grid.locator('.linker-card');
		await expect(cards).toHaveCount(4);
		await expect(cards.locator('.linker-card__price')).toHaveText(
			productIds.map(() => guestPrice)
		);
		const modelNames = PRODUCTS.map(({ model }) => model);
		await expect(cards.locator('.linker-card__title a')).toHaveText(
			modelNames
		);
		await expect(cards.locator('.linker-card__actions')).toHaveCount(0);
		expect(turns).toBe(0);

		const prompt = page.locator('.hero-prompt');
		await prompt.fill(
			locale === 'de'
				? 'Vergleichen Sie bitte je ein Gerät dieser vier Modelle.'
				: 'Compare one unit of each of these four models.'
		);
		await prompt.press('Enter');
		const primary = cards.locator(
			'.linker-genie-app__card-action--primary'
		);
		const secondary = cards.locator(
			'.linker-genie-app__card-action:not(.linker-genie-app__card-action--primary)'
		);
		await expect(primary).toHaveCount(4);
		await expect(secondary).toHaveCount(4);
		await expect(cards.locator('.linker-card__title a')).toHaveText(
			modelNames
		);
		const primaryRows = await primary.evaluateAll((elements) =>
			elements.map((element) =>
				Math.round(element.getBoundingClientRect().top)
			)
		);
		const secondaryRows = await secondary.evaluateAll((elements) =>
			elements.map((element) =>
				Math.round(element.getBoundingClientRect().top)
			)
		);
		expect(
			new Set(primaryRows).size,
			'all Add actions align on one comparison row'
		).toBe(1);
		expect(
			new Set(secondaryRows).size,
			'all Save actions align on one comparison row'
		).toBe(1);
		const boxes = await cards.evaluateAll((elements) =>
			elements.map((element) => {
				const box = element.getBoundingClientRect();
				return {
					left: box.left,
					right: box.right,
					top: box.top,
					width: box.width,
				};
			})
		);
		expect(new Set(boxes.map((box) => Math.round(box.top))).size).toBe(1);
		for (let index = 1; index < boxes.length; index++)
			expect(boxes[index]!.left).toBeGreaterThan(boxes[index - 1]!.right);
		for (const card of await cards.all()) {
			await expect(card.locator('.linker-card__title')).toBeVisible();
			for (const button of await card
				.locator('.linker-genie-app__card-action')
				.all()) {
				expect(
					(await button.boundingBox())!.height
				).toBeGreaterThanOrEqual(44);
				expect(
					await button.evaluate(
						(element) =>
							element.scrollWidth <= element.clientWidth + 1
					)
				).toBe(true);
			}
		}
		mkdirSync(OUTPUT, { recursive: true });
		writeFileSync(
			join(OUTPUT, `hero-${locale}-1440-four-products-geometry.json`),
			JSON.stringify(
				{
					products: productIds,
					columns: boxes,
					primaryRows,
					secondaryRows,
				},
				null,
				2
			)
		);
		await grid.scrollIntoViewIfNeeded();
		await surface.screenshot({
			path: join(OUTPUT, `hero-${locale}-1440-four-products.png`),
		});
		await cards
			.first()
			.locator('.linker-genie-app__card-action--primary')
			.scrollIntoViewIfNeeded();
		await surface.screenshot({
			path: join(OUTPUT, `hero-${locale}-1440-four-products-actions.png`),
		});
		expect(turns).toBe(1);
		await page.unrouteAll({ behavior: 'wait' });
	});
}
