/** Frontend-only presentation fixtures; never change the Genie service/options. */
import { expect, test, type Page } from '@playwright/test';
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { instance, REPO_ROOT } from '../lib/instance';
import { seedConsentCookies } from '../lib/consent';

function coveredAnswerText(button: Element): string | null {
	const bounds = button.getBoundingClientRect();
	const reader = button.closest('.linker-genie-reading')!;
	const range = document.createRange();
	for (const message of reader.querySelectorAll(
		'.linker-genie-message-body'
	)) {
		const words = document.createTreeWalker(message, NodeFilter.SHOW_TEXT);
		while (words.nextNode()) {
			const node = words.currentNode;
			const text = node.textContent ?? '';
			for (let i = 0; i < text.length; i++) {
				if (!text[i]!.trim()) continue;
				range.setStart(node, i);
				range.setEnd(node, i + 1);
				const glyph = range.getBoundingClientRect();
				const x = glyph.x + glyph.width / 2;
				const y = glyph.y + glyph.height / 2;
				if (
					x >= bounds.left &&
					x < bounds.right &&
					y >= bounds.top &&
					y < bounds.bottom &&
					button.contains(document.elementFromPoint(x, y))
				)
					return text;
			}
		}
	}
	return null;
}

const releases = new WeakMap<Page, () => void>();
test.beforeEach(async ({ context }) => {
	await seedConsentCookies(context);
});

test.describe.configure({ timeout: 60_000 });
test.use({ video: 'on' });
test.afterEach(async ({ page }, info) => {
	releases.get(page)?.();
	await page.unrouteAll({ behavior: 'wait' });
	const video = page.video();
	if (!video || info.status !== 'passed') return;
	await page.context().close();
	await video.saveAs(
		join(
			REPO_ROOT,
			'docs/acceptance/2026-10-18/223/replies',
			info.title.split(':')[0] + '.webm'
		)
	);
});

