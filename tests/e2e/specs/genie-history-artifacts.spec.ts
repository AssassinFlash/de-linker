/** Saved body stays historical; real current product authority presents its artifacts. */
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test } from '@playwright/test';
import { seedConsentCookies } from '../lib/consent';
import { instance, REPO_ROOT, wp } from '../lib/instance';

const PRODUCT = 3573;
const OUTPUT = join(
	REPO_ROOT,
	'docs/acceptance/2026-10-22/full-site/hero-rhythm',
	new Date().toISOString().replaceAll(/[-:.]/g, '')
);

type StreamEvent = [string, unknown];

function eventStream(events: StreamEvent[]): string {
	return events
		.map(
			([event, data]) =>
				`event: ${event}\ndata: ${JSON.stringify(data)}\n\n`
		)
		.join('');
}

test.use({ reducedMotion: 'reduce' });
test.describe.configure({ timeout: 50_000 });
test.beforeEach(async ({ context }) => {
	await seedConsentCookies(context);
});

for (const locale of ['en', 'de'] as const) {
	for (const width of [1440, 390]) {
		for (const surface of ['workspace', 'hero', 'dock'] as const) {
			test(`${surface}-${locale}-${width}: restored opposite-language artifacts follow current guest authority`, async ({
				page,
			}) => {
				await page.setViewportSize({
					width,
					height: width === 390 ? 844 : 1000,
				});
				const german = locale === 'de';
				const originalQuestion = german
					? 'Please show the datasheet.'
					: 'Bitte zeigen Sie das Datenblatt.';
				const originalReply = german
					? 'Here is the datasheet you asked for.'
					: 'Hier ist das gewünschte Datenblatt.';
				const originalBody =
					surface === 'hero'
						? `${originalReply}\n\nA second preserved paragraph.\n\n## Source details\n\n- First source item\n- Second source item`
						: originalReply;
				const pdf = `${instance().url}/wp-content/uploads/2026/08/saj_esolar-aio3_datasheet_en.pdf#page=1`;
				const manifest = await page.request.get(
					instance().url + '/wp-json/linker/v1/publication/manifest'
				);
				expect(manifest.ok()).toBeTruthy();
				const documents = (await manifest.json()).documents as {
					document_id: string;
					document_revision: string;
					url: string;
					product_ids: number[];
				}[];
				const source = documents.find(
					(item) =>
						item.product_ids.includes(PRODUCT) &&
						item.url === pdf.split('#')[0]
				);
				if (!source)
					throw new Error(
						'The reviewed product has no published datasheet.'
					);
				const oldLabel = german
					? 'SAJ eSolar AIO3 Datasheet (EN) · p. 1'
					: 'SAJ eSolar AIO3 Datenblatt (EN), Seite 1';
				const documentBlock = {
					type: 'document',
					ref: `p${PRODUCT}.document.0`,
					label: oldLabel,
					url: pdf,
					document_id: source.document_id,
					document_revision: source.document_revision,
				};
				const rawLive = {
					...documentBlock,
					label: 'SAJ eSolar AIO3 Datasheet (EN) · p. 1',
				};
				const encoded = Buffer.from(JSON.stringify(rawLive)).toString(
					'base64'
				);
				const liveDocument = JSON.parse(
					wp([
						'eval',
						String.raw`
							switch_to_locale('${german ? 'de_DE_formal' : 'en_US'}');
							$block = json_decode(base64_decode('${encoded}'), true);
							echo wp_json_encode(\Linker\Tools\Genie\LiveDocuments::present(
								$block, \Linker\Commerce\Products\Publication::manifest(), [${PRODUCT}], '${locale}'
							));`,
					])
				);
				const stream = eventStream([
					[
						'meta',
						{
							grounded: true,
							fallback: false,
							attempts: 1,
							failures: [],
							language: german ? 'en' : 'de',
						},
					],
					['block', { type: 'text', text: originalBody, refs: [] }],
					[
						'block',
						{
							type: 'cards',
							product_ids: [PRODUCT],
							quantities: { [PRODUCT]: 1 },
							draft_proofs: { [PRODUCT]: 'expired' },
							prices: [
								{ product_id: PRODUCT, text: '9.999,99 €' },
							],
						},
					],
					['block', documentBlock],
					['done', { ok: true }],
				]);
				let turns = 0;
				let savedStream = stream;
				let savedMessages = [
					{ role: 'user', content: originalQuestion },
				];
				await page.route(
					'**/wp-json/linker-ai/v1/genie/turn/start',
					(route) => {
						turns++;
						savedMessages = route.request().postDataJSON().messages;
						const events: StreamEvent[] = [
							[
								'meta',
								{
									grounded: true,
									fallback: false,
									attempts: 1,
									failures: [],
									language: locale,
								},
							],
							[
								'block',
								{
									type: 'text',
									text: german
										? 'Die aktuelle Antwort.'
										: 'The current answer.',
									refs: [],
								},
							],
							[
								'block',
								{
									type: 'cards',
									product_ids: [PRODUCT],
									prices: [
										{
											product_id: PRODUCT,
											text: german
												? 'Nettopreis nach Partner-Anmeldung'
												: 'Net price after partner sign-in',
											reason: 'login',
										},
									],
								},
							],
						];
						const followup = (document: typeof rawLive) =>
							eventStream([
								...events,
								['block', document],
								['done', { ok: true }],
							]);
						savedStream = followup(rawLive);
						return route.fulfill({
							json: {
								conversation_id: 7,
								stream: followup(liveDocument),
							},
						});
					}
				);
				// The app asks /genie/conversation?locale=en; a trailing-glob
				// route does not match the query string (the real backend
				// would answer an empty thread and the restore would test
				// nothing).
				await page.route(
					/\/wp-json\/linker-ai\/v1\/genie\/conversation\?/,
					(route) =>
						route.fulfill({
							json: {
								conversation_id: 7,
								messages: savedMessages,
								stream: savedStream,
							},
						})
				);
				await page.route(
					'**/wp-json/linker-ai/v1/genie/conversations',
					(route) =>
						route.fulfill({
							// The app restores the thread only when the rail
							// reports a current conversation (App.tsx:
							// listed.currentId drives show()); current_id 0
							// would leave the app in its empty ask state.
							json: { current_id: 7, conversations: [] },
						})
				);
				await page.goto(
					`${instance().url}${surface === 'hero' ? (german ? '/de/' : '/') : surface === 'dock' ? (german ? '/de/produkte/' : '/products/') : german ? '/de/genie/' : '/genie/'}`,
					{ waitUntil: 'domcontentloaded' }
				);
				async function currentApp() {
					if (surface === 'hero') {
						await page.locator('.hero-prompt').focus();
						await expect(
							page.locator(
								'.hero-cinematic[data-linker-genie-hero="ready"]'
							)
						).toHaveCount(1);
						// The attach control opens the conversation surface
						// directly (genie-hero's flow); no file chooser is
						// involved anymore.
						await page
							.locator(
								'.hero-cinematic [data-linker-assistant-open="attach"]'
							)
							.click();
						await expect(
							page.locator('.linker-genie-hero__surface')
						).toBeVisible({ timeout: 15_000 });
						return page.locator('.linker-genie-hero__surface');
					}
					if (surface === 'dock') {
						await page
							.locator('.linker-genie-chip:visible')
							.click();
					}
					return page.locator('.linker-genie-app:visible');
				}
				const app = await currentApp();
				const card = app.locator('.linker-card').first();
				await expect(card).toBeVisible();
				if (width === 390 && surface !== 'hero') {
					const controls = app.locator(
						'.linker-genie-app__bar :is(.linker-genie-app__icon, .linker-genie-app__rail-toggle)'
					);
					await expect(controls).toHaveCount(
						surface === 'workspace' ? 1 : 4
					);
					for (const control of await controls.all()) {
						const target = await control.boundingBox();
						expect(target!.width).toBeGreaterThanOrEqual(44);
						expect(target!.height).toBeGreaterThanOrEqual(44);
					}
					await expect(
						app.locator('.linker-genie-app__title')
					).not.toHaveCSS('white-space', 'nowrap');
				}
				if (surface === 'hero') {
					const reading = await app
						.locator('.linker-genie-message-body')
						.first()
						.evaluate((element) => {
							const paragraph = element.querySelector('p')!;
							const heading = element.querySelector('h2')!;
							const list = element.querySelector('ul')!;
							return {
								paragraphGap: parseFloat(
									getComputedStyle(paragraph).marginBottom
								),
								paragraphSize: parseFloat(
									getComputedStyle(paragraph).fontSize
								),
								headingSize: parseFloat(
									getComputedStyle(heading).fontSize
								),
								listStyle: getComputedStyle(list).listStyleType,
								listInset: parseFloat(
									getComputedStyle(list).paddingLeft
								),
							};
						});
					expect(reading.paragraphGap).toBeGreaterThan(0);
					expect(reading.headingSize).toBeGreaterThan(
						reading.paragraphSize
					);
					expect(reading.listStyle).toBe('disc');
					expect(reading.listInset).toBeGreaterThan(0);
					await expect(
						app.locator('.linker-genie-hero__intro')
					).toHaveCount(0);
					const header = app.locator('.linker-genie-hero__bar');
					const headerBox = await header.boundingBox();
					const transcriptBox = await app
						.locator('.linker-genie-app__transcript')
						.boundingBox();
					expect(transcriptBox!.y).toBeGreaterThanOrEqual(
						headerBox!.y + headerBox!.height
					);
					const heroControls = page.locator(
						'#home-a :is(.linker-genie-hero__close, .linker-genie-hero__continue):visible'
					);
					await expect(heroControls).toHaveCount(3);
					for (const control of await heroControls.all()) {
						const box = await control.boundingBox();
						expect(box!.width).toBeGreaterThanOrEqual(44);
						expect(box!.height).toBeGreaterThanOrEqual(44);
					}
					const grid = app.locator('.linker-genie-hero__cards');
					const geometry = await card.evaluate((element) => {
						const parent =
							element.parentElement!.getBoundingClientRect();
						const own = element.getBoundingClientRect();
						const media = element
							.querySelector('.linker-card__media')!
							.getBoundingClientRect();
						return {
							card: own.width,
							grid: parent.width,
							media: media.width,
						};
					});
					await expect(grid).toBeVisible();
					expect(geometry.card).toBeGreaterThanOrEqual(
						geometry.grid - 1
					);
					if (width === 1440)
						expect(geometry.media).toBeLessThanOrEqual(121);
				}
				const productLink = card.locator('.linker-card__title a');
				await expect(productLink).toHaveText('eSolar AIO3');
				await expect(productLink).toHaveAccessibleName(/Bluetooth/);
				if (surface === 'dock') {
					const wordLines = await productLink.evaluate((element) => {
						const node = element.firstChild!;
						const word = 'eSolar';
						const start = node.textContent!.indexOf(word);
						const range = element.ownerDocument.createRange();
						range.setStart(node, start);
						range.setEnd(node, start + word.length);
						return range.getClientRects().length;
					});
					expect(wordLines).toBe(1);
				}

				await expect(
					app.getByText(originalQuestion, { exact: true })
				).toBeVisible();
				await expect(
					app.getByText(originalReply, { exact: true })
				).toBeVisible();
				await expect(card.locator('.linker-card__price')).toHaveText(
					german
						? 'Nettopreis nach Partner-Anmeldung'
						: 'Net price after partner sign-in'
				);
				await expect(card.locator('.linker-card__price')).toHaveClass(
					/--note/
				);
				await expect(app).not.toContainText('9.999,99');
				const document = app.locator('.linker-genie-app__document');
				await expect(document).toHaveText(
					german
						? 'eSolar AIO3 · Datenblatt (EN) · S.\u00a01↗'
						: 'eSolar AIO3 · Datasheet (EN) · p.\u00a01↗'
				);
				await expect(document).toHaveAttribute('href', pdf);
				await expect(document).toHaveAttribute(
					'title',
					'SAJ eSolar AIO3 Datasheet (EN)'
				);
				await expect(
					card.locator('.linker-genie-app__card-action')
				).toHaveCount(0);
				expect(
					(await document.boundingBox())!.height
				).toBeGreaterThanOrEqual(44);
				expect(
					turns,
					'history restoration makes no new model request'
				).toBe(0);
				expect(
					await document.evaluate(
						(element) =>
							element.scrollWidth <= element.clientWidth + 1
					)
				).toBe(true);
				mkdirSync(OUTPUT, { recursive: true });
				await app.screenshot({
					path: join(
						OUTPUT,
						`${surface}-${locale}-${width}-transcript.png`
					),
				});
				await productLink.scrollIntoViewIfNeeded();
				await expect(productLink).toBeInViewport();
				await expect(
					card.locator('.linker-card__price')
				).toBeInViewport();
				await app.screenshot({
					path: join(
						OUTPUT,
						`${surface}-${locale}-${width}-restored.png`
					),
				});
				const label = await document.textContent();
				if (surface === 'hero') {
					await page
						.locator('.hero-prompt')
						.fill('A fixture follow-up');
					await page.locator('.hero-prompt').press('Enter');
				} else {
					await app
						.locator('.linker-genie-app__input')
						.fill('A fixture follow-up');
					await app.locator('.linker-genie-app__send').click();
				}
				await expect(
					app
						.locator('li')
						.getByText(
							german
								? 'Die aktuelle Antwort.'
								: 'The current answer.',
							{ exact: true }
						)
				).toBeVisible();
				await expect(document).toHaveText(label!);
				await expect(document).toHaveAttribute('href', pdf);
				await document.scrollIntoViewIfNeeded();
				await app.screenshot({
					path: join(
						OUTPUT,
						`${surface}-${locale}-${width}-live.png`
					),
				});
				expect(turns).toBe(1);
				await page.reload({ waitUntil: 'domcontentloaded' });
				const restoredApp = await currentApp();
				await expect(
					restoredApp.locator('.linker-genie-app__document')
				).toHaveText(label!);
				await expect(
					restoredApp.locator('.linker-card__price').first()
				).toHaveText(
					german
						? 'Nettopreis nach Partner-Anmeldung'
						: 'Net price after partner sign-in'
				);
				expect(
					turns,
					'reloading the new turn makes no additional model request'
				).toBe(1);
				await page.unrouteAll({ behavior: 'wait' });
			});
		}
	}
}