for (const locale of ['en', 'de'] as const) {
	for (const width of [1440, 390]) {
		for (const surface of ['dock', 'workspace']) {
			test(`${locale}-${width}-${surface}: waiting, formatted response and reader-controlled scroll`, async ({
				page,
			}) => {
				const german = locale === 'de';
				const home = german ? '/de/' : '/';
				const answer = german
					? '## Passende Produkte\n\nDie **Kompatibilität** muss zum Projekt passen.\n\n- Phasen und Leistung prüfen\n- Batterie und Wechselrichter abgleichen\n\n'
					: '## Suitable products\n\nThe **compatibility** must match the project.\n\n- Check phases and power\n- Match the battery and inverter\n\n';
				const complete =
					answer +
					Array.from(
						{ length: 14 },
						(_, index) =>
							`${german ? 'Prüfschritt' : 'Check'} ${index + 1}: ${german ? 'Prüfen Sie die Angaben im Datenblatt für Ihr Projekt.' : 'Check the datasheet details for your project.'}`
					).join('\n\n');
				let release!: () => void;
				const held = new Promise<void>((resolve) => {
					release = resolve;
				});
				releases.set(page, release);
				let posted: {
					messages: Array<{ role: string; content: string }>;
				} = { messages: [] };
				await page.route(
					/\/wp-json\/linker-ai\/v1\/genie\/conversation\?/,
					(route) => route.fulfill({ json: { messages: [] } })
				);
				await page.route(
					'**/wp-json/linker-ai/v1/genie/conversations',
					(route) =>
						route.fulfill({
							json: { current_id: 0, conversations: [] },
						})
				);
				await page.route(
					'**/wp-json/linker-ai/v1/genie/turn/start',
					async (route) => {
						posted = route.request().postDataJSON();
						await held;
						const stream = `event: meta\ndata: ${JSON.stringify({ grounded: true, fallback: false, attempts: 1, failures: [], language: locale, turn_id: 223 })}\n\nevent: block\ndata: ${JSON.stringify({ type: 'text', text: complete, refs: [] })}\n\nevent: block\ndata: ${JSON.stringify({ type: 'ask', field: 'phase', options: german ? ['Einphasig', 'Dreiphasig'] : ['Single-phase', 'Three-phase'] })}\n\nevent: done\ndata: {"ok":true}\n\n`;
						await route.fulfill({
							json: { conversation_id: 223, stream },
						});
					}
				);
				await page.setViewportSize({ width, height: 900 });
				await page.emulateMedia({ reducedMotion: 'no-preference' });
				await page.clock.install();
				await page.goto(
					instance().url +
						(surface === 'workspace'
							? home + 'genie/'
							: german
								? '/de/produkte/'
								: '/products/')
				);
				if (surface === 'dock')
					await page.locator('.linker-genie-chip:visible').click();
				const composer = page.locator('.linker-genie-app__input');
				await composer.fill(
					german ? 'Welche Produkte passen?' : 'Which products fit?'
				);
				await page.locator('.linker-genie-app__send').click();
				await expect(
					page.locator('.linker-genie-wait [role="status"]')
				).toBeVisible();
				await expect(
					page.locator('.linker-genie-app__send')
				).toBeDisabled();
				const thinking = page.locator('.linker-genie-wait__status');
				await expect(thinking).toHaveCSS(
					'animation-name',
					'linker-genie-thinking'
				);
				const started = await thinking.evaluate(
					(el) => el.getAnimations()[0]?.currentTime as number
				);
				await expect
					.poll(() =>
						thinking.evaluate(
							(el) => el.getAnimations()[0]?.currentTime as number
						)
					)
					.toBeGreaterThan(started);
				const evidence = join(
					REPO_ROOT,
					'docs/acceptance/2026-10-18/223/replies'
				);
				mkdirSync(evidence, { recursive: true });
				const name = `${locale}-${width}-${surface}`;
				await page.screenshot({
					path: join(evidence, `${name}-waiting.png`),
				});
				// Hold the 1.2-second reveal while measuring its skip control.
				await page.clock.pauseAt(new Date(Date.now() + 10_000));
				release();
				const showFull = page.getByRole('button', {
					name: german
						? 'Vollständige Antwort anzeigen'
						: 'Show full response',
				});
				await expect(showFull).toBeVisible();
				const initialControl = await showFull.boundingBox();
				await page.clock.runFor(100);
				const laterControl = await showFull.boundingBox();
				expect(laterControl?.x).toBe(initialControl?.x);
				expect(laterControl?.y).toBe(initialControl?.y);
				await showFull.click();
				await page.clock.resume();
				await expect(
					page.getByRole('heading', {
						name: german
							? 'Passende Produkte'
							: 'Suitable products',
					})
				).toBeVisible();
				await expect(
					page.locator('.linker-genie-message-body strong')
				).toHaveText(german ? 'Kompatibilität' : 'compatibility');
				expect(posted.messages.at(-1)?.role).toBe('user');
				const transcript = page.locator(
					'.linker-genie-app__transcript'
				);
				const remaining = () =>
					transcript.evaluate(
						(el) => el.scrollHeight - el.clientHeight - el.scrollTop
					);
				const finalLine = page
					.locator('.linker-genie-message-body p')
					.last();
				const linePosition = () =>
					finalLine.evaluate((el) => {
						const reader = el.closest(
							'.linker-genie-app__transcript'
						)!;
						return (
							el.getBoundingClientRect().top -
							reader.getBoundingClientRect().top +
							reader.scrollTop
						);
					});
				await expect.poll(remaining).toBeGreaterThan(48);
				await transcript.focus();
				await transcript.press('End');
				await expect.poll(remaining).toBeLessThan(2);
				const initialLinePosition = await linePosition();
				await transcript.press('Home');
				const jump = page.getByRole('button', {
					name: german ? 'Zur neuesten Nachricht' : 'Jump to latest',
				});
				await expect(jump).toBeVisible();
				// #223 review: controls occupy their own space, never answer text.
				const readingBox = await transcript.boundingBox();
				const jumpBox = await jump.boundingBox();
				const composerBox = await page
					.locator('.linker-genie-app__composer')
					.boundingBox();
				await expect(transcript).toHaveJSProperty('scrollTop', 0);
				await transcript.hover();
				await page.mouse.wheel(0, 20);
				await expect
					.poll(() => transcript.evaluate((el) => el.scrollTop))
					.toBeGreaterThanOrEqual(19);
				expect(
					await jump.evaluate(coveredAnswerText),
					'the jump button leaves the answer text readable'
				).toBeNull();
				if (width === 1440) {
					expect(await linePosition()).toBeCloseTo(
						initialLinePosition,
						0
					);
				}
				expect(jumpBox!.y + jumpBox!.height).toBeLessThanOrEqual(
					composerBox!.y
				);
				await expect(transcript).toHaveCSS('outline-style', 'solid');
				// End keyboard navigation before checking a pointer user's focus.
				await composer.click();
				await transcript.click({ position: { x: 8, y: 8 } });
				await expect(transcript).toHaveCSS('outline-style', 'none');
				await page.screenshot({
					path: join(evidence, `${name}-answer.png`),
				});
				await page
					.getByRole('button', {
						name: german
							? 'Zur neuesten Nachricht'
							: 'Jump to latest',
					})
					.click();
				await expect.poll(remaining).toBeLessThan(2);
				if (width === 1440) {
					expect(await linePosition()).toBeCloseTo(
						initialLinePosition,
						0
					);
				}
				const choices = page.getByRole('group', {
					name: german ? 'Antwort auswählen' : 'Reply with an option',
				});
				await expect(choices).toBeInViewport({ ratio: 1 });
				await expect(choices.getByRole('button')).toHaveCount(2);
				await expect(
					choices.getByText(
						german
							? 'Ihre Auswahl wird an Genie gesendet.'
							: 'Your selection is sent to Genie.'
					)
				).toBeVisible();
				await expect(
					choices.locator('.linker-genie-ask-send')
				).toHaveText(german ? ['Senden', 'Senden'] : ['Send', 'Send']);
				// A narrow dock ends with the taller choice panel. The final prose
				// line and the final controls must each be fully reachable by native
				// scrolling; they need not occupy the small viewport simultaneously.
				await finalLine.scrollIntoViewIfNeeded();
				await expect(finalLine).toBeInViewport({ ratio: 1 });
				const finalBox = await finalLine.boundingBox();
				expect(finalBox!.y).toBeGreaterThanOrEqual(readingBox!.y);
				expect(finalBox!.y + finalBox!.height).toBeLessThanOrEqual(
					readingBox!.y + readingBox!.height
				);
				const backToLatest = page.getByRole('button', {
					name: german ? 'Zur neuesten Nachricht' : 'Jump to latest',
				});
				if (await backToLatest.isVisible()) await backToLatest.click();
				await expect(choices).toBeInViewport({ ratio: 1 });
				await page.screenshot({
					path: join(evidence, `${name}-latest.png`),
				});
				await choices
					.getByRole('button', {
						name: german ? 'Dreiphasig' : 'Three-phase',
						exact: true,
					})
					.click();
				await expect
					.poll(() => posted.messages.at(-1)?.content)
					.toBe(german ? 'Dreiphasig' : 'Three-phase');
				await expect(
					page.locator('.linker-genie-app__composer')
				).toBeInViewport();
				expect(
					await page.evaluate(
						() => document.documentElement.scrollWidth <= innerWidth
					)
				).toBe(true);
			});
		}
	}
}

test('reduced-motion: waiting stays static and a received answer appears immediately', async ({
	page,
}) => {
	await page.emulateMedia({ reducedMotion: 'reduce' });
	await page.setViewportSize({ width: 390, height: 900 });
	await page.route(
		/\/wp-json\/linker-ai\/v1\/genie\/conversation\?/,
		(route) => route.fulfill({ json: { messages: [] } })
	);
	await page.route('**/wp-json/linker-ai/v1/genie/conversations', (route) =>
		route.fulfill({ json: { conversations: [] } })
	);
	let release!: () => void;
	const held = new Promise<void>((resolve) => {
		release = resolve;
	});
	releases.set(page, release);
	await page.route(
		'**/wp-json/linker-ai/v1/genie/turn/start',
		async (route) => {
			await held;
			await route.fulfill({
				json: {
					stream: 'event: block\ndata: {"type":"text","text":"A complete answer.","refs":[]}\n\nevent: done\ndata: {"ok":true}\n\n',
				},
			});
		}
	);
	await page.goto(instance().url + '/genie/');
	await page.locator('.linker-genie-app__input').fill('Which product fits?');
	await page.locator('.linker-genie-app__send').click();
	await expect(page.locator('.linker-genie-wait__status')).toHaveCSS(
		'animation-name',
		'none'
	);
	await expect(page.locator('.linker-genie-wait__dot')).toHaveCSS(
		'animation-name',
		'none'
	);
	release();
	await expect(page.getByText('A complete answer.')).toBeVisible();
	await expect(
		page.getByRole('button', { name: 'Show full response' })
	).toHaveCount(0);
});

test('history: a restored long answer starts at its beginning without replay', async ({
	page,
}) => {
	const text = Array.from(
		{ length: 18 },
		(_, index) =>
			`Paragraph ${index + 1}. This is an already received answer in the conversation.`
	).join('\n\n');
	const stream = `event: block\ndata: ${JSON.stringify({ type: 'text', text, refs: [] })}\n\nevent: done\ndata: {"ok":true}\n\n`;
	// The app asks /genie/conversation?locale=.. (anchor on the query) and
	// restores the thread only when the rail reports a current conversation.
	await page.route(
		/\/wp-json\/linker-ai\/v1\/genie\/conversation\?/,
		(route) =>
			route.fulfill({
				json: {
					messages: [{ role: 'user', content: 'Earlier question' }],
					stream,
				},
			})
	);
	await page.route('**/wp-json/linker-ai/v1/genie/conversations', (route) =>
		route.fulfill({ json: { current_id: 7, conversations: [] } })
	);
	await page.setViewportSize({ width: 390, height: 900 });
	await page.emulateMedia({ reducedMotion: 'no-preference' });
	await page.goto(instance().url + '/genie/');
	await expect(
		page.getByText(
			'Paragraph 18. This is an already received answer in the conversation.'
		)
	).toBeAttached();
	await expect(
		page.locator('.linker-genie-app__transcript')
	).toHaveJSProperty('scrollTop', 0);
	await expect(
		page.getByRole('button', { name: 'Show full response' })
	).toHaveCount(0);
});
